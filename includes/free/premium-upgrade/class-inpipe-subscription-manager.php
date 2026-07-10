<?php
/**
 * InPipe Subscription Manager
 *
 * Handles subscription verification and upgrade assistance for free users
 *
 * @package InPipe
 * @author Seresa
 * @license GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class InPipe_Subscription_Manager
 *
 * Manages subscription operations for upgrade assistance (free users becoming premium)
 *
 * @since 1.0.0
 */
class InPipe_Subscription_Manager {

    /**
     * Verify subscription with external Premium Downloader service
     * Makes real API calls to sub.seresa.app instead of returning fake data
     *
     * @since 1.0.0
     * @since 1.0.4 Updated to correctly map API response fields (plan_name → subscription_type, plan → plan_type).
     * @since 2.0.0 Extract subscription_creation, subscription_name, and events_allowance from API response.
     * @param string $verification_code The subscription verification code.
     * @return array|WP_Error Subscription data on success, WP_Error on failure.
     */
    public function verify_subscription_with_service( $verification_code ) {
        // Validate input parameters first
        if ( empty( $verification_code ) || ! is_string( $verification_code ) ) {
            // debug log removed for production
            return new WP_Error(
                'invalid_verification_code',
                __( 'Invalid verification code provided', 'inpipe-by-seresa' ),
                array( 'status' => 400 )
            );
        }

        // debug log removed for production

        try {
            inpipe_debug_log( 'Real API verification starting for key: ' . substr( $verification_code, 0, 8 ) . '...' );

            // Get clean domain (no protocol, lowercase) - WordPress compliant
            $site_url = site_url();
            $parsed_url = wp_parse_url( $site_url );

            // debug log removed for production

            if ( empty( $parsed_url['host'] ) ) {
                // debug log removed for production
                return new WP_Error(
                    'invalid_domain',
                    __( 'Failed to parse site domain for verification', 'inpipe-by-seresa' ),
                    array( 'status' => 500 )
                );
            }

            $site_domain = sanitize_text_field( strtolower( rtrim( $parsed_url['host'], '/' ) ) );

            // debug log removed for production

            // Construct API request URL
            $verify_url = add_query_arg(
                array(
                    'key' => $verification_code,
                    'site' => $site_domain
                ),
                'https://sub.seresa.app/premium-downloader/v1/verify-subscription'
            );
            $verify_url = esc_url_raw( $verify_url );

            // debug log removed for production

            // Make WordPress-compliant API call
            $response = wp_safe_remote_get( 
                $verify_url, 
                array(
                'timeout'   => 15,
                'sslverify' => true,
                'headers'   => array(
                    'Accept'     => 'application/json',
                    'User-Agent' => sprintf( 
                        'InPIPE-WordPress-Plugin/%s; %s', 
                        defined('INPIPE_VERSION') ? INPIPE_VERSION : '1.0.0',
                        home_url()
                    )
                )
                )
            );

            // Handle HTTP errors
            if ( is_wp_error( $response ) ) {
                inpipe_debug_log( 'HTTP error: ' . $response->get_error_message() );
                return new WP_Error(
                    'http_request_failed',
                    // translators: %s: the error message returned from the verification service
                    sprintf( __( 'Failed to connect to verification service: %s', 'inpipe-by-seresa' ), $response->get_error_message() ),
                    array( 'status' => 502 )
                );
            }

            $response_code = wp_remote_retrieve_response_code( $response );
            $response_body = wp_remote_retrieve_body( $response );
            $response_headers = wp_remote_retrieve_headers( $response );

            // debug log removed for production

            // Validate response body before JSON parsing
            if ( empty( $response_body ) ) {
                // debug log removed for production
                return new WP_Error(
                    'empty_response',
                    __( 'Empty response from verification service', 'inpipe-by-seresa' ),
                    array( 'status' => 502 )
                );
            }

            // Basic length check to prevent extremely large responses
            if ( strlen( $response_body ) > 10000 ) { // 10KB limit
                return new WP_Error(
                    'response_too_large',
                    __( 'Response from verification service is too large', 'inpipe-by-seresa' ),
                    array( 'status' => 502 )
                );
            }

            // Parse JSON response
            $response_data = json_decode( $response_body, true );
            
            if ( json_last_error() !== JSON_ERROR_NONE ) {
                // debug log removed for production
                return new WP_Error(
                    'invalid_json_response',
                    sprintf( 
                        // translators: %s is the raw response body returned from the verification service.
                        __( 'Invalid response format from verification service: %s', 'inpipe-by-seresa' ),
                        json_last_error_msg()
                    ),
                    array( 'status' => 502 )
                );
            }
            
            // debug log removed for production

            // debug log removed for production

            // Handle different response codes
            switch ( $response_code ) {
                case 200:
                    // Success - verify the subscription is valid
                    if ( ! isset( $response_data['success'] ) || ! $response_data['success'] ) {
                        // debug log removed for production
                    
                        $error_message = isset( $response_data['message'] ) && is_string( $response_data['message'] )
                            ? $response_data['message']
                            : ( isset( $response_data['data']['message'] ) ? $response_data['data']['message'] : __( 'Verification failed', 'inpipe-by-seresa' ) );
                    
                        // debug log removed for production
                        
                        return new WP_Error(
                            'verification_failed',
                            $error_message,
                            array( 
                                'status' => 400,
                                'response_data' => $response_data // Include full response for debugging
                            )
                        );
                    }
                    
                    // debug log removed for production                    

                    // Safely extract and validate nested data
                    $verification_data = array();
                    if ( isset( $response_data['data'] ) && is_array( $response_data['data'] ) ) {
                        $verification_data = $response_data['data'];
                    }

                    // Validate subscription status
                    $status = '';
                    if ( isset( $verification_data['status'] ) && is_string( $verification_data['status'] ) ) {
                        $status = sanitize_text_field( $verification_data['status'] );
                    }

                    if ( $status !== 'valid' ) {
                        inpipe_debug_log( 'Subscription status not valid: ' . $status );
                        return new WP_Error(
                            'subscription_invalid',
                            __( 'Subscription is not valid or has expired', 'inpipe-by-seresa' ),
                            array( 'status' => 400 )
                        );
                    }

                    // Safely extract details information from API response.
                    // API returns: data.details.plan, data.details.plan_name, data.details.status, etc.
                    $details_info = array();
                    if ( isset( $verification_data['details'] ) && is_array( $verification_data['details'] ) ) {
                        $details_info = $verification_data['details'];
                        // debug log removed for production
                    }
                    // debug log removed for production

                    // Extract subscription_type from plan_name (e.g., "Trial", "Entry", "Premium", "Professional", "Enterprise").
                    $subscription_type = 'free'; // default
                    if ( isset( $details_info['plan_name'] ) && is_string( $details_info['plan_name'] ) ) {
                        $subscription_type = sanitize_text_field( strtolower( $details_info['plan_name'] ) );
                    }

                    // Extract plan_type from plan (e.g., "Monthly", "Yearly")
                    $plan_type = '';
                    if ( isset( $details_info['plan'] ) && is_string( $details_info['plan'] ) ) {
                        $plan_type = sanitize_text_field( $details_info['plan'] );
                    }


                    // Handle date fields with validation
                    $expires_at = '';
                    if ( isset( $details_info['expires'] ) && is_string( $details_info['expires'] ) ) {
                        $expires_raw = sanitize_text_field( $details_info['expires'] );
                        if ( strtotime( $expires_raw ) !== false ) {
                            $expires_at = $expires_raw;
                        }
                    }
                    if ( empty( $expires_at ) ) {
                        $expires_at = gmdate( 'Y-m-d H:i:s', strtotime( '+1 year' ) );
                    }

                    // Handle download_info array safely
                    $download_info = array();
                    if ( isset( $verification_data['download_info'] ) && is_array( $verification_data['download_info'] ) ) {
                        $allowed_keys = array( 'token', 'nonce', 'expires' );
                        foreach ( $allowed_keys as $key ) {
                            if ( isset( $verification_data['download_info'][$key] ) && is_string( $verification_data['download_info'][$key] ) ) {
                                $download_info[$key] = sanitize_text_field( $verification_data['download_info'][$key] );
                            }
                        }
                    }

                    // debug log removed for production

                    // Extract additional fields from details_info
                    $subscription_id = '';
                    if ( isset( $details_info['subscription_key'] ) && is_string( $details_info['subscription_key'] ) ) {
                        $subscription_id = sanitize_text_field( $details_info['subscription_key'] );
                    }

                    $customer_id = '';
                    if ( isset( $details_info['customer_id'] ) && is_string( $details_info['customer_id'] ) ) {
                        $customer_id = sanitize_text_field( $details_info['customer_id'] );
                    }

                    // Extract subscription creation date from API (unix timestamp)
                    $subscription_creation = '';
                    if ( isset( $details_info['current_subscription_start'] ) && is_numeric( $details_info['current_subscription_start'] ) ) {
                        $subscription_creation = gmdate( 'Y-m-d H:i:s', absint( $details_info['current_subscription_start'] ) );
                    } elseif ( isset( $details_info['plan_status_since'] ) && is_string( $details_info['plan_status_since'] ) ) {
                        $parsed_date = strtotime( $details_info['plan_status_since'] );
                        if ( false !== $parsed_date ) {
                            $subscription_creation = gmdate( 'Y-m-d H:i:s', $parsed_date );
                        }
                    }

                    // Extract plan brand name (e.g., "Cerise")
                    $subscription_name = '';
                    if ( isset( $details_info['plan_brand_name'] ) && is_string( $details_info['plan_brand_name'] ) ) {
                        $subscription_name = sanitize_text_field( $details_info['plan_brand_name'] );
                    }

                    // Extract events allowance for immediate usage data seeding
                    $events_allowance = 0;
                    if ( isset( $details_info['events_allowance'] ) && is_numeric( $details_info['events_allowance'] ) ) {
                        $events_allowance = absint( $details_info['events_allowance'] );
                    }

                    // Save subscription data to database as option for premium installation
                    $subscription_option = array(
                        'status'            => 'active',
                        'subscription_type' => $subscription_type,
                        'plan_type'         => $plan_type,
                        'plan'              => $subscription_type, // Legacy field for backwards compatibility
                        'expires_at'        => $expires_at,
                        'subscription_id'   => $subscription_id,
                        'customer_id'       => $customer_id,
                        'created_at'        => ! empty( $subscription_creation ) ? $subscription_creation : current_time( 'mysql' ),
                        'subscription_name' => $subscription_name,
                        'events_allowance'  => $events_allowance,
                        'last_synced'       => current_time('mysql'),
                        'download_info'     => $download_info  // Package installer needs this!
                    );

                    // Update the inpipe_subscription option
                    update_option('inpipe_subscription', $subscription_option);

                    // Seed outPIPE entitlement data from verify-subscription response.
                    // Premium webhook (subscription.updated) will overwrite once it fires,
                    // but this ensures inpipe_outpipe_data exists immediately on activation.
                    update_option( 'inpipe_outpipe_data', array(
                        'outpipes_limit'           => absint( $details_info['outpipes_limit'] ?? 0 ),
                        'outpipes_addon_count'     => absint( $details_info['outpipes_addon_count'] ?? 0 ),
                        'outpipes_addon_limit'     => absint( $details_info['outpipes_addon_limit'] ?? 0 ),
                        'outpipes_addon_available' => filter_var( $details_info['outpipes_addon_available'] ?? false, FILTER_VALIDATE_BOOLEAN ),
                        'updated_at'               => current_time( 'mysql', true ),
                    ), false );

                    // debug log removed for production

                    // Return validated and sanitized subscription data
                    return array(
                        'success'               => true,
                        'subscription_type'     => $subscription_type,
                        'plan_type'             => $plan_type,
                        'plan'                  => $subscription_type, // Legacy field
                        'subscription_id'       => $subscription_id,
                        'customer_id'           => $customer_id,
                        'expires'               => $expires_at,
                        'subscription_creation' => ! empty( $subscription_creation ) ? $subscription_creation : current_time( 'mysql' ),
                        'subscription_name'     => $subscription_name,
                        'events_allowance'      => $events_allowance,
                        'download_info'         => $download_info
                    );

                case 429:
                    return new WP_Error( 'rate_limited', __( 'Too many verification attempts. Please wait a moment and try again.', 'inpipe-by-seresa' ), array( 'status' => 429 ) );

                case 403:
                    return new WP_Error( 'subscription_forbidden', __( 'Subscription key is invalid or not authorized for this domain', 'inpipe-by-seresa' ), array( 'status' => 403 ) );
                
                case 404:
                    return new WP_Error( 'subscription_not_found', __( 'Subscription not found. Please check your subscription key.', 'inpipe-by-seresa' ), array( 'status' => 404 ) );
                
                case 500:
                    return new WP_Error( 'verification_server_error', __( 'Verification service is temporarily unavailable. Please try again later.', 'inpipe-by-seresa' ), array( 'status' => 502 ) );
                
                default:
                    // translators: %s: HTTP response code from the verification server 
                    return new WP_Error( 'unexpected_response', sprintf( __( 'Unexpected response from verification service (Code: %s)', 'inpipe-by-seresa' ), $response_code ), array( 'status' => 502 ) );
            }

        } catch ( Exception $e ) {
            inpipe_debug_log( 'Exception during verification: ' . $e->getMessage() );
            return new WP_Error(
                'verification_exception',
                // translators: %s: the exception message encountered during verification
                sprintf( __( 'An error occurred during verification: %s', 'inpipe-by-seresa' ), $e->getMessage() ),
                array( 'status' => 500 )
            );
        }
    }

    /**
     * Perform actions after subscription is verified
     *
     * @since 1.0.0
     * @param array $subscription_data The subscription data.
     * @return void
     */
    public function after_subscription_verified( $subscription_data ) {
        // Clear any cached subscription data
        wp_cache_delete( 'inpipe_subscription_status', 'inpipe' );

        // Trigger hooks for other plugins/themes
        do_action( 'inpipe_subscription_verified', $subscription_data );
        // debug log removed for production

        // Send notification email to admin
        $admin_email = get_bloginfo( 'admin_email' );
        $subject = sprintf( 
            // translators: %s: the site name where the subscription was verified
            __( 'Subscription Verified - %s', 'inpipe-by-seresa' ), 
            get_bloginfo( 'name' ) 
        );

        $message = sprintf(
            __(
                "A subscription has been verified for %1\$s.\n\nPlan: %2\$s\nExpires: %3\$s\n\nThank you for using our service!",
                'inpipe-by-seresa'
            ),
            home_url(),
            ucfirst( $subscription_data['plan'] ),
            $subscription_data['expires']
        );

        wp_mail( $admin_email, $subject, $message );
    }

    /**
     * Get features for a specific plan
     *
     * @since 1.0.0
     * @param string $plan Plan name.
     * @return array Array of features for the plan.
     */
    public function get_plan_features( $plan ) {
        $features = array(
            'free' => array(
                'basic_analytics' => true,
                'basic_support'   => true,
                'api_access'      => false,
                'premium_addons'  => false,
                'priority_support' => false,
            ),
            'pro' => array(
                'basic_analytics' => true,
                'basic_support'   => true,
                'api_access'      => true,
                'premium_addons'  => true,
                'priority_support' => false,
            ),
            'business' => array(
                'basic_analytics'   => true,
                'basic_support'     => true,
                'api_access'        => true,
                'premium_addons'    => true,
                'priority_support'  => true,
            )
        );

        return isset( $features[ $plan ] ) ? $features[ $plan ] : $features['free'];
    }

    /**
     * Downgrade user capabilities when subscription ends/cancels
     *
     * @since 1.0.0
     * @return void
     */
    public function downgrade_user_capabilities() {
        // Remove premium capabilities from all users
        $users = get_users( array( 'fields' => 'ID' ) );
        foreach ( $users as $user_id ) {
            $user = get_user_by( 'id', $user_id );
            if ( $user ) {
                // Remove premium capabilities
                $user->remove_cap( 'inpipe_premium_access' );
                $user->remove_cap( 'inpipe_advanced_features' );
            }
        }

        // Clear any cached capabilities
        wp_cache_flush();

        do_action( 'inpipe_capabilities_downgraded' );
    }
}
