<?php
/**
 * Premium Loader Class.
 *
 * This class is responsible for checking premium plugin presence,
 * facilitating communication between free and premium versions,
 * and handling cleanup when verification fails.
 *
 * @package InPipe
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class InPipe_Premium_Loader {
	/**
	 * @var InPipe_Premium_Loader Singleton instance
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
	 * Get singleton instance
	 *
	 * @return InPipe_Premium_Loader.
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 * @since 1.0.0
	 */
	private function __construct() {
		// Check for premium version on init.
		add_action( 'init', array( $this, 'check_premium_presence' ), 5 );

		// Add hook for premium plugin activation.
		add_action( 'activated_plugin', array( $this, 'handle_premium_activation' ), 10, 1 );

		// Add hook for secondary verification failure.
		add_action( 'inpipe_premium_verification_failed', array( $this, 'handle_verification_failure' ), 10, 1 );

		// Add hook for admin notices.
		add_action( 'admin_notices', array( $this, 'display_premium_notices' ) );
	}

	/**
	 * Initialize WordPress filesystem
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
	 * Check if premium plugin is active
	 * @since 1.0.0
	 * @return bool True if premium is active.
	 */
	public function is_premium_active() {
		// Check if free-only mode is forced (for testing).
		if ( defined( 'INPIPE_FORCE_FREE' ) && INPIPE_FORCE_FREE ) {
			return false;
		}

		// Method 1: Check if option is set.
		if ( get_option( 'inpipe_premium_active', '' ) === '1' ) {
			return true;
		}

		// Method 2: Check if premium constant is defined.
		if ( defined( 'INPIPE_PREMIUM_ACTIVE' ) && INPIPE_PREMIUM_ACTIVE ) {
			return true;
		}

		// Method 3: Check if the premium class exists.
		if ( class_exists( 'InPipe_Premium' ) ) {
			return true;
		}

		// Method 4: Check if premium plugin is active in WordPress.
		if ( function_exists( 'is_plugin_active' ) && is_plugin_active( 'inpipe-premium/inpipe-premium.php' ) ) {
			return true;
		}

		// Method 5: Check if premium features are integrated.
		if ( get_option( 'inpipe_premium_integrated', false ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Check if premium plugin is installed (but not necessarily active)
	 * @since 1.0.0
	 * @return bool True if premium is installed.
	 */
	public function is_premium_installed() {
		// Initialize filesystem if needed
		if ( ! $this->init_filesystem() ) {
			return false;
		}

		// Check for injected premium module inside this plugin.
		if ( $this->filesystem && $this->filesystem->exists( INPIPE_PATH . 'inpipe-premium/inpipe-premium.php' ) ) {
			return true;
		}
	
		// Check for database-integrated flag.
		if ( get_option( 'inpipe_premium_integrated', false ) ) {
			return true;
		}
	
		return false;
	}

	/**
	 * Check if premium features are integrated
	 * @since 1.0.0
	 * @return bool True if premium features are integrated.
	 */
	public function is_premium_integrated() {
		return get_option( 'inpipe_premium_integrated', false );
	}

	/**
	 * Get premium version if available
	 * @since 1.0.0
	 * @return string|false Version number or false if not available.
	 */
	public function get_premium_version() {
		return get_option( 'inpipe_premium_version', false );
	}

	/**
	 * Check for premium plugin presence
	 * @since 1.0.0
	 */
	public function check_premium_presence() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}		

		// Initialize filesystem if needed
		if ( ! $this->init_filesystem() ) {
			return;
		}

		// Check if premium plugin file exists and is activated.
		$premium_plugin_path = 'inpipe-premium/inpipe-premium.php';
		if ( $this->filesystem && $this->filesystem->exists( INPIPE_PATH . 'inpipe-premium/inpipe-premium.php' ) ) {
			if ( is_plugin_active( $premium_plugin_path ) ) {
				// Premium plugin is active.
				// This will be handled by the premium plugin itself setting options.
				update_option( 'inpipe_has_premium', '1' );
			}
		} elseif ( ! $this->is_premium_integrated() ) {
			// Premium plugin is not installed and not integrated.
			delete_option( 'inpipe_premium_active' );
			delete_option( 'inpipe_has_premium' );
		}

		// Load premium files if integration is active.
		if ( $this->is_premium_integrated() ) {
			$this->load_premium_files();
		}
	}

	/**
	 * Loads premium files when premium is integrated
	 *
	 * @since 1.0.0
	 * @return void.
	 */
	private function load_premium_files() {
		// Define premium constant if not already defined.
		if ( ! defined( 'INPIPE_FREE' ) ) {
			define( 'INPIPE_FREE', false );
		}

		// Initialize filesystem if needed
		if ( ! $this->init_filesystem() ) {
			return;
		}

		// Check for premium directories.
		$premium_includes_dir = INPIPE_PATH . 'includes/premium/';

		if ( $this->filesystem && $this->filesystem->is_dir( $premium_includes_dir ) ) {
			$this->load_premium_directory( $premium_includes_dir );
		}
	}

	/**
	 * Recursively loads PHP files from a directory with security checks
	 *
	 * @since 1.0.0
	 * @param string $dir Directory to load from.
	 * @return void.
	 */
	private function load_premium_directory( $dir ) {
		// Initialize filesystem if needed
		if ( ! $this->init_filesystem() ) {
			return;
		}

		// Use wp_normalize_path for stronger protection against symlink attacks
		$normalized_dir = wp_normalize_path( $dir );
		if ( ! $this->filesystem->exists( $normalized_dir ) ) {
			// debug log removed for production
			return;
		}
	
		// Get base directory for includes
		$base_dir = wp_normalize_path( INPIPE_PATH . 'includes/premium/' );
		if ( ! $this->filesystem->exists( $base_dir ) || strpos( $normalized_dir, $base_dir ) !== 0 ) {
			// debug log removed for production
			return;
		}
	
		// debug log removed for production
	
		if ( ! $this->filesystem->is_dir( $normalized_dir ) ) {
			return;
		}
	
		// SECURITY: Uses WP_Filesystem instead of scan dir
		$files_data = $this->filesystem->dirlist( $normalized_dir );
	
		if ( ! is_array( $files_data ) ) {
			// debug log removed for production
			return;
		}
	
		foreach ( $files_data as $file_name => $file_info ) {
			// SECURITY: Sanitize filename
			$sanitized_file = sanitize_file_name( $file_name );
			
			$path = trailingslashit( $normalized_dir ) . $sanitized_file;
			$normalized_path = wp_normalize_path( $path );
	
			if ( ! $this->filesystem->exists( $normalized_path ) || strpos( $normalized_path, $base_dir ) !== 0 ) {
				// debug log removed for production
				continue;
			}
	
			if ( 'd' === $file_info['type'] ) {
				// Recursively load subdirectories
				$this->load_premium_directory( $normalized_path );
			} elseif ( 'f' === $file_info['type'] && 
					   substr( strtolower( $normalized_path ), -4 ) === '.php' ) {
				// Load PHP files
				include_once $normalized_path;
	
				// debug log removed for production
			}
		}
	}

	/**
	 * Handle premium plugin activation
	 * @since 1.0.0
	 * @param string $plugin Plugin path.
	 */
	public function handle_premium_activation( $plugin ) {
		// Only proceed if this is the premium plugin.
		if ( 'inpipe-premium/inpipe-premium.php' !== $plugin ) {
			return;
		}

		// debug log removed for production

		// Initialize filesystem if needed
		if ( ! $this->init_filesystem() ) {
			return;
		}

		// Check if install.php is available and load if needed
		if ( ! function_exists( 'inpipe_create_tables' ) ) {
			if ( $this->filesystem && $this->filesystem->exists( INPIPE_PATH . 'includes/install.php' ) ) {
				include_once INPIPE_PATH . 'includes/install.php';
			} else {
				// debug log removed for production
				return;
			}
		}

		// Create all tables including premium ones (false = not free_only).
		if ( function_exists( 'inpipe_create_tables' ) ) {
			// Pass false to create ALL tables including premium ones.
			inpipe_create_tables( false );
			// debug log removed for production
		}

		// Clear any error status that might be lingering.
		delete_option( 'inpipe_premium_verification_error' );
	}

	/**
	 * Handle verification failure from premium plugin
	 * @since 1.0.0
	 * @param array $error_data Error information from premium verification.
	 */
	public function handle_verification_failure( $error_data ) {
		// Log the verification failure.
		// debug log removed for production

		// Store error for admin notices.
		update_option( 'inpipe_premium_verification_error', $error_data );

		// Clean up premium files if requested.
		if ( isset( $error_data['clean_up'] ) && $error_data['clean_up'] ) {
			$this->remove_premium_files();
		}
	}

	/**
	 * Removes premium files and deactivates premium features
	 * @since 1.0.0
	 * @return bool True if removal succeeded, false otherwise.
	 */
	public function remove_premium_files() {
		// debug log removed for production

		// Check for integrated premium features.
		if ( $this->is_premium_integrated() ) {
			return $this->rollback_premium_integration();
		}

		// Deactivate the premium plugin first.
		if ( function_exists( 'deactivate_plugins' ) ) {
			deactivate_plugins( INPIPE_PREMIUM_FILE, true );
		}

		// Check if we have filesystem access.
		global $wp_filesystem;

		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}		

		if ( ! $wp_filesystem ) {
			// debug log removed for production
			return false;
		}

		// Get premium plugin directory using our constant.
		$premium_dir = INPIPE_PREMIUM_PATH;

		// Check if directory exists.
		if ( ! $wp_filesystem->exists( $premium_dir ) ) {
			// debug log removed for production
			return false;
		}

		// Remove the directory.
		$removed = $wp_filesystem->delete( $premium_dir, true );

		if ( ! $removed ) {
			// debug log removed for production
			return false;
		}

		// Remove options.
		delete_option( 'inpipe_premium_active' );
		delete_option( 'inpipe_has_premium' );
		delete_option( 'inpipe_premium_installed' );

		// debug log removed for production
		return true;
	}

	/**
	 * Rolls back premium integration
	 * @since 1.0.0
	 * @return bool True if rollback succeeded, false otherwise.
	 */
	public function rollback_premium_integration() {
		// Initialize the backup manager.
		if ( ! class_exists( 'InPipe_Backup_Manager' ) ) {
			// If backup manager isn't available, we can't rollback.
			return false;
		}

		$backup_manager = InPipe_Backup_Manager::get_instance();
		$result         = $backup_manager->restore_from_backup();

		if ( is_wp_error( $result ) ) {
			// debug log removed for production
			return false;
		}

		// Remove integration flags.
		delete_option( 'inpipe_premium_integrated' );
		delete_option( 'inpipe_premium_version' );
		delete_option( 'inpipe_premium_install_date' );

		// debug log removed for production

		return true;
	}

	/**
	 * Display premium-related admin notices
	 * @since 1.0.0
	 * @return void
	 */
	public function display_premium_notices() {
		// Only show on plugin pages
		$screen = get_current_screen();
		if ( ! $screen || strpos( $screen->id, 'inpipe' ) === false ) {
			return;
		}

		// Check if we have a verification error to display
		$error_data = get_option( 'inpipe_premium_verification_error', false );

		if ( $error_data && is_array( $error_data ) ) {
			$help_text = '';
			if ( isset( $error_data['clean_up'] ) && $error_data['clean_up'] ) {
				$help_text = __( 'Premium files have been removed. Please try reinstalling with a valid subscription code.', 'inpipe-by-seresa' );
			}

			inpipe_display_admin_notice(
				__( 'InPIPE Premium Verification Failed', 'inpipe-by-seresa' ),
				'error',
				array(
					'errors' => array(
						__( 'Unknown error occurred during premium verification.', 'inpipe-by-seresa' )
					),
					'help_text' => $help_text,
					'dismissible' => false
				)
			);

			// Clear the error after displaying it
			delete_option( 'inpipe_premium_verification_error' );
		}

		// Display integrated premium notice
		if ( $this->is_premium_integrated() ) {
			$version = $this->get_premium_version();
			
			$status_message = $version 
				? sprintf(
					/* translators: %s: version number */
					__( 'Premium version %s is active.', 'inpipe-by-seresa' ),
					$version
				)
				: __( 'Premium features are active.', 'inpipe-by-seresa' );

			inpipe_display_admin_notice(
				__( 'InPIPE Premium Features Integrated', 'inpipe-by-seresa' ),
				'info',
				array(
					'help_text' => $status_message,
					'dismissible' => true
				)
			);
		}
	}

	/**
	 * Get premium capability
	 * @since 1.0.0
	 * @param string $capability The capability to check.
	 * @return bool Whether the capability is available.
	 */
	public function has_premium_capability( $capability ) {
		if ( ! $this->is_premium_active() ) {
			return false;
		}

		$capabilities = array(
			'event_tracking' => true,
			'connections'    => true,
			'utm_logs'       => true,
			'usage_tracking' => true,
			'event_queue'    => true,
		);

		return isset( $capabilities[ $capability ] ) ? $capabilities[ $capability ] : false;
	}
}

/*
 * The following function is intentionally placed outside the class structure
 * to provide a simplified global access point to the Premium Loader singleton.
 * This is a common WordPress pattern for accessing singleton instances
 * while maintaining proper integration with WordPress hooks.
 */

function inpipe_premium_loader() {
	return InPipe_Premium_Loader::get_instance();
}

// Initialize the premium loader.
add_action( 'plugins_loaded', 'inpipe_premium_loader' );
