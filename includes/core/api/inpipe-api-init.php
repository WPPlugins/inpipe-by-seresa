<?php
/**
 * Initialize API endpoints for InPipe.
 *
 * Handles the loading and registration of both free and premium API endpoints.
 * Uses the Status Manager for premium detection through the inpipe_is_premium_active() function.
 *
 * @package InPipe
 * @subpackage Core
 * @author Seresa
 * @license GPL-2.0+
 * @since 1.0.0
 * @since 1.0.1 Updated to use unified premium detection via Status Manager
 * @since 1.0.2 Updated premium class file path and class name to InPipe_Premium_API_Endpoints
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin directory if not already defined
if ( ! defined( 'INPIPE_PLUGIN_DIR' ) ) {
	// Get the absolute path to the plugin directory
	if ( defined( 'INPIPE_PATH' ) ) {
		define( 'INPIPE_PLUGIN_DIR', INPIPE_PATH );
	} else {
		define( 'INPIPE_PLUGIN_DIR', plugin_dir_path( dirname( dirname( __DIR__ ) ) ) );
	}
}

/**
 * Initialize API endpoints
 *
 * This function loads and initializes the appropriate API endpoint classes
 * based on whether the premium version is active or not. Uses the Status Manager's
 * inpipe_is_premium_active() function to determine if premium features are available.
 *
 * @since 1.0.0
 * @since 1.0.1 Updated to use unified premium detection via Status Manager
 * @since 1.0.2 Updated premium class path and name
 * @return object|null The API endpoints instance or null on failure.
 */
function inpipe_init_api_endpoints() {
	// debug log removed for production

	$premium_instance = null;

	try {
		// Prepare file paths
		$interface_file = __DIR__ . '/interface-inpipe-api-endpoints.php';
		$base_file      = __DIR__ . '/class-inpipe-api-endpoints-base.php';
		$free_file      = __DIR__ . '/class-inpipe-api-endpoints-free.php';

		// Check if required files exist.
		// These are files bundled with the plugin, so file_exists() is correct here;
		// WP_Filesystem is for writing/remote operations and can hard-fail on
		// credential-restricted hosts, which would prevent all routes from registering.
		if ( ! file_exists( $interface_file ) ) {
			// debug log removed for production
			return null;
		}

		if ( ! file_exists( $base_file ) ) {
			// debug log removed for production
			return null;
		}

		if ( ! file_exists( $free_file ) ) {
			// debug log removed for production
			return null;
		}

		// Include required files
		require_once $interface_file;
		require_once $base_file;
		require_once $free_file;

		// Add new manager classes
		require_once INPIPE_PLUGIN_DIR . 'includes/free/premium-upgrade/class-inpipe-subscription-manager.php';
		require_once INPIPE_PLUGIN_DIR . 'includes/free/premium-upgrade/class-inpipe-install-manager.php';

		// Load required classes for API endpoints
		require_once INPIPE_PLUGIN_DIR . 'includes/core/utils/class-inpipe-logger.php';
		require_once INPIPE_PLUGIN_DIR . 'includes/core/class-inpipe-settings-manager.php';
		// Always initialize the free endpoints
		$free_instance = InPipe_API_Endpoints_Free::get_instance();

		// debug log removed for production

		// If premium is active, also initialize premium endpoints
		// Updated to use unified Status Manager premium detection (1.0.1)
		// This ensures consistent premium detection across the plugin
		$premium_active = InPipe_Status_Manager::inpipe_is_premium_active();
		// debug log removed for production
		if ( $premium_active ) {
			// debug log removed for production

			$premium_file = dirname( __DIR__, 3 ) . '/includes/premium/api/class-inpipe-premium-api-endpoints.php';

			// Load the premium endpoints class if it exists
			// @since 1.0.1 Ensure consistent premium class detection
			if ( file_exists( $premium_file ) ) {
				require_once $premium_file;
				$premium_instance = InPipe_Premium_API_Endpoints::get_instance();

				// Initialize premium components
				// @since 1.0.1 Added unified premium detection check for component initialization
				if ( method_exists( $premium_instance, 'initialize_premium_components' ) ) {
					$premium_instance->initialize_premium_components();
				}

				// Register premium routes
				// debug log removed for production
				add_action( 'rest_api_init', array( $premium_instance, 'register_routes' ) );

				// debug log removed for production
			}
			// debug log removed for production
		}

		// Register free routes
		// debug log removed for production
		add_action( 'rest_api_init', array( $free_instance, 'register_routes' ) );

		// Register the External UTM API (key-gated, separate namespace surface).
		$external_file = __DIR__ . '/external/class-inpipe-api-endpoints-external.php';
		if ( file_exists( $external_file ) ) {
			require_once $external_file;
			$external_instance = new InPipe_API_Endpoints_External();
			add_action( 'rest_api_init', array( $external_instance, 'register_routes' ) );
			// debug log removed for production
		}

		// Return the premium instance if available, otherwise the free instance
		return $premium_instance ? $premium_instance : $free_instance;

	} catch ( \Throwable $e ) {
		// debug log removed for production
		return null;
	}
}

// Initialize endpoints when WordPress loads
add_action( 'plugins_loaded', 'inpipe_init_api_endpoints', 20 );

/**
 * Get API instance
 *
 * Helper function to get the API instance from anywhere in the plugin
 *
 * @since 1.0.0
 * @return object|null The API instance or null if not initialized
 */
function inpipe_get_api_instance() {
	static $initialized = false;
	static $api_instance = null;

	// Use a separate flag so a failed init (null) is not retried on every call.
	if ( ! $initialized ) {
		$api_instance = inpipe_init_api_endpoints();
		$initialized  = true;
	}

	return $api_instance;
}
