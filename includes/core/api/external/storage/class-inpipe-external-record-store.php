<?php
/**
 * External UTM API — record store (by-id read + hard delete).
 *
 * The canonical correct by-id path for the external layer over
 * `wp_inpipe_utm_codes`: CHAR(5) short code (`id` column) bound with `%s`. Used
 * for the write adapter's merge prefetch and the delete endpoint's hard delete.
 *
 * It must be used instead of `InPipe_DB_Helper::get_utm_record_by_id()` /
 * `delete_utm_record()`, which target the wrong table with integer ids.
 *
 * @package InPipe
 * @subpackage Core\API\External\Storage
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read + hard-delete UTM code records by short code.
 */
class InPipe_External_Record_Store {

	/**
	 * Codes table suffix (without the site prefix).
	 *
	 * @var string
	 */
	private const TABLE = 'inpipe_utm_codes';

	/**
	 * Required short-code length (CHAR(5) `id` column).
	 *
	 * @var int
	 */
	private const CODE_LENGTH = 5;

	/**
	 * Fully-qualified codes table name.
	 *
	 * @return string
	 */
	private function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Whether a value is a well-formed short code.
	 *
	 * Enforces the CHAR(5) contract so malformed input fails loudly instead of
	 * binding via `%s` and silently mismatching (read) or no-op deleting.
	 *
	 * @param mixed $code Candidate short code.
	 * @return bool
	 */
	private function is_valid_code( $code ) {
		return is_string( $code ) && self::CODE_LENGTH === strlen( $code );
	}

	/**
	 * Fetch a single record row by short code.
	 *
	 * @param string $code 5-char short code.
	 * @return array<string,mixed>|null Associative row, or null if not found.
	 */
	public function get_by_code( $code ) {
		if ( ! $this->is_valid_code( $code ) ) {
			return null;
		}
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal, constant table name.
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %s", $code ),
			ARRAY_A
		);
		return $row ? $row : null;
	}

	/**
	 * Whether a record exists.
	 *
	 * @param string $code Short code.
	 * @return bool
	 */
	public function exists( $code ) {
		return null !== $this->get_by_code( $code );
	}

	/**
	 * Hard-delete a record by short code.
	 *
	 * @param string $code Short code.
	 * @return bool True if a row was deleted.
	 */
	public function delete( $code ) {
		if ( ! $this->is_valid_code( $code ) ) {
			return false;
		}
		global $wpdb;
		$deleted = $wpdb->delete( $this->table(), array( 'id' => $code ), array( '%s' ) );
		return (bool) $deleted;
	}
}
