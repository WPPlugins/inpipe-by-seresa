<?php
/**
 * InPipe Installation and Database Management - Free Version.
 *
 * Handles table creation, upgrades, and initialization for free version only.
 *
 * @package InPipe
 * @author Seresa
 * @license GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Initialize plugin settings with complete fields to match Settings Manager expectations.
 *
 * @since 1.0.0
 * @return bool Success status.
 * @throws \Exception If an error occurs.
 */
function inpipe_initialize_plugin_settings() {
	global $wpdb;

	$table_name_base = 'inpipe_pluginsettings';
	// Validate table name base.
	if ( ! InPipe_DB_Helper::inpipe_is_table_allowed( $table_name_base ) ) {
		// debug log removed for production
		return false;
	}

	$table_name = $wpdb->prefix . $table_name_base;

	// Check if table exists using SHOW TABLES LIKE (WordPress-compliant).
	$table_exists = $wpdb->get_var(
		$wpdb->prepare(
			'SHOW TABLES LIKE %s',
			$table_name
		)
	);

	if ( ! $table_exists ) {
		// debug log removed for production
		return false;
	}

	// Check if initial record exists.
	// $table_name fully validated with whitelist.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$exists = (int) $wpdb->get_var(
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Trusted table name; no user input.
		"SELECT COUNT(*) FROM {$table_name}"
	);

	// No records found.
	if ( 0 === $exists ) {
		// Generate unique ID and API key.
		$id      = wp_generate_password( 5, false, false );
		$api_key = wp_generate_password( 32, true, true );

		$initial_settings = array(
			'id'                      => $id,
			'subscription_key'        => null,
			'subscription_type'       => 'free',
			'subscription_expiry'     => null,
			'subscription_status'     => 'inactive',
			'payment_status'          => 'inactive',
			'last_verification'       => null,
			'next_verification'       => null,
			'verification_failures'   => 0,
			'webhook_secret_unhashed' => null,
			'webhook_secret_hashed'   => null,
			'utm_processing_enabled'  => false,
			'api_key'                 => $api_key,
			'user_role'               => 'admin',
			'trial_expiry_date'       => null,
			'plugin_version'          => defined( 'INPIPE_VERSION' ) ? INPIPE_VERSION : '1.0.0',
			'created_at'              => current_time( 'mysql', true ),
			'updated_at'              => current_time( 'mysql', true ),
		);

		$result = $wpdb->insert(
			$table_name,
			$initial_settings,
			array(
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%d',
				'%s',
				'%s',
				'%d',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
			)
		);

		if ( false === $result ) {
			// debug log removed for production
			return false;
		}

		// debug log removed for production

		update_option( 'inpipe_api_key', $api_key, false );
	}

	return true;
}

/**
 * Initialize UTM codes table with default record if needed.
 *
 * @since 1.0.0
 * @return bool Success status.
 * @throws \Exception If an error occurs.
 */
function inpipe_initialize_utm_codes() {
	global $wpdb;
	$table_name = $wpdb->prefix . 'inpipe_utm_codes';

	// Verify table exists.
	$table_exists = $wpdb->get_var(
		$wpdb->prepare(
			'SHOW TABLES LIKE %s',
			$table_name
		)
	);

	if ( ! $table_exists ) {
		// debug log removed for production
		return false;
	}

	// No need for default records in UTM codes table.
	// This function exists for future expansion if needed.
	return true;
}


/**
 * Seed default UTM dropdown options into database.
 *
 * Populates the inpipe_utm_options table with default values
 * so users can manage (and delete) them. Uses INSERT IGNORE
 * to avoid duplicates on re-activation or upgrade.
 *
 * @since 1.1.1
 * @return bool Success status.
 */
function inpipe_seed_utm_options() {
	global $wpdb;
	$table_name = $wpdb->prefix . 'inpipe_utm_options';

	// Verify table exists.
	$table_exists = $wpdb->get_var(
		$wpdb->prepare(
			'SHOW TABLES LIKE %s',
			$table_name
		)
	);

	if ( ! $table_exists ) {
		// debug log removed for production
		return false;
	}

	// Check if already seeded (any default rows exist).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$has_defaults = (int) $wpdb->get_var(
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Trusted table name; no user input.
		"SELECT COUNT(*) FROM {$table_name} WHERE is_default = 1"
	);

	if ( $has_defaults > 0 ) {
		// debug log removed for production
		return true;
	}

	// Seed via the Options Manager class.
	require_once plugin_dir_path( INPIPE_FILE ) . 'includes/core/class-inpipe-utm-options-manager.php';
	$result = InPipe_UTM_Options_Manager::seed_defaults();

	// debug log removed for production

	return $result;
}

/**
 * Set default plugin options.
 *
 * @since 1.0.0
 */
function inpipe_set_default_options() {
	// Prevent duplicate option setting.
	$options_key = 'inpipe_default_options_set';
	if ( get_transient( $options_key ) ) {
		// debug log removed for production
		return;
	}

	$defaults = array(
		'inpipe_batch_size'                      => 25,
		'inpipe_batch_interval'                  => 300,
		'inpipe_retry_limit'                     => 3,
		'inpipe_log_retention_days'              => 30,
		'inpipe_tracking_enabled'                => false,
		'inpipe_debug_mode'                      => false,
		'inpipe_subscription_log_retention_days' => 180,  // 6 months retention.
	);

	foreach ( $defaults as $option => $value ) {
		// Only add option if it doesn't exist.
		if ( false === get_option( $option ) ) {
			add_option( $option, $value );
			// debug log removed for production
		}
	}

	// Generate API key if not exists.
	if ( ! get_option( 'inpipe_api_key' ) ) {
		$api_key = wp_generate_password( 32, true, true );
		update_option( 'inpipe_api_key', $api_key );
		// debug log removed for production
	}

	// Set transient to prevent repeated option setting.
	set_transient( $options_key, true, DAY_IN_SECONDS );
}

/**
 * Clean up old subscription logs based on retention settings.
 *
 * @since 1.0.0
 * @return void.
 * @throws \Exception If an error occurs.
 */
function inpipe_cleanup_subscription_logs() {
	global $wpdb;

	// Get retention period from settings (default 180 days).
	$retention_days = get_option( 'inpipe_subscription_log_retention_days', 180 );

	// Skip if subscription_log table doesn't exist.
	$table_name_base = 'inpipe_subscription_log';

	// Validate table name base against the whitelist (guards against coding errors).
	if ( ! InPipe_DB_Helper::inpipe_is_table_allowed( $table_name_base ) ) {
		// debug log removed for production
		return;
	}

	$table_name = $wpdb->prefix . $table_name_base;

	$table_exists = $wpdb->get_var(
		$wpdb->prepare(
			'SHOW TABLES LIKE %s',
			$table_name
		)
	);

	if ( ! $table_exists ) {
		// debug log removed for production
		return;
	}

	// Calculate cutoff date.
	$cutoff_date = gmdate( 'Y-m-d H:i:s', strtotime( "-{$retention_days} days" ) );

	// Delete old logs.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is hardcoded and safe.
	$result = $wpdb->query(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Trusted table name; the user value is parameterized with %s.
			"DELETE FROM {$table_name} WHERE created_at < %s",
			$cutoff_date
		)
	);

	// debug log removed for production
}


/**
 * Create or upgrade plugin database tables for free version.
 *
 * @since 1.0.0
 * @return bool True if successful, false otherwise.
 * @throws \Exception If an error occurs.
 */
function inpipe_create_tables() {
	global $wpdb;
	$table_prefix    = $wpdb->prefix;
	$charset_collate = $wpdb->get_charset_collate();

	// Include WordPress upgrade functionality for dbDelta if not already included.
	if ( ! function_exists( 'dbDelta' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}

	// Store current table being processed for error tracking.
	$current_table = '';

	// Clean up previous installation artifacts.
	inpipe_cleanup_previous_install();

	try {
		// Define tables with their latest structures for free version only.
		$tables = array(
			// Subscription logging for free version.
			'inpipe_subscription_log'  => "CREATE TABLE {$table_prefix}inpipe_subscription_log (
                id BIGINT(20) NOT NULL AUTO_INCREMENT,
                subscription_type VARCHAR(50) NOT NULL,
                payment_status VARCHAR(20) NOT NULL,
                previous_status VARCHAR(20) DEFAULT NULL,
                subscription_expiry TIMESTAMP NULL DEFAULT NULL,
                reason VARCHAR(255) DEFAULT NULL,
                webhook_id VARCHAR(50) DEFAULT NULL,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_created_at (created_at),
                KEY idx_payment_status (payment_status),
                KEY idx_subscription_type (subscription_type)
            ) $charset_collate",

			// UTM tracking for free version.
			'inpipe_utm_codes'         => "CREATE TABLE {$table_prefix}inpipe_utm_codes (
                id CHAR(5) NOT NULL,                      
                utm_source VARCHAR(255) DEFAULT NULL,     
                utm_medium VARCHAR(255) DEFAULT NULL,     
                utm_campaign VARCHAR(255) DEFAULT NULL,   
                utm_term VARCHAR(255) DEFAULT NULL,       
                utm_content VARCHAR(255) DEFAULT NULL,    
                utm_id VARCHAR(255) DEFAULT NULL,         
                utm_custom1_key VARCHAR(30) DEFAULT NULL, 
                utm_custom1_value VARCHAR(255) DEFAULT NULL,
                utm_custom2_key VARCHAR(30) DEFAULT NULL, 
                utm_custom2_value VARCHAR(255) DEFAULT NULL,
                utm_custom3_key VARCHAR(30) DEFAULT NULL, 
                utm_custom3_value VARCHAR(255) DEFAULT NULL,
                full_url TEXT DEFAULT NULL,
                coded_url TEXT DEFAULT NULL,
                custom_key VARCHAR(10) DEFAULT NULL,
                coded_value VARCHAR(6) DEFAULT NULL,
                created_by VARCHAR(100) DEFAULT NULL,
                updated_by VARCHAR(100) DEFAULT NULL,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_utm_source (utm_source),
                KEY idx_utm_medium (utm_medium),
                KEY idx_utm_campaign (utm_campaign),
                UNIQUE KEY idx_custom_key_value (custom_key, coded_value)
            ) $charset_collate",

			// UTM dropdown options management - added in 1.1.1.
			'inpipe_utm_options'       => "CREATE TABLE {$table_prefix}inpipe_utm_options (
                id BIGINT(20) UNSIGNED AUTO_INCREMENT,
                field_name VARCHAR(20) NOT NULL COMMENT 'UTM field: source, medium, campaign, term, content, id',
                option_value VARCHAR(255) NOT NULL COMMENT 'Custom dropdown option value',
                is_default BOOLEAN DEFAULT FALSE COMMENT 'TRUE for seeded defaults, FALSE for user-added',
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY idx_field_value (field_name, option_value),
                KEY idx_field_name (field_name),
                KEY idx_is_default (is_default)
            ) $charset_collate",

			// Core settings table - enhanced for free version.
			'inpipe_pluginsettings'    => "CREATE TABLE {$table_prefix}inpipe_pluginsettings (
                id CHAR(5) NOT NULL,
                subscription_key VARCHAR(40) DEFAULT NULL,                    
                subscription_creation TIMESTAMP NULL DEFAULT NULL,
                subscription_expiry TIMESTAMP NULL DEFAULT NULL,
                subscription_name VARCHAR(100) DEFAULT NULL,
                subscription_type VARCHAR(20) DEFAULT 'free',
                subscription_status VARCHAR(20) DEFAULT 'inactive',           
                subscription_user VARCHAR(10) DEFAULT NULL,
                plugin_install TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                event_tracking_url VARCHAR(255) DEFAULT NULL,
                last_valid_tracking_url_test TIMESTAMP NULL DEFAULT NULL,
                client_id VARCHAR(50) DEFAULT NULL,
                plan_type VARCHAR(50) DEFAULT NULL,
                utm_processing_enabled BOOLEAN DEFAULT FALSE,
				utm_tracking_enabled BOOLEAN DEFAULT FALSE,
				auto_clear_utm_records BOOLEAN DEFAULT FALSE,
				utm_retention_days INT DEFAULT 30,
                payment_status VARCHAR(20) DEFAULT 'inactive',                
                last_payment_date TIMESTAMP NULL DEFAULT NULL,
                next_payment_date TIMESTAMP NULL DEFAULT NULL,
                billing_address TEXT DEFAULT NULL,
                contact_email VARCHAR(255) DEFAULT NULL,
                last_activity TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                api_key VARCHAR(255) DEFAULT NULL,
                event_categories JSON DEFAULT NULL,
                user_role VARCHAR(50) DEFAULT 'viewer',
                webhook_secret_unhashed VARCHAR(255) DEFAULT NULL,
                webhook_secret_hashed VARCHAR(255) DEFAULT NULL,
                data_access_key VARCHAR(64) DEFAULT NULL,
                ext_api_key_ro_enc VARCHAR(255) DEFAULT NULL,
                ext_api_key_rw_enc VARCHAR(255) DEFAULT NULL,
                ext_api_key_ro_mask VARCHAR(64) DEFAULT NULL,
                ext_api_key_rw_mask VARCHAR(64) DEFAULT NULL,
                trial_expiry_date TIMESTAMP NULL DEFAULT NULL,
                last_login_date TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                last_verification TIMESTAMP NULL DEFAULT NULL,                
                next_verification TIMESTAMP NULL DEFAULT NULL,                
                verification_failures INT DEFAULT 0,     
                plugin_version VARCHAR(20) DEFAULT NULL,                    
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_subscription_type (subscription_type),
                KEY idx_subscription_status (subscription_status),            
                KEY idx_payment_status (payment_status)
            ) $charset_collate",

			// License verification data.
			'inpipe_verification_data' => "CREATE TABLE {$table_prefix}inpipe_verification_data (
                id BIGINT(20) UNSIGNED AUTO_INCREMENT,
                code VARCHAR(50) NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT '',
                last_check BIGINT(20) NOT NULL DEFAULT 0,
                attempts INT NOT NULL DEFAULT 0,
                verify_date TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                site_url VARCHAR(255) NOT NULL,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_code (code),
                KEY idx_status (status)
            ) $charset_collate",
		);

		// Create/upgrade each table.
		foreach ( $tables as $table_name => $sql ) {
			$current_table = $table_prefix . $table_name;

			$full_table_name = $table_prefix . $table_name;
			// debug log removed for production

			// Clear any existing transients for this table.
			delete_transient( 'inpipe_table_created_' . $table_name );

			// Execute the SQL.
			dbDelta( $sql );

			if ( $wpdb->last_error ) {
				// debug log removed for production
				return false;
			}

			// Verify table was created.
			/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching */
			$table_exists = $wpdb->get_var(
				$wpdb->prepare(
					'SHOW TABLES LIKE %s',
					$current_table
				)
			);

			if ( ! $table_exists ) {
				// debug log removed for production
				return false;
			}

			// debug log removed for production
		}

		// Ensure the composite UNIQUE index exists on existing installs.
		// dbDelta reliably adds columns but often refuses to add a UNIQUE index
		// to a pre-existing table, so we guard with an explicit ALTER TABLE.
		inpipe_ensure_custom_key_index();

		// Initialize the custom-key category registry (autoloaded option).
		if ( false === get_option( 'inpipe_custom_keys' ) ) {
			add_option( 'inpipe_custom_keys', array(), '', 'yes' );
		}

		// Initialize plugin settings after tables are created.
		if ( ! inpipe_initialize_plugin_settings() ) {
			// debug log removed for production
			throw new Exception( 'Failed to initialize plugin settings' );
		}

		// Initialize UTM codes if needed.
		inpipe_initialize_utm_codes();

		// Seed default UTM dropdown options into database - added in 1.1.1.
		inpipe_seed_utm_options();

		// Set default plugin options.
		inpipe_set_default_options();

		// Only set transients after all tables are successfully created.
		set_transient( 'inpipe_tables_created_' . INPIPE_DB_VERSION, true, DAY_IN_SECONDS );
		update_option( 'inpipe_db_version', INPIPE_DB_VERSION );

		return true;

	} catch ( Exception $e ) {
		// debug log removed for production

		// Store the error for admin notice.
		update_option(
			'inpipe_install_error',
			array(
				'table'   => $current_table,
				'message' => $e->getMessage(),
				'time'    => current_time( 'mysql' ),
			)
		);

		return false;
	}
}

/**
 * Clean up previous installation artifacts to ensure clean installation/upgrade.
 *
 * @since 1.0.0
 */
function inpipe_cleanup_previous_install() {
	global $wpdb;

	// debug log removed for production

	// Remove DB version to force fresh installation.
	delete_option( 'inpipe_db_version' );

	// Clean up all transients that might interfere with table creation.
	$options_table = $wpdb->prefix . 'options';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is fixed and safe
	$wpdb->query( "DELETE FROM {$options_table} WHERE option_name LIKE '_transient_inpipe_tables_created_%'" );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is fixed and safe
	$wpdb->query( "DELETE FROM {$options_table} WHERE option_name LIKE '_transient_inpipe_table_created_%'" );

	// Clean up any installation locks.
	delete_transient( 'inpipe_installing' );
	delete_option( 'inpipe_installing_table' );
	delete_option( 'inpipe_install_error' );

	// Flush only the plugin's options group so freshly deleted options/transients
	// are re-read, without evicting unrelated keys from a shared object cache.
	wp_cache_delete( 'alloptions', 'options' );

	// debug log removed for production
}

/**
 * Ensure the (custom_key, coded_value) UNIQUE index exists on inpipe_utm_codes.
 *
 * The dbDelta() helper adds columns reliably but often skips UNIQUE indexes on existing
 * tables. Idempotency is provided by an INFORMATION_SCHEMA probe (MySQL does not
 * reliably support "ADD UNIQUE KEY IF NOT EXISTS"): we only run the explicit
 * ALTER TABLE ... ADD UNIQUE KEY when the index is not already present, so
 * upgrades from pre-1.2.0 get the index without manual intervention.
 *
 * @since 2.1.0
 */
function inpipe_ensure_custom_key_index() {
	global $wpdb;
	$table = $wpdb->prefix . 'inpipe_utm_codes';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$index_exists = $wpdb->get_var(
		$wpdb->prepare(
			'SELECT COUNT(1) FROM INFORMATION_SCHEMA.STATISTICS WHERE table_schema = %s AND table_name = %s AND index_name = %s',
			DB_NAME,
			$table,
			'idx_custom_key_value'
		)
	);

	// A null result means the probe itself failed (not "0 indexes"); don't blindly
	// ALTER in that case, or we risk a "Duplicate key name" error if the index is
	// actually present. Only add when we positively confirmed it is absent.
	if ( null !== $index_exists && 0 === (int) $index_exists ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$added = $wpdb->query( "ALTER TABLE {$table} ADD UNIQUE KEY idx_custom_key_value (custom_key, coded_value)" );
		if ( false === $added ) {
			// debug log removed for production
		}
	}
}

/**
 * Check and run database upgrades if needed.
 *
 * @since 1.0.0
 */
function inpipe_maybe_upgrade_db() {
	// Bail early if version already matches — avoids DB query on every request.
	if ( get_option( 'inpipe_db_version', '0' ) === INPIPE_DB_VERSION ) {
		return true;
	}

	// Version mismatch — check if tables actually exist before upgrading.
	global $wpdb;
	$settings_table = $wpdb->prefix . 'inpipe_pluginsettings';
	/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching */
	$table_exists = $wpdb->get_var(
		$wpdb->prepare(
			'SHOW TABLES LIKE %s',
			$settings_table
		)
	);

	// Force version to '0' if settings table doesn't exist.
	$current_version = $table_exists ? get_option( 'inpipe_db_version', '0' ) : '0';

	// Log version comparison.
	// debug log removed for production

	// Force upgrade if tables don't exist or version mismatch.
	if ( ! $table_exists || INPIPE_DB_VERSION !== $current_version ) {
		// Log upgrade attempt.
		// debug log removed for production

		// Clean up previous installation artifacts.
		inpipe_cleanup_previous_install();

		// Run the upgrade function.
		$start_time     = microtime( true );
		$upgrade_result = inpipe_create_tables();
		$execution_time = round( microtime( true ) - $start_time, 2 );

		if ( $upgrade_result ) {
			// Log successful upgrade.
			// debug log removed for production

			// Update the database version.
			update_option( 'inpipe_db_version', INPIPE_DB_VERSION );

			return true;
		} else {
			// Log upgrade failure.
			// debug log removed for production

			return false;
		}
	} else {
		// Log no upgrade needed.
		// debug log removed for production

		return true;
	}
}


/**
 * Cleanup and drop all free version plugin tables during uninstall.
 *
 * @since 1.0.0
 */
function inpipe_cleanup_tables() {
	global $wpdb;

	// Complete list of all free version tables (base names only).
	$table_name_base = array(
		'inpipe_subscription_log',
		'inpipe_pluginsettings',
		'inpipe_utm_codes',
		'inpipe_utm_options',
		'inpipe_verification_data',
	);

	// debug log removed for production

	foreach ( $table_name_base as $table_base ) {
		$table_name = $wpdb->prefix . $table_base;

		// Validate the base table name using whitelist.
		if ( InPipe_DB_Helper::inpipe_is_table_allowed( $table_base ) ) {
			// $table_name is validated with whitelist and safe.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS {$table_name}" );

			// debug log removed for production
		}
	}

	// Clean up plugin-specific options.
	delete_option( 'inpipe_db_version' );
	delete_option( 'inpipe_installing_table' );
	delete_option( 'inpipe_install_error' );
	delete_option( 'inpipe_api_key' );

	// Remove transients and related options.
	$options_table = $wpdb->prefix . 'options';
	$like_pattern  = $wpdb->esc_like( 'inpipe' ) . '%';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Trusted table name; the user value is parameterized with %s.
			"DELETE FROM {$options_table} WHERE option_name LIKE %s",
			"%$like_pattern%"
		)
	);

	// debug log removed for production
}

// Register the upgrade check.
add_action( 'admin_init', 'inpipe_maybe_upgrade_db' );

// Schedule daily cleanup.
add_action( 'inpipe_daily_cleanup', 'inpipe_cleanup_subscription_logs' );
