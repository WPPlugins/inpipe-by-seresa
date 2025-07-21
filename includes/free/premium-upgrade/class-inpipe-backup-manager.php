<?php
/**
 * Backup Manager Class
 *
 * Handles creating backups before premium integration and restoring from backups when rolling back.
 *
 * @package InPipe
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * InPipe Backup Manager
 *
 * Manages the backup and restore operations for premium integration.
 *
 * @since 1.0.0
 */
class InPipe_Backup_Manager extends InPipe_Base_Handler {

	/**
	 * The single instance of this class.
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    InPipe_Backup_Manager
	 */
	private static $instance = null;

	/**
	 * WordPress Filesystem API instance.
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    WP_Filesystem_Base
	 */
	private $filesystem = null;

	/**
	 * Gets the instance of this class.
	 *
	 * @since  1.0.0
	 * @return InPipe_Backup_Manager.
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Added ensure_wp_constants() call for CLI/Docker compatibility.
	 */
	private function __construct() {
		// Ensure critical constants are defined in all environments (e.g. WP-CLI, Docker)
		$this->ensure_wp_constants();
		$this->init_filesystem();
	}

	/**
	 * Ensure WordPress constants are defined for safe file operations.
	 *
	 * These constants are normally defined during a full WordPress load
	 * but are missing in some CLI or partial-load contexts like WP-CLI, Docker, or CRON jobs.
	 *
	 * @since 1.0.1
	 * @access private
	 * @return void
	 */
	private function ensure_wp_constants() {
		// debug log removed for production

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! defined( 'FS_CHMOD_FILE' ) ) {
			define( 'FS_CHMOD_FILE', ( @fileperms( ABSPATH . 'index.php' ) & 0777 | 0644 ) );
		}

		if ( ! defined( 'FS_CHMOD_DIR' ) ) {
			define( 'FS_CHMOD_DIR', ( @fileperms( ABSPATH ) & 0777 | 0755 ) );
		}

		// debug log removed for production
	}

	/**
	 * Initializes the WordPress filesystem.
	 *
	 * @since  1.0.0
	 * @return bool True if filesystem initialized successfully.
	 */
	private function init_filesystem() {
		global $wp_filesystem;

		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . '/wp-admin/includes/file.php';
			if ( ! WP_Filesystem() ) {
				return false;
			}
		}

		$this->filesystem = $wp_filesystem;
		return true;
	}

	/**
	 * Creates a backup of the plugin before premium integration.
	 *
	 * @since  1.0.0
	 * @return string|WP_Error Backup directory path on success, WP_Error on failure.
	 */
	public function create_backup() {
		// debug log removed for production

		// SECURITY: Add capability check
		if ( ! current_user_can( 'manage_options' ) ) {
			// debug log removed for production
			return new WP_Error( 'insufficient_permissions', __( 'You do not have sufficient permissions to perform this action.', 'inpipe-by-seresa' ) );
		}

		// debug log removed for production

		if ( ! $this->filesystem ) {
			// debug log removed for production
			return new WP_Error( 'filesystem_error', __( 'WordPress filesystem not available.', 'inpipe-by-seresa' ) );
		}

		// debug log removed for production

		// Define paths
		$plugin_dir = plugin_dir_path( INPIPE_FILE );
		$timestamp  = current_time( 'Y-m-d-H-i-s' );
		
		// Get the WordPress uploads directory
		$upload_dir = wp_upload_dir();
		$uploads_basedir = $upload_dir['basedir'];
		
		// debug log removed for production
		
		// SECURITY: Validate uploads directory path
		if ( ! $uploads_basedir || ! $this->filesystem->is_dir( $uploads_basedir ) ) {
			// debug log removed for production
			return new WP_Error( 'uploads_dir_missing', __( 'WordPress uploads directory does not exist.', 'inpipe-by-seresa' ) );
		}
		
		if ( ! $this->filesystem->is_writable( $uploads_basedir ) ) {
			// debug log removed for production
			return new WP_Error( 'uploads_not_writable', __( 'WordPress uploads directory is not writable.', 'inpipe-by-seresa' ) );
		}
		
		// debug log removed for production
		
		// Create parent backup directory if it doesn't exist
		$backups_base = trailingslashit( $uploads_basedir ) . 'inpipe-backups';
		
		if ( ! $this->filesystem->is_dir( $backups_base ) ) {
			// debug log removed for production
			
			// Try to create with wp_mkdir_p first (uses WP_Filesystem if available)
			$mkdir_result = wp_mkdir_p( $backups_base );
			if ( ! $mkdir_result ) {
				// debug log removed for production
				return new WP_Error( 'backup_parent_dir_creation_failed', __( 'Could not create backup parent directory.', 'inpipe-by-seresa' ) );
			}
		}
		
		// Check if the backups parent directory is writable
		if ( ! $this->filesystem->is_writable( $backups_base ) ) {
			// debug log removed for production
			return new WP_Error( 'backup_parent_not_writable', __( 'Backup parent directory is not writable.', 'inpipe-by-seresa' ) );
		}
		
		// debug log removed for production
		
		// Now create the timestamped backup directory
		$backup_dir = trailingslashit( $backups_base ) . $timestamp . '/';
		
		// debug log removed for production
		
		// Create backup directory - try wp_mkdir_p first
		if ( ! $this->filesystem->is_dir( $backup_dir ) ) {
			$mkdir_result = wp_mkdir_p( $backup_dir );
			if ( ! $mkdir_result ) {
				// Fallback to WP_Filesystem
				if ( ! $this->filesystem->mkdir( $backup_dir, 0755, true ) ) {
					// debug log removed for production
					return new WP_Error( 'backup_dir_creation_failed', __( 'Could not create backup directory.', 'inpipe-by-seresa' ) );
				}
			}
		}
		
		// Final check that backup directory exists and is writable
		if ( ! $this->filesystem->is_dir( $backup_dir ) || ! $this->filesystem->is_writable( $backup_dir ) ) {
			// debug log removed for production
			return new WP_Error( 'backup_dir_not_writable', __( 'Created backup directory is not writable.', 'inpipe-by-seresa' ) );
		}
		
		// debug log removed for production

		// Backup the dist folder (complete)
		// debug log removed for production
		$result = $this->backup_dist_folder( $plugin_dir, $backup_dir );
		if ( is_wp_error( $result ) ) {
			// debug log removed for production
			return $result;
		}

		// debug log removed for production

		// Create manifest of free includes files (for selective rollback)
		// debug log removed for production
		$result = $this->create_includes_manifest( $plugin_dir, $backup_dir );
		if ( is_wp_error( $result ) ) {
			// debug log removed for production
			return $result;
		}

		// debug log removed for production

		// Store backup information
		$backup_info = array(
			'date'     => current_time( 'mysql' ),
			'version'  => INPIPE_VERSION,
			'location' => $backup_dir,
		);

		$option_updated = update_option( 'inpipe_last_backup', $backup_info );

		// debug log removed for production

		return $backup_dir;
	}

	/**
	 * Backs up the dist folder.
	 *
	 * @since  1.0.0
	 * @param  string $plugin_dir Base plugin directory.
	 * @param  string $backup_dir Backup directory path.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	private function backup_dist_folder( $plugin_dir, $backup_dir ) {
		// debug log removed for production

		$plugin_dist_dir = trailingslashit( $plugin_dir ) . 'dist/';
		$backup_dist_dir = trailingslashit( $backup_dir ) . 'dist/';

		// debug log removed for production

		if ( ! $this->filesystem->is_dir( $plugin_dist_dir ) ) {
			// debug log removed for production
			return new WP_Error( 'dist_dir_missing', __( 'Dist directory not found in plugin.', 'inpipe-by-seresa' ) );
		}

		// debug log removed for production

		if ( ! $this->filesystem->mkdir( $backup_dist_dir, 0755 ) ) {
			// debug log removed for production
			return new WP_Error( 'dist_backup_dir_creation_failed', __( 'Could not create dist backup directory.', 'inpipe-by-seresa' ) );
		}

		// debug log removed for production

		// Use WordPress core function to copy directory recursively
		$result = copy_dir( $plugin_dist_dir, $backup_dist_dir );
		if ( is_wp_error( $result ) ) {
			// debug log removed for production
			return $result;
		}

		// debug log removed for production

		return true;
	}

	/**
	 * Creates a manifest of existing includes files using WP_Filesystem.
	 *
	 * @since  1.0.0
	 * @param  string $plugin_dir Base plugin directory.
	 * @param  string $backup_dir Backup directory path.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	private function create_includes_manifest( $plugin_dir, $backup_dir ) {
		// debug log removed for production

		$includes_dir = trailingslashit( $plugin_dir ) . 'includes/';
		$free_files   = array();

		// debug log removed for production

		if ( ! $this->filesystem->is_dir( $includes_dir ) ) {
			// debug log removed for production
			return new WP_Error( 'includes_dir_missing', __( 'Includes directory not found in plugin.', 'inpipe-by-seresa' ) );
		}

		// debug log removed for production

		// SECURITY: Use recursive directory scan with WP_Filesystem instead of RecursiveDirectoryIterator
		$free_files = $this->scan_directory_recursive( $includes_dir, $includes_dir );

		if ( is_wp_error( $free_files ) ) {
			// debug log removed for production
			return $free_files;
		}

		// debug log removed for production

		// Save manifest to backup directory
		$manifest_file = trailingslashit( $backup_dir ) . 'free-files-manifest.json';
		$manifest_data = wp_json_encode( $free_files );

		// debug log removed for production

		if ( ! $this->filesystem->put_contents( $manifest_file, $manifest_data, FS_CHMOD_FILE ) ) {
			// debug log removed for production
			return new WP_Error( 'manifest_write_failed', __( 'Could not write manifest file.', 'inpipe-by-seresa' ) );
		}

		// debug log removed for production

		return true;
	}

	/**
	 * Recursively scans directory for files using WP_Filesystem.
	 *
	 * @since  1.0.0
	 * @param  string $dir Directory to scan.
	 * @param  string $base_dir Base directory for relative path calculation.
	 * @param  int    $depth Current recursion depth.
	 * @return array|WP_Error Array of relative file paths or WP_Error on failure.
	 */
	private function scan_directory_recursive( $dir, $base_dir, $depth = 0 ) {
		// debug log removed for production

		// SECURITY: Prevent excessive recursion
		if ( $depth > 20 ) {
			// debug log removed for production
			return new WP_Error( 'max_recursion_depth', __( 'Maximum directory recursion depth reached.', 'inpipe-by-seresa' ) );
		}

		$files = array();

		// SECURITY: Use WP_Filesystem instead of scan dir
		$dir_contents = $this->filesystem->dirlist( $dir );

		if ( ! is_array( $dir_contents ) ) {
			// debug log removed for production
			return array(); // Empty directory or read failure
		}

		// debug log removed for production

		foreach ( $dir_contents as $item_name => $item_info ) {
			// SECURITY: Sanitize item name
			$sanitized_name = sanitize_file_name( $item_name );
			$item_path = trailingslashit( $dir ) . $sanitized_name;

			// SECURITY: Validate item path is within expected boundaries
			if ( false === strpos( $item_path, $base_dir ) ) {
				// debug log removed for production
				continue;
			}

			if ( 'f' === $item_info['type'] ) {
				// It's a file - add to list
				$relative_path = str_replace( $base_dir, '', $item_path );
				$files[] = $relative_path;

				// debug log removed for production
			} elseif ( 'd' === $item_info['type'] ) {
				// It's a directory - recurse into it
				// debug log removed for production

				$subdir_files = $this->scan_directory_recursive( $item_path, $base_dir, $depth + 1 );
				
				if ( is_wp_error( $subdir_files ) ) {
					return $subdir_files;
				}

				$files = array_merge( $files, $subdir_files );
			}
		}

		// debug log removed for production

		return $files;
	}

	/**
	* Restores the plugin from backup (rollback operation).
	* Called only during premium upgrade failures.
	*
	* @since  1.0.0
	* @param  string $nonce Optional nonce for verification.
	* @return bool|WP_Error True on success, WP_Error on failure.
	*/
	public function restore_from_backup( $nonce = '' ) {
		// debug log removed for production
	
		// Add capability check
		if ( ! current_user_can( 'manage_options' ) ) {
			// debug log removed for production
			return new WP_Error( 
				'insufficient_permissions', 
				__( 'You do not have sufficient permissions to perform this action.', 'inpipe-by-seresa' ) 
			);
		}
	
		// debug log removed for production
	
		// Verify nonce if provided
		if ( ! empty( $nonce ) ) {
			if ( ! wp_verify_nonce( sanitize_key( $nonce ), self::INPIPE_NONCE_PREMIUM_ROLLBACK ) ) {
				// debug log removed for production
				return new WP_Error( 
					'security_check_failed', 
					__( 'Security check failed.', 'inpipe-by-seresa' ) 
				);
			}
			// debug log removed for production
		} else {
			// debug log removed for production
		}
	
		// Check filesystem availability
		if ( ! $this->filesystem ) {
			// debug log removed for production
			return new WP_Error( 
				'filesystem_error', 
				__( 'WordPress filesystem not available.', 'inpipe-by-seresa' ) 
			);
		}
	
		// debug log removed for production
	
		// Validate backup info from database
		$backup_info = get_option( 'inpipe_last_backup', array() );
	
		// debug log removed for production
	
		if ( empty( $backup_info ) || ! is_array( $backup_info ) || empty( $backup_info['location'] ) ) {
			// debug log removed for production
			return new WP_Error( 
				'no_backup', 
				__( 'No valid backup found for rollback.', 'inpipe-by-seresa' ) 
			);
		}
	
		// Sanitize and validate backup directory path
		$backup_dir = sanitize_text_field( $backup_info['location'] );
		
		// debug log removed for production
		
		// Ensure backup directory is within WordPress uploads directory
		$upload_dir = wp_upload_dir();
		$uploads_path = wp_normalize_path( $upload_dir['basedir'] );
		$backup_dir_normalized = wp_normalize_path( $backup_dir );
		
		// debug log removed for production
		
		if ( ! $this->filesystem->is_dir( $backup_dir ) || 
			false === strpos( $backup_dir_normalized, $uploads_path ) ) {
			// debug log removed for production
			return new WP_Error( 
				'invalid_backup_path', 
				__( 'Backup directory path is invalid or outside allowed boundaries.', 'inpipe-by-seresa' ) 
			);
		}
	
		// debug log removed for production
	
		// Verify backup directory exists
		if ( ! $this->filesystem->is_dir( $backup_dir ) ) {
			// debug log removed for production
			return new WP_Error( 
				'backup_missing', 
				__( 'Backup directory not found.', 'inpipe-by-seresa' ) 
			);
		}
	
		// debug log removed for production
	
		// Get plugin directory
		$plugin_dir = plugin_dir_path( INPIPE_FILE );
	
		// debug log removed for production
	
		// Validate plugin directory
		if ( ! $plugin_dir || ! $this->filesystem->is_dir( $plugin_dir ) ) {
			// debug log removed for production
			return new WP_Error( 
				'invalid_plugin_dir', 
				__( 'Plugin directory is invalid.', 'inpipe-by-seresa' ) 
			);
		}
	
		// debug log removed for production
	
		// Restore dist folder from backup
		// debug log removed for production
		$result = $this->restore_dist_folder( $plugin_dir, $backup_dir );
		if ( is_wp_error( $result ) ) {
			// debug log removed for production
			return $result;
		}
	
		// debug log removed for production
	
		// Remove premium files from includes
		// debug log removed for production
		$result = $this->remove_premium_files( $plugin_dir, $backup_dir );
		if ( is_wp_error( $result ) ) {
			// debug log removed for production
			return $result;
		}
	
		// debug log removed for production
	
		// Clean up any empty directories
		// debug log removed for production
		$this->remove_empty_directories( $plugin_dir . 'includes/' );
		// debug log removed for production
	
		// Update plugin status
		// debug log removed for production
	
		$status_updated = update_option( 'inpipe_premium_integrated', false );
		$version_deleted = delete_option( 'inpipe_premium_version' );
	
		// debug log removed for production
	
		return true;
	}

	/**
	 * Restores the dist folder from backup.
	 *
	 * @since  1.0.0
	 * @param  string $plugin_dir Base plugin directory.
	 * @param  string $backup_dir Backup directory path.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	private function restore_dist_folder( $plugin_dir, $backup_dir ) {
		// debug log removed for production

		$plugin_dist_dir = trailingslashit( $plugin_dir ) . 'dist/';
		$backup_dist_dir = trailingslashit( $backup_dir ) . 'dist/';

		// debug log removed for production

		if ( ! $this->filesystem->is_dir( $backup_dist_dir ) ) {
			// debug log removed for production
			return new WP_Error( 'backup_dist_missing', __( 'Dist folder not found in backup.', 'inpipe-by-seresa' ) );
		}

		// debug log removed for production

		// Remove current dist directory
		if ( $this->filesystem->is_dir( $plugin_dist_dir ) ) {
			$remove_result = $this->filesystem->rmdir( $plugin_dist_dir, true );
			
			// debug log removed for production
		}

		// debug log removed for production

		// Copy backup dist directory
		$result = copy_dir( $backup_dist_dir, $plugin_dist_dir );
		if ( is_wp_error( $result ) ) {
			// debug log removed for production
			return $result;
		}

		// debug log removed for production

		return true;
	}

	/**
	 * Removes premium files from includes directory using manifest and WP_Filesystem.
	 *
	 * @since  1.0.0
	 * @param  string $plugin_dir Base plugin directory.
	 * @param  string $backup_dir Backup directory path.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	private function remove_premium_files( $plugin_dir, $backup_dir ) {
		// debug log removed for production

		$manifest_file = trailingslashit( $backup_dir ) . 'free-files-manifest.json';
		$includes_dir  = trailingslashit( $plugin_dir ) . 'includes/';

		// debug log removed for production

		if ( ! $this->filesystem->exists( $manifest_file ) ) {
			// debug log removed for production
			return new WP_Error( 'manifest_missing', __( 'Free files manifest not found in backup.', 'inpipe-by-seresa' ) );
		}

		// debug log removed for production

		$free_files_json = $this->filesystem->get_contents( $manifest_file );
		$free_files      = json_decode( $free_files_json, true );

		if ( ! is_array( $free_files ) ) {
			// debug log removed for production
			return new WP_Error( 'invalid_manifest', __( 'Invalid manifest file format.', 'inpipe-by-seresa' ) );
		}

		// debug log removed for production

		// Get current includes files using our secure directory scanner
		$current_files = $this->scan_directory_recursive( $includes_dir, $includes_dir );

		if ( is_wp_error( $current_files ) ) {
			// debug log removed for production
			return $current_files;
		}

		// debug log removed for production

		$removed_count = 0;

		// Identify and remove premium files (those not in free manifest)
		foreach ( $current_files as $current_file ) {
			if ( ! in_array( $current_file, $free_files, true ) ) {
				// This is a premium file, remove it
				$full_path = $includes_dir . $current_file;
				
				// SECURITY: Validate the path is still within includes directory
				if ( false !== strpos( $full_path, $includes_dir ) ) {
					$delete_result = $this->filesystem->delete( $full_path );
					
					if ( $delete_result ) {
						$removed_count++;
						// debug log removed for production
					} else {
						// debug log removed for production
					}
				} else {
					// debug log removed for production
				}
			}
		}

		// debug log removed for production

		return true;
	}

	/**
	 * Recursively removes empty directories using WP_Filesystem with security validation.
	 *
	 * @since  1.0.0
	 * @param  string $dir Directory to clean.
	 * @param  int    $depth Current recursion depth (for safety).
	 * @return void
	 */
	private function remove_empty_directories( $dir, $depth = 0 ) {
		// debug log removed for production

		// SECURITY: Prevent excessive recursion
		if ( $depth > 10 ) {
			// debug log removed for production
			return;
		}

		// SECURITY: Validate directory path
		if ( ! $this->filesystem->is_dir( $dir ) ) {
			// debug log removed for production
			return;
		}

		// SECURITY: Ensure we're working within plugin boundaries
		$plugin_includes = wp_normalize_path( plugin_dir_path( INPIPE_FILE ) . 'includes/' );
		$dir_normalized = wp_normalize_path( $dir );

		if ( ! $this->filesystem->is_dir( $dir ) || false === strpos( $dir_normalized, $plugin_includes ) ) {
			// debug log removed for production
			return;
		}

		// SECURITY: Use WP_Filesystem for directory listing
		$files_data = $this->filesystem->dirlist( $dir );

		if ( ! is_array( $files_data ) ) {
			// debug log removed for production
			return;
		}

		// debug log removed for production

		// Process subdirectories first (depth-first cleanup)
		foreach ( $files_data as $file_name => $file_info ) {
			// SECURITY: Sanitize file/directory name
			$sanitized_name = sanitize_file_name( $file_name );
			
			if ( 'd' === $file_info['type'] ) {
				$subdir_path = trailingslashit( $dir ) . $sanitized_name;
				
				// SECURITY: Validate constructed path
				$subdir_normalized = wp_normalize_path( $subdir_path );
				if ( false !== strpos( $subdir_normalized, $plugin_includes ) ) {
					$this->remove_empty_directories( $subdir_path, $depth + 1 );
				} else {
					// debug log removed for production
				}
			}
		}

		// Check if directory is now empty and safe to remove
		$remaining_files = $this->filesystem->dirlist( $dir );
		$is_empty = ! is_array( $remaining_files ) || empty( $remaining_files );

		// SECURITY: Never remove the base includes directory
		$is_base_includes = ( rtrim( $dir, '/' ) === rtrim( $plugin_includes, '/' ) );

		if ( $is_empty && ! $is_base_includes ) {
			// debug log removed for production
			
			$removed = $this->filesystem->rmdir( $dir );
			
			// debug log removed for production
		} else {
			// debug log removed for production
		}
	}

	/**
	 * Gets a list of all available backups with security validation.
	 *
	 * @since  1.0.0
	 * @return array List of backups.
	 */
	public function get_backups() {
		// debug log removed for production

		// SECURITY: Add capability check
		if ( ! current_user_can( 'manage_options' ) ) {
			// debug log removed for production
			return array();
		}

		// debug log removed for production

		$upload_dir = wp_upload_dir();
		$backups_dir = trailingslashit( $upload_dir['basedir'] ) . 'inpipe-backups/';
		$backups = array();

		// debug log removed for production

		// SECURITY: Validate backups directory path
		$backups_dir_normalized = wp_normalize_path( $backups_dir );
		$uploads_path_normalized = wp_normalize_path( $upload_dir['basedir'] );

		if ( ! $this->filesystem->is_dir( $backups_dir ) || 
			false === strpos( $backups_dir_normalized, $uploads_path_normalized ) ) {
			// debug log removed for production
			return array();
		}

		if ( ! $this->filesystem->is_dir( $backups_dir ) ) {
			// debug log removed for production
			return $backups;
		}

		// SECURITY: Use WP_Filesystem for directory listing instead of scan dir
		$dirs_data = $this->filesystem->dirlist( $backups_dir );

		if ( ! is_array( $dirs_data ) ) {
			// debug log removed for production
			return $backups;
		}

		// debug log removed for production

		foreach ( $dirs_data as $dir_name => $dir_info ) {
			// SECURITY: Only process directories
			if ( 'd' !== $dir_info['type'] ) {
				continue;
			}

			// SECURITY: Sanitize directory name to ensure safe filesystem usage.
			$sanitized_dir_name = sanitize_file_name( $dir_name );
			// SECURITY: Only allow directory names in the exact backup format (Y-m-d-H-i-s).
			// This acts as a whitelist since all backups are created by the plugin itself.
			try {
				$datetime = DateTime::createFromFormat( 'Y-m-d-H-i-s', $sanitized_dir_name );

				// Validate both parsing success and exact match of formatted output
				if ( ! $datetime || $datetime->format( 'Y-m-d-H-i-s' ) !== $sanitized_dir_name ) {
					throw new Exception( 'Invalid format' );
				}
			} catch ( Exception $e ) {
				// debug log removed for production
				continue;
			}

			// SECURITY: Construct paths safely
			$backup_dir = trailingslashit( $backups_dir ) . $sanitized_dir_name . '/';
			
			// SECURITY: Validate the constructed path is still within bounds
			$backup_dir_normalized = wp_normalize_path( $backup_dir );
			if ( ! $this->filesystem->is_dir( $backup_dir ) || 
				false === strpos( $backup_dir_normalized, $backups_dir_normalized ) ) {
				// debug log removed for production
				continue;
			}

			$manifest = trailingslashit( $backup_dir ) . 'free-files-manifest.json';
			
			// SECURITY: Validate manifest path is within backup directory
			if ( false === strpos( wp_normalize_path( $manifest ), $backup_dir_normalized ) ) {
				// debug log removed for production
				continue;
			}

			$backup_info = array(
				'date'     => $sanitized_dir_name,
				'location' => $backup_dir,
				'valid'    => $this->filesystem->exists( $manifest ),
			);

			$backups[] = $backup_info;

			// debug log removed for production
		}

		// debug log removed for production

		return $backups;
	}

	/**
	 * Cleanup old backups with security validation.
	 *
	 * @since  1.0.0
	 * @param  int $keep_num Number of recent backups to keep.
	 * @return int Number of backups removed.
	 */
	public function cleanup_old_backups( $keep_num = 3 ) {
		// debug log removed for production

		// SECURITY: Add capability check
		if ( ! current_user_can( 'manage_options' ) ) {
			// debug log removed for production
			return 0;
		}

		// debug log removed for production

		// SECURITY: Validate keep_num parameter
		$keep_num = absint( $keep_num );
		if ( $keep_num < 1 ) {
			$keep_num = 1; // Always keep at least 1 backup
		}
		if ( $keep_num > 10 ) {
			$keep_num = 10; // Cap at reasonable maximum
		}

		// debug log removed for production

		$backups = $this->get_backups();
		$num_removed = 0;

		// debug log removed for production

		// Sort backups by date (newest first)
		usort(
			$backups,
			function ( $a, $b ) {
				return strcmp( $b['date'], $a['date'] );
			}
		);

		// Keep only the specified number of recent backups
		if ( count( $backups ) > $keep_num ) {
			$to_remove = array_slice( $backups, $keep_num );

			// debug log removed for production

			foreach ( $to_remove as $backup ) {
				// SECURITY: Additional validation before removal
				if ( empty( $backup['location'] ) || ! is_string( $backup['location'] ) ) {
					// debug log removed for production
					continue;
				}

				// SECURITY: Validate backup path is within uploads directory
			$upload_dir = wp_upload_dir();
			$uploads_path_normalized = wp_normalize_path( $upload_dir['basedir'] );
			$backup_path_normalized = wp_normalize_path( $backup['location'] );

			if ( ! $this->filesystem->is_dir( $backup['location'] ) || 
				false === strpos( $backup_path_normalized, $uploads_path_normalized ) ) {
					// debug log removed for production
					continue;
				}

				// SECURITY: Ensure path contains backup identifier
				if ( false === strpos( $backup_path_normalized, 'inpipe-backups' ) ) {
					// debug log removed for production
					continue;
				}

				if ( $this->filesystem->is_dir( $backup['location'] ) ) {
					// debug log removed for production

					if ( $this->filesystem->rmdir( $backup['location'], true ) ) {
						++$num_removed;
						// debug log removed for production
					} else {
						// debug log removed for production
					}
				} else {
					// debug log removed for production
				}
			}
		} 
		// debug log removed for production

		// debug log removed for production

		return $num_removed;
	}
}
