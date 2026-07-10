<?php
/**
 * External UTM API — safe request logger.
 *
 * One structured line per request: UTC time, endpoint + method, status, threat
 * bucket, HASHED IP, scope, and (writes/deletes only) the record code. The key
 * NEVER appears — the entry is assembled by an explicit allow-list, so even if a
 * caller passes a `key` field it is dropped (mass-assignment hygiene).
 *
 * @package InPipe
 * @subpackage Core\API\External
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Key-free per-request logger.
 */
class InPipe_External_Request_Logger {

	/**
	 * The only fields ever written. `key`/`provided_key`/etc. are not here, so
	 * they can never reach the log.
	 *
	 * @var string[]
	 */
	public const array ALLOWED_FIELDS = array( 'time', 'endpoint', 'method', 'status', 'bucket', 'ip_hash', 'scope', 'code' );

	/**
	 * Optional writer callable (testing); defaults to debug-gated error_log.
	 *
	 * @var callable
	 */
	private $writer;

	/**
	 * Constructor.
	 *
	 * When no writer is injected, the default sink writes to the PHP error log
	 * only when debug logging is enabled, so production sites without
	 * `WP_DEBUG`/`WP_DEBUG_LOG` do not accumulate log lines.
	 *
	 * @param callable|null $writer Optional writer( string $line ).
	 */
	public function __construct( $writer = null ) {
		$this->writer = is_callable( $writer ) ? $writer : array( $this, 'default_write' );
	}

	/**
	 * Default writer: route to the file audit logger when enabled, and to the
	 * PHP error log when debug logging is on.
	 *
	 * The pre-assembled line is already key-free and single-line, so it is safe
	 * to persist as the message of an `ext_api` info entry.
	 *
	 * @param string $line Pre-assembled log line.
	 * @return void
	 */
	private function default_write( $line ) {
		if ( function_exists( 'inpipe_log' ) ) {
			inpipe_log( 'info', 'ext_api', $line );
		} elseif ( ( defined( 'WP_DEBUG' ) && WP_DEBUG ) || ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) ) {
			error_log( $line ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	/**
	 * Build a sanitized log entry from arbitrary fields (allow-list only).
	 *
	 * @param array<string,mixed> $fields Candidate fields.
	 * @return array<string,string>
	 */
	public function build_entry( array $fields ) {
		$entry = array( 'time' => gmdate( 'Y-m-d\TH:i:s\Z' ) );
		foreach ( self::ALLOWED_FIELDS as $name ) {
			if ( 'time' === $name ) {
				continue;
			}
			if ( array_key_exists( $name, $fields ) && '' !== (string) $fields[ $name ] ) {
				$entry[ $name ] = $this->scrub( (string) $fields[ $name ] );
			}
		}
		return $entry;
	}

	/**
	 * Write a request log line.
	 *
	 * @param array<string,mixed> $fields Candidate fields.
	 * @return void
	 */
	public function log( array $fields ) {
		$entry = $this->build_entry( $fields );
		$line  = 'inpipe_ext_api ' . wp_json_encode( $entry );
		call_user_func( $this->writer, $line );
	}

	/**
	 * Collapse control characters / newlines so a single entry stays one line.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private function scrub( $value ) {
		$value = preg_replace( '/[\x00-\x1f\x7f]+/', ' ', $value );
		return trim( $value );
	}
}
