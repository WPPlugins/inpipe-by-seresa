<?php
/**
 * InPipe Logger - Free Version.
 *
 * @package InPipe
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * InPipe_Logger class.
 */
class InPipe_Logger {
	/**
	 * @var string Log table name
	 */
	protected $table_name;

	/**
	 * @var int Fixed retention period in days
	 */
	protected const RETENTION_DAYS = 30;

	/**
	 * @var string Cache group for WordPress object cache
	 */
	protected $cache_group = 'inpipe_logs';

	/**
	 * Constructor
	 */
	public function __construct() {
		global $wpdb;
		$this->table_name = $wpdb->prefix . 'inpipe_logs';

		// Ensure WordPress is loaded.
		if ( ! did_action( 'plugins_loaded' ) ) {
			add_action( 'plugins_loaded', array( $this, 'initialize' ) );
		} else {
			$this->initialize();
		}
	}

	/**
	* @since 1.0.0
	 * Initialize logger
	 */
	public function initialize() {
		// Free version only needs minimal initialization.
		// Premium version will override this method to add database functionality.
	}

	/**
	 * Check if debugging is enabled
	 * @since 1.0.0
	 * @return bool Whether debugging is enabled.
	 */
	protected function is_debug_enabled() {
		return defined( 'WP_DEBUG' ) && WP_DEBUG;
	}

	/**
	 * Log debug message if debugging is enabled
	 * @since 1.0.0
	 * @param string $message The message to log.
	 * @param mixed  $extra Optional extra information.
	 * @return void.
	 */
	protected function debug_log( $message, $extra = null ) {
		if ( ! $this->is_debug_enabled() ) {
			return;
		}

		$log_message = 'InPipe Logger: ' . $message;

		if ( null !== $extra ) {
			if ( is_string( $extra ) ) {
				$log_message .= ' - ' . $extra;
			} else {
				$log_message .= ' - ' . wp_json_encode( $extra );
			}
		}

		// debug log removed for production
	}

	/**
	 * Ensure log table exists with caching - stub for free version
	 * @since 1.0.0
	 * Premium version will override this with actual implementation
	 */
	protected function ensure_table_exists() {
		// Free version doesn't use database tables.
		return false;
	}

	/**
	 * Create log table - stub for free version
	 * @since 1.0.0
	 * This will be fully implemented in premium version
	 */
	public static function create_table() {
		// Nothing to do in free version.
		return false;
	}

	/**
	 * Log message with fallback handling for free version
	 * @since 1.0.0
	 */
	public function log( $level, $source, $message, $context = array() ) {
		try {
			// Validate inputs.
			if ( ! $this->validate_log_data( $level, $source, $message ) ) {
				return false;
			}

			// In free version, always use fallback log.
			return $this->fallback_log(
				array(
					'level'     => $level,
					'source'    => $source,
					'message'   => $message,
					'context'   => $context,
					'timestamp' => current_time( 'mysql', true ),
				)
			);

		} catch ( Exception $e ) {
			// debug log removed for production
			return $this->fallback_log(
				array(
					'level'   => 'error',
					'source'  => 'logger_exception',
					'message' => $e->getMessage(),
					'context' => array(
						'original_level'  => $level,
						'original_source' => $source,
					),
				)
			);
		}
	}

	/**
	 * Sanitize and truncate log message
	 * @since 1.0.0
	 */
	protected function sanitize_message( $message, $max_length = 1000 ) {
		// Truncate very long messages.
		$message = sanitize_text_field( $message );
		return strlen( $message ) > $max_length
			? substr( $message, 0, $max_length ) . '... [truncated]'
			: $message;
	}

	/**
	 * Limit context size to prevent memory bloat
	 * @since 1.0.0
	 */
	protected function limit_context_size( $context, $max_depth = 3, $max_size = 1024 ) {
		if ( ! is_array( $context ) ) {
			return array();
		}

		$limited_context = array();
		$current_size    = 0;

		foreach ( $context as $key => $value ) {
			// Stop if we've reached max size.
			if ( $current_size >= $max_size ) {
				break;
			}

			// Sanitize key.
			$sanitized_key = sanitize_text_field( $key );

			// Handle nested arrays.
			if ( is_array( $value ) && $max_depth > 0 ) {
				$value = $this->limit_context_size(
					$value,
					$max_depth - 1,
					$max_size - $current_size
				);
			}

			// Sanitize and truncate string values.
			if ( is_string( $value ) ) {
				$value = sanitize_text_field( substr( $value, 0, 500 ) );
			}

			$limited_context[ $sanitized_key ] = $value;
			$current_size                     += strlen( wp_json_encode( $value ) );
		}

		return $limited_context;
	}

	/**
	 * Fallback logging method - main logging method for free version
	 * @since 1.0.0
	 */
	protected function fallback_log( $log_data ) {
		$log_entry = sprintf(
			"[%s] Level: %s, Source: %s, Message: %s, Context: %s\n",
			$log_data['timestamp'] ?? current_time( 'mysql' ),
			$log_data['level'] ?? 'unknown',
			$log_data['source'] ?? 'system',
			$log_data['message'] ?? 'No message',
			! empty( $log_data['context'] ) ? wp_json_encode( $log_data['context'] ) : 'N/A'
		);

		// Only log to PHP error log if debugging is enabled.
		// debug log removed for production

		// Write to debug.log if WP_DEBUG_LOG is enabled
		// debug log removed for production

		return true;
	}

	/**
	 * Validate log data
	 * @since 1.0.0
	 */
	protected function validate_log_data( $level, $source, $message ) {
		$valid_levels = array( 'emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug' );

		// Trim and validate inputs.
		$level   = trim( strtolower( $level ) );
		$source  = trim( $source );
		$message = trim( $message );

		// Check level with strict comparison.
		if ( ! in_array( $level, $valid_levels, true ) ) {
			$this->debug_log( 'Invalid log level', $level );
			return false;
		}

		// Check for empty source or message.
		if ( empty( $source ) || empty( $message ) ) {
			$this->debug_log( 'Log source or message cannot be empty' );
			return false;
		}

		// Truncate long source.
		if ( strlen( $source ) > 50 ) {
			$source = substr( $source, 0, 50 );
		}

		return true;
	}

	/**
	 * Clean up old logs - stub for free version
	 * Premium version will override this with database cleanup
	 * @since 1.0.0
	 */
	protected function clean_logs() {
		// Nothing to clean in free version.
		return false;
	}

	/**
	 * Schedule log cleanup - stub for free version
	 * Premium version will implement this
	 * @since 1.0.0
	 */
	public static function schedule_cleanup() {
		// Nothing to schedule in free version.
	}

	/**
	 * Unschedule cleanup - stub for free version
	 * Premium version will implement this
	 * @since 1.0.0
	 */
	public static function unschedule_cleanup() {
		// Nothing to unschedule in free version.
	}

	/**
	 * Cleanup handler - stub for free version
	 * Premium version will implement this
	 * @since 1.0.0
	 */
	public static function cleanup_handler() {
		// Nothing to clean in free version.
	}

	/**
	 * Retrieve logs with caching and pagination - stub for free version
	 * Premium version will override this with database implementation
	 * @since 1.0.0
	 */
	public function get_logs() {
		// Free version doesn't store logs persistently.
		return array(
			'logs'  => array(),
			'total' => 0,
			'pages' => 0,
		);
	}
}

/**
 * Log debug messages in development only.
 *
 * @since 1.0.0
 * @param string $message The message to log.
 * @param mixed  $data    Optional. Additional data to log.
 * @return void
 */
function inpipe_debug_log( $message, $data = null ) {
    // debug log removed for production
	
	// Production: no-op function for development compatibility
    return;
}
