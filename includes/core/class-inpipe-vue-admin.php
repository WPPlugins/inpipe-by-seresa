<?php
/**
 * InPipe Vue Admin Integration.
 *
 * Handles the integration of Vue components into WordPress admin.
 *
 * @package InPipe
 * @author Seresa
 * @license GPL-2.0+
 * @wordpress-phpcs:ignoreFile
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'is_plugin_active' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}

// Include the Feature Manager class
require_once __DIR__ . '/class-inpipe-feature-manager.php';

/**
 * InPipe_Vue_Admin class.
 *
 * Handles the integration of Vue.js components into the WordPress admin interface.
 * Manages registration of admin pages, scripts, styles, and REST API endpoints.
 * Uses unified premium detection system for feature availability.
 *
 * @since 1.0.0
 * @since 1.0.1 Enhanced with unified premium detection system.
 */
class InPipe_Vue_Admin extends InPipe_Base_Handler {

	/**
	 * @var string Plugin slug
	 */
	private $plugin_slug = 'inpipe-admin';

	/**
	 * @var string Plugin version
	 */
	private $version;

	/**
	 * @var string Cache group for WordPress object cache
	 */
	private $cache_group = 'inpipe_vue_admin';

	/**
	 * @var InPipe_Settings_Manager Settings manager instance
	 */
	private $settings_manager;

	// Premium detection now handled by Status Manager - Premium active property removed

	/**
	 * @var object WordPress filesystem object
	 */
	private $filesystem = null;

	/**
	 * Constructor for the Vue Admin handler.
	 *
	 * Initializes the settings manager, sets up version information,
	 * and registers necessary hooks and REST endpoints.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Updated to use Status Manager for premium detection.
	 * @since 1.0.2 Added admin_head action to hide third-party admin notices
	 *
	 * @param InPipe_Settings_Manager|null $settings_manager Optional. Settings manager instance.
	 * @return void
	 */
	public function __construct( $settings_manager = null ) {
		// Initialize settings manager.
		$this->settings_manager = $settings_manager ?? InPipe_Settings_Manager::get_instance();

		// Set version.
		$this->version = INPIPE_VERSION;

		// Add admin hooks.
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_footer', array( $this, 'add_emergency_fallback' ), 999 );
		add_action( 'admin_head', array( $this, 'hide_admin_notices_on_inpipe_pages' ), 1 );

		// debug log removed for production

		add_action(
			'rest_api_init',
			function () {
				// Removed redundant endpoint registrations
			}
		);

		// Add REST API config to admin scripts
		add_action(
			'admin_enqueue_scripts',
			function () {
				// Only run on inPIPE admin page
				$screen = get_current_screen();
				if ( ! $screen || strpos( $screen->id, $this->plugin_slug ) === false ) {
					return;
				}

				// Get the proper REST URL with namespace
				$rest_url = rest_url( 'inpipe/v1' );

				// Get tracking enabled setting
				$main_settings = get_option( 'inpipe_settings', [] );
				$tracking_enabled = ( $main_settings['utm_tracking_enabled'] ?? '0' ) === '1';

				// Create configuration for frontend
				$inpipe_config = array(
					'apiUrl'         => $rest_url,
					'nonce'          => wp_create_nonce( 'wp_rest' ),
					'isPremium'      => InPipe_Status_Manager::inpipe_is_premium_active(),
					'version'        => $this->version,
					'logoUrl'        => INPIPE_URL . 'public/assets/images/logo.jpg',
					'premiumUrl'     => 'https://seresa.io/wordpress-plugin',
					'debug'          => defined( 'WP_DEBUG' ) && WP_DEBUG ? true : false,
					'trackingEnabled' => $tracking_enabled,
				);

				// Add REST API nonce to inPipeData
				$inpipe_data = array(
					'nonce' => wp_create_nonce( 'wp_rest' ),
				);

				// Localize both admin scripts for compatibility
				if ( wp_script_is( 'inpipe-admin-js', 'registered' ) ) {
					wp_localize_script( 'inpipe-admin-js', 'inPipeConfig', $inpipe_config );
					wp_localize_script( 'inpipe-admin-js', 'inPipeData', $inpipe_data );
				}
				if ( wp_script_is( 'inpipe-admin', 'registered' ) ) {
					wp_localize_script( 'inpipe-admin', 'inPipeConfig', $inpipe_config );
				}
			},
			99
		);
	}

	/**
	 * Register the plugin's admin menu in the WordPress dashboard.
	 *
	 * Creates the main menu item for the plugin and registers help tabs
	 * to be displayed on the admin page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function add_admin_menu() {
		// debug log removed for production

		// Main menu page only
		$menu_page = add_menu_page(
			__( 'inPIPE Analytics', 'inpipe-by-seresa' ),  // Page title.
			__( 'inPIPE', 'inpipe-by-seresa' ),           // Menu title.
			'manage_options',                  // Capability.
			$this->plugin_slug,               // Menu slug.
			array( $this, 'render_admin_app' ),      // Callback.
			'dashicons-yes-alt',              // Icon.
			30                                // Position.
		);

		if ( $menu_page ) {
			add_action( "load-{$menu_page}", array( $this, 'add_help_tabs' ) );
			// debug log removed for production
		}
	}

	/**
	 * Hide all WordPress admin notices on inPIPE admin pages.
	 *
	 * Removes third-party plugin notices (WP Rocket, Yoast, etc.) from inPIPE pages
	 * to maintain a clean, professional UI. This runs early in admin_head to ensure
	 * notices are removed before they're rendered.
	 *
	 * @since 1.0.2 Added to remove third-party admin notices from inPIPE pages
	 * @return void
	 */
	public function hide_admin_notices_on_inpipe_pages() {
		$screen = get_current_screen();

		// Only hide notices on inPIPE admin pages
		if ( ! $screen || strpos( $screen->id, $this->plugin_slug ) === false ) {
			return;
		}

		// Remove all admin notice hooks for a clean UI
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
	}

	/**
	 * Render admin app container.
	 *
	 * Outputs the container div for the Vue application and
	 * ensures necessary scripts are enqueued for the admin interface.
	 *
	 * @since 1.0.0
	 * @since 1.0.2 Updated loading container CSS classes
	 * @since 1.0.3 Enhanced loading spinner with professional animation and centered layout
	 * @return void
	 */
	public function render_admin_app() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'inpipe-by-seresa' ) );
		}

		// Container for Vue app - render first
		echo '<div id="inpipe-admin-app" class="wrap">
			<style>
				.inpipe-loading-container {
					display: flex;
					flex-direction: column;
					align-items: center;
					justify-content: center;
					padding: 4rem 2rem;
					min-height: 300px;
				}
				.inpipe-loading-spinner {
					width: 40px;
					height: 40px;
					border: 3px solid #f3f3f3;
					border-top: 3px solid #2271b1;
					border-radius: 50%;
					animation: inpipe-admin-spin 0.8s linear infinite;
				}
				@keyframes inpipe-admin-spin {
					0% { transform: rotate(0deg); }
					100% { transform: rotate(360deg); }
				}
				.inpipe-loading-text {
					margin-top: 1rem;
					color: #666;
					font-size: 14px;
				}
			</style>
			<div class="inpipe-loading-container">
				<div class="inpipe-loading-spinner"></div>
				<p class="inpipe-loading-text">' . esc_html__( 'Loading inPIPE Admin...', 'inpipe-by-seresa' ) . '</p>
			</div>
		</div>';

		// Register and enqueue the global failsafe logger.
		wp_register_script(
			'inpipe-failsafe-logger',
			false,
			array(),
			$this->version,
			false // Load in header
		);

		$failsafe_script = "
            // Minimal global logger for production.
            window.inPipeGlobalLogger = {
                debug: function() {},
                info: function() {},
                warn: function() {},
                error: function(msg, data) {
                    if (window.InPipeErrorTracker) {
                        window.InPipeErrorTracker.capture(msg, data);
                    }
                },
                createComponentLogger: function() { return window.inPipeGlobalLogger; }
            };
            
            // Define InPipeAdminApp early to prevent 'not defined' errors.
            if (typeof window.InPipeAdminApp === 'undefined') {
                window.InPipeAdminApp = function() {
                };
            }
        ";

		wp_add_inline_script( 'inpipe-failsafe-logger', $failsafe_script );
		wp_enqueue_script( 'inpipe-failsafe-logger' );

		// debug log removed for production
	}

	/**
	 * Add help tabs to the admin page.
	 *
	 * Provides contextual help information for users navigating
	 * the inPIPE admin interface.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function add_help_tabs() {
		$screen = get_current_screen();

		if ( ! $screen ) {
			return;
		}

		$screen->add_help_tab(
			array(
				'id'      => 'inpipe_overview',
				'title'   => __( 'Overview', 'inpipe-by-seresa' ),
				'content' => '<p>' . __( 'InPIPE Analytics helps you track and analyze your WordPress site data.', 'inpipe-by-seresa' ) . '</p>',
			)
		);
	}

	/**
	 * Registers and enqueues all necessary assets for the admin interface,
	 * including Vue.js, custom scripts, and stylesheets.
	 *
	 * @since 1.0.0
	 * @param string $hook The current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook ) {
		// debug log removed for production

		if ( ! is_admin() ) {
			return;
		}

		if ( false === strpos( $hook, $this->plugin_slug ) && 'toplevel_page_' . $this->plugin_slug !== $hook ) {
			return;
		}

		try {
			$dist_url  = INPIPE_URL . 'dist';
			$dist_path = INPIPE_PATH . 'dist';

			// Use centralized assets version for cache busting
			// This version updates when premium is installed or when files change
			// Falls back to plugin version if not set
			$assets_version = get_option( 'inpipe_assets_version', $this->version );

			// Vue and main app - load in header for better initialization
			wp_register_script( 'vue', $dist_url . '/js/inPipeVue.global.prod.js', array(), $assets_version, false );
			wp_register_script( 'inpipe-admin-app', $dist_url . '/js/inPipeMain.js', array( 'vue' ), $assets_version, false );

			// Register main admin CSS.
			// NOTE: enqueue the real unified bundle (inPipeMain.css), NOT the inPipeAdmin.css
			// redirect stub. The stub only does `@import './inPipeMain.css';` with no version
			// query, so after a premium upgrade the stub refetches fresh but the imported
			// bundle is served stale from browser/CDN cache — breaking styles until a hard
			// cache clear. Enqueuing the real file makes $assets_version bust the actual CSS.
			wp_register_style( 'inpipe-admin-style', $dist_url . '/css/inPipeMain.css', array(), $assets_version );

			// Localize script assets.
			$logo_url = trailingslashit( INPIPE_URL ) . 'public/assets/images/logo.jpg';
			wp_localize_script(
				'inpipe-admin-app',
				'inPipeAssets',
				array(
					'logoUrl' => esc_url( $logo_url ),
				)
			);

			$inpipe_data = array(
				'apiUrl'      => rest_url( 'inpipe/v1' ),
				'baseUrl'     => site_url(),
				'settings'    => $this->get_settings(),
				'is_premium'  => InPipe_Status_Manager::inpipe_is_premium_active(),
				'features'    => InPipe_Feature_Manager::get_enabled_features(),
				'version'     => $this->version,
				'premiumVersion' => InPipe_Status_Manager::inpipe_get_premium_version(),
				'currentUser' => $this->get_user_data(),
				'pluginUrl'   => trailingslashit( INPIPE_URL ),
				'adminUrl'    => admin_url( 'admin.php' ),
				'debug'       => defined( 'WP_DEBUG' ) && WP_DEBUG,
				'locale'      => get_user_locale(),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
			);

			wp_localize_script( 'inpipe-admin-app', 'inPipeData', $inpipe_data );

			// Enqueue scripts and styles
			wp_enqueue_script( 'vue' );
			wp_enqueue_script( 'inpipe-admin-app' );
			wp_enqueue_style( 'inpipe-admin-style' );
			// Initialize filesystem
			if ( ! $this->init_filesystem() ) {
				// debug log removed for production
				return;
			}

			if ( $this->filesystem->exists( $dist_path . '/css/vue-toastification.css' ) ) {
				wp_enqueue_style( 'inpipe-toast-css' );
			}

			// Add initialization script
			wp_add_inline_script(
				'inpipe-admin-app',
				'document.addEventListener("DOMContentLoaded", function() {
                    // debug log removed for production
					if (typeof window.InPipeAdminApp === "function") {
                        window.InPipeAdminApp();
                    } else {
					 	// debug log removed for production
                    }
                });',
				'after'
			);

		} catch ( Exception $e ) {
			inpipe_debug_log( 'Failed to enqueue admin assets: ' . $e->getMessage() );
		}
	}

	/**
	 * Add emergency fallback for admin interface.
	 *
	 * Provides a basic HTML interface in case the Vue app fails to load,
	 * ensuring administrators can still access critical functionality.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function add_emergency_fallback() {

		// Only run in development environment
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}

		// debug log removed for production
	}

	/**
	 * Get plugin settings for admin interface.
	 *
	 * Retrieves and formats all plugin settings needed by the Vue admin app,
	 * with premium features included conditionally based on activation status.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Updated to use Status Manager for premium detection.
	 * @since 1.0.2 Added subscription data to premium settings
	 *
	 * @return array Array of plugin settings with premium features if active.
	 */
	private function get_settings() {
		$settings = array(
			'batchSize'              => get_option( 'inpipe_batch_size', 25 ),
			'batchInterval'          => get_option( 'inpipe_batch_interval', 300 ),
			'apiKey'                 => get_option( 'inpipe_api_key' ),
			'isConfigured'           => get_option( 'inpipe_is_configured', false ),
			'trackingServerUrl'      => get_option( 'inpipe_tracking_server_url' ),
			'lastSync'               => get_option( 'inpipe_last_sync' ),
			'utm_processing_enabled' => get_option( 'inpipe_utm_processing_enabled', 0 ),
		);

		// Always include subscription data (needed for expired/cancelled status display)
		$settings['subscription'] = $this->get_subscription_data();

		// Only include premium features if premium is active.
		if ( InPipe_Status_Manager::inpipe_is_premium_active() ) {
			// These are premium features, only include if premium is active.
			$settings['eventTypes']           = $this->get_cached_event_types();
			$settings['connections']          = $this->get_cached_connections();
			$settings['loggingEnabled']       = true;
			$settings['onboardingCompleted']  = (bool) get_option( 'inpipe_premium_onboarding_completed', false );
		} else {
			// For free version, just provide empty arrays.
			$settings['eventTypes']     = array();
			$settings['connections']    = array();
			$settings['loggingEnabled'] = false;
		}

		return $settings;
	}

	/**
	 * Get subscription data from pluginsettings table (Premium only)
	 *
	 * @since 1.0.2
	 * @return array Subscription data
	 */
	private function get_subscription_data() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'inpipe_pluginsettings';

		// Get the latest subscription data from plugin settings table
		$subscription = $wpdb->get_row(
			"SELECT subscription_key, subscription_status, subscription_type, subscription_name, subscription_expiry, subscription_creation
			 FROM {$table_name}
			 ORDER BY updated_at DESC
			 LIMIT 1",
			ARRAY_A
		);

		if ( ! $subscription ) {
			return array(
				'key'        => '',
				'status'     => 'inactive',
				'type'       => '',
				'name'       => '',
				'expiresAt'  => null,
				'createdAt'  => null,
			);
		}

		$data = array(
			'key'        => $subscription['subscription_key'] ?? '',
			'status'     => $subscription['subscription_status'] ?? 'inactive',
			'type'       => $subscription['subscription_type'] ?? '',
			'name'       => $subscription['subscription_name'] ?? '',
			'expiresAt'  => $subscription['subscription_expiry'] ?? null,
			'createdAt'  => $subscription['subscription_creation'] ?? null,
		);

		// Merge plan details from inpipe_subscription option (set by Seresa webhook).
		$sub_option = get_option( 'inpipe_subscription', array() );
		if ( ! empty( $sub_option['plan_brand_name'] ) ) {
			$data['planBrandName'] = $sub_option['plan_brand_name'];
		}
		if ( ! empty( $sub_option['billing_period'] ) ) {
			$data['billingPeriod'] = $sub_option['billing_period'];
		}

		// Prefer current_period_end from inpipe_subscription (the Stripe timestamp
		// written by the webhook / premium sync) over the pluginsettings
		// subscription_expiry, which can be stale, time-truncated, or zero
		// ('0000-00-00'). Without this, the boot-localised "Renews On" renders as
		// "Unknown" while the premium REST mapper shows the correct date — the two
		// must agree. Mirrors InPipe_Premium_Settings::get_subscription_data().
		if ( ! empty( $sub_option['current_period_end'] ) ) {
			$period_end = $sub_option['current_period_end'];
			$data['expiresAt'] = is_numeric( $period_end )
				? gmdate( 'Y-m-d H:i:s', (int) $period_end )
				: $period_end;
		}

		// outPIPE entitlement data from dedicated option.
		$outpipe_option = get_option( 'inpipe_outpipe_data', array() );
		$data['outpipesLimit']          = (int) ( $outpipe_option['outpipes_limit'] ?? 0 );
		$data['outpipesAddonCount']     = (int) ( $outpipe_option['outpipes_addon_count'] ?? 0 );
		$data['outpipesAddonLimit']     = (int) ( $outpipe_option['outpipes_addon_limit'] ?? 0 );
		$data['outpipesAddonAvailable'] = (bool) ( $outpipe_option['outpipes_addon_available'] ?? false );

		// outpipesActive: live count from premium (WordPress owns this value).
		$data['outpipesActive'] = 0;
		if ( class_exists( 'InPipe_Premium_Connections_Manager' ) ) {
			$count = InPipe_Premium_Connections_Manager::get_instance()->count_active_outpipes();
			if ( ! is_wp_error( $count ) ) {
				$data['outpipesActive'] = $count;
			}
		}

		// inPIPE entitlement data (ingestion engine) — mirror of the outPIPE block.
		// Premium owns the slot matrix; its classes live under includes/premium/ and
		// may not be auto-loaded at localize time (the engine loads lazily and only
		// for eligible plans), so require the lightweight entitlement gate + plan-key
		// helpers directly when present. Absent premium → all zeros, inPIPE card hidden.
		$data['inpipesBase']           = 0;
		$data['inpipesUsed']           = 0;
		$data['inpipesAddonCount']     = 0;
		$data['inpipesAddonLimit']     = 0;
		$data['inpipesAddonAvailable'] = false;

		$premium_path = dirname( __DIR__ ) . '/premium/';
		if ( ! function_exists( 'inpipe_normalize_plan_key' ) && file_exists( $premium_path . 'functions/inpipe-premium-plan-keys.php' ) ) {
			require_once $premium_path . 'functions/inpipe-premium-plan-keys.php';
		}
		if ( ! class_exists( 'InPipe_Premium_Ingestion_Loader' ) && file_exists( $premium_path . 'ingestion/class-inpipe-premium-ingestion-loader.php' ) ) {
			require_once $premium_path . 'ingestion/class-inpipe-premium-ingestion-loader.php';
		}
		if ( ! class_exists( 'InPipe_Premium_Ingestion_Entitlement' ) && file_exists( $premium_path . 'ingestion/class-inpipe-premium-ingestion-entitlement.php' ) ) {
			require_once $premium_path . 'ingestion/class-inpipe-premium-ingestion-entitlement.php';
		}
		if ( class_exists( 'InPipe_Premium_Ingestion_Entitlement' ) ) {
			$inpipe_plan = class_exists( 'InPipe_Premium_Ingestion_Loader' )
				? InPipe_Premium_Ingestion_Loader::get_current_plan()
				: ( $sub_option['plan_brand_name'] ?? '' );

			$inpipe_used = 0;
			if ( class_exists( 'InPipe_Premium_Ingestion_Source_Store' ) ) {
				$inpipe_used = ( new InPipe_Premium_Ingestion_Source_Store() )->count();
			}

			$inpipe_usage = InPipe_Premium_Ingestion_Entitlement::usage( $inpipe_used, $inpipe_plan );
			$data['inpipesBase']           = (int) $inpipe_usage['base'];
			$data['inpipesUsed']           = (int) $inpipe_usage['used'];
			$data['inpipesAddonCount']     = (int) $inpipe_usage['addon_count'];
			$data['inpipesAddonLimit']     = (int) $inpipe_usage['addon_cap'];
			$data['inpipesAddonAvailable'] = (bool) $inpipe_usage['can_buy_addon'];
		}

		return $data;
	}

	/**
	 * Get current user data for admin interface.
	 *
	 * Retrieves information about the current user for use in the admin interface.
	 *
	 * @since 1.0.0
	 * @return array User data including roles and capabilities.
	 */
	private function get_user_data() {
		$user = wp_get_current_user();
		return array(
			'id'           => $user->ID,
			'name'         => $user->display_name,
			'email'        => $user->user_email,
			'roles'        => $user->roles,
			'capabilities' => array_keys( $user->allcaps ),
		);
	}

	/**
	 * Check if premium version is active.
	 *
	 * Determines whether the premium version of the plugin is active
	 * by checking various indicators.
	 *
	 * @since 1.0.0
	 * @return bool True if premium version is active, false otherwise.
	 */
	/**
	 * Initialize the WordPress filesystem.
	 *
	 * @since 1.0.0
	 * @return bool True if filesystem initialized successfully, false otherwise.
	 */
	private function init_filesystem() {
		// debug log removed for production

		// If already initialized, return true
		if ( $this->filesystem !== null ) {
			return true;
		}

		// Initialize the WP filesystem
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			if ( ! WP_Filesystem() ) {
				// debug log removed for production
				return false;
			}
		}

		$this->filesystem = $wp_filesystem;
		return true;
	}



	/**
	 * Get cached event types with error handling.
	 *
	 * Retrieves event types from the database with caching for performance,
	 * with proper error handling and fallbacks. Returns empty array for free version.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Updated to use Status Manager for premium detection.
	 * 				Removed function_exists check to directly use Status Manager.
	 * 
	 * @return array Array of event types or empty array if not available.
	 */
	private function get_cached_event_types() {
		if ( ! InPipe_Status_Manager::inpipe_is_premium_active() ) {
			return array();
		}

		// Use cache if available.
		$cache_key    = 'inpipe_event_types';
		$cached_types = wp_cache_get( $cache_key, $this->cache_group );

		if ( false !== $cached_types ) {
			return $cached_types;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'inpipe_event_mgmt';

		try {
			// Escape table name for LIKE clause
			$table_like = $wpdb->esc_like( $table );
		
			// Check if table exists
			$table_exists = $wpdb->get_var(
				$wpdb->prepare( 'SHOW TABLES LIKE %s', $table_like )
			) === $table;
		
			if ( ! $table_exists ) {
				// debug log removed for production
				return array();
			}
		
			$types = $wpdb->get_results(
				"SELECT * FROM {$table} WHERE is_tracked = 1 ORDER BY event_name ASC",
				ARRAY_A
			);
		
			// Cache results
			$types_to_cache = ! empty( $types ) ? $types : array();
			wp_cache_set( $cache_key, $types_to_cache, $this->cache_group, HOUR_IN_SECONDS );
		
			// debug log removed for production
		
			return $types_to_cache;		
		} catch ( Exception $e ) {
			// debug log removed for production
		
			return array();
		}		
	}

	/**
	 * Get cached connections with error handling.
	 *
	 * Retrieves outpipe connections from the database with caching for performance,
	 * with proper error handling and fallbacks. Returns empty array for free version.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Updated to use Status Manager for premium detection.
	 * 				Removed function_exists check to directly use Status Manager
	 *
	 * @return array Array of connections or empty array if not available.
	 */
	private function get_cached_connections() {
		if ( ! InPipe_Status_Manager::inpipe_is_premium_active() ) {
			return array();
		}

		$cache_key          = 'inpipe_connections';
		$cached_connections = wp_cache_get( $cache_key, $this->cache_group );

		if ( false !== $cached_connections ) {
			return $cached_connections;
		}

		global $wpdb;
		$table_name = $wpdb->prefix . 'inpipe_outpipe_connections';

		try {
			// Check if table exists.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$table_exists = $wpdb->get_var(
				$wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name )
			) === $table_name;

			if ( ! $table_exists ) {
				// debug log removed for production
				return array();
			}

			// Fetch rows (safe since table name is hardcoded).
			$connections = $wpdb->get_results(
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				"SELECT * FROM {$table_name} ORDER BY connection_name ASC",
				ARRAY_A
			);

			// Cache and return
			$connections_to_cache = ! empty( $connections ) ? $connections : array();

			wp_cache_set( $cache_key, $connections_to_cache, $this->cache_group, HOUR_IN_SECONDS );

			// debug log removed for production

			return $connections_to_cache;

		} catch ( \Throwable $e ) {
			// debug log removed for production
			return array();
		}
	}
}
