<?php
/**
 * External UTM API — storage cap (B2).
 *
 * Counts stored records on `wp_inpipe_utm_codes` and compares against the
 * admin-configurable cap to gate creates (507) and to power the Status
 * endpoint. The table has no trash/soft-delete column (see install.php:353) —
 * deletes are hard, so every row is live and a plain `COUNT(*)` is the true
 * active total. Uses the correct table + CHAR(5) ids directly — NOT the broken
 * `InPipe_DB_Helper` methods (wrong table `inpipe_utm_records`, integer ids).
 *
 * The cap is grandfathered (§7): it gates new creates only. The read ceiling is
 * `max(cap, active_count)` so existing over-cap inventory stays fully readable.
 * Admission is best-effort under concurrency, not a hard floor.
 *
 * @package InPipe
 * @subpackage Core\API\External\Storage
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Active-record counting and create-gate logic.
 */
class InPipe_External_Storage_Cap {

	/**
	 * Per-request memo for the row count. Null until first resolved.
	 *
	 * The cap object is constructed fresh per request, so memoizing here makes
	 * repeated reads (is_full + read_ceiling + status in one request) free
	 * without weakening the gate: a new request gets a new instance and a fresh
	 * count.
	 *
	 * @var int|null
	 */
	private ?int $count_memo = null;

	/**
	 * Constructor.
	 *
	 * @param InPipe_External_Settings $settings Settings store.
	 */
	public function __construct(
		private readonly InPipe_External_Settings $settings
	) {}

	/**
	 * Fully-qualified codes table name.
	 *
	 * @return string
	 */
	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'inpipe_utm_codes';
	}

	/**
	 * Count of stored records. Memoized for the lifetime of this instance
	 * (one request) so the gate, read ceiling, and status envelope share a
	 * single table scan.
	 *
	 * @return int
	 */
	public function active_count(): int {
		if ( null !== $this->count_memo ) {
			return $this->count_memo;
		}
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal, constant table name.
		$this->count_memo = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		return $this->count_memo;
	}

	/**
	 * The configured storage cap.
	 *
	 * @return int
	 */
	public function get_cap(): int {
		return $this->settings->get_int( 'inpipe_ext_api_storage_cap' );
	}

	/**
	 * Whether a new create is blocked (active_count >= cap).
	 *
	 * Best-effort under concurrency: a simultaneous burst may overshoot by a
	 * few rows.
	 *
	 * @return bool
	 */
	public function is_full(): bool {
		return $this->active_count() >= $this->get_cap();
	}

	/**
	 * Read ceiling = max(cap, active_count) so grandfathered over-cap inventory
	 * stays readable (§7/§9). Never the legacy 100.
	 *
	 * @return int
	 */
	public function read_ceiling(): int {
		return max( $this->get_cap(), $this->active_count() );
	}

	/**
	 * Storage figures for the Status envelope (§11).
	 *
	 * @return array{storage_used:int,storage_cap:int,storage_remaining:int}
	 */
	public function status(): array {
		$used = $this->active_count();
		$cap  = $this->get_cap();
		return array(
			'storage_used'      => $used,
			'storage_cap'       => $cap,
			'storage_remaining' => max( 0, $cap - $used ),
		);
	}
}
