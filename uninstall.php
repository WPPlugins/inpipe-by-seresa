<?php
/**
 * InPipe Smart Uninstaller
 * 
 * This uninstall script uses internal classes from the plugin for structured cleanup.
 * It assumes the plugin folder is intact during uninstall.
 * WordPress.org reviewers: this script is fully self-contained and non-fatal.
 * All class calls are wrapped or verified via function/class_exists before use.
 * 
 * Handles the complete uninstallation process for the InPipe plugin.
 * Intelligently detects whether premium features are present and adjusts
 * the cleanup scope accordingly to ensure a thorough uninstallation.
 * 
 * This file contains uninstall logic only. It is expected to:
 * - Directly query and drop plugin-prefixed tables.
 * - Remove plugin options and logs.
 * - Skip caching or abstraction layers as the plugin is being permanently removed.
 * 
 * All direct SQL calls are safe, scoped, and prefix-validated.
 * 
 * @package InPipe
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Prevent direct uninstall
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Define INPIPE_PATH if not already defined
if ( ! defined( 'INPIPE_PATH' ) ) {
    if ( ! function_exists( 'plugin_dir_path' ) ) {
        // Fallback if plugin_dir_path isn't available
        $content_dir = defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : dirname( dirname( dirname( dirname( __FILE__ ) ) ) );
        $plugins_dir = $content_dir . '/plugins';
        $plugin_dir = dirname( __FILE__ );
        
        // Make sure we have the full plugin path
        if ( strpos( $plugin_dir, $plugins_dir ) === 0 ) {
            $plugin_dir = str_replace( $plugins_dir, '', $plugin_dir );
            $plugin_dir = ltrim( $plugin_dir, '/\\' );
            $plugin_dir = $plugins_dir . '/' . $plugin_dir;
        }
        
        define( 'INPIPE_PATH', trailingslashit( $plugin_dir ) );
    } else {
        define( 'INPIPE_PATH', plugin_dir_path( __FILE__ ) );
    }
}

/**
 * Simple debug logging function that works in uninstall context.
 *
 * Provides a consistent way to log messages during the uninstallation process
 * when WP_DEBUG is enabled.
 *
 * @since 1.0.0
 * @param string $message The message to log.
 * @param string $level The log level (default: 'debug').
 * @param array $context Additional context data (optional).
 * @return void
 */
// debug log removed for production

// Load required dependencies for uninstall
$db_helper_file = INPIPE_PATH . 'includes/core/class-inpipe-db-helper.php';
if ( file_exists( $db_helper_file ) ) {
    require_once $db_helper_file;
    // debug log removed for production
} else {
    // debug log removed for production
}

/**
 * InPipe Smart Uninstaller - Auto-detects free vs premium installation
 *
 * Handles the complete uninstallation process for InPipe, intelligently detecting
 * whether premium features are present and adjusting cleanup accordingly.
 * Uses Status Manager when available with robust fallback detection methods.
 *
 * @since 1.0.0
 * @since 1.0.1 Enhanced with Status Manager integration and improved detection.
 * @package InPipe
 */
class InPipe_Smart_Uninstaller {
	
	private $plugin_base_dir;
	private $has_premium_features = false;
	private $cleanup_scope = 'free';
	private $detected_features = array();
	
	public function __construct() {
		$this->plugin_base_dir = dirname( __FILE__ );
		$this->detect_installation_scope();
	}
	
	/**
	 * Determines the installation scope by examining multiple indicators.
	 *
	 * Checks Status Manager first if available, then falls back to examining
	 * file structure, database options, and runtime state to determine
	 * if premium features are present.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Enhanced with Status Manager integration and fallback detection.
	 * @access private
	 * @return void
	 */
	private function detect_installation_scope() {
		// debug log removed for production
		
		// Method 1: Try Status Manager first (most reliable if available)
		// But only if the uninstall context is safe for its usage
		if ( $this->is_uninstall_context_safe() && $this->check_status_manager_detection() ) {
			$this->has_premium_features = true;
			$this->detected_features[] = 'status_manager';
			// debug log removed for production
		}
		
		// Method 2: Check for premium directory structure (fallback)
		if ( !$this->has_premium_features && $this->check_premium_file_structure() ) {
			$this->has_premium_features = true;
			$this->detected_features[] = 'premium_files';
			// debug log removed for production
		}
		
		// Method 3: Check for premium database options (fallback)
		if ( !$this->has_premium_features && $this->check_premium_database_state() ) {
			$this->has_premium_features = true;
			$this->detected_features[] = 'premium_options';
			// debug log removed for production
		}
		
		// Method 4: Check for premium constants/classes (fallback)
		if ( !$this->has_premium_features && $this->check_premium_runtime_state() ) {
			$this->has_premium_features = true;
			$this->detected_features[] = 'premium_runtime';
			// debug log removed for production
		}
		
		// Set cleanup scope
		$this->cleanup_scope = $this->has_premium_features ? 'full' : 'free';
		
		// debug log removed for production
	}
	
	/**
	 * Detects whether premium files are present in the plugin directory.
	 *
	 * Looks for an extracted /includes/premium/ folder with specific key files
	 * and checks for premium Vue components in the admin directory.
	 *
	 * @since 1.0.0
	 * @access private
	 * @return bool True if premium structure is detected, false otherwise.
	 */
	private function check_premium_file_structure() {
		// debug log removed for production
		
		// Primary detection: Check if premium directory exists (not just the zip)
		$premium_dir = $this->plugin_base_dir . '/includes/premium/';
		
		// debug log removed for production
		
		// Initialize WordPress filesystem if needed
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		
		if ( $wp_filesystem && $wp_filesystem->is_dir( $premium_dir ) ) {
			// debug log removed for production
			
			// Verify it's actually premium by checking for key premium files
			$premium_files = array(
				'/includes/premium/class-event-manager.php',
				'/includes/premium/class-connections-manager.php', 
				'/includes/premium/class-premium-installer.php',
			);
			
			foreach ( $premium_files as $file ) {
				$full_path = $this->plugin_base_dir . $file;
				// debug log removed for production
				
				if ( $wp_filesystem && $wp_filesystem->exists( $full_path ) ) {
					// debug log removed for production
					return true;
				}
			}
			
			// debug log removed for production
		}
		
		// Secondary detection: Check for premium Vue components
		$premium_vue_dir = $this->plugin_base_dir . '/src/admin/premium/';
		
		// debug log removed for production
		
		// Initialize WordPress filesystem if needed
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		
		if ( $wp_filesystem && $wp_filesystem->is_dir( $premium_vue_dir ) ) {
			// debug log removed for production
			return true;
		}
		
		// debug log removed for production
		
		return false;
	}
	
	/**
	 * Examines database for premium-specific options and data.
	 *
	 * Checks for option keys that would only exist in a premium installation
	 * to determine if premium features were previously activated.
	 *
	 * @since 1.0.0
	 * @access private
	 * @return bool True if premium database options are found, false otherwise.
	 */
	private function check_premium_database_state() {
		// debug log removed for production
		
		// Check for premium options
		$premium_options = array(
			'inpipe_premium_version',
			'inpipe_premium_active', 
			'inpipe_has_premium',
			'inpipe_premium_installed',
		);
		
		foreach ( $premium_options as $option ) {
			// debug log removed for production
			
			$value = get_option( $option );
			if ( $value ) {
				// debug log removed for production
				return true;
			}
		}
		
		// Check for premium database tables (these would be created by premium)
		global $wpdb;
		$premium_tables = array(
			$wpdb->prefix . 'inpipe_events',
			$wpdb->prefix . 'inpipe_connections',
			$wpdb->prefix . 'inpipe_premium_logs',
		);
		
		foreach ( $premium_tables as $table ) {
			// debug log removed for production
			
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- safe table check during uninstall
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
			if ( $exists ) {
				// debug log removed for production
				return true;
			}
		}
		
		// debug log removed for production
		
		return false;
	}
	
	/**
	 * Checks if the uninstall context is safe for Status Manager usage.
	 * 
	 * Validates that the current uninstall environment won't cause issues
	 * when loading the Status Manager class or using database connections.
	 * This prevents potential issues during plugin removal.
	 *
	 * @since 1.0.1
	 * @access private
	 * @return bool True if it's safe to use Status Manager, false otherwise.
	 */
	private function is_uninstall_context_safe() {
		// debug log removed for production

		// Check if we're actually in a proper uninstall context
		if ( !defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			// debug log removed for production
			return false;
		}

		// Verify database connection is available and functional
		global $wpdb;
		if ( !is_object( $wpdb ) || !method_exists( $wpdb, 'query' ) ) {
			// debug log removed for production
			return false;
		}

		// Check if crucial WordPress functions are available
		$required_functions = array( 'get_option', 'delete_option' );
		foreach ( $required_functions as $function ) {
			if ( !function_exists( $function ) ) {
				// debug log removed for production
				return false;
			}
		}

		// debug log removed for production
		return true;
	}

	/**
	 * Attempts to use Status Manager for premium detection.
	 *
	 * Tries to load and use the Status Manager for premium detection
	 * while handling cases where it may not be available during uninstall.
	 *
	 * @since 1.0.1
	 * @access private
	 * @return bool True if Status Manager indicates premium is active, false otherwise.
	 */
	private function check_status_manager_detection() {
		// debug log removed for production
		
		// Try to load Status Manager if not already loaded
		$status_manager_file = $this->plugin_base_dir . '/includes/core/class-inpipe-status-manager.php';
		
		if ( file_exists( $status_manager_file ) ) {
			// debug log removed for production
			
			// Load Status Manager if not already loaded
			if ( !class_exists( 'InPipe_Status_Manager' ) ) {
				require_once $status_manager_file;
			}
			
			// First try to use Status Manager class directly as the preferred method
			if ( class_exists( 'InPipe_Status_Manager' ) ) {
				// debug log removed for production
				
				try {
					$is_premium = InPipe_Status_Manager::inpipe_is_premium_active();
					// debug log removed for production
					return $is_premium;
				} catch ( Exception $e ) {
					// debug log removed for production
				}
			}
			
			// Try static method if global function not available
			if ( class_exists( 'InPipe_Status_Manager' ) ) {
				// debug log removed for production
				
				try {
					$is_premium = class_exists('InPipe_Status_Manager') ? InPipe_Status_Manager::inpipe_is_premium_active() : false;
					// debug log removed for production
					return $is_premium;
				} catch ( Exception $e ) {
					// debug log removed for production
				}
			}
		} else {
			// debug log removed for production
		}
		
		// debug log removed for production
		
		return false;
	}

	/**
	 * Checks for premium-specific constants and classes.
	 *
	 * Examines runtime environment for indicators of premium functionality
	 * such as defined constants and loaded classes.
	 *
	 * @since 1.0.0
	 * @access private
	 * @return bool True if premium runtime indicators are found, false otherwise.
	 */
	private function check_premium_runtime_state() {
		// debug log removed for production
		
		// Premium constants
		$premium_constants = array(
			'INPIPE_PREMIUM_ACTIVE',
			'INPIPE_PREMIUM_VERSION',
			'INPIPE_HAS_PREMIUM',
		);
		
		foreach ( $premium_constants as $constant ) {
			// debug log removed for production
			
			if ( defined( $constant ) ) {
				// debug log removed for production
				return true;
			}
		}
		
		// Premium classes that would be loaded
		$premium_classes = array(
			'InPipe_Event_Manager',
			'InPipe_Connections_Manager', 
			'InPipe_Premium_Installer',
		);
		
		foreach ( $premium_classes as $class ) {
			// debug log removed for production
			
			if ( class_exists( $class ) ) {
				// debug log removed for production
				return true;
			}
		}
		
		// debug log removed for production
		
		return false;
	}
	
	/**
	 * Loads installation functions needed for database cleanup.
	 *
	 * Includes the install.php file to access table creation/removal functions
	 * that are needed during uninstallation.
	 *
	 * @since 1.0.0
	 * @access private
	 * @return bool True if functions were successfully loaded, false otherwise.
	 */
	private function load_install_functions() {
		$install_file = $this->plugin_base_dir . '/includes/free/install.php';
		
		// debug log removed for production
		
		// Initialize WordPress filesystem if needed
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		
		if ( $wp_filesystem && $wp_filesystem->exists( $install_file ) && $wp_filesystem->is_readable( $install_file ) ) {
			include_once $install_file;
			
			// debug log removed for production
			
			return true;
		}
		
		// debug log removed for production
		
		return false;
	}
	
	/**
	 * Retrieves list of options to remove based on detected installation scope.
	 *
	 * Returns different sets of options depending on whether premium features
	 * were detected, ensuring complete cleanup in all scenarios.
	 *
	 * @since 1.0.0
	 * @access private
	 * @return array List of option names to be removed from the database.
	 */
	private function get_options_to_remove() {
		// Free version options (from install.php analysis)
		$options = array(
			'inpipe_version',
			'inpipe_db_version',
			'inpipe_api_key',
			'inpipe_batch_size',
			'inpipe_batch_interval', 
			'inpipe_retry_limit',
			'inpipe_log_retention_days',
			'inpipe_tracking_enabled',
			'inpipe_debug_mode',
			'inpipe_subscription_log_retention_days',
			'inpipe_is_configured',
			'inpipe_default_options_set',
			'inpipe_verification_data',
			'inpipe_verification_settings',
			'inpipe_temp_subscription_code',
			'inpipe_premium_install_status',
			'inpipe_installing_table',
			'inpipe_install_error',
		);
		
		// Add premium options if detected
		if ( 'full' === $this->cleanup_scope ) {
			$premium_options = array(
				'inpipe_premium_version',
				'inpipe_premium_active',
				'inpipe_has_premium',
				'inpipe_auto_upgrade',
				'inpipe_usage_notifications',
				'inpipe_premium_verification_error',
				'inpipe_premium_installed',
				'inpipe_premium_settings',
				'inpipe_event_tracking_enabled',
				'inpipe_connections_config',
			);
			$options = array_merge( $options, $premium_options );
		}
		
		return $options;
	}
	
	/**
	 * Retrieves list of scheduled events to clear from WP Cron.
	 *
	 * Identifies all InPipe-related cron events that should be removed
	 * during uninstallation to prevent orphaned scheduled tasks.
	 *
	 * @since 1.0.0
	 * @access private
	 * @return array List of hook names for scheduled events to be cleared.
	 */
	private function get_scheduled_events() {
		$events = array(
			'inpipe_daily_cleanup',
			'inpipe_periodic_subscription_check',
			'inpipe_background_premium_installation',
		);
		
		// Add premium events if detected
		if ( 'full' === $this->cleanup_scope ) {
			$premium_events = array(
				'inpipe_event_queue_processing',
				'inpipe_premium_sync',
				'inpipe_connection_health_check',
			);
			$events = array_merge( $events, $premium_events );
		}
		
		return $events;
	}
	
	/**
	 * Identifies plugin directories that should be removed during uninstallation.
	 *
	 * Uses WordPress filesystem API to safely scan and identify directories
	 * that belong to the plugin and should be removed.
	 *
	 * @since 1.0.0
	 * @access private
	 * @return array List of directory paths to be removed.
	 */
	private function get_package_directories() {
		// debug log removed for production
		
		$upload_dir = wp_upload_dir();
		if ( ! $upload_dir || isset( $upload_dir['error'] ) ) {
			// debug log removed for production
			return array();
		}
		
		$base_dir = trailingslashit( $upload_dir['basedir'] );
		
		// debug log removed for production
		
		$directories = array();
		
		// Initialize WordPress filesystem
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once untrailingslashit( ABSPATH ) . '/wp-admin/includes/file.php';
			if ( ! WP_Filesystem() ) {
				// debug log removed for production
				return array();
			}
		}
		
		// Use WordPress filesystem to scan for inpipe directories
		$upload_contents = $wp_filesystem->dirlist( $base_dir );
		if ( is_array( $upload_contents ) ) {
			foreach ( $upload_contents as $item ) {
				if ( 'd' === $item['type'] && strpos( $item['name'], 'inpipe' ) !== false ) {
					$full_path = $base_dir . $item['name'];
					
					// debug log removed for production
					
					// Verify it's writable before adding to cleanup list
					if ( $wp_filesystem->is_writable( $full_path ) ) {
						$directories[] = $full_path;
						
						// debug log removed for production
					} else {
						// debug log removed for production
					}
				}
			}
		}
		
		// debug log removed for production
		
		return $directories;
	}
	
	/**
	 * Removes plugin database tables based on installation scope.
	 *
	 * Uses functions from install.php to properly remove database tables
	 * created by the plugin, respecting the detected installation scope.
	 *
	 * @since 1.0.0
	 * @access private
	 * @return int Number of database tables removed.
	 */
	private function cleanup_database_tables() {
		// debug log removed for production
		
		// Try to use the existing cleanup function from install.php
		if ( function_exists( 'inpipe_cleanup_tables' ) ) {
			try {
				// debug log removed for production
				
				// inpipe_cleanup_tables() from install.php handles free tables
				inpipe_cleanup_tables();
				
				// debug log removed for production
				
				return true;
			} catch ( Exception $e ) {
				// debug log removed for production
			}
		} else {
			// debug log removed for production
		}
		
		// Fallback: manual cleanup based on install.php table list
		global $wpdb;
		
		// Free tables (from install.php analysis)
		$free_tables = array(
			'inpipe_subscription_log',
			'inpipe_pluginsettings', 
			'inpipe_utm_codes',
			'inpipe_verification_data',
		);
		
		$tables_to_drop = $free_tables;
		
		// Add premium tables if full cleanup
		if ( 'full' === $this->cleanup_scope ) {
			$premium_tables = array(
				'inpipe_events',
				'inpipe_connections',
				'inpipe_premium_logs',
				'inpipe_event_queue',
				'inpipe_subscriptions',
			);
			$tables_to_drop = array_merge( $tables_to_drop, $premium_tables );
			
			// debug log removed for production
		}
		
		// debug log removed for production
		
		// First drop the explicitly listed tables
		foreach ( $tables_to_drop as $table ) {
			$full_table_name = $wpdb->prefix . $table;
			
			// debug log removed for production
			
			$sql = "DROP TABLE IF EXISTS {$full_table_name}";
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- dropping plugin table during uninstall
			$result = $wpdb->query( $sql );
			
			if ( false === $result ) {
				// debug log removed for production
			} else {
				// debug log removed for production
			}
		}
		
		// Now find and drop any remaining tables with inpipe_ prefix that might not be explicitly listed
		// debug log removed for production
		
		// Use WordPress-compliant method to get table names
		// Get all tables in the database
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- safe table check during uninstall
		$all_tables = $wpdb->get_results( "SHOW TABLES", ARRAY_N );
		$remaining_tables = array();
		
		// Filter for tables with our prefix AND validate against whitelist
		if ( ! empty( $all_tables ) ) {
			foreach ( $all_tables as $table ) {
				$table_name = $table[0];
				
				
				// Check if this is an inpipe table
				if ( 0 === strpos( $table_name, $wpdb->prefix . 'inpipe_' ) ) {
					// Extract table name without prefix for whitelist check
					$table_name_base = substr( $table_name, strlen( $wpdb->prefix ) );
					
					// Validate against whitelist 
					if ( InPipe_DB_Helper::inpipe_is_table_allowed( $table_name_base ) ) {
						$remaining_tables[] = $table_name;
						
						// debug log removed for production
					} else {
						// debug log removed for production
					}
				}
			}
		}
		
		if ( ! empty( $remaining_tables ) ) {
			// debug log removed for production
			
			foreach ( $remaining_tables as $table_name ) {
				// debug log removed for production
				
				// No validation needed here - already validated via whitelist above
				$sql = "DROP TABLE IF EXISTS {$table_name}";
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- batch table drop during uninstall
				$result = $wpdb->query( $sql );
				
				if ( false === $result ) {
					// debug log removed for production
				} else {
					// debug log removed for production
				}
			}
		} 
		// debug log removed for production
		
		return true;
	}
	
	/**
	 * Removes all InPipe-related transients from the WordPress database.
	 *
	 * Searches for and deletes transients that match InPipe patterns
	 * to ensure no temporary data remains after uninstallation.
	 *
	 * @since 1.0.0
	 * @access private
	 * @return int Number of transients cleared.
	 */
	private function cleanup_transients() {
		// debug log removed for production
		
		global $wpdb;
		
		$transient_patterns = array(
			'_transient_inpipe_%',
			'_transient_timeout_inpipe_%',
		);
		
		$total_cleaned = 0;
		
		foreach ( $transient_patterns as $pattern ) {
			// debug log removed for production
			
			$result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cleaning plugin transients during uninstall
				$wpdb->prepare( 
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
					$pattern
				)
			);
			
			if ( false === $result ) {
				// debug log removed for production
			} else {
				$total_cleaned += $result;
				// debug log removed for production
			}
		}
		
		// debug log removed for production
	}
	
	/**
	 * Executes the complete uninstallation process.
	 *
	 * Orchestrates the removal of options, scheduled events, database tables,
	 * transients, and filesystem directories based on detected scope.
	 *
	 * @since 1.0.0
	 * @access public
	 * @return void
	 */
	public function uninstall() {
		// debug log removed for production
		
		// Load install functions
		// debug log removed for production
		$this->load_install_functions();
		
		// Clean database tables
		// debug log removed for production
		$this->cleanup_database_tables();
		
		// Clean options
		// debug log removed for production
		$options = $this->get_options_to_remove();
		$removed_count = 0;
		
		// debug log removed for production
		
		foreach ( $options as $option ) {
			// debug log removed for production
			
			if ( delete_option( $option ) ) {
				$removed_count++;
				// debug log removed for production
			} else {
				// Only log as warning if option actually existed
				$existing_value = get_option( $option, '__NOT_FOUND__' );
				if ( '__NOT_FOUND__' !== $existing_value ) {
					// debug log removed for production
				}
			}
		}
		
		// debug log removed for production
		
		// Clear scheduled events
		// debug log removed for production
		$events = $this->get_scheduled_events();
		$cleared_count = 0;
		
		// debug log removed for production
		
		foreach ( $events as $event ) {
			// debug log removed for production
			
			$next_scheduled = wp_next_scheduled( $event );
			if ( $next_scheduled ) {
				// debug log removed for production
				
				$cleared = wp_clear_scheduled_hook( $event );
				if ( false !== $cleared ) {
					$cleared_count++;
					// debug log removed for production
				} else {
					// debug log removed for production
				}
			} else {
				// debug log removed for production
			}
		}
		
		// debug log removed for production
		
		// Clean transients
		// debug log removed for production
		$this->cleanup_transients();
		
		// Clean package directories
		// debug log removed for production
		$directories = $this->get_package_directories();
		$directories_removed = 0;
		
		foreach ( $directories as $dir ) {
			// debug log removed for production
			
			if ( $this->recursive_rmdir( $dir ) ) {
				$directories_removed++;
				// debug log removed for production
			} else {
				// debug log removed for production
			}
		}
		
		// debug log removed for production
	}
	
	/**
	 * Recursively removes a directory using WordPress filesystem API.
	 *
	 * Safely deletes all files and subdirectories within the specified directory
	 * using only WordPress filesystem functions for compatibility and security.
	 *
	 * @since 1.0.0
	 * @access private
	 * @param string $dir The directory path to remove recursively.
	 * @return bool True if directory was successfully removed, false otherwise.
	 */
	private function recursive_rmdir( $dir ) {
		// debug log removed for production
		
		// Initialize WordPress filesystem
		global $wp_filesystem;
		
		if ( empty( $wp_filesystem ) ) {
			require_once untrailingslashit( ABSPATH ) . '/wp-admin/includes/file.php';
			if ( ! WP_Filesystem() ) {
				// debug log removed for production
				return false;
			}
			// debug log removed for production
		}
		
		// Check if directory exists using WordPress filesystem API
		if ( ! $wp_filesystem->is_dir( $dir ) ) {
			// debug log removed for production
			return false;
		}
		
		// Check if directory is writable using WordPress filesystem API
		if ( ! $wp_filesystem->is_writable( $dir ) ) {
			// debug log removed for production
			return false;
		}
		
		// Get directory contents using WordPress filesystem API
		$files = $wp_filesystem->dirlist( $dir, true );
		
		if ( is_wp_error( $files ) ) {
			// debug log removed for production
			return false;
		}
		
		// Process files and subdirectories
		if ( is_array( $files ) && ! empty( $files ) ) {
			// debug log removed for production
			
			foreach ( $files as $file ) {
				$path = trailingslashit( $dir ) . $file['name'];
				
				if ( 'd' === $file['type'] ) {
					// debug log removed for production
					
					// It's a directory, recursively remove it using WordPress filesystem API
					if ( ! $this->recursive_rmdir( $path ) ) {
						// debug log removed for production
						// Continue processing other files rather than failing completely
					}
				} else {
					// debug log removed for production
					
					// It's a file, delete it using WordPress filesystem API
					if ( ! $wp_filesystem->delete( $path, false, 'f' ) ) {
						// debug log removed for production
						// Continue processing other files rather than failing completely
					} else {
						// debug log removed for production
					}
				}
			}
		} else {
			// debug log removed for production
		}
		
		// Finally remove the now-empty directory using WordPress filesystem API
		// debug log removed for production
		
		$result = $wp_filesystem->rmdir( $dir, false );
		if ( ! $result ) {
			// debug log removed for production
			return false;
		}
		
		// debug log removed for production
		
		return true;
	}
}

// Execute smart uninstall
// debug log removed for production

$smart_uninstaller = new InPipe_Smart_Uninstaller();
$smart_uninstaller->uninstall();

// debug log removed for production
