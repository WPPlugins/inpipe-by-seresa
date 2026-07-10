<?php
/**
 * Gorilla Food generation functions.
 *
 * Provides core functions for generating and validating the gorilla_food
 * visitor identifier used for cross-browser tracking.
 *
 * @package    InPipe
 * @subpackage Cookie
 * @since      1.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cookie name for visitor identification.
 *
 * Named after Seresa's mascot Gorilla - innocuous name that won't trigger
 * ad blockers or privacy tools scanning for tracking patterns.
 *
 * @since 1.0.9
 * @var string
 */
if ( ! defined( 'INPIPE_COOKIE_NAME' ) ) {
	define( 'INPIPE_COOKIE_NAME', 'gorilla_food' );
}

/**
 * Cookie expiration time in seconds (400 days).
 *
 * Maximum allowed by browsers. Server-side cookies bypass Safari ITP
 * 7-day JavaScript cookie limitation.
 *
 * @since 1.0.9
 * @var int
 */
if ( ! defined( 'INPIPE_COOKIE_EXPIRY' ) ) {
	define( 'INPIPE_COOKIE_EXPIRY', 400 * DAY_IN_SECONDS );
}

/**
 * Total length of the visitor ID string.
 *
 * Format: XXXXXXXX-XXXXXXXX-XXXXXXXX-XXXXXXXX (32 random + 3 hyphens = 35)
 *
 * @since 1.0.9
 * @var int
 */
if ( ! defined( 'INPIPE_COOKIE_ID_LENGTH' ) ) {
	define( 'INPIPE_COOKIE_ID_LENGTH', 35 );
}

/**
 * Generate Gorilla Food visitor identifier.
 *
 * Creates a 35-character identifier: 4 blocks of 8 random characters
 * separated by hyphens.
 *
 * Format: XXXXXXXX-XXXXXXXX-XXXXXXXX-XXXXXXXX
 *
 * Example: A7bC9d2E-f1K5m4N6-p8Q2r7S9-t3U5v1X2
 *
 * @since 1.0.9
 *
 * @return string 35-character visitor identifier.
 */
function inpipe_generate_gorilla_food() {
	$block1 = inpipe_generate_random_string( 8 );
	$block2 = inpipe_generate_random_string( 8 );
	$block3 = inpipe_generate_random_string( 8 );
	$block4 = inpipe_generate_random_string( 8 );

	return $block1 . '-' . $block2 . '-' . $block3 . '-' . $block4;
}

/**
 * Generate random string for gorilla_food blocks.
 *
 * Character set: A-Z (no O), a-z (no o, no l), 1-9 (no 0) = 58 chars
 *
 * Excluded characters to prevent confusion:
 * - O (capital o) - looks like 0 (zero)
 * - o (lowercase o) - looks like 0 (zero)
 * - l (lowercase L) - looks like 1 (one)
 * - 0 (zero) - looks like O (capital o)
 *
 * @since 1.0.9
 *
 * @param int $length Number of random characters to generate.
 * @return string Random string of specified length.
 */
function inpipe_generate_random_string( $length ) {
	// A-Z without O, a-z without o and l, 1-9 without 0 = 58 characters.
	$chars = 'ABCDEFGHIJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz123456789';

	$result       = '';
	$chars_length = strlen( $chars );

	for ( $i = 0; $i < $length; $i++ ) {
		$result .= $chars[ wp_rand( 0, $chars_length - 1 ) ];
	}

	return $result;
}

/**
 * Validate gorilla_food format.
 *
 * Checks that the value matches the expected format:
 * - 35 characters total
 * - 4 blocks of 8 characters separated by hyphens
 * - Only contains allowed characters (no O, o, l, 0)
 *
 * @since 1.0.9
 *
 * @param string $value Value to validate.
 * @return bool True if valid format, false otherwise.
 */
function inpipe_validate_gorilla_food( $value ) {
	if ( ! is_string( $value ) ) {
		return false;
	}

	if ( strlen( $value ) !== INPIPE_COOKIE_ID_LENGTH ) {
		return false;
	}

	// Regex matches: 8 chars - 8 chars - 8 chars - 8 chars.
	// Character set: A-N, P-Z (no O), a-k, m-n, p-z (no o, l), 1-9 (no 0).
	if ( ! preg_match( '/^[A-NP-Za-km-z1-9]{8}-[A-NP-Za-km-z1-9]{8}-[A-NP-Za-km-z1-9]{8}-[A-NP-Za-km-z1-9]{8}$/', $value ) ) {
		return false;
	}

	return true;
}

/**
 * Retrieve the gorilla_food visitor identifier.
 *
 * Public API for consumer plugins that need the inPIPE™ visitor UID.
 * Returns the value of the gorilla_food cookie (sanitized and validated)
 * and passes it through the inpipe_gorilla_food filter so the source
 * can be overridden without breaking consumers.
 *
 * Consumer plugins should ALWAYS use this function rather than reading
 * the cookie directly — see also the inpipe_user_identified action.
 *
 * @since 2.0.0
 *
 * @return string|null The gorilla_food UID, or null if not set / invalid.
 */
function inpipe_get_gorilla_food() {
	$value = null;

	if ( class_exists( 'InPipe_Gorilla_Food_Integration' ) ) {
		$value = InPipe_Gorilla_Food_Integration::get_gorilla_food();
	} elseif ( isset( $_COOKIE[ INPIPE_COOKIE_NAME ] ) ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.
		$candidate = sanitize_text_field( wp_unslash( $_COOKIE[ INPIPE_COOKIE_NAME ] ) );
		if ( inpipe_validate_gorilla_food( $candidate ) ) {
			$value = $candidate;
		}
	}

	/**
	 * Filter the gorilla_food UID before it is returned to consumers.
	 *
	 * Allows the value to be overridden or extended (e.g. prefixing
	 * the UID for a specific integration). Use sparingly — most
	 * consumers should rely on the raw value.
	 *
	 * @since 2.0.0
	 *
	 * @param string|null $value The gorilla_food UID, or null if not set.
	 */
	return apply_filters( 'inpipe_gorilla_food', $value );
}
