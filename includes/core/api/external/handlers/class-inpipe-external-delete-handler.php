<?php
/**
 * External UTM API — delete handler (§9).
 *
 * Hard-delete by explicit `code` (RW key, gated by the Write toggle, v6.3).
 * No delete-by-filter — bounds the blast radius. 404 when the code is not found.
 *
 * @package InPipe
 * @subpackage Core\API\External\Handlers
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * DELETE /inpipe/v1/ext/utm-delete
 */
class InPipe_External_Delete_Handler {

	/**
	 * Request validator.
	 *
	 * @var InPipe_External_Request_Validator
	 */
	private $validator;
	/**
	 * Record store.
	 *
	 * @var InPipe_External_Record_Store
	 */
	private $record_store;

	/**
	 * Constructor.
	 *
	 * @param InPipe_External_Request_Validator $validator    Validator.
	 * @param InPipe_External_Record_Store      $record_store Record store.
	 */
	public function __construct( InPipe_External_Request_Validator $validator, InPipe_External_Record_Store $record_store ) {
		$this->validator    = $validator;
		$this->record_store = $record_store;
	}

	/**
	 * Delete a record by code.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $scope   Scope (gate handled upstream).
	 * @return array Result array.
	 */
	public function handle( WP_REST_Request $request, string $scope ): array {
		$body = $request->get_json_params();
		$code = is_array( $body ) && isset( $body['code'] ) ? $body['code'] : $request->get_param( 'code' );

		$check = $this->validator->validate_code( $code );
		if ( empty( $check['ok'] ) ) {
			return $check;
		}
		$code = $check['data']['code'];

		$row = $this->record_store->get_by_code( $code );
		if ( null === $row ) {
			return array(
				'ok'    => false,
				'error' => array(
					'code'    => 'not_found',
					'message' => 'Not found',
					'status'  => 404,
				),
			);
		}

		$custom_key = isset( $row['custom_key'] ) && '' !== (string) $row['custom_key']
			? (string) $row['custom_key']
			: null;

		if ( ! $this->record_store->delete( $code ) ) {
			return array(
				'ok'    => false,
				'error' => array(
					'code'    => 'not_found',
					'message' => 'Not found',
					'status'  => 404,
				),
			);
		}

		// Bust the public decode cache so a deleted record can never be served from
		// the serve-from-cache transient. Legacy records cache under the id; custom
		// records under custom_key + coded_value.
		delete_transient( 'inpipe_utm_decoded_' . $code );
		if ( null !== $custom_key ) {
			$coded_value = isset( $row['coded_value'] ) ? (string) $row['coded_value'] : '';
			if ( '' !== $coded_value ) {
				delete_transient( 'inpipe_utm_decoded_' . $custom_key . '_' . $coded_value );
			}
		}

		// Registry GC: if this was a custom-key record and no others use that
		// key, remove it from the autoloaded registry to free a cap slot.
		if ( null !== $custom_key ) {
			global $wpdb;
			$table = $wpdb->prefix . 'inpipe_utm_codes';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$remaining = (int) $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table} is a trusted prefix-built table name; the user value is parameterized with %s.
					"SELECT COUNT(1) FROM {$table} WHERE custom_key = %s",
					$custom_key
				)
			);
			if ( 0 === $remaining ) {
				InPipe_UTM_Decoder::unregister_custom_key( $custom_key );
			}
		}

		return array(
			'ok'     => true,
			'data'   => array(
				'code'    => $code,
				'deleted' => true,
			),
			'status' => 200,
		);
	}
}
