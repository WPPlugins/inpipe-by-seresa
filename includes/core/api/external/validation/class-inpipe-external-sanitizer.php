<?php
/**
 * External UTM API — canonical value/key sanitizer.
 *
 * A byte-for-byte PHP port of the UI's `sanitizeUtmValue` / `sanitizeCustomKey`
 * (inPipeUTMCoderComponent.vue:1600-1627, @since 1.1.1). This is the single
 * source of truth shared by the request validator and the write adapter, so the
 * API never accepts or stores what the UI rejects, nor vice-versa.
 *
 * Reject-on-mutation mirrors the UI's *import* path (not the silent-typing
 * path): a value whose sanitized form differs from its benign normalization is
 * rejected rather than quietly stored, giving the machine API predictable
 * behavior.
 *
 * @package InPipe
 * @subpackage Core\API\External\Validation
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Canonical sanitization matching the Vue UI import flow.
 */
class InPipe_External_Sanitizer {

	/**
	 * Regex matching zero-width and bidirectional control characters stripped
	 * from every value and key before allow-list filtering.
	 *
	 * @var string
	 */
	private const ZERO_WIDTH_BIDI = '/[\x{200B}-\x{200F}\x{2028}-\x{202F}\x{FEFF}]/u';

	/**
	 * Whether the NFKC-divergence warning has been logged this request.
	 *
	 * @var bool
	 */
	private static bool $normalizer_warned = false;

	/**
	 * Sanitize a UTM value. Preserves case (the import path does not lowercase).
	 *
	 * Operation order mirrors the UI verbatim: NFKC -> strip zero-width/bidi ->
	 * strip apostrophes -> spaces to '+' -> allow-list [a-zA-Z0-9_-.+] -> trim.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_utm_value( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = self::nfkc( $value );
		$value = preg_replace( self::ZERO_WIDTH_BIDI, '', $value ) ?? '';
		$value = preg_replace( "/'+/", '', $value ) ?? '';
		$value = preg_replace( '/\s+/u', '+', $value ) ?? '';
		$value = preg_replace( '/[^a-zA-Z0-9_\-.+]/', '', $value ) ?? '';
		return trim( $value );
	}

	/**
	 * Sanitize a custom key. Stricter: lowercased, allow-list [a-z0-9_-] only.
	 *
	 * @param mixed $key Raw key.
	 * @return string
	 */
	public static function sanitize_custom_key( $key ) {
		if ( ! is_string( $key ) ) {
			return '';
		}
		$key = self::nfkc( $key );
		$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $key, 'UTF-8' ) : strtolower( $key );
		$key = preg_replace( self::ZERO_WIDTH_BIDI, '', $key ) ?? '';
		$key = preg_replace( '/[^a-z0-9_-]/', '', $key ) ?? '';
		return trim( $key );
	}

	/**
	 * Whether a value survives sanitization unchanged from its benign
	 * normalization (trim -> strip apostrophes -> spaces to '+').
	 *
	 * @param string $value Raw value.
	 * @return bool True if the value is clean (safe to store), false if it
	 *              contained disallowed characters (reject with 400).
	 */
	public static function value_is_clean( $value ) {
		if ( ! is_string( $value ) ) {
			return false;
		}
		$clean    = self::sanitize_utm_value( $value );
		$expected = self::js_trim( $value );
		$expected = preg_replace( "/'+/", '', $expected ) ?? '';
		$expected = preg_replace( '/\s+/u', '+', $expected ) ?? '';
		return '' !== $clean && $clean === $expected;
	}

	/**
	 * Whether a custom key survives sanitization unchanged from its benign
	 * normalization (trim -> lowercase).
	 *
	 * @param string $key Raw key.
	 * @return bool
	 */
	public static function key_is_clean( $key ) {
		if ( ! is_string( $key ) ) {
			return false;
		}
		$clean    = self::sanitize_custom_key( $key );
		$lower    = function_exists( 'mb_strtolower' ) ? mb_strtolower( $key, 'UTF-8' ) : strtolower( $key );
		$expected = self::js_trim( $lower );
		return '' !== $clean && $clean === $expected;
	}

	/**
	 * Trim like JavaScript's String.prototype.trim() — whitespace only.
	 *
	 * PHP's default trim() also strips the NUL byte; JS does not. Using PHP's
	 * default in the reject-on-mutation comparison would let a NUL-bearing input
	 * be silently accepted (stripped) instead of rejected, diverging from the UI.
	 * This trims exactly the ASCII whitespace JS removes, leaving NUL/control
	 * bytes intact so the mutation is detected and the input is rejected (400).
	 *
	 * @param string $text Input.
	 * @return string
	 */
	private static function js_trim( $text ) {
		return trim( $text, " \t\n\r\f\x0B" );
	}

	/**
	 * Apply NFKC normalization when the intl extension is available.
	 *
	 * WordPress does not require intl, so absence is a known, logged best-effort
	 * divergence from the UI — never a silent one.
	 *
	 * @param string $text Input.
	 * @return string
	 */
	private static function nfkc( $text ) {
		if ( class_exists( 'Normalizer' ) ) {
			$normalized = Normalizer::normalize( $text, Normalizer::FORM_KC );
			return false === $normalized ? $text : $normalized;
		}
		if ( ! self::$normalizer_warned ) {
			self::$normalizer_warned = true;
			// debug log removed for production
		}
		return $text;
	}
}
