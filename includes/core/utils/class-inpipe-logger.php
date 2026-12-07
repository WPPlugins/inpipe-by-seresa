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
 *
 * File-based audit logger for the free plugin. Mirrors the premium webhook
 * logger: production-safe, disabled by default, and activated by a trigger file
 * on the server filesystem (no WP_DEBUG required). Daily log files with
 * automatic retention cleanup via WP-Cron.
 *
 * Keeps the original {@see InPipe_Logger::log()} signature so existing call
 * sites (REST endpoints, settings, error handlers) write to the file
 * automatically once logging is enabled.
 */
class InPipe_Logger {
	/**
	 * @var string Log table name
	 */
	protected $table_name;

	/**
	 * @var int Fixed retention period in days
	 */
	protected const RETENTION_DAYS = 21;

	/**
	 * @var string Log directory name under uploads.
	 */
	protected const LOG_DIR_NAME = 'inpipe-logs';

	/**
	 * @var string Trigger file that enables logging when present.
	 */
	protected const TRIGGER_FILE = 'enable-logging.txt';

	/**
	 * @var string WP-Cron hook for daily retention cleanup.
	 */
	public const CLEANUP_HOOK = 'inpipe_log_cleanup';

	/**
	 * @var int Max length of a single written line.
	 */
	protected const MAX_LINE_LENGTH = 2048;

	/**
	 * @var int Max size of a daily log file before writes stop (5 MB).
	 */
	protected const MAX_FILE_SIZE = 5242880;

	/**
	 * @var int Max size of wp-content/logs/debug.log before rotation (5 MB).
	 */
	protected const MAX_DEBUG_LOG_SIZE = 5242880;

	/**
	 * @var int Number of rotated debug log files to keep (.1, .2).
	 */
	protected const MAX_DEBUG_LOG_FILES = 2;

	/**
	 * @var bool|null Static cache for the trigger-file check.
	 */
	protected static $enabled = null;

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
	 * Check if logging is enabled (trigger file exists).
	 * Result is static-cached for the duration of the request.
	 *
	 * @since 1.1.3
	 * @return bool
	 */
	public static function is_enabled() {
		if ( null !== self::$enabled ) {
			return self::$enabled;
		}

		if ( ! function_exists( 'wp_upload_dir' ) ) {
			self::$enabled = false;
			return false;
		}

		$upload_dir    = wp_upload_dir();
		$trigger       = $upload_dir['basedir'] . '/' . self::LOG_DIR_NAME . '/' . self::TRIGGER_FILE;
		self::$enabled = file_exists( $trigger );

		return self::$enabled;
	}

	/**
	 * Get the log directory path.
	 * Creates directory + .htaccess + index.php if missing.
	 *
	 * @since 1.1.3
	 * @return string Directory path with trailing slash, or empty string on failure.
	 */
	public static function get_log_dir() {
		$upload_dir = wp_upload_dir();
		$log_dir    = $upload_dir['basedir'] . '/' . self::LOG_DIR_NAME . '/';

		if ( ! is_dir( $log_dir ) ) {
			if ( ! wp_mkdir_p( $log_dir ) ) {
				return '';
			}
		}

		// Ensure protection files exist (directory may have been created manually).
		if ( ! file_exists( $log_dir . '.htaccess' ) ) {
			file_put_contents( $log_dir . '.htaccess', 'Deny from all' . PHP_EOL );
		}
		if ( ! file_exists( $log_dir . 'index.php' ) ) {
			file_put_contents( $log_dir . 'index.php', '<?php // Silence is golden.' . PHP_EOL );
		}

		return $log_dir;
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
	 *
	 * Writes a tab-separated line to the daily file in uploads/inpipe-logs/ when
	 * logging is enabled (trigger file present). Also mirrors to the PHP error
	 * log / debug.log when WP_DEBUG is on, for developers.
	 *
	 * @since 1.0.0
	 * @since 1.1.3 Production file logging gated by trigger file.
	 */
	protected function fallback_log( $log_data ) {
		// Production-safe file logging (independent of WP_DEBUG).
		$this->file_log( $log_data );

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

		// Write to debug.log if WP_DEBUG_LOG is enabled, with size-capped rotation.
		// debug log removed for production

		return true;
	}

	/**
	 * Append one tab-separated line to today's log file.
	 *
	 * No-op unless the trigger file is present. Format:
	 * {ISO-8601 UTC}\t{LEVEL}\t{source}\t{message}\t{context-json}
	 *
	 * @since 1.1.3
	 * @param array $log_data Keys: level, source, message, context.
	 * @return void
	 */
	protected function file_log( $log_data ) {
		if ( ! self::is_enabled() ) {
			return;
		}

		$log_dir = self::get_log_dir();
		if ( '' === $log_dir ) {
			return;
		}

		$log_file = $log_dir . 'inpipe-' . gmdate( 'Y-m-d' ) . '.log';

		// Skip if the daily file already hit the size cap.
		if ( file_exists( $log_file ) && filesize( $log_file ) >= self::MAX_FILE_SIZE ) {
			return;
		}

		$level   = strtoupper( sanitize_text_field( (string) ( $log_data['level'] ?? 'info' ) ) );
		$source  = sanitize_text_field( (string) ( $log_data['source'] ?? 'system' ) );
		$message = sanitize_text_field( (string) ( $log_data['message'] ?? '' ) );
		$context = ! empty( $log_data['context'] ) ? wp_json_encode( $log_data['context'] ) : '';

		$line = implode(
			"\t",
			array(
				gmdate( 'c' ),
				$level,
				$source,
				$message,
				(string) $context,
			)
		);

		$line = mb_substr( $line, 0, self::MAX_LINE_LENGTH );

		file_put_contents( $log_file, $line . PHP_EOL, FILE_APPEND | LOCK_EX );
	}

	/**
	 * Rotate a debug log file when it exceeds MAX_DEBUG_LOG_SIZE.
	 *
	 * Shifts existing rotated files (.1 → .2, etc.), deletes the oldest
	 * beyond MAX_DEBUG_LOG_FILES, and renames the current file to .1.
	 *
	 * @since 1.1.4
	 * @param string $log_path Absolute path to the log file.
	 * @return bool True if the file was rotated (or is gone), false if rotation failed.
	 */
	public static function maybe_rotate_debug_log( $log_path ) {
		if ( ! file_exists( $log_path ) ) {
			return true;
		}

		clearstatcache( true, $log_path );
		if ( filesize( $log_path ) < self::MAX_DEBUG_LOG_SIZE ) {
			return false;
		}

		for ( $i = self::MAX_DEBUG_LOG_FILES; $i >= 1; $i-- ) {
			$old = $log_path . '.' . $i;
			if ( ! file_exists( $old ) ) {
				continue;
			}
			if ( self::MAX_DEBUG_LOG_FILES === $i ) {
				wp_delete_file( $old );
			} else {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- best-effort rotation must not warn into the log it is taming; WP_Filesystem may be unavailable in this context.
				@rename( $old, $log_path . '.' . ( $i + 1 ) );
			}
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- best-effort rotation must not warn into the log it is taming; WP_Filesystem may be unavailable in this context.
		return @rename( $log_path, $log_path . '.1' );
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
	 * Delete log files older than RETENTION_DAYS.
	 * Called by WP-Cron daily. Runs regardless of trigger-file state.
	 *
	 * @since 1.0.0
	 * @since 1.1.3 Deletes expired daily files from uploads/inpipe-logs/.
	 */
	protected function clean_logs() {
		self::cleanup_handler();
		return true;
	}

	/**
	 * Schedule the daily cleanup cron.
	 * Called on plugin activation.
	 *
	 * @since 1.0.0
	 * @since 1.1.3 Schedules real file-cleanup cron.
	 */
	public static function schedule_cleanup() {
		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time(), 'daily', self::CLEANUP_HOOK );
		}
	}

	/**
	 * Unschedule the cleanup cron.
	 * Called on plugin deactivation.
	 *
	 * @since 1.0.0
	 * @since 1.1.3 Clears the real file-cleanup cron.
	 */
	public static function unschedule_cleanup() {
		wp_clear_scheduled_hook( self::CLEANUP_HOOK );
	}

	/**
	 * Cleanup handler — delete log files older than RETENTION_DAYS.
	 *
	 * @since 1.0.0
	 * @since 1.1.3 Removes expired daily files.
	 */
	public static function cleanup_handler() {
		if ( ! function_exists( 'wp_upload_dir' ) ) {
			return;
		}

		$upload_dir = wp_upload_dir();
		$log_dir    = $upload_dir['basedir'] . '/' . self::LOG_DIR_NAME . '/';

		if ( ! is_dir( $log_dir ) ) {
			return;
		}

		$cutoff = gmdate( 'Y-m-d', strtotime( '-' . self::RETENTION_DAYS . ' days' ) );
		$files  = glob( $log_dir . 'inpipe-*.log' );

		if ( ! is_array( $files ) ) {
			return;
		}

		foreach ( $files as $file ) {
			// Extract date from filename: inpipe-2026-06-03.log
			if ( preg_match( '/inpipe-(\d{4}-\d{2}-\d{2})\.log$/', basename( $file ), $m ) ) {
				if ( $m[1] < $cutoff ) {
					wp_delete_file( $file );
				}
			}
		}
	}

	/**
	 * Retrieve recent log lines from the daily files.
	 *
	 * @since 1.0.0
	 * @since 1.1.3 Reads from uploads/inpipe-logs/ when logging is enabled.
	 * @param int $limit Max number of most-recent entries to return.
	 * @return array{logs: array<int,array<string,string>>, total: int, pages: int}
	 */
	public function get_logs( $limit = 200 ) {
		$empty = array(
			'logs'  => array(),
			'total' => 0,
			'pages' => 0,
		);

		if ( ! self::is_enabled() || ! function_exists( 'wp_upload_dir' ) ) {
			return $empty;
		}

		$upload_dir = wp_upload_dir();
		$log_dir    = $upload_dir['basedir'] . '/' . self::LOG_DIR_NAME . '/';
		$files      = is_dir( $log_dir ) ? glob( $log_dir . 'inpipe-*.log' ) : array();

		if ( ! is_array( $files ) || empty( $files ) ) {
			return $empty;
		}

		rsort( $files ); // Newest day first.

		$rows = array();
		foreach ( $files as $file ) {
			$lines = file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
			if ( ! is_array( $lines ) ) {
				continue;
			}
			foreach ( array_reverse( $lines ) as $line ) {
				$parts  = explode( "\t", $line );
				$rows[] = array(
					'time'    => $parts[0] ?? '',
					'level'   => $parts[1] ?? '',
					'source'  => $parts[2] ?? '',
					'message' => $parts[3] ?? '',
					'context' => $parts[4] ?? '',
				);
				if ( count( $rows ) >= $limit ) {
					break 2;
				}
			}
		}

		return array(
			'logs'  => $rows,
			'total' => count( $rows ),
			'pages' => 1,
		);
	}
}

// Register the daily cleanup cron callback.
if ( function_exists( 'add_action' ) ) {
	add_action( InPipe_Logger::CLEANUP_HOOK, array( 'InPipe_Logger', 'cleanup_handler' ) );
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
