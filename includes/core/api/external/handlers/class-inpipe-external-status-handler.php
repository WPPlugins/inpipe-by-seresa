<?php
/**
 * External UTM API — status handler (§9/§11).
 *
 * Returns toggle states (read/write only — Delete folds under Write, v6.3),
 * per-operation daily limits + remaining, and storage figures. Read-scope ok.
 *
 * @package InPipe
 * @subpackage Core\API\External\Handlers
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET /inpipe/v1/ext/status
 */
class InPipe_External_Status_Handler {

	/**
	 * Constructor.
	 *
	 * @param InPipe_External_Settings     $settings     Settings.
	 * @param InPipe_External_Rate_Limiter $rate_limiter Rate limiter.
	 * @param InPipe_External_Storage_Cap  $storage_cap  Storage cap.
	 */
	public function __construct(
		private readonly InPipe_External_Settings $settings,
		private readonly InPipe_External_Rate_Limiter $rate_limiter,
		private readonly InPipe_External_Storage_Cap $storage_cap
	) {}

	/**
	 * Build the status payload.
	 *
	 * @param WP_REST_Request $request Request (unused; signature parity).
	 * @param string          $scope   Authenticated scope.
	 * @return array Result array.
	 */
	public function handle( $request, $scope ) {
		$storage = (array) $this->storage_cap->status();

		$data = array(
			'read_enabled'  => $this->settings->get_bool( 'inpipe_ext_api_read_enabled' ),
			'write_enabled' => $this->settings->get_bool( 'inpipe_ext_api_write_enabled' ),
			'limits'        => array(
				'read'   => $this->limit_block( 'read', $scope ),
				'write'  => $this->limit_block( 'write', $scope ),
				'delete' => $this->limit_block( 'delete', $scope ),
			),
			'storage_used'      => $storage['storage_used'] ?? 0,
			'storage_cap'       => $storage['storage_cap'] ?? 0,
			'storage_remaining' => $storage['storage_remaining'] ?? 0,
		);

		return array(
			'ok'     => true,
			'data'   => $data,
			'status' => 200,
		);
	}

	/**
	 * Per-operation limit block.
	 *
	 * The three hard-coded tiers (§7) plus the cumulative hourly budget
	 * remaining, which the agent uses to pace itself.
	 *
	 * @param string $op    Operation.
	 * @param string $scope Identifier for the counter.
	 * @return array
	 */
	private function limit_block( $op, $scope ) {
		return array(
			'per_second'         => $this->rate_limiter->limit( $op, 'per_second' ),
			'per_minute'         => $this->rate_limiter->limit( $op, 'per_minute' ),
			'per_hour'           => $this->rate_limiter->limit( $op, 'per_hour' ),
			'per_hour_remaining' => $this->rate_limiter->remaining( $op, 'per_hour', $scope ),
		);
	}
}
