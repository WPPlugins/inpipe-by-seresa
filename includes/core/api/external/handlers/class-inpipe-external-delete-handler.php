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

	/** @var InPipe_External_Request_Validator */
	private $validator;
	/** @var InPipe_External_Record_Store */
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

		if ( ! $this->record_store->exists( $code ) ) {
			return array(
				'ok'    => false,
				'error' => array(
					'code'    => 'not_found',
					'message' => 'Not found',
					'status'  => 404,
				),
			);
		}

		if ( ! $this->record_store->delete( $code ) ) {
			// Lost a race: the row vanished between the exists() check and here.
			return array(
				'ok'    => false,
				'error' => array(
					'code'    => 'not_found',
					'message' => 'Not found',
					'status'  => 404,
				),
			);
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
