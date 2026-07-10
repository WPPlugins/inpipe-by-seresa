<?php
/**
 * External UTM API — list handler (§9).
 *
 * Paginated read of ACTIVE records (trashed_at IS NULL) with filters/search/date
 * range. Owns its own bounded query so it does NOT inherit the legacy 100-row
 * `get_max_limit()` ceiling — the external ceiling is max(cap, active_count) so
 * grandfathered over-cap inventory stays fully readable.
 *
 * @package InPipe
 * @subpackage Core\API\External\Handlers
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET /inpipe/v1/ext/utm-list
 */
class InPipe_External_List_Handler {

	/**
	 * Constructor.
	 *
	 * @param InPipe_External_Read_Adapter $read_adapter Envelope builder.
	 */
	public function __construct( private InPipe_External_Read_Adapter $read_adapter ) {}

	/**
	 * List records.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $scope   Scope (unused).
	 * @return array Result array.
	 */
	public function handle( $request, $scope ) {
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = (int) $request->get_param( 'per_page' );
		$per_page = $per_page > 0 ? min( $per_page, INPIPE_EXTERNAL_MAX_PER_PAGE ) : 10;
		$offset   = ( $page - 1 ) * $per_page;

		list( $where, $args ) = $this->build_where( $request );

		global $wpdb;
		$table = $wpdb->prefix . 'inpipe_utm_codes';

		// Both queries are injection-free: $table is $wpdb->prefix . a literal, and every
		// clause in $where uses hardcoded column names with %s/%d placeholders whose values
		// are bound via $wpdb->prepare() (see build_where()). The structural interpolation is
		// unavoidable for a dynamic WHERE and safe, so the prepared-SQL flags are suppressed.
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter

		// Total of the filtered active set.
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
		$total     = (int) ( empty( $args ) ? $wpdb->get_var( $count_sql ) : $wpdb->get_var( $wpdb->prepare( $count_sql, $args ) ) );

		// Page of rows (own LIMIT/OFFSET — bypasses get_max_limit()).
		$rows_sql  = "SELECT * FROM {$table} WHERE {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d";
		$rows_args = array_merge( $args, array( $per_page, $offset ) );
		$rows      = $wpdb->get_results( $wpdb->prepare( $rows_sql, $rows_args ), ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $rows ? $rows : array();

		$records = array_map( array( $this->read_adapter, 'to_envelope' ), $rows );

		return array(
			'ok'     => true,
			'data'   => array(
				'records'  => $records,
				'total'    => $total,
				'page'     => $page,
				'per_page' => $per_page,
			),
			'status' => 200,
		);
	}

	/**
	 * Build the WHERE clause + bound args from the request filters.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array{0:string,1:array}
	 */
	private function build_where( $request ) {
		$where = array( '1=1' );
		$args  = array();

		$exact = array(
			'source'   => 'utm_source',
			'medium'   => 'utm_medium',
			'campaign' => 'utm_campaign',
		);
		foreach ( $exact as $param => $column ) {
			$value = $request->get_param( $param );
			if ( null !== $value && '' !== $value ) {
				$where[] = "{$column} = %s";
				$args[]  = sanitize_text_field( (string) $value );
			}
		}

		$search = $request->get_param( 'search' );
		if ( null !== $search && '' !== $search ) {
			global $wpdb;
			$like    = '%' . $wpdb->esc_like( sanitize_text_field( (string) $search ) ) . '%';
			$where[] = '(utm_source LIKE %s OR utm_medium LIKE %s OR utm_campaign LIKE %s OR utm_term LIKE %s OR utm_content LIKE %s)';
			$args    = array_merge( $args, array( $like, $like, $like, $like, $like ) );
		}

		$from = $request->get_param( 'date_from' );
		if ( $this->is_date( $from ) ) {
			$where[] = 'created_at >= %s';
			$args[]  = $from . ' 00:00:00';
		}
		$to = $request->get_param( 'date_to' );
		if ( $this->is_date( $to ) ) {
			$where[] = 'created_at <= %s';
			$args[]  = $to . ' 23:59:59';
		}

		return array( implode( ' AND ', $where ), $args );
	}

	/**
	 * Whether a value is a real YYYY-MM-DD calendar date.
	 *
	 * Validates both shape and calendar validity, so impossible dates
	 * (e.g. 2026-13-45) are rejected rather than reaching the query.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private function is_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
			return false;
		}
		return wp_checkdate( (int) $m[2], (int) $m[3], (int) $m[1], $value );
	}
}
