<?php
/**
 * External UTM API — response factory.
 *
 * Builds the one canonical envelope (§11) for every response:
 *   { "success": bool, "data": object|null, "error": object|null }
 * Always a WP_REST_Response (never WP_Error), always application/json.
 *
 * @package InPipe
 * @subpackage Core\API\External\Flow
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Canonical envelope builder.
 */
class InPipe_External_Response_Factory {

	/**
	 * A success envelope.
	 *
	 * @param array $data   Payload (object under `data`).
	 * @param int   $status HTTP status.
	 * @return WP_REST_Response
	 */
	public function success( array $data, int $status = 200 ): WP_REST_Response {
		return $this->respond(
			array(
				'success' => true,
				'data'    => $data,
				'error'   => null,
			),
			$status
		);
	}

	/**
	 * An error envelope.
	 *
	 * @param string $code    Machine error code (error.code).
	 * @param string $message Terse human message (error.message).
	 * @param int    $status  HTTP status.
	 * @param array  $headers Optional extra headers (e.g. Retry-After).
	 * @return WP_REST_Response
	 */
	public function error( string $code, string $message, int $status, array $headers = array() ): WP_REST_Response {
		return $this->respond(
			array(
				'success' => false,
				'data'    => null,
				'error'   => array(
					'code'    => $code,
					'message' => $message,
				),
			),
			$status,
			$headers
		);
	}

	/**
	 * Map a {ok, data|error} result (from validator/adapter) onto the envelope.
	 *
	 * @param array $result      Result array.
	 * @param int   $ok_status   Status to use on success.
	 * @return WP_REST_Response
	 */
	public function from_result( array $result, int $ok_status = 200 ): WP_REST_Response {
		if ( ! empty( $result['ok'] ) ) {
			return $this->success( isset( $result['data'] ) ? $result['data'] : array(), $ok_status );
		}
		$err = isset( $result['error'] ) ? $result['error'] : array();
		return $this->error(
			isset( $err['code'] ) ? $err['code'] : 'invalid_request',
			isset( $err['message'] ) ? $err['message'] : 'Invalid request',
			isset( $err['status'] ) ? $err['status'] : 400
		);
	}

	/**
	 * Assemble the WP_REST_Response with headers + JSON content type.
	 *
	 * @param array $body    Envelope body.
	 * @param int   $status  HTTP status.
	 * @param array $headers Extra headers.
	 * @return WP_REST_Response
	 */
	private function respond( array $body, int $status, array $headers = array() ): WP_REST_Response {
		$response = new WP_REST_Response( $body, $status );
		$response->header( 'Content-Type', 'application/json; charset=utf-8' );
		foreach ( $headers as $name => $value ) {
			$response->header( $name, $value );
		}
		return $response;
	}
}
