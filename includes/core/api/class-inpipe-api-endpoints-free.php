<?php
/**
 * InPipe API Endpoints Free Version.
 *
 * Handles all REST API routes and endpoints for the free version of the plugin.
 *
 * @package InPipe
 * @author Seresa
 * @license GPL-2.0+
 * @since 1.0.0
 * @since 1.0.5 Added 'trialing' status support for trial subscriptions.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class InPipe_API_Endpoints_Free.
 *
 * Manages all REST API endpoints for the free version of inPIPE plugin.
 *
 * @since 1.0.0
 */
class InPipe_API_Endpoints_Free extends InPipe_API_Endpoints_Base {

	/**
	 * Logger instance.
	 *
	 * @since 1.0.0
	 * @var InPipe_Logger
	 */
	protected $logger;

	/**
	 * Settings Manager instance.
	 *
	 * @since 1.0.0
	 * @var InPipe_Settings_Manager
	 */
	protected $settings_manager;

	/**
	 * WordPress Filesystem instance.
	 *
	 * @since 1.0.0
	 * @var WP_Filesystem_Base
	 */
	protected $wp_filesystem;

	/**
	 * Initialize WordPress Filesystem
	 *
	 * @since 1.0.0
	 * @return bool True if filesystem is available, false otherwise.
	 */
	private function init_wp_filesystem() {
		if ( ! $this->wp_filesystem ) {
			global $wp_filesystem;

			if ( ! $wp_filesystem ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				WP_Filesystem();
			}

			$this->wp_filesystem = $wp_filesystem;
		}

		return $this->wp_filesystem instanceof WP_Filesystem_Base;
	}

	/**
	 * Validate nonce from request header
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|true Response on failure, true on success.
	 */
	private function validate_nonce( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );

		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return $this->create_response(
				false,
				null,
				__( 'Invalid or missing security token.', 'inpipe-by-seresa' ),
				401
			);
		}
		return true;
	}

	/**
	 * Validate both permissions and nonce
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|true Response on failure, true on success.
	 */
	private function validate_admin_request( WP_REST_Request $request ) {
		// Check permissions first
		if ( ! current_user_can( 'manage_options' ) ) {
			return $this->create_response(
				false,
				null,
				__( 'You do not have permission to access this endpoint.', 'inpipe-by-seresa' ),
				403
			);
		}

		// Then validate nonce
		return $this->validate_nonce( $request );
	}

	/**
	 * Validate public UTM decode requests with rate limiting.
	 *
	 * This method serves as a permission callback for the public UTM decode endpoint,
	 * applying rate limiting to prevent abuse while allowing legitimate public access.
	 * Uses the existing rate limiting infrastructure from the parent base class.
	 *
	 * @since 1.0.1
	 *
	 * @param WP_REST_Request $request The REST request object containing request data.
	 *
	 * @return bool|WP_Error True if the request is allowed to proceed, WP_Error object
	 *                       if the request should be blocked due to rate limiting or
	 *                       other validation failures.
	 *
	 * @see InPipe_API_Endpoints_Base::apply_rate_limit() For the underlying rate limiting logic.
	 */
	public function validate_public_utm_request( $request ) {
		// Skip rate limiting if this coded token's result is already cached — the same
		// token always decodes to the same params, so a cached decode costs nothing
		// server-side (handle_utm_decode() serves it straight from the transient). The
		// cache suffix is built by the shared helper so this bypass and the cached
		// response always agree (custom keys cache per key+value, legacy per key).
		$utm_key      = sanitize_text_field( $request->get_param( 'utm_key' ) ?? '' );
		$utm_value    = sanitize_text_field( $request->get_param( 'utm_value' ) ?? '' );
		$cache_suffix = $this->build_decode_cache_suffix( $utm_key, $utm_value );
		if ( $utm_key && false !== get_transient( 'inpipe_utm_decoded_' . $cache_suffix ) ) {
			return true;
		}

		$rate_check = $this->apply_rate_limit( 'utm_decode', 200 ); // 200 uncached requests per hour per IP

		if ( is_wp_error( $rate_check ) ) {
			return $rate_check;
		}

		return true;
	}

	/**
	 * Build the decode cache-key suffix for a coded token.
	 *
	 * Legacy u#### tokens cache per key (the key is the record). Custom keys cache
	 * per (key, value), because one custom key backs many records distinguished only
	 * by their value. This is the single source of truth shared by the decode handler
	 * and the rate-limit permission callback, so the bypass and the cached response
	 * can never diverge.
	 *
	 * @since 2.1.0
	 * @param string $utm_key   Token key name.
	 * @param string $utm_value Token value (used only for a registered custom key with a non-empty value).
	 * @return string Suffix to append to the 'inpipe_utm_decoded_' transient prefix.
	 */
	private function build_decode_cache_suffix( $utm_key, $utm_value ) {
		if ( '' !== (string) $utm_key
			&& '' !== (string) $utm_value
			&& in_array( $utm_key, InPipe_UTM_Decoder::get_custom_keys(), true ) ) {
			return $utm_key . '_' . $utm_value;
		}
		return (string) $utm_key;
	}

	/**
	 * Handle subscription status request
	 *
	 * @since 1.0.0
	 * @since 1.0.3 Updated to use new field names (subscription_type, plan_type, expires_at).
	 * @since 1.0.5 Added 'trialing' to valid active statuses for trial subscriptions.
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error Response object.
	 */
	public function handle_subscription_status( WP_REST_Request $request ) {
		// Validate admin request (permissions and nonce)
		$validation = $this->validate_admin_request( $request );
		if ( true !== $validation ) {
			return $validation;
		}

		try {
			// Get subscription data from options
			$subscription = get_option( 'inpipe_subscription', array() );

			// Default status
			$subscription_type = ! empty( $subscription['subscription_type'] ) ? $subscription['subscription_type'] : ( ! empty( $subscription['plan'] ) ? $subscription['plan'] : 'free' );
			$status            = array(
				'is_active'         => ! empty( $subscription['status'] ) && in_array( $subscription['status'], array( 'active', 'trialing' ), true ),
				'expires'           => ! empty( $subscription['expires_at'] ) ? $subscription['expires_at'] : ( ! empty( $subscription['expires'] ) ? $subscription['expires'] : null ),
				'subscription_type' => $subscription_type,
				'plan_type'         => ! empty( $subscription['plan_type'] ) ? $subscription['plan_type'] : '',
				'plan'              => $subscription_type, // Legacy field
				'features'          => $this->subscription_manager->get_plan_features( $subscription_type ),
				'subscription_id'   => ! empty( $subscription['subscription_id'] ) ? $subscription['subscription_id'] : '',
				'customer_id'       => ! empty( $subscription['customer_id'] ) ? $subscription['customer_id'] : '',
			);

			// Check if subscription is expired
			if ( ! empty( $status['expires'] ) && strtotime( $status['expires'] ) < time() ) {
				$status['is_active'] = false;
			}

			return $this->create_response(
				true,
				$status,
				__( 'Subscription status retrieved successfully', 'inpipe-by-seresa' ),
				200
			);
		} catch ( Exception $e ) {
			inpipe_debug_log( 'Subscription status error: ' . $e->getMessage() );
			return $this->create_response(
				false,
				null,
				__( 'Failed to fetch subscription status', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Handle subscription verification request
	 *
	 * @since 1.0.0
	 * @since 1.0.3 Updated to use new field names from verify_subscription_with_service().
	 * @since 1.0.5 Added 'trialing' to valid active statuses for trial subscriptions.
	 * @since 2.0.0 Save subscription_creation, subscription_name to pluginsettings; seed events_allowance to usage data.
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error Response object.
	 */
	public function handle_subscription_verify( WP_REST_Request $request ) {
		// Validate admin request (permissions and nonce)
		$validation = $this->validate_admin_request( $request );
		if ( true !== $validation ) {
			return $validation;
		}

		try {
			// Get verification code from request
			$code = sanitize_text_field( $request->get_param( 'subscription_code' ) );

			if ( empty( $code ) ) {
				return $this->create_response(
					false,
					null,
					__( 'Subscription verification code is required', 'inpipe-by-seresa' ),
					400
				);
			}

			// Delegate to subscription manager
			$verification_result = $this->subscription_manager->verify_subscription_with_service( $code );

			if ( is_wp_error( $verification_result ) ) {
				$error_message = $verification_result->get_error_message();
				$error_data    = $verification_result->get_error_data();
				$status_code   = isset( $error_data['status'] ) ? $error_data['status'] : 500;

				return $this->create_response(
					false,
					null,
					$error_message,
					$status_code
				);
			}

			// Update subscription status in options
			$subscription_data = array(
				'status'                => 'active',
				'subscription_type'     => $verification_result['subscription_type'],
				'plan_type'             => $verification_result['plan_type'],
				'plan'                  => $verification_result['plan'], // Legacy field
				'subscription_id'       => $verification_result['subscription_id'],
				'customer_id'           => $verification_result['customer_id'],
				'expires'               => $verification_result['expires'],
				'verified_at'           => current_time( 'mysql' ),
				'download_info'         => $verification_result['download_info'] ?? array(),
				// 1.1.2 fields consumed below (subscription_creation/name to settings,
				// events_allowance seeded into usage data). Must be carried through here
				// or those persistence steps silently no-op.
				'subscription_creation' => $verification_result['subscription_creation'] ?? '',
				'subscription_name'     => $verification_result['subscription_name'] ?? '',
				'events_allowance'      => $verification_result['events_allowance'] ?? 0,
			);

			// Store subscription key in settings table
			$settings_manager = new InPipe_Settings_Manager();
			// Validate required subscription data
			if ( empty( $subscription_data ) || ! is_array( $subscription_data ) ) {
				// debug log removed for production
				return new WP_Error(
					'missing_subscription_data',
					__( 'No subscription data received', 'inpipe-by-seresa' ),
					array( 'status' => 400 )
				);
			}

			// Validate required fields
			$required_fields = array( 'plan', 'status', 'expires' );
			$missing_fields  = array_diff( $required_fields, array_keys( array_filter( $subscription_data ) ) );

			if ( ! empty( $missing_fields ) ) {
				// debug log removed for production

				return new WP_Error(
					'missing_required_fields',
					sprintf(
						// translators: %s is the raw response body returned from the verification service.
						__( 'Missing required subscription fields: %s', 'inpipe-by-seresa' ),
						implode( ', ', $missing_fields )
					),
					array(
						'status'         => 400,
						'missing_fields' => $missing_fields,
					)
				);
			}

			// Only mark as active if the subscription is actually active/trialing and not expired
			$is_active           = in_array( $subscription_data['status'], array( 'active', 'trialing' ), true );
			$is_expired          = ! empty( $subscription_data['expires'] ) && ( time() > strtotime( $subscription_data['expires'] ) );
			$subscription_status = ( $is_active && ! $is_expired ) ? $subscription_data['status'] : 'inactive';

			// debug log removed for production

			// Store the subscription data
			$settings_manager->update_setting( 'subscription_key', $code );
			$settings_manager->update_setting( 'subscription_status', $subscription_status );
			$settings_manager->update_setting( 'subscription_type', $subscription_data['plan'] );
			$settings_manager->update_setting( 'subscription_expiry', $subscription_data['expires'] );

			// Store subscription creation date (when the subscription started)
			if ( ! empty( $subscription_data['subscription_creation'] ) ) {
				$settings_manager->update_setting( 'subscription_creation', $subscription_data['subscription_creation'] );
			}

			// Store subscription name (plan brand name, e.g., "Cerise")
			if ( ! empty( $subscription_data['subscription_name'] ) ) {
				$settings_manager->update_setting( 'subscription_name', $subscription_data['subscription_name'] );
			}

			// Seed usage data so the UI has events_allowance immediately (before first webhook)
			if ( ! empty( $subscription_data['events_allowance'] ) ) {
				$existing_usage = get_option( 'inpipe_usage_data', array() );
				if ( empty( $existing_usage['events_allowance'] ) ) {
					$existing_usage['events_allowance']       = $subscription_data['events_allowance'];
					$existing_usage['events_used_this_month'] = $existing_usage['events_used_this_month'] ?? 0;
					$existing_usage['events_remaining']       = $subscription_data['events_allowance'] - ( $existing_usage['events_used_this_month'] ?? 0 );
					update_option( 'inpipe_usage_data', $existing_usage, false );
				}
			}

			// Store the full subscription data with timestamp
			$subscription_data['last_verified'] = current_time( 'mysql' );
			update_option( 'inpipe_subscription', $subscription_data, false );
			update_option( 'inpipe_license_status', 'valid', false );

			// Clear any feature/premium caches
			wp_cache_delete( 'inpipe_feature_cache', 'inpipe' );
			wp_cache_delete( 'inpipe_premium_status', 'inpipe' );

			// Trigger any post-verification actions
			$this->subscription_manager->after_subscription_verified( $subscription_data );

			// Update premium status via Status Manager
			if ( class_exists( 'InPipe_Status_Manager' ) ) {
				// debug log removed for production

				InPipe_Status_Manager::on_subscription_changed();
			}

			return $this->create_response(
				true,
				array(
					'status'            => 'verified',
					'subscription_type' => $subscription_data['subscription_type'],
					'plan_type'         => $subscription_data['plan_type'],
					'plan'              => $subscription_data['plan'],
					'expires'           => $subscription_data['expires'],
					'download_info'     => $subscription_data['download_info'],
				),
				__( 'Subscription verified successfully', 'inpipe-by-seresa' ),
				200
			);
		} catch ( Exception $e ) {
			inpipe_debug_log( 'Subscription verification error: ' . $e->getMessage() );
			return $this->create_response(
				false,
				null,
				__( 'Failed to verify subscription', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Handle subscription webhook
	 *
	 * Routes webhook requests to Premium plugin for processing.
	 * Authentication is done via HMAC signature verification in Premium handler,
	 * not via WordPress nonces (external webhooks don't have nonces).
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Updated to use Status Manager for premium detection.
	 * @since 1.0.4 Simplified to use action hook pattern for Premium delegation.
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error Response object.
	 */
	public function handle_subscription_webhook( WP_REST_Request $request ) {
		try {
			$payload      = $request->get_body();
			$signature    = $request->get_header( 'X-Webhook-Signature' );
			$event_type   = $request->get_header( 'X-Event-Type' );
			$payload_data = $request->get_json_params();

			// debug log removed for production

			// Reject unsigned webhooks before doing any work. Actual HMAC verification
			// happens in the Premium handler, but an unsigned request can never be
			// authentic, so fail fast here without delegating.
			if ( empty( $signature ) ) {
				// debug log removed for production

				return new WP_REST_Response(
					array( 'error' => 'Missing signature' ),
					401
				);
			}

			// Check if Premium is active
			if ( ! InPipe_Status_Manager::inpipe_is_premium_active() ) {
				// debug log removed for production

				return new WP_REST_Response(
					array( 'error' => 'Premium not available' ),
					503
				);
			}

			// Delegate to Premium via action hook
			// Premium plugin hooks into this: add_action('inpipe_process_webhook', [$this, 'process_webhook'], 10, 3)
			do_action( 'inpipe_process_webhook', $event_type, $payload_data, $signature );

			return new WP_REST_Response(
				array(
					'success' => true,
					'message' => __( 'Webhook processed successfully', 'inpipe-by-seresa' ),
					'event'   => $event_type,
				),
				200
			);

		} catch ( Exception $e ) {
			// debug log removed for production

			return new WP_REST_Response(
				array( 'error' => 'Webhook processing failed' ),
				500
			);
		}
	}

	/**
	 * Singleton instance of the API endpoints handler.
	 *
	 * @since 1.0.0
	 * @var InPipe_API_Endpoints_Free
	 */
	private static $instance = null;

	/**
	 * UTM Decoder instance.
	 *
	 * @since 1.0.0
	 * @var InPipe_UTM_Decoder
	 */
	private $utm_decoder;

	/**
	 * Subscription Manager instance.
	 *
	 * @since 1.0.0
	 * @var InPipe_Subscription_Manager
	 */
	private $subscription_manager;

	/**
	 * Install Manager instance.
	 *
	 * @since 1.0.0
	 * @var InPipe_Install_Manager
	 */
	private $install_manager;

	/**
	 * Get singleton instance of the API endpoints handler.
	 *
	 * @since 1.0.0
	 * @return InPipe_API_Endpoints_Free Instance of the API endpoints handler.
	 * @throws \Exception If initialization fails.
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Protected constructor to prevent direct instantiation and allow inheritance.
	 *
	 * @since 1.0.0
	 * @since 1.0.2 Changed from private to protected to allow inheritance
	 */
	protected function __construct() {
		parent::__construct();

		inpipe_debug_log( 'Initializing Free API Endpoints' );

		// Initialize WordPress Filesystem
		$this->init_wp_filesystem();

		// Initialize UTM decoder
		$this->utm_decoder = InPipe_UTM_Decoder::get_instance();

		// Initialize managers
		$this->subscription_manager = new InPipe_Subscription_Manager();
		$this->install_manager      = new InPipe_Install_Manager();

		// Initialize logger and settings manager
		if ( class_exists( 'InPipe_Logger' ) ) {
			try {
				$this->logger = new InPipe_Logger();
			} catch ( Exception $e ) {
				inpipe_debug_log( 'Failed to initialize Logger: ' . $e->getMessage() );
				$this->logger = null;
			}
		}

		if ( class_exists( 'InPipe_Settings_Manager' ) ) {
			$this->settings_manager = new InPipe_Settings_Manager();
		}

		if ( $this->logger ) {
			$this->logger->log( 'info', 'api_endpoints_free_init', 'Free API Endpoints initialized' );
		}
		inpipe_debug_log( 'Free API Endpoints Initialized Successfully' );
	}

	/**
	 * Handle premium continue action
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response Response object.
	 */
	public function handle_premium_continue( WP_REST_Request $request ) {
		$validation = $this->validate_admin_request( $request );
		if ( true !== $validation ) {
			return $validation;
		}

		try {
			$current_user_id = get_current_user_id();
			if ( ! $current_user_id ) {
				return $this->create_response(
					false,
					null,
					__( 'User must be logged in to continue premium workflow.', 'inpipe-by-seresa' ),
					403
				);
			}

			$step = sanitize_text_field( $request->get_param( 'step' ) );
			if ( empty( $step ) ) {
				return $this->create_response(
					false,
					null,
					__( 'Missing workflow step.', 'inpipe-by-seresa' ),
					400
				);
			}

			update_user_meta( $current_user_id, 'inpipe_premium_workflow_step', $step );

			return $this->create_response(
				true,
				array( 'step' => $step ),
				__( 'Premium workflow step updated successfully', 'inpipe-by-seresa' ),
				200
			);
		} catch ( Exception $e ) {
			inpipe_debug_log( 'Premium continue error: ' . $e->getMessage() );
			return $this->create_response(
				false,
				null,
				__( 'Failed to update premium workflow step', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Handle premium integration check.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Updated to use inpipe_is_premium_active() for premium detection.
	 *              Updated to use Status Manager for premium detection.
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response Response object.
	 */
	public function handle_premium_integration( WP_REST_Request $request ) {
		$validation = $this->validate_admin_request( $request );
		if ( true !== $validation ) {
			return $validation;
		}

		try {
			// Use Status Manager for premium detection
			$integrated = InPipe_Status_Manager::inpipe_is_premium_active();

			// debug log removed for production

			return $this->create_response(
				true,
				array( 'integrated' => $integrated ),
				__( 'Premium integration status retrieved successfully', 'inpipe-by-seresa' ),
				200
			);
		} catch ( Exception $e ) {
			inpipe_debug_log( 'Premium integration error: ' . $e->getMessage() );
			return $this->create_response(
				false,
				null,
				__( 'Failed to check premium integration status', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Handle premium capability check
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response Response object.
	 */
	public function handle_premium_capability( WP_REST_Request $request ) {
		$validation = $this->validate_admin_request( $request );
		if ( true !== $validation ) {
			return $validation;
		}

		try {
			$current_user = wp_get_current_user();
			// 'inpipe_premium_access' is a custom capability granted by the Premium plugin.
			// phpcs:ignore WordPress.WP.Capabilities.Unknown -- Custom plugin capability, not a core cap.
			$has_capability = user_can( $current_user, 'inpipe_premium_access' );

			return $this->create_response(
				true,
				array( 'has_capability' => $has_capability ),
				__( 'Premium capability status retrieved successfully', 'inpipe-by-seresa' ),
				200
			);
		} catch ( Exception $e ) {
			inpipe_debug_log( 'Premium capability error: ' . $e->getMessage() );
			return $this->create_response(
				false,
				null,
				__( 'Failed to check premium capability status', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Handle premium status check
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error Response object.
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Updated to use the new 3-state premium detection system.
	 */
	public function handle_premium_status( WP_REST_Request $request ) {
		$validation = $this->validate_admin_request( $request );
		if ( true !== $validation ) {
			return $validation;
		}

		try {
			// debug log removed for production

			// Use the new 3-state premium detection system
			$premium_state = InPipe_Status_Manager::inpipe_get_premium_state()->value;

			// Get subscription data from options for additional details
			$subscription = get_option( 'inpipe_subscription', array() );

			$plan              = '';
			$expires           = '';
			$features          = array();
			$has_subscription  = InPipe_Status_Manager::inpipe_has_premium_subscription();
			$is_premium_active = InPipe_Status_Manager::inpipe_is_premium_active();

			// Get details from subscription data if available
			if ( ! empty( $subscription ) && is_array( $subscription ) ) {
				if ( isset( $subscription['plan'] ) && ! empty( $subscription['plan'] ) ) {
					$plan = sanitize_text_field( $subscription['plan'] );
				}

				if ( isset( $subscription['expires'] ) && ! empty( $subscription['expires'] ) ) {
					$expires = sanitize_text_field( $subscription['expires'] );
				}

				if ( isset( $subscription['features'] ) && is_array( $subscription['features'] ) ) {
					$features = array_map( 'sanitize_text_field', $subscription['features'] );
				}
			}

			// debug log removed for production

			// Build status response with new 3-state system
			$status_data = array(
				// Legacy field for backward compatibility
				'is_premium'        => $is_premium_active,

				// New 3-state fields
				'premium_state'     => $premium_state,
				'has_subscription'  => $has_subscription,
				'is_premium_active' => $is_premium_active,

				// Additional subscription details
				'plan'              => $plan,
				'expires'           => $expires,
				'features'          => $features,

				// For debugging - what needs to be done
				'needs_install'     => ( 'subscription_active' === $premium_state ),
				'ready_to_use'      => ( 'premium_active' === $premium_state ),
			);

			return $this->create_response(
				true,
				$status_data,
				__( 'Premium status retrieved successfully', 'inpipe-by-seresa' ),
				200
			);
		} catch ( Exception $e ) {
			// debug log removed for production
			return $this->create_response(
				false,
				null,
				__( 'Failed to fetch premium status', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Handle premium installation
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Now uses seamless installation flow via install_premium_package().
	 *              Removed separate validation step as it's handled internally.
	 *              Updated to use Status Manager for premium detection.
	 *              Updated to use the new 3-state premium detection system.
	 * @since 2.0.0 Added 'update' parameter to allow re-installation for premium updates.
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response Response object.
	 */
	public function handle_premium_install( WP_REST_Request $request ) {
		$validation = $this->validate_admin_request( $request );
		if ( true !== $validation ) {
			return $validation;
		}

		try {
			// debug log removed for production

			// Check premium state first to avoid unnecessary work
			$premium_state    = InPipe_Status_Manager::inpipe_get_premium_state()->value;
			$has_subscription = InPipe_Status_Manager::inpipe_has_premium_subscription();

			// debug log removed for production

			// If already fully installed and not an update request, return success immediately.
			// When 'update' param is true, we allow re-installation to apply the latest premium files.
			$is_update_request = ! empty( $request->get_param( 'update' ) );

			if ( 'premium_active' === $premium_state && ! $is_update_request ) {
				// debug log removed for production

				return $this->create_response(
					true,
					array(
						'installed' => true,
						'activated' => true,
						'message'   => __( 'Premium features are already installed and active.', 'inpipe-by-seresa' ),
					),
					__( 'Premium features are already installed and active.', 'inpipe-by-seresa' ),
					200
				);
			}

			// debug log removed for production

			// Check subscription first
			if ( ! $has_subscription ) {
				// debug log removed for production

				return $this->create_response(
					false,
					null,
					__( 'No active subscription found. Please verify your subscription first.', 'inpipe-by-seresa' ),
					400
				);
			}

			// Get subscription data for logging and updating later
			$subscription = get_option( 'inpipe_subscription', array() );

			// Check installer availability
			if ( ! class_exists( 'InPipe_Package_Installer' ) ) {
				// debug log removed for production

				return $this->create_response(
					false,
					null,
					__( 'Premium installer not available. Please contact support.', 'inpipe-by-seresa' ),
					503
				);
			}

			// Run installation or update
			$installer = InPipe_Package_Installer::get_instance();

			// debug log removed for production

			$result = $installer->install_premium_package( $is_update_request );

			if ( is_wp_error( $result ) ) {
				// debug log removed for production

				return $this->create_response(
					false,
					null,
					$result->get_error_message(),
					500
				);
			}

			// Clear WordPress object cache BEFORE updating assets version
			// This ensures the new version is written fresh without interference
			wp_cache_flush();

			// Update assets version to force cache refresh across all browsers and caching layers
			// Using autoload=true ensures the option is loaded with other autoloaded options
			// and avoids stale reads from object cache on heavily cached setups
			$new_assets_version = time();
			update_option( 'inpipe_assets_version', $new_assets_version, true );

			// Mark installation as complete in subscription data
			if ( ! empty( $subscription ) && is_array( $subscription ) ) {
				$subscription['installed']    = true;
				$subscription['installed_at'] = current_time( 'mysql' );
				update_option( 'inpipe_subscription', $subscription, false );

				// debug log removed for production
			}

			// Verify installation success by checking state again
			$new_premium_state = InPipe_Status_Manager::inpipe_get_premium_state()->value;

			// debug log removed for production

			$success_message = __( 'Premium package successfully installed.', 'inpipe-by-seresa' );

			if ( 'premium_active' !== $new_premium_state ) {
				// Something went wrong but no error was thrown
				// debug log removed for production

				$success_message = __( 'Installation completed, but activation may require a page reload.', 'inpipe-by-seresa' );
			}

			return $this->create_response(
				true,
				array(
					'installed'       => true,
					'activated'       => ( 'premium_active' === $new_premium_state ),
					'message'         => $success_message,
					'premium_state'   => $new_premium_state,
					'safe_to_refresh' => true,
					'require_refresh' => true,
				),
				$success_message,
				200
			);

		} catch ( Exception $e ) {
			// debug log removed for production

			return $this->create_response(
				false,
				null,
				__( 'Failed to install premium plugin', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Handle premium installation status check
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Updated to use Status Manager for unified premium detection.
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response Response object.
	 */
	public function handle_premium_install_status( WP_REST_Request $request ) {
		$validation = $this->validate_admin_request( $request );
		if ( true !== $validation ) {
			return $validation;
		}

		try {
			// debug log removed for production

			// Initialize filesystem if not already done
			if ( ! $this->init_wp_filesystem() ) {
				return $this->create_response(
					false,
					null,
					__( 'WordPress filesystem is not available', 'inpipe-by-seresa' ),
					500
				);
			}

			$subscription       = get_option( 'inpipe_subscription', array() );
			$is_installed_in_db = ! empty( $subscription ) && is_array( $subscription ) && ! empty( $subscription['installed'] );

			$is_installed = false;
			$is_activated = false;

			// Check for premium indicators using WP filesystem
			$premium_indicators = array(
				plugin_dir_path( INPIPE_FILE ) . 'includes/premium',
				plugin_dir_path( INPIPE_FILE ) . 'src/premium',
			);

			$found_indicators = array();
			foreach ( $premium_indicators as $path ) {
				if ( $this->wp_filesystem->exists( $path ) ) {
					$found_indicators[] = basename( $path );
				}
			}

			// Use Status Manager for unified premium detection
			$is_premium_active = InPipe_Status_Manager::inpipe_is_premium_active();

			// debug log removed for production

			// Check settings flag
			$settings_manager = new InPipe_Settings_Manager();
			$settings         = $settings_manager->get_all_settings();
			$has_premium_flag = ! empty( $settings['has_premium'] ) || ! empty( $settings['subscription_key'] );

			$is_installed = (
				count( $found_indicators ) >= 1 ||
				( $is_premium_active && ( count( $found_indicators ) > 0 || $has_premium_flag ) ) ||
				$is_installed_in_db
			);

			$is_activated = $is_installed;

			$plugin_details = array();
			if ( $is_installed ) {
				$plugin_details = array(
					'name'        => 'InPIPE Premium',
					'version'     => ! empty( $subscription['version'] ) ? sanitize_text_field( $subscription['version'] ) : '1.0.0',
					'description' => 'Premium features for InPIPE by Seresa',
					'author'      => 'Seresa',
					'integrated'  => true,
					'indicators'  => $found_indicators,
				);
			}

			$message = $is_installed
				? __( 'Premium features are integrated.', 'inpipe-by-seresa' )
				: __( 'Premium features are not integrated.', 'inpipe-by-seresa' );

			return $this->create_response(
				true,
				array(
					'installed'  => $is_installed,
					'activated'  => $is_activated,
					'integrated' => $is_installed,
					'details'    => $plugin_details,
					'indicators' => $found_indicators,
					'progress'   => $is_installed ? 100 : 90,
				),
				$message
			);
		} catch ( Exception $e ) {
			// debug log removed for production
			return $this->create_response(
				false,
				null,
				__( 'Error checking premium integration status.', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Handle backup creation
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Updated to use Status Manager for unified premium detection.
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response Response object.
	 */
	public function handle_backup_create( WP_REST_Request $request ) {
		$validation = $this->validate_admin_request( $request );
		if ( true !== $validation ) {
			return $validation;
		}

		try {
			// debug log removed for production

			if ( ! InPipe_Status_Manager::inpipe_is_premium_active() || ! class_exists( 'InPipe_Backup_Manager' ) ) {
				// debug log removed for production
				return $this->create_response(
					false,
					null,
					__( 'Backup functionality not available', 'inpipe-by-seresa' ),
					503
				);
			}
			$backup_manager = InPipe_Backup_Manager::get_instance();
			$result         = $backup_manager->create_backup();

			if ( is_wp_error( $result ) ) {
				return $this->create_response(
					false,
					null,
					$result->get_error_message(),
					500
				);
			}

			return $this->create_response(
				true,
				array( 'backup_location' => $result ),
				__( 'Backup created successfully', 'inpipe-by-seresa' ),
				200
			);
		} catch ( Exception $e ) {
			// debug log removed for production
			return $this->create_response(
				false,
				null,
				__( 'Failed to create backup', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Handle backup restoration
	 *
	 * @since 1.0.0
	 * @since 1.0.1 Updated to use Status Manager for unified premium detection.
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error Response object.
	 */
	public function handle_backup_restore( WP_REST_Request $request ) {
		$validation = $this->validate_admin_request( $request );
		if ( true !== $validation ) {
			return $validation;
		}

		try {
			// debug log removed for production

			if ( ! InPipe_Status_Manager::inpipe_is_premium_active() || ! class_exists( 'InPipe_Backup_Manager' ) ) {
				// debug log removed for production
				return $this->create_response(
					false,
					null,
					__( 'Backup functionality not available', 'inpipe-by-seresa' ),
					503
				);
			}
			$backup_manager = InPipe_Backup_Manager::get_instance();
			$result         = $backup_manager->restore_from_backup();

			if ( is_wp_error( $result ) ) {
				return $this->create_response(
					false,
					null,
					$result->get_error_message(),
					500
				);
			}

			return $this->create_response(
				true,
				array( 'restored' => true ),
				__( 'Backup restored successfully', 'inpipe-by-seresa' ),
				200
			);

		} catch ( Exception $e ) {
			// debug log removed for production
			return $this->create_response(
				false,
				null,
				__( 'Failed to restore backup', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Simple WordPress-standard permission callback
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return bool True if user has permission, false otherwise.
	 */
	public function check_admin_with_nonce( $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( empty( $nonce ) ) {
			return false;
		}

		if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Handle verification failure
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response Response object.
	 */
	public function handle_verification_failure( WP_REST_Request $request ) {
		$validation = $this->validate_admin_request( $request );
		if ( true !== $validation ) {
			return $validation;
		}

		try {
			inpipe_debug_log( 'Handling verification failure' );

			$response = $this->create_response(
				true,
				null,
				__( 'Verification failure handled successfully', 'inpipe-by-seresa' ),
				200
			);

			return rest_ensure_response( $response );

		} catch ( Exception $e ) {
			inpipe_debug_log( 'Verification failure error: ' . $e->getMessage() );

			$response = $this->create_response(
				false,
				null,
				__( 'Failed to handle verification failure', 'inpipe-by-seresa' ),
				500
			);

			return rest_ensure_response( $response );
		}
	}

	/**
	 * Handle premium activation
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response API response.
	 */
	public function handle_premium_activation( WP_REST_Request $request ) {
		$validation = $this->validate_admin_request( $request );
		if ( true !== $validation ) {
			return $validation;
		}

		inpipe_debug_log( 'Handling premium activation request' );

		try {
			$data        = $request->get_params();
			$plugin_path = isset( $data['pluginPath'] ) ? sanitize_text_field( $data['pluginPath'] ) : '';

			if ( empty( $plugin_path ) ) {
				inpipe_debug_log( 'Missing plugin path' );
				return $this->create_response(
					false,
					null,
					__( 'Plugin path is required', 'inpipe-by-seresa' ),
					400
				);
			}

			inpipe_debug_log( 'Premium activation processed successfully' );

			return $this->create_response(
				true,
				array( 'plugin_path' => $plugin_path ),
				__( 'Premium activation request processed successfully', 'inpipe-by-seresa' ),
				200
			);
		} catch ( Exception $e ) {
			inpipe_debug_log( 'Premium activation error: ' . $e->getMessage() );

			return $this->create_response(
				false,
				null,
				__( 'Failed to process premium activation', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	// debug log removed for production

	/**
	 * Handle gorilla_food cookie request.
	 *
	 * This endpoint is called by the frontend tracking script on every
	 * page load. It has two responsibilities:
	 *
	 *  1. For new visitors (no valid cookie): create the cookie via the
	 *     standard init flow.
	 *  2. For returning visitors: slide the cookie expiry forward so the
	 *     cookie acts as a rolling COOKIE_EXPIRY_DAYS window rather than
	 *     a fixed expiry from first visit.
	 *
	 * REST API endpoints are never page-cached, so emitting Set-Cookie
	 * here is safe — it cannot be captured and replayed to other visitors.
	 *
	 * @since 1.1.0
	 * @since 2.0.0 Added rolling renewal for returning visitors.
	 * @return WP_REST_Response API response with gorilla_food value.
	 */
	public function handle_gorilla_food() {
		if ( ! class_exists( 'InPipe_Gorilla_Food_Integration' ) ) {
			return $this->create_response(
				false,
				null,
				__( 'Gorilla Food manager not available', 'inpipe-by-seresa' ),
				500
			);
		}

		$gorilla_food = InPipe_Gorilla_Food_Integration::get_gorilla_food();
		$is_new_user  = InPipe_Gorilla_Food_Integration::is_new_user();

		if ( $is_new_user || ! $gorilla_food ) {
			// New visitor (or no valid cookie present): mint one.
			// init() emits Set-Cookie with the full COOKIE_EXPIRY_DAYS expiry.
			$manager = new InPipe_Gorilla_Food_Manager();
			$manager->init();
			$gorilla_food = $manager->get_gorilla_food();
			$is_new_user  = $manager->is_new_user();
		} else {
			// Returning visitor: slide the expiry forward.
			// Runs in a REST context → response is never page-cached →
			// safe to emit Set-Cookie without risk of cross-visitor pollution.
			InPipe_Gorilla_Food_Integration::renew_cookie();
		}

		return $this->create_response(
			true,
			array(
				'gorilla_food' => $gorilla_food,
				'is_new_user'  => $is_new_user,
			),
			null
		);
	}

	/**
	 * Return the visitor's IP address resolved from server headers.
	 * Used by gorilla.js as a fallback on cached pages where inPipeConfig.visitorIp is absent.
	 *
	 * @since 2.0.0
	 * @return WP_REST_Response API response.
	 */
	public function handle_visitor_ip() {
		$visitor_ip = '';
		foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR' ) as $header ) {
			if ( ! empty( $_SERVER[ $header ] ) ) {
				$candidate = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
				if ( strpos( $candidate, ',' ) !== false ) {
					$candidate = trim( explode( ',', $candidate )[0] );
				}
				if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
					$visitor_ip = $candidate;
					break;
				}
			}
		}

		if ( $visitor_ip && '1' === get_option( 'inpipe_anonymize_ip', '1' ) ) {
			$visitor_ip = wp_privacy_anonymize_ip( $visitor_ip );
		}

		return $this->create_response( true, array( 'ip' => $visitor_ip ), null );
	}

	/**
	 * Handle settings requests with improved security
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error API response.
	 * @throws \Exception If an error occurs.
	 */
	public function handle_settings( WP_REST_Request $request ) {
		inpipe_debug_log( 'Handling settings request' );

		$method = $request->get_method();

		if ( 'GET' === $method ) {
			try {
				return $this->get_settings( $request );
			} catch ( Exception $e ) {
				inpipe_debug_log( 'Get settings error: ' . $e->getMessage() );
				return $this->create_error( 'settings_error', __( 'Failed to retrieve settings.', 'inpipe-by-seresa' ), 500 );
			}
		} elseif ( 'POST' === $method ) {
			try {
				return $this->update_settings( $request );
			} catch ( Exception $e ) {
				inpipe_debug_log( 'Update settings error: ' . $e->getMessage() );
				return $this->create_error( 'settings_error', __( 'Failed to update settings.', 'inpipe-by-seresa' ), 500 );
			}
		}

		return $this->create_error( 'invalid_method', __( 'Method not allowed', 'inpipe-by-seresa' ), 405 );
	}

	/**
	 * Get plugin settings
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error API response.
	 * @throws \Exception If an error occurs.
	 */
	private function get_settings( WP_REST_Request $request ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'inpipe_pluginsettings';
		// One-shot schema existence probe (prepared). Caching it would risk masking a
		// table that was just created during activation, so it is intentionally uncached.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared schema check; must not be cached.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) !== $table_name ) {
			return $this->create_error( 'settings_table_missing', __( 'Settings table does not exist. Please activate the plugin or refresh the page.', 'inpipe-by-seresa' ), array( 'status' => 503 ) );
		}

		$cache_key = 'api_settings_' . md5( wp_json_encode( $request->get_params() ) );

		$cached_settings = wp_cache_get( $cache_key, $this->cache_group );
		if ( false !== $cached_settings ) {
			return $this->create_response( true, $cached_settings );
		}

		try {
			$settings = $this->settings_manager->get_settings();

			$settings['utm_processing_enabled'] = isset( $settings['utm_processing_enabled'] )
				? (int) $settings['utm_processing_enabled']
				: 0;

			wp_cache_set( $cache_key, $settings, $this->cache_group, HOUR_IN_SECONDS );
			$this->track_cache_key( $cache_key, $this->cache_group );

			return new WP_REST_Response(
				array(
					'success' => true,
					'message' => __( 'Settings retrieved successfully', 'inpipe-by-seresa' ),
					'data'    => $settings,
				),
				200
			);

		} catch ( Exception $e ) {
			inpipe_debug_log( 'Settings Retrieval Error', array( 'error' => $e->getMessage() ) );
			return $this->create_error(
				'retrieval_failed',
				__( 'Failed to retrieve settings.', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Update plugin settings
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error API response.`
	 */
	private function update_settings( WP_REST_Request $request ) {
		try {
			// Validate input parameters
			$param_configs = array(
				'utm_processing_enabled' => array(
					'type'     => 'bool',
					'required' => false,
					'default'  => false,
				),
			);

			$validated_params = $this->extract_validated_params( $request, $param_configs );
			if ( is_wp_error( $validated_params ) ) {
				return $validated_params;
			}

			// debug log removed for production

			// Use YOUR existing Settings Manager - it handles database, memory, and cache!
			$this->settings_manager->update_setting(
				'utm_processing_enabled',
				$validated_params['utm_processing_enabled']
			);

			// Clear API-specific caches
			$this->clear_cache_keys_by_pattern( 'api_settings_*', $this->cache_group );
			$this->clear_domain_caches( 'settings' );

			// debug log removed for production

			return $this->create_response(
				true,
				array(
					'updated'                => true,
					'utm_processing_enabled' => (bool) $validated_params['utm_processing_enabled'],
				)
			);

		} catch ( Exception $e ) {
			// debug log removed for production

			return $this->create_error(
				'update_failed',
				__( 'Failed to update settings.', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Handle UTM fetch request
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error API response.
	 */
	public function handle_utm_fetch( WP_REST_Request $request ) {
		return $this->handle_utmparam_details( $request );
	}

	/**
	 * Handle UTM save request
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error API response.
	 */
	public function handle_utm_save( WP_REST_Request $request ) {
		return $this->handle_save_utm( $request );
	}

	/**
	 * Handle UTM delete request
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error API response.
	 */
	public function handle_utm_delete( WP_REST_Request $request ) {
		return $this->handle_delete_utm( $request );
	}

	/**
	 * Handle save UTM request implementation
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error API response.
	 */
	public function handle_save_utm( WP_REST_Request $request ) {
		try {
			$params = $request->get_json_params();

			if ( empty( $params['utm_data'] ) ) {
				return $this->create_response(
					false,
					null,
					__( 'UTM data is required', 'inpipe-by-seresa' ),
					400
				);
			}

			$utm_data = $params['utm_data'];
			if ( ! is_array( $utm_data ) ) {
				return $this->create_response(
					false,
					null,
					__( 'UTM data must be an object', 'inpipe-by-seresa' ),
					400
				);
			}

			// Attribute this save to the logged-in WP user (stored as 'user:<ID>',
			// resolved to a display name when the records are fetched).
			$utm_data['actor'] = 'user:' . get_current_user_id();

			$utm_decoder = InPipe_UTM_Decoder::get_instance();
			$result      = $utm_decoder->save_utm_url( $utm_data );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			return $this->create_response(
				true,
				$result,
				__( 'UTM code saved successfully', 'inpipe-by-seresa' ),
				200
			);
		} catch ( Exception $e ) {
			inpipe_debug_log( 'UTM save error: ' . $e->getMessage() );
			return $this->create_response(
				false,
				null,
				__( 'Failed to save UTM code.', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Handle delete UTM request implementation

	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error API response.
	 */
	public function handle_delete_utm( WP_REST_Request $request ) {
		try {
			$params = $request->get_json_params();

			if ( empty( $params['utm_id'] ) ) {
				return $this->create_response(
					false,
					null,
					__( 'UTM ID is required', 'inpipe-by-seresa' ),
					400
				);
			}

			$utm_id = sanitize_text_field( $params['utm_id'] );
			if ( empty( $utm_id ) ) {
				return $this->create_response(
					false,
					null,
					__( 'UTM ID is required', 'inpipe-by-seresa' ),
					400
				);
			}

			$utm_decoder = InPipe_UTM_Decoder::get_instance();
			$result      = $utm_decoder->delete_utm_url( $utm_id );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			return $this->create_response(
				true,
				$result,
				__( 'UTM code deleted successfully', 'inpipe-by-seresa' ),
				200
			);
		} catch ( Exception $e ) {
			inpipe_debug_log( 'UTM delete error: ' . $e->getMessage() );
			return $this->create_response(
				false,
				null,
				__( 'Failed to delete UTM code.', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Handle UTM options fetch request
	 *
	 * Retrieves all UTM dropdown options from cache/database.
	 * Uses 24-hour caching for optimal performance.
	 *
	 * @since 1.1.1
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response Response object with options
	 */
	public function handle_utm_options_fetch( WP_REST_Request $request ) {
		$validation = $this->validate_admin_request( $request );
		if ( true !== $validation ) {
			return $validation;
		}

		try {
			require_once plugin_dir_path( INPIPE_FILE ) . 'includes/core/class-inpipe-utm-options-manager.php';

			// This is a GET endpoint; without explicit no-cache headers a proxy, CDN,
			// or browser on a client server (no Nginx BYPASS rule) can serve a stale
			// options list. Force revalidation so the dropdown always reflects the DB.
			nocache_headers();

			$options = InPipe_UTM_Options_Manager::get_options();

			return $this->create_response(
				true,
				array( 'options' => $options ),
				__( 'UTM options retrieved successfully', 'inpipe-by-seresa' ),
				200
			);
		} catch ( Exception $e ) {
			inpipe_debug_log( 'UTM options fetch error: ' . $e->getMessage() );
			return $this->create_response(
				false,
				null,
				__( 'Failed to fetch UTM options', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Handle UTM options save request
	 *
	 * Adds a new option to database and invalidates cache.
	 * Validates field name and prevents duplicates.
	 *
	 * @since 1.1.1
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response Response object
	 */
	public function handle_utm_options_save( WP_REST_Request $request ) {
		$validation = $this->validate_admin_request( $request );
		if ( true !== $validation ) {
			return $validation;
		}

		try {
			$params = $request->get_json_params();

			if ( empty( $params['field'] ) || empty( $params['value'] ) ) {
				return $this->create_response(
					false,
					null,
					__( 'Field name and value are required', 'inpipe-by-seresa' ),
					400
				);
			}

			require_once plugin_dir_path( INPIPE_FILE ) . 'includes/core/class-inpipe-utm-options-manager.php';

			$result = InPipe_UTM_Options_Manager::add_option(
				sanitize_text_field( $params['field'] ),
				sanitize_text_field( $params['value'] )
			);

			if ( is_wp_error( $result ) ) {
				return $this->create_response(
					false,
					null,
					$result->get_error_message(),
					400
				);
			}

			return $this->create_response(
				true,
				array( 'options' => InPipe_UTM_Options_Manager::get_options() ),
				__( 'UTM option saved successfully', 'inpipe-by-seresa' ),
				200
			);
		} catch ( Exception $e ) {
			inpipe_debug_log( 'UTM options save error: ' . $e->getMessage() );
			return $this->create_response(
				false,
				null,
				__( 'Failed to save UTM option', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Handle UTM options delete request
	 *
	 * Removes an option from database and invalidates cache.
	 * Any option can be deleted (including seeded defaults).
	 *
	 * @since 1.1.1
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response Response object
	 */
	public function handle_utm_options_delete( WP_REST_Request $request ) {
		$validation = $this->validate_admin_request( $request );
		if ( true !== $validation ) {
			return $validation;
		}

		try {
			$params = $request->get_json_params();

			if ( empty( $params['field'] ) || empty( $params['value'] ) ) {
				return $this->create_response(
					false,
					null,
					__( 'Field name and value are required', 'inpipe-by-seresa' ),
					400
				);
			}

			require_once plugin_dir_path( INPIPE_FILE ) . 'includes/core/class-inpipe-utm-options-manager.php';

			$result = InPipe_UTM_Options_Manager::delete_option(
				sanitize_text_field( $params['field'] ),
				sanitize_text_field( $params['value'] )
			);

			if ( is_wp_error( $result ) ) {
				return $this->create_response(
					false,
					null,
					$result->get_error_message(),
					400
				);
			}

			return $this->create_response(
				true,
				array( 'options' => InPipe_UTM_Options_Manager::get_options() ),
				__( 'UTM option deleted successfully', 'inpipe-by-seresa' ),
				200
			);
		} catch ( Exception $e ) {
			inpipe_debug_log( 'UTM options delete error: ' . $e->getMessage() );
			return $this->create_response(
				false,
				null,
				__( 'Failed to delete UTM option', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Handle UTM decode request
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error Response object.
	 */
	public function handle_utm_decode( WP_REST_Request $request ) {
		try {
			if ( ! inpipe_is_utm_processing_enabled() ) {
				return new WP_REST_Response(
					array(
						'success'   => true,
						'processed' => false,
						'message'   => __( 'UTM processing is currently disabled', 'inpipe-by-seresa' ),
					),
					200
				);
			}

			$params  = $request->get_json_params();
			$utm_key = '';
			if ( ! empty( $params['utm_key'] ) ) {
				$utm_key = sanitize_text_field( $params['utm_key'] );
			}

			if ( empty( $utm_key ) ) {
				return $this->create_response(
					false,
					null,
					__( 'UTM key is required', 'inpipe-by-seresa' ),
					400
				);
			}

			if ( ! $this->utm_decoder ) {
				$this->utm_decoder = InPipe_UTM_Decoder::get_instance();
			}

			$is_legacy   = strlen( $utm_key ) === 5 && str_starts_with( $utm_key, 'u' ) && ctype_alnum( $utm_key );
			$custom_keys = InPipe_UTM_Decoder::get_custom_keys();
			$is_custom   = in_array( $utm_key, $custom_keys, true );

			if ( ! $is_legacy && ! $is_custom ) {
				return $this->create_response(
					false,
					null,
					__( 'Invalid UTM key format', 'inpipe-by-seresa' ),
					400
				);
			}

			$utm_value = '';
			if ( $is_custom ) {
				$utm_value = isset( $params['utm_value'] ) ? sanitize_text_field( (string) $params['utm_value'] ) : '';

				// Robust validation: utm_value MUST be a well-formed, system-generated
				// coded value — exactly INPIPE_CODED_VALUE_LEN characters, every one drawn
				// from the coded-value alphabet (uppercase A–Z minus I/O, digits 1–9). Any
				// other input (wrong length, lowercase, punctuation, junk) is rejected with
				// a 400 BEFORE it reaches the DB lookup or the cache-key name. The field-caps
				// constants are the single source of truth; we defensively ensure they are
				// loaded (they normally are, via the external-API bootstrap) and fall back to
				// an equivalent literal pattern if, for any load-order reason, they are not.
				if ( ! defined( 'INPIPE_CODED_VALUE_LEN' ) || ! defined( 'INPIPE_CODED_VALUE_ALPHABET' ) ) {
					$caps_file = INPIPE_PATH . 'includes/core/api/external/validation/inpipe-external-field-caps.php';
					if ( is_readable( $caps_file ) ) {
						require_once $caps_file;
					}
				}
				$value_len = strlen( $utm_value );
				if ( defined( 'INPIPE_CODED_VALUE_LEN' ) && defined( 'INPIPE_CODED_VALUE_ALPHABET' ) ) {
					$value_valid = INPIPE_CODED_VALUE_LEN === $value_len
						&& strspn( $utm_value, INPIPE_CODED_VALUE_ALPHABET ) === $value_len;
				} else {
					// Equivalent to the 6-char, A–Z-minus-I/O + 1–9 alphabet.
					$value_valid = 1 === preg_match( '/^[A-HJ-NP-Z1-9]{6}$/', $utm_value );
				}

				if ( '' === $utm_value || ! $value_valid ) {
					return $this->create_response(
						false,
						null,
						__( 'UTM value is invalid for custom keys', 'inpipe-by-seresa' ),
						400
					);
				}
			}

			// Single source of truth for the decode cache key (legacy = key; custom =
			// key_value), shared with validate_public_utm_request() so the rate-limit
			// bypass and the cached response can never disagree.
			$transient_key = 'inpipe_utm_decoded_' . $this->build_decode_cache_suffix( $utm_key, $utm_value );

			// Serve from cache when present: a given token always decodes to the same
			// params, so a cache hit skips the DB entirely (the rate limiter was already
			// bypassed for it in the permission callback — so a cached decode truly costs
			// nothing server-side). The cache is busted whenever the record is edited or
			// deleted, so it can never serve stale data.
			$cached = get_transient( $transient_key );
			if ( false !== $cached ) {
				return $this->create_response(
					true,
					$cached,
					__( 'UTM parameters decoded successfully', 'inpipe-by-seresa' ),
					200
				);
			}

			$utm_params = $is_custom
				? $this->utm_decoder->fetch_utm_params_by_custom_key( $utm_key, $utm_value )
				: $this->utm_decoder->fetch_utm_params( $utm_key );

			if ( ! $utm_params || empty( $utm_params ) ) {
				return $this->create_response(
					false,
					null,
					__( 'Invalid or expired UTM key', 'inpipe-by-seresa' ),
					404
				);
			}

			set_transient( $transient_key, $utm_params, 6 * HOUR_IN_SECONDS );

			return $this->create_response(
				true,
				$utm_params,
				__( 'UTM parameters decoded successfully', 'inpipe-by-seresa' ),
				200
			);

		} catch ( Exception $e ) {
			inpipe_debug_log( 'UTM decode error: ' . $e->getMessage() );
			return $this->create_response(
				false,
				null,
				__( 'Failed to decode UTM parameters', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Handle UTM parameter details retrieval.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The REST request object.
	 * @return WP_REST_Response|WP_Error A structured API response or error.
	 */
	public function handle_utmparam_details( WP_REST_Request $request ) {
		$validation = $this->validate_admin_request( $request );
		if ( true !== $validation ) {
			return $validation;
		}

		try {
			global $wpdb;
			$utm_table = $wpdb->prefix . 'inpipe_utm_codes';

			$page     = max( 1, absint( $request->get_param( 'page' ) ) );
			$per_page = min( 100, absint( $request->get_param( 'per_page' ) ) );
			$per_page = $per_page > 0 ? $per_page : 25;
			$offset   = ( $page - 1 ) * $per_page;
			$search   = sanitize_text_field( (string) $request->get_param( 'search' ) );

			// One-shot schema existence probe (prepared); intentionally uncached.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared schema check; must not be cached.
			$table_exists = $wpdb->get_var(
				$wpdb->prepare( 'SHOW TABLES LIKE %s', $utm_table )
			);

			if ( $table_exists !== $utm_table ) {
				return $this->create_response(
					true,
					array(
						'records'     => array(),
						'total'       => 0,
						'page'        => $page,
						'per_page'    => $per_page,
						'total_pages' => 0,
					),
					__( 'No UTM records found.', 'inpipe-by-seresa' ),
					200
				);
			}

			// Build an optional search filter across the whitelisted, user-facing columns.
			$where_sql  = '';
			$where_args = array();
			if ( '' !== $search ) {
				$like           = '%' . $wpdb->esc_like( $search ) . '%';
				$search_columns = array( 'id', 'full_url', 'coded_url', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id' );
				$clauses        = array();
				foreach ( $search_columns as $column ) {
					$clauses[]    = "{$column} LIKE %s";
					$where_args[] = $like;
				}
				$where_sql = 'WHERE ' . implode( ' OR ', $clauses );
			}

			// Total row count for the current filter — drives client-side pagination.
			// Table and column names come from a hardcoded whitelist above; every user
			// value is bound via $wpdb->prepare(). Safe despite the interpolation warnings,
			// which is why the whole statement is suppressed (not just one line).
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$count_sql = "SELECT COUNT(*) FROM {$utm_table} {$where_sql}";
			$total     = (int) ( empty( $where_args )
				? $wpdb->get_var( $count_sql )
				: $wpdb->get_var( $wpdb->prepare( $count_sql, $where_args ) ) );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

			$total_pages = $per_page > 0 ? (int) ceil( $total / $per_page ) : 0;

			// SELECT * is intentional: we consume most of the ~18-20 columns, so the marginal
			// overhead is outweighed by not having to maintain an explicit column list.
			$query_args   = $where_args;
			$query_args[] = $per_page;
			$query_args[] = $offset;
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$results = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$utm_table}
					{$where_sql}
					ORDER BY created_at DESC
					LIMIT %d OFFSET %d",
					$query_args
				),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

			$results = is_array( $results ) ? $results : array();

			$processed_results = array();
			foreach ( $results as $row ) {
				$custom_params = array();
				for ( $i = 1; $i <= 3; $i++ ) {
					$key   = sanitize_text_field( $row[ "utm_custom{$i}_key" ] ?? '' );
					$value = sanitize_text_field( $row[ "utm_custom{$i}_value" ] ?? '' );
					if ( $key && $value ) {
						$custom_params[] = array(
							'key'   => $key,
							'value' => $value,
						);
					}
				}

				$entry = array(
					'id'           => sanitize_text_field( $row['id'] ?? '' ),
					'params'       => array(
						'source'   => sanitize_text_field( $row['utm_source'] ?? '' ),
						'medium'   => sanitize_text_field( $row['utm_medium'] ?? '' ),
						'campaign' => sanitize_text_field( $row['utm_campaign'] ?? '' ),
						'term'     => sanitize_text_field( $row['utm_term'] ?? '' ),
						'content'  => sanitize_text_field( $row['utm_content'] ?? '' ),
						'id'       => sanitize_text_field( $row['utm_id'] ?? '' ),
					),
					'customParams' => $custom_params,
					'fullUrl'      => esc_url_raw( $row['full_url'] ?? '' ),
					'codedUrl'     => esc_url_raw( $row['coded_url'] ?? '' ),
					'createdAt'    => sanitize_text_field( $row['created_at'] ?? '' ),
					'updatedAt'    => sanitize_text_field( $row['updated_at'] ?? '' ),
					'createdBy'    => $this->resolve_actor_label( $row['created_by'] ?? '' ),
					'updatedBy'    => $this->resolve_actor_label( $row['updated_by'] ?? '' ),
				);

				// Expose the custom-key identity (API-created records only) so the admin can
				// show the readable key and treat it as a locked, system-generated code.
				// Default records carry neither field — the admin treats those as standard.
				$row_custom_key = sanitize_text_field( $row['custom_key'] ?? '' );
				if ( '' !== $row_custom_key ) {
					$entry['customKey']  = $row_custom_key;
					$entry['codedValue'] = sanitize_text_field( $row['coded_value'] ?? '' );
				}

				$processed_results[] = $entry;
			}

			return $this->create_response(
				true,
				array(
					'records'     => $processed_results,
					'total'       => $total,
					'page'        => $page,
					'per_page'    => $per_page,
					'total_pages' => $total_pages,
				),
				__( 'UTM records retrieved successfully.', 'inpipe-by-seresa' ),
				200
			);

		} catch ( Exception $e ) {
			inpipe_debug_log( 'UTM fetch error: ' . $e->getMessage() );
			return $this->create_response(
				false,
				null,
				__( 'Failed to fetch UTM data.', 'inpipe-by-seresa' ),
				500
			);
		}
	}

	/**
	 * Resolve a stored actor token to a human-readable label for display.
	 *
	 * 'API'          -> 'API' (external API writes)
	 * 'user:<ID>'    -> the WP user's display name, or '' if the user is gone / ID 0
	 * '' | null      -> '' (legacy records created before attribution existed)
	 *
	 * @since 1.1.4
	 * @param string $actor Stored actor token (created_by / updated_by column).
	 * @return string Display label, or '' when unknown.
	 */
	private function resolve_actor_label( $actor ) {
		$actor = trim( (string) $actor );

		if ( '' === $actor ) {
			return '';
		}

		if ( 'API' === $actor ) {
			return 'API';
		}

		if ( 0 === strpos( $actor, 'user:' ) ) {
			$user_id = (int) substr( $actor, 5 );
			if ( $user_id <= 0 ) {
				return '';
			}
			$user = get_userdata( $user_id );
			return $user ? sanitize_text_field( $user->display_name ) : '';
		}

		return sanitize_text_field( $actor );
	}

	/**
	 * Register REST API routes.
	 *
	 * @since 1.0.0
	 * @since 1.0.5 Removed route caching that caused 404 errors on servers with persistent object cache (Redis/Memcached).
	 * @return void
	 */
	public function register_routes() {
		inpipe_debug_log( 'FREE API ROUTE REGISTRATION START' );

		$routes = array(

			// debug log removed for production

			// Gorilla Food cookie endpoint (public - for cached pages)
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/gorilla-food',
				'args'      => array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'handle_gorilla_food' ),
					'permission_callback' => '__return_true',
				),
			),

			// Visitor IP endpoint (public - for cached pages where wp_localize_script is stale)
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/visitor-ip',
				'args'      => array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'handle_visitor_ip' ),
					'permission_callback' => '__return_true',
				),
			),

			// Settings endpoints
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/inpipe-settings',
				'args'      => array(
					'methods'             => array( 'GET', 'POST' ),
					'callback'            => array( $this, 'handle_settings' ),
					'permission_callback' => array( $this, 'check_admin_with_nonce' ),
				),
			),

			// UTM endpoints
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/inpipe-utm-fetch',
				'args'      => array(
					'methods'             => array( 'GET', 'POST' ),
					'callback'            => array( $this, 'handle_utm_fetch' ),
					'permission_callback' => array( $this, 'check_admin_with_nonce' ),
				),
			),
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/inpipe-utm-save',
				'args'      => array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_utm_save' ),
					'permission_callback' => array( $this, 'check_admin_with_nonce' ),
				),
			),
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/inpipe-utm-delete',
				'args'      => array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_utm_delete' ),
					'permission_callback' => array( $this, 'check_admin_with_nonce' ),
				),
			),
			// UTM Options Management endpoints - added in 1.1.1
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/inpipe-utm-options-fetch',
				'args'      => array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'handle_utm_options_fetch' ),
					'permission_callback' => array( $this, 'check_admin_with_nonce' ),
				),
			),
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/inpipe-utm-options-save',
				'args'      => array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_utm_options_save' ),
					'permission_callback' => array( $this, 'check_admin_with_nonce' ),
				),
			),
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/inpipe-utm-options-delete',
				'args'      => array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_utm_options_delete' ),
					'permission_callback' => array( $this, 'check_admin_with_nonce' ),
				),
			),

			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/inpipe-decode-utm-code',
				'args'      => array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_utm_decode' ),
					'permission_callback' => array( $this, 'validate_public_utm_request' ),
				),
			),

			// Subscription endpoints
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/inpipe-subscription-status',
				'args'      => array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'handle_subscription_status' ),
					'permission_callback' => array( $this, 'check_admin_with_nonce' ),
				),
			),
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/inpipe-subscription-verify',
				'args'      => array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_subscription_verify' ),
					'permission_callback' => array( $this, 'check_admin_with_nonce' ),
				),
			),
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/inpipe-subscription-webhook',
				'args'      => array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_subscription_webhook' ),
					'permission_callback' => '__return_true', // No WordPress auth - HMAC signature verifies instead
				),
			),

			// Premium endpoints
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/inpipe-premium-status',
				'args'      => array(
					'methods'             => array( 'GET', 'POST' ),
					'callback'            => array( $this, 'handle_premium_status' ),
					'permission_callback' => array( $this, 'check_admin_with_nonce' ),
				),
			),
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/inpipe-premium-install',
				'args'      => array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_premium_install' ),
					'permission_callback' => array( $this, 'check_admin_with_nonce' ),
				),
			),
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/inpipe-premium-install-status',
				'args'      => array(
					'methods'             => array( 'GET', 'POST' ),
					'callback'            => array( $this, 'handle_premium_install_status' ),
					'permission_callback' => array( $this, 'check_admin_with_nonce' ),
				),
			),

			// Backup endpoints
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/inpipe-backup-create',
				'args'      => array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_backup_create' ),
					'permission_callback' => array( $this, 'check_admin_with_nonce' ),
				),
			),
			array(
				'namespace' => 'inpipe/v1',
				'route'     => '/inpipe-backup-restore',
				'args'      => array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_backup_restore' ),
					'permission_callback' => array( $this, 'check_admin_with_nonce' ),
				),
			),
		);

		// Register each route
		foreach ( $routes as $route ) {
			register_rest_route(
				$route['namespace'],
				$route['route'],
				$route['args']
			);
		}

		inpipe_debug_log( 'FREE API ROUTE REGISTRATION COMPLETE' );
	}
}
