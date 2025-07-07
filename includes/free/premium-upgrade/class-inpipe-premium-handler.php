<?php
/**
 * Premium Handler Class
 *
 * @package InPipe
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'INPIPE_PATH' ) ) {
	// fallback in case plugin wasn't bootstrapped correctly.
	define( 'INPIPE_PATH', plugin_dir_path( dirname( __DIR__, 1 ) ) );
}
// require_once trailingslashit( INPIPE_PATH ) . 'includes/premium-functions.php';
require_once INPIPE_PATH . 'includes/free/premium-upgrade/class-inpipe-premium-integrator.php';

/**
 * InPipe_Premium_Handler class.
 */
class InPipe_Premium_Handler extends InPipe_Base_Handler {

	/**
	 * @since 1.0.0
	 * Constructor
	 */
	public function __construct() {
		// Constructor intentionally left blank. No AJAX handlers needed in REST API-only plugin.
	}
}

// Initialize the handler.
new InPipe_Premium_Handler();
