<?php
/**
 * Gorilla Food Cookie Manager Class.
 *
 * Server-side cookie manager for visitor identification that bypasses
 * Safari ITP 7-day JavaScript cookie limitation.
 *
 * @package    InPipe
 * @subpackage Cookie
 * @since      1.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class InPipe_Gorilla_Food_Manager
 *
 * Manages the gorilla_food server-side cookie for visitor identification.
 *
 * Key features:
 * - ALWAYS generates a gorilla_food value, even if cookie cannot be set
 * - Server-side PHP setcookie() bypasses Safari ITP limitations
 * - 400-day cookie expiration (maximum allowed)
 * - Bot detection to skip cookie setting
 * - Tracks is_new_user for attribution analytics
 *
 * @since 1.0.9
 */
class InPipe_Gorilla_Food_Manager {

	/**
	 * Cookie name constant.
	 *
	 * @since 1.0.9
	 * @var string
	 */
	const COOKIE_NAME = 'gorilla_food';

	/**
	 * Cookie expiration in days.
	 *
	 * @since 1.0.9
	 * @var int
	 */
	const COOKIE_EXPIRY_DAYS = 400;

	/**
	 * Expected gorilla_food ID length.
	 *
	 * @since 1.0.9
	 * @var int
	 */
	const ID_LENGTH = 35;

	/**
	 * Current gorilla food value.
	 *
	 * ALWAYS populated - even if cookie cannot be set (e.g., private browsing).
	 *
	 * @since 1.0.9
	 * @var string|null
	 */
	private $gorilla_food = null;

	/**
	 * Whether this is a new user (cookie was just created).
	 *
	 * True if no valid existing cookie was found and a new ID was generated.
	 *
	 * @since 1.0.9
	 * @var bool
	 */
	private $is_new_user = false;

	/**
	 * Whether cookie was successfully set in this request.
	 *
	 * May be false in private browsing mode - that's OK, we still have the value.
	 *
	 * @since 1.0.9
	 * @var bool
	 */
	private $cookie_was_set = false;

	/**
	 * Initialize cookie manager.
	 *
	 * CRITICAL: This ALWAYS results in a gorilla_food value being available,
	 * even if the cookie cannot be set (private browsing, cookies blocked, etc.).
	 *
	 * @since 1.0.9
	 *
	 * @return void
	 */
	public function init() {
		// Read existing cookie or generate new ID.
		// CRITICAL: This ALWAYS results in a gorilla_food value.
		$this->gorilla_food = $this->read_or_generate();

		// Attempt to set/refresh cookie.
		// May fail in private browsing - that's OK, we still have the value.
		$this->set_cookie();
	}

	/**
	 * Read gorilla_food from cookie or generate new one.
	 *
	 * @since 1.0.9
	 *
	 * @return string Gorilla Food value (existing or newly generated).
	 */
	private function read_or_generate() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.
		if ( isset( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			$cookie_value = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ) );

			if ( $this->is_valid( $cookie_value ) ) {
				$this->is_new_user = false;
				return $cookie_value;
			}
		}

		// No valid cookie - generate new gorilla food.
		$this->is_new_user = true;
		return inpipe_generate_gorilla_food();
	}

	/**
	 * Validate gorilla_food format.
	 *
	 * @since 1.0.9
	 *
	 * @param string $value Value to validate.
	 * @return bool True if valid format.
	 */
	private function is_valid( $value ) {
		return inpipe_validate_gorilla_food( $value );
	}

	/**
	 * Set or refresh the gorilla_food cookie.
	 *
	 * Uses PHP setcookie() which sends Set-Cookie HTTP header from server.
	 * This bypasses Safari ITP 7-day limitation for JavaScript cookies.
	 *
	 * IMPORTANT: Only sets cookie for NEW users to avoid polluting page cache.
	 * Returning users already have the cookie - no need to re-set it.
	 *
	 * @since 1.0.9
	 * @since 1.1.0 Only sets cookie for new users; simplified cookie path.
	 *
	 * @return bool True if cookie was set successfully.
	 */
	private function set_cookie() {
		// Only set cookie for new users.
		// Returning users already have the cookie - re-setting would pollute page cache
		// with Set-Cookie headers that get cached and served to other visitors.
		if ( ! $this->is_new_user ) {
			return false;
		}

		// Check if headers already sent.
		if ( headers_sent( $file, $line ) ) {
			inpipe_debug_log( sprintf( '[GorillaFood] Headers already sent in %s:%d', $file, $line ) );
			return false;
		}

		// Skip for bots.
		if ( $this->is_bot() ) {
			return false;
		}

		// Skip for admin pages (except AJAX).
		if ( is_admin() && ! wp_doing_ajax() ) {
			return false;
		}

		// Calculate expiry time.
		$expiry = time() + ( self::COOKIE_EXPIRY_DAYS * DAY_IN_SECONDS );

		// Cookie options for modern browsers.
		$options = array(
			'expires'  => $expiry,
			'path'     => '/',
			'domain'   => defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
			'secure'   => is_ssl(),
			'httponly' => true, // JS must read cookie when page is cached.
			'samesite' => 'Lax', // Allows navigation, blocks CSRF.
		);

		// Set the cookie using PHP's setcookie().
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- setcookie() handles escaping.
		$this->cookie_was_set = setcookie(
			self::COOKIE_NAME,
			$this->gorilla_food,
			$options
		);

		// Update superglobal for current request.
		if ( $this->cookie_was_set ) {
			$_COOKIE[ self::COOKIE_NAME ] = $this->gorilla_food;
		}

		return $this->cookie_was_set;
	}

	/**
	 * Get the current gorilla_food value.
	 *
	 * ALWAYS returns a value - even if cookie was not set (private browsing).
	 *
	 * @since 1.0.9
	 *
	 * @return string|null Gorilla Food value.
	 */
	public function get_gorilla_food() {
		return $this->gorilla_food;
	}

	/**
	 * Check if this is a new user.
	 *
	 * True if no valid existing cookie was found and a new ID was generated.
	 * Used by TS-Engine to calculate recognition_type:
	 * - is_new_user=false: "returning" user
	 * - is_new_user=true + fingerprint not seen: "genuine_new"
	 * - is_new_user=true + fingerprint seen: "incognito_or_cleared"
	 *
	 * @since 1.0.9
	 *
	 * @return bool True if new user (cookie just created).
	 */
	public function is_new_user() {
		return $this->is_new_user;
	}

	/**
	 * Check if cookie was successfully set.
	 *
	 * May be false in private browsing mode - gorilla_food value is still
	 * available for the current request.
	 *
	 * @since 1.0.9
	 *
	 * @return bool True if cookie was set.
	 */
	public function was_cookie_set() {
		return $this->cookie_was_set;
	}

	/**
	 * Basic bot detection.
	 *
	 * Skip cookie setting for bots to avoid polluting analytics.
	 * Note: gorilla_food value is still generated in memory for bots,
	 * but not persisted as a cookie.
	 *
	 * @since 1.0.9
	 *
	 * @return bool True if request is from a bot.
	 */
	private function is_bot() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked, not stored.
		if ( empty( $_SERVER['HTTP_USER_AGENT'] ) ) {
			return true;
		}

		$user_agent = strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) );

		$bot_patterns = array(
			'bot',
			'crawl',
			'spider',
			'slurp',
			'mediapartners',
			'facebookexternalhit',
			'linkedinbot',
			'twitterbot',
			'pingdom',
			'pagespeed',
			'googleother',
			'bingpreview',
			'yandex',
			'duckduckbot',
			'baiduspider',
			'semrush',
			'ahrefs',
			'mj12bot',
			'dotbot',
		);

		foreach ( $bot_patterns as $pattern ) {
			if ( strpos( $user_agent, $pattern ) !== false ) {
				return true;
			}
		}

		return false;
	}

}
