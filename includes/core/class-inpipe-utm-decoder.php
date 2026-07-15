<?php
/**
 * InPipe UTM Decoder.
 *
 * Handles all UTM tracking, decoding, and management functionality.
 * Optimized for performance and memory efficiency.
 *
 * @package InPipe
 * @since 1.0.0
 *
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * InPipe UTM Decoder class.
 *
 * This class provides functionality to track, store, and decode UTM parameters
 * used in marketing campaigns. It integrates with WordPress through REST API endpoints
 * and frontend/admin scripts.
 *
 * @since 1.0.0
 */
class InPipe_UTM_Decoder extends InPipe_Base_Handler {
	/**
	 * Singleton instance of the UTM decoder.
	 *
	 * @var InPipe_UTM_Decoder|null
	 */
	private static ?InPipe_UTM_Decoder $instance = null;

	/**
	 * Database table name for UTM codes.
	 *
	 * @var string
	 */
	private string $table_name = '';

	/**
	 * Cache group for WordPress object cache.
	 *
	 * @var string
	 */
	private string $cache_group = 'inpipe_utm_decoder';

	/**
	 * Whether UTM processing is enabled.
	 *
	 * @var bool
	 */
	private bool $utm_processing_enabled = false;

	/**
	 * Get singleton instance.
	 *
	 * Returns the singleton instance of the UTM decoder, creating it
	 * if it doesn't exist yet.
	 *
	 * @return InPipe_UTM_Decoder
	 * @throws \Exception If an error occurs.
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor to enforce singleton pattern.
	 *
	 * Initializes the UTM decoder, setting up database connections,
	 * checking settings, and registering hooks.
	 */
	private function __construct() {
		global $wpdb;

		$this->table_name = $wpdb->prefix . 'inpipe_utm_codes';

		// debug log removed for production

		// Check if UTM processing is enabled.
		$this->check_utm_processing_enabled();

		// Hook into WordPress (only if UTM processing is enabled).
		$this->init_hooks();

		// debug log removed for production
	}

	/**
	 * Check if UTM processing is enabled.
	 *
	 * Determines whether UTM code processing is enabled by checking
	 * the database settings table, falling back to WordPress options
	 * if needed.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function check_utm_processing_enabled() {
		global $wpdb;

		// debug log removed for production

		$settings_table = $wpdb->prefix . 'inpipe_pluginsettings';

		// debug log removed for production

		// Check if the settings table exists - SECURITY: direct table name construction
		$table_exists = $wpdb->get_var(
			$wpdb->prepare(
				'SHOW TABLES LIKE %s',
				$settings_table
			)
		);

		// debug log removed for production

		if ( $table_exists ) {

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is hardcoded and sanitized.
			$enabled = $wpdb->get_var(
				"SELECT utm_processing_enabled FROM {$settings_table} LIMIT 1"
			);

			// debug log removed for production

			if ( null !== $enabled ) {
				$this->utm_processing_enabled = (bool) $enabled;

				// debug log removed for production

				return;
			}
		}

		// Fallback to WordPress options
		$option_value = get_option( 'inpipe_utm_processing_enabled' );

		// debug log removed for production

		if ( false !== $option_value ) {
			$this->utm_processing_enabled = (bool) $option_value;

			// debug log removed for production

			return;
		}

		// Default to disabled
		$this->utm_processing_enabled = false;

		// debug log removed for production
	}

	/**
	 * Initialize hooks with proper caching and security.
	 *
	 * Registers WordPress hooks based on the UTM processing settings,
	 * using caching to prevent redundant registrations.
	 *
	 * @since 1.0.0
	 * @since 1.0.6 Fixed Redis cache compatibility - hooks now register on every request.
	 * @return void
	 */
	private function init_hooks() {
		$hook_key = 'utm_decoder_hooks_registered';
		$is_first_init = false === wp_cache_get( $hook_key, $this->cache_group );

		if ( $is_first_init ) {
			// Cache hook registration to prevent duplicate logging.
			wp_cache_set( $hook_key, true, $this->cache_group, DAY_IN_SECONDS );

			// debug log removed for production
		}

		// IMPORTANT: Always register hooks OUTSIDE cache check
		// WordPress hooks are request-specific and must be registered on every request.
		if ( $this->utm_processing_enabled ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_utm_decoder_script' ) );
		}
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_utm_decoder_script' ) );
	}

	/**
	 * Fetch UTM parameters with optimized database query.
	 *
	 * Retrieves stored UTM parameters for a given UTM key using
	 * cached and prepared database queries.
	 *
	 * @since 1.0.0
	 * @param string $u_key The UTM key to fetch parameters for.
	 * @return array|null Array of UTM parameters or null if not found.
	 * @throws \Exception If a database error occurs.
	 */
	public function fetch_utm_params( $u_key ) {
		global $wpdb;
	
		// debug log removed for production
	
		if ( ! $this->validate_utm_key( $u_key ) ) {
			// debug log removed for production
			return null;
		}

		// Sanitize UTM key.
		$sanitized_u_key = sanitize_text_field( $u_key );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is safe, prepared statement is used.
		$result = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table_name} WHERE id = %s", // id is a string value in the database
				$sanitized_u_key
			),
			ARRAY_A
		);
	
		if ( ! $result ) {
			// debug log removed for production
			return null;
		}
	
		// debug log removed for production
	
		return $this->process_utm_params( $result );
	}

	/**
	 * Process raw UTM parameters from database.
	 *
	 * Converts raw database results into a properly formatted
	 * array of UTM parameters.
	 *
	 * @since 1.0.0
	 * @param array $result Raw UTM data from database.
	 * @return array Processed UTM parameters.
	 * @throws \Exception If processing fails.
	 */
	private function process_utm_params( $result ) {
		// debug log removed for production

		$utm_params = array();

		// Standard UTM fields.
		$standard_fields = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id' );
		foreach ( $standard_fields as $field ) {
			if ( ! empty( $result[ $field ] ) ) {
				$utm_params[ $field ] = $result[ $field ];
			}
		}

		// Custom UTM fields.
		for ( $i = 1; $i <= 3; $i++ ) {
			$key_field   = "utm_custom{$i}_key";
			$value_field = "utm_custom{$i}_value";

			if ( ! empty( $result[ $key_field ] ) && ! empty( $result[ $value_field ] ) ) {
				$utm_params[ $result[ $key_field ] ] = $result[ $value_field ];
			}
		}

		// Extract landing page path from full_url for redirect
		if ( ! empty( $result['full_url'] ) ) {
			$full_url = $result['full_url'];
			$parsed_url = wp_parse_url( $full_url );

			// Get path from full URL (e.g., "/blog/data-trees" from "https://example.com/blog/data-trees?utm_source=...")
			if ( ! empty( $parsed_url['path'] ) ) {
				$utm_params['landing_path'] = $parsed_url['path'];
			}
		}

		// debug log removed for production

		return $utm_params;
	}

	/**
	 * Validate UTM key with enhanced security checks.
	 *
	 * Ensures the UTM key starts with 'u' followed by exactly four lowercase
	 * alphanumeric characters. This prevents malformed or malicious UTM keys
	 * from being processed.
	 *
	 * @since 1.0.0
	 * @param string $key The UTM key to validate (e.g., 'u4gf2').
	 * @return bool True if the key is valid and secure; false otherwise.
	 */
	private function validate_utm_key( $key ) {
		// Ensure it's a string of exactly 5 characters.
		if ( ! is_string( $key ) || strlen( $key ) !== 5 ) {
			// debug log removed for production
			return false;
		}

		// Sanitize and normalize.
		$key = strtolower( sanitize_text_field( $key ) );

		// Full pattern match: must start with 'u' and be followed by 4 lowercase alphanumerics.
		if ( ! preg_match( '/^u[a-z0-9]{4}$/', $key ) ) {
			// debug log removed for production
			return false;
		}

		return true;
	}

	/**
	 * Get client IP address with caching.
	 *
	 * Determines the client's IP address using various HTTP headers,
	 * with caching for performance optimization.
	 *
	 * @since 1.0.0
	 * @return string The client IP address.
	 */
	private function get_client_ip() {
		// Extract only needed SERVER variables for creating cache key.
		$server_data = inpipe_extract_fields( $_SERVER, array( 'REMOTE_ADDR', 'HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR' ), false );
		// Safe cache key generation using JSON instead of serialize
		$cache_key = 'client_ip_' . md5( wp_json_encode( $server_data ) );
		$cached_ip = wp_cache_get( $cache_key, $this->cache_group );

		if ( false !== $cached_ip ) {
			$decoded = json_decode( $cached_ip, true );
			if ( is_string( $decoded ) ) {
				return $decoded;
			}
		}

		// REMOTE_ADDR first: it is set by the web server and cannot be spoofed by
		// the client. Forwarded-* headers are client-supplied and only trustworthy
		// behind a proxy you control, so they are consulted last.
		$ip_headers = array(
			'REMOTE_ADDR',
			'HTTP_CLIENT_IP',
			'HTTP_X_FORWARDED_FOR',
			'HTTP_X_FORWARDED',
			'HTTP_FORWARDED_FOR',
			'HTTP_FORWARDED',
		);

		// Extract only needed SERVER variables for IP detection.
		$server_data = inpipe_extract_fields( $_SERVER, $ip_headers, false );

		foreach ( $ip_headers as $header ) {
			if ( ! empty( $server_data[ $header ] ) ) {
				$header_value = sanitize_text_field( wp_unslash( $server_data[ $header ] ) );
				$ip_parts     = explode( ',', $header_value );
				$ip           = trim( $ip_parts[0] );
				if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
					// Store IP as JSON string
					wp_cache_set( $cache_key, wp_json_encode( $ip ), $this->cache_group, HOUR_IN_SECONDS );
					return $ip;
				}
			}
		}

		$default_ip = '0.0.0.0';
		// Store default IP as JSON string
		wp_cache_set( $cache_key, wp_json_encode( $default_ip ), $this->cache_group, HOUR_IN_SECONDS );
		return $default_ip;
	}

	/**
	 * Save UTM URL with comprehensive validation.
	 *
	 * Stores UTM parameters from a URL with proper sanitization
	 * and validation of all inputs.
	 *
	 * @since 1.0.0
	 * @param array $utm_data UTM data to save.
	 * @return array Result of the save operation: { success: bool, message: string, utm_id?: string }.
	 */
	public function save_utm_url( $utm_data ) {
		global $wpdb;
	
		// debug log removed for production
	
		try {
			// Validate input data.
			if ( empty( $utm_data['params'] ) || ! is_array( $utm_data['params'] ) ) {
				// debug log removed for production
				throw new Exception( esc_html__( 'Invalid UTM parameters', 'inpipe-by-seresa' ) );
			}
	
			// debug log removed for production
	
			// Determine UTM ID
			if ( ! empty( $utm_data['id'] ) ) {
				$utm_id = sanitize_text_field( $utm_data['id'] );
				// debug log removed for production
			} elseif ( ! empty( $utm_data['codedUrl'] ) && preg_match( '/[?&](u[a-z0-9]{4})=/', $utm_data['codedUrl'], $matches ) ) {
				$utm_id = sanitize_text_field( $matches[1] );
				// debug log removed for production
			} else {
				$utm_id = $this->generate_utm_id();
				// debug log removed for production
			}
	
			// Validate UTM ID format if provided.
			if ( ! empty( $utm_data['id'] ) && ! $this->validate_utm_key( $utm_id ) ) {
				// debug log removed for production
				throw new Exception( esc_html__( 'Invalid UTM ID format', 'inpipe-by-seresa' ) );
			}

			// debug log removed for production
	
			// Prepare UTM parameters with proper sanitization.
			$utm_params = array(
				'id'           => $utm_id,
				'utm_source'   => isset( $utm_data['params']['source'] ) ? sanitize_text_field( $utm_data['params']['source'] ) : null,
				'utm_medium'   => isset( $utm_data['params']['medium'] ) ? sanitize_text_field( $utm_data['params']['medium'] ) : null,
				'utm_campaign' => isset( $utm_data['params']['campaign'] ) ? sanitize_text_field( $utm_data['params']['campaign'] ) : null,
				'utm_term'     => isset( $utm_data['params']['term'] ) ? sanitize_text_field( $utm_data['params']['term'] ) : null,
				'utm_content'  => isset( $utm_data['params']['content'] ) ? sanitize_text_field( $utm_data['params']['content'] ) : null,
				'utm_id'       => isset( $utm_data['params']['id'] ) ? sanitize_text_field( $utm_data['params']['id'] ) : null,
				'full_url'     => isset( $utm_data['fullUrl'] ) ? sanitize_text_field( $utm_data['fullUrl'] ) : null,
				'coded_url'    => isset( $utm_data['codedUrl'] ) ? sanitize_text_field( $utm_data['codedUrl'] ) : null,
			);
	
			// debug log removed for production
	
			// First ensure customParams is an array and limit to max 3 items.
			$custom_params_raw = is_array( $utm_data['customParams'] ?? array() )
				? array_slice( $utm_data['customParams'], 0, 3 )
				: array();
	
			// debug log removed for production
	
			// Process each parameter with type checking.
			$custom_params = array();
			foreach ( $custom_params_raw as $index => $param ) {
				// debug log removed for production
	
				// Skip invalid params - must be array or object.
				if ( ! is_array( $param ) && ! is_object( $param ) ) {
					// debug log removed for production
					continue;
				}
	
				// Extract and sanitize key (max 50 characters)
				$key = isset( $param['key'] ) && is_scalar( $param['key'] )
					? substr( sanitize_text_field( (string) $param['key'] ), 0, 50 )
					: '';
	
				// debug log removed for production
	
				// Skip params with empty keys.
				if ( empty( $key ) ) {
					// debug log removed for production
					continue;
				}
	
				// Extract and sanitize value (max 255 characters).
				$value = isset( $param['value'] ) && is_scalar( $param['value'] )
					? substr( sanitize_text_field( (string) $param['value'] ), 0, 255 )
					: '';
	
				// debug log removed for production
	
				$custom_params[] = array(
					'key'   => $key,
					'value' => $value,
				);
			}
	
			// debug log removed for production
	
			// Assign to UTM params with proper indexing.
			foreach ( $custom_params as $i => $param ) {
				$utm_params[ 'utm_custom' . ( $i + 1 ) . '_key' ]   = $param['key'];
				$utm_params[ 'utm_custom' . ( $i + 1 ) . '_value' ] = $param['value'];
			}

			// Blank any vacated custom-param slots. $wpdb->update() only touches the
			// columns present in $utm_params, so an edit that removes or reduces custom
			// params would otherwise leave stale utm_customN_* pairs in the row. Those
			// orphans get rebuilt by the fetch endpoint and reappear in the edit form
			// even though full_url dropped them. There are 3 fixed slots.
			for ( $i = count( $custom_params ) + 1; $i <= 3; $i++ ) {
				$utm_params[ 'utm_custom' . $i . '_key' ]   = '';
				$utm_params[ 'utm_custom' . $i . '_value' ] = '';
			}
	
			// debug log removed for production
	
			// Check if UTM ID already exists in database.
			$cache_key = 'inpipe_utm_exists_' . $utm_id;
			$existing = wp_cache_get( $cache_key, 'inpipe_utm_checks' );
	
			// debug log removed for production
	
			if ( false === $existing ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is sanitized and safe. 
				$existing = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT id FROM {$this->table_name} WHERE id = %s",
						$utm_id
					)
				);

				// debug log removed for production
			
				// Store existence check result as JSON
				wp_cache_set(
					$cache_key,
					wp_json_encode( $existing ? $existing : false ),
					'inpipe_utm_checks',
					HOUR_IN_SECONDS
				);
	
				// debug log removed for production
			} else {
				$existing = json_decode( $existing, true );
				// debug log removed for production
			}
	
			// Determine operation type
			$operation = $existing ? 'update' : 'insert';

			// Resolve the actor (who is creating/editing this record). Callers pass an
			// explicit 'actor' string: 'user:<ID>' from the admin UI, 'API' from the
			// external API. Fall back to the current WP user when not supplied.
			$actor = isset( $utm_data['actor'] ) && '' !== (string) $utm_data['actor']
				? sanitize_text_field( (string) $utm_data['actor'] )
				: 'user:' . get_current_user_id();

			// updated_by applies to both insert and update; created_by only on insert.
			$utm_params['updated_by'] = $actor;

			// debug log removed for production
	
			if ( $existing ) {
				// Update existing record.
				$result = $wpdb->update(
					$this->table_name,
					$utm_params,
					array( 'id' => $utm_id )
				);
				$message = __( 'UTM URL updated successfully', 'inpipe-by-seresa' );
			} else {
				// Insert new record. Stamp created_by on creation only.
				$utm_params['created_by'] = $actor;
				$result = $wpdb->insert(
					$this->table_name,
					$utm_params
				);
				$message = __( 'UTM URL saved successfully', 'inpipe-by-seresa' );
			}
	
			// debug log removed for production
	
			if ( false === $result ) {
				// debug log removed for production
				throw new Exception( esc_html__( 'Database operation failed. Please try again.', 'inpipe-by-seresa' ) );
			}
	
			// Clear cache for stored UTMs list.
			wp_cache_delete( 'stored_utms_list', $this->cache_group );
	
			// Clear cache for individual UTM if it exists.
			$individual_cache_key = 'utm_decode_' . $utm_id;
			wp_cache_delete( $individual_cache_key, $this->cache_group );
	
			// debug log removed for production
	
			// debug log removed for production
	
			return array(
				'success' => true,
				'message' => $message,
				'utm_id'  => $utm_id,
			);
	
		} catch ( Exception $e ) {
			// debug log removed for production
	
			return array(
				'success' => false,
				/* translators: %s: underlying error message. */
				'message' => sprintf( esc_html__( 'Failed to save UTM URL: %s', 'inpipe-by-seresa' ), $e->getMessage() ),
			);
		}
	}

	/**
	 * Generate a unique UTM ID.
	 *
	 * Creates a random, unique identifier for UTM tracking codes.
	 *
	 * @since 1.0.0
	 * @return string Unique UTM ID.
	 */
	private function generate_utm_id() {
		$attempts = 0;
		global $wpdb;

		$chars     = '0123456789abcdefghijklmnopqrstuvwxyz';
		$max_index = strlen( $chars ) - 1;

		do {
			// Use wp_rand() (CSPRNG-backed) and allow repeats for full 36^4 keyspace.
			$id = 'u';
			for ( $i = 0; $i < 4; $i++ ) {
				$id .= $chars[ wp_rand( 0, $max_index ) ];
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is hardcoded and safe.
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$this->table_name} WHERE id = %s",
					$id
				)
			);
	
			++$attempts;
	
		} while ( $exists && $attempts < 100 );

		return $id;
	}

	/**
	 * Public wrapper exposing the collision-checked code generator.
	 *
	 * The External UTM API has no browser to run the client-side code
	 * generator, so its write adapter mints codes through this wrapper
	 * instead of duplicating generation logic. Returns the same unique
	 * 5-char `u[a-z0-9]{4}` short code as the internal create path.
	 *
	 * @since 2.0.0
	 * @return string Unique 5-char UTM short code.
	 */
	public function generate_unique_code() {
		return $this->generate_utm_id();
	}

	/**
	 * Enqueue UTM decoder scripts.
	 *
	 * Adds necessary JavaScript to the frontend and admin for UTM processing.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function enqueue_utm_decoder_script() {
		// Only enqueue if UTM processing is enabled or we're in admin.
		if ( ! $this->utm_processing_enabled && ! is_admin() ) {
			return;
		}

		// Register the script with proper path, dependencies, version and footer placement.
		wp_register_script(
			'inpipe-utm-decoder',
			trailingslashit( INPIPE_URL ) . 'dist/js/inPipeUtmDecoder.js',  // Using trailingslashit to ensure proper URL concatenation.
			array(), // Empty array - no dependencies needed - using vanilla JS.
			INPIPE_VERSION,
			true
		);

		// Securely pass data to JavaScript using wp_localize_script.
		wp_localize_script(
			'inpipe-utm-decoder',
			'inPipeUtmData',
			array(
				'nonce' => is_admin() ? wp_create_nonce( self::INPIPE_NONCE_ADMIN_UTM ) : wp_create_nonce( self::INPIPE_NONCE_UTM_DECODE ),
			)
		);

		// Enqueue the registered script.
		wp_enqueue_script( 'inpipe-utm-decoder' );

		// debug log removed for production
	}

	/**
	 * Delete a UTM URL from the database
	 *
	 * @since 1.0.0
	 * @param string $utm_id The UTM ID to delete.
	 * @return array Result of the operation.
	 */
	public function delete_utm_url( $utm_id ) {
		global $wpdb;

		// debug log removed for production

		try {
			if ( empty( $utm_id ) ) {
				// debug log removed for production
				throw new Exception( esc_html__( 'UTM ID is required', 'inpipe-by-seresa' ) );
			}

			// Sanitize the UTM ID
			$original_utm_id = $utm_id;
			$utm_id = sanitize_text_field( $utm_id );

			// debug log removed for production

			// Validate UTM ID format
			$validation_result = $this->validate_utm_key( $utm_id );
			if ( ! $validation_result ) {
				// debug log removed for production
				throw new Exception( esc_html__( 'Invalid UTM ID format', 'inpipe-by-seresa' ) );
			}

			// debug log removed for production

			// debug log removed for production

			// Delete the UTM record
			$result = $wpdb->delete(
				$this->table_name,
				array( 'id' => $utm_id ),
				array( '%s' )
			);

			// debug log removed for production

			if ( false === $result ) {
				// debug log removed for production
				throw new Exception( esc_html__( 'Database operation failed. Please try again.', 'inpipe-by-seresa' ) );
			}

			if ( 0 === $result ) {
				// debug log removed for production
				throw new Exception( esc_html__( 'UTM not found or already deleted', 'inpipe-by-seresa' ) );
			}

			// Clear cache for stored UTMs list
			$list_cache_deleted = wp_cache_delete( 'stored_utms_list', $this->cache_group );

			// Clear cache for individual UTM
			$individual_cache_key = 'utm_decode_' . $utm_id;
			$individual_cache_deleted = wp_cache_delete( $individual_cache_key, $this->cache_group );

			// debug log removed for production

			// debug log removed for production

			return array(
				'success' => true,
				'message' => __( 'UTM URL deleted successfully', 'inpipe-by-seresa' ),
			);

		} catch ( Exception $e ) {
			// debug log removed for production

			return array(
				'success' => false,
				/* translators: %s: underlying error message. */
				'message' => sprintf( esc_html__( 'Failed to delete UTM URL: %s', 'inpipe-by-seresa' ), $e->getMessage() ),
			);
		}
	}
}

/**
 * Check if UTM processing is enabled.
 *
 * Checks the plugin settings table to determine if UTM parameter
 * processing is currently enabled for the site.
 *
 * @since 1.0.0
 * @return bool True if UTM processing is enabled, false otherwise.
 */
function inpipe_is_utm_processing_enabled() {
	global $wpdb;

	$table_name   = $wpdb->prefix . 'inpipe_pluginsettings';
	$cache_key    = 'inpipe_utm_enabled';
	$cache_group  = 'inpipe_core';

	// Try to get cached value
	$cached = wp_cache_get( $cache_key, $cache_group );
	if ( false !== $cached ) {
		return (bool) $cached;
	}

	// Check if settings table exists
	$table_exists = $wpdb->get_var(
		$wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name )
	);

	if ( $table_exists !== $table_name ) {
		wp_cache_set( $cache_key, false, $cache_group, 300 ); // 5 min
		return false;
	}

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_name is constructed safely from $wpdb->prefix
	$enabled = $wpdb->get_var(
		"SELECT utm_processing_enabled FROM {$table_name} ORDER BY id ASC LIMIT 1"
	);

	wp_cache_set( $cache_key, (bool) $enabled, $cache_group, 300 ); // 5 min

	return (bool) $enabled;
}
