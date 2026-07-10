<?php
/**
 * External UTM API — durable rate limiter.
 *
 * Three-tier, shared-hosting-safe limits (per_second / per_minute / per_hour),
 * enforced per operation. A request must pass ALL THREE windows; over any one →
 * blocked (the caller returns 429 + Retry-After). The limits are HARD-CODED
 * (see self::LIMITS) — not stored in wp_options, not admin-editable — so the
 * worst-case shared host is always protected:
 *
 *   - per_second = spike guard (the only tier the server feels instantaneously).
 *   - per_minute = sustained-loop guard (catches a flat-out minute-after-minute run).
 *   - per_hour   = cumulative/slow-burn guard (caps total work so a quiet runaway
 *     can't rack up resource use and flag the hosting account).
 *
 * Coherence rule the numbers honour: per_minute < per_second × 60 and
 * per_hour < per_minute × 60, so no tier is a dead number that never triggers.
 *
 * Counters live on a NON-transient option substrate (object caches can evict a
 * transient before TTL → fail open). Each counter is a single self-overwriting
 * option row carrying {window, count}: when the UTC window rolls over, the count
 * resets in place, so rows never accumulate.
 *
 * Best-effort under concurrency (read-modify-write, not transactional): the
 * sequential single-call consumer makes real-world overshoot negligible.
 *
 * @package InPipe
 * @subpackage Core\API\External\RateLimit
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Three-tier (per_second / per_minute / per_hour) throttle keyed per operation.
 */
class InPipe_External_Rate_Limiter {

	const OPTION_PREFIX = 'inpipe_ext_rl_';

	/**
	 * Hard-coded per-operation limits (§7). Each tier stays under the ceiling the
	 * tier above sets (per_minute < per_second × 60, per_hour < per_minute × 60),
	 * so no tier is a dead number that never triggers. Edit here only.
	 *
	 * @var array<string,array<string,int>>
	 */
	const LIMITS = array(
		'read'   => array(
			'per_second' => 10,
			'per_minute' => 300,
			'per_hour'   => 10000,
		),
		'write'  => array(
			'per_second' => 10,
			'per_minute' => 300,
			'per_hour'   => 5000,
		),
		'delete' => array(
			'per_second' => 5,
			'per_minute' => 30,
			'per_hour'   => 1000,
		),
	);

	/**
	 * Window tokens, ordered LONGEST-binding first so a blocked request reports
	 * the constraint that takes longest to clear (e.g. per_hour over per_second).
	 *
	 * @var array<string,string>
	 */
	const WINDOWS = array(
		'per_hour'   => 'Y-m-d-H',
		'per_minute' => 'Y-m-d-H-i',
		'per_second' => 'Y-m-d-H-i-s',
	);

	/**
	 * Clock callable returning a unix timestamp.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param InPipe_External_Settings $settings Settings store (unused — limits are
	 *   hard-coded; kept for call-site/signature parity with the rest of the layer).
	 * @param callable|null            $clock    Optional clock (testing); defaults to time().
	 */
	public function __construct( InPipe_External_Settings $settings, $clock = null ) {
		unset( $settings );
		$this->clock = is_callable( $clock ) ? $clock : 'time';
	}

	/**
	 * Check (and, if allowed, consume) one unit of quota for an operation.
	 *
	 * Enforces all three windows; a blocked request does NOT consume quota in any
	 * window.
	 *
	 * @param string $op         'read' | 'write' | 'delete'.
	 * @param string $identifier Per-key identifier (e.g. scope) for the counter.
	 * @return array{allowed:bool,retry_after:int,scope:string}
	 *   scope = '' | 'per_second' | 'per_minute' | 'per_hour' (which window blocked).
	 */
	public function check( $op, $identifier ) {
		$now     = (int) call_user_func( $this->clock );
		$pending = array();

		// WINDOWS is longest-first: the first tier already at its limit wins, so
		// the reported Retry-After is for the slowest-to-clear window.
		foreach ( self::WINDOWS as $kind => $fmt ) {
			$key   = $this->key( $identifier, $op, $kind );
			$win   = gmdate( $fmt, $now );
			$count = $this->count_for_window( $key, $win );
			if ( $count >= $this->limit( $op, $kind ) ) {
				return $this->blocked( $kind, $this->retry_after( $kind, $now ) );
			}
			$pending[] = array(
				'key'    => $key,
				'window' => $win,
				'count'  => $count,
			);
		}

		// Every window has headroom — consume one unit from each.
		foreach ( $pending as $p ) {
			$this->store( $p['key'], $p['window'], $p['count'] + 1 );
		}

		return array(
			'allowed'     => true,
			'retry_after' => 0,
			'scope'       => '',
		);
	}

	/**
	 * Remaining quota in a window for an operation (for the Status endpoint).
	 *
	 * @param string $op         Operation.
	 * @param string $kind       'per_second' | 'per_minute' | 'per_hour'.
	 * @param string $identifier Identifier.
	 * @return int
	 */
	public function remaining( $op, $kind, $identifier ) {
		$now   = (int) call_user_func( $this->clock );
		$fmt   = isset( self::WINDOWS[ $kind ] ) ? self::WINDOWS[ $kind ] : 'Y-m-d-H';
		$count = $this->count_for_window( $this->key( $identifier, $op, $kind ), gmdate( $fmt, $now ) );
		return max( 0, $this->limit( $op, $kind ) - $count );
	}

	/**
	 * The hard-coded limit for an op + kind.
	 *
	 * @param string $op   Operation.
	 * @param string $kind 'per_second' | 'per_minute' | 'per_hour'.
	 * @return int
	 */
	public function limit( $op, $kind ) {
		return isset( self::LIMITS[ $op ][ $kind ] ) ? (int) self::LIMITS[ $op ][ $kind ] : 0;
	}

	/**
	 * Read the current count for a counter, resetting a stale window in place.
	 *
	 * @param string $key            Option key.
	 * @param string $current_window Current window token.
	 * @return int
	 */
	private function count_for_window( $key, $current_window ) {
		$row = get_option( $key );
		if ( ! is_array( $row ) || ! isset( $row['window'] ) || $row['window'] !== $current_window ) {
			return 0; // New/stale window: effectively zero (reset happens on next store()).
		}
		return (int) $row['count'];
	}

	/**
	 * Persist a counter for a window (self-overwriting single row).
	 *
	 * @param string $key    Option key.
	 * @param string $window Window token.
	 * @param int    $count  Count.
	 * @return void
	 */
	private function store( $key, $window, $count ) {
		update_option(
			$key,
			array(
				'window' => $window,
				'count'  => (int) $count,
			),
			false // On-demand counters; never autoload into alloptions.
		);
	}

	/**
	 * Build a counter option key.
	 *
	 * @param string $identifier Identifier.
	 * @param string $op         Operation.
	 * @param string $kind       'per_second' | 'per_minute' | 'per_hour'.
	 * @return string
	 */
	private function key( $identifier, $op, $kind ) {
		$identifier = preg_replace( '/[^a-z0-9_]/i', '', (string) $identifier );
		return self::OPTION_PREFIX . $identifier . '_' . $op . '_' . $kind;
	}

	/**
	 * A blocked result.
	 *
	 * @param string $scope       'per_second' | 'per_minute' | 'per_hour'.
	 * @param int    $retry_after Seconds.
	 * @return array
	 */
	private function blocked( $scope, $retry_after ) {
		return array(
			'allowed'     => false,
			'retry_after' => max( 1, (int) $retry_after ),
			'scope'       => $scope,
		);
	}

	/**
	 * Seconds until the given window next rolls over (for Retry-After). The unix
	 * epoch is UTC-aligned and 60/3600 divide it evenly, so modulo arithmetic
	 * lands exactly on the same boundary gmdate() keys the window on.
	 *
	 * @param string $kind 'per_second' | 'per_minute' | 'per_hour'.
	 * @param int    $now  Unix timestamp.
	 * @return int
	 */
	private function retry_after( $kind, $now ) {
		switch ( $kind ) {
			case 'per_minute':
				return 60 - ( $now % 60 );
			case 'per_hour':
				return 3600 - ( $now % 3600 );
			case 'per_second':
			default:
				return 1;
		}
	}
}
