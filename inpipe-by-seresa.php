<?php
/**
 * Plugin Name: inPIPE by Seresa
 * Plugin URI: https://seresa.io/wordpress-plugin
 * Description: Captures, stores, and decodes UTM parameters for enhanced results in Google Analytics, Facebook Ads, and other platforms. Integrates with the dataLayer and supports standard and encoded UTM codes.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.3
 * Tested up to: 6.8
 * Author: Seresa.io
 * Author URI: https://seresa.io
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: inpipe-by-seresa
 * Domain Path: /languages
 *
 * @package InPipe
 * @author Seresa
 * @license GPL-2.0+
 * @link https://seresa.io
 * @since 1.0.0
 */
/*
 * The following functions are intentionally placed outside of a class structure:
 *
 * 1. These utility and initialization functions need global accessibility
 * 2. Some functions must execute before any classes are initialized
 * 3. These bootstrap functions integrate with WordPress hooks and lifecycle
 * 4. They provide critical functionality for plugin setup and requirements checking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants FIRST
define( 'INPIPE_VERSION', '1.0.0' );
define( 'INPIPE_DB_VERSION', '1.0.0' );
define( 'INPIPE_PATH', plugin_dir_path( __FILE__ ) );
define( 'INPIPE_URL', plugin_dir_url( __FILE__ ) );

/**
 * Validate critical plugin files before initialization.
 *
 * @since 1.0.0
 * @return array Array of missing files, empty if all files exist.
 */
function inpipe_validate_critical_files() {
    $critical_files = array(
        // Core files (absolutely required)
        'Base Handler'        => INPIPE_PATH . 'includes/core/class-inpipe-base-handler.php',
        'Settings Manager'    => INPIPE_PATH . 'includes/core/class-inpipe-settings-manager.php',
        'UTM Decoder'        => INPIPE_PATH . 'includes/core/class-inpipe-utm-decoder.php',
        'Vue Admin'          => INPIPE_PATH . 'includes/core/class-inpipe-vue-admin.php',
        'DB Helper'          => INPIPE_PATH . 'includes/core/class-inpipe-db-helper.php',
        
        // Utils (required early)
        'Utils'              => INPIPE_PATH . 'includes/core/utils/inpipe-utils.php',
        'Logger'             => INPIPE_PATH . 'includes/core/utils/class-inpipe-logger.php',
        
        // API (required for functionality)
        'API Init'           => INPIPE_PATH . 'includes/core/api/inpipe-api-init.php',
        'API Endpoints Base' => INPIPE_PATH . 'includes/core/api/class-inpipe-api-endpoints-base.php',
        'API Endpoints Free' => INPIPE_PATH . 'includes/core/api/class-inpipe-api-endpoints-free.php',
        
        // Vue translations (required for admin)
        'Vue Translations'   => INPIPE_PATH . 'includes/core/vue/inpipe-vue-translations.php',
        
        // Free version essentials
        'Install Script'     => INPIPE_PATH . 'includes/free/install.php',
        
        // Premium upgrade system (required for free version)
        'Premium Loader'     => INPIPE_PATH . 'includes/free/premium-upgrade/class-inpipe-premium-loader.php',
        'Package Installer'  => INPIPE_PATH . 'includes/free/premium-upgrade/class-inpipe-package-installer.php',
        'Subscription Verifier' => INPIPE_PATH . 'includes/free/premium-upgrade/class-inpipe-simple-subscription-verifier.php',
    );

    $missing_files = array();

    global $wp_filesystem;
    if ( empty( $wp_filesystem ) ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        WP_Filesystem();
    }

    foreach ( $critical_files as $name => $file_path ) {
        if ( ! $wp_filesystem || ! $wp_filesystem->exists( $file_path ) ) {
            $missing_files[] = $name;
        }
    }

    return $missing_files;
}

// Validate critical files BEFORE loading anything
$inclusion_failures = inpipe_validate_critical_files();

// DEBUG_START
if ( ! empty( $inclusion_failures ) ) {
    // Use simple WordPress admin notice since utils aren't loaded yet
    add_action( 'admin_notices', function() use ( $inclusion_failures ) {
        $error_message = sprintf(
            /* translators: %s: list of missing components */
            __( 'InPipe Plugin Error: Missing critical files - %s. Please reinstall the plugin or contact support.', 'inpipe-by-seresa' ),
            implode( ', ', $inclusion_failures )
        );
        
        echo '<div class="notice notice-error is-dismissible">';
        echo '<p><strong>' . esc_html( $error_message ) . '</strong></p>';
        echo '</div>';
    });
    
    // Log the error if error_log is available
    if ( function_exists( 'error_log' ) ) {
        error_log( 'InPipe Plugin: Missing critical files - ' . implode( ', ', $inclusion_failures ) );
    }
    
    // Stop plugin execution
    return;
}
// DEBUG_END

// Load utils SECOND
require_once path_join( INPIPE_PATH, 'includes/core/utils/inpipe-utils.php' );

// Hook THIRD
add_action( 'admin_notices', 'inpipe_display_queued_notices' );

if ( ! inpipe_requirements_met() ) {
	// Stop plugin execution if requirements are not met.
	add_action(
		'admin_init',
		function () {
			deactivate_plugins( plugin_basename( __FILE__ ) );
		}
	);
	return;
}

// Include utility functions and core classes
require_once path_join( INPIPE_PATH, 'includes/core/utils/class-inpipe-logger.php' );

define( 'INPIPE_BASENAME', plugin_basename( __FILE__ ) );
define( 'INPIPE_FILE', __FILE__ );
define( 'INPIPE_FREE', true );
define( 'INPIPE_PREMIUM_PATH', plugin_dir_path( dirname( INPIPE_FILE ) ) . 'inpipe-premium/' );
define( 'INPIPE_PREMIUM_FILE', 'inpipe-premium/inpipe-premium.php' );
// DEBUG_START
define( 'INPIPE_DEV_MODE', false );  // Set to true during development.
// DEBUG_END

// Core includes
require_once plugin_dir_path( __FILE__ ) . 'includes/core/class-inpipe-base-handler.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/core/class-inpipe-settings-manager.php';

// Initialize WordPress filesystem
global $wp_filesystem;
if ( empty( $wp_filesystem ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	WP_Filesystem();
}

// Check if premium functions exist
$premium_functions_path = plugin_dir_path( __FILE__ ) . 'includes/premium/premium-functions.php';

// Check if premium functions file exists using WP_Filesystem
if ( $wp_filesystem && $wp_filesystem->exists( $premium_functions_path ) ) {
	require_once $premium_functions_path;
}

// Fallback definition for premium active function if it doesn't exist
if ( ! function_exists( 'inpipe_is_premium_active' ) ) {
	function inpipe_is_premium_active() {
		// This is a fallback definition when premium-functions.php is not available
		return defined( 'INPIPE_PREMIUM_ACTIVE' ) ? INPIPE_PREMIUM_ACTIVE : false;
	}
}

// New API structure - load the API initialization file
require_once plugin_dir_path( __FILE__ ) . 'includes/core/api/inpipe-api-init.php';

require_once plugin_dir_path( __FILE__ ) . 'includes/core/class-inpipe-utm-decoder.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/free/premium-upgrade/class-inpipe-simple-subscription-verifier.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/core/class-inpipe-vue-admin.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/free/premium-upgrade/class-inpipe-premium-loader.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/free/premium-upgrade/class-inpipe-package-installer.php'; // ← Downloads premium
require_once plugin_dir_path( __FILE__ ) . 'includes/core/class-inpipe-db-helper.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/core/vue/inpipe-vue-translations.php';

// Upgrade tools (only needed by free users).
// Only load if premium is not active.
if ( ! defined( 'INPIPE_PREMIUM_ACTIVE' ) ) {
	require_once plugin_dir_path( __FILE__ ) . 'includes/free/premium-upgrade/class-inpipe-backup-manager.php';  // ← Backup before upgrade
	require_once plugin_dir_path( __FILE__ ) . 'includes/free/premium-upgrade/class-inpipe-premium-integrator.php'; // ← Installs premium
	require_once plugin_dir_path( __FILE__ ) . 'includes/free/premium-upgrade/class-inpipe-premium-handler.php'; // ← Manages process
}

// Install script (for activation)
require_once plugin_dir_path( __FILE__ ) . 'includes/free/install.php';

/**
 * Check and run database upgrades using WordPress standard approach
 * 
 * @since 1.0.0
 */
function inpipe_check_database_version() {
    $current_db_version = get_option('inpipe_db_version', '0.0.0');
    
    // Only run if version differs
    if (version_compare($current_db_version, INPIPE_DB_VERSION, '<')) {
        // The install.php file already handles this with dbDelta()
        if (function_exists('inpipe_maybe_upgrade_db')) {
            inpipe_maybe_upgrade_db();
        }
    }
}

// Hook the upgrade check to admin_init (WordPress standard)
add_action('admin_init', 'inpipe_check_database_version');

// Simplified maintenance mode for premium upgrades only
add_action(
    'template_redirect', 
    function () {
        // Only for premium upgrade process, not database schema changes
        if (get_transient('inpipe_premium_upgrading') && 
            !current_user_can('manage_options') && 
            !wp_doing_cron()) {
            wp_die(
                esc_html__("We're currently upgrading to premium. Please check back shortly.", 'inpipe-by-seresa'),
                esc_html__('Premium Upgrade In Progress', 'inpipe-by-seresa'),
                503
            );
        }
    }
);

// DEBUG_START
add_action(
	'init',
	function () {
		inpipe_debug_log( 'REST API Base: ' . rest_get_url_prefix() );
		inpipe_debug_log( 'Permalinks enabled: ' . ( get_option( 'permalink_structure' ) ? 'Yes' : 'No' ) );
	}
);
// DEBUG_END

/**
 * Enforce minimum requirements for inPIPE plugin.
 *
 * Checks if the server environment meets the minimum requirements
 * for running the inPIPE plugin, including PHP version, WordPress version,
 * and REST API support. Displays admin notices if requirements are not met.
 *
 * @since 1.0.0
 * @return bool True if all requirements are met, false otherwise.
 */
function inpipe_requirements_met() {
	$inpipe_min_php     = '8.3';
	$inpipe_min_wp      = '6.4';
	$inpipe_php_version = PHP_VERSION;
	$inpipe_wp_version  = get_bloginfo( 'version' );
	$rest_active        = ( function_exists( 'rest_get_url_prefix' ) && get_option( 'permalink_structure' ) && class_exists( 'WP_REST_Server' ) );

	$inpipe_errors = array();

	if ( version_compare( $inpipe_php_version, $inpipe_min_php, '<' ) ) {
		$inpipe_errors[] = sprintf(
			/* translators: 1: Required PHP version, 2: Current PHP version */
			__( 'PHP %1$s+ required (your version: %2$s)', 'inpipe-by-seresa' ),
			$inpipe_min_php,
			$inpipe_php_version
		);
	}
	if ( version_compare( $inpipe_wp_version, $inpipe_min_wp, '<' ) ) {
		$inpipe_errors[] = sprintf(
			/* translators: 1: Required WP version, 2: Current WP version */
			__( 'WordPress %1$s+ required (your version: %2$s)', 'inpipe-by-seresa' ),
			$inpipe_min_wp,
			$inpipe_wp_version
		);
	}
	if ( ! $rest_active ) {
		$inpipe_errors[] = __( 'WordPress REST API must be enabled (pretty permalinks and REST API support required)', 'inpipe-by-seresa' );
	}

	if ( ! empty( $inpipe_errors ) ) {
		$context = array(
			'php_version'        => $inpipe_php_version,
			'wp_version'         => $inpipe_wp_version,
			'permalinks_enabled' => (bool) get_option( 'permalink_structure' ),
		);

		// phpcs:ignore WordPress.WP.Hooks.AlwaysUseNamedFunction -- Inline closure needed for variable scope
		add_action(
			'admin_notices',
			function () use ( $inpipe_errors, $context ) {
				inpipe_display_requirement_errors( $inpipe_errors, $context );
			}
		);
		return false;
	}
	return true;
}

/**
 * Main plugin class.
 *
 * Core plugin class responsible for initializing the plugin,
 * managing hooks, loading components, and handling all primary
 * plugin functionality. Implemented as a singleton for consistency.
 *
 * @since 1.0.0
 */
class InPipe_Plugin extends InPipe_Base_Handler {
	private static $instance       = null;
	private $admin                 = null;
	private $settings_manager      = null;
	private $utm_decoder           = null;
	private $utm_logs              = null;
	private $logger                = null;
	private $premium_loader        = null;
	private $premium_active        = false;
	private $subscription_verifier = null; // Added this for the new subscription verifier.
	private $connections_manager   = null;
	private $event_collector       = null;
	private $event_receiver        = null;
	private $event_sender          = null;
	private $event_usage_manager   = null;
	private $backup_manager        = null;
	private $vue_admin             = null;

	/**
	 * Get singleton instance.
	 *
	 * @return InPipe_Plugin The singleton instance.
	 * @since 1.0.0 
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		try {
			// Load core files.
			$this->load_core_files();

			// Load environment-specific components.
			$this->load_settings_manager();

			// Check premium status before we go further.
			$this->premium_loader = InPipe_Premium_Loader::get_instance();
			$this->premium_active = $this->premium_loader->is_premium_active();

			// Initialize hooks.
			$this->init_hooks();
		}
		// DEBUG_START
		catch ( Exception $e ) {
			error_log( 'INPIPE_PLUGIN: Exception during initialization: ' . $e->getMessage() );
		}
		// DEBUG_END
		catch ( Exception $e ) {
			// Non-fatal: Plugin initialization continues with fallback behavior
			// This catch prevents plugin errors from breaking the entire WordPress site
			return;
		}
	}

	/**
	 * Load core files required for plugin operation.
	 *
	 * @since 1.0.0 
	 */
	private function load_core_files() {
		// Include core dependencies
		require_once INPIPE_PATH . 'includes/core/class-inpipe-base-handler.php';
		require_once INPIPE_PATH . 'includes/core/class-inpipe-settings-manager.php';
		require_once INPIPE_PATH . 'includes/core/class-inpipe-utm-decoder.php';
		require_once INPIPE_PATH . 'includes/core/class-inpipe-vue-admin.php';
		require_once INPIPE_PATH . 'includes/core/utils/inpipe-utils.php';

		// Load premium loader
		require_once INPIPE_PATH . 'includes/free/premium-upgrade/class-inpipe-premium-loader.php';

		// Load API initialization files
		require_once INPIPE_PATH . 'includes/core/api/inpipe-api-init.php';
	}

	/**
	 * Load settings manager.
	 *
	 * @since 1.0.0 
	 */
	private function load_settings_manager() {
		if ( class_exists( 'InPipe_Settings_Manager' ) ) {
			$this->settings_manager = new InPipe_Settings_Manager();
		}
		// DEBUG_START
		else {
			error_log( 'INPIPE_PLUGIN: InPipe_Settings_Manager class not found' );
		}
		// DEBUG_END
	}
	/**
	 * Initialize hooks.
	 *
	 * @since 1.0.0 
	 */
	private function init_hooks() {
		// REST API is now initialized via inpipe-api-init.php

		// Add REST API authentication filter for public endpoints
		add_filter(
			'rest_authentication_errors',
			function ( $result ) {
				// If a previous authentication check was applied, pass that result through
				if ( true === $result || is_wp_error( $result ) ) {
					return $result;
				}

				// Check if this is the inpipe-decode-utm-code endpoint
				$current_url = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
				if ( strpos( $current_url, '/wp-json/inpipe/v1/inpipe-decode-utm-code' ) !== false ) {
					return true; // Allow access to this endpoint
				}

				return $result;
			}
		);

		// Plugin lifecycle hooks.
		register_activation_hook( INPIPE_FILE, array( $this, 'inpipe_activate' ) );
		register_deactivation_hook( INPIPE_FILE, array( $this, 'inpipe_deactivate' ) );
		register_uninstall_hook( INPIPE_FILE, array( 'InPipe_Plugin', 'inpipe_uninstall' ) );

		// Add Settings link in plugins page
		add_filter( 'plugin_action_links_' . plugin_basename( INPIPE_FILE ), array( $this, 'add_action_links' ) );

		// Core WordPress hooks.
		add_action( 'init', array( $this, 'load_components' ) );

		// Hook the Vue translation function.
		add_action( 'admin_enqueue_scripts', 'inpipe_by_seresa_localize_vue_admin' );

		// Frontend script loading (for premium version).
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );

		// Handle plugin upgrades.
		add_action(
			'upgrader_process_complete',
			function ( $upgrader, $options ) {
				if ( $options['action'] === 'update' && $options['type'] === 'plugin' ) {
					$this->safe_log( 'info', 'upgrade', 'Plugin upgrade completed' );
				}
			},
			10,
			2
		);
	}

	/**
	 * Plugin activation.
	 *
	 * @since 1.0.0 
	 */
	public function inpipe_activate() {

		// DEBUG_START
		// Activation hook comprehensive logging.
		error_log( 'INPIPE_DEBUG: ========== ACTIVATION PROCESS START ==========' );
		error_log( 'INPIPE_DEBUG: Current PHP Version: ' . PHP_VERSION );
		error_log( 'INPIPE_DEBUG: WordPress Version: ' . get_bloginfo( 'version' ) );
		error_log( 'INPIPE_DEBUG: INPIPE_PATH: ' . INPIPE_PATH );
		// DEBUG_END

		// Force delete any existing transients that might block table creation.
		delete_transient( 'inpipe_tables_created_' . INPIPE_DB_VERSION );
		wp_cache_flush();

		// DEBUG_START
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_reporting( E_ALL );
			ini_set( 'display_errors', 1 );
		}
		// DEBUG_END

		// Check install script.
		$install_path = INPIPE_PATH . 'includes/free/install.php';

		// DEBUG_START
		error_log( 'INPIPE_DEBUG: Checking install script path: ' . $install_path );
		// DEBUG_END

		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		if ( $wp_filesystem && ! $wp_filesystem->exists( $install_path ) ) {
			// DEBUG_START
			error_log( 'INPIPE_DEBUG: CRITICAL - Install script NOT FOUND' );
			// DEBUG_END
			return;
		}

		// Attempt to load install script.
		try {
			include_once $install_path;
			// DEBUG_START
			error_log( 'INPIPE_DEBUG: Install script successfully loaded' );
			// DEBUG_END
		} catch ( Exception $e ) {
			// DEBUG_START
			error_log( 'INPIPE_DEBUG: EXCEPTION loading install script: ' . $e->getMessage() );
			// DEBUG_END
			return;
		}

		if ( ! function_exists( 'inpipe_create_tables' ) ) {
			// DEBUG_START
			error_log( 'INPIPE_DEBUG: CRITICAL - inpipe_create_tables function NOT DEFINED' );
			// DEBUG_END
			return;
		}

		// Create database tables using WordPress dbDelta() - already handles upgrades
		// DEBUG_START
		error_log( 'INPIPE_DEBUG: Attempting to create tables' );
		// DEBUG_END

		$result = inpipe_create_tables();

		if ( ! $result ) {
			// DEBUG_START
			global $wpdb;
			error_log( 'INPIPE_DEBUG: TABLE CREATION FAILED' );
			error_log( 'INPIPE_DEBUG: Last MySQL Error: ' . $wpdb->last_error );
			error_log( 'INPIPE_DEBUG: Last Query: ' . $wpdb->last_query );
			// DEBUG_END

			// Queue admin notice using utility function
			inpipe_queue_admin_notice(
				__( 'InPipe Plugin: Database Setup Failed', 'inpipe-by-seresa' ),
				'error',
				array(
					'errors' => array(
						__( 'Failed to create database tables during activation.', 'inpipe-by-seresa' ),
						__( 'Please check error logs for details.', 'inpipe-by-seresa' )
					),
					'help_text' => esc_html__( 'This usually indicates a database permission issue. Contact your hosting provider if the problem persists.', 'inpipe-by-seresa' )
				)
			);

			return;
		}
		// DEBUG_START
		error_log( 'INPIPE_DEBUG: Tables created successfully' );
		// DEBUG_END

		// Schedule nonce cleanup.
		$this->schedule_nonce_cleanup();

		// Call set_default_options only after tables are created.
		$this->set_default_options();

		// DEBUG_START
		error_log( 'INPIPE_DEBUG: ========== ACTIVATION PROCESS COMPLETE ==========' );
		// DEBUG_END
	}

	/**
	 * Set default options.
	 
	 * @since 1.0.0 
	 */
	private function set_default_options() {
		// DEBUG_START
		error_log( 'INPIPE_DEBUG: Setting default options' );
		// DEBUG_END

		$defaults = array(
			'inpipe_subscription_log_retention_days' => 180,
			'inpipe_log_utm_decoding'                => '1',
			'inpipe_anonymize_ip'                    => '1',
		);

		// Premium options if appropriate.
		if ( $this->premium_active ) {
			$premium_defaults = array(
				'inpipe_batch_size'         => 50,
				'inpipe_batch_interval'     => 300,
				'inpipe_retry_limit'        => 3,
				'inpipe_utm_log_retention'  => 30,
				'inpipe_log_retention_days' => 30,
			);
			$defaults         = array_merge( $defaults, $premium_defaults );
		}
		// DEBUG_START
		error_log( 'INPIPE_DEBUG: Default options to set: ' . wp_json_encode( $defaults ) );
		// DEBUG_END

		foreach ( $defaults as $option => $value ) {
			// DEBUG_START
			error_log( "INPIPE_DEBUG: Setting option $option to $value" );
			// DEBUG_END
			add_option( $option, $value );
		}

		// Generate API key if not exists.
		if ( ! get_option( 'inpipe_api_key' ) ) {
			$api_key = wp_generate_password( 32, true, true );
			// DEBUG_START
			error_log( 'INPIPE_DEBUG: Generating new API key' );
			// DEBUG_END
			update_option( 'inpipe_api_key', $api_key );
		}
		// DEBUG_START
		error_log( 'INPIPE_DEBUG: Default options set successfully' );
		// DEBUG_END
	}

	/**
	 * Plugin deactivation.
	 *
	 * @since 1.0.0 
	 */
	public function inpipe_deactivate() {
		// Clear scheduled events.
		wp_clear_scheduled_hook( 'inpipe_daily_cleanup' );

		// Clear premium scheduled events if premium is active.
		if ( $this->premium_active ) {
			wp_clear_scheduled_hook( 'inpipe_send_events' );
			wp_clear_scheduled_hook( 'inpipe_cleanup_logs' );
			wp_clear_scheduled_hook( 'inpipe_cleanup_queue' );
			wp_clear_scheduled_hook( 'inpipe_utm_logs_cleanup' );
		}

		// Remove configuration flag.
		delete_option( 'inpipe_is_configured' );

		// Log deactivation.
		$this->safe_log( 'info', 'plugin_deactivation', 'InPipe plugin deactivated' );
	}

	/**
	 * Plugin uninstall.
	 *
	 * @since 1.0.0 
	 */
	public static function inpipe_uninstall() {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			exit;
		}

		// Check if premium is active - don't remove shared tables if premium is active.
		$premium_active = defined( 'INPIPE_PREMIUM_ACTIVE' ) && INPIPE_PREMIUM_ACTIVE;

		if ( ! $premium_active ) {
			// Clean up database - Remove all tables
			if ( function_exists( 'inpipe_cleanup_tables' ) ) {
				inpipe_cleanup_tables();
			}

			// Remove options - free version only options.
			$options = array(
				'inpipe_version',
				'inpipe_db_version',
				'inpipe_api_key',
				'inpipe_is_configured',
				'inpipe_subscription_log_retention_days',
				'inpipe_log_utm_decoding',
				'inpipe_anonymize_ip',
				'inpipe_verification_data',
			);

			foreach ( $options as $option ) {
				delete_option( $option );
			}
		}
	}

	/**
	 * Load plugin components.
	 *
	 * @since 1.0.0 
	 */
	public function load_components() {
		// Check if premium is active.
		$this->premium_active = $this->premium_loader->is_premium_active();

		// Initialize Vue Admin
		if ( class_exists( 'InPipe_Vue_Admin' ) ) {
			try {
				$this->vue_admin = new InPipe_Vue_Admin( $this->settings_manager );
				inpipe_debug_log( 'Vue Admin initialized successfully' );
			} catch ( Exception $e ) {
				inpipe_debug_log( 'Failed to initialize Vue Admin', $e->getMessage() );
			}
		}

		// Always load UTM decoder.
		$this->utm_decoder = InPipe_UTM_Decoder::get_instance();

		// Initialize logger if it's available in premium.
		if ( $this->premium_active && class_exists( 'InPipe_Logger' ) ) {
			try {
				$this->logger = new InPipe_Logger();
			} catch ( Exception $e ) {
				// DEBUG_START
				inpipe_debug_log( 'Failed to initialize Logger', $e->getMessage() );
				// DEBUG_END
				$this->logger = null;
			}
		}

		// Only initialize UTM Logs if it exists and premium is active.
		if ( $this->premium_active && class_exists( 'InPipe_UTM_Logs' ) ) {
			try {
				$this->utm_logs = InPipe_UTM_Logs::get_instance();
				inpipe_debug_log( 'UTM Logs initialized successfully' );
			} catch ( Exception $e ) {
				inpipe_debug_log( 'Failed to initialize UTM Logs', $e->getMessage() );
			}
		}

		// Only load premium components if premium is active.
		if ( $this->premium_active ) {
			// DEBUG_START	
			inpipe_debug_log( 'Loading Premium Components' );
			// DEBUG_END
			$this->load_premium_components();
		} else {
			// DEBUG_START	
			inpipe_debug_log( 'Skipping Premium Components - Non-Premium Installation' );
			// DEBUG_END

			// Check for premium plugin files but not activated.
			// WordPress.org Compliance: Detection only - no premium promotion or upselling.
			// NOTE: This is purely for user experience - detecting already-installed premium files
			// and helping users activate them. No premium functionality is loaded in free version.
			add_action(
				'admin_init',
				function () {
					// Ensure WP_Filesystem is available in this function scope.
					// (anonymous functions don't inherit the earlier global initialization).
					global $wp_filesystem;
					if ( empty( $wp_filesystem ) ) {
						require_once ABSPATH . 'wp-admin/includes/file.php';
						WP_Filesystem();
					}
					if ( $wp_filesystem && $wp_filesystem->exists( INPIPE_PATH . 'inpipe-premium/inpipe-premium.php' ) &&
					! is_plugin_active( 'inpipe-premium/inpipe-premium.php' ) ) {
						inpipe_queue_admin_notice(
							__( 'InPipe Premium Available', 'inpipe-by-seresa' ),
							'warning',
							array(
								'help_text' => __( 'Premium extension is installed but not activated.', 'inpipe-by-seresa' ),
								'actions' => array(
									array(
										'text' => __( 'Activate Premium', 'inpipe-by-seresa' ),
										'url'  => admin_url( 'plugins.php' )
									)
								)
							)
						);
					}
				}
			);
		}
	}

	/**
	 * Load premium components.
	 *
	 * @since 1.0.0 
	 */
	private function load_premium_components() {
		try {
			// Initialize connections manager if class exists.
			if ( class_exists( 'InPipe_Connections_Manager' ) ) {
				$this->connections_manager = new InPipe_Connections_Manager( $this->logger, $this->settings_manager );
				// DEBUG_START
				inpipe_debug_log( 'Connections Manager initialized' );
				// DEBUG_END
			}

			// Initialize Event components if classes exist.
			if ( class_exists( 'InPipe_Event_Collector' ) ) {
				$this->event_collector = new InPipe_Event_Collector();
				// DEBUG_START
				inpipe_debug_log( 'Event Collector initialized' );
				// DEBUG_END
			}

			if ( class_exists( 'InPipe_Event_Receiver' ) ) {
				// Fallback logger if primary logger fails.
				$logger = $this->logger ? $this->logger : null;

				if ( $logger ) {
					$this->event_receiver = new InPipe_Event_Receiver(
						$logger,
						$this->settings_manager
					);
					// DEBUG_START
					inpipe_debug_log( 'Event Receiver initialized' );
					// DEBUG_END
				}
				// DEBUG_START
				else {
					inpipe_debug_log( 'Skipping Event Receiver initialization - logger not available' );
				}
				// DEBUG_END
			}

			if ( class_exists( 'InPipe_Event_Sender' ) ) {
				$this->event_sender = new InPipe_Event_Sender();
				// DEBUG_START
				inpipe_debug_log( 'Event Sender initialized' );
				// DEBUG_END
			}

			if ( class_exists( 'InPipe_Event_Usage_Manager' ) ) {
				$this->event_usage_manager = InPipe_Event_Usage_Manager::get_instance();
				// DEBUG_START
				inpipe_debug_log( 'Event Usage Manager initialized' );
				// DEBUG_END

				// Hook event tracking to event processing.
				add_action(
					'inpipe_event_processed',
					function ( $event_data ) {
						if ( $this->event_usage_manager ) {
							$this->event_usage_manager->track_event_processing( $event_data );
						}
					}
				);

				add_action(
					'inpipe_event_failed',
					function ( $event_data ) {
						if ( $this->event_usage_manager ) {
							$this->event_usage_manager->track_failed_event( $event_data );
						}
					}
				);

				// DEBUG_START
				// Usage stats debugging removed - method not available
				inpipe_debug_log( 'Event Usage Manager available - usage stats disabled' );
				// DEBUG_END
			}

		} catch ( Exception $e ) {
			// DEBUG_START
			inpipe_debug_log(
				'Error Loading Premium Components',
				array(
					'error_message' => $e->getMessage(),
					'trace'         => $e->getTraceAsString(),
				)
			);

			// Log specific component that failed.
			if ( ! $this->event_collector ) {
				inpipe_debug_log( 'Failed to initialize Event Collector' );
			}
			if ( ! $this->event_receiver ) {
				inpipe_debug_log( 'Failed to initialize Event Receiver' );
			}
			if ( ! $this->event_sender ) {
				inpipe_debug_log( 'Failed to initialize Event Sender' );
			}
			if ( ! $this->event_usage_manager ) {
				inpipe_debug_log( 'Failed to initialize Event Usage Manager' );
			}
			// DEBUG_END

			// Queue admin notice for incomplete initialization
			inpipe_queue_admin_notice(
				__( 'InPipe Premium Components Warning', 'inpipe-by-seresa' ),
				'error',
				array(
					'errors' => array(
						__( 'Some premium components failed to initialize.', 'inpipe-by-seresa' )
					),
					'help_text' => __( 'Please check the error logs or contact support if issues persist.', 'inpipe-by-seresa' ),
					'dismissible' => true
				)
			);
		}
	}

	/**
	 * Enqueue frontend assets.
	 *
	 * @since 1.0.0
	 */
	public function enqueue_frontend_assets() {
		// Only enqueue tracking script if premium.
		if ( ! $this->premium_active ) {
			$this->safe_log( 'debug', 'assets', 'Skipping asset enqueue - non-premium installation' );
			return;
		}

		try {
			// Try multiple ways of getting the API key.
			$api_key_methods = array(
				'get_settings'    => $this->settings_manager->get_settings( 'api_key' ),
				'get_option'      => get_option( 'inpipe_api_key' ),
				'database_direct' => $this->get_api_key_from_database(),
			);

			// Prioritize the most reliable method.
			$api_key = $api_key_methods['get_option'] ?? $api_key_methods['database_direct'];

			// Enqueue main tracking script.
			wp_enqueue_script(
				'inpipe-tracking',
				path_join( INPIPE_URL, 'dist/js/tracking.js' ),
				array(),
				INPIPE_VERSION,
				true
			);

			// Enhanced frontend tracking configuration.
			wp_localize_script(
				'inpipe-tracking',
				'inPipeConfig',
				array(
					'apiUrl'    => rest_url(),
					'apiKey'    => $api_key,
					'nonce'     => wp_create_nonce( self::INPIPE_NONCE_TRACKING ),
					'debugInfo' => array(
						'isPremium'     => $this->premium_active,
						'pluginVersion' => INPIPE_VERSION,
						'apiKeyMethod'  => $api_key ? 'Found' : 'Missing',
					),
				)
			);

			$this->safe_log(
				'info',
				'assets',
				'Frontend assets enqueued successfully',
				array(
					'version'         => INPIPE_VERSION,
					'tracking_url'    => path_join( INPIPE_URL, 'dist/js/tracking.js' ),
					'api_key_present' => ! empty( $api_key ),
				)
			);

		} catch ( Exception $e ) {
			$this->safe_log(
				'error',
				'assets',
				'Failed to enqueue frontend assets',
				array(
					'error_message' => $e->getMessage(),
					'error_code'    => $e->getCode(),
				)
			);
			// DEBUG_START
			inpipe_debug_log(
				'Failed to enqueue frontend assets',
				array(
					'error' => $e->getMessage(),
				)
			);
			// DEBUG_END
		}
	}

	/**
	 * Retrieve API key directly from the database.
	 *
	 * Fallback method to get the API key when other methods fail,
	 * by directly querying the database table.
	 *
	 * @since 1.0.0
	 * @return string|null API key if found, null otherwise.
	 */
	private function get_api_key_from_database() {
		// Check if table exists first.
		// DEBUG_START
		if ( ! Inpipe_DB_Helper::table_exists( 'inpipe_pluginsettings' ) ) {
			inpipe_debug_log( 'API Key Table does not exist' );
			return null;
		}
		// DEBUG_END
		if ( ! Inpipe_DB_Helper::table_exists( 'inpipe_pluginsettings' ) ) {
			return null;
		}

		// Retrieve API key using Settings Manager (includes caching and fallback handling)
		$api_key = $this->settings_manager->get_setting( 'api_key' );
	
		// DEBUG_START
		inpipe_debug_log(
			'API Key from Direct Query',
			array(
				'status'  => ! empty( $api_key ) ? 'Present' : 'Missing',
				'preview' => ! empty( $api_key ) ? substr( $api_key, 0, 5 ) . '...' : 'N/A',
			)
		);
		// DEBUG_END

		return $api_key;
	}

	/**
	 * Safely log a message if logger exists.
	 *
	 * @param string $level Log level (debug, info, warning, error).
	 * @param string $context Context of the log message.
	 * @param string $message Log message.
	 * @param array  $extra Additional context data.
	 * @since 1.0.0
	 */
	private function safe_log( $level, $context, $message, $extra = array() ) {
		if ( $this->logger ) {
			$this->logger->log( $level, $context, $message, $extra );
		} 
		// DEBUG_START
		else {
			inpipe_debug_log( "[$level] [$context] $message", $extra );
		}
		// DEBUG_END
	}

	/**
	 * Get settings manager instance.
	 *
	 * @return InPipe_Settings_Manager The settings manager instance.
	 * @since 1.0.0
	 */
	public function get_settings_manager() {
		return $this->settings_manager;
	}

	/**
	 * Check if premium version is active.
	 *
	 * @return bool.
	 * @throws \Exception If an error occurs.
	 * @since 1.0.0
	 */
	public function is_premium_active() {
		return $this->premium_active;
	}

	/**
	 * Schedule nonce cleanup.
	 *
	 * @since 1.0.0
	 */
	public function schedule_nonce_cleanup() {
		// Implementation for nonce cleanup scheduling
		if ( ! wp_next_scheduled( 'inpipe_daily_cleanup' ) ) {
			wp_schedule_event( time(), 'daily', 'inpipe_daily_cleanup' );
		}
	}

	/**
	 * Add Settings link in plugins page.
	 *
	 * @param array $links Array of plugin action links.
	 * @return array Modified array of plugin action links.
	 * @since 1.0.0
	 */
	public function add_action_links( $links ) {
		$settings_link = '<a href="' . admin_url( 'admin.php?page=inpipe-admin' ) . '">' . esc_html__( 'Settings', 'inpipe-by-seresa' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}
}

/**
 * Initialize plugin.
 *
 * Creates the main plugin instance and starts the plugin execution.
 * This is the main entry point for the plugin after WordPress loads.
 *
 * @since 1.0.0
 * @return InPipe_Plugin Main plugin instance.
 */
function inpipe_init() {
	return InPipe_Plugin::get_instance();
}

// Start the plugin.
add_action( 'plugins_loaded', 'inpipe_init' );
