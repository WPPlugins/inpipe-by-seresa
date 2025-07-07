<?php
/**
 * InPipe API Endpoints Interface.
 *
 * Interface for API endpoint classes to implement.
 *
 * @package InPipe
 * @author Seresa
 * @license GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interface InPipe_API_Endpoints_Interface.
 *
 * Defines the contract for API endpoint handlers.
 *
 * @since 1.0.0
 */
interface InPipe_API_Endpoints_Interface {
	/**
	 * Get singleton instance of the API endpoints handler.
	 *
	 * @since 1.0.0
	 * @return object Instance of the API endpoints handler.
	 */
	public static function get_instance();

	/**
	 * Register REST API routes.
	 *
	 * Creates all REST API routes with appropriate callbacks and permission handling.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_routes();

	/**
	 * Check admin permissions for API requests.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @param bool            $prevent_replay Whether to prevent replay attacks.
	 * @param int             $max_age Optional maximum age in seconds for valid nonces.
	 * @param bool            $return_wp_error Whether to return WP_Error instead of boolean false on failure.
	 * @return bool|WP_Error Whether the user has permission to access the endpoint.
	 */
	public function check_admin_permissions( $request, $prevent_replay = false, $max_age = 0, $return_wp_error = true );
}
