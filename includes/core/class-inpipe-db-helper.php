<?php
/**
 * Database Helper Class.
 *
 * Helper class for safe and debug-aware database operations.
 * Provides WordPress-compliant methods for interacting with the database,
 * including insert, update, select, and structure analysis, with optional
 * debug logging via inpipe_debug_log().
 *
 * @package InPipe
 * @subpackage Core
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * InPipe Database Helper class.
 *
 * @since 1.0.0
 */
class InPipe_DB_Helper {

    /**
     * Whitelist of allowed tables (without prefix)
     * 
     * @since 1.0.0
     * @var array
     */
    public static $inpipe_allowed_tables = array(
        'inpipe_subscription_log',
        'inpipe_utm_codes', 
        'inpipe_pluginsettings',
        'inpipe_verification_data',
    );

    /**
     * Whitelist of allowed columns per table
     * 
     * @since 1.0.0
     * @var array
     */
    public static $inpipe_allowed_columns = array(
        'inpipe_subscription_log' => array(
            'id', 'subscription_type', 'payment_status', 'previous_status',
            'subscription_expiry', 'reason', 'webhook_id', 'created_at'
        ),
        
        'inpipe_utm_codes' => array(
            'id', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 
            'utm_content', 'utm_id', 'utm_custom1_key', 'utm_custom1_value',
            'utm_custom2_key', 'utm_custom2_value', 'utm_custom3_key', 
            'utm_custom3_value', 'full_url', 'coded_url', 'created_by', 'updated_by',
            'created_at', 'updated_at'
        ),
        
        'inpipe_pluginsettings' => array(
            'id', 'subscription_key', 'subscription_creation', 'subscription_expiry',
            'subscription_name', 'subscription_type', 'subscription_status', 
            'subscription_user', 'plugin_install', 'event_tracking_url',
            'last_valid_tracking_url_test', 'client_id', 'plan_type', 
            'utm_processing_enabled', 'payment_status', 'last_payment_date',
            'next_payment_date', 'billing_address', 'contact_email', 
            'last_activity', 'api_key', 'event_categories', 'user_role',
            'webhook_secret_unhashed', 'webhook_secret_hashed', 'data_access_key',
            'trial_expiry_date',
            'last_login_date', 'last_verification', 'next_verification',
            'verification_failures', 'plugin_version', 'created_at', 'updated_at'
        ),
        
        'inpipe_verification_data' => array(
            'id', 'code', 'status', 'last_check', 'attempts', 'verify_date',
            'site_url', 'created_at', 'updated_at'
        ),
    );

    /**
     * Validate table name against whitelist
     *
     * @since 1.0.0
     * @param string $table_name Table name without prefix.
     * @return bool True if valid, false otherwise.
     */
    public static function inpipe_is_table_allowed( $table_name ) {
        return in_array( $table_name, self::$inpipe_allowed_tables, true );
    }

    /**
     * Validate column name against whitelist for specific table
     *
     * @since 1.0.0
     * @param string $table_name Table name without prefix.
     * @param string $column_name Column name to validate.
     * @return bool True if valid, false otherwise.
     */
    public static function inpipe_is_column_allowed( $table_name, $column_name ) {
        if ( ! isset( self::$inpipe_allowed_columns[ $table_name ] ) ) {
            return false;
        }
        return in_array( $column_name, self::$inpipe_allowed_columns[ $table_name ], true );
    }
    
    /**
     * Get the last SQL query executed by WordPress.
     *
     * Retrieves the last query executed through the WordPress database
     * abstraction layer for debugging purposes.
     * 
     * @since 1.0.0
     * @return string The last SQL query executed.
     */
    private static function inpipe_get_last_query() {
        global $wpdb;
        return $wpdb->last_query;
    }
    
    /**
     * Get the last SQL error from WordPress.
     *
     * Retrieves any error message from the last database operation
     * executed through the WordPress database abstraction layer.
     * 
     * @since 1.0.0
     * @return string The last SQL error message, empty string if no error.
     */
    private static function inpipe_get_last_error() {
        global $wpdb;
        return $wpdb->last_error;
    }
    
    /**
     * Check if a database table exists.
     *
     * Securely checks if a specified table exists in the WordPress database
     * using proper sanitization and prepared statements. Table name is 
     * validated to prevent SQL injection attempts.
     * 
     * @since 1.0.0
     * @param string $table_name The table name without the WordPress prefix.
     * @return bool True if the table exists, false otherwise.
     */
    public static function table_exists( $table_name ) {
        global $wpdb;
        
        // debug log removed for production

        // Sanitize table name to prevent SQL injection.
        $sanitized_table = sanitize_key( $table_name );
        if ( empty( $sanitized_table ) || $sanitized_table !== $table_name ) {
            // debug log removed for production
            return false;
        }

        // Ensure we're using the WordPress table prefix.
        $table_with_prefix = $wpdb->prefix . $sanitized_table;
        
        // Use $wpdb->get_var with prepared statement.
        $result = $wpdb->get_var(
            $wpdb->prepare(
                'SHOW TABLES LIKE %s',
                $table_with_prefix
            )
        );

        // debug log removed for production

        return ! empty( $result );
    }

    /**
     * Clean up old database records based on timestamp.
     *
     * Removes records older than the specified number of hours from a table
     * using a timestamp column. Includes proper sanitization and validation
     * of table and column names to prevent SQL injection.
     *
     * @since 1.0.0
     * @param string $table_name The table name without the WordPress prefix.
     * @param string $timestamp_column The column containing the timestamp values.
     * @param int    $hours The number of hours to keep records for. Default 48.
     * @return int|false The number of rows deleted, or false on error.
     */
    public static function cleanup_old_records( $table_name, $timestamp_column, $hours = 48 ) {
        global $wpdb;
    
        $hours = absint( $hours );
    
        // debug log removed for production
    
        // Validate table name against whitelist
        if ( ! self::inpipe_is_table_allowed( $table_name ) ) {
            // debug log removed for production
            return false;
        }
    
        // Validate column name against whitelist
        if ( ! self::inpipe_is_column_allowed( $table_name, $timestamp_column ) ) {
            // debug log removed for production
            return false;
        }
    
        if ( ! self::table_exists( $table_name ) ) {
            // debug log removed for production
            return false;
        }
    
        $cutoff_time      = time() - ( $hours * 3600 );
        $formatted_cutoff = gmdate( 'Y-m-d H:i:s', $cutoff_time );
    
        // debug log removed for production
    
        // Table and column names are now validated via whitelist - safe to use
        $table_with_prefix = $wpdb->prefix . $table_name;
    
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table and column names validated via whitelist.
        $result = $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$table_with_prefix} WHERE {$timestamp_column} < %d",
                $cutoff_time
            )
        );
    
        // debug log removed for production
    
        return $result;
    }

    /**
     * Insert data into a database table.
     *
     * Securely inserts data into the specified table using WordPress
     * database methods. Validates table existence and uses proper
     * sanitization to prevent SQL injection.
     *
     * @since 1.0.0
     * @param string     $table_name The table name without the WordPress prefix.
     * @param array      $data Associative array of column names and values to insert.
     * @param array|null $format Optional array of format specifiers (%s, %d, %f).
     * @return int|false The inserted record ID, or false on error.
     */
    public static function insert_data( $table_name, $data, $format = null ) {
        global $wpdb;

        // debug log removed for production

        // Check if table exists first.
        if ( ! self::table_exists( $table_name ) ) {
            // debug log removed for production
            return false;
        }
        $table_with_prefix = $wpdb->prefix . $table_name;
        
        $result = $wpdb->insert(
            $table_with_prefix,
            $data,
            $format
        );

        // This must be outside debug block because we need it for the return value.
        $insert_id = $wpdb->insert_id;

        // debug log removed for production

        return $result ? $insert_id : false;
    }

    /**
     * Update data in a database table.
     *
     * Securely updates existing records in the specified table using WordPress
     * database methods. Validates table existence and uses proper sanitization
     * and prepared statements to prevent SQL injection.
     *
     * @since 1.0.0
     * @param string     $table_name The table name without the WordPress prefix.
     * @param array      $data Associative array of column names and values to update.
     * @param array      $where Associative array of column names and values for WHERE clause.
     * @param array|null $format Optional array of format specifiers for data values.
     * @param array|null $where_format Optional array of format specifiers for WHERE values.
     * @return int|false The number of rows updated, or false on error.
     */
    public static function update_data( $table_name, $data, $where, $format = null, $where_format = null ) {
        global $wpdb;

        // debug log removed for production

        // Check if table exists first.
        if ( ! self::table_exists( $table_name ) ) {
            // debug log removed for production
            return false;
        }
        $table_with_prefix = $wpdb->prefix . $table_name;
        
        $result = $wpdb->update(
            $table_with_prefix,
            $data,
            $where,
            $format,
            $where_format
        );

        // debug log removed for production

        return $result;
    }

    /**
     * Analyze and return database table structure information.
     *
     * Provides detailed debugging information about a table's structure including
     * columns, indexes, and status. Uses secure query methods and validates
     * table names to prevent SQL injection attempts.
     *
     * @since 1.0.0
     * @param string $table_name The table name without the WordPress prefix.
     * @return array|null Table structure information array, or null if table doesn't exist.
     */
    public static function debug_table_structure( $table_name ) {
        global $wpdb;

        // debug log removed for production

        if ( ! self::table_exists( $table_name ) ) {
            // debug log removed for production
            return null;
        }

        // Sanitize and validate table name.
        $sanitized_table = sanitize_key( $table_name );
        $table_with_prefix = $wpdb->prefix . $sanitized_table;

        // Security: Validate against expected table format.
        if ( $sanitized_table !== $table_name || empty( $sanitized_table ) ) {
            // debug log removed for production
            return null;
        }

        // Get column, index and table info with proper WordPress compliance.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is sanitized and validated above
        $columns = $wpdb->get_results( "DESCRIBE {$table_with_prefix}" );
        
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is sanitized and validated above
        $indexes = $wpdb->get_results( "SHOW INDEX FROM {$table_with_prefix}" );
        
        // This can use prepare since it's a LIKE comparison with user data.
        $status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $table_with_prefix ) );

        // Handle potential database errors.
        if ( $wpdb->last_error ) {
            // debug log removed for production
            return null;
        }

        // debug log removed for production
    }

    /**
     * Log database operations with performance metrics for debugging.
     *
     * Records database operation details and performance data when debugging
     * is enabled. Used internally for monitoring database performance and
     * troubleshooting query issues.
     *
     * @since 1.0.0
     * @param string $operation The database operation being performed.
     * @param array  $data Additional contextual data about the operation.
     * @return void
     */
    public static function debug_operation( $operation, $data = array() ) {
        // debug log removed for production
    }

    /**
     * Sanitize SQL ORDER BY clauses using whitelist validation.
     *
     * Validates ORDER BY clauses against a predefined whitelist of safe
     * column and direction combinations to prevent SQL injection through
     * dynamic ordering parameters.
     * 
     * @since 1.0.0
     * @param string $orderby The ORDER BY clause to validate and sanitize.
     * @return string|false Sanitized ORDER BY clause, or false if invalid.
     */
    private static function sanitize_sql_orderby( $orderby ) {
        if ( empty( $orderby ) ) {
            return false;
        }
        
        // Whitelist of allowed ORDER BY clauses for security
        $allowed_orderby = array(
            'created_at DESC',
            'created_at ASC', 
            'id DESC',
            'id ASC',
            'updated_at DESC',
            'updated_at ASC',
            'utm_source ASC',
            'utm_source DESC',
            'utm_medium ASC', 
            'utm_medium DESC',
            'utm_campaign ASC',
            'utm_campaign DESC',
        );
        
        return in_array( $orderby, $allowed_orderby, true ) ? $orderby : false;
    }

    /**
     * Convert value to non-negative integer.
     *
     * Ensures a value is converted to a positive integer, useful for
     * database limits, offsets, and ID values that must be non-negative.
     * 
     * @since 1.0.0
     * @param mixed $value The value to convert to an absolute integer.
     * @return int Non-negative integer value.
     */
    private static function absint( $value ) {
        return abs( intval( $value ) );
    }

    /**
     * Get the maximum number of UTM records that can be retrieved.
     *
     * Determines the maximum limit based on whether premium features are active.
     * Free version is limited to 100 records with no extensibility.
     * Premium version defaults to 250 records and allows developers to extend
     * the limit via the 'inpipe_utm_records_max_limit' filter hook.
     *
     * @since 1.0.0
     * @return int Maximum number of records allowed
     */
    private static function get_max_limit() {
        // Use the proper singleton instance for premium detection
        $premium_loader = InPipe_Premium_Loader::get_instance();
        
        if ( InPipe_Status_Manager::inpipe_is_premium_active() ) {
            // Premium: default 250, extensible via filter
            return apply_filters( 'inpipe_utm_records_max_limit', 250 );
        }
        
        // Free: hardcoded 100, no extensibility
        return 100;
    }

    /**
     * Retrieve UTM tracking records with secure pagination and filtering.
     *
     * Fetches UTM records from the database using whitelisted table and column validation,
     * secure pagination, and premium-aware limits. Includes validation of all parameters 
     * to prevent SQL injection and enforces version-appropriate limits for performance.
     * 
     * @since 1.0.0
     * @param array $args {
     *     Optional query arguments.
     *     
     *     @type string $orderby Column to order by. Must be in whitelist. Default 'created_at'.
     *     @type string $order   Sort direction: 'ASC' or 'DESC'. Default 'DESC'.
     *     @type int    $limit   Maximum records to return. Uses premium-aware limits. Default uses max limit.
     *     @type int    $offset  Number of records to skip for pagination. Default 0.
     * }
     * @return object[] Array of UTM record objects, empty array if none found.
     */
    public static function get_utm_records( $args = array() ) {
        global $wpdb;
        
        $table_name = 'inpipe_utm_codes'; // Table name without prefix
        
        // Validate table exists and is allowed
        if ( ! self::inpipe_is_table_allowed( $table_name ) ) {
            // debug log removed for production
            return array();
        }
        
        if ( ! self::table_exists( $table_name ) ) {
            // debug log removed for production
            return array();
        }
        
        // Get allowed columns for this table from the whitelist
        $allowed_columns = isset( self::$inpipe_allowed_columns[ $table_name ] ) 
            ? self::$inpipe_allowed_columns[ $table_name ] 
            : array();
        
        $allowed_orders = array( 'ASC', 'DESC' );
        
        $defaults = array(
            'orderby' => 'created_at',
            'order'   => 'DESC', 
            'limit'   => self::get_max_limit(), // Use premium-aware default
            'offset'  => 0,
        );
        
        $args = wp_parse_args( $args, $defaults );

        // debug log removed for production

        // Validate orderby column against table's whitelist
        $orderby_col = 'created_at'; // Default fallback
        if ( ! empty( $args['orderby'] ) && self::inpipe_is_column_allowed( $table_name, $args['orderby'] ) ) {
            $orderby_col = $args['orderby'];
        }
        // debug log removed for production

        // Validate order direction
        $order_dir = in_array( strtoupper( $args['order'] ), $allowed_orders, true ) 
            ? strtoupper( $args['order'] ) 
            : 'DESC';

        // Validate and enforce limits using premium-aware maximum
        $limit = min( absint( $args['limit'] ), self::get_max_limit() );
        $offset = absint( $args['offset'] );

        // debug log removed for production

        // Build table name with prefix - table name is validated via whitelist
        $table_with_prefix = $wpdb->prefix . $table_name;

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table and column names are validated against a whitelist.
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT * FROM {$table_with_prefix}
                ORDER BY {$orderby_col} {$order_dir}
                LIMIT %d OFFSET %d
                ",
                $limit,
                $offset
            ),
            OBJECT
        );

        // debug log removed for production

        return $results ?: array();
    }

    /**
     * Retrieve a single UTM record by its database ID.
     *
     * Fetches a specific UTM tracking record using its unique database
     * identifier. Uses prepared statements for security.
     * 
     * @since 1.0.0
     * @param int $id The UTM record database ID.
     * @return object|null UTM record object if found, null otherwise.
     */
    public static function get_utm_record_by_id( $id ) {
        global $wpdb;
    
        $table_name = $wpdb->prefix . 'inpipe_utm_codes';
        $id         = self::absint( $id );
    
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is safe and hardcoded
        $result = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table_name} WHERE id = %d",
                $id
            ),
            OBJECT
        );
    
        return $result;
    }

    /**
     * Insert a new UTM tracking record into the database.
     *
     * Creates a new UTM record using the secure insert_data method.
     * Validates data format and table existence before insertion.
     * 
     * @since 1.0.0
     * @param array $data Associative array of UTM record data to insert.
     * @return int|false The ID of the inserted record, or false on failure.
     */
    public static function insert_utm_record( $data ) {
        return self::insert_data( 'inpipe_utm_codes', $data );
    }

    /**
     * Delete a UTM tracking record from the database.
     *
     * Removes a specific UTM record using its database ID. Uses WordPress
     * delete method with proper type casting for security.
     * 
     * @since 1.0.0
     * @param int $id The UTM record database ID to delete.
     * @return bool True if deletion was successful, false otherwise.
     */
    public static function delete_utm_record( $id ) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'inpipe_utm_codes';
        $id = self::absint( $id );
        
        $result = $wpdb->delete( $table_name, array( 'id' => $id ), array( '%d' ) );
        
        return $result !== false;
    }

    /**
     * Clean up old UTM tracking records based on age.
     *
     * Removes UTM records older than the specified number of hours using
     * the secure cleanup_old_records method. Helps maintain database
     * performance by removing stale tracking data.
     * 
     * @since 1.0.0
     * @param int $hours Number of hours to retain records. Default 48.
     * @return int|false Number of records deleted, or false on failure.
     */
    public static function clean_old_utm_records( $hours = 48 ) {
        return self::cleanup_old_records( 'inpipe_utm_codes', 'created_at', $hours );
    }
}
