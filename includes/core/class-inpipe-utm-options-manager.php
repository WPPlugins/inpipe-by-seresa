<?php
/**
 * InPIPE UTM Options Manager
 *
 * Manages custom UTM dropdown options with WordPress object caching.
 * Provides CRUD operations for user-defined UTM parameter values
 * with automatic cache invalidation.
 *
 * @package InPipe
 * @subpackage Core
 * @since 1.1.1
 * @author Seresa
 * @license GPL-2.0+
 * @link https://seresa.io
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class InPipe_UTM_Options_Manager
 *
 * Handles storage, retrieval, and caching of custom UTM dropdown options.
 * Implements WordPress object caching with 24-hour TTL and automatic
 * invalidation on write operations.
 *
 * @since 1.1.1
 */
class InPipe_UTM_Options_Manager {

	/**
	 * Table name (without prefix)
	 *
	 * @since 1.1.1
	 * @var string
	 */
	const TABLE_NAME = 'inpipe_utm_options';

	/**
	 * Cache key for custom options
	 *
	 * @since 1.1.1
	 * @var string
	 */
	const CACHE_KEY = 'inpipe_utm_custom_options';

	/**
	 * Cache group
	 *
	 * @since 1.1.1
	 * @var string
	 */
	const CACHE_GROUP = 'inpipe_utm';

	/**
	 * Cache duration (24 hours in seconds)
	 *
	 * @since 1.1.1
	 * @var int
	 */
	const CACHE_DURATION = 86400;

	/**
	 * Default UTM options (seeded into DB on install)
	 *
	 * These values are seeded into the database on first install.
	 * Users can delete any option including defaults.
	 *
	 * @since 1.1.1
	 * @var array
	 */
	private static $default_options = array(
		'source'   => array( 'google', 'facebook', 'twitter', 'linkedin', 'email', 'newsletter', 'direct', 'referral' ),
		'medium'   => array( 'cpc', 'display', 'social', 'email', 'affiliate', 'referral', 'banner', 'newsletter' ),
		'campaign' => array( 'summer_sale', 'product_launch', 'brand_awareness', 'retargeting', 'newsletter', 'webinar' ),
		'term'     => array( 'marketing', 'sales', 'product', 'brand', 'service' ),
		'content'  => array( 'textlink', 'image', 'banner', 'sidebar', 'popup' ),
		'id'       => array( 'campaign001', 'promo002', 'summer2025', 'winter2025' ),
	);

	/**
	 * Allowed field names
	 *
	 * @since 1.1.1
	 * @var array
	 */
	private static $allowed_fields = array( 'source', 'medium', 'campaign', 'term', 'content', 'id' );

	/**
	 * Get all UTM options from cache or database
	 *
	 * Returns cached data if available, otherwise queries database,
	 * caches result, and returns. Cache duration is 24 hours.
	 * All options (default and user-added) are stored in the database.
	 *
	 * @since 1.1.1
	 * @return array UTM options grouped by field name
	 */
	public static function get_options() {
		// Try cache first
		$cached = wp_cache_get( self::CACHE_KEY, self::CACHE_GROUP );

		if ( false !== $cached ) {
			// debug log removed for production

			return $cached;
		}

		// Cache miss - fetch from database
		// debug log removed for production

		global $wpdb;
		$table_name = $wpdb->prefix . self::TABLE_NAME;

		// Initialize empty structure
		$options = array(
			'source'   => array(),
			'medium'   => array(),
			'campaign' => array(),
			'term'     => array(),
			'content'  => array(),
			'id'       => array(),
		);

		// Check if table exists
		$table_exists = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name )
		);

		if ( ! $table_exists ) {
			// debug log removed for production

			// Cache empty result to avoid repeated table checks
			wp_cache_set( self::CACHE_KEY, $options, self::CACHE_GROUP, self::CACHE_DURATION );

			return $options;
		}

		// Fetch all options from database (defaults + user-added)
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Caching handled manually for 24hr TTL
		$results = $wpdb->get_results(
			"SELECT field_name, option_value
			 FROM {$table_name}
			 ORDER BY is_default DESC, option_value ASC",
			ARRAY_A
		);

		// Group by field name
		if ( $results ) {
			foreach ( $results as $row ) {
				$field = sanitize_text_field( $row['field_name'] );
				$value = sanitize_text_field( $row['option_value'] );

				if ( isset( $options[ $field ] ) ) {
					$options[ $field ][] = $value;
				}
			}
		}

		// Store in cache for 24 hours
		wp_cache_set( self::CACHE_KEY, $options, self::CACHE_GROUP, self::CACHE_DURATION );

		// debug log removed for production

		return $options;
	}

	/**
	 * Add option and invalidate cache
	 *
	 * Inserts a new option into the database and invalidates
	 * the cache. The next request will rebuild the cache automatically.
	 *
	 * @since 1.1.1
	 * @param string $field Field name (source, medium, campaign, term, content, id).
	 * @param string $value Value to add.
	 * @return bool|WP_Error True on success, WP_Error on failure
	 */
	public static function add_option( $field, $value ) {
		global $wpdb;
		$table_name = $wpdb->prefix . self::TABLE_NAME;

		// Validate field name
		if ( ! in_array( $field, self::$allowed_fields, true ) ) {
			return new WP_Error( 'invalid_field', __( 'Invalid field name', 'inpipe-by-seresa' ) );
		}

		// Sanitize value
		$value = sanitize_text_field( $value );
		if ( empty( $value ) ) {
			return new WP_Error( 'empty_value', __( 'Value cannot be empty', 'inpipe-by-seresa' ) );
		}

		// Insert (UNIQUE constraint will prevent duplicates)
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table with specific caching strategy
		$result = $wpdb->insert(
			$table_name,
			array(
				'field_name'   => $field,
				'option_value' => $value,
				'is_default'   => 0,
			),
			array( '%s', '%s', '%d' )
		);

		if ( false === $result ) {
			// Check if duplicate entry error
			if ( strpos( $wpdb->last_error, 'Duplicate entry' ) !== false ) {
				self::clear_cache();
				return true;
			}
			return new WP_Error( 'db_error', __( 'Database error: ', 'inpipe-by-seresa' ) . $wpdb->last_error );
		}

		// Invalidate cache
		self::clear_cache();

		// debug log removed for production

		return true;
	}

	/**
	 * Delete option and invalidate cache
	 *
	 * Removes an option from the database and invalidates cache.
	 * Any option can be deleted (including seeded defaults).
	 *
	 * @since 1.1.1
	 * @param string $field Field name (source, medium, campaign, term, content, id).
	 * @param string $value Value to delete.
	 * @return bool|WP_Error True on success, WP_Error on failure
	 */
	public static function delete_option( $field, $value ) {
		global $wpdb;
		$table_name = $wpdb->prefix . self::TABLE_NAME;

		// Validate field name
		if ( ! in_array( $field, self::$allowed_fields, true ) ) {
			return new WP_Error( 'invalid_field', __( 'Invalid field name', 'inpipe-by-seresa' ) );
		}

		// Delete from database (any option — defaults or user-added)
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table with specific caching strategy
		$result = $wpdb->delete(
			$table_name,
			array(
				'field_name'   => $field,
				'option_value' => sanitize_text_field( $value ),
			),
			array( '%s', '%s' )
		);

		if ( false === $result ) {
			return new WP_Error( 'db_error', __( 'Database error: ', 'inpipe-by-seresa' ) . $wpdb->last_error );
		}

		// Invalidate cache
		self::clear_cache();

		// debug log removed for production

		return true;
	}

	/**
	 * Clear the cache
	 *
	 * @since 1.1.1
	 * @return bool True if cache was deleted, false otherwise
	 */
	public static function clear_cache() {
		return wp_cache_delete( self::CACHE_KEY, self::CACHE_GROUP );
	}

	/**
	 * Seed default options into database
	 *
	 * Populates the database with default options on first install.
	 * Uses INSERT IGNORE to avoid duplicates on re-activation.
	 *
	 * @since 1.1.1
	 * @return bool True on success
	 */
	public static function seed_defaults() {
		global $wpdb;
		$table_name = $wpdb->prefix . self::TABLE_NAME;

		foreach ( self::$default_options as $field => $values ) {
			foreach ( $values as $value ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Seeding default data
				$wpdb->query(
					$wpdb->prepare(
						"INSERT IGNORE INTO {$table_name} (field_name, option_value, is_default) VALUES (%s, %s, %d)",
						$field,
						$value,
						1
					)
				);
			}
		}

		// Clear cache after seeding
		self::clear_cache();

		// debug log removed for production

		return true;
	}

	/**
	 * Get default options
	 *
	 * @since 1.1.1
	 * @return array Default UTM options
	 */
	public static function get_default_options() {
		return self::$default_options;
	}
}
