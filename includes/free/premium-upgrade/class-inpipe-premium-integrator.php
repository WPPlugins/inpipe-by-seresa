<?php
/**
 * Premium Integrator Class
 *
 * Handles integration of premium features into the free plugin.
 *
 * @package InPipe
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'InPipe_Premium_Integrator' ) ) :

	/**
	 * Class InPipe_Premium_Integrator
	 *
	 * @package InPipe
	 * @since   1.0.0
	 */
	class InPipe_Premium_Integrator {

		/**
		 * Option key for premium logs.
		 *
		 * @since 1.0.0
		 * @var string
		 */
		const LOG_OPTION = 'inpipe_premium_logs';
		
		/**
		 * WordPress Filesystem API instance.
		 *
		 * @since 1.0.0
		 * @access private
		 * @var WP_Filesystem_Base
		 */
		private $filesystem = null;

		/**
		 * Constructor.
		 *
		 * @since 1.0.0
		 */
		public function __construct() {}

		/**
		 * Initialize WordPress filesystem
		 *
		 * @since 1.0.0
		 * @return bool True if initialized successfully
		 */
		private function init_filesystem() {
			if ($this->filesystem) {
				return true;
			}
			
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
		 * Integrate premium package into the free plugin.
		 *
		 * @since 1.0.0
		 * @since 1.0.1 Added proper rollback mechanism for partial failures.
		 * 				Added support for wrapper directory structure in premium packages.
		 * 				Added debug comments.
		 * 				Added Status Manager integration hook for automatic premium status update.
		 * @since 1.0.3 Updated to use subscription_type and plan_type from saved option instead of hardcoded values.
		 * @param string $package_dir Directory containing premium package.
		 * @return true|WP_Error True on success, WP_Error on failure.
		 */
		public function integrate_package( $package_dir ) {
			// Initialize filesystem
			if ( ! $this->init_filesystem() ) {
				return new WP_Error( 'filesystem_error', __( 'Could not initialize WordPress filesystem.', 'inpipe-by-seresa' ) );
			}

			$package_dir = wp_normalize_path( trailingslashit( sanitize_text_field( $package_dir ) ) );

			$upload_dir       = wp_upload_dir();
			$base_upload_path = wp_normalize_path( trailingslashit( $upload_dir['basedir'] ) );

			if ( strpos( $package_dir, $base_upload_path ) !== 0 ) {
				// debug log removed for production
				return new WP_Error( 'invalid_package_location', __( 'Invalid premium package location.', 'inpipe-by-seresa' ) );
			}

			if ( ! $this->filesystem->is_dir( $package_dir ) ) {
				return new WP_Error( 'invalid_package_dir', __( 'Invalid premium package directory.', 'inpipe-by-seresa' ) );
			}

			if ( ! defined( 'INPIPE_FILE' ) ) {
				return new WP_Error( 'plugin_constant_missing', __( 'Plugin file reference not defined.', 'inpipe-by-seresa' ) );
			}

			// debug log removed for production

			// Check if this is a wrapper directory structure
			$package_contents = $this->filesystem->dirlist($package_dir);
			inpipe_debug_log('Package contents: ' . print_r($package_contents, true));
			
			// Look for a single subdirectory that contains the actual package
			$actual_package_dir = $package_dir;
			if (count($package_contents) === 1) {
				$first_item = array_values($package_contents)[0];
				if ($first_item['type'] === 'd') {
					$potential_wrapper = $package_dir . $first_item['name'] . '/';
					inpipe_debug_log('Found potential wrapper directory: ' . $potential_wrapper);
					
					// Check if this subdirectory contains includes/ or dist/
					$sub_contents = $this->filesystem->dirlist($potential_wrapper);
					$has_includes = isset($sub_contents['includes']);
					$has_dist = isset($sub_contents['dist']);
					
					inpipe_debug_log('Subdirectory contents: ' . print_r($sub_contents, true));
					inpipe_debug_log('Has includes: ' . ($has_includes ? 'Yes' : 'No'));
					inpipe_debug_log('Has dist: ' . ($has_dist ? 'Yes' : 'No'));
					
					if ($has_includes || $has_dist) {
						$actual_package_dir = $potential_wrapper;
						inpipe_debug_log('Using wrapper subdirectory as package directory: ' . $actual_package_dir);
					}
				}
			}
			
			// debug log removed for production

			$plugin_dir = plugin_dir_path( INPIPE_FILE );

			// Use the singleton pattern to get the backup manager instance
			$backup_manager = InPipe_Backup_Manager::get_instance();
			$backup_result  = $backup_manager->create_backup();
			if ( is_wp_error( $backup_result ) ) {
				return $backup_result;
			}

			// STEP 1: Inject includes (premium files) - use actual package directory
			$result = $this->inject_includes( $actual_package_dir, $plugin_dir );
			if ( is_wp_error( $result ) ) {
				// debug log removed for production
				
				// Rollback: Restore from backup since inject_includes failed
				$this->rollback_integration( $backup_manager );
				return $result;
			}

			// STEP 2: Overwrite dist folder - use actual package directory
			$result = $this->overwrite_dist( $actual_package_dir, $plugin_dir );
			if ( is_wp_error( $result ) ) {
				// debug log removed for production
				
				// CRITICAL FIX: Rollback since premium files were installed but dist failed
				$this->rollback_integration( $backup_manager );
				return $result;
			}

			// Flush OPcache so PHP compiles the new premium files from disk instead of
			// serving stale bytecode — a cached old file + a fresh new file can produce
			// fatal mismatches (e.g. a class that uses traits added in the new version).
			if ( function_exists( 'opcache_reset' ) ) {
				opcache_reset();
			}

			// SUCCESS: Mark as integrated
			update_option( 'inpipe_premium_integrated', true );
			$premium_version = $this->get_package_version( $actual_package_dir );
			update_option( 'inpipe_premium_version', $premium_version );
			$install_date = current_time( 'mysql' );
			update_option( 'inpipe_premium_install_date', $install_date );
			
			// Create data for post-install hooks
			$trigger_data = array(
				'version' => $premium_version,
				'install_date' => $install_date,
				'package_dir' => $actual_package_dir,
				'plugin_dir' => $plugin_dir
			);

			// UPDATE SETTINGS TABLE with valid fields only
			if ( class_exists( 'InPipe_Settings_Manager' ) ) {
				try {
					$settings_manager = InPipe_Settings_Manager::get_instance();
					
					// Get subscription data from the saved option (populated by subscription manager)
					$subscription_data = get_option( 'inpipe_subscription', array() );

					// Update subscription_type from API response (e.g., "trial", "pro", "business")
					$subscription_type = isset( $subscription_data['subscription_type'] )
						? sanitize_text_field( $subscription_data['subscription_type'] )
						: 'trial';
					$settings_manager->update_setting( 'subscription_type', $subscription_type );

					// Update plan_type from API response (e.g., "Monthly", "Yearly")
					$plan_type = isset( $subscription_data['plan_type'] )
						? sanitize_text_field( $subscription_data['plan_type'] )
						: '';
					if ( ! empty( $plan_type ) ) {
						$settings_manager->update_setting( 'plan_type', $plan_type );
					}

					// Update subscription_status to active
					$settings_manager->update_setting( 'subscription_status', 'active' );

					// Update plugin version
					$settings_manager->update_setting( 'plugin_version', INPIPE_VERSION );
					
					// debug log removed for production
					
				} catch ( Exception $e ) {
					// debug log removed for production
					
					// Log but don't fail the integration for this
					$this->log( 'settings_update', false, 'Failed to update settings table: ' . $e->getMessage() );
				}
			}

			do_action( 'inpipe_premium_post_install_cleanup', $trigger_data );	// Clean up function IN premium
			
			// Notify Status Manager that premium status has changed
			// debug log removed for production
			
			// Call Status Manager integration hooks
			if (class_exists('InPipe_Status_Manager')) {
				// debug log removed for production
				
				// Tell Status Manager premium files are installed
				InPipe_Status_Manager::on_premium_files_installed();
				
				// Update premium version in Status Manager
				update_option('inpipe_premium_version', $premium_version);
				
				// Tell Status Manager subscription state has changed
				InPipe_Status_Manager::on_subscription_changed();
				
				// Tell Status Manager integration is complete
				InPipe_Status_Manager::on_premium_integrated();
			}
			
			$this->log( 'integration', true, __( 'Premium features successfully integrated.', 'inpipe-by-seresa' ) );

			return true;
		}

		/**
		 * Rollback integration on failure
		 *
		 * @since 1.0.1
		 * @param InPipe_Backup_Manager $backup_manager Backup manager instance.
		 * @return void
		 */
		private function rollback_integration( $backup_manager ) {
			// debug log removed for production
			
			try {
				$rollback_result = $backup_manager->restore_from_backup();
				
				if ( is_wp_error( $rollback_result ) ) {
					// debug log removed for production
					
					// Log the rollback failure but don't throw - original error is more important
					$this->log( 'rollback', false, 'Integration rollback failed: ' . $rollback_result->get_error_message() );
				} else {
					// debug log removed for production
					
					$this->log( 'rollback', true, 'Integration rolled back successfully' );
				}
				
				// ROLLBACK SETTINGS TABLE CHANGES
				if ( class_exists( 'InPipe_Settings_Manager' ) ) {
					try {
						$settings_manager = InPipe_Settings_Manager::get_instance();
						
						// Revert subscription_type back to free
						$settings_manager->update_setting( 'subscription_type', 'free' );
						
						// debug log removed for production
						
					} catch ( Exception $e ) {
						// debug log removed for production
						unset( $e );
					}
				}
				
				// ROLLBACK WORDPRESS OPTIONS
				delete_option( 'inpipe_premium_integrated' );
				delete_option( 'inpipe_premium_version' );
				delete_option( 'inpipe_premium_install_date' );
				
				// debug log removed for production
				
			} catch ( Exception $e ) {
				// debug log removed for production
				
				// Log but don't throw - we want to return the original integration error
				$this->log( 'rollback', false, 'Integration rollback exception: ' . $e->getMessage() );
			}
		}

		/**
		 * Inject premium includes files with security checks
		 *
		 * @since 1.0.0
		 * @param string $package_dir Package directory.
		 * @param string $plugin_dir Plugin directory.
		 * @return true|WP_Error
		 */
		protected function inject_includes( $package_dir, $plugin_dir ) {
			// Initialize filesystem
			if ( ! $this->init_filesystem() ) {
				return new WP_Error( 'filesystem_error', __( 'Could not initialize WordPress filesystem.', 'inpipe-by-seresa' ) );
			}
			
			// debug log removed for production

			// Normalize paths for secure comparison
			$package_dir = wp_normalize_path( $package_dir );
			$plugin_dir  = wp_normalize_path( $plugin_dir );

			// Validate directories exist using WP_Filesystem
			if ( ! $this->filesystem->is_dir( $package_dir ) || ! $this->filesystem->is_dir( $plugin_dir ) ) {
				// debug log removed for production
				return new WP_Error( 'invalid_path', __( 'Invalid directory path.', 'inpipe-by-seresa' ) );
			}
			
			// debug log removed for production
			
			// First, check for standard includes directory location
			$premium_includes_dir = trailingslashit( $package_dir ) . 'includes/';
			$plugin_includes_dir  = trailingslashit( $plugin_dir ) . 'includes/';
			
			// debug log removed for production

			// If standard location doesn't exist, look for alternative locations
			if ( ! $this->filesystem->is_dir( $premium_includes_dir ) ) {
				// debug log removed for production
				
				// Check if there's a src or source directory with premium content
				$possible_includes_locations = array(
					trailingslashit( $package_dir ) . 'src/includes/',
					trailingslashit( $package_dir ) . 'source/includes/',
					trailingslashit( $package_dir ) . 'premium/includes/',
					// Check for alternative directory names 
					trailingslashit( $package_dir ) . 'src/',
					trailingslashit( $package_dir ) . 'premium/',
				);
				
				// Look for package directory contents to learn structure
				// debug log removed for production
				
				// Try to find any viable includes directory
				$found_premium_includes = false;
				foreach ( $possible_includes_locations as $possible_location ) {
					// debug log removed for production
					
					if ( $this->filesystem->is_dir( $possible_location ) ) {
						// debug log removed for production
						
						$premium_includes_dir = $possible_location;
						$found_premium_includes = true;
						break;
					}
				}
				
				// If still not found, look for any directory that contains 'premium' files
				if ( ! $found_premium_includes ) {
					// debug log removed for production
					
					// SECURITY: Uses WP_Filesystem instead of scan dir
					$package_contents = $this->filesystem->dirlist( $package_dir );
					
					if ( is_array( $package_contents ) ) {
						foreach ( $package_contents as $item_name => $item_info ) {
							// SECURITY: Only process directories
							if ( 'd' !== $item_info['type'] ) {
								continue;
							}
							
							// SECURITY: Sanitize item name
							$sanitized_item = sanitize_file_name( $item_name );
							$full_path = trailingslashit( $package_dir ) . $sanitized_item;
							
							// SECURITY: Validate constructed path
							$full_path_normalized = wp_normalize_path( $full_path );
							$package_dir_normalized = wp_normalize_path( $package_dir );
							
							if ( $this->filesystem->is_dir( $full_path ) && 
								 false !== strpos( $full_path_normalized, $package_dir_normalized ) ) {
								
								// Check subdirectory for includes folder
								$includes_path = trailingslashit( $full_path ) . 'includes';
								
								if ( $this->filesystem->is_dir( $includes_path ) ) {
									// debug log removed for production
									
									$premium_includes_dir = trailingslashit( $includes_path );
									$found_premium_includes = true;
									break;
								}
							}
						}
					}
					
					// If still not found, try one more approach - look for any PHP files with premium in name
					if ( ! $found_premium_includes ) {
						// debug log removed for production
						
						// As a last resort, use the package dir itself if it has any premium PHP files
						$has_premium_files = false;
						
						// SECURITY: Uses WP_Filesystem instead of scan dir
						$package_contents = $this->filesystem->dirlist( $package_dir );
						
						if ( is_array( $package_contents ) ) {
							foreach ( $package_contents as $item_name => $item_info ) {
								// SECURITY: Only process files
								if ( 'f' !== $item_info['type'] ) {
									continue;
								}
								
								// SECURITY: Sanitize filename
								$sanitized_filename = sanitize_file_name( $item_name );
								
								// Check for premium indicators in PHP files
								if ( false !== strpos( $sanitized_filename, '.php' ) && 
									 ( false !== strpos( strtolower( $sanitized_filename ), 'premium' ) || 
									   false !== strpos( strtolower( $sanitized_filename ), 'pro' ) ) ) {
									
									$has_premium_files = true;
									break;
								}
							}
						}
						
						if ( $has_premium_files ) {
							// debug log removed for production
							
							$premium_includes_dir = trailingslashit( $package_dir );
							$found_premium_includes = true;
						}
					}
				}
				
				// If still nothing found, fail with helpful message
				if ( ! $found_premium_includes ) {
					// debug log removed for production
					return new WP_Error( 'missing_includes', __( 'Premium includes directory not found in package. Please contact support.', 'inpipe-by-seresa' ) );
				}
			} 
			
			// debug log removed for production

			// Security check - verify premium_includes_dir is within package_dir or uses valid path
			$normalized_includes_dir = wp_normalize_path( $premium_includes_dir );
			if ( ! $this->filesystem->is_dir( $premium_includes_dir ) ) {
				// debug log removed for production
				return new WP_Error( 'security_path_validation', __( 'Premium includes directory does not exist.', 'inpipe-by-seresa' ) );
			}
			
			// Make sure the premium directory is within our package directory (security check)
			$package_dir_normalized = wp_normalize_path( $package_dir );
			if ( strpos( $normalized_includes_dir, $package_dir_normalized ) !== 0 ) {
				// debug log removed for production
				return new WP_Error( 'security_path_validation', __( 'Invalid premium includes path.', 'inpipe-by-seresa' ) );
			}

			// Check plugin includes directory exists or create it
			if ( ! $this->filesystem->is_dir( $plugin_includes_dir ) ) {
				// debug log removed for production
				
				if ( ! $this->filesystem->mkdir( $plugin_includes_dir, FS_CHMOD_DIR ) ) {
					// debug log removed for production
					return new WP_Error( 'create_includes_failed', __( 'Could not create includes directory.', 'inpipe-by-seresa' ) );
				}
			}
			
			// Great! Now let's try to copy premium includes into our plugin
			// debug log removed for production
			
			// If premium includes directory doesn't contain 'premium' folder, create it
			$premium_subdir = trailingslashit( $premium_includes_dir ) . 'premium/';
			$plugin_premium_dir = trailingslashit( $plugin_includes_dir ) . 'premium/';
			
			// Ensure destination directory exists
			if ( ! $this->filesystem->is_dir( $plugin_premium_dir ) ) {
				// debug log removed for production
				
				if ( ! $this->filesystem->mkdir( $plugin_premium_dir, FS_CHMOD_DIR ) ) {
					// debug log removed for production
					return new WP_Error( 'create_premium_dir_failed', __( 'Could not create premium directory.', 'inpipe-by-seresa' ) );
				}
			}
			
			// If premium_subdir exists, copy its contents to plugin_premium_dir
			if ( $this->filesystem->is_dir( $premium_subdir ) ) {
				// debug log removed for production
				
				// Copy directory contents
				$this->copy_dir_contents( $premium_subdir, $plugin_premium_dir );
			} else {
				// No premium subdirectory, try to copy all PHP files from premium_includes_dir to plugin_premium_dir
				// debug log removed for production
				
				$this->copy_php_files( $premium_includes_dir, $plugin_premium_dir );
			}
			
			// debug log removed for production
			
			return true;
		}

		/**
		 * Overwrite dist folder.
		 *
		 * @since 1.0.0
		 * @param string $package_dir Package directory.
		 * @param string $plugin_dir Plugin directory.
		 * @return true|WP_Error
		 */
		protected function overwrite_dist( $package_dir, $plugin_dir ) {
			// Initialize filesystem
			if ( ! $this->init_filesystem() ) {
				return new WP_Error( 'filesystem_error', __( 'Could not initialize WordPress filesystem.', 'inpipe-by-seresa' ) );
			}

			$premium_dist_dir = trailingslashit( $package_dir ) . 'dist/';
			$plugin_dist_dir  = trailingslashit( $plugin_dir ) . 'dist/';

			if ( ! $this->filesystem->is_dir( $premium_dist_dir ) ) {
				return new WP_Error( 'missing_dist', __( 'Premium dist directory not found.', 'inpipe-by-seresa' ) );
			}

			if ( $this->filesystem->is_dir( $plugin_dist_dir ) ) {
				$this->filesystem->rmdir( $plugin_dist_dir, true );
			}

			return copy_dir( $premium_dist_dir, $plugin_dist_dir );
		}

		/**
		 * Get premium version.
		 *
		 * @since 1.0.0
		 * @param string $package_dir Package directory.
		 * @return string
		 */
		protected function get_package_version( $package_dir ) {
			// Initialize filesystem
			if ( ! $this->init_filesystem() ) {
				return '';
			}

			$version_file = trailingslashit( $package_dir ) . 'version.txt';

			if ( $this->filesystem->exists( $version_file ) ) {
				$version = trim( $this->filesystem->get_contents( $version_file ) );
				if ( ! empty( $version ) ) {
					return $version;
				}
			}

			return defined( 'INPIPE_VERSION' ) ? INPIPE_VERSION : '1.0.0';
		}

		/**
		 * Log premium actions.
		 *
		 * @since 1.0.0
		 * @param string $action Action name.
		 * @param bool   $success Success flag.
		 * @param string $message Log message.
		 * @return void
		 */
		protected function log( $action, $success, $message = '' ) {
			$logs   = get_option( self::LOG_OPTION, array() );
			$logs[] = array(
				'action'  => $action,
				'success' => $success,
				'message' => $message,
				'date'    => current_time( 'mysql' ),
				'user_id' => get_current_user_id(),
				'ip'      => $this->get_user_ip(),
			);

			if ( count( $logs ) > 100 ) {
				$logs = array_slice( $logs, -100 );
			}

			update_option( self::LOG_OPTION, $logs );
		}

		/**
		 * Copy all contents of a directory to another directory
		 *
		 * @since 1.0.0
		 * @param string $source_dir Source directory.
		 * @param string $dest_dir Destination directory.
		 * @return bool True on success.
		 */
		protected function copy_dir_contents( $source_dir, $dest_dir ) {
			// Initialize filesystem
			if ( ! $this->init_filesystem() ) {
				return false;
			}
			
			// debug log removed for production
			
			// Make sure source directory exists
			if ( ! $this->filesystem->is_dir( $source_dir ) ) {
				// debug log removed for production
				return false;
			}
			
			// Make sure destination directory exists
			if ( ! $this->filesystem->is_dir( $dest_dir ) ) {
				// debug log removed for production
				if ( ! $this->filesystem->mkdir( $dest_dir, FS_CHMOD_DIR ) ) {
					// debug log removed for production
					return false;
				}
			}
			
			// Get directory contents
			$dir_contents = $this->filesystem->dirlist( $source_dir, false );
			if ( ! $dir_contents ) {
				// debug log removed for production
				return true; // Nothing to copy, not an error
			}
			
			// debug log removed for production
			
			// Copy each file and directory
			foreach ( $dir_contents as $item => $item_data ) {
				$source_path = trailingslashit( $source_dir ) . $item;
				$dest_path = trailingslashit( $dest_dir ) . $item;
				
				if ( $item_data['type'] === 'd' ) {
					// It's a directory, recursively copy
					if ( ! $this->filesystem->is_dir( $dest_path ) ) {
						// Create directory if it doesn't exist
						$this->filesystem->mkdir( $dest_path, FS_CHMOD_DIR );
					}
					$this->copy_dir_contents( $source_path, $dest_path );
				} else {
					// It's a file, just copy
					$this->filesystem->copy( $source_path, $dest_path, true );
				}
			}
			
			// debug log removed for production
			
			return true;
		}
		
		/**
		 * Copy PHP files from one directory to another
		 *
		 * @since 1.0.0
		 * @param string $source_dir Source directory.
		 * @param string $dest_dir Destination directory.
		 * @return bool True on success.
		 */
		protected function copy_php_files( $source_dir, $dest_dir ) {
			// Initialize filesystem
			if ( ! $this->init_filesystem() ) {
				return false;
			}
			
			// debug log removed for production
			
			// Make sure source directory exists
			if ( ! $this->filesystem->is_dir( $source_dir ) ) {
				// debug log removed for production
				return false;
			}
			
			// Make sure destination directory exists
			if ( ! $this->filesystem->is_dir( $dest_dir ) ) {
				// debug log removed for production
				if ( ! $this->filesystem->mkdir( $dest_dir, FS_CHMOD_DIR ) ) {
					// debug log removed for production
					return false;
				}
			}
			
			// Get directory contents
			$dir_contents = $this->filesystem->dirlist( $source_dir, false );
			if ( ! $dir_contents ) {
				// debug log removed for production
				return true; // Nothing to copy, not an error
			}
			
			$copied_count = 0;
			
			// Copy PHP files only
			foreach ( $dir_contents as $item => $item_data ) {
				// Only copy PHP files
				if ( $item_data['type'] === 'f' && pathinfo( $item, PATHINFO_EXTENSION ) === 'php' ) {
					$source_path = trailingslashit( $source_dir ) . $item;
					$dest_path = trailingslashit( $dest_dir ) . $item;
					
					// debug log removed for production
					
					$this->filesystem->copy( $source_path, $dest_path, true );
					$copied_count++;
				}
			}
			
			// debug log removed for production
			
			return true;
		}

		/**
		 * Get user's IP address with validation
		 *
		 * @since 1.0.0
		 * @return string IP address or empty string
		 */
		protected function get_user_ip() {
			$ip_fields = array( 'HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' );
			$data      = inpipe_extract_fields( $_SERVER, $ip_fields, false );

			$ip = '';  // Return empty string instead of 'unknown'

			// Check in order of preference
			if ( ! empty( $data['HTTP_CLIENT_IP'] ) ) {
				$ip = $data['HTTP_CLIENT_IP'];
			} elseif ( ! empty( $data['HTTP_X_FORWARDED_FOR'] ) ) {
				$ips = explode( ',', $data['HTTP_X_FORWARDED_FOR'] );
				$ip  = trim( $ips[0] );
			} elseif ( ! empty( $data['REMOTE_ADDR'] ) ) {
				$ip = $data['REMOTE_ADDR'];
			}

			// Validate IP format - return empty string if invalid
			if ( $ip !== '' && ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				$ip = '';
			}

			return $ip;
		}
	}

endif;
