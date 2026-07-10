<?php
/**
 * External UTM API — hostile-IP throttle.
 *
 * Per-hashed-IP failure thresholds with escalating, self-expiring bans, plus a
 * site-wide per-minute ceiling. Bucket-driven (from the authenticator's triage):
 *   - strict   : 3 failures / 10 min  -> 1h ban; repeat -> 24h.
 *   - moderate : 10 failures / 10 min -> 15-min ban.
 * Global ceiling: 600 requests/min site-wide — a coarse DoS backstop set above
 * the largest legitimate single-caller minute (read 300 + write 300 per the
 * rate limiter's per-op tiers) so the per-operation limits, not this floor, are
 * the binding constraint for honest traffic.
 *
 * Counters/bans are self-expiring option rows, stored with autoload disabled.
 * Lapsed bans are deleted on read; failure-window and escalation-level rows
 * roll over in place (level rows persist by design, to remember repeat
 * offenders) and are swept on uninstall via the `inpipe%` option cleanup.
 *
 * @package InPipe
 * @subpackage Core\API\External\RateLimit
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hostile-IP penalty + global ceiling.
 */
class InPipe_External_IP_Throttle {

	const BAN_PREFIX   = 'inpipe_ext_ban_';
	const LEVEL_PREFIX = 'inpipe_ext_banlvl_';
	const FAIL_PREFIX  = 'inpipe_ext_fail_';
	const GLOBAL_KEY   = 'inpipe_ext_global_ceiling';

	const STRICT_THRESHOLD   = 3;
	const MODERATE_THRESHOLD = 10;
	const FAIL_WINDOW        = 600; // 10 minutes.
	const GLOBAL_CEILING     = 600; // per minute, site-wide (above read 300 + write 300; per-op limits bind first).

	/**
	 * Clock callable.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param callable|null $clock Optional clock (testing); defaults to time().
	 */
	public function __construct( $clock = null ) {
		$this->clock = is_callable( $clock ) ? $clock : 'time';
	}

	/**
	 * Whether a hashed IP is currently banned (self-cleaning).
	 *
	 * @param string $ip_hash Hashed IP.
	 * @return bool
	 */
	public function is_banned( $ip_hash ) {
		if ( '' === (string) $ip_hash ) {
			return false;
		}
		$expiry = get_option( self::BAN_PREFIX . $ip_hash );
		if ( ! $expiry ) {
			return false;
		}
		if ( $this->now() >= (int) $expiry ) {
			delete_option( self::BAN_PREFIX . $ip_hash );
			return false;
		}
		return true;
	}

	/**
	 * Register an auth failure for a hashed IP; ban if the threshold trips.
	 *
	 * @param string $ip_hash Hashed IP.
	 * @param string $bucket  'strict' | 'moderate'.
	 * @return bool True if this failure resulted in a ban.
	 */
	public function register_failure( $ip_hash, $bucket ) {
		if ( '' === (string) $ip_hash ) {
			return false;
		}
		$now       = $this->now();
		$window    = (int) floor( $now / self::FAIL_WINDOW );
		$key       = self::FAIL_PREFIX . $ip_hash;
		$row       = get_option( $key );
		$count     = ( is_array( $row ) && isset( $row['window'] ) && (int) $row['window'] === $window ) ? (int) $row['count'] : 0;
		$count++;
		$threshold = 'strict' === $bucket ? self::STRICT_THRESHOLD : self::MODERATE_THRESHOLD;

		if ( $count >= $threshold ) {
			$this->apply_ban( $ip_hash, $bucket, $now );
			delete_option( $key ); // Reset the failure window after banning.
			return true;
		}

		update_option(
			$key,
			array(
				'window' => $window,
				'count'  => $count,
			),
			false // Per-IP row: never autoload (unbounded cardinality).
		);
		return false;
	}

	/**
	 * Clear a hashed IP's failure counter (e.g. after a success).
	 *
	 * @param string $ip_hash Hashed IP.
	 * @return void
	 */
	public function clear_failures( $ip_hash ) {
		if ( '' !== (string) $ip_hash ) {
			delete_option( self::FAIL_PREFIX . $ip_hash );
		}
	}

	/**
	 * Increment + test the site-wide per-minute ceiling.
	 *
	 * @return bool True if under the ceiling (allowed).
	 */
	public function under_global_ceiling() {
		$now    = $this->now();
		$window = gmdate( 'Y-m-d-H-i', $now );
		$row    = get_option( self::GLOBAL_KEY );
		$count  = ( is_array( $row ) && isset( $row['window'] ) && $row['window'] === $window ) ? (int) $row['count'] : 0;

		if ( $count >= self::GLOBAL_CEILING ) {
			return false;
		}
		// Best-effort under concurrency: this read-modify-write is not atomic, so a
		// burst of simultaneous requests can lose increments and overshoot the
		// ceiling. Acceptable as a coarse safety net; the per-IP penalty path is the
		// primary defense. Harden with an atomic store if exact enforcement is needed.
		update_option(
			self::GLOBAL_KEY,
			array(
				'window' => $window,
				'count'  => $count + 1,
			),
			false // Single self-overwriting row, but no reason to autoload it.
		);
		return true;
	}

	/**
	 * Apply an escalating ban for a bucket.
	 *
	 * @param string $ip_hash Hashed IP.
	 * @param string $bucket  Bucket.
	 * @param int    $now     Now.
	 * @return void
	 */
	private function apply_ban( $ip_hash, $bucket, $now ) {
		$level_key = self::LEVEL_PREFIX . $ip_hash;
		$level     = (int) get_option( $level_key, 0 );

		if ( 'strict' === $bucket ) {
			$duration = $level > 0 ? DAY_IN_SECONDS : HOUR_IN_SECONDS; // repeat -> 24h.
		} else {
			$duration = 15 * 60; // moderate -> 15 min.
		}

		update_option( self::BAN_PREFIX . $ip_hash, $now + $duration, false ); // Per-IP row: never autoload.
		update_option( $level_key, $level + 1, false );                       // Persisted to remember repeat offenders.
	}

	/**
	 * Current timestamp.
	 *
	 * @return int
	 */
	private function now() {
		return (int) call_user_func( $this->clock );
	}
}
