<?php
/**
 * InPipe Premium Subscription Verifier
 *
 * @package InPipe
 * @subpackage Premium
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Load WordPress core functions if not already loaded
if ( ! function_exists( 'home_url' ) || ! function_exists( 'get_site_url' ) ) {
    require_once ABSPATH . 'wp-includes/link-template.php';
}

if ( ! function_exists( 'add_query_arg' ) ) {
    require_once ABSPATH . 'wp-includes/formatting.php';
}

if ( ! function_exists( 'wp_parse_url' ) ) {
    require_once ABSPATH . 'wp-includes/http.php';
}

// Define time constants if not already defined.
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}

/**
 * Simple Subscription Verifier
 *
 * Handles basic subscription code validation and premium code downloading.
 * This class performs minimal validation in the free version, with more
 * rigorous checks implemented in the premium code after download.
 *
 * @package InPipe
 * @since 1.0.0
 */

/**
 * Class InPipe_Simple_Subscription_Verifier.
 *
 * A quick and dirty class for verifying subscription codes. Extends InPipe_Base_Handler.
 *
 * @since 1.0.0
 */
class InPipe_Simple_Subscription_Verifier extends InPipe_Base_Handler {
	/**
	 * @var InPipe_Simple_Subscription_Verifier Singleton instance.
	 *
	 * @since 1.0.0
	 */
	private static $instance = null;

	/**
	 * @var string API URL for basic verification.
	 *
	 * @since 1.0.0
	 */
	private $api_url = 'https://sub.seresa.app/premium-downloader/v1/verify-subscription';

	/**
	 * @var string Database table name for verification data.
	 *
	 * @since 1.0.0
	 */
	private $table_name;

	/**
	 * @var array Default verification data structure.
	 *
	 * @since 1.0.0
	 */
	private $default_data = array(
		'code'       => '',
		'status'     => '',
		'last_check' => 0,
		'attempts'   => 0,
		'site_url'   => '',
	);

	/**
	 * @var array Verification data.
	 *
	 * @since 1.0.0
	 */
	private $verification_data = array();

	/**
	 * @var InPipe_Package_Installer Package installer instance.
	 *
	 * @since 1.0.0
	 */
	private $package_installer;

	/**
	 * Get singleton instance
	 *
	 * @return InPipe_Simple_Subscription_Verifier.
	 *
	 * @since 1.0.0
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor to prevent direct instantiation.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {

		// Initialize verification data.
		$this->init_data();
	}

	/**
	 * Initialize verification data.
	 *
	 * @since 1.0.0
	 */
	private function init_data() {
		// Check if table exists.
		if ( $this->check_table_exists() ) {
			global $wpdb;
			$table_name = $wpdb->prefix . 'inpipe_verification_data';
			
			// Create a cache key for this query.
			$cache_key = 'latest_entry_' . $table_name;

			// Try to get data from cache first.
			$result = wp_cache_get( $cache_key, 'inpipe_queries' );

			if ( false === $result ) {
				// Using SELECT * because we need multiple fields (code, status, last_check, attempts, site_url) and verification table has minimal columns.
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is safe and we need all verification fields.
				$result = $wpdb->get_row( 
					"SELECT * FROM {$table_name} ORDER BY id DESC LIMIT 1",
					ARRAY_A
				);

				// Store in cache for future use (1 hour expiration).
				wp_cache_set( $cache_key, $result, 'inpipe_queries', HOUR_IN_SECONDS );
			}

			if ( $result ) {
				$this->verification_data = array(
					'code'       => $result['code'],
					'status'     => $result['status'],
					'last_check' => (int) $result['last_check'],
					'attempts'   => (int) $result['attempts'],
					'site_url'   => $result['site_url'],
				);
				return;
			}
		}

		// Fall back to default data if no record exists.
		$this->verification_data = $this->default_data;

		// If there's data in the old option, migrate it to the table.
		$old_data = get_option( 'inpipe_verification_data', null );
		if ( $old_data && is_array( $old_data ) && ! empty( $old_data['code'] ) ) {
			$this->migrate_from_option( $old_data );
		}
	}

	/**
	 * Check if the verification data table exists
	 *
	 * @return bool True if table exists.
	 * @since 1.0.0
	 */
	private function check_table_exists() {
		global $wpdb;
	
		$table_name = $wpdb->prefix . 'inpipe_verification_data';
		$cache_key  = 'table_exists_' . $table_name;
	
		$table_exists = wp_cache_get( $cache_key, 'inpipe_table_checks' );
	
		if ( false === $table_exists ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$table_exists = $wpdb->get_var(
				$wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name )
			) === $table_name;
	
			wp_cache_set( $cache_key, $table_exists, 'inpipe_table_checks', 12 * HOUR_IN_SECONDS );
		}
	
		return (bool) $table_exists;
	}

	/**
	 * Migrate data from WordPress option to database table
	 *
	 * @param array $old_data Data from the WordPress option.
	 *
	 * @since 1.0.0
	 */
	private function migrate_from_option( $old_data ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'inpipe_verification_data';

		if ( ! $this->check_table_exists() ) {
			return;
		}

		// Prepare data for insertion.
		$data = array(
			'code'        => isset( $old_data['code'] ) ? $old_data['code'] : '',
			'status'      => isset( $old_data['status'] ) ? $old_data['status'] : '',
			'last_check'  => isset( $old_data['last_check'] ) ? (int) $old_data['last_check'] : 0,
			'attempts'    => isset( $old_data['attempts'] ) ? (int) $old_data['attempts'] : 0,
			'site_url'    => inpipe_get_clean_site_domain(),
			'verify_date' => current_time( 'mysql' ),
			'created_at'  => current_time( 'mysql' ),
			'updated_at'  => current_time( 'mysql' ),
		);

		// Insert data into the table.
		/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Insert operation, no caching needed, and $wpdb->insert is properly used */
		$wpdb->insert(
			$table_name,
			$data,
			array(
				'%s', // code.
				'%s', // status.
				'%d', // last_check.
				'%d', // attempts.
				'%s', // site_url.
				'%s', // verify_date.
				'%s', // created_at.
				'%s',  // updated_at.
			)
		);

		// Update verification data.
		$this->verification_data = array(
			'code'       => $data['code'],
			'status'     => $data['status'],
			'last_check' => $data['last_check'],
			'attempts'   => $data['attempts'],
			'site_url'   => $data['site_url'],
		);

		// Remove the old option.
		delete_option( 'inpipe_verification_data' );
	}

	/**
	 * Verify subscription code.
	 *
	 * @param string $code Subscription code.
	 * @return bool|WP_Error True if verification successful, WP_Error otherwise.
	 *
	 * @since 1.0.0
	 */
	public function verify_subscription( $code ) {
		// debug log removed for production

		// Validate code format - improved validation.
		if ( ! $this->validate_code_format( $code ) ) {
			// debug log removed for production
			return new WP_Error( 'invalid_format', __( 'Invalid subscription code format.', 'inpipe-by-seresa' ) );
		}

		// Check rate limiting.
		if ( $this->is_rate_limited() ) {
			// debug log removed for production
			return new WP_Error( 'rate_limited', __( 'Too many verification attempts. Please try again later.', 'inpipe-by-seresa' ) );
		}

		// Increment attempt counter.
		$this->verification_data['attempts']  += 1;
		$this->verification_data['last_check'] = time();
		$this->save_verification_data();

		// Basic verification with API server.
		$result = $this->verify_with_server( $code );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Store verified code.
		$this->verification_data['code']       = $code;
		$this->verification_data['status']     = 'verified';
		$this->verification_data['last_check'] = time();
		$this->verification_data['site_url']   = inpipe_get_clean_site_domain();
		$this->save_verification_data();
		
		// Generate and store webhook secret used for HMAC code verification.
		$webhook_secret = $this->generate_webhook_secret( '', $code );
		if ( ! is_wp_error( $webhook_secret ) ) {
			$store_result = $this->store_webhook_secret( $webhook_secret );
			
			// debug log removed for production
		}
		
		// debug log removed for production

		return true;
	}

	/**
	 * Generate a webhook HMAC secret based on domain and subscription key.
	 *
	 * @since 1.0.0
	 * @param string $domain The WordPress site domain (optional, uses current site if not provided)
	 * @param string $subscription_key The subscription key (optional, uses stored key if not provided)
	 * @return string|WP_Error The generated webhook secret or error.
	 * 
	 * @since 1.0.0
	 */
	public function generate_webhook_secret( $domain = '', $subscription_key = '' ) {
		// debug log removed for production
		
		// Use provided domain or get current site domain
		if ( empty( $domain ) ) {
			$domain = inpipe_get_clean_site_domain();
			
			
			// debug log removed for production
		}
		
		// Use provided subscription key or get stored key
		if ( empty( $subscription_key ) ) {
			$subscription_key = $this->verification_data['code'];
			
			// debug log removed for production
			
			if ( empty( $subscription_key ) ) {
				// debug log removed for production
				return new WP_Error( 'missing_subscription_key', __( 'No subscription key available', 'inpipe-by-seresa' ) );
			}
		}
		
		// Clean the domain (remove protocol, www, and trailing slashes)
		$clean_domain = preg_replace( '/^(https?:\/\/)?(www\.)?/', '', rtrim( $domain, '/' ) );
		
		// Convert to lowercase for consistency
		$clean_domain = strtolower( $clean_domain );
		
		// debug log removed for production
		
		// Combine domain and subscription key
		$combined = $clean_domain . '|' . $subscription_key;
		
		// Create a secure hash
		$secret = hash( 'sha256', $combined );
		
		// debug log removed for production
		
		return $secret;
	}

	/**
	 * Store webhook secret in the database
	 *
	 * @since 1.0.0
	 * @param string $webhook_secret The generated webhook secret
	 * @return bool True on success, false on failure
	 */
	private function store_webhook_secret( $webhook_secret ) {
		global $wpdb;
		
		// Ensure we're using the proper table name with prefix
		$table_name = $wpdb->prefix . 'inpipe_pluginsettings';
		
		// Verify table exists before attempting update
			/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared */
			$table_exists = $wpdb->get_var( $wpdb->prepare( 
			"SHOW TABLES LIKE %s", 
			$table_name 
		) ) === $table_name;
		
		if ( ! $table_exists ) {
			// debug log removed for production
			return false;
		}
		
		// Store both unhashed (for potential future use) and hashed versions
			/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching */
			$result = $wpdb->update(
			$table_name,
			array(
				'webhook_secret_unhashed' => $webhook_secret,
				'webhook_secret_hashed'   => password_hash( $webhook_secret, PASSWORD_BCRYPT ),
				'updated_at'             => current_time( 'mysql', true ),
			),
			array( 'id' => 1 ), // Assuming there's only one settings record
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
		
		// debug log removed for production
		
		return $result !== false;
	}

	/**
	 * Save verification data to database.
	 *
	 * @since 1.0.0
	 */
	private function save_verification_data() {
		global $wpdb;

		if ( ! $this->check_table_exists() ) {
			return false;
		}

		// Prepare data for insertion.
		$data = array(
			'code'        => $this->verification_data['code'],
			'status'      => $this->verification_data['status'],
			'last_check'  => $this->verification_data['last_check'],
			'attempts'    => $this->verification_data['attempts'],
			'site_url'    => inpipe_get_clean_site_domain(),
			'verify_date' => current_time( 'mysql' ),
			'updated_at'  => current_time( 'mysql' ),
		);

		$table_name = $wpdb->prefix . 'inpipe_verification_data';

		// Check if we should update or insert.
		if ( ! empty( $this->verification_data['code'] ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_name uses safe wpdb->prefix + hardcoded string. verification_data['code'] from controlled internal array, sanitized via wpdb->prepare()
			$existing_id = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table_name} WHERE code = %s LIMIT %d",
					$this->verification_data['code'],
					1
				)
			);		

			if ( $existing_id ) {
				// Update existing record.
				/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is hardcoded */
				$wpdb->update(
					$table_name,
					$data,
					array( 'id' => $existing_id ),
					array(
						'%s', // code.
						'%s', // status.
						'%d', // last_check.
						'%d', // attempts.
						'%s', // site_url.
						'%s', // verify_date.
						'%s',  // updated_at.
					),
					array( '%d' ) // id.
				);
				return true;
			}
		}

		// Insert new record.
		$data['created_at'] = current_time( 'mysql' );
		//  DONE  David
		// $table_name uses safe wpdb->prefix + hardcoded string. Data from controlled internal array, wpdb->update() handles sanitization.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared.
		$wpdb->insert(
			$table_name,
			$data,
			array(
				'%s', // code.
				'%s', // status.
				'%d', // last_check.
				'%d', // attempts.
				'%s', // site_url.
				'%s', // verify_date.
				'%s', // updated_at.
				'%s',  // created_at.
			)
		);

		return true;
	}

	/**
	 * Validate subscription code format.
	 *
	 * Validates that the subscription code matches the required format:
	 * - Must start with 'SER-'
	 * - Followed by exactly 16 hexadecimal characters (0-9, a-f or A-F)
	 * - Total length must be 20 characters
	 * - Case insensitive for hex part only
	 *
	 * @since 1.0.0
	 * @param string $code Subscription code to validate.
	 * @return bool True if valid, false otherwise.
	 */
	public function validate_code_format( $code ) {
		// Basic input validation
		if ( empty( $code ) || ! is_string( $code ) ) {
			// debug log removed for production
			return false;
		}

		// Sanitize input (remove tags, whitespace, weird chars)
		$code = sanitize_text_field( trim( $code ) );

		// Check format: must start with uppercase SER- and have 16 hex digits (case-insensitive)
		$is_valid = (bool) preg_match( '/^SER-[A-F0-9]{16}$/i', $code );

		// debug log removed for production

		return $is_valid;
	}

	/**
	 * Check if rate limited.
	 *
	 * @return bool True if rate limited.
	 *
	 * @since 1.0.0
	 */
	private function is_rate_limited() {
		// Clear any existing rate limit data
		$this->clear_verification_data();
		
		// Rate limit to 5 attempts within 15 minutes.
		$rate_limit  = 5;
		$time_window = 15 * MINUTE_IN_SECONDS;

		// Check if attempts exceed limit and are within time window.
		if ( $this->verification_data['attempts'] >= $rate_limit &&
			( time() - $this->verification_data['last_check'] ) < $time_window ) {
			return true;
		}

		// Reset counter if outside time window.
		if ( ( time() - $this->verification_data['last_check'] ) > $time_window ) {
			$this->verification_data['attempts'] = 0;
			$this->save_verification_data();
		}

		return false;
	}

	/**
	 * Verify code with server with retry logic
	 *
	 * This is a basic verification. More thorough checks will be done by the premium code
	 * after installation.
	 *
	 * @param string $code Subscription code.
	 * @param int    $max_retries Maximum number of retry attempts (default: 3).
	 * @return array|WP_Error {
	 *     Response data on success, WP_Error on failure.
	 *
	 *     @type bool   $success      Whether the verification was successful.
	 *     @type string $plan         The subscription plan name.
	 *     @type string $status       The subscription status.
	 *     @type string $expires      The subscription expiration date.
	 *     @type array  $download_info {
	 *         Download information for the premium package.
	 *
	 *         @type string $token     Download token.
	 *         @type string $nonce     Security nonce.
	 *         @type string $expires   Expiration timestamp.
	 *         @type string $download_url Full download URL.
	 *     }
	 * }
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Updated return type to include download information
	 */
	private function verify_with_server( $code, $max_retries = 3 ) {
		// debug log removed for production

		// Validate input parameters
		if ( empty( $code ) || ! is_string( $code ) ) {
			// debug log removed for production
			return new WP_Error( 'invalid_parameter', __( 'Invalid subscription code parameter.', 'inpipe-by-seresa' ) );
		}

		// Prepare the request with query parameters
		$url = add_query_arg(
			array(
				'key'  => $code, // Changed from 'code' to 'key' to match API requirements
				'site' => inpipe_get_clean_site_domain(),
			),
			$this->api_url
		);

		// debug log removed for production

		$retry_count = 0;
		$last_error  = null;
		$start_time  = microtime( true );

		while ( $retry_count <= $max_retries ) {
			// Progressive timeout: 10s initial, then 15s, 20s, 25s.
			$timeout = 10 + ( $retry_count * 5 );

			// debug log removed for production

			// Only add delay for retries, not the first attempt.
			if ( $retry_count > 0 ) {
				// Simple linear backoff (1s, 2s, 3s).
				$backoff_time = $retry_count;
				sleep( $backoff_time );

				// debug log removed for production
			}

			// Make the request with progressive timeout.
			$request_start = microtime( true );
			$response      = wp_remote_get(
				$url,
				array(
					'timeout'   => $timeout,
					'sslverify' => apply_filters( 'https_local_ssl_verify', true ),
					'headers'   => array(
						'Accept' => 'application/json',
						'User-Agent' => 'InPIPE-PremiumDownloader/' . INPIPE_VERSION
					)
				)
			);
			$request_time  = round( microtime( true ) - $request_start, 2 );

			// debug log removed for production

			// Successfully connected to server?
			if ( ! is_wp_error( $response ) ) {
				$http_code = wp_remote_retrieve_response_code( $response );

				// If successful response, process it.
				if ( 200 === $http_code ) {
					// Process response data.
					$body = wp_remote_retrieve_body( $response );
					$data = json_decode( $body, true );

					// debug log removed for production

					// Check for valid response.
					if ( ! is_array( $data ) || ! isset( $data['success'] ) ) {
						$last_error = new WP_Error( 'invalid_response', __( 'Invalid response from verification server.', 'inpipe-by-seresa' ) );
						// debug log removed for production
					} else {
						// Check verification status and extract download info
						if ( ! $data['success'] || $data['data']['status'] !== 'valid' ) {
							$message = isset( $data['message'] ) ? $data['message'] : __( 'Verification failed.', 'inpipe-by-seresa' );
							// debug log removed for production
							return new WP_Error( 'verification_failed', $message );
						}

						// Extract download information from response
						$download_info = $data['data']['download_info'];

						// Success! Return the download information
						// debug log removed for production

						// Return the complete response data for further processing
						return array(
							'success'      => true,
							'plan'         => $data['data']['details']['plan'] ?? '',
							'status'       => $data['data']['details']['status'] ?? '',
							'expires'      => $data['data']['details']['expires'] ?? '',
							'download_info' => $download_info,
						);
					}
				} else {
					// Server error responses may benefit from retry.
					$retry_codes = array( 404, 408, 500, 502, 503, 504 );
					if ( in_array( $http_code, $retry_codes, true ) ) {
						$last_error = new WP_Error(
							'server_error',
							sprintf(
								// translators: %d is the HTTP status code returned by the server
								__( 'Verification server temporarily unavailable (HTTP %d). Retrying...', 'inpipe-by-seresa' ),
								$http_code
							)
						);
						// debug log removed for production
					} else {
						// Don't retry client errors.
						$error_message = sprintf(
							// translators: %d is the HTTP status code returned by the server
							__( 'Verification server error (HTTP %d). Please try again later.', 'inpipe-by-seresa' ),
							$http_code
						);
						// debug log removed for production
						return new WP_Error( 'server_error', $error_message );
					}
				}
			} else {
				// Network error - good candidate for retry.
				$last_error = new WP_Error(
					'request_error',
					sprintf(
						// translators: %s is the error message from the network request
						__( 'Network error: %s. Retrying...', 'inpipe-by-seresa' ),
						$response->get_error_message()
					)
				);
				// debug log removed for production
			}

			++$retry_count;

			// If we've exhausted all retries, return the last error.
			if ( $retry_count > $max_retries ) {
				// debug log removed for production
				break;
			}
		}

		// If we got here, all retries failed.
		// debug log removed for production
		return $last_error;
	}

	/**
	 * Log verification attempt in database and debug log.
	 *
	 * @param string $code Subscription code (partial for security).
	 * @param bool   $success Whether verification was successful.
	 * @param string $message Result message.
	 *
	 * @since 1.0.0
	 */
	private function log_verification_attempt( $code, $success, $message ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'inpipe_verification_data';

		// Only log the first 6 chars of the code for security.
		$masked_code = substr( $code, 0, 6 ) . '...';

		// Add a log entry to the database if table exists.
		if ( $this->check_table_exists() ) {
			$data = array(
				'code'        => $code,
				'status'      => $success ? 'success' : 'failed',
				'last_check'  => time(),
				'attempts'    => $this->verification_data['attempts'],
				'site_url'    => inpipe_get_clean_site_domain(),
				'verify_date' => current_time( 'mysql' ),
				'created_at'  => current_time( 'mysql' ),
				'updated_at'  => current_time( 'mysql' ),
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->insert(
				$table_name,
				$data,
				array(
					'%s', // code.
					'%s', // status.
					'%d', // last_check.
					'%d', // attempts.
					'%s', // site_url.
					'%s', // verify_date.
					'%s', // created_at.
					'%s',  // updated_at.
				)
			);
		}

		$log_type = $success ? 'info' : 'warning';

		// Use fallback logging function.
		inpipe_debug_log(
			'Verification attempt' . ( $success ? ' successful' : ' failed' ),
			array(
				'type'    => $log_type,
				'code'    => $masked_code,
				'message' => $message,
				'ip'      => $this->get_client_ip(),
			)
		);
	}

	/**
	 * Get client IP address.
	 *
	 * @return string Client IP address.
	 *
	 * @since 1.0.0
	 */
	private function get_client_ip() {
		$ip_keys = array(
			'HTTP_CLIENT_IP',
			'HTTP_X_FORWARDED_FOR',
			'HTTP_X_FORWARDED',
			'HTTP_X_CLUSTER_CLIENT_IP',
			'HTTP_FORWARDED_FOR',
			'HTTP_FORWARDED',
			'REMOTE_ADDR',
		);

		$server_data = inpipe_extract_fields( $_SERVER, $ip_keys, false );
		foreach ( $ip_keys as $key ) {
			if ( isset( $server_data[ $key ] ) ) {
				$server_value = $server_data[ $key ]; // Already sanitized by inpipe_extract_fields.
				foreach ( explode( ',', $server_value ) as $ip ) {
					$ip = trim( $ip );

					if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) !== false ) {
						return $ip;
					}
				}
			}
		}

		return '0.0.0.0';
	}

	/**
	 * Clear verification data.
	 *
	 * @return bool Success status.
	 *
	 * @since 1.0.0
	 */
	public function clear_verification_data() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'inpipe_verification_data';

		// Reset in-memory data.
		$this->verification_data = $this->default_data;

		// If table exists, update all records to inactive.
		if ( $this->check_table_exists() ) {
			/* phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching */
			// Update operation to clear status, no caching needed, $wpdb->update is properly used.
			$wpdb->update(
				$table_name,
				array(
					'status'     => '',
					'updated_at' => current_time( 'mysql' ),
				),
				array(
					'status' => 'verified',
				),
				array(
					'%s', // status.
					'%s',  // updated_at.
				),
				array(
					'%s',  // status.
				)
			);
			/* phpcs:enable */
			// Insert a clear record.
			$this->save_verification_data();
			return true;
		}

		// Fallback to option if table doesn't exist.
		delete_option( 'inpipe_verification_data' );
		return true;
	}

	/**
	 * Get verification status.
	 *
	 * @return string Current verification status.
	 *
	 * @since 1.0.0
	 */
	public function get_verification_status() {
		return $this->verification_data['status'];
	}

	/**
	 * Check if subscription is verified.
	 *
	 * @return bool True if subscription is verified.
	 *
	 * @since 1.0.0
	 */
	public function is_verified() {
		return 'verified' === $this->verification_data['status'] && ! empty( $this->verification_data['code'] );
	}

	/**
	 * Clean up old verification records.
	 *
	 * @param int $days Number of days to keep records for.
	 * @return int Number of records deleted.
	 *
	 * @since 1.0.0
	 */
	public function cleanup_old_verification_records( $days = 30 ) {
		global $wpdb;

		if ( ! $this->check_table_exists() ) {
			return 0;
		}

		$table_name = 'inpipe_verification_data';
		$status_column = 'status';
		$date_column = 'created_at';
		
		// Validate table name against whitelist
		if ( ! InPipe_DB_Helper::inpipe_is_table_allowed( $table_name ) ) {
			inpipe_debug_log( 'Cleanup canceled - invalid table name', $table_name );
			return 0;
		}

		// Validate columns against whitelist
		if ( ! InPipe_DB_Helper::inpipe_is_column_allowed( $table_name, $status_column ) ) {
			inpipe_debug_log( 'Cleanup canceled - invalid status column', $status_column );
			return 0;
		}

		if ( ! InPipe_DB_Helper::inpipe_is_column_allowed( $table_name, $date_column ) ) {
			inpipe_debug_log( 'Cleanup canceled - invalid date column', $date_column );
			return 0;
		}

		// Keep verified records and recent attempts.
		$cutoff_date = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );
		$table_with_prefix = $wpdb->prefix . $table_name;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table and column names validated via whitelist.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table_with_prefix} WHERE {$status_column} != %s AND {$date_column} < %s",
				'verified',
				$cutoff_date
			)
		);

		return $deleted;
	}
}

/**
 * Initialize the Simple Subscription Verifier.
 *
 * @since 1.0.0
 */
function inpipe_init_subscription_verifier() {
	return InPipe_Simple_Subscription_Verifier::get_instance();
}

// Hook for initialization (late priority to ensure dependencies are loaded).
add_action( 'init', 'inpipe_init_subscription_verifier', 15 );

// Register cleanup hook.
add_action(
	'inpipe_daily_cleanup',
	function () {
		$verifier = InPipe_Simple_Subscription_Verifier::get_instance();
		$deleted  = $verifier->cleanup_old_verification_records( 30 );
		// debug log removed for production
		}
);
