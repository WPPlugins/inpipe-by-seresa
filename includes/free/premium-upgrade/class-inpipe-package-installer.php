<?php
/**
 * Package Installer
 *
 * Handles secure downloading and installing of premium package.
 *
 * @package InPipe
 * @since 1.0.0
 * @since 1.0.1 Fixed nonce reuse issue in download process.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class InPipe_Package_Installer
 */
class InPipe_Package_Installer extends InPipe_Base_Handler {

	/**
	 * API URL for package download
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Removed trailing slash to match server route configuration.
	 * @var string
	 */
	private $api_url = 'https://sub.seresa.app/premium-downloader/v1/download';
	// NO trailing slash!

	/**
	 * WordPress Filesystem instance
	 *
	 * @var WP_Filesystem_Base
	 */
	private $filesystem = null;

	/**
	 * Whether this is an update (full replacement) vs upgrade (inject premium into free).
	 *
	 * @since 2.0.0
	 * @var bool
	 */
	private $is_update = false;

	/**
	 * @since 1.0.0
	 * @since 1.0.1 Added ensure_wp_constants() call for CLI/Docker compatibility.
	 *
	 * Constructor
	 */
	public function __construct() {
		// Ensure critical constants are defined in all environments (e.g. WP-CLI, Docker)
		$this->ensure_wp_constants();
		
		// Handle background installation process.
		add_action( 'admin_init', array( $this, 'handle_background_installation' ) );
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
	 * Initialize WordPress Filesystem
	 * @since 1.0.0
	 *
	 * @return bool True if filesystem initialized successfully, false otherwise.
	 */
	private function init_filesystem() {
		if ( $this->filesystem ) {
			return true;
		}

		global $wp_filesystem;

		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . '/wp-admin/includes/file.php';
			if ( ! WP_Filesystem() ) {
				// debug log removed for production
				return false;
			}
		}

		$this->filesystem = $wp_filesystem;
		return true;
	}

	/**
	 * Start premium installation
	 * @since 1.0.0
	 *
	 * @param string $subscription_code The verified subscription code.
	 * @return bool|WP_Error.
	 */
	public function start_installation( $subscription_code ) {
		// Check user permission.
		if ( ! current_user_can( 'install_plugins' ) ) {
			return new WP_Error( 'permission_denied', __( 'You do not have permission to install plugins.', 'inpipe-by-seresa' ) );
		}

		// Define needed fields from parameters.
		$needed_fields = array( 'subscription_code' );

		// Create an array with the parameter.
		$param_array = array( 'subscription_code' => $subscription_code );

		// Extract only the needed fields.
		$data = inpipe_extract_fields( $param_array, $needed_fields, false ); // false to not apply wp_unslash.

		// Check if subscription code is provided.
		if ( empty( $data['subscription_code'] ) ) {
			return new WP_Error( 'missing_code', __( 'Subscription code is required.', 'inpipe-by-seresa' ) );
		}

		// Set initial status.
		$now          = time();
		$now_ms       = (int) ( microtime( true ) * 1000 );
		$now_utc      = gmdate( 'Y-m-d H:i:s', $now ) . ' UTC';
		$initial_status = array(
			'status'       => 'downloading',
			'progress'     => 10,
			'message'      => __( 'Downloading premium package...', 'inpipe-by-seresa' ),
			'error'        => '',
			'time_started' => $now,
			'step_log'     => array(
				array(
					'step'     => 'downloading',
					'progress' => 10,
					'time_utc' => $now_utc,
					'time_ms'  => $now_ms,
				),
			),
		);

		update_option( 'inpipe_premium_install_status', $initial_status );

		// Store subscription code for use in installation process.
		update_option( 'inpipe_temp_subscription_code', $data['subscription_code'] );

		// Trigger installation process immediately
		$this->install_premium_package();

		return true;
	}

	/**
	 * Handle background installation process
	 * @since 1.0.0
	 */
	public function handle_background_installation() {
		// Only proceed if the hook is scheduled.
		if ( ! wp_next_scheduled( 'inpipe_background_premium_installation' ) ) {
			return;
		}

		// Add a custom action hook for the background process.
		add_action( 'inpipe_background_premium_installation', array( $this, 'install_premium_package' ) );
	}

	/**
	 * Installs the premium package with a seamless flow.
	 *
	 * Downloads the premium package and automatically continues with integration.
	 * This method completes the full installation process:
	 * Download → Integration (with backup) → Validation → Completion.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Converted from two-phase install to seamless installation flow.
	 *              Now proceeds automatically with integration instead of stopping at 'awaiting_confirmation'.
	 *              Updated to retrieve subscription code from settings manager instead of temp option.
	 * @since 2.0.0 Added $is_update parameter for in-place premium updates. Returns bool|WP_Error instead of void.
	 *
	 * @param bool $is_update Whether this is an update (true) or first-time upgrade (false).
	 * @return bool|WP_Error True on success, WP_Error on failure with automatic rollback.
	 */
	public function install_premium_package( $is_update = false ) {
		$this->is_update = $is_update;

		// debug log removed for production

		// Update status.
		$this->update_install_status(
			array(
				'status'   => 'downloading',
				'progress' => 20,
				'message'  => __( 'Connecting to download server...', 'inpipe-by-seresa' ),
			)
		);

		// Get subscription code from settings manager (main storage) - back up options
		$settings_manager = new InPipe_Settings_Manager();
		$settings = $settings_manager->get_all_settings();
		$subscription_code = $settings['subscription_key'] ?? '';

		// Fallback to temp option if needed
		if ( empty( $subscription_code ) ) {
			$subscription_code = get_option( 'inpipe_temp_subscription_code', '' );
		}

		// debug log removed for production

		if ( empty( $subscription_code ) ) {
			$this->update_install_status(
				array(
					'status'  => 'error',
					'message' => __( 'No valid subscription code found.', 'inpipe-by-seresa' ),
					'error'   => 'no_code',
				)
			);
			return new WP_Error( 'no_code', __( 'No valid subscription code found.', 'inpipe-by-seresa' ) );
		}

		// Sanitize subscription code.
		$subscription_code = sanitize_text_field( $subscription_code );

		// Use subscription verifier for code validation
		$subscription_verifier = InPipe_Simple_Subscription_Verifier::get_instance();
		if ( ! $subscription_verifier->validate_code_format( $subscription_code ) ) {
			return new WP_Error( 'invalid_code', __( 'Invalid subscription code format.', 'inpipe-by-seresa' ) );
		}

		// Download the package.
		$download_file = $this->download_premium_package( $subscription_code );

		if ( is_wp_error( $download_file ) ) {
			$this->update_install_status(
				array(
					'status'  => 'error',
					'message' => $download_file->get_error_message(),
					'error'   => $download_file->get_error_code(),
				)
			);
			return $download_file;
		}
	
		// debug log removed for production
	
		// Update status - proceeding automatically instead of awaiting confirmation
		$this->update_install_status(
			array(
				'status'   => 'downloaded',
				'progress' => 50,
				'message'  => __( 'Package downloaded successfully. Proceeding with installation...', 'inpipe-by-seresa' ),
			)
		);

		// Store the downloaded package path for continue_installation()
		update_option( 'inpipe_pending_premium_package', $download_file );

		// Continue automatically with integration (includes backup → integrate → validate)
		return $this->continue_installation();
	}

	/**
	 * Download premium package with retry logic and improved error handling.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Cast delay to int to fix PHP 8.1+ deprecation warning.
	 *				Added token and nonce authentication for secure downloads.
	 *				Added debug logging for download process.
	 *				Fixed nonce reuse issue by getting fresh credentials before download.
	 * @param string $subscription_code Subscription code for authentication.
	 * @param int    $max_retries       Maximum number of retry attempts (default: 3).
	 * @return string|WP_Error Path to downloaded file or error.
	 */
	private function download_premium_package( $subscription_code, $max_retries = 3 ) {
		if ( ! $this->init_filesystem() ) {
			return new WP_Error( 'filesystem_error', __( 'Could not initialize filesystem.', 'inpipe-by-seresa' ) );
		}

		// Update status.
		$this->update_install_status(
			array(
				'status'   => 'downloading',
				'progress' => 30,
				'message'  => __( 'Getting fresh download credentials...', 'inpipe-by-seresa' ),
			)
		);

		// Sanitize subscription code.
		$subscription_code = sanitize_text_field( $subscription_code );

		// Use subscription verifier for code validation
		$subscription_verifier = InPipe_Simple_Subscription_Verifier::get_instance();
		if ( ! $subscription_verifier->validate_code_format( $subscription_code ) ) {
			return new WP_Error( 'invalid_code', __( 'Invalid subscription code format.', 'inpipe-by-seresa' ) );
		}

		// debug log removed for production

		// Prepare request with sanitized parameters.
		$api_params = array(
			'action'  => 'download_package',
			'code'    => $subscription_code,
			'site'    => esc_url_raw( home_url() ),
			'version' => sanitize_text_field( INPIPE_VERSION ), // Sanitize the version constant.
			'file'    => $this->is_update ? 'unified-premium' : 'plugin',
		);

		// Get fresh download credentials to avoid nonce reuse
		if ( class_exists( 'InPipe_Subscription_Manager' ) ) {
			$manager = new InPipe_Subscription_Manager();
			$fresh_result = $manager->verify_subscription_with_service( $subscription_code );
			
			if ( is_wp_error( $fresh_result ) ) {
				return $fresh_result;
			}
			
			if ( ! is_array( $fresh_result ) || ! isset( $fresh_result['download_info'] ) ) {
				return new WP_Error( 'missing_download_info', __( 'Fresh download credentials not available', 'inpipe-by-seresa' ) );
			}
			
			$download_info = $fresh_result['download_info'];
			
			// debug log removed for production
		} else {
			return new WP_Error( 'missing_manager', __( 'Subscription Manager not available', 'inpipe-by-seresa' ) );
		}

		if ( empty( $download_info['token'] ) || empty( $download_info['nonce'] ) ) {
			return new WP_Error( 'missing_download_info', __( 'Fresh download credentials incomplete', 'inpipe-by-seresa' ) );
		}

		// Check if download credentials are expired
		if ( ! empty( $download_info['expires'] ) && strtotime( $download_info['expires'] ) < time() ) {
			return new WP_Error( 'download_expired', __( 'Download credentials expired. Please verify subscription again.', 'inpipe-by-seresa' ) );
		}

		$api_params = array(
			'action'  => 'download_package',
			'code'    => $subscription_code,
			'site'    => esc_url_raw( home_url() ),
			'version' => sanitize_text_field( INPIPE_VERSION ),
			'file'    => $this->is_update ? 'unified-premium' : 'plugin',
			'token'   => $download_info['token'],
			'nonce'   => $download_info['nonce']
		);

		// Build API URL safely using add_query_arg which handles escaping.
		$download_url = add_query_arg( $api_params, esc_url_raw( $this->api_url ) );

		// debug log removed for production

		// Ensure we have the download directory with proper path handling.
		$upload_dir   = wp_upload_dir();
		$base_dir     = $upload_dir['basedir'];
		$download_dir = trailingslashit( $base_dir ) . 'inpipe-packages';

		// Create directory if it doesn't exist - using WP Filesystem.
		if ( ! $this->filesystem->exists( $download_dir ) ) {
			wp_mkdir_p( $download_dir );
			$this->ensure_directory_security_files( $download_dir );
		}

		// Generate a unique filename using trailinglashit for safe path handling.
		$download_file = trailingslashit( $download_dir ) . 'inpipe-premium-' . md5( time() . wp_rand() ) . '.zip';

		// Retry logic implementation with jitter to prevent thundering herd
		$retry_count    = 0;
		$download_error = null;

		while ( $retry_count <= $max_retries ) {
			// Progressive timeout: 30s for first attempt, increasing by 30s each retry.
			$timeout = 30 * ( $retry_count + 1 );

			// If this is a retry, update status and add delay with jitter
			if ( $retry_count > 0 ) {
				$this->update_install_status(
					array(
						'status'   => 'downloading',
						'progress' => 35,
						'message'  => sprintf(
							// translators: %1$d: current retry attempt number, %2$d: maximum retry attempts
							__( 'Retrying download (attempt %1$d of %2$d)...', 'inpipe-by-seresa' ),
							$retry_count,
							$max_retries
						),
					)
				);

				// Add exponential backoff with jitter (1-2s, 2-4s, 4-8s).
				$jitter = wp_rand( 0, 1000 ) / 1000; // Random 0-1 second
				$delay  = pow( 2, $retry_count - 1 ) + $jitter;
				sleep( (int) $delay );  // Cast to int
			} else {
				// First attempt status update.
				$this->update_install_status(
					array(
						'status'   => 'downloading',
						'progress' => 40,
						'message'  => __( 'Downloading package...', 'inpipe-by-seresa' ),
					)
				);
			}

			// debug log removed for production

			// Download attempt with progressive timeout.
			$response = wp_remote_get(
				$download_url,
				array(
					'timeout'   => $timeout,
					'stream'    => true,
					'filename'  => $download_file,
					'sslverify' => true, // Changed from false to true for better security.
					'headers'   => array(
						'Referer' => esc_url_raw( home_url() ),
					),
				)
			);

			// debug log removed for production

			// If successful, break the retry loop.
			if ( ! is_wp_error( $response ) ) {
				$response_code = wp_remote_retrieve_response_code( $response );
				if ( 200 === $response_code ) {

					// debug log removed for production

					break;
				}

				// debug log removed for production

				// Handle specific HTTP errors
				switch ( $response_code ) {
					case 404:
						$download_error = new WP_Error(
							'package_not_found',
							__( 'Premium package not found. Please verify your subscription code and try again.', 'inpipe-by-seresa' )
						);
						break;
					case 403:
						$download_error = new WP_Error(
							'access_denied',
							__( 'Access denied. Please verify your subscription code and try again.', 'inpipe-by-seresa' )
						);
						break;
					case 401:
						$download_error = new WP_Error(
							'unauthorized',
							__( 'Unauthorized access. Please verify your subscription code and try again.', 'inpipe-by-seresa' )
						);
						break;
					case 500:
					case 502:
					case 503:
					case 504:
						// These are server errors that might be temporary
						$download_error = new WP_Error(
							'server_error',
							sprintf(
								// translators: %d: HTTP response code
								__( 'Server error (HTTP %d). Please try again later.', 'inpipe-by-seresa' ),
								$response_code
							)
						);
						break;
					default:
						$download_error = new WP_Error(
							'download_failed',
							sprintf(
								// translators: %d: HTTP response code
								__( 'Failed to download package. Server response: %d', 'inpipe-by-seresa' ),
								$response_code
							)
						);
				}

				// If it's a 404, don't retry as it won't help
				if ( 404 === $response_code ) {
					break;
				}
			} else {
				$download_error = $response;
			}

			++$retry_count;

			// If we've exhausted all retries, keep the last error.
			if ( $retry_count > $max_retries ) {
				break;
			}
		}

		// Check for errors after all retry attempts.
		if ( is_wp_error( $download_error ) ) {
			// debug log removed for production

			// Create a more detailed error with troubleshooting info
			$error_code    = $download_error->get_error_code();
			$error_message = $download_error->get_error_message();

			if ( strpos( $error_message, 'cURL error' ) !== false ) {
				// Add helpful message for common cURL errors
				$error_message .= ' ' . __( 'This may indicate a network connectivity issue or server configuration problem.', 'inpipe-by-seresa' );
			} elseif ( $error_code === 'http_request_failed' ) {
				$error_message .= ' ' . __( 'Please check your server\'s outgoing connection and SSL configuration.', 'inpipe-by-seresa' );
			}

			return new WP_Error( $error_code, $error_message );
		}

		// Check if file exists and is in the expected location (security check) - using WP Filesystem.
		if ( ! $this->filesystem->exists( $download_file ) || 0 !== strpos( $download_file, $download_dir ) ) {
			return new WP_Error( 'download_failed', __( 'Package download failed or invalid path.', 'inpipe-by-seresa' ) );
		}

		// Add file size check - using WP Filesystem.
		$file_size = $this->filesystem->size( $download_file );
		if ( $file_size <= 0 ) {
			// Delete the zero-byte file using WP Filesystem.
			$this->filesystem->delete( $download_file );
			return new WP_Error( 'download_failed', __( 'Downloaded package is empty (0 bytes).', 'inpipe-by-seresa' ) );
		}

		return $download_file;
	}

	/**
	 * Ensures security files are present in a directory to prevent directory listing and unauthorized access.
	 *
	 * @since 1.0.0
	 * @param string $dir The directory path where security files should be created.
	 * @return void
	 */
	private function ensure_directory_security_files( $dir ) {
		if ( ! $this->init_filesystem() ) {
			// debug log removed for production
			return;
		}

		// index.php
		$index_file = trailingslashit( $dir ) . 'index.php';
		if ( ! $this->filesystem->exists( $index_file ) ) {
			$index_result = $this->filesystem->put_contents( $index_file, "<?php\n// Silence is golden.", FS_CHMOD_FILE );
			// debug log removed for production
		}

		// .htaccess
		$htaccess_file = trailingslashit( $dir ) . '.htaccess';
		if ( ! $this->filesystem->exists( $htaccess_file ) ) {
			$htaccess_result = $this->filesystem->put_contents( $htaccess_file, 'Deny from all', FS_CHMOD_FILE );
			// debug log removed for production
		}
	}

	/**
	 * Continues installation with integration and validation.
	 *
	 * Handles the integration phase of premium installation including:
	 * - Package extraction
	 * - Backup creation (via integrator)
	 * - Premium feature integration
	 * - Installation validation
	 * - Cleanup and finalization
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Now called automatically by install_premium_package() instead
	 *              of requiring separate user confirmation step.
	 * 				Added debug logging for integration process.
	 * 				Added post-installation refresh system.
	 *
	 * @return bool|WP_Error True on success, WP_Error on failure with automatic rollback.
	 */
	public function continue_installation() {
		$package_file = get_option( 'inpipe_pending_premium_package', '' );

		if ( ! $this->init_filesystem() ) {
			return new WP_Error( 'filesystem_error', __( 'Could not initialize the WordPress filesystem API.', 'inpipe-by-seresa' ) );
		}

		if ( empty( $package_file ) || ! $this->filesystem->exists( $package_file ) ) {
			$this->update_install_status(
				array(
					'status'  => 'error',
					'message' => __( 'Package not found. Please try again.', 'inpipe-by-seresa' ),
					'error'   => 'missing_package',
				)
			);
			return new WP_Error( 'missing_package', __( 'Package not found. Please try again.', 'inpipe-by-seresa' ) );
		}

		// Update status.
		$this->update_install_status(
			array(
				'status'   => 'installing',
				'progress' => 60,
				'message'  => __( 'Installing premium package...', 'inpipe-by-seresa' ),
			)
		);

		// Extract package.
		$extract_dir = $this->extract_package( $package_file );

		// debug log removed for production

		if ( is_wp_error( $extract_dir ) ) {
			$this->update_install_status(
				array(
					'status'  => 'error',
					'message' => $extract_dir->get_error_message(),
					'error'   => $extract_dir->get_error_code(),
				)
			);

			inpipe_log_premium_action( 'install', false, $extract_dir->get_error_message() );
			$this->cleanup_package( $package_file, '' );
			return new WP_Error( $extract_dir->get_error_code(), $extract_dir->get_error_message() );
		}

		// Update status.
		$this->update_install_status(
			array(
				'status'   => 'integrating',
				'progress' => 80,
				'message'  => __( 'Integrating premium features...', 'inpipe-by-seresa' ),
			)
		);

		// debug log removed for production

		// Integrate or update premium package
		if ( $this->is_update && class_exists( 'InPipe_Premium_Updater' ) ) {
			// Full plugin replacement from unified-premium zip (premium class)
			$updater = InPipe_Premium_Updater::get_instance();
			$result  = $updater->update_package( $extract_dir );
		} else {
			// Inject premium files into free plugin (upgrade flow)
			require_once INPIPE_PATH . 'includes/free/premium-upgrade/class-inpipe-premium-integrator.php';
			$integrator = new InPipe_Premium_Integrator();
			$result     = $integrator->integrate_package( $extract_dir );
		}

		// debug log removed for production

		if ( is_wp_error( $result ) ) {
			$this->update_install_status(
				array(
					'status'  => 'error',
					'message' => $result->get_error_message(),
					'error'   => 'integration_failed',
				)
			);

			inpipe_log_premium_action( 'install', false, 'Integration failed: ' . $result->get_error_message() );
			$this->cleanup_package( $package_file, $extract_dir );
			return new WP_Error( 'integration_failed', $result->get_error_message() );
		}

		// Update status.
		$this->update_install_status(
			array(
				'status'   => 'complete',
				'progress' => 100,
				'message'  => __( 'Premium installation complete!', 'inpipe-by-seresa' ),
			)
		);

		// Notify Status Manager that premium files are installed
		// debug log removed for production
		if ( class_exists( 'InPipe_Status_Manager' ) ) {
			InPipe_Status_Manager::on_premium_files_installed();
		}

		inpipe_log_premium_action( 'install', true, __( 'Premium successfully installed', 'inpipe-by-seresa' ) );

		// Sync premium version from the update-check API
		$this->sync_premium_version();

		// Trigger premium installer refresh system.
		if ( class_exists( 'InPipe_Premium_Installer' ) ) {
			$refresh_data = array(
				'timestamp' => time(),
				'user_id' => get_current_user_id(),
				'reason' => 'premium_installation_complete',
				'force_refresh' => true,
				'clear_browser_cache' => true,
				'expires' => time() + 120, // 2 minutes to catch the refresh
			);
			
			set_transient( 'inpipe_hard_refresh_required', $refresh_data, 120 );
			
			// debug log removed for production
			
			// Also set a backup option in case transients fail
			update_option( 'inpipe_pending_refresh_after_install', array(
				'scheduled_time' => time(),
				'user_id' => get_current_user_id(),
				'reason' => 'premium_installation_complete'
			));
		}

		// Clean up.
		$this->cleanup_package( $package_file, $extract_dir );
		delete_option( 'inpipe_pending_premium_package' );
		delete_option( 'inpipe_temp_subscription_code' );

		return true;
	}

	/**
	 * Sync premium version from the update-check API.
	 *
	 * Calls the Seresa update-check endpoint to get the latest premium version
	 * and stores it in the database. This ensures the correct version is set
	 * after both upgrade (free → premium) and update (premium → newer premium).
	 *
	 * @since 2.0.0
	 * @return void
	 */
	private function sync_premium_version() {
		$settings_manager = new InPipe_Settings_Manager();
		$settings         = $settings_manager->get_all_settings();
		$code             = $settings['subscription_key'] ?? '';

		if ( empty( $code ) ) {
			$code = get_option( 'inpipe_temp_subscription_code', '' );
		}

		if ( empty( $code ) ) {
			// debug log removed for production
			return;
		}

		$site = function_exists( 'inpipe_get_clean_site_domain' )
			? inpipe_get_clean_site_domain()
			: wp_parse_url( site_url(), PHP_URL_HOST );

		$response = wp_remote_post(
			'https://sub.seresa.app/premium-downloader/v1/update-check',
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array(
					'code'    => $code,
					'site'    => $site,
					'version' => '0.0.0', // Send minimal version so server always returns latest
					'product' => 'unified-premium',
				) ),
				'timeout' => 10,
			)
		);

		if ( is_wp_error( $response ) ) {
			// debug log removed for production
			return;
		}

		$body   = wp_remote_retrieve_body( $response );
		$result = json_decode( $body, true );

		if ( ! empty( $result['data']['latest_version'] ) ) {
			$version = sanitize_text_field( $result['data']['latest_version'] );
			update_option( 'inpipe_premium_version', $version );

			// debug log removed for production
		}
		// debug log removed for production
	}

	/**
	 * Extract premium package to temporary directory.
	 * @since 1.0.0
	 *
	 * @param string $package_file Path to package file.
	 * @return string|WP_Error Extract directory or error.
	 */
	private function extract_package( $package_file ) {

		// debug log removed for production

		if ( ! $this->init_filesystem() ) {
			return new WP_Error( 'fs_unavailable', __( 'Could not initialize filesystem.', 'inpipe-by-seresa' ) );
		}

		// Validate package file path.
		if ( ! $this->init_filesystem() ) {
			return new WP_Error( 'filesystem_error', __( 'Could not initialize the WordPress filesystem API.', 'inpipe-by-seresa' ) );
		}

		if ( ! $this->filesystem->exists( $package_file ) ) {
			return new WP_Error( 'invalid_package', __( 'Package file not found.', 'inpipe-by-seresa' ) );
		}

		// Ensure package file is a zip file.
		if ( strtolower( pathinfo( $package_file, PATHINFO_EXTENSION ) ) !== 'zip' ) {
			return new WP_Error( 'invalid_package', __( 'Invalid package format. Expected ZIP file.', 'inpipe-by-seresa' ) );
		}

		// Check if we need to create a temp directory.
		$temp_dir_root = get_temp_dir();
		
		// Add security to the temp directory.
		$this->ensure_directory_security_files( $temp_dir_root );

		// Create temp directory with proper path handling.
		$upload_dir = wp_upload_dir();
		$base_dir   = $upload_dir['basedir']; // Don't sanitize this, it's a path, not a filename.
		$temp_dir   = trailingslashit( $base_dir ) . 'inpipe-temp';

		// debug log removed for production

		// Create temp base directory if it doesn't exist.
		if ( ! $this->filesystem->exists( $temp_dir ) ) {
			wp_mkdir_p( $temp_dir );
			// debug log removed for production
			$this->ensure_directory_security_files( $temp_dir );
		}

		// Now use wp_filesystem to create the actual unique temp directory.
		$unique_temp_dir = trailingslashit( $temp_dir ) . uniqid();
		if ( ! $this->filesystem->mkdir( $unique_temp_dir ) ) {
			return new WP_Error( 'temp_dir_creation_failed', __( 'Could not create temporary directory.', 'inpipe-by-seresa' ) );
		}

		// debug log removed for production

		// Extract package.
		$unzip_result = unzip_file( $package_file, $unique_temp_dir );

		// debug log removed for production
		
		if ( is_wp_error( $unzip_result ) ) {
			$this->filesystem->rmdir( $unique_temp_dir, true );
			return $unzip_result;
		}

		return $unique_temp_dir;
	}

	/**
	 * Clean up temporary files after installation
	 * @since 1.0.0
	 * @param string $package_file Path to package file.
	 * @param string $extract_dir Path to extraction directory.
	 * @return void.
	 */
	private function cleanup_package( $package_file, $extract_dir ) {
		// Ensure we have filesystem access.
		if ( ! $this->init_filesystem() ) {
			// debug log removed for production
			return;
		}

		// Delete the package file if it exists.
		if ( ! $this->init_filesystem() ) {
			return new WP_Error( 'filesystem_error', __( 'Could not initialize the WordPress filesystem API.', 'inpipe-by-seresa' ) );
		}

		if ( $this->filesystem->exists( $package_file ) ) {
			$this->filesystem->delete( $package_file );
		}

		// Delete the extraction directory if it exists.
		if ( ! empty( $extract_dir ) && $this->filesystem->is_dir( $extract_dir ) ) {
			$this->filesystem->rmdir( $extract_dir, true );
		}
	}

	/**
	 * Install downloaded package
	 * @since 1.0.0
	 * @param string $file Path to downloaded package.
	 * @return bool|WP_Error.
	 */
	private function install_downloaded_package( $file ) {
		// Validate file path and existence
		if ( empty( $file ) || ! is_string( $file ) ) {
			return new WP_Error( 'invalid_package', __( 'Invalid package path provided.', 'inpipe-by-seresa' ) );
		}

		// Ensure the file exists and is readable
		if ( ! $this->init_filesystem() ) {
			return new WP_Error( 'filesystem_error', __( 'Could not initialize the WordPress filesystem API.', 'inpipe-by-seresa' ) );
		}

		if ( ! $this->filesystem->exists( $file ) || ! $this->filesystem->is_readable( $file ) ) {
			return new WP_Error( 'missing_package', __( 'Installation package not found or not readable.', 'inpipe-by-seresa' ) );
		}

		// Verify file extension
		if ( '.zip' !== strtolower( substr( $file, -4 ) ) ) {
			return new WP_Error( 'invalid_package', __( 'Invalid package format. Expected ZIP file.', 'inpipe-by-seresa' ) );
		}

		// Check file size limits
		$file_size = $this->filesystem->size( $file );
		if ( $file_size > 50 * MB_IN_BYTES || $file_size < 1024 ) { // Between 1KB and 50MB
			return new WP_Error( 'invalid_size', __( 'Package size is outside acceptable limits.', 'inpipe-by-seresa' ) );
		}

		// debug log removed for production

		// Load required WordPress files and classes safely.
		if ( ! function_exists( 'plugins_api' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}

		// Include our custom silent upgrader skin.
		require_once INPIPE_PATH . 'includes/class-inpipe-silent-upgrader-skin.php';

		// Create upgrader using our custom skin.
		$skin     = new InPipe_Silent_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );

		// Disable maintenance mode because we're handling it ourselves.
		$upgrader->maintenance_mode( false );

		// Update status.
		$this->update_install_status(
			array(
				'status'   => 'installing',
				'progress' => 70,
				'message'  => __( 'Unpacking and installing premium package...', 'inpipe-by-seresa' ),
			)
		);

		// Add security nonce for installation
		$nonce = wp_create_nonce( 'plugin-upload' );

		// Install the plugin with additional security checks
		$result = $upgrader->install(
			$file,
			array(
				'overwrite_package' => true,
				'nonce'             => $nonce,
				'hook_extra'        => array(
					'type'   => 'plugin',
					'action' => 'install',
				),
			)
		);

		// debug log removed for production

		// Check for errors.
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( false === $result ) {
			return new WP_Error(
				'installation_failed',
				__( 'Premium package installation failed. Please check error logs for details.', 'inpipe-by-seresa' )
			);
		}

		// Verify the installation
		$plugin_file = 'inpipe-premium/inpipe-premium.php';
		if ( ! $this->init_filesystem() ) {
			return new WP_Error( 'filesystem_error', __( 'Could not initialize the WordPress filesystem API.', 'inpipe-by-seresa' ) );
		}

		if ( ! $this->filesystem->exists( INPIPE_PATH . $plugin_file ) ){
			return new WP_Error(
				'verification_failed',
				__( 'Installation completed but plugin files were not found in the expected location.', 'inpipe-by-seresa' )
			);
		}

		return true;
	}

	/**
	 * Activate premium plugin
	 * @since 1.0.0
	 * @return bool|WP_Error.
	 */
	private function activate_premium_plugin() {
		// Find the premium plugin file.
		$premium_plugin = 'inpipe-premium/inpipe-premium.php';
		if ( ! $this->init_filesystem() ) {
			return new WP_Error( 'filesystem_error', __( 'Could not initialize the WordPress filesystem API.', 'inpipe-by-seresa' ) );
		}

		if ( ! $this->filesystem->exists( INPIPE_PATH . $premium_plugin ) ) {
			return new WP_Error( 'plugin_not_found', __( 'Premium plugin files not found.', 'inpipe-by-seresa' ) );
		}

		// Check if plugin is already active.
		if ( is_plugin_active( $premium_plugin ) ) {
			return true;
		}

		// Try to activate the plugin.
		$result = activate_plugin( $premium_plugin );

		// Check for errors.
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return true;
	}

	/**
	 * Update installation status
	 * @since 1.0.0
	 * @param array $update Status update data.
	 */
	private function update_install_status( $update ) {
		$status = get_option(
			'inpipe_premium_install_status',
			array(
				'status'       => 'not_started',
				'progress'     => 0,
				'message'      => '',
				'error'        => '',
				'time_started' => time(),
				'step_log'     => array(),
			)
		);

		$status = wp_parse_args( $update, $status );

		// Append a timestamped entry for this step.
		$step_name = $update['status'] ?? $status['status'];
		$progress  = $update['progress'] ?? $status['progress'];
		$now_ms    = (int) ( microtime( true ) * 1000 );
		$now_utc   = gmdate( 'Y-m-d H:i:s' ) . ' UTC';

		if ( ! isset( $status['step_log'] ) || ! is_array( $status['step_log'] ) ) {
			$status['step_log'] = array();
		}

		$status['step_log'][] = array(
			'step'     => $step_name,
			'progress' => $progress,
			'time_utc' => $now_utc,
			'time_ms'  => $now_ms,
		);

		update_option( 'inpipe_premium_install_status', $status );
	}
}

// Initialize the package installer.
global $inpipe_package_installer;
$inpipe_package_installer = new InPipe_Package_Installer();

// Register the action for background installation.
add_action( 'inpipe_background_premium_installation', array( $inpipe_package_installer, 'install_premium_package' ) );
