<?php
/**
 * Feature Setup Helper Script
 *
 * This is a helper script that demonstrates how to manually set up
 * feature access for different sites.
 *
 * IMPORTANT: This is meant as an example only and should not be
 * directly accessible to users. In a production environment, features
 * should be controlled via remote configuration or license validation.
 *
 * @package InPipe
 * @subpackage Core
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Example function to set up features for a site
 * @since 1.0.0
 * @param array $features List of feature codes to enable
 * @return bool True on success, false on failure
 */
function inpipe_setup_features( $features = array() ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}

	// Validate features
	$valid_features = array(
		'connections',
		'event_management',
		'event_queue',
		'event_usage',
		'utm_logs',
		'version_manager',
		'premium_support',
		'endpipe_bigquery',
		'endpipe_ga4',
		'endpipe_facebook',
	);

	// Filter out invalid features
	$features = array_intersect( $features, $valid_features );

	// Update the option
	$result = update_option( 'inpipe_license_features', $features );

	return $result;
}

/**
 * Example usage:
 *
 * // Enable specific features
 * inpipe_setup_features( array(
 *     'event_queue',
 *     'endpipe_bigquery',
 *     'utm_logs'
 * ) );
 *
 * // Enable all premium features
 * inpipe_setup_features( array(
 *     'connections',
 *     'event_management',
 *     'event_queue',
 *     'event_usage',
 *     'utm_logs',
 *     'version_manager',
 *     'premium_support',
 *     'endpipe_bigquery',
 *     'endpipe_ga4',
 *     'endpipe_facebook'
 * ) );
 */
