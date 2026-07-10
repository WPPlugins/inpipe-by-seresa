<?php
/**
 * External UTM API — gatekeeper (steps 1.5–4, post-auth only).
 *
 * In order: the UTM-Processing parent gate (423), the master API toggle (423),
 * the per-key (scope) toggle (423), then the write-scope check (403). v6.4: the
 * toggle gates the KEY, not the operation — the RO key is governed by the Read
 * toggle, the RW key by the Update (write) toggle. An enabled RW key therefore
 * performs read-class ops (status/list) too, even when the Read toggle is off;
 * conversely an RW key whose Update toggle is off is fully locked.
 *
 * All toggle failures collapse to the same uniform `locked` 423 so a caller
 * cannot distinguish which gate tripped.
 *
 * @package InPipe
 * @subpackage Core\API\External\Flow
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post-auth gating: parent switch, toggles, scope.
 */
class InPipe_External_Gatekeeper {

	/**
	 * Operations that mutate and therefore require the RW scope + Write toggle.
	 *
	 * @var string[]
	 */
	private const array WRITE_OPS = array( 'write', 'delete' );

	/**
	 * Constructor.
	 *
	 * @param InPipe_External_Settings $settings Settings store.
	 */
	public function __construct( private InPipe_External_Settings $settings ) {}

	/**
	 * Run the post-auth gate chain for an operation + key scope.
	 *
	 * @param string $operation 'read' | 'status' | 'write' | 'delete'.
	 * @param string $scope     'ro' | 'rw' (already authenticated).
	 * @return array|null Error array {code,message,status} on block, or null to pass.
	 */
	public function check( string $operation, string $scope ): ?array {
		// 1.5 — UTM-Processing parent gate (full lock; status included).
		if ( ! $this->utm_processing_enabled() ) {
			return $this->locked();
		}

		// 2 — master API toggle.
		if ( ! $this->settings->get_bool( 'inpipe_ext_api_enabled' ) ) {
			return $this->locked();
		}

		// 3 — per-key (scope) toggle: RO key -> Read toggle, RW key -> Update
		// (write) toggle. The toggle gates the key, not the operation, so an
		// enabled RW key may also read (status/list) with the Read toggle off.
		if ( ! $this->settings->get_bool( $this->toggle_for_scope( $scope ) ) ) {
			return $this->locked();
		}

		// 4 — scope (mutating op needs RW).
		if ( in_array( $operation, self::WRITE_OPS, true ) && 'rw' !== $scope ) {
			return array(
				'code'    => 'forbidden',
				'message' => 'Not available',
				'status'  => 403,
			);
		}

		return null;
	}

	/**
	 * The toggle option that governs a key scope.
	 *
	 * RW key -> Update (write) toggle; RO key -> Read toggle.
	 *
	 * @param string $scope 'ro' | 'rw'.
	 * @return string Option key.
	 */
	private function toggle_for_scope( string $scope ): string {
		return 'rw' === $scope
			? 'inpipe_ext_api_write_enabled'
			: 'inpipe_ext_api_read_enabled';
	}

	/**
	 * Whether UTM Processing is enabled (canonical free helper).
	 *
	 * @return bool
	 */
	private function utm_processing_enabled(): bool {
		if ( function_exists( 'inpipe_is_utm_processing_enabled' ) ) {
			return (bool) inpipe_is_utm_processing_enabled();
		}
		return false; // Fail closed if the helper is unavailable.
	}

	/**
	 * The uniform locked error.
	 *
	 * @return array
	 */
	private function locked(): array {
		return array(
			'code'    => 'locked',
			'message' => 'Admin: Locked',
			'status'  => 423,
		);
	}
}
