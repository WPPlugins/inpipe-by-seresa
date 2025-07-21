<?php
/**
 * InPipe Settings Manager Vue JS Hybrid Implementation.
 *
 * @package InPipe
 * @author Seresa
 * @license GPL-2.0+
 *
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * InPipe_Settings_Manager class.
 */
class InPipe_Settings_Manager extends InPipe_Base_Handler {
	/**
	 * @var InPipe_Settings_Manager Singleton instance
	 */
	private static $instance = null;

	/**
	 * @var array Current plugin settings
	 * 
	 */
	private $settings = null;

	/**
	 * @var bool Premium status flag
	 */
	private $is_premium = null;

	/**
	 * @var InPipe_Logger Logger instance
	 */
	private $logger = null;

	/**
	 * @var string Cache group for WordPress object cache
	 */
	private $cache_group = 'inpipe_settings';

	/**
	 * Default settings configuration
	 */
	private $default_settings = array(
		'subscription_key'       => null,
		'subscription_type'      => 'free',
		'payment_status'         => 'inactive',
		'subscription_expiry'    => null,
		'trial_expiry_date'      => null,
		'plugin_version'         => INPIPE_VERSION,
		'user_role'              => 'viewer',
		'utm_processing_enabled' => false,
		'api_key'                => null,
		'utm_tracking_enabled'   => true,
		'auto_clear_utm_records' => false,
		'utm_retention_days'     => 30,
	);

	/**
	 * Get singleton instance
	 * @since 1.0.0
	 * @return InPipe_Settings_Manager.
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 * 
	 * @since 1.0.0
	 * @since 1.0.1 Added premium status initialization via validate_license().
	 */
	public function __construct() {
		parent::__construct();
		$this->settings = array();
		$this->load_settings();
		
		// Premium status now handled by Status Manager
		$this->is_premium = null;
	}

	/**
	 * Load plugin settings from database with enhanced caching
	 * @since 1.0.0
	 */
	private function load_settings() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'inpipe_pluginsettings';

		// Check if settings are cached
		$cached_settings = wp_cache_get( 'core_settings', $this->cache_group );
		if ( false !== $cached_settings ) {
			$this->settings = $cached_settings;
			return;
		}

		// Check if table exists using SHOW TABLES (more WordPress-friendly)
        $table_exists = $wpdb->get_var(
			$wpdb->prepare(
			  "SHOW TABLES LIKE %s",
		  $table_name
		   )
		  );

		if ( ! $table_exists ) {
			// Table doesn't exist yet, use defaults
			$this->settings = $this->default_settings;
			return;
		} 

		// Try to get settings from the database table

		$settings_row = $wpdb->get_row(
			"SELECT * FROM {$table_name} ORDER BY id ASC LIMIT 1",
			ARRAY_A
		);		

		if ( $settings_row ) {
			// Convert utm_processing_enabled to boolean
			$settings_row['utm_processing_enabled'] = (bool) $settings_row['utm_processing_enabled'];

			// Merge with default settings to ensure all keys exist
			$this->settings = array_merge( $this->default_settings, $settings_row );
		} else {
			// If no settings exist in the table, use defaults and create the row
			$this->settings = $this->default_settings;
			$this->create_default_settings();
		}

		// Cache the settings
		wp_cache_set( 'core_settings', $this->settings, $this->cache_group, HOUR_IN_SECONDS );
	}

	/**
	 * Format map for inpipe_pluginsettings table columns.
	 * Used in $wpdb operations to safely escape insert/update values.
	 *
	 * @since 1.0.0
	 * @var array
	 */
	protected static $pluginsettings_field_types = array(
		'id'                           => '%s',
		'subscription_key'             => '%s',
		'subscription_creation'        => '%s',
		'subscription_expiry'          => '%s',
		'subscription_name'            => '%s',
		'subscription_type'            => '%s',
		'subscription_status'          => '%s',
		'subscription_user'            => '%s',
		'plugin_install'               => '%s',
		'event_tracking_url'           => '%s',
		'last_valid_tracking_url_test' => '%s',
		'client_id'                    => '%s',
		'plan_type'                    => '%s',
		'utm_processing_enabled'       => '%d',
		'payment_status'               => '%s',
		'last_payment_date'            => '%s',
		'next_payment_date'            => '%s',
		'billing_address'              => '%s',
		'contact_email'                => '%s',
		'last_activity'                => '%s',
		'api_key'                      => '%s',
		'event_categories'             => '%s',
		'user_role'                    => '%s',
		'webhook_secret_unhashed'      => '%s',
		'webhook_secret_hashed'        => '%s',
		'trial_expiry_date'            => '%s',
		'last_login_date'              => '%s',
		'last_verification'            => '%s',
		'next_verification'            => '%s',
		'verification_failures'        => '%d',
		'plugin_version'               => '%s',
		'created_at'                   => '%s',
		'updated_at'                   => '%s',
	);

	/**
	 * Create default plugin settings in the database.
	 *
	 * Combines internal default values with runtime-generated fields
	 * and inserts them securely into the pluginsettings table.
	 *
	 * Uses a static schema-based field format map for type-safe inserts.
	 *
	 * @since 1.0.0
	 * @return array Inserted default settings, or base defaults on failure.
	 */
	private function create_default_settings() {
		global $wpdb;

		// debug log removed for production

		// Merge core defaults with runtime-generated fields.
		$default_settings = array_merge(
			$this->default_settings,
			array(
				'id'         => wp_generate_password( 5, false ), // Generate short unique ID
				'created_at' => current_time( 'mysql' ),
				'updated_at' => current_time( 'mysql' ),
			)
		);

		$table_name = $wpdb->prefix . 'inpipe_pluginsettings';

		// Build format array using static schema map
		$field_types = self::$pluginsettings_field_types;

		$format = array();
		foreach ( $default_settings as $key => $value ) {
			$format[] = $field_types[ $key ] ?? '%s'; // Default fallback to string
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Safe wpdb::insert() with validated field format map.
		$result = $wpdb->insert( $table_name, $default_settings, $format );

		if ( false === $result ) {
			// debug log removed for production
			return $this->default_settings;
		}

		// debug log removed for production

		return $default_settings;
	}

	/**
	 * Validate license with enhanced caching
	 * @since 1.0.0
	 * @return bool Premium status.
	 */
	private function validate_license() {
		// Check cached premium status.
		$cached_premium = wp_cache_get( 'is_premium', $this->cache_group );
		if ( false !== $cached_premium ) {
			return $cached_premium;
		}

		if ( isset( $this->logger ) ) {
			$this->logger->log(
				'info',
				'license_validation',
				'Detailed License Validation',
				array(
					'subscription_key'    => ! empty( $this->settings['subscription_key'] ),
					'payment_status'      => $this->settings['payment_status'],
					'subscription_expiry' => $this->settings['subscription_expiry'],
					'expiry_timestamp'    => strtotime( $this->settings['subscription_expiry'] ?? '' ), // Added null coalescing.
					'current_timestamp'   => time(),
				)
			);
		}

		// Early return if no subscription key.
		if ( empty( $this->settings['subscription_key'] ) ) {
			if ( isset( $this->logger ) ) {
				$this->logger->log(
					'warning',
					'license_validation',
					'No subscription key found',
					array(
						'subscription_type' => $this->settings['subscription_type'] ?? 'unknown',
					)
				);
			}
			return false;
		}

		// Check if subscription is active.
		$is_active = 'active' === $this->settings['payment_status'];

		// Check subscription expiry - Add null handling.
		$subscription_expiry = $this->settings['subscription_expiry'] ?? '';
		$subscription_valid  = ! empty( $subscription_expiry ) &&
			strtotime( $subscription_expiry ) > time();

		// Check trial period - Add null handling.
		$trial_expiry = $this->settings['trial_expiry_date'] ?? '';
		$trial_valid  = ! empty( $trial_expiry ) &&
			strtotime( $trial_expiry ) > time();

		// Determine premium status.
		$is_premium = $is_active && ( $subscription_valid || $trial_valid );

		// Cache the result.
		wp_cache_set( 'is_premium', $is_premium, $this->cache_group, HOUR_IN_SECONDS );

		if ( isset( $this->logger ) ) {
			$this->logger->log(
				'info',
				'license_validation',
				'License validation result',
				array(
					'is_active'          => $is_active,
					'subscription_valid' => $subscription_valid,
					'trial_valid'        => $trial_valid,
					'is_premium'         => $is_premium,
				)
			);
		}

		return $is_premium;
	}

	/**
	 * Get all plugin settings
	 * @since 1.0.0
	 * @param string $key Optional. Specific setting key to retrieve.
	 * @return array|mixed All settings or specific setting.
	 */
	public function get_settings( $key = null ) {
		// If settings haven't been loaded yet or force a reload
		if ( null === $this->settings ) {
			$this->load_settings();
		}

		// debug log removed for production

		// Return specific setting if key is provided
		if ( null !== $key ) {
			return isset( $this->settings[ $key ] ) ? $this->settings[ $key ] : null;
		}

		// Otherwise return all settings
			return $this->settings;
	}

	/**
	 * Force API key retrieval from all possible sources
	 * @since 1.0.0
	 * @return array Array containing API key from different sources
	 */
	public function force_api_key_retrieval() {
		global $wpdb;

		if ( isset( $this->logger ) ) {
			$this->logger->log( 'debug', 'api_key_retrieval', 'Force API key retrieval started' );
		}

		// Method 1: WordPress Option
		$wp_option_key = get_option( 'inpipe_api_key' );

		// Method 2: Direct Database Query
		$table_name = $wpdb->prefix . 'inpipe_pluginsettings';

		$db_key = $wpdb->get_var(
			"SELECT api_key FROM {$table_name} LIMIT 1"
		);	

		$result = array(
			'wp_option'    => $wp_option_key,
			'db_key'       => $db_key,
			'settings_key' => $this->settings['api_key'] ?? null,
		);

		if ( isset( $this->logger ) ) {
			$this->logger->log(
				'debug',
				'api_key_retrieval',
				'API key retrieval results',
				$result
			);
		}

		return $result;
	}

	/**
	 * Update a specific setting
	 * @since 1.0.0
	 * @param string $key Setting key.
	 * @param mixed  $value Setting value.
	 */
	public function update_setting( $key, $value ) {
		global $wpdb;

		try {
			// Update in database.
			$wpdb->update(
				$wpdb->prefix . 'inpipe_pluginsettings',
				array(
					$key         => $value,
					'updated_at' => current_time( 'mysql' ),
				),
				array( 'id' => $this->settings['id'] )
			);

			// Update in-memory settings.
			$this->settings[ $key ] = $value;

			// Update object cache.
			wp_cache_set( 'core_settings', $this->settings, $this->cache_group, HOUR_IN_SECONDS );

			// Trigger subscription change event for Status Manager
			if (in_array($key, ['subscription_status', 'subscription_type', 'subscription_expiry'])) {
				// debug log removed for production
				
				if (class_exists('InPipe_Status_Manager')) {
					InPipe_Status_Manager::on_subscription_changed();
				}
			}

			// Log the update.
			if ( isset( $this->logger ) ) {
				$this->logger->log(
					'info',
					'setting_update',
					'Setting updated',
					array(
						'key'   => $key,
						'value' => is_scalar( $value ) ? $value : gettype( $value ),
					)
				);
			} else {
				inpipe_debug_log( "Setting updated: $key = " . ( is_scalar( $value ) ? $value : gettype( $value ) ) );
			}
		} catch ( Exception $e ) {
			if ( isset( $this->logger ) ) {
				$this->logger->log(
					'error',
					'setting_update',
					'Failed to update setting',
					array(
						'key'   => $key,
						'error' => $e->getMessage(),
					)
				);
			} else {
				inpipe_debug_log( "Failed to update setting $key: " . $e->getMessage() );
			}
		}
	}

	/**
	 * Cleanup old subscription logs
	 * @since 1.0.0
	 * @return bool Success status.
	 */
	public function cleanup_subscription_logs() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'inpipe_subscription_log';
		
		// WordPress-compliant check using SHOW TABLES LIKE
		$table_exists = $wpdb->get_var(
			$wpdb->prepare(
				"SHOW TABLES LIKE %s",
				$table_name
			)
		);

			if ( ! $table_exists ) {
				// Table doesn't exist, log the issue but don't treat as error.
				if ( isset( $this->logger ) ) {
					$this->logger->log(
						'warning',
						'subscription_logs',
						'Subscription log table does not exist',
						array(
							'table_name' => $table_name,
						)
					);
				} 
				// debug log removed for production
				return false;
			}
            try {
			$retention_days = intval( get_option( 'inpipe_subscription_log_retention_days', 180 ) );

			// Sanitize the table name to prevent injection.
			$table_name = $wpdb->prefix . 'inpipe_subscription_log';

			if ( isset( $retention_days ) && is_numeric( $retention_days ) ) {
				$result = $wpdb->query(
					$wpdb->prepare(
						"DELETE FROM {$table_name} WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
						(int) $retention_days
					)
				);
			}							

			// Log the cleanup results.
			if ( false !== $result ) {
				$cleaned_count = intval( $result );

				if ( isset( $this->logger ) ) {
					$this->logger->log(
						'info',
						'subscription_logs',
						'Cleaned subscription logs',
						array(
							'removed_count'  => $cleaned_count,
							'retention_days' => $retention_days,
						)
					);
				} 
				// debug log removed for production
			} else {
				if ( isset( $this->logger ) ) {
					$this->logger->log(
						'error',
						'subscription_logs',
						'Failed to clean subscription logs',
						array(
							'db_error'       => $wpdb->last_error,
							'retention_days' => $retention_days,
						)
					);
				} 
				// debug log removed for production
				return false;
			}

			return true;
		} catch ( Exception $e ) {
			// Error handling.
			if ( isset( $this->logger ) ) {
				$this->logger->log(
					'error',
					'subscription_logs',
					'Exception during subscription log cleanup',
					array(
						'message' => $e->getMessage(),
						'code'    => $e->getCode(),
						'file'    => $e->getFile(),
						'line'    => $e->getLine(),
					)
				);
			} 
			// debug log removed for production
			return false;
		}
	}

	/**
	 * Localize settings for JavaScript
	 * @since 1.0.0
	 * @param string $hook Current admin page hook.
	 */
	public function localize_settings( $hook ) {
		// debug log removed for production

		if ( ! wp_script_is( 'inpipe-admin-app', 'registered' ) ) {
			if ( isset( $this->logger ) ) {
				$this->logger->log( 'warning', 'settings_localize', 'Admin app script not registered' );
			} 
			// debug log removed for production
			return;
		}

		// Only load on plugin admin pages.
		if ( strpos( $hook, 'inpipe' ) === false ) {
			return;
		}

		// Dynamically determine user role based on WordPress roles.
		$current_user = wp_get_current_user();
		$role_mapping = array(
			'administrator' => 'admin',
			'editor'        => 'editor',
			'author'        => 'editor',
			'contributor'   => 'viewer',
			'subscriber'    => 'viewer',
		);

		// Determine highest role.
		$highest_role   = 'viewer';
		$role_hierarchy = array(
			'viewer'        => 5,
			'administrator' => 4,
			'editor'        => 3,
			'author'        => 2,
			'contributor'   => 1,
			'subscriber'    => 0,
		);

		foreach ( $current_user->roles as $role ) {
			if ( isset( $role_hierarchy[ $role ] ) && $role_hierarchy[ $role ] > $role_hierarchy[ $highest_role ] ) {
				$highest_role = $role;
			}
		}

		// Update user role in settings if different.
		$mapped_role = $role_mapping[ $highest_role ] ?? 'viewer';
		// debug log removed for production

		$current_role = isset( $this->settings['user_role'] ) ? $this->settings['user_role'] : 'viewer';
		if ( $current_role !== $mapped_role ) {
			$this->update_setting( 'user_role', $mapped_role );
		}

		// Create safe version of settings for JavaScript.
		$js_settings = array(
			'is_premium'     => InPipe_Status_Manager::inpipe_is_premium_active(),
			'subscription'   => array(
				'has_license'  => ! empty( $this->settings['subscription_key'] ),
				'is_active'    => isset( $this->settings['payment_status'] ) ? 'active' === $this->settings['payment_status'] : false,
				'expiry_date'  => $this->settings['subscription_expiry'] ?? null,
				'trial_expiry' => $this->settings['trial_expiry_date'] ?? null,
			),
			'user_role'      => $mapped_role,
			'plugin_version' => isset( $this->settings['plugin_version'] ) ? $this->settings['plugin_version'] : INPIPE_VERSION,
		);

		if ( isset( $this->logger ) ) {
			$this->logger->log(
				'info',
				'settings_localize',
				'Localizing settings for JavaScript',
				array(
					'is_premium' => $js_settings['is_premium'],
					'user_role'  => $js_settings['user_role'],
				)
			);
		} else {
			inpipe_debug_log( 'Localizing settings for JavaScript' );
		}

		$localize_result = wp_localize_script(
			'inpipe-admin-app',
			'inPipeSettings',
			array_merge(
				$js_settings,
				array(
					'nonce'  => wp_create_nonce( self::INPIPE_NONCE_REST_API ),
					'apiUrl' => rest_url(),
				)
			)
		);

		if ( ! $localize_result && isset( $this->logger ) ) {
			$this->logger->log( 'error', 'settings_localize', 'Failed to localize settings' );
		} elseif ( ! $localize_result ) {
			inpipe_debug_log( 'Failed to localize settings' );
		}
	}

	/**
	 * Get a setting value
	 * @since 1.0.0
	 * @param string $key Setting key.
	 * @param mixed  $default_value Default value if setting not found.
	 * @return mixed Setting value or default.
	 */
	public function get_setting( $key, $default_value = null ) {
		return isset( $this->settings[ $key ] ) ? $this->settings[ $key ] : $default_value;
	}

	/**
	 * Get all settings
	 * @since 1.0.0
	 * @return array All settings.
	 */
	public function get_all_settings() {
		return $this->settings;
	}

	/**
	 * Update settings
	 * @since 1.0.0
	 * @param array $settings Settings to update.
	 * @return bool Success.
	 */
	public function update_settings( $settings ) {
		if ( ! is_array( $settings ) ) {
			return false;
		}

		$this->settings = array_merge( $this->settings, $settings );
		return $this->save_settings();
	}

	/**
	 * Save settings to database
	 * @since 1.0.0
	 * @return bool Success.
	 */
	private function save_settings() {
		return update_option( 'inpipe_settings', $this->settings );
	}
}
