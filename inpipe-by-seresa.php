<?php
/**
 * Plugin Name: inPIPE by Seresa
 * Plugin URI: https://seresa.io/wordpress-plugin
 * Description: Captures, stores, and decodes UTM parameters for enhanced results in Google Analytics, Facebook Ads, and other platforms. Integrates with the dataLayer and supports standard and encoded UTM codes.
 * Version: 2.1.9
 * Requires at least: 6.5
 * Requires PHP: 8.3
 * Tested up to: 7.2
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

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This is the WordPress main plugin bootstrap file: it necessarily mixes procedural
// bootstrap with the main plugin class. (The matching class-*.php file-name exemption
// is in .phpcs.xml, because file-name sniffs anchor at line 1 and cannot be ignored here.)
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed

// ====================================================================
// STEP 1: DEFINE ALL CONSTANTS FIRST (before any file loading)
// ====================================================================

define( 'INPIPE_VERSION', '2.1.9' );
define( 'INPIPE_DB_VERSION', '1.2.0' );
define( 'INPIPE_PATH', plugin_dir_path( __FILE__ ) );
define( 'INPIPE_URL', plugin_dir_url( __FILE__ ) );
define( 'INPIPE_BASENAME', plugin_basename( __FILE__ ) );
define( 'INPIPE_FILE', __FILE__ );
define( 'INPIPE_FREE', true );
define( 'INPIPE_PREMIUM_PATH', plugin_dir_path( dirname( INPIPE_FILE ) ) . 'inpipe-premium/' );
define( 'INPIPE_PREMIUM_FILE', 'inpipe-premium/inpipe-premium.php' );
// debug log removed for production

// ====================================================================
// DIRECT FILE LOADING
// ====================================================================

// Load utils FIRST
require_once INPIPE_PATH . 'includes/core/utils/inpipe-utils.php';
require_once INPIPE_PATH . 'includes/core/utils/class-inpipe-logger.php';

// Load Gorilla Food cookie system (server-side cookie for Safari ITP bypass).
require_once INPIPE_PATH . 'includes/core/cookie/inpipe-gorilla-food-functions.php';
require_once INPIPE_PATH . 'includes/core/cookie/class-inpipe-gorilla-food-manager.php';
require_once INPIPE_PATH . 'includes/core/cookie/class-inpipe-gorilla-food-integration.php';

// Core includes - load base handler first
require_once INPIPE_PATH . 'includes/core/class-inpipe-base-handler.php';

// Load subscription verifier early for API requests
require_once INPIPE_PATH . 'includes/free/premium-upgrade/class-inpipe-simple-subscription-verifier.php';

// debug log removed for production

// Load other core classes
require_once INPIPE_PATH . 'includes/core/class-inpipe-encryption.php';
require_once INPIPE_PATH . 'includes/core/class-inpipe-settings-manager.php';
require_once INPIPE_PATH . 'includes/core/class-inpipe-status-manager.php';
require_once INPIPE_PATH . 'includes/core/class-inpipe-utm-decoder.php';
require_once INPIPE_PATH . 'includes/core/class-inpipe-vue-admin.php';
require_once INPIPE_PATH . 'includes/core/class-inpipe-db-helper.php';

// Manually load subscription verifier after base handler is loaded
require_once INPIPE_PATH . 'includes/free/premium-upgrade/class-inpipe-simple-subscription-verifier.php';

// debug log removed for production

// Premium upgrade system (load first to ensure all dependencies are available)
$premium_files = array(
	'class-inpipe-simple-subscription-verifier.php',
	'class-inpipe-subscription-manager.php',
	'class-inpipe-install-manager.php',
	'class-inpipe-premium-loader.php',
	'class-inpipe-package-installer.php',
	'class-inpipe-premium-update-checker.php',
);

foreach ( $premium_files as $file ) {
	$file_path = INPIPE_PATH . 'includes/free/premium-upgrade/' . $file;
	if ( file_exists( $file_path ) ) {
		require_once $file_path;
	} // phpcs:ignore Squiz.ControlStructures.ControlSignature.SpaceAfterCloseBrace -- The else is debug-only, wrapped by DEBUG_START/END and stripped from production builds.
	// debug log removed for production
}

// debug log removed for production

// API includes (load after premium upgrade system)
require_once INPIPE_PATH . 'includes/core/api/interface-inpipe-api-endpoints.php';
require_once INPIPE_PATH . 'includes/core/api/class-inpipe-api-endpoints-base.php';
require_once INPIPE_PATH . 'includes/core/api/class-inpipe-api-endpoints-free.php';
require_once INPIPE_PATH . 'includes/core/api/inpipe-api-init.php';

// Vue includes
require_once INPIPE_PATH . 'includes/core/vue/inpipe-vue-translations.php';

// Add Feature Manager (required for admin)
require_once INPIPE_PATH . 'includes/core/class-inpipe-feature-manager.php';

// Upgrade tools (only if premium not active)
if ( ! defined( 'INPIPE_PREMIUM_ACTIVE' ) ) {
	require_once INPIPE_PATH . 'includes/free/premium-upgrade/class-inpipe-backup-manager.php';
	require_once INPIPE_PATH . 'includes/free/premium-upgrade/class-inpipe-premium-integrator.php';
	require_once INPIPE_PATH . 'includes/free/premium-upgrade/class-inpipe-premium-handler.php';
}

// Install script
require_once INPIPE_PATH . 'includes/free/install.php';

/*
 * The following functions are intentionally placed outside of a class structure:
 *
 * 1. These utility and initialization functions need global accessibility
 * 2. Some functions must execute before any classes are initialized
 * 3. These bootstrap functions integrate with WordPress hooks and lifecycle
 * 4. They provide critical functionality for plugin setup and requirements checking
 *
 * @since 1.0.1 Enhanced with smart loading system and complete dependency resolution
 */



/**
 * Enforce minimum requirements for inPIPE plugin.
 *
 * Checks if the server environment meets the minimum requirements
 * for running the inPIPE plugin, including PHP version, WordPress version,
 * and REST API support. Displays admin notices if requirements are not met.
 * Uses the utility function from inpipe-utils.php for enhanced error display.
 *
 * @since 1.0.0
 * @since 1.0.1 Updated REST API check to be less strict about permalinks.
 *              Improved error context and messaging.
 *              Added safety check for utils function availability.
 *              Enhanced error display with fallback handling.
 *              Updated Premium File name to inpipe-premium-functions.php.
 * @return bool True if all requirements are met, false otherwise.
 */
function inpipe_requirements_met() {
	$inpipe_min_php     = '8.3';
	$inpipe_min_wp      = '6.4';
	$inpipe_php_version = PHP_VERSION;
	$inpipe_wp_version  = get_bloginfo( 'version' );

	// Updated REST API check - works with or without pretty permalinks
	$rest_active = (
		function_exists( 'rest_get_url_prefix' ) &&
		class_exists( 'WP_REST_Server' ) &&
		function_exists( 'rest_url' )
	);

	$inpipe_errors = array();

	// Check PHP version
	if ( version_compare( $inpipe_php_version, $inpipe_min_php, '<' ) ) {
		$inpipe_errors[] = sprintf(
			/* translators: 1: Required PHP version, 2: Current PHP version */
			__( 'PHP %1$s+ required (your version: %2$s)', 'inpipe-by-seresa' ),
			$inpipe_min_php,
			$inpipe_php_version
		);
	}

	// Check WordPress version
	if ( version_compare( $inpipe_wp_version, $inpipe_min_wp, '<' ) ) {
		$inpipe_errors[] = sprintf(
			/* translators: 1: Required WP version, 2: Current WP version */
			__( 'WordPress %1$s+ required (your version: %2$s)', 'inpipe-by-seresa' ),
			$inpipe_min_wp,
			$inpipe_wp_version
		);
	}

	// Check REST API availability
	if ( ! $rest_active ) {
		$inpipe_errors[] = __( 'WordPress REST API must be enabled (REST API functions required)', 'inpipe-by-seresa' );
	}

	// If errors found, display them and return false
	if ( ! empty( $inpipe_errors ) ) {
		$context = array(
			'php_version'        => $inpipe_php_version,
			'wp_version'         => $inpipe_wp_version,
			'permalinks_enabled' => (bool) get_option( 'permalink_structure' ),
			'rest_functions'     => array(
				'rest_get_url_prefix' => function_exists( 'rest_get_url_prefix' ),
				'WP_REST_Server'      => class_exists( 'WP_REST_Server' ),
				'rest_url'            => function_exists( 'rest_url' ),
			),
		);

		// Safety check before calling utils function
		if ( function_exists( 'inpipe_display_requirement_errors' ) ) {
			// phpcs:ignore WordPress.WP.Hooks.AlwaysUseNamedFunction -- Inline closure needed for variable scope
			add_action(
				'admin_notices',
				function () use ( $inpipe_errors, $context ) {
					inpipe_display_requirement_errors( $inpipe_errors, $context );
				}
			);
		} else {
			// Fallback if utils not loaded
			add_action(
				'admin_notices',
				function () use ( $inpipe_errors ) {
					echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'InPipe Plugin Requirements Not Met', 'inpipe-by-seresa' ) . '</strong></p><ul>';
					foreach ( $inpipe_errors as $error ) {
						echo '<li>' . esc_html( $error ) . '</li>';
					}
					echo '</ul></div>';
				}
			);
		}

		return false;
	}

	return true;
}

// Hook admin notices (utils now loaded)
if ( function_exists( 'add_action' ) ) {
	add_action( 'admin_notices', 'inpipe_display_queued_notices' );
}

// ====================================================================
// STEP 3: CHECK REQUIREMENTS BEFORE PROCEEDING
// ====================================================================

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

// ====================================================================
// STEP 4: LOAD REMAINING CORE FILES (now that dependencies are available)
// ====================================================================

// Initialize WordPress filesystem
global $wp_filesystem;
if ( empty( $wp_filesystem ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	WP_Filesystem();
}

// Check if premium functions exist (but don't load upgrade tools here - that's done in class)
$premium_functions_path = INPIPE_PATH . 'includes/premium/inpipe-premium-functions.php';
// debug log removed for production

// Check if premium functions file exists using WP_Filesystem
if ( $wp_filesystem && $wp_filesystem->exists( $premium_functions_path ) ) {
	require_once $premium_functions_path;
}

// Fallback definition for premium active function (if not loaded by premium files)
if ( ! function_exists( 'inpipe_is_premium_active' ) ) {
	/**
	 * Check if premium features are active - Status Manager fallback.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Updated to use Status Manager as primary source.
	 * @return bool True if premium is active, false otherwise.
	 */
	function inpipe_is_premium_active() {
		// Status Manager provides the definitive premium status
		if ( class_exists( 'InPipe_Status_Manager' ) ) {
			return InPipe_Status_Manager::inpipe_is_premium_active();
		}
		// Final fallback for edge cases
		return defined( 'INPIPE_PREMIUM_ACTIVE' ) ? INPIPE_PREMIUM_ACTIVE : false;
	}
}

// ====================================================================
// STEP 5: MAIN PLUGIN CLASS WITH SMART LOADING
// ====================================================================

/**
 * Main InPipe Plugin Class with Smart Context-Aware Loading
 *
 * @since 1.0.0
 * @since 1.0.1 Complete rewrite with smart loading system, optimized for performance
 */
class InPipe_Plugin extends InPipe_Base_Handler {
	/**
	 * Singleton instance.
	 *
	 * @var InPipe_Plugin|null
	 */
	private static $instance = null;
	/**
	 * Admin UI handler.
	 *
	 * @var object|null
	 */
	private $admin = null;
	/**
	 * Settings manager.
	 *
	 * @var object|null
	 */
	private $settings_manager = null;
	/**
	 * UTM decoder.
	 *
	 * @var object|null
	 */
	private $utm_decoder = null;
	/**
	 * UTM logs manager.
	 *
	 * @var object|null
	 */
	private $utm_logs = null;
	/**
	 * Logger.
	 *
	 * @var object|null
	 */
	private $logger = null;
	/**
	 * Premium loader.
	 *
	 * @var object|null
	 */
	private $premium_loader = null;
	/**
	 * Subscription verifier.
	 *
	 * @var object|null
	 */
	private $subscription_verifier = null;
	/**
	 * Connections manager.
	 *
	 * @var object|null
	 */
	private $connections_manager = null;
	/**
	 * Event collector.
	 *
	 * @var object|null
	 */
	private $event_collector = null;
	/**
	 * Event receiver.
	 *
	 * @var object|null
	 */
	private $event_receiver = null;
	/**
	 * Event sender.
	 *
	 * @var object|null
	 */
	private $event_sender = null;
	/**
	 * Event usage manager.
	 *
	 * @var object|null
	 */
	private $event_usage_manager = null;
	/**
	 * Backup manager.
	 *
	 * @var object|null
	 */
	private $backup_manager = null;
	/**
	 * Vue admin handler.
	 *
	 * @var object|null
	 */
	private $vue_admin = null;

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
	 * Private constructor with simple direct loading.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		try {
			// Call parent constructor first
			parent::__construct();

			// Get singleton instance of Settings Manager (class already loaded)
			$this->settings_manager = InPipe_Settings_Manager::get_instance();

			// Initialize hooks
			$this->init_hooks();
		} catch ( Exception $e ) {
			// Non-fatal: Plugin initialization continues with fallback behavior
			// This catch prevents plugin errors from breaking the entire WordPress site
			// debug log removed for production
			return;
		}
	}

	/**
	 * Initialize hooks.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Enhanced hook initialization with proper loading order.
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

				// Allow public access only to the exact decode endpoint route.
				// Match the resolved REST route (not the raw request URI) so that a URI
				// merely *containing* this string elsewhere cannot bypass authentication.
				$rest_route = isset( $GLOBALS['wp']->query_vars['rest_route'] )
					? $GLOBALS['wp']->query_vars['rest_route']
					: '';
				if ( '/inpipe/v1/inpipe-decode-utm-code' === $rest_route ) {
					return true; // Allow access to this public endpoint.
				}

				return $result;
			}
		);

		// Plugin lifecycle hooks (activation/deactivation/uninstall) are registered at
		// the top level of this file so they bind before the activation request resolves.

		// Plugin list page customization.
		add_filter( 'plugin_action_links_' . plugin_basename( INPIPE_FILE ), array( $this, 'add_action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'add_row_meta' ), 10, 2 );
		add_filter( 'all_plugins', array( $this, 'modify_plugin_description' ) );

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
				if ( 'update' === $options['action'] && 'plugin' === $options['type'] ) {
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
	 * @since 1.0.1 Enhanced activation with improved error handling and smart loading compatibility.
	 */
	public function inpipe_activate() {

		// debug log removed for production

		// Force delete any existing transients that might block table creation.
		delete_transient( 'inpipe_tables_created_' . INPIPE_DB_VERSION );
		wp_cache_flush();

		// debug log removed for production

		// Check install script.
		$install_path = INPIPE_PATH . 'includes/free/install.php';

		// debug log removed for production

		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		if ( $wp_filesystem && ! $wp_filesystem->exists( $install_path ) ) {
			// debug log removed for production
			return;
		}

		// Attempt to load install script.
		try {
			include_once $install_path;
			// debug log removed for production
		} catch ( \Throwable $e ) {
			// debug log removed for production
			return;
		}

		if ( ! function_exists( 'inpipe_create_tables' ) ) {
			// debug log removed for production
			return;
		}

		// Create database tables using WordPress dbDelta() - already handles upgrades
		// debug log removed for production

		$result = inpipe_create_tables();

		if ( ! $result ) {
			// debug log removed for production

			// Queue admin notice using utility function
			if ( function_exists( 'inpipe_queue_admin_notice' ) ) {
				inpipe_queue_admin_notice(
					__( 'InPipe Plugin: Database Setup Failed', 'inpipe-by-seresa' ),
					'error',
					array(
						'errors'    => array(
							__( 'Failed to create database tables during activation.', 'inpipe-by-seresa' ),
							__( 'Please check error logs for details.', 'inpipe-by-seresa' ),
						),
						'help_text' => esc_html__( 'This usually indicates a database permission issue. Contact your hosting provider if the problem persists.', 'inpipe-by-seresa' ),
					)
				);
			}

			return;
		}
		// debug log removed for production

		// Schedule nonce cleanup.
		$this->schedule_nonce_cleanup();

		// Call set_default_options only after tables are created.
		$this->set_default_options();

		// debug log removed for production
	}

	/**
	 * Set default options.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Updated to use Status Manager for premium detection and enhanced option setting.
	 */
	private function set_default_options() {
		// debug log removed for production

		$defaults = array(
			'inpipe_subscription_log_retention_days' => 180,
			'inpipe_log_utm_decoding'                => '1',
			'inpipe_anonymize_ip'                    => '1',
		);

		// Premium options if appropriate.
		if ( InPipe_Status_Manager::inpipe_is_premium_active() ) {
			$premium_defaults = array(
				'inpipe_batch_size'         => 25,
				'inpipe_batch_interval'     => 300,
				'inpipe_retry_limit'        => 3,
				'inpipe_utm_log_retention'  => 30,
				'inpipe_log_retention_days' => 30,
			);
			$defaults         = array_merge( $defaults, $premium_defaults );
		}
		// debug log removed for production

		foreach ( $defaults as $option => $value ) {
			// debug log removed for production
			add_option( $option, $value );
		}

		// Generate API key if not exists.
		if ( ! get_option( 'inpipe_api_key' ) ) {
			$api_key = wp_generate_password( 32, true, true );
			// debug log removed for production
			update_option( 'inpipe_api_key', $api_key );
		}
		// debug log removed for production

		// Schedule the audit-log retention cron (file logger, gated by trigger file).
		if ( class_exists( 'InPipe_Logger' ) ) {
			InPipe_Logger::schedule_cleanup();
		}
	}

	/**
	 * Plugin deactivation.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Updated to use Status Manager for premium detection.
	 */
	public function inpipe_deactivate() {
		// Clear scheduled events.
		wp_clear_scheduled_hook( 'inpipe_daily_cleanup' );

		// Stop the audit-log retention cron.
		if ( class_exists( 'InPipe_Logger' ) ) {
			InPipe_Logger::unschedule_cleanup();
		}

		// Clear premium scheduled events if premium is active.
		if ( InPipe_Status_Manager::inpipe_is_premium_active() ) {
			wp_clear_scheduled_hook( 'inpipe_send_events' );
			wp_clear_scheduled_hook( 'inpipe_cleanup_logs' );
			wp_clear_scheduled_hook( 'inpipe_cleanup_queue' );
			wp_clear_scheduled_hook( 'inpipe_utm_logs_cleanup' );
		}

		// Clear update checker cache.
		if ( class_exists( 'InPipe_Premium_Update_Checker' ) ) {
			InPipe_Premium_Update_Checker::cleanup();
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
	 * @since 1.0.1 Enhanced uninstall with smart premium detection.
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
	 * Load plugin components with smart context awareness.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Complete rewrite with smart loading and enhanced premium detection.
	 */
	public function load_components() {
		// Premium status now managed by Status Manager - no local property needed

		// Initialize Vue Admin (only if already loaded)
		if ( class_exists( 'InPipe_Vue_Admin' ) ) {
			try {
				$this->vue_admin = new InPipe_Vue_Admin( $this->settings_manager );
				// debug log removed for production
			} catch ( Exception $e ) {
				// debug log removed for production
				unset( $e );
			}
		}

		// Initialize Premium Update Checker (checks for premium plugin updates via Seresa API).
		if ( class_exists( 'InPipe_Premium_Update_Checker' ) && InPipe_Status_Manager::inpipe_is_premium_active() ) {
			InPipe_Premium_Update_Checker::get_instance();
		}

		// Always load UTM decoder (if available).
		if ( class_exists( 'InPipe_UTM_Decoder' ) ) {
			$this->utm_decoder = InPipe_UTM_Decoder::get_instance();
		}

		// Initialize logger if it's available in premium.
		if ( InPipe_Status_Manager::inpipe_is_premium_active() && class_exists( 'InPipe_Logger' ) ) {
			try {
				$this->logger = new InPipe_Logger();
			} catch ( Exception $e ) {
				// debug log removed for production
				$this->logger = null;
			}
		}

		// Only initialize UTM Logs if it exists and premium is active.
		if ( InPipe_Status_Manager::inpipe_is_premium_active() && class_exists( 'InPipe_UTM_Logs' ) ) {
			try {
				$this->utm_logs = InPipe_UTM_Logs::get_instance();
				// debug log removed for production
			} catch ( Exception $e ) {
				// debug log removed for production
				unset( $e );
			}
		}

		// Only load premium components if premium is active.
		if ( InPipe_Status_Manager::inpipe_is_premium_active() ) {
			// debug log removed for production
			$this->load_premium_components();
		} else {
			// debug log removed for production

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
					// Check for premium files existence but not activated
					if ( $wp_filesystem && $wp_filesystem->exists( INPIPE_PATH . 'inpipe-premium/inpipe-premium.php' ) &&
					( ( ! function_exists( 'is_plugin_active' ) || ! is_plugin_active( 'inpipe-premium/inpipe-premium.php' ) ) ) &&
					! InPipe_Status_Manager::inpipe_is_premium_active() ) {
						if ( function_exists( 'inpipe_queue_admin_notice' ) ) {
							inpipe_queue_admin_notice(
								__( 'InPipe Premium Available', 'inpipe-by-seresa' ),
								'warning',
								array(
									'help_text' => __( 'Premium extension is installed but not activated.', 'inpipe-by-seresa' ),
									'actions'   => array(
										array(
											'text' => __( 'Activate Premium', 'inpipe-by-seresa' ),
											'url'  => admin_url( 'plugins.php' ),
										),
									),
								)
							);
						}
					}
				}
			);
		}
	}

	/**
	 * Load premium components.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Enhanced premium component loading with better error handling.
	 */
	private function load_premium_components() {
		try {
			// Initialize connections manager if class exists.
			if ( class_exists( 'InPipe_Connections_Manager' ) ) {
				$this->connections_manager = new InPipe_Connections_Manager( $this->logger, $this->settings_manager );
				// debug log removed for production
			}

			// Initialize Event components if classes exist.
			if ( class_exists( 'InPipe_Event_Collector' ) ) {
				$this->event_collector = new InPipe_Event_Collector();
				// debug log removed for production
			}

			if ( class_exists( 'InPipe_Event_Receiver' ) ) {
				// Fallback logger if primary logger fails.
				$logger = $this->logger ? $this->logger : null;

				if ( $logger ) {
					$this->event_receiver = new InPipe_Event_Receiver(
						$logger,
						$this->settings_manager
					);
					// debug log removed for production
				} // phpcs:ignore Squiz.ControlStructures.ControlSignature.SpaceAfterCloseBrace -- The else is debug-only, wrapped by DEBUG_START/END and stripped from production builds.
				// debug log removed for production
			}

			if ( class_exists( 'InPipe_Event_Sender' ) ) {
				$this->event_sender = new InPipe_Event_Sender();
				// debug log removed for production
			}

			if ( class_exists( 'InPipe_Event_Usage_Manager' ) ) {
				$this->event_usage_manager = InPipe_Event_Usage_Manager::get_instance();
				// debug log removed for production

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

				// debug log removed for production
			}
		} catch ( Exception $e ) {
			// debug log removed for production

			// Queue admin notice for incomplete initialization
			if ( function_exists( 'inpipe_queue_admin_notice' ) ) {
				inpipe_queue_admin_notice(
					__( 'InPipe Premium Components Warning', 'inpipe-by-seresa' ),
					'error',
					array(
						'errors'      => array(
							__( 'Some premium components failed to initialize.', 'inpipe-by-seresa' ),
						),
						'help_text'   => __( 'Please check the error logs or contact support if issues persist.', 'inpipe-by-seresa' ),
						'dismissible' => true,
					)
				);
			}
		}
	}

	/**
	 * Enqueue frontend assets.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Updated to use Status Manager for premium detection and enhanced asset loading.
	 * @since 1.0.2 Added trackingEnabled config and inline script to initialize tracker
	 */
	public function enqueue_frontend_assets() {
		// Only enqueue tracking script if premium.
		if ( ! InPipe_Status_Manager::inpipe_is_premium_active() ) {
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

			// Enqueue main tracking script (Gorilla).
			wp_enqueue_script(
				'inpipe-gorilla',
				path_join( INPIPE_URL, 'dist/js/gorilla.js' ),
				array(),
				INPIPE_VERSION,
				true
			);

			$premium_settings = get_option( 'inpipe_premium_settings', array() );
			// Event tracking (premium feature)
			$event_tracking_enabled = ( $premium_settings['eventTrackingEnabled'] ?? false ) === true;

			// Enhanced frontend tracking configuration.
			wp_localize_script(
				'inpipe-gorilla',
				'inPipeConfig',
				array(
					'apiUrl'          => rest_url(),
					'apiKey'          => $api_key,
					'nonce'           => wp_create_nonce( self::INPIPE_NONCE_TRACKING ),
					'trackingEnabled' => (bool) $event_tracking_enabled, // Use event tracking for master switch
					'debugInfo'       => array(
						'isPremium'     => InPipe_Status_Manager::inpipe_is_premium_active(),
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
					'gorilla_url'     => path_join( INPIPE_URL, 'dist/js/gorilla.js' ),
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
			// debug log removed for production
		}
	}

	/**
	 * Retrieve API key directly from the database.
	 *
	 * Fallback method to get the API key when other methods fail,
	 * by directly querying the database table.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Enhanced with better error handling and smart loading compatibility.
	 * @return string|null API key if found, null otherwise.
	 */
	private function get_api_key_from_database() {
		// Check if table exists first.
		// debug log removed for production
		if ( ! InPipe_DB_Helper::table_exists( 'inpipe_pluginsettings' ) ) {
			return null;
		}

		// Retrieve API key using Settings Manager (includes caching and fallback handling)
		$api_key = $this->settings_manager->get_setting( 'api_key' );

		// debug log removed for production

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
	 * @since 1.0.1 Enhanced with fallback to debug logging system.
	 */
	private function safe_log( $level, $context, $message, $extra = array() ) {
		if ( $this->logger ) {
			$this->logger->log( $level, $context, $message, $extra );
		} // phpcs:ignore Squiz.ControlStructures.ControlSignature.SpaceAfterCloseBrace -- The else is debug-only, wrapped by DEBUG_START/END and stripped from production builds.
		// debug log removed for production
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
	 * @since 1.0.0
	 * @since 1.0.1 Updated to use unified premium detection system with proper function checks.
	 *              Removed function_exists check and directly uses Status Manager.
	 * @return bool True if premium is active, false otherwise.
	 */
	public function is_premium_active() {
		return InPipe_Status_Manager::inpipe_is_premium_active();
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
	 * Add action links in plugins page.
	 *
	 * @param array $links Array of plugin action links.
	 * @return array Modified array of plugin action links.
	 * @since 1.0.0
	 * @since 2.0.0 Added "Update Available" link when premium update is detected.
	 */
	public function add_action_links( $links ) {
		$action_links = array(
			'settings' => '<a href="' . esc_url( admin_url( 'admin.php?page=inpipe-admin' ) ) . '">' . esc_html__( 'Settings', 'inpipe-by-seresa' ) . '</a>',
		);

		// Show "Update Available" link when the premium update checker has detected a new version.
		if ( InPipe_Status_Manager::inpipe_is_premium_active() ) {
			$update_data = get_transient( 'inpipe_premium_update_data' );
			if ( ! empty( $update_data['update_available'] ) ) {
				$action_links['update'] = '<a href="' . esc_url( admin_url( 'admin.php?page=inpipe-admin&tab=settings&inpipe_action=scroll-to-update' ) ) . '" style="color: #d63638; font-weight: 600;">' . esc_html__( 'Update Available', 'inpipe-by-seresa' ) . '</a>';
			}
		}

		return array_merge( $action_links, $links );
	}

	/**
	 * Add meta links under plugin description in plugins page.
	 *
	 * @param array  $links Array of plugin row meta links.
	 * @param string $file  Plugin base file path.
	 * @return array Modified array of plugin row meta links.
	 * @since 2.0.0
	 */
	public function add_row_meta( $links, $file ) {
		if ( plugin_basename( INPIPE_FILE ) !== $file ) {
			return $links;
		}

		$row_meta = array(
			'docs' => '<a href="' . esc_url( 'https://support.seresa.io' ) . '" target="_blank" aria-label="' . esc_attr__( 'View inPIPE documentation', 'inpipe-by-seresa' ) . '">' . esc_html__( 'Docs & Support', 'inpipe-by-seresa' ) . '</a>',
			'api'  => '<a href="' . esc_url( 'https://support.seresa.io/docs/inpipe-utm-api-documentation' ) . '" target="_blank" aria-label="' . esc_attr__( 'View inPIPE UTM API documentation', 'inpipe-by-seresa' ) . '">' . esc_html__( 'API', 'inpipe-by-seresa' ) . '</a>',
		);

		if ( ! InPipe_Status_Manager::inpipe_is_premium_active() ) {
			$row_meta['premium'] = '<a href="' . esc_url( 'https://seresa.io/pricing' ) . '" target="_blank" style="color: #d63638; font-weight: 600;" aria-label="' . esc_attr__( 'Upgrade to inPIPE Premium', 'inpipe-by-seresa' ) . '">' . esc_html__( 'Go Premium', 'inpipe-by-seresa' ) . '</a>';
		}

		return array_merge( $links, $row_meta );
	}

	/**
	 * Modify plugin description when premium is active.
	 *
	 * @param array $plugins Array of all installed plugins.
	 * @return array Modified plugins array.
	 * @since 2.0.0
	 */
	public function modify_plugin_description( $plugins ) {
		$basename = plugin_basename( INPIPE_FILE );

		if ( ! isset( $plugins[ $basename ] ) ) {
			return $plugins;
		}

		if ( InPipe_Status_Manager::inpipe_is_premium_active() ) {
			$plugins[ $basename ]['Name']        = 'inPIPE Premium by Seresa';
			$plugins[ $basename ]['Description'] = __( 'Advanced UTM tracking with real-time analytics, custom dashboards, automated reporting, and the Transmute Engine. Captures, stores, and decodes UTM parameters for Google Analytics, Facebook Ads, and other platforms.', 'inpipe-by-seresa' );

			if ( defined( 'INPIPE_PREMIUM_VERSION' ) ) {
				$plugins[ $basename ]['Version'] = INPIPE_PREMIUM_VERSION;
			}
		}

		return $plugins;
	}
}

/**
 * Initialize plugin.
 *
 * Creates the main plugin instance and starts the plugin execution.
 * This is the main entry point for the plugin after WordPress loads.
 *
 * @since 1.0.0
 * @since 1.0.1 Enhanced initialization with smart loading system.
 * @return InPipe_Plugin Main plugin instance.
 */
function inpipe_init() {
	return InPipe_Plugin::get_instance();
}

// Plugin lifecycle hooks — registered at top level so they bind before the
// activation/deactivation request resolves. Callbacks lazily resolve the
// singleton so the plugin is not instantiated prematurely at file-load time.
register_activation_hook(
	INPIPE_FILE,
	function () {
		InPipe_Plugin::get_instance()->inpipe_activate();
	}
);
register_deactivation_hook(
	INPIPE_FILE,
	function () {
		InPipe_Plugin::get_instance()->inpipe_deactivate();
	}
);
register_uninstall_hook( INPIPE_FILE, array( 'InPipe_Plugin', 'inpipe_uninstall' ) );

// Start the plugin.
if ( function_exists( 'add_action' ) ) {
	// Bootstrap Gorilla Food cookie system first (priority 5).
	add_action(
		'plugins_loaded',
		function () {
			InPipe_Gorilla_Food_Integration::bootstrap();
		},
		5
	);

	// Then initialize main plugin (default priority 10).
	add_action( 'plugins_loaded', 'inpipe_init' );
}
