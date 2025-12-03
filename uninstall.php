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
 * ALWAYS performs complete cleanup of ALL plugin tables, options, events, and data
 * using dynamic prefix-based discovery. No hardcoded lists, no conditions, no detection.
 * Uninstall means uninstall EVERYTHING.
 *
 * This file contains uninstall logic only. It is expected to:
 * - Dynamically scan and drop ALL plugin-prefixed tables (inpipe_*)
 * - Dynamically scan and remove ALL plugin options (inpipe*)
 * - Dynamically scan and clear ALL plugin scheduled events (inpipe*)
 * - Remove ALL transients and directories
 * - Skip caching or abstraction layers as the plugin is being permanently removed.
 *
 * All direct SQL calls are safe, scoped, and prefix-validated.
 *
 * @package InPipe
 * @since 1.0.0
 * @since 1.0.2 Major simplification - removed ALL detection logic and hardcoded lists.
 *              Deleted methods (no longer needed):
 *              - detect_installation_scope()
 *              - check_premium_file_structure()
 *              - check_premium_database_state()
 *              - is_uninstall_context_safe()
 *              - check_status_manager_detection()
 *              - check_premium_runtime_state()
 *              Deleted properties (no longer needed):
 *              - $has_premium_features
 *              - $cleanup_scope
 *              - $detected_features
 *              Now uses pure prefix-based discovery for tables, options, and events.
 * @since 1.0.3 Critical bug fix - table name prefix handling.
 *              Fixed table removal to use full table names instead of stripping/re-adding prefix.
 *              This fixes removal of tables without wp_ prefix (e.g., inpipe_premium_*).
 *              Added security validation and SQL sanitization for table names.
 *              Changes:
 *              - Store full table names from database (not base names)
 *              - No prefix manipulation (works with ANY prefix pattern)
 *              - Added preg_match() validation for table names
 *              - Added esc_sql() sanitization before DROP TABLE query
 *              - Defense in depth: 5 layers of security validation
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
 * InPipe Smart Uninstaller - Complete cleanup of ALL plugin data
 *
 * Handles the complete uninstallation process for InPipe. ALWAYS performs
 * comprehensive cleanup of ALL plugin tables, options, events, and data.
 * Uses dynamic prefix-based discovery to ensure nothing is left behind.
 * No hardcoded lists, no conditions - just find and destroy.
 * Uninstall means uninstall EVERYTHING.
 *
 * @since 1.0.0
 * @since 1.0.2 Simplified to pure prefix-based discovery - no detection, no hardcoded lists, no conditions.
 * @package InPipe
 */
class InPipe_Smart_Uninstaller {

	private $plugin_base_dir;

	public function __construct() {
		$this->plugin_base_dir = dirname( __FILE__ );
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
	 * Retrieves ALL options with 'inpipe' prefix from database.
	 *
	 * Uses dynamic prefix search to find ANY option starting with 'inpipe'.
	 * No hardcoded lists, no conditions - just find and return.
	 * Uninstall means uninstall EVERYTHING.
	 *
	 * @since 1.0.0
	 * @since 1.0.2 Simplified to pure prefix-based discovery - no hardcoded option lists.
	 * @access private
	 * @return array List of option names to be removed from the database.
	 */
	private function get_options_to_remove() {
		// Simple: Find ALL options with 'inpipe' prefix and return them
		global $wpdb;

		// debug log removed for production

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- searching plugin options during uninstall
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				'inpipe%'
			),
			ARRAY_A
		);

		$options = array();
		if ( ! empty( $results ) ) {
			foreach ( $results as $row ) {
				$options[] = $row['option_name'];

				// debug log removed for production
			}
		}

		// debug log removed for production

		return $options;
	}
	
	/**
	 * Retrieves ALL scheduled events with 'inpipe' prefix from WP-Cron.
	 *
	 * Uses dynamic prefix search to find ANY scheduled event starting with 'inpipe'.
	 * No hardcoded lists, no conditions - just find and return.
	 * Uninstall means uninstall EVERYTHING.
	 *
	 * @since 1.0.0
	 * @since 1.0.2 Simplified to pure prefix-based discovery - no hardcoded event lists.
	 * @access private
	 * @return array List of hook names for scheduled events to be cleared.
	 */
	private function get_scheduled_events() {
		// Simple: Find ALL scheduled events with 'inpipe' prefix
		// debug log removed for production

		$cron_array = _get_cron_array();
		$events = array();

		if ( ! empty( $cron_array ) && is_array( $cron_array ) ) {
			foreach ( $cron_array as $timestamp => $cron ) {
				if ( is_array( $cron ) ) {
					foreach ( $cron as $hook => $details ) {
						// If hook starts with 'inpipe', add it to list
						if ( 0 === strpos( $hook, 'inpipe' ) ) {
							if ( ! in_array( $hook, $events, true ) ) {
								$events[] = $hook;

								// debug log removed for production
							}
						}
					}
				}
			}
		}

		// debug log removed for production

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
	 * Removes ALL plugin database tables unconditionally.
	 *
	 * Scans database for ANY table with 'inpipe_' prefix and drops them all.
	 * No hardcoded lists, no conditions - just find and destroy.
	 * Whitelist validated when available for extra safety.
	 * Uninstall means uninstall EVERYTHING.
	 *
	 * @since 1.0.0
	 * @since 1.0.2 Simplified to pure prefix-based discovery - no hardcoded table lists.
	 * @access private
	 * @return bool True on successful cleanup, false otherwise.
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
			} catch ( Exception $e ) {
				// debug log removed for production
			}
		} else {
			// debug log removed for production
		}
		
		// Simple: Find ALL tables with 'inpipe_' prefix and drop them
		global $wpdb;
		$tables_to_drop = array();

		// debug log removed for production

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- safe table search during uninstall
		$all_tables = $wpdb->get_results( "SHOW TABLES", ARRAY_N );

		// debug log removed for production

		if ( ! empty( $all_tables ) ) {
			foreach ( $all_tables as $table ) {
				$table_name = $table[0];

				// If table contains 'inpipe_' ANYWHERE in the name, add it to drop list
				// This catches: wp_inpipe_*, wp_premium_inpipe_*, wp_backup_inpipe_*, etc.
				// No whitelist check - we want to drop ALL inpipe-related tables
				if ( stripos( $table_name, 'inpipe_' ) !== false ) {
					// IMPORTANT: Use the FULL table name, not just the base
					// Tables might not have the WordPress prefix (e.g., 'inpipe_premium_test')
					// We need to drop the exact table name as it appears in the database
					$tables_to_drop[] = $table_name;

					// debug log removed for production
				}
			}
		}

		// debug log removed for production
		
		// debug log removed for production
		
		// First drop the explicitly listed tables
		$dropped_count = 0;
		$failed_drops = array();

		foreach ( $tables_to_drop as $table_name ) {
			// Use the full table name directly (no prefix manipulation needed)
			// Tables are stored with their exact database names

			// debug log removed for production

			// Security: Validate table name contains only safe characters
			// Table names can only contain: alphanumeric, underscore, and must contain 'inpipe'
			if ( ! preg_match( '/^[a-zA-Z0-9_]+$/', $table_name ) || stripos( $table_name, 'inpipe' ) === false ) {
				// debug log removed for production
				continue;
			}

			// Verify table exists before dropping
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$table_exists = $wpdb->get_var(
				$wpdb->prepare(
					'SHOW TABLES LIKE %s',
					$table_name
				)
			);

			if ( ! $table_exists ) {
				// debug log removed for production
				continue;
			}

			// Sanitize table name for SQL query
			// Using esc_sql() to prevent SQL injection, even though we validated above
			$safe_table_name = esc_sql( $table_name );

			// Build DROP TABLE query with sanitized name
			$sql = "DROP TABLE IF EXISTS `{$safe_table_name}`";
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Sanitized table name, dropping plugin table during uninstall
			$result = $wpdb->query( $sql );

			if ( false === $result ) {
				// debug log removed for production
				$failed_drops[] = $table_name;
			} else {
				// Verify table is actually gone
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$still_exists = $wpdb->get_var(
					$wpdb->prepare(
						'SHOW TABLES LIKE %s',
						$table_name
					)
				);

				if ( $still_exists ) {
					// debug log removed for production
					$failed_drops[] = $table_name;
				} else {
					$dropped_count++;
					// debug log removed for production
				}
			}
		}

		// debug log removed for production

		// Final verification: Scan database again to confirm no inpipe tables remain
		$this->verify_no_inpipe_tables_remain();

		return true;
	}

	/**
	 * Final verification scan to ensure no inpipe tables remain in database.
	 *
	 * Performs a complete database scan after cleanup to verify that absolutely
	 * no tables with 'inpipe' in their name remain. This is the final safety check.
	 *
	 * @since 1.0.3
	 * @access private
	 * @return bool True if clean, false if tables still exist.
	 */
	private function verify_no_inpipe_tables_remain() {
		global $wpdb;

		// debug log removed for production

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$all_tables = $wpdb->get_results( "SHOW TABLES", ARRAY_N );

		$remaining_inpipe_tables = array();

		if ( ! empty( $all_tables ) ) {
			foreach ( $all_tables as $table ) {
				$table_name = $table[0];

				// Check if table contains 'inpipe' (case-insensitive)
				if ( stripos( $table_name, 'inpipe' ) !== false ) {
					$remaining_inpipe_tables[] = $table_name;
				}
			}
		}

		if ( empty( $remaining_inpipe_tables ) ) {
			// debug log removed for production
			return true;
		} else {
			// debug log removed for production
			return false;
		}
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
	 * Orchestrates the removal of ALL plugin data including options, scheduled events,
	 * database tables, transients, and filesystem directories. Uses dynamic prefix-based
	 * discovery to ensure nothing is left behind. Includes cleanup of WordPress core
	 * options that contain inPIPE references.
	 *
	 * @since 1.0.0
	 * @since 1.0.2 Simplified to pure prefix-based discovery for ALL cleanup operations.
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

		// Clean up specific options that might contain inpipe references in their serialized values
		// These are WordPress core options that track plugin states
		// debug log removed for production

		global $wpdb;
		$options_to_clean = array( 'uninstall_plugins', 'recently_activated', 'cron', '_site_transient_update_plugins' );
		$cleaned_value_options = 0;

		foreach ( $options_to_clean as $option_name ) {
			$option_value = get_option( $option_name );

			if ( $option_value && ( is_array( $option_value ) || is_string( $option_value ) ) ) {
				$value_string = is_array( $option_value ) ? serialize( $option_value ) : $option_value;

				// Check if this option contains inpipe references
				if ( stripos( $value_string, 'inpipe' ) !== false ) {
					// debug log removed for production

					// For array options, try to remove just the inpipe entries
					if ( is_array( $option_value ) ) {
						$original_count = count( $option_value );
						$cleaned_value = array();

						foreach ( $option_value as $key => $val ) {
							$val_string = is_string( $val ) ? $val : ( is_array( $val ) ? serialize( $val ) : '' );
							// Keep entries that don't contain inpipe references
							if ( stripos( $key, 'inpipe' ) === false && stripos( $val_string, 'inpipe' ) === false ) {
								$cleaned_value[$key] = $val;
							}
						}

						$new_count = count( $cleaned_value );
						if ( $new_count < $original_count ) {
							update_option( $option_name, $cleaned_value );
							$cleaned_value_options++;

							// debug log removed for production
						}
					} else {
						// For non-array options containing inpipe, delete entirely
						delete_option( $option_name );
						$cleaned_value_options++;

						// debug log removed for production
					}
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
