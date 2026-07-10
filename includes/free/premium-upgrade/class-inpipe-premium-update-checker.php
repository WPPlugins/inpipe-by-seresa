<?php
/**
 * Premium Update Checker Class.
 *
 * Surfaces a *display-only* "premium update available" reminder for sites that have
 * the premium overlay installed. It polls the Seresa Premium Downloader API on a
 * throttled (jittered) schedule and renders a notice row under the plugin in the
 * Plugins list. The actual update is applied by the premium-side updater + the REST
 * install flow — this class never performs an update itself.
 *
 * WordPress.org compliance: the free plugin is .org-hosted, so this class MUST NOT
 * filter WordPress's plugin-update transient or the plugin-information API. That
 * update slot belongs to the .org-published free plugin; injecting into it is both
 * forbidden by the Plugin Check updater rule and dangerous (it can clobber the real
 * free-plugin update). The reminder is therefore display-only.
 *
 * @package InPipe
 * @since   2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class InPipe_Premium_Update_Checker {

	/**
	 * @var InPipe_Premium_Update_Checker Singleton instance.
	 */
	private static $instance = null;

	/**
	 * Update check API endpoint.
	 *
	 * @var string
	 */
	private $api_url = 'https://sub.seresa.app/premium-downloader/v1/update-check';

	/**
	 * Transient key for cached update data.
	 *
	 * @var string
	 */
	private const CACHE_KEY = 'inpipe_premium_update_data';

	/**
	 * Cache duration: 12 hours in seconds.
	 *
	 * @var int
	 */
	private const CACHE_TTL = 43200;

	/**
	 * Option key for the jitter offset (seconds).
	 *
	 * @var string
	 */
	private const JITTER_OPTION = 'inpipe_update_check_jitter';

	/**
	 * Option key for last update check timestamp.
	 *
	 * @var string
	 */
	private const LAST_CHECK_OPTION = 'inpipe_last_update_check';

	/**
	 * The plugin file path relative to plugins directory.
	 *
	 * @var string
	 */
	private $plugin_basename = 'inpipe-by-seresa/inpipe-by-seresa.php';

	/**
	 * Safe time zones for jitter (in seconds within an hour).
	 * Avoids cron hot spots at :00, :15, :30, :45 ±5 min.
	 *
	 * @var array
	 */
	private const SAFE_ZONES = [
		[ 300, 600 ],   // :05 – :10
		[ 960, 1440 ],  // :16 – :24
		[ 2100, 2400 ], // :35 – :40
		[ 3000, 3300 ], // :50 – :55
	];

	/**
	 * Get singleton instance.
	 *
	 * @return InPipe_Premium_Update_Checker
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor — registers WordPress hooks.
	 */
	private function __construct() {
		// Only run on admin or cron contexts.
		if ( ! is_admin() && ! wp_doing_cron() ) {
			return;
		}

		// Refresh our own update-data cache on a throttled schedule. This deliberately
		// does NOT filter WordPress's plugin-update transient or the plugin-info API —
		// see the class docblock for the WordPress.org-compliance reason.
		add_action( 'admin_init', array( $this, 'maybe_refresh_update_cache' ) );

		// Display-only "update available" reminder row under the plugin in the list.
		add_action( 'after_plugin_row_' . $this->plugin_basename, array( $this, 'custom_update_row' ), 5, 2 );

		// Clear cache when subscription changes.
		add_action( 'inpipe_subscription_verified', array( $this, 'clear_update_cache' ) );
		add_action( 'inpipe_subscription_updated', array( $this, 'clear_update_cache' ) );
	}

	/**
	 * Refresh the cached premium-update data on a throttled schedule.
	 *
	 * Hooked to admin_init. Populates our own `inpipe_premium_update_data` transient
	 * as a side effect (the actual API call is jitter-throttled inside get_update_data()).
	 * It does NOT touch WordPress's plugin-update transient — the reminder is rendered
	 * separately and display-only by custom_update_row().
	 *
	 * @since 2.0.0
	 * @return void
	 */
	public function maybe_refresh_update_cache() {
		// Only relevant when the premium overlay is installed/active.
		if ( ! InPipe_Status_Manager::inpipe_is_premium_active() ) {
			return;
		}

		// Side effect: populates self::CACHE_KEY when a fresh check is due.
		$this->get_update_data();
	}

	/**
	 * Render a display-only "premium update available" reminder row.
	 *
	 * Hooked to `after_plugin_row_{basename}`, which WP fires for the plugin row
	 * regardless of update state. Reads our own cached update data — it does NOT
	 * consult or modify WordPress's plugin-update transient, so it never interferes
	 * with the .org-managed update slot for the free plugin. The "Update now" link
	 * points at the inPIPE admin page, where the premium installer does the work.
	 *
	 * @since 2.0.0
	 * @param string $file        Plugin basename.
	 * @param array  $plugin_data Plugin metadata.
	 * @return void
	 */
	public function custom_update_row( $file, $plugin_data ) {
		$update_data = $this->get_cached_update_data();

		if ( empty( $update_data['update_available'] ) ) {
			return;
		}

		$update_url = admin_url( 'admin.php?page=inpipe-admin&tab=settings&inpipe_action=scroll-to-update' );
		$colspan    = is_multisite() ? 4 : 3;

		$message = sprintf(
			/* translators: %s: new plugin version number */
			esc_html__( 'InPIPE Premium %s is available.', 'inpipe-by-seresa' ),
			esc_html( $update_data['latest_version'] ?? '' )
		);

		printf(
			'<tr class="plugin-update-tr active"><td colspan="%d" class="plugin-update colspanchange"><div class="update-message notice inline notice-warning notice-alt"><p>%s <a href="%s" style="font-weight: 600;">%s</a></p></div></td></tr>',
			absint( $colspan ),
			wp_kses_post( $message ),
			esc_url( $update_url ),
			esc_html__( 'Update now.', 'inpipe-by-seresa' )
		);
	}

	/**
	 * Get update data — from cache or fetch fresh.
	 *
	 * Applies jitter logic to spread API calls across safe time windows.
	 *
	 * @return array|null Update data array or null on failure.
	 */
	private function get_update_data() {
		// Check cache first.
		$cached = get_transient( self::CACHE_KEY );

		if ( false !== $cached ) {
			return $cached;
		}

		// Cache expired — apply jitter before calling API.
		if ( ! $this->should_check_now() ) {
			return null;
		}

		return $this->fetch_update_info();
	}

	/**
	 * Determine if enough time has passed to make a fresh API call.
	 *
	 * Uses the full CACHE_TTL (12h) as the check interval. Jitter is applied
	 * on the transient side (shorter TTL) so the cache expires early and gets
	 * refreshed before the next WP update cycle — no gap with null data.
	 *
	 * @return bool True if we should check now.
	 */
	private function should_check_now(): bool {
		$last_check = (int) get_option( self::LAST_CHECK_OPTION, 0 );

		// If never checked, check now.
		if ( 0 === $last_check ) {
			return true;
		}

		$elapsed = time() - $last_check;

		// Check interval is the full TTL minus jitter (same as transient lifetime).
		// This ensures the fetch fires as soon as the transient expires.
		$jitter = $this->get_or_create_jitter();

		return $elapsed >= ( self::CACHE_TTL - $jitter );
	}

	/**
	 * Get or create the jitter offset for this site.
	 *
	 * Picks a random second within one of the safe time zones and stores it
	 * permanently so the same site always offsets by the same amount.
	 *
	 * @return int Jitter offset in seconds.
	 */
	private function get_or_create_jitter(): int {
		$jitter = get_option( self::JITTER_OPTION );

		if ( false !== $jitter ) {
			return (int) $jitter;
		}

		// Pick a random safe zone, then a random second within it.
		$zone   = self::SAFE_ZONES[ wp_rand( 0, count( self::SAFE_ZONES ) - 1 ) ];
		$jitter = wp_rand( $zone[0], $zone[1] );

		update_option( self::JITTER_OPTION, $jitter, true );

		return $jitter;
	}

	/**
	 * Fetch update info from the Premium Downloader API.
	 *
	 * No HMAC required — uses same auth model as the download endpoint
	 * (subscription code + site domain verified server-side).
	 *
	 * @return array|null Update data on success, null on failure.
	 */
	private function fetch_update_info() {
		$version = $this->get_installed_premium_version();
		$code    = $this->get_subscription_code();
		$site    = inpipe_get_clean_site_domain();

		if ( empty( $version ) || empty( $code ) || empty( $site ) ) {
			// debug log removed for production
			return null;
		}

		$data = array(
			'code'    => $code,
			'site'    => $site,
			'version' => $version,
			'product' => 'unified-premium',
		);

		$response = wp_remote_post( $this->api_url, array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $data ),
			'timeout' => 10,
		) );

		if ( is_wp_error( $response ) ) {
			// debug log removed for production
			return null;
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );
		$result      = json_decode( $body, true );

		if ( 200 !== $status_code || empty( $result['success'] ) || ! isset( $result['data'] ) ) {
			// debug log removed for production
			return null;
		}

		$update_data = $result['data'];

		// Cache with jitter-reduced TTL so the transient expires early,
		// allowing a fresh fetch before the next WP update cycle.
		// This eliminates the gap where cached data would be null.
		$jitter    = $this->get_or_create_jitter();
		$cache_ttl = self::CACHE_TTL - $jitter;
		set_transient( self::CACHE_KEY, $update_data, $cache_ttl );
		update_option( self::LAST_CHECK_OPTION, time(), true );

		return $update_data;
	}

	/**
	 * Get the currently installed premium version.
	 *
	 * @return string|null Version string or null if not found.
	 */
	private function get_installed_premium_version() {
		// Prefer the constant (set by premium plugin).
		if ( defined( 'INPIPE_PREMIUM_VERSION' ) ) {
			return INPIPE_PREMIUM_VERSION;
		}

		// Fall back to the stored option.
		$version = get_option( 'inpipe_premium_version', null );

		return $version ?: null;
	}

	/**
	 * Get the subscription code from the pluginsettings table.
	 *
	 * Uses the same pattern as InPipe_Status_Manager::inpipe_sync_from_subscriber_app().
	 *
	 * @return string|null Subscription code or null if not found.
	 */
	private function get_subscription_code() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'inpipe_pluginsettings';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$code = $wpdb->get_var(
			"SELECT subscription_key FROM {$table_name}
			 WHERE subscription_key IS NOT NULL AND subscription_key != ''
			 ORDER BY updated_at DESC LIMIT 1"
		);

		return $code ?: null;
	}

	/**
	 * Clear the cached update data.
	 *
	 * Called when subscription changes so the next check gets fresh data.
	 */
	public function clear_update_cache() {
		delete_transient( self::CACHE_KEY );
		delete_option( self::LAST_CHECK_OPTION );
	}

	/**
	 * Get the cached update data (for REST API consumption).
	 *
	 * @return array|null Cached update data or null if no cache.
	 */
	public function get_cached_update_data() {
		$cached = get_transient( self::CACHE_KEY );
		return ( false !== $cached ) ? $cached : null;
	}

	/**
	 * Get update data with lazy fetch (for REST API consumption).
	 *
	 * Returns cached data if available; otherwise attempts a fresh fetch
	 * respecting the jitter window. This avoids returning null to the
	 * frontend when the transient has simply expired.
	 *
	 * @since 2.0.0
	 * @return array|null Update data or null if fetch is not yet due.
	 */
	public function get_update_data_lazy() {
		return $this->get_update_data();
	}

	/**
	 * Force a fresh update check (for manual trigger from Vue dashboard).
	 *
	 * Bypasses jitter and cache — intended for user-initiated checks only.
	 *
	 * @return array|null Update data on success, null on failure.
	 */
	public function force_check() {
		delete_transient( self::CACHE_KEY );
		return $this->fetch_update_info();
	}

	/**
	 * Clean up options and transients on uninstall.
	 *
	 * @since 2.0.0
	 */
	public static function cleanup() {
		delete_transient( self::CACHE_KEY );
		delete_option( self::JITTER_OPTION );
		delete_option( self::LAST_CHECK_OPTION );
	}
}
