<?php
/**
 * External UTM API — field caps and constants.
 *
 * Hardcoded sanity bounds for the External UTM API. These mirror the
 * `wp_inpipe_utm_codes` schema (includes/free/install.php:353-366) so the API
 * never accepts what a column cannot hold and never rejects what the UI allows.
 *
 * @package InPipe
 * @subpackage Core\API\External
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Gross request body ceiling (structural).
if ( ! defined( 'INPIPE_EXTERNAL_MAX_BODY_BYTES' ) ) {
	define( 'INPIPE_EXTERNAL_MAX_BODY_BYTES', 16 * 1024 );
}

// base_url practical length.
if ( ! defined( 'INPIPE_EXTERNAL_MAX_BASE_URL' ) ) {
	define( 'INPIPE_EXTERNAL_MAX_BASE_URL', 2048 );
}

// utm_* values — VARCHAR(255).
if ( ! defined( 'INPIPE_EXTERNAL_MAX_UTM_VALUE' ) ) {
	define( 'INPIPE_EXTERNAL_MAX_UTM_VALUE', 255 );
}

// custom_params[].key — VARCHAR(30) (decoder allows 50; we reject >30 first).
if ( ! defined( 'INPIPE_EXTERNAL_MAX_CUSTOM_KEY' ) ) {
	define( 'INPIPE_EXTERNAL_MAX_CUSTOM_KEY', 30 );
}

// custom_params[].value — VARCHAR(255).
if ( ! defined( 'INPIPE_EXTERNAL_MAX_CUSTOM_VALUE' ) ) {
	define( 'INPIPE_EXTERNAL_MAX_CUSTOM_VALUE', 255 );
}

// Three fixed custom column pairs.
if ( ! defined( 'INPIPE_EXTERNAL_MAX_CUSTOM_PARAMS' ) ) {
	define( 'INPIPE_EXTERNAL_MAX_CUSTOM_PARAMS', 3 );
}

// Read pagination ceiling per page.
if ( ! defined( 'INPIPE_EXTERNAL_MAX_PER_PAGE' ) ) {
	define( 'INPIPE_EXTERNAL_MAX_PER_PAGE', 50 );
}

// The 5-char short-code shape: u + 4 lowercase alnum.
if ( ! defined( 'INPIPE_EXTERNAL_CODE_REGEX' ) ) {
	define( 'INPIPE_EXTERNAL_CODE_REGEX', '/^u[a-z0-9]{4}$/' );
}

/**
 * The six standard UTM parameter keys, in column order.
 *
 * @return string[]
 */
function inpipe_external_utm_param_keys() {
	return array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id' );
}
