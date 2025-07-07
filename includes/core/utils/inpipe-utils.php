<?php
/**
 * Utility functions for InPipe Plugin
 *
 * @package InPipe
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get the clean site domain name for API requests and subscription verification
 * Uses WordPress functions where possible
 *
 * @since 1.0.0
 * @return string Clean domain without protocol, www prefix, or trailing slashes
 */
function inpipe_get_clean_site_domain() {
	// Get the host using WordPress functions
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	
	// Remove www prefix if present
	$clean_domain = str_replace( 'www.', '', $host );
	
	// Return clean domain
	return $clean_domain;
}

/**
 * Extract only specified fields from input array
 *
 * @since 1.0.0
 * @param array $input_array The source array (sanitized data, validated arrays, etc.).
 * @param array $needed_fields List of fields to extract.
 * @param bool  $apply_unslash Whether to apply wp_unslash to values.
 * @return array Filtered array with only needed fields.
 */
function inpipe_extract_fields( $input_array, $needed_fields, $apply_unslash = true ) {
	$result = array();

	if ( ! is_array( $input_array ) || ! is_array( $needed_fields ) ) {
		return $result;
	}

	foreach ( $needed_fields as $field ) {
		if ( isset( $input_array[ $field ] ) ) {
			$value = $input_array[ $field ];
			if ( $apply_unslash ) {
				$value = wp_unslash( $value );
			}
			$result[ $field ] = $value;
		}
	}

	return $result;
}

/**
 * Extract and sanitize allowed fields from JSON
 * @since 1.0.0
 * @param string $json_string The JSON string to process.
 * @param array  $needed_fields List of fields to extract.
 * @param int    $max_length Maximum length of JSON to process.
 * @return array Filtered array with only needed fields.
 */
function inpipe_extract_json_fields( $json_string, $needed_fields, $max_length = 8192 ) {
	// Limit the input length.
	$json_string = substr( $json_string, 0, $max_length );

	// Decode JSON.
	$data = json_decode( $json_string, true );
	if ( ! is_array( $data ) ) {
		return array();
	}

	// Extract only needed fields.
	return inpipe_extract_fields( $data, $needed_fields, false );
}

/**
 * Log a message to appropriate channels
 *
 * @since 1.0.0
 * @param string $level Log level ('emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug').
 * @param string $source Source of the log message.
 * @param string $message The message to log.
 * @param array  $context Optional context information.
 * @return void
 */
function inpipe_log( $level = 'info', $source = 'system', $message = '', $context = array() ) {
	// Use InPipe_Logger if available
	if ( class_exists( 'InPipe_Logger' ) ) {
		$logger = new InPipe_Logger();
		$logger->log( $level, $source, $message, $context );
	} else {
		// Fallback to error_log
		$log_message = "[InPipe] [$level] [$source] $message";
		if ( ! empty( $context ) ) {
			$log_message .= ' - ' . wp_json_encode( $context );
		}
		// debug log removed for production
	}
}


/**
 * Log premium action (installation, verification, etc.)
 *
 * @since 1.0.0
 * @param string $action Action being performed.
 * @param bool   $success Whether action was successful.
 * @param string $message Additional message.
 * @return void
 */
function inpipe_log_premium_action( $action, $success, $message = '' ) {
	inpipe_log(
		$success ? 'info' : 'warning',
		'premium',
		"Premium action: $action - " . ( $success ? 'Success' : 'Failed' ),
		array(
			'action'  => $action,
			'success' => $success,
			'message' => $message,
		)
	);
}

/**
 * Display admin notice with proper WordPress standards
 *
 * @since 1.0.0
 * @param string $message Main notice message.
 * @param string $type Notice type: 'error', 'warning', 'success', 'info'.
 * @param array  $args {
 *     Optional. Additional arguments.
 *     @type bool   $dismissible Whether notice is dismissible. Default false.
 *     @type array  $errors Array of error messages to display as list.
 *     @type string $help_text Additional help text to display.
 *     @type array  $actions Array of action links with 'text' and 'url' keys.
 *     @type bool   $check_capability Whether to check manage_options capability. Default true.
 * }
 * @return void
 */
function inpipe_display_admin_notice( $message, $type = 'info', $args = array() ) {
	// Parse arguments with defaults
	$defaults = array(
		'dismissible'      => false,
		'errors'           => array(),
		'help_text'        => '',
		'actions'          => array(),
		'check_capability' => true,
	);
	$args = wp_parse_args( $args, $defaults );

	// Capability check for security
	if ( $args['check_capability'] && ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// Validate notice type
	$allowed_types = array( 'error', 'warning', 'success', 'info' );
	if ( ! in_array( $type, $allowed_types, true ) ) {
		$type = 'info';
	}

	// Build CSS classes
	$classes = array( 'notice', "notice-{$type}" );
	if ( $args['dismissible'] ) {
		$classes[] = 'is-dismissible';
	}

	// Direct output for better performance (no buffering needed)
	?>
	<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
		<?php if ( ! empty( $message ) ) : ?>
			<p><strong><?php echo esc_html( $message ); ?></strong></p>
		<?php endif; ?>

		<?php if ( ! empty( $args['errors'] ) && is_array( $args['errors'] ) ) : ?>
			<ul>
				<?php foreach ( $args['errors'] as $error ) : ?>
					<li><?php echo esc_html( $error ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<?php if ( ! empty( $args['help_text'] ) ) : ?>
			<p><?php echo wp_kses_post( $args['help_text'] ); ?></p>
		<?php endif; ?>

		<?php if ( ! empty( $args['actions'] ) && is_array( $args['actions'] ) ) : ?>
			<p>
				<?php foreach ( $args['actions'] as $action ) : ?>
					<?php if ( ! empty( $action['text'] ) && ! empty( $action['url'] ) ) : ?>
						<a href="<?php echo esc_url( $action['url'] ); ?>" 
						   class="button button-secondary">
							<?php echo esc_html( $action['text'] ); ?>
						</a>
					<?php endif; ?>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Display plugin requirement errors with proper help text
 *
 * @since 1.0.0
 * @param array $errors Array of requirement error messages.
 * @param array $context {
 *     Optional. Context information for better help.
 *     @type string $php_version Current PHP version.
 *     @type string $wp_version Current WordPress version.
 *     @type bool   $permalinks_enabled Whether permalinks are enabled.
 * }
 * @return void
 */
function inpipe_display_requirement_errors( $errors, $context = array() ) {
	if ( empty( $errors ) || ! is_array( $errors ) ) {
		return;
	}

	// Build help text based on context
	$help_sections = array();

	// Check if permalinks issue exists
	$has_permalink_issue = false;
	foreach ( $errors as $error ) {
		if ( strpos( $error, 'permalink' ) !== false || strpos( $error, 'REST API' ) !== false ) {
			$has_permalink_issue = true;
			break;
		}
	}

	if ( $has_permalink_issue ) {
		$help_sections[] = sprintf(
			'<strong>%s</strong><br>1. %s<br>2. %s<br>3. %s<br>4. %s',
			esc_html__( 'To fix permalinks issues:', 'inpipe-by-seresa' ),
			esc_html__( 'Go to WordPress Settings > Permalinks', 'inpipe-by-seresa' ),
			esc_html__( 'Select any option other than "Plain" (like "Post name")', 'inpipe-by-seresa' ),
			esc_html__( 'Save the changes', 'inpipe-by-seresa' ),
			esc_html__( 'Reactivate the plugin', 'inpipe-by-seresa' )
		);
	}

	// Add current status if context provided
	if ( ! empty( $context ) ) {
		$status_info = array();
		
		if ( isset( $context['php_version'] ) ) {
			$status_info[] = sprintf(
				/* translators: %s: PHP version */
				esc_html__( 'PHP version: %s', 'inpipe-by-seresa' ),
				esc_html( $context['php_version'] )
			);
		}
		
		if ( isset( $context['wp_version'] ) ) {
			$status_info[] = sprintf(
				/* translators: %s: WordPress version */
				esc_html__( 'WordPress version: %s', 'inpipe-by-seresa' ),
				esc_html( $context['wp_version'] )
			);
		}
		
		if ( isset( $context['permalinks_enabled'] ) ) {
			$status_info[] = sprintf(
				/* translators: %s: Permalinks status */
				esc_html__( 'Permalinks: %s', 'inpipe-by-seresa' ),
				$context['permalinks_enabled'] ? 
					esc_html__( 'Enabled', 'inpipe-by-seresa' ) : 
					esc_html__( 'Disabled', 'inpipe-by-seresa' )
			);
		}

		if ( ! empty( $status_info ) ) {
			$help_sections[] = sprintf(
				'<em>%s</em><br>%s',
				esc_html__( 'Current status:', 'inpipe-by-seresa' ),
				implode( '<br>', $status_info )
			);
		}
	}

	// Prepare actions
	$actions = array();
	if ( $has_permalink_issue ) {
		$actions[] = array(
			'text' => __( 'Fix Permalinks', 'inpipe-by-seresa' ),
			'url'  => admin_url( 'options-permalink.php' ),
		);
	}

	// Display the notice
	inpipe_display_admin_notice(
		__( 'Cannot Load inPIPE Plugin', 'inpipe-by-seresa' ),
		'error',
		array(
			'errors'    => array_merge(
				array( __( 'Sorry, but your server does not meet the minimum requirements for inPIPE.', 'inpipe-by-seresa' ) ),
				$errors
			),
			'help_text' => implode( '<br><br>', $help_sections ),
			'actions'   => $actions,
		)
	);
}

/**
 * Queue admin notice to be displayed on next page load
 * Uses user meta instead of transients for better cache resilience
 *
 * @since 1.0.0
 * @param string $message Notice message.
 * @param string $type Notice type: 'error', 'warning', 'success', 'info'.
 * @param array  $args Additional arguments (same as inpipe_display_admin_notice).
 * @return void
 */
function inpipe_queue_admin_notice( $message, $type = 'info', $args = array() ) {
	$user_id = get_current_user_id();
	if ( ! $user_id ) {
		return; // Can't queue notices for non-logged-in users
	}

	// Store notice data in user meta
	$notice_data = array(
		'message'   => $message,
		'type'      => $type,
		'args'      => $args,
		'timestamp' => time(),
	);

	// Get existing notices
	$existing_notices = get_user_meta( $user_id, 'inpipe_queued_notices', true );
	if ( ! is_array( $existing_notices ) ) {
		$existing_notices = array();
	}

	// Clean old notices (older than 5 minutes)
	$existing_notices = array_filter( $existing_notices, function( $notice ) {
		return isset( $notice['timestamp'] ) && ( time() - $notice['timestamp'] ) < 300;
	});

	// Add new notice
	$existing_notices[] = $notice_data;

	// Store updated notices
	update_user_meta( $user_id, 'inpipe_queued_notices', $existing_notices );
}

/**
 * Display all queued admin notices
 * Called via admin_notices hook
 *
 * @since 1.0.0
 * @return void
 */
function inpipe_display_queued_notices() {
	$user_id = get_current_user_id();
	if ( ! $user_id ) {
		return;
	}
	
	$notices = get_user_meta( $user_id, 'inpipe_queued_notices', true );
	if ( ! is_array( $notices ) || empty( $notices ) ) {
		return;
	}

	// Display each notice
	foreach ( $notices as $notice ) {
		if ( isset( $notice['message'], $notice['type'] ) ) {
			inpipe_display_admin_notice(
				$notice['message'],
				$notice['type'],
				isset( $notice['args'] ) ? $notice['args'] : array()
			);
		}
	}

	// Clear notices after displaying
	delete_user_meta( $user_id, 'inpipe_queued_notices' );
}

/**
 * Handle plugin deactivation with proper notice
 *
 * @since 1.0.0
 * @param array  $errors Array of error messages.
 * @param string $plugin_file Plugin file path.
 * @param array  $context Optional context for help text.
 * @return void
 */
function inpipe_handle_plugin_deactivation( $errors, $plugin_file, $context = array() ) {
	// Deactivate the plugin
	if ( function_exists( 'deactivate_plugins' ) ) {
		deactivate_plugins( plugin_basename( $plugin_file ) );
	}

	// Queue admin notice if in admin area
	if ( is_admin() ) {
		// phpcs:ignore WordPress.WP.Hooks.AlwaysUseNamedFunction -- Inline closure needed for variable scope
		add_action(
			'admin_notices',
			function () use ( $errors, $context ) {
				inpipe_display_requirement_errors( $errors, $context );
			}
		);
	}
}
