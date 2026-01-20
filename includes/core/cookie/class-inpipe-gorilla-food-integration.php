<?php
/**
 * Gorilla Food Integration Class.
 *
 * WordPress integration for the gorilla_food cookie system.
 * Sets cookie early and outputs to dataLayer for tracking scripts.
 *
 * @package    InPipe
 * @subpackage Cookie
 * @since      1.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class InPipe_Gorilla_Food_Integration
 *
 * Integrates the gorilla_food cookie system with WordPress.
 *
 * Hooks:
 * - init (priority 1): Set/refresh cookie before headers sent
 * - wp_head (priority 1): Output gorilla_food to dataLayer
 *
 * Static methods allow access from anywhere in the codebase:
 * - InPipe_Gorilla_Food_Integration::get_gorilla_food()
 * - InPipe_Gorilla_Food_Integration::is_new_user()
 *
 * @since 1.0.9
 */
class InPipe_Gorilla_Food_Integration {

	/**
	 * Cookie manager instance.
	 *
	 * @since 1.0.9
	 * @var InPipe_Gorilla_Food_Manager|null
	 */
	private static $manager = null;

	/**
	 * Bootstrap the cookie system.
	 *
	 * Call this once during plugin initialization (plugins_loaded).
	 *
	 * @since 1.0.9
	 *
	 * @return void
	 */
	public static function bootstrap() {
		// Hook into init at priority 1 (earliest) to set cookie before headers.
		add_action( 'init', array( __CLASS__, 'init_manager' ), 1 );

		// Hook into wp_head at priority 1 to output dataLayer before other scripts.
		add_action( 'wp_head', array( __CLASS__, 'output_datalayer' ), 1 );
	}

	/**
	 * Initialize the cookie manager.
	 *
	 * Runs on 'init' hook at priority 1.
	 * Skips cron jobs and CLI to avoid unnecessary cookie operations.
	 *
	 * @since 1.0.9
	 *
	 * @return void
	 */
	public static function init_manager() {
		// Skip for cron jobs.
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			return;
		}

		// Skip for WP-CLI.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}

		// Skip for REST API requests that aren't tracking-related.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			// Allow REST API to access gorilla_food values but don't set cookies.
			// Cookie setting is only needed for frontend page loads.
			return;
		}

		// Initialize the cookie manager.
		self::$manager = new InPipe_Gorilla_Food_Manager();
		self::$manager->init();
	}

	/**
	 * Output gorilla_food to dataLayer.
	 *
	 * Runs on 'wp_head' hook at priority 1.
	 * Makes gorilla_food and is_new_user available to:
	 * - GTM (Google Tag Manager)
	 * - inPIPE tracking scripts
	 * - Any other dataLayer consumers
	 *
	 * @since 1.0.9
	 *
	 * @return void
	 */
	public static function output_datalayer() {
		// Ensure manager exists.
		if ( ! self::$manager ) {
			return;
		}

		$gorilla_food = self::$manager->get_gorilla_food();
		$is_new_user  = self::$manager->is_new_user();

		// Safety check - should never happen, but be defensive.
		if ( ! $gorilla_food ) {
			return;
		}

		// Output dataLayer push with gorilla_food.
		// Using early priority (1) ensures this is available before tracking scripts run.
		?>
		<script>
		window.dataLayer = window.dataLayer || [];
		window.dataLayer.push({
			'gorilla_food': '<?php echo esc_js( $gorilla_food ); ?>',
			'is_new_user': <?php echo $is_new_user ? 'true' : 'false'; ?>
		});
		</script>
		<?php
	}

	/**
	 * Get the gorilla_food value.
	 *
	 * ALWAYS returns a value when called after init hook.
	 * Use this in premium event building to include gorilla_food in events.
	 *
	 * @since 1.0.9
	 *
	 * @return string|null Gorilla food value, or null if called too early.
	 */
	public static function get_gorilla_food() {
		if ( self::$manager ) {
			return self::$manager->get_gorilla_food();
		}

		// Fallback: If called before init, try to read from cookie directly.
		// This allows REST API endpoints to access the value.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.
		if ( isset( $_COOKIE[ InPipe_Gorilla_Food_Manager::COOKIE_NAME ] ) ) {
			$cookie_value = sanitize_text_field( wp_unslash( $_COOKIE[ InPipe_Gorilla_Food_Manager::COOKIE_NAME ] ) );
			if ( inpipe_validate_gorilla_food( $cookie_value ) ) {
				return $cookie_value;
			}
		}

		return null;
	}

	/**
	 * Check if user is new.
	 *
	 * Returns true if:
	 * - No valid existing cookie was found
	 * - A new gorilla_food was generated this request
	 *
	 * @since 1.0.9
	 *
	 * @return bool True if new user (cookie just created this request).
	 */
	public static function is_new_user() {
		if ( self::$manager ) {
			return self::$manager->is_new_user();
		}

		// Fallback: If called before init, check if cookie exists.
		// No cookie = new user.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.
		if ( isset( $_COOKIE[ InPipe_Gorilla_Food_Manager::COOKIE_NAME ] ) ) {
			$cookie_value = sanitize_text_field( wp_unslash( $_COOKIE[ InPipe_Gorilla_Food_Manager::COOKIE_NAME ] ) );
			if ( inpipe_validate_gorilla_food( $cookie_value ) ) {
				return false; // Valid cookie exists = not new.
			}
		}

		return true; // No valid cookie = new user.
	}

	/**
	 * Check if cookie was successfully set.
	 *
	 * @since 1.0.9
	 *
	 * @return bool True if cookie was set this request.
	 */
	public static function was_cookie_set() {
		if ( self::$manager ) {
			return self::$manager->was_cookie_set();
		}
		return false;
	}

	/**
	 * Get the manager instance (for testing purposes).
	 *
	 * @since 1.0.9
	 *
	 * @return InPipe_Gorilla_Food_Manager|null Manager instance.
	 */
	public static function get_manager() {
		return self::$manager;
	}
}
