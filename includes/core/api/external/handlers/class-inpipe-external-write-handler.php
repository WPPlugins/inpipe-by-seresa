<?php
/**
 * External UTM API — write handler (§9).
 *
 * Validates the flat body, enforces the storage cap on CREATE only (507), then
 * delegates to the write adapter (create or update-by-code). The adapter owns
 * the flat->nested translation, URL build, merge-via-prefetch, and re-fetch.
 *
 * @package InPipe
 * @subpackage Core\API\External\Handlers
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * POST /inpipe/v1/ext/utm-generate
 */
class InPipe_External_Write_Handler {

	/**
	 * Constructor.
	 *
	 * @param InPipe_External_Request_Validator $validator   Validator.
	 * @param InPipe_External_Write_Adapter     $adapter     Write adapter.
	 * @param InPipe_External_Storage_Cap       $storage_cap Storage cap.
	 */
	public function __construct(
		private InPipe_External_Request_Validator $validator,
		private InPipe_External_Write_Adapter $adapter,
		private InPipe_External_Storage_Cap $storage_cap
	) {}

	/**
	 * Create or update a UTM record.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $scope   Scope (gate handled upstream).
	 * @return array Result array.
	 */
	public function handle( $request, $scope ) {
		$body     = $request->get_json_params();
		$raw_len  = strlen( (string) $request->get_body() );
		$validated = $this->validator->validate_write( $body, $raw_len );
		if ( empty( $validated['ok'] ) ) {
			return $validated;
		}
		$data = $validated['data'];

		$is_update = isset( $data['code'] );

		// Storage cap gates CREATE only (grandfathered; update never cap-blocked).
		if ( ! $is_update && $this->storage_cap->is_full() ) {
			return array(
				'ok'    => false,
				'error' => array(
					'code'    => 'storage_limit',
					'message' => 'Storage limit reached',
					'status'  => 507,
				),
			);
		}

		// The adapter owns the decoder, URL build, merge-via-prefetch, record-store
		// write, and re-fetch. The validator's code-format pre-check rules out the
		// decoder-500 path, but a persistence/prefetch failure could still throw.
		// Catch it here so every exit stays inside the §11/§12 envelope and is
		// logged by the flow runner, rather than escaping as a raw WP REST 500.
		try {
			$result = $is_update ? $this->adapter->update( $data ) : $this->adapter->create( $data );
		} catch ( \Throwable $e ) {
			return array(
				'ok'    => false,
				'error' => array(
					'code'    => 'write_failed',
					'message' => 'Unable to process request',
					'status'  => 500,
				),
			);
		}

		if ( ! empty( $result['ok'] ) ) {
			$result['status'] = 200;
		}
		return $result;
	}
}
