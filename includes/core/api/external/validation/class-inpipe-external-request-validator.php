<?php
/**
 * External UTM API — request validator.
 *
 * Validates and normalizes write/update input before it reaches the adapter.
 * Owns: gross body size, base_url format + length + same-origin (fail closed),
 * code-format pre-check (so a bad code is a 400/404, never a decoder 500), the
 * six standard utm_* fields, and up to three custom params (key format, utm_
 * prefix strip, collision, length, reject-on-mutation).
 *
 * Returns a plain result array — never throws, never echoes — so the handler
 * maps it straight onto the §11/§12 envelope:
 *   array{ ok:bool, error?:array{code,message,status}, data?:array }
 *
 * @package InPipe
 * @subpackage Core\API\External\Validation
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Field-level validation + normalization for the write endpoint.
 */
class InPipe_External_Request_Validator {

	/**
	 * Domain guard.
	 *
	 * @var InPipe_External_Domain_Guard
	 */
	private $domain_guard;

	/**
	 * Constructor.
	 *
	 * @param InPipe_External_Domain_Guard $domain_guard Same-origin guard.
	 */
	public function __construct( InPipe_External_Domain_Guard $domain_guard ) {
		$this->domain_guard = $domain_guard;
	}

	/**
	 * A successful result carrying normalized data.
	 *
	 * @param array $data Normalized fields.
	 * @return array{ok:bool,data:array}
	 */
	private function ok( array $data ) {
		return array(
			'ok'   => true,
			'data' => $data,
		);
	}

	/**
	 * A 400 invalid_request failure.
	 *
	 * @param string $message Internal detail (not surfaced verbatim; envelope stays terse).
	 * @return array{ok:bool,error:array}
	 */
	private function invalid( $message ) {
		return array(
			'ok'    => false,
			'error' => array(
				'code'    => 'invalid_request',
				'message' => 'Invalid request',
				'status'  => 400,
				'detail'  => $message,
			),
		);
	}

	/**
	 * Validate the raw decoded JSON body for a write (create or update).
	 *
	 * @param mixed $body         Decoded JSON (associative array expected).
	 * @param int   $raw_byte_len Gross request body length in bytes.
	 * @return array Result array (see class docblock).
	 */
	public function validate_write( $body, $raw_byte_len ) {
		if ( $raw_byte_len > INPIPE_EXTERNAL_MAX_BODY_BYTES ) {
			return $this->invalid( 'body exceeds ' . INPIPE_EXTERNAL_MAX_BODY_BYTES . ' bytes' );
		}

		// Accept an array of exactly one object as a convenience; reject > 1.
		if ( is_array( $body ) && isset( $body[0] ) && is_array( $body[0] ) ) {
			if ( count( $body ) !== 1 ) {
				return $this->invalid( 'array of more than one object' );
			}
			$body = $body[0];
		}

		if ( ! is_array( $body ) || array_values( $body ) === $body ) {
			return $this->invalid( 'body must be a JSON object' );
		}

		$out = array();

		// --- code (optional; present => update) ------------------------------
		if ( isset( $body['code'] ) && '' !== $body['code'] ) {
			$code = sanitize_text_field( (string) $body['code'] );
			if ( ! preg_match( INPIPE_EXTERNAL_CODE_REGEX, $code ) ) {
				return $this->invalid( 'malformed code' );
			}
			$out['code'] = $code;
		}

		// --- custom mode switch (opt-in custom key) --------------------------
		$is_custom = ! empty( $body['custom'] );
		if ( $is_custom ) {
			$ck_check = $this->validate_custom_key_field( $body );
			if ( ! $ck_check['ok'] ) {
				return $ck_check;
			}
			$out['custom']     = true;
			$out['custom_key'] = $ck_check['data']['custom_key'];
		}

		// --- base_url (required on create) -----------------------------------
		$has_code = isset( $out['code'] );
		if ( isset( $body['base_url'] ) && '' !== $body['base_url'] ) {
			$base_check = $this->validate_base_url( (string) $body['base_url'] );
			if ( ! $base_check['ok'] ) {
				return $base_check;
			}
			$out['base_url'] = $base_check['data']['base_url'];
		} elseif ( ! $has_code ) {
			return $this->invalid( 'base_url is required on create' );
		}

		// --- standard utm_* fields -------------------------------------------
		foreach ( inpipe_external_utm_param_keys() as $key ) {
			if ( ! array_key_exists( $key, $body ) ) {
				continue; // Omitted: adapter decides merge vs empty.
			}
			$raw = (string) $body[ $key ];
			if ( '' === $raw ) {
				$out[ $key ] = '';
				continue;
			}
			if ( ! InPipe_External_Sanitizer::value_is_clean( $raw ) ) {
				return $this->invalid( "value contains disallowed characters: {$key}" );
			}
			$clean = InPipe_External_Sanitizer::sanitize_utm_value( $raw );
			if ( strlen( $clean ) > INPIPE_EXTERNAL_MAX_UTM_VALUE ) {
				return $this->invalid( "value too long: {$key}" );
			}
			$out[ $key ] = sanitize_text_field( $clean );
		}

		// --- custom params ----------------------------------------------------
		if ( array_key_exists( 'custom_params', $body ) ) {
			$custom = $this->validate_custom_params( $body['custom_params'] );
			if ( ! $custom['ok'] ) {
				return $custom;
			}
			$out['custom_params'] = $custom['data']['custom_params'];
		}

		return $this->ok( $out );
	}

	/**
	 * Validate a code string for delete/lookup (format only).
	 *
	 * @param mixed $raw Raw code.
	 * @return array Result with data.code on success.
	 */
	public function validate_code( $raw ) {
		$code = sanitize_text_field( (string) $raw );
		if ( ! preg_match( INPIPE_EXTERNAL_CODE_REGEX, $code ) ) {
			return $this->invalid( 'malformed code' );
		}
		return $this->ok( array( 'code' => $code ) );
	}

	/**
	 * Validate base_url: scheme, length, same-origin (fail closed), escape.
	 *
	 * @param string $raw Raw base URL.
	 * @return array Result with data.base_url on success.
	 */
	private function validate_base_url( $raw ) {
		if ( strlen( $raw ) > INPIPE_EXTERNAL_MAX_BASE_URL ) {
			return $this->invalid( 'base_url too long' );
		}
		if ( ! filter_var( $raw, FILTER_VALIDATE_URL ) ) {
			return $this->invalid( 'base_url not a valid URL' );
		}
		$scheme = strtolower( (string) wp_parse_url( $raw, PHP_URL_SCHEME ) );
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			return $this->invalid( 'base_url scheme must be http(s)' );
		}
		if ( ! $this->domain_guard->is_allowed( $raw ) ) {
			return $this->invalid( 'base_url off-domain or unresolvable' );
		}
		return $this->ok( array( 'base_url' => esc_url_raw( $raw ) ) );
	}

	/**
	 * Validate the custom_params array (<=3 pairs, key/value rules).
	 *
	 * Mirrors the UI import: a `utm_` prefix on a key is stripped (kept), not
	 * rejected. Keys collide-check against the standard params and each other.
	 *
	 * @param mixed $params Raw custom_params.
	 * @return array Result with data.custom_params (list of {key,value}).
	 */
	private function validate_custom_params( $params ) {
		if ( ! is_array( $params ) ) {
			return $this->invalid( 'custom_params must be an array' );
		}
		if ( count( $params ) > INPIPE_EXTERNAL_MAX_CUSTOM_PARAMS ) {
			return $this->invalid( 'too many custom_params (max ' . INPIPE_EXTERNAL_MAX_CUSTOM_PARAMS . ')' );
		}

		$reserved = array( 'source', 'medium', 'campaign', 'term', 'content', 'id' );
		$seen     = array();
		$out      = array();

		foreach ( $params as $pair ) {
			if ( ! is_array( $pair ) || ! isset( $pair['key'] ) ) {
				return $this->invalid( 'each custom_param needs a key' );
			}

			// Strip a leading utm_ prefix (mirror UI import), then validate.
			$raw_key = (string) $pair['key'];
			if ( 0 === stripos( $raw_key, 'utm_' ) ) {
				$raw_key = substr( $raw_key, 4 );
			}
			if ( ! InPipe_External_Sanitizer::key_is_clean( $raw_key ) ) {
				return $this->invalid( 'custom key contains disallowed characters' );
			}
			$key = InPipe_External_Sanitizer::sanitize_custom_key( $raw_key );
			if ( '' === $key ) {
				return $this->invalid( 'empty custom key' );
			}
			if ( strlen( $key ) > INPIPE_EXTERNAL_MAX_CUSTOM_KEY ) {
				return $this->invalid( 'custom key too long (max ' . INPIPE_EXTERNAL_MAX_CUSTOM_KEY . ')' );
			}
			if ( in_array( $key, $reserved, true ) ) {
				return $this->invalid( 'custom key collides with a standard param' );
			}
			if ( isset( $seen[ $key ] ) ) {
				return $this->invalid( 'duplicate custom key' );
			}
			$seen[ $key ] = true;

			$raw_value = isset( $pair['value'] ) ? (string) $pair['value'] : '';
			if ( '' !== $raw_value ) {
				if ( ! InPipe_External_Sanitizer::value_is_clean( $raw_value ) ) {
					return $this->invalid( 'custom value contains disallowed characters' );
				}
				$raw_value = InPipe_External_Sanitizer::sanitize_utm_value( $raw_value );
				if ( strlen( $raw_value ) > INPIPE_EXTERNAL_MAX_CUSTOM_VALUE ) {
					return $this->invalid( 'custom value too long' );
				}
			}

			$out[] = array(
				'key'   => $key,
				'value' => sanitize_text_field( $raw_value ),
			);
		}

		return $this->ok( array( 'custom_params' => $out ) );
	}

	/**
	 * Validate the custom_key field when custom mode is enabled.
	 *
	 * Normalization order: trim → lowercase → length → pattern → reserved checks.
	 *
	 * @since 2.1.0
	 * @param array $body Decoded request body.
	 * @return array Result with data.custom_key on success.
	 */
	private function validate_custom_key_field( array $body ) {
		if ( ! isset( $body['custom_key'] ) || '' === $body['custom_key'] ) {
			return $this->invalid( 'custom_key is required when custom is true' );
		}

		// Type guard: custom_key MUST be a scalar string. A JSON array/object would
		// otherwise cast to the literal "Array"/a warning and could slip through the
		// checks below — reject non-scalar input outright.
		if ( ! is_scalar( $body['custom_key'] ) ) {
			return $this->invalid( 'custom_key must be a string' );
		}

		$raw = trim( (string) $body['custom_key'] );
		$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $raw, 'UTF-8' ) : strtolower( $raw );

		// Length is measured on the normalized key. The pattern check below forces a
		// pure-ASCII [a-z0-9] key, so byte-length (strlen) equals character-length for
		// any key that can ultimately pass; we check length first to give a precise
		// "too short/too long" message for the common case.
		$len = strlen( $key );
		if ( $len < INPIPE_CUSTOM_KEY_MIN_LEN ) {
			return $this->invalid( 'custom_key too short (min ' . INPIPE_CUSTOM_KEY_MIN_LEN . ')' );
		}
		if ( $len > INPIPE_CUSTOM_KEY_MAX_LEN ) {
			return $this->invalid( 'custom_key too long (max ' . INPIPE_CUSTOM_KEY_MAX_LEN . ')' );
		}

		if ( ! preg_match( INPIPE_CUSTOM_KEY_REGEX, $key ) ) {
			return $this->invalid( 'custom_key must start with a letter and contain only lowercase letters/digits' );
		}

		// Belt-and-braces: forbid the reserved utm_ prefix explicitly. This is
		// redundant today (the pattern above already rejects the underscore), but it
		// is kept as an intentional guard so the rule still holds if the pattern is
		// ever loosened — custom_key must never collide with real utm_* params.
		if ( 0 === strpos( $key, 'utm_' ) ) {
			return $this->invalid( 'custom_key must not start with utm_' );
		}

		if ( preg_match( INPIPE_LEGACY_CODE_REGEX, $key ) ) {
			return $this->invalid( 'custom_key must not match the legacy u#### code shape' );
		}

		return $this->ok( array( 'custom_key' => $key ) );
	}
}
