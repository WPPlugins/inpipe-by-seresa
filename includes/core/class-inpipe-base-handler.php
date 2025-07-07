<?php
/**
 * InPipe Base Handler
 *
 * Core base class for InPipe plugin handlers.
 *
 * This file is intended for use within WordPress and relies on core WordPress functions and constants.
 * All functions/constants such as WP_DEBUG, WP_CONTENT_DIR, wp_json_encode, set_transient, get_transient, delete_transient, wp_next_scheduled, wp_schedule_event, add_action, current_user_can, WP_Error, __, wp_verify_nonce, get_option, etc. are provided by WordPress core and are always available in the plugin context.
 *
 * @package InPipe
 */
/** @noinspection PhpUndefinedFunctionInspection */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @package InPipe
 * @since 1.0.0
 */

// WordPress >=6.4 and PHP >=8.3 guarantee all core functions/constants below are available.

/**
 * InPipe_Base_Handler class.
 */
class InPipe_Base_Handler {
	/**
	 * Instance of the handler.
	 *
	 * @var InPipe_Base_Handler|null
	 */
	private static $instance = null;

	/**
	 * Get instance of the handler.
	 * @since 1.0.0
	 * @return static
	 */
	public static function get_instance() {
		if ( null === static::$instance ) {
			static::$instance = new static();
		}
		return static::$instance;
	}

	/**
	 * Constructor.
	 * @since 1.0.0
	 */
	protected function __construct() {
		// Initialize the handler
	}

	/**
	 * Add an action hook.
	 * @since 1.0.0
	 * @param string $hook          The name of the WordPress action.
	 * @param string $method        The name of the method to call.
	 * @param int    $priority      Optional. The priority of the action. Default 10.
	 * @param int    $accepted_args Optional. The number of arguments the function accepts. Default 1.
	 */
	public function add_action( $hook, $method, $priority = 10, $accepted_args = 1 ) {
		add_action( $hook, array( $this, $method ), $priority, $accepted_args );
	}

	/**
	 * Add a filter hook.
	 * @since 1.0.0
	 * @param string $hook          The name of the WordPress filter.
	 * @param string $method        The name of the method to call.
	 * @param int    $priority      Optional. The priority of the filter. Default 10.
	 * @param int    $accepted_args Optional. The number of arguments the function accepts. Default 1.
	 */
	public function add_filter( $hook, $method, $priority = 10, $accepted_args = 1 ) {
		add_filter( $hook, array( $this, $method ), $priority, $accepted_args );
	}

	/**
	 * Get the class name.
	 * @since 1.0.0
	 * @return string The class name.
	 */
	public function get_class_name() {
		return get_class( $this );
	}

	/**
	 * Nonce action constants
	 */
	const INPIPE_NONCE_REST_API         = 'wp_rest';
	const INPIPE_NONCE_ADMIN_SETTINGS   = 'inpipe_admin_settings';
	const INPIPE_NONCE_ADMIN_UTM        = 'inpipe_admin_utm';
	const INPIPE_NONCE_ADMIN_EVENTS     = 'inpipe_admin_events';
	const INPIPE_NONCE_TRACKING         = 'inpipe_tracking';
	const INPIPE_NONCE_UTM_DECODE       = 'inpipe_utm_decode';
	const INPIPE_NONCE_SUBSCRIPTION     = 'inpipe_subscription';
	const INPIPE_NONCE_PREMIUM_INSTALL  = 'inpipe_premium_install';
	const INPIPE_NONCE_PREMIUM_ROLLBACK = 'inpipe_premium_rollback';
	const INPIPE_NONCE_VERIFICATION     = 'inpipe_verification_nonce';
	const INPIPE_NONCE_ADMIN_GENERAL    = 'inpipe_admin_general';

	/**
	 * Transient key prefixes
	 */
	const INPIPE_TRANSIENT_TRACKING_NONCE = 'inpipe_tracking_nonce_';
	const INPIPE_TRANSIENT_API_NONCE      = 'inpipe_api_nonce_';
	const INPIPE_TRANSIENT_ADMIN_NONCE    = 'inpipe_admin_nonce_';

	/**
	 * Default nonce transient expiration (12 hours)
	 */
	const NONCE_TRANSIENT_EXPIRATION = 43200;

	/**
	 * Security window for different operations (in seconds)
	 */
	const SECURITY_WINDOW = array(
		'standard' => 86400,     // 24 hours (default).
		'admin'    => 3600,      // 1 hour for admin operations.
		'tracking' => 600,       // 10 minutes for tracking events.
		'api'      => 300,       // 5 minutes for API calls.
		'critical' => 60,         // 1 minute for critical operations.
	);

	/**
	 * Get a nonce transient key for preventing replay attacks
	 *
	 * @since 1.0.0
	 * @param string $nonce The nonce value.
	 * @param string $type The type of nonce ('tracking', 'api', 'admin').
	 * @return string The transient key.
	 */
	protected function get_nonce_transient_key( $nonce, $type = 'tracking' ) {
		switch ( $type ) {
			case 'api':
				$prefix = self::INPIPE_TRANSIENT_API_NONCE;
				break;
			case 'admin':
				$prefix = self::INPIPE_TRANSIENT_ADMIN_NONCE;
				break;
			case 'tracking':
			default:
				$prefix = self::INPIPE_TRANSIENT_TRACKING_NONCE;
				break;
		}

		return $prefix . md5( $nonce );
	}

	/**
	 * Set a nonce as used to prevent replay attacks
	 *
	 * @since 1.0.0
	 * @param string   $nonce The nonce value.
	 * @param string   $type The type of nonce ('tracking', 'api', 'admin').
	 * @param int|null $expiration Expiration time in seconds.
	 * @return bool True if the value was set, false otherwise.
	 */
	protected function mark_nonce_as_used( $nonce, $type = 'tracking', $expiration = null ) {
		$key = $this->get_nonce_transient_key( $nonce, $type );

		// If no expiration provided, use the default.
		if ( null === $expiration ) {
			$expiration = self::NONCE_TRANSIENT_EXPIRATION;
		}

		// Store current time as the value to track when it was used.
		return set_transient( $key, time(), $expiration );
	}

	/**
	 * Check if a nonce has been used before
	 *
	 * @since 1.0.0
	 * @param string $nonce The nonce value.
	 * @param string $type The type of nonce ('tracking', 'api', 'admin').
	 * @param int    $max_age Optional maximum age in seconds for valid nonces.
	 * @return bool True if nonce has been used, false otherwise.
	 */
	protected function is_nonce_used( $nonce, $type = 'tracking', $max_age = 0 ) {
		$key       = $this->get_nonce_transient_key( $nonce, $type );
		$used_time = get_transient( $key );

		// If the transient doesn't exist, the nonce hasn't been used.
		if ( false === $used_time ) {
			return false;
		}

		// If max_age is specified, check if the nonce use is older than max_age.
		if ( $max_age > 0 ) {
			$age = time() - (int) $used_time;
			if ( $age > $max_age ) {
				// Nonce use is too old, clean up the transient and consider it not used.
				delete_transient( $key );
				return false;
			}
		}

		return true;
	}

	/**
	 * Get security window for a specific operation type
	 *
	 * @since 1.0.0
	 * @param string $operation_type The type of operation.
	 * @return int Security window in seconds.
	 */
	protected function get_security_window( $operation_type = 'standard' ) {
		if ( isset( self::SECURITY_WINDOW[ $operation_type ] ) ) {
			return self::SECURITY_WINDOW[ $operation_type ];
		}
		return self::SECURITY_WINDOW['standard'];
	}

	/**
	 * Clean up old nonce transients
	 *
	 * This can be called periodically to manually clean up old nonce records
	 * WordPress will eventually clean these up, but this gives more control
	 *
	 * @since 1.0.0
	 * @param int $max_age Maximum age in seconds for transients to keep.
	 * @return int Number of transients deleted.
	 */
	public function cleanup_nonce_transients( $max_age = 86400 ) {
		global $wpdb;

		$prefixes = array(
			self::INPIPE_TRANSIENT_TRACKING_NONCE,
			self::INPIPE_TRANSIENT_API_NONCE,
			self::INPIPE_TRANSIENT_ADMIN_NONCE,
		);

		$count = 0;

		// Log start of cleanup if debug is enabled.
		// debug log removed for production

		foreach ( $prefixes as $prefix ) {
			// Get transient option names with our prefix.
			$options_table = $wpdb->options;
			$like          = $wpdb->esc_like( '_transient_' . $prefix ) . '%';
			
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$transients = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT option_name FROM {$options_table} WHERE option_name LIKE %s",
					$like
				)
			);

			// debug log removed for production

			foreach ( $transients as $transient ) {
				// Extract the actual transient name without the _transient_ prefix.
				$name = str_replace( '_transient_', '', $transient );

				// Get the transient value (used timestamp).
				$used_time = get_transient( $name );

				// If it's older than max_age, delete it.
				if ( false !== $used_time && ( time() - (int) $used_time ) > $max_age ) {
					delete_transient( $name );
					++$count;
				}
			}
		}

		// debug log removed for production
		return $count;
	}

	/**
	 * Schedule regular cleanup of nonce transients
	 *
	 * This should be called during plugin activation
	 *
	 * @since 1.0.0
	 * @return void.
	 */
	public function schedule_nonce_cleanup() {
		if ( ! wp_next_scheduled( 'inpipe_cleanup_nonce_transients' ) ) {
			wp_schedule_event( time(), 'daily', 'inpipe_cleanup_nonce_transients' );
		}
	}

	/**
	 * Register the cleanup hook
	 *
	 * This should be called during plugin initialization
	 *
	 * @since 1.0.0
	 * @return void.
	 */
	public function register_cleanup_hook() {
		add_action( 'inpipe_cleanup_nonce_transients', array( $this, 'cleanup_nonce_transients' ) );
	}

	/**
	 * Check admin permissions for API requests.
	 *
	 * Simplified method that primarily checks if the user has admin capabilities.
	 * For REST API requests, we rely on WordPress's built-in authentication.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @param bool            $prevent_replay Whether to prevent replay attacks.
	 * @param int             $max_age Optional maximum age in seconds for valid nonces.
	 * @param bool            $return_wp_error Whether to return WP_Error instead of boolean false on failure.
	 * @return bool|WP_Error Whether the user has permission to access the endpoint.
	 */
	public function check_admin_permissions( $request, $prevent_replay = false, $max_age = 0, $return_wp_error = true ) {
		// Check if user has admin capabilities
		if ( ! current_user_can( 'manage_options' ) ) {
			if ( $return_wp_error ) {
				return new WP_Error(
					'rest_forbidden',
					__( 'You do not have permission to access this endpoint.', 'inpipe-by-seresa' ),
					array( 'status' => 403 )
				);
			}
			return false;
		}

		// Additional security for REST API requests (already handled by WordPress)
		// We just log the attempt for debugging purposes
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			inpipe_debug_log( 'Admin permission check passed: User has manage_options capability' );
		}

		return true;
	}

	/**
	 * REST API permission callback for standard admin endpoints
	 *
	 * This is a convenience method to use directly with register_rest_route
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return boolean|WP_Error True if user has permissions, WP_Error otherwise.
	 */
	public function rest_api_permission_callback( $request ) {
		return $this->check_admin_permissions(
			$request,
			true,
			$this->get_security_window( 'admin' ),
			true
		);
	}

	/**
	 * REST API permission callback for tracking endpoints
	 *
	 * This is a convenience method for endpoints that handle tracking data
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return boolean|WP_Error True if correctly authenticated, WP_Error otherwise.
	 */
	public function tracking_permission_callback( $request ) {
		// Allow tracking from anyone with valid API key.
		$api_key = $request->get_header( 'X-API-Key' );

		if ( empty( $api_key ) ) {
			return new WP_Error(
				'missing_api_key',
				__( 'Missing API key.', 'inpipe-by-seresa' ),
				array( 'status' => 401 )
			);
		}

		// Validate API key (implement your own method).
		if ( ! $this->validate_api_key( $api_key ) ) {
			return new WP_Error(
				'invalid_api_key',
				__( 'Invalid API key.', 'inpipe-by-seresa' ),
				array( 'status' => 401 )
			);
		}

		// Check for replay attacks.
		$nonce = $request->get_header( 'X-Request-Nonce' );
		if ( ! empty( $nonce ) ) {
			if ( $this->is_nonce_used( $nonce, 'tracking', $this->get_security_window( 'tracking' ) ) ) {
				return new WP_Error(
					'duplicate_request',
					__( 'This request has already been processed.', 'inpipe-by-seresa' ),
					array( 'status' => 429 )
				);
			}

			// Mark this nonce as used.
			$this->mark_nonce_as_used( $nonce, 'tracking' );
		}

		return true;
	}

	/**
	 * REST API permission callback for critical operations
	 *
	 * This is a convenience method for endpoints that handle sensitive operations
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return boolean|WP_Error True if user has permissions, WP_Error otherwise.
	 */
	public function critical_permission_callback( $request ) {
		// Check for admin capabilities first.
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to perform this operation.', 'inpipe-by-seresa' ),
				array( 'status' => 403 )
			);
		}

		// Verify nonce with a very short window.
		$nonce = $request->get_header( 'X-WP-Nonce' );

		if ( empty( $nonce ) ) {
			return new WP_Error(
				'rest_missing_nonce',
				__( 'Missing authentication token.', 'inpipe-by-seresa' ),
				array( 'status' => 401 )
			);
		}

		if ( ! wp_verify_nonce( $nonce, self::INPIPE_NONCE_REST_API ) ) {
			return new WP_Error(
				'rest_invalid_nonce',
				__( 'Invalid authentication token.', 'inpipe-by-seresa' ),
				array( 'status' => 401 )
			);
		}

		// Always prevent replay attacks for critical operations.
		if ( $this->is_nonce_used( $nonce, 'api', $this->get_security_window( 'critical' ) ) ) {
			// debug log removed for production
			return new WP_Error(
				'rest_nonce_reused',
				__( 'This request has already been processed.', 'inpipe-by-seresa' ),
				array( 'status' => 429 )
			);
		}


		// Mark this nonce as used.
		$this->mark_nonce_as_used( $nonce, 'api' );

		return true;
	}

	/**
	 * Validate API key
	 *
	 * @since 1.0.0
	 * @param string $api_key The API key to validate.
	 * @return bool True if valid, false otherwise.
	 */
	protected function validate_api_key( $api_key ) {
		// This is a placeholder - implement your actual validation.
		$stored_key = get_option( 'inpipe_api_key' );
		return $stored_key && $stored_key === $api_key;
	}
}
