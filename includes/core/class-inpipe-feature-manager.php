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
 *
 * @since 1.0.0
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
		if ( ! self::is_premium() ) {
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

	/**
	 * Check if premium version is active
	 *
	 * @since 1.0.0
	 * @return bool True if premium is active
	 */
	public static function is_premium() {
	    // Check for the constant first (most reliable).
	    if ( defined( 'INPIPE_PREMIUM_VERSION' ) ) {
	        // debug log removed for production
	        return true;
	    }

	    // Check existence of premium class.
	    if ( class_exists( 'InPipe_Premium' ) ) {
	        // debug log removed for production
	        return true;
	    }

	    // Check settings table first (primary method)
	    if ( class_exists( 'InPipe_Settings_Manager' ) ) {
	        $settings_manager = InPipe_Settings_Manager::get_instance();
	        $subscription_status = $settings_manager->get_setting( 'subscription_status' );
	        
	        if ( 'active' === $subscription_status ) {
	            // debug log removed for production
	            return true;
	        }
	    }

	    // Check legacy license key option (fallback for backward compatibility)
	    $license_key = get_option( 'inpipe_license_key', '' );
	    if ( ! empty( $license_key ) ) {
	        $license_status = get_option( 'inpipe_license_status', '' );
	        $is_valid = 'valid' === $license_status;
	        
	        // debug log removed for production
	        
	        return $is_valid;
	    }

	    // debug log removed for production

	    return false;
	}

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
