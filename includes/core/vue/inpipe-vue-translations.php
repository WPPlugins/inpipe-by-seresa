<?php
/**
 * VueJS Translations for inPIPE by Seresa
 *
 * @package InPipe
 * @author Seresa
 * @license GPL-2.0+
 * @link https://seresa.io
 * @since 1.0.0
 *
 * This file is part of the inPIPE by Seresa plugin for WordPress
 * and is licensed under the GNU General Public License v2.0+
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Localizes the Vue admin script with translations
 *
 * This function prepares all translatable strings from the Vue.js admin interface
 * and makes them available to JavaScript via wp_localize_script.
 *
 * @since 1.0.0
 * @return void.
 */
function inpipe_by_seresa_localize_vue_admin() {
	wp_localize_script(
		'inpipe-admin-app',
		'inPipeTranslations',
		array(
			// Navigation tabs.
			'tabs'       => array(
				'settings'         => __( 'Settings', 'inpipe-by-seresa' ),
				'connections'      => __( 'Connections', 'inpipe-by-seresa' ),
				'event_management' => __( 'Event Management', 'inpipe-by-seresa' ),
				'event_queue'      => __( 'Event Queue', 'inpipe-by-seresa' ),
				'event_usage'      => __( 'Event Usage', 'inpipe-by-seresa' ),
				'utm-coder'        => __( 'UTM Coder', 'inpipe-by-seresa' ),
				'subscription'     => __( 'Subscription', 'inpipe-by-seresa' ),
				'license'          => __( 'License', 'inpipe-by-seresa' ),
				'support'          => __( 'Support', 'inpipe-by-seresa' ),
				'version'          => __( 'Version Manager', 'inpipe-by-seresa' ),
			),

			// REST API nonce
			'nonce'     => wp_create_nonce( 'wp_rest' ),

			// Common UI elements.
			'common'     => array(
				'access_denied'      => __( 'Access Denied', 'inpipe-by-seresa' ),
				'permission_error'   => __( 'You don\'t have permission to perform this action.', 'inpipe-by-seresa' ),
				'use_main_interface' => __( 'Please use the main application interface.', 'inpipe-by-seresa' ),
				'loading'            => __( 'Loading...', 'inpipe-by-seresa' ),
				'save'               => __( 'Save', 'inpipe-by-seresa' ),
				'cancel'             => __( 'Cancel', 'inpipe-by-seresa' ),
				'edit'               => __( 'Edit', 'inpipe-by-seresa' ),
				'delete'             => __( 'Delete', 'inpipe-by-seresa' ),
				'copy'               => __( 'Copy', 'inpipe-by-seresa' ),
				'copied'             => __( 'Copied!', 'inpipe-by-seresa' ),
				'reset'              => __( 'Reset', 'inpipe-by-seresa' ),
				'toggle_menu'        => __( 'Toggle Menu', 'inpipe-by-seresa' ),
			),

			// App-wide labels.
			'app'        => array(
				'reloading'           => __( 'Reloading app...', 'inpipe-by-seresa' ),
				'subscription_status' => array(
					'label'  => __( 'Subscription Status', 'inpipe-by-seresa' ),
					'premium' => __( 'Premium', 'inpipe-by-seresa' ),
					'free'    => __( 'Free', 'inpipe-by-seresa' ),
				),
			),

			// Error messages.
			'errors'     => array(
				'premium_components' => __( 'Error loading premium components', 'inpipe-by-seresa' ),
				'fetch_stats'        => __( 'Failed to fetch plugin statistics', 'inpipe-by-seresa' ),
				'premium_feature'    => __( 'This feature is only available in premium version', 'inpipe-by-seresa' ),
				'invalid_input'      => __( 'Please check your input and try again', 'inpipe-by-seresa' ),
				'server_error'       => __( 'Server error occurred. Please try again later', 'inpipe-by-seresa' ),
				'network_error'      => __( 'Network connection error. Please check your connection', 'inpipe-by-seresa' ),
			),

			// Premium features.
			'premium'    => array(
				// Premium headers & descriptions.
				'upgrade_title'         => __( 'Unlock Premium Features', 'inpipe-by-seresa' ),
				'upgrade_text'          => __( 'Upgrade to Premium for server side advanced tracking into multiple endPIPEs and more.', 'inpipe-by-seresa' ),
				'upgrade_button'        => __( 'Upgrade Now', 'inpipe-by-seresa' ),
				'upgrade_modal_title'   => __( 'Upgrade to inPIPE Premium', 'inpipe-by-seresa' ),

				// Premium features list.
				'features_title'        => __( 'Premium features include:', 'inpipe-by-seresa' ),
				'feature_1'             => __( 'Full Transmute Engine™ Service', 'inpipe-by-seresa' ),
				'feature_2'             => __( 'First party event tracking server', 'inpipe-by-seresa' ),
				'feature_3'             => __( 'Track events into multiple endPIPEs - GA4, FB Ads and more', 'inpipe-by-seresa' ),
				'feature_4'             => __( 'Advanced Connections Management', 'inpipe-by-seresa' ),
				'feature_5'             => __( 'Event Queue and Processing', 'inpipe-by-seresa' ),
				'feature_6'             => __( 'Usage Analytics and Statistics', 'inpipe-by-seresa' ),

				// License section.
				'license_title'         => __( 'Enter your license key', 'inpipe-by-seresa' ),
				'license_text'          => __( 'If you already purchased a premium license, enter it below:', 'inpipe-by-seresa' ),
				'license_placeholder'   => __( 'XXXX-XXXX-XXXX-XXXX', 'inpipe-by-seresa' ),
				'activate_button'       => __( 'Activate', 'inpipe-by-seresa' ),

				// Purchase section.
				'purchase_title'        => __( 'Ready to upgrade?', 'inpipe-by-seresa' ),
				'purchase_text'         => __( 'Visit our website to purchase a premium license:', 'inpipe-by-seresa' ),
				'purchase_button'       => __( 'Purchase Premium', 'inpipe-by-seresa' ),
				'have_license_question' => __( 'Already have a license?', 'inpipe-by-seresa' ),
				'enter_license_link'    => __( 'Enter it here', 'inpipe-by-seresa' ),

				// Installation progress.
				'installing_title'      => __( 'Installing Premium...', 'inpipe-by-seresa' ),
				'verifying'             => __( 'Verifying license...', 'inpipe-by-seresa' ),
				'downloading'           => __( 'Downloading premium package...', 'inpipe-by-seresa' ),
				'installing'            => __( 'Installing premium features...', 'inpipe-by-seresa' ),
				'database'              => __( 'Setting up database...', 'inpipe-by-seresa' ),
				'complete'              => __( 'Activation complete!', 'inpipe-by-seresa' ),

				// Success section.
				'success_title'         => __( 'Premium features are now active!', 'inpipe-by-seresa' ),
				'success_text'          => __( 'All premium features are now available.', 'inpipe-by-seresa' ),
				'reload_button'         => __( 'Reload to start using Premium', 'inpipe-by-seresa' ),

				// Modal buttons.
				'need_license_button'   => __( 'Need a license?', 'inpipe-by-seresa' ),
				'have_license_button'   => __( 'I have a license key', 'inpipe-by-seresa' ),

				// Notifications.
				'modal_opened'          => __( 'Upgrade options', 'inpipe-by-seresa' ),
				'activating_license'    => __( 'Activating license...', 'inpipe-by-seresa' ),
				'license_activated'     => __( 'License activated successfully!', 'inpipe-by-seresa' ),
				'license_failed'        => __( 'License activation failed', 'inpipe-by-seresa' ),
				'license_invalid'       => __( 'Invalid or expired license key.', 'inpipe-by-seresa' ),
				'activation_error'      => __( 'Error during license activation', 'inpipe-by-seresa' ),
				'try_again'             => __( 'An error occurred. Please try again.', 'inpipe-by-seresa' ),
				'install_complete'      => __( 'Premium features installed successfully!', 'inpipe-by-seresa' ),
				'reloading'             => __( 'Reloading page...', 'inpipe-by-seresa' ),

				// Premium placeholders.
				'placeholder'           => array(
					'connections_title'      => __( 'Premium Feature: Connections', 'inpipe-by-seresa' ),
					'event_management_title' => __( 'Premium Feature: Event Management', 'inpipe-by-seresa' ),
					'event_queue_title'      => __( 'Premium Feature: Event Queue', 'inpipe-by-seresa' ),
					'event_usage_title'      => __( 'Premium Feature: Event Usage', 'inpipe-by-seresa' ),
					'utm_logs_title'         => __( 'Premium Feature: UTM Logs', 'inpipe-by-seresa' ),
					'support_title'          => __( 'Premium Feature: Support', 'inpipe-by-seresa' ),
					'version_manager_title'  => __( 'Premium Feature: Version Manager', 'inpipe-by-seresa' ),
					'feature_available'      => __( 'This feature is available in the premium version.', 'inpipe-by-seresa' ),
				),
			),

			// Component specific translations.
			'components' => array(
				// Settings component.
				'settings'     => array(
					'title'                => __( 'Settings', 'inpipe-by-seresa' ),
					'description'          => __( 'Configure your inPIPE plugin settings', 'inpipe-by-seresa' ),
					'welcome_title'        => __( 'Welcome to inPIPE!', 'inpipe-by-seresa' ),
					'welcome_message'      => __( 'Seresa inPIPE is now activated and working for you.', 'inpipe-by-seresa' ),
					'switch_instructions'  => __( 'Switch ON/OFF advanced UTM parameter processing below.', 'inpipe-by-seresa' ),
					'utm_description'      => __( 'When ON, any incoming coded parameter string will be auto-decoded, ensuring decoded UTM and tracking values are sent properly to existing services like GA4.', 'inpipe-by-seresa' ),
					'seresa_slogan_part1'  => __( 'Seresa - The Home of Transmute Engine™', 'inpipe-by-seresa' ),
					'seresa_slogan_part2'  => __( 'Created by Marketers FOR Marketers.', 'inpipe-by-seresa' ),
					'utm_processing'       => array(
						'title' => __( 'UTM Processing Settings', 'inpipe-by-seresa' ),
						'description' => __( 'Configure how UTM parameters are processed in your WordPress site', 'inpipe-by-seresa' ),
						'enable_label' => __( 'Enable UTM Processing', 'inpipe-by-seresa' ),
						'enable_description' => __( 'Enable or disable automatic processing of coded UTM parameters', 'inpipe-by-seresa' ),
					),
					'utm_processing_title' => __( 'Process Coded UTMs', 'inpipe-by-seresa' ),
					'utm_processing_desc'  => __( 'Enable or disable automatic processing of coded UTM parameters', 'inpipe-by-seresa' ),
					'utm_tooltip'          => __( 'When switched on incoming UTM\'s will be processed automatically', 'inpipe-by-seresa' ),
					'loading_settings'     => __( 'Loading settings...', 'inpipe-by-seresa' ),
					'utm_warning'          => __( 'Please add a new UTM parameter in the UTM Coder to get started', 'inpipe-by-seresa' ),
					'utm_enabled'          => __( 'UTM processing has been enabled.', 'inpipe-by-seresa' ),
					'utm_disabled'         => __( 'UTM processing has been disabled.', 'inpipe-by-seresa' ),
					'utm_required'         => __( 'At least one UTM parameter is needed', 'inpipe-by-seresa' ),
					'error_loading'        => __( 'Failed to load settings. Please refresh the page.', 'inpipe-by-seresa' ),
					'error_saving'         => __( 'Error saving settings. Please try again later.', 'inpipe-by-seresa' ),
					'load_utm_error'       => __( 'Could not load UTM records. Please refresh and try again.', 'inpipe-by-seresa' ),
					'version'              => array(
						'title' => __( 'Version Information', 'inpipe-by-seresa' ),
						'current' => __( 'Current Version:', 'inpipe-by-seresa' ),
						'free' => __( 'inPIPE Free', 'inpipe-by-seresa' ),
						'features' => __( 'Available Features:', 'inpipe-by-seresa' ),
					),
					'features'           => array(
						'utm_generation' => __( 'UTM Parameter Generation', 'inpipe-by-seresa' ),
						'utm_storage'    => __( 'UTM Code Storage', 'inpipe-by-seresa' ),
						'basic_tracking' => __( 'Basic URL Tracking', 'inpipe-by-seresa' ),
					),
					'upgrade'            => array(
						'description' => __( 'Upgrade to Premium for advanced analytics, event tracking, and integration features.', 'inpipe-by-seresa' ),
						'button' => __( 'Learn More About Premium', 'inpipe-by-seresa' ),
					),
				),

				// Subscription component.
				'subscription' => array(
					'title'            => __( 'Subscription Management', 'inpipe-by-seresa' ),
					'description'      => __( 'Manage your Seresa inPIPE subscription details', 'inpipe-by-seresa' ),
					'management_info'  => __( 'View and control your current subscription information', 'inpipe-by-seresa' ),
					'support_info'     => __( 'Secure and streamline your subscription management!', 'inpipe-by-seresa' ),
					'loading'          => __( 'Loading subscription information...', 'inpipe-by-seresa' ),
					'installing_title' => __( 'Installing Premium Package', 'inpipe-by-seresa' ),

					'key'              => array(
						'title'  => __( 'Subscription Key', 'inpipe-by-seresa' ),
						'label'  => __( 'Your Subscription Key', 'inpipe-by-seresa' ),
						'copy'   => __( 'Copy Key', 'inpipe-by-seresa' ),
						'copied' => __( 'Key copied to clipboard', 'inpipe-by-seresa' ),
					),

					'status'           => array(
						'active'   => __( 'Active', 'inpipe-by-seresa' ),
						'inactive' => __( 'Inactive', 'inpipe-by-seresa' ),
						'expired'  => __( 'Expired', 'inpipe-by-seresa' ),
					),

					'activate'         => array(
						'title'           => __( 'Activate Your Subscription', 'inpipe-by-seresa' ),
						'key_label'       => __( 'Enter your subscription key:', 'inpipe-by-seresa' ),
						'key_placeholder' => __( 'Enter Your Seresa inPIPE Subscription Key', 'inpipe-by-seresa' ),
						'submit'          => __( 'Activate Subscription', 'inpipe-by-seresa' ),
						'verifying'       => __( 'Verifying...', 'inpipe-by-seresa' ),
						'activating'      => __( 'Activating...', 'inpipe-by-seresa' ),
					),

					'validation'       => array(
						'key_required'     => __( 'Please enter a subscription code.', 'inpipe-by-seresa' ),
						'key_format'       => __( 'Invalid subscription code format.', 'inpipe-by-seresa' ),
						'server_error'     => __( 'Server error occurred during verification', 'inpipe-by-seresa' ),
						'connection_error' => __( 'Could not connect to verification server', 'inpipe-by-seresa' ),
					),

					'notifications'    => array(
						'key_copied'         => __( 'Subscription key copied to clipboard', 'inpipe-by-seresa' ),
						'key_copy_failed'    => __( 'Failed to copy subscription key', 'inpipe-by-seresa' ),
						'activation_success' => __( 'Subscription code verified successfully!', 'inpipe-by-seresa' ),
						'checking_status'    => __( 'Verifying subscription code...', 'inpipe-by-seresa' ),
						'status_error'       => __( 'Failed to verify premium status. Please refresh the page.', 'inpipe-by-seresa' ),
						'refresh_success'    => __( 'Subscription information refreshed', 'inpipe-by-seresa' ),
					),

					'errors'           => array(
						'UNEXPECTED_ERROR'  => __( 'An unexpected error occurred during verification.', 'inpipe-by-seresa' ),
						'INVALID_KEY'       => __( 'Invalid subscription key', 'inpipe-by-seresa' ),
						'KEY_EXPIRED'       => __( 'Subscription key has expired', 'inpipe-by-seresa' ),
						'SERVER_ERROR'      => __( 'Failed to check installation status.', 'inpipe-by-seresa' ),
						'NETWORK_ERROR'     => __( 'Network error, please check your connection', 'inpipe-by-seresa' ),
						'TIMEOUT'           => __( 'Request timed out, please try again', 'inpipe-by-seresa' ),
						'activation_failed' => __( 'Subscription activation failed', 'inpipe-by-seresa' ),
					),
				),

				// UTM Coder component.
				'utm_coder'    => array(
					'title'           => __( 'UTM Parameter Generator', 'inpipe-by-seresa' ),
					'description'     => __( 'Generate and encode your UTM URL tracking parameters.', 'inpipe-by-seresa' ),
					'additional_desc' => __( 'Build your marketing URLs with correct UTM parameters for better analytics tracking.', 'inpipe-by-seresa' ),
					'tagline'         => __( 'Optimize your campaign tracking!', 'inpipe-by-seresa' ),
					'generator_tab'   => __( 'UTM Generator', 'inpipe-by-seresa' ),
					'logs_tab'        => __( 'UTM Code Activities', 'inpipe-by-seresa' ),

					'url_section'     => array(
						'title'           => __( 'Generated URLs', 'inpipe-by-seresa' ),
						'description'     => __( 'View and copy your generated tracking URLs', 'inpipe-by-seresa' ),
						'save_button'     => __( 'Save UTM', 'inpipe-by-seresa' ),
						
						'generated_url'   => __( 'Generated URL', 'inpipe-by-seresa' ),
						'coded_url'       => __( 'Coded UTM URL', 'inpipe-by-seresa' ),
						'empty_url'       => __( 'Add UTM parameters to generate a URL', 'inpipe-by-seresa' ),
						'empty_coded_url' => __( 'Add UTM parameters to generate a coded URL', 'inpipe-by-seresa' ),
					),

					'params_section'  => array(
						'title'        => __( 'UTM Parameters', 'inpipe-by-seresa' ),
						'description'  => __( 'Configure your UTM tracking parameters', 'inpipe-by-seresa' ),
						'reset_all'    => __( 'Reset All', 'inpipe-by-seresa' ),
						'use_dropdown' => __( 'Use Dropdown', 'inpipe-by-seresa' ),
						'manual_input' => __( 'Manual Input', 'inpipe-by-seresa' ),
					),

					'custom_params'   => array(
						'title'       => __( 'Custom Parameters', 'inpipe-by-seresa' ),
						'description' => __( 'Add additional tracking parameters', 'inpipe-by-seresa' ),
						'add_button'  => __( 'Add Custom Parameter', 'inpipe-by-seresa' ),
						'max_limit'   => __( 'Maximum 3 custom parameters allowed', 'inpipe-by-seresa' ),
						'param_key'   => __( 'Parameter key', 'inpipe-by-seresa' ),
						'param_value' => __( 'Parameter value', 'inpipe-by-seresa' ),
					),

					'stored_utms'     => array(
						'title'              => __( 'Stored UTM URLs', 'inpipe-by-seresa' ),
						'description'        => __( 'Previously generated UTM URLs', 'inpipe-by-seresa' ),
						'processing_warning' => __( '🔴 To activate UTM processing, switch ON in the Settings tab', 'inpipe-by-seresa' ),
						'no_utms'            => __( 'No stored UTM URLs found. Generate a new one to get started.', 'inpipe-by-seresa' ),
						'switch_reminder'    => __( 'And when you are ready, switch ON the UTM processing in the Settings tab.', 'inpipe-by-seresa' ),
						'full_url'           => __( 'Full URL:', 'inpipe-by-seresa' ),
						'coded_url'          => __( 'Coded URL:', 'inpipe-by-seresa' ),
						'created_date'       => __( 'Created:', 'inpipe-by-seresa' ),
						'delete_confirm'     => __( 'Are you sure you want to delete this UTM URL?', 'inpipe-by-seresa' ),
						'delete_success'     => __( 'UTM URL deleted successfully', 'inpipe-by-seresa' ),
					),

					'premium_notice'  => array(
						'title'          => __( 'UTM Logs - Premium Feature', 'inpipe-by-seresa' ),
						'message'        => __( 'This feature is available in InPIPE Premium', 'inpipe-by-seresa' ),
						'description'    => __( 'Upgrade to Premium to access UTM tracking logs and advanced analytics.', 'inpipe-by-seresa' ),
						'transmute_info' => __( 'Premium comes with our full Transmute Engine™ server side tracking service.', 'inpipe-by-seresa' ),
						'features_intro' => __( 'With UTM Logs, you can:', 'inpipe-by-seresa' ),
						'feature_1'      => __( 'Track and store all UTM parameters from incoming traffic', 'inpipe-by-seresa' ),
						'feature_2'      => __( 'View detailed logs of all UTM-tagged visits', 'inpipe-by-seresa' ),
						'feature_3'      => __( 'Filter and search by campaign, source, medium and more', 'inpipe-by-seresa' ),
						'back_button'    => __( 'Back to UTM Generator', 'inpipe-by-seresa' ),
						'upgrade_button' => __( 'Upgrade to Premium', 'inpipe-by-seresa' ),
					),

					'notifications'   => array(
						'param_saved'         => __( 'UTM Saved', 'inpipe-by-seresa' ),
						'param_deleted'       => __( 'UTM URL deleted successfully', 'inpipe-by-seresa' ),
						'param_loaded'        => __( 'UTM parameters loaded for editing.', 'inpipe-by-seresa' ),
						'copy_success'        => __( 'URL copied to clipboard', 'inpipe-by-seresa' ),
						'copy_error'          => __( 'Failed to copy URL', 'inpipe-by-seresa' ),
						'param_limit'         => __( 'Maximum 3 custom parameters allowed.', 'inpipe-by-seresa' ),
						'save_success'        => __( 'UTM URL Saved Successfully!', 'inpipe-by-seresa' ),
						'all_cleared'         => __( 'All parameters cleared.', 'inpipe-by-seresa' ),
						'processing_disabled' => __( 'UTM Processing has been switched OFF', 'inpipe-by-seresa' ),
						'save_error'          => __( 'Failed to save UTM URL - try again', 'inpipe-by-seresa' ),
						'load_error'          => __( 'Failed to load stored UTM URLs', 'inpipe-by-seresa' ),
						'delete_error'        => __( 'Failed to delete UTM URL', 'inpipe-by-seresa' ),
						'init_error'          => __( 'Error initializing UTM Coder. Please refresh the page.', 'inpipe-by-seresa' ),
						'settings_load_error' => __( 'Failed to load settings. Please refresh the page.', 'inpipe-by-seresa' ),
					),
				),
			),
		)
	);
	// Add locale information.
	wp_localize_script(
		'inpipe-admin-app',
		'inPipeLocale',
		array(
			'code'           => get_user_locale(),
			'wp_locale'      => get_locale(),
			'text_direction' => is_rtl() ? 'rtl' : 'ltr',
			'date_format'    => get_option( 'date_format', 'F j, Y' ),
			'time_format'    => get_option( 'time_format', 'g:i a' ),
		)
	);
}

add_action( 'admin_enqueue_scripts', 'inpipe_by_seresa_localize_vue_admin', 20 );
