<?php
/**
 * Feature Manager Class
 *
 * Manages feature licensing and access permissions across the inPIPE plugin.
 *
 * @package InPipe
 * @subpackage Core
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Feature Manager Class
 *
 * Centralized system to control access to premium features based on licensing.
 * Uses unified Status Manager for premium detection.
 *
 * @since 1.0.0
 * @since 1.0.1 Enhanced with unified premium detection system.
 */
class InPipe_Feature_Manager {

	/**
	 * Get all enabled features for the current installation
	 *
	 * Provides a merged array of free and premium features that are enabled
	 * for this installation based on licensing status.
	 *
	 * @since 1.0.0
	 * @return array Associative array of feature_id => bool pairs
	 */
	public static function get_enabled_features() {
		// Free features are always available.
		$free_features = array(
			'settings'     => true,
			'utm_coder'    => true,
			'subscription' => true,
		);

		// If not premium, return only free features.
		if ( ! InPipe_Status_Manager::inpipe_is_premium_active() ) {
			return $free_features;
		}

		// For premium installations, get the enabled features from options.
		$premium_features = get_option( 'inpipe_license_features', array() );

		// Sanitize and validate the features array.
		if ( ! is_array( $premium_features ) ) {
			$premium_features = array();
		}

		// Filter out any non-string values (extra security).
		$premium_features = array_filter( $premium_features, 'is_string' );

		// Create a merged array with all enabled features.
		return array_merge( $free_features, array_fill_keys( $premium_features, true ) );
	}

	/**
	 * Check if a specific feature is enabled
	 *
	 * @since 1.0.0
	 * @param string $feature Feature identifier.
	 * @return bool True if feature is enabled, false otherwise
	 */
	public static function is_feature_enabled( $feature ) {
		if ( empty( $feature ) ) {
			return false;
		}

		$features = self::get_enabled_features();
		return ! empty( $features[ $feature ] );
	}

	// is_premium method removed in favor of direct calls to InPipe_Status_Manager::inpipe_is_premium_active()

	/**
	 * Get all available premium features
	 *
	 * Returns a list of all premium features that could be enabled
	 * for documentation or UI purposes.
	 *
	 * @since 1.0.0
	 * @return array List of premium feature IDs and labels
	 */
	public static function get_available_premium_features() {
		return array(
			'connections'      => __( 'Connections', 'inpipe-by-seresa' ),
			'event_management' => __( 'Event Management', 'inpipe-by-seresa' ),
			'event_queue'      => __( 'Event Queue', 'inpipe-by-seresa' ),
			'event_usage'      => __( 'Event Usage', 'inpipe-by-seresa' ),
			'utm_logs'         => __( 'UTM Logs', 'inpipe-by-seresa' ),
			'version_manager'  => __( 'Version Manager', 'inpipe-by-seresa' ),
			'premium_support'  => __( 'Premium Support', 'inpipe-by-seresa' ),
			'endpipe_bigquery' => __( 'BigQuery Integration', 'inpipe-by-seresa' ),
			'endpipe_ga4'      => __( 'GA4 Integration', 'inpipe-by-seresa' ),
			'endpipe_facebook' => __( 'Facebook Ads Integration', 'inpipe-by-seresa' ),
		);
	}
}
