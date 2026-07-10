<?php
/**
 * External UTM API — admin settings controller.
 *
 * Cookie + nonce + manage_options protected REST endpoints that drive the
 * ExternalApiPanel.vue UI: read masked config, update toggles/limits, regenerate
 * a scoped key (returned once). Separate from the key-gated public API surface.
 *
 * Routes (namespace inpipe/v1):
 *   GET  inpipe-ext-settings        -> masked config
 *   POST inpipe-ext-settings        -> update toggles/limits
 *   POST inpipe-ext-regenerate-key  -> { scope } -> { key } (show once)
 *
 * @package InPipe
 * @subpackage Core\API\External
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin-facing settings controller for the External UTM API.
 */
class InPipe_External_Admin_Controller {

	const NAMESPACE = 'inpipe/v1';

	/** Boolean toggle options the UI may set. */
	const BOOL_FIELDS = array(
		'enabled'         => 'inpipe_ext_api_enabled',
		'read_enabled'    => 'inpipe_ext_api_read_enabled',
		'write_enabled'   => 'inpipe_ext_api_write_enabled',
		'trust_proxy_ssl' => 'inpipe_ext_api_trust_proxy_ssl',
	);

	/**
	 * Integer options the UI may set, with [min, max] clamps. The per-operation
	 * rate limits are NOT here — they are hard-coded (InPipe_External_Rate_Limiter::LIMITS,
	 * §7) and not admin-editable.
	 */
	const INT_FIELDS = array(
		'storage_cap'          => array( 'inpipe_ext_api_storage_cap', 1, 1000000 ),
		'trash_retention_days' => array( 'inpipe_ext_api_trash_retention_days', 1, 3650 ),
	);

	/**
	 * Settings store.
	 *
	 * @var InPipe_External_Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param InPipe_External_Settings $settings Settings store.
	 */
	public function __construct( InPipe_External_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Register the admin routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/inpipe-ext-settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/inpipe-ext-regenerate-key',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'regenerate_key' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
	}

	/**
	 * Capability gate for admin routes.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * GET — masked config.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_settings( $request ) {
		return new WP_REST_Response( $this->public_config(), 200 );
	}

	/**
	 * POST — apply toggle/limit updates.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function update_settings( $request ) {
		$input = $request->get_json_params();
		$input = is_array( $input ) ? $input : array();
		$this->apply( $input );
		return new WP_REST_Response( $this->public_config(), 200 );
	}

	/**
	 * POST — regenerate a scoped key (returned once, unmasked).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function regenerate_key( $request ) {
		$body  = $request->get_json_params();
		$scope = is_array( $body ) && isset( $body['scope'] ) ? $body['scope'] : $request->get_param( 'scope' );
		$scope = in_array( $scope, array( 'ro', 'rw' ), true ) ? $scope : '';
		if ( '' === $scope ) {
			return new WP_REST_Response( array( 'error' => 'invalid scope' ), 400 );
		}
		$key = $this->settings->regenerate_key( $scope );
		if ( false === $key ) {
			// Encryption unavailable — the old key is untouched and still valid.
			return new WP_REST_Response( array( 'error' => 'key generation failed' ), 500 );
		}
		return new WP_REST_Response(
			array(
				'scope' => $scope,
				'key'   => $key, // Shown once; the UI tells the operator to update their skill doc.
			),
			200
		);
	}

	/**
	 * Apply validated updates to the settings store.
	 *
	 * @param array<string,mixed> $input Raw input.
	 * @return void
	 */
	public function apply( array $input ) {
		$enabling = false;

		foreach ( self::BOOL_FIELDS as $field => $option ) {
			if ( array_key_exists( $field, $input ) ) {
				$value = $this->to_bool( $input[ $field ] );
				if ( 'enabled' === $field && $value && ! $this->settings->get_bool( $option ) ) {
					$enabling = true;
				}
				$this->settings->set( $option, $value ? 1 : 0 );
			}
		}

		foreach ( self::INT_FIELDS as $field => $spec ) {
			if ( array_key_exists( $field, $input ) ) {
				list( $option, $min, $max ) = $spec;
				$this->settings->set( $option, min( $max, max( $min, (int) $input[ $field ] ) ) );
			}
		}

		// First master-enable mints both keys + salt (keys are recoverable, so no
		// reveal-once dance is needed — public_config returns the full key).
		if ( $enabling ) {
			$this->settings->ensure_provisioned();
		}
	}

	/**
	 * The masked, UI-safe configuration object.
	 *
	 * @return array<string,mixed>
	 */
	public function public_config() {
		$data = array();
		foreach ( self::BOOL_FIELDS as $field => $option ) {
			$data[ $field ] = $this->settings->get_bool( $option );
		}
		// Limits are hard-coded and read-only — surfaced for display/reference only.
		$data['limits']      = InPipe_External_Rate_Limiter::LIMITS;
		$data['storage_cap'] = $this->settings->get_int( 'inpipe_ext_api_storage_cap' );

		// Full keys are decrypted and returned so the panel can Copy anytime
		// (admin-only endpoint: nonce + manage_options). Masks are for display.
		$data['key_ro']        = $this->settings->get_key( 'ro' );
		$data['key_rw']        = $this->settings->get_key( 'rw' );
		$data['key_ro_masked'] = $this->settings->get_mask( 'ro' );
		$data['key_rw_masked'] = $this->settings->get_mask( 'rw' );
		$data['has_keys']      = $this->settings->has_keys();

		return $data;
	}

	/**
	 * Coerce a JSON value to bool.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private function to_bool( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		return in_array( $value, array( 1, '1', 'true', 'on', 'yes' ), true );
	}
}
