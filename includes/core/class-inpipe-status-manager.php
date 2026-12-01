<?php
/**
 * InPipe Premium Status Management Class - Modern PHP 8.1+ Refactored Version.
 *
 * Provides a unified, reliable system for detecting and managing premium plugin status.
 * Implements single source of truth architecture: Custom Table → WordPress Options → Cached Status Methods.
 *
 * @package InPipe
 * @subpackage Core
 * @since 1.0.1
 * @since 1.0.5 Added 'trialing' status support for trial subscriptions.
 * @author Seresa
 * @license GPL-2.0+
 * @requires PHP 8.3+
 * @requires WordPress 6.4+
 */

// Prevent direct access.
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Premium State Enum.
 * 
 * Defines the three possible premium states using modern PHP 8.1+ enum.
 * 
 * @since 1.0.1
 */
enum InPipe_Premium_State: string {
    case FREE = 'free';
    case SUBSCRIPTION_ACTIVE = 'subscription_active';
    case PREMIUM_ACTIVE = 'premium_active';
    
    /**
     * Check if this state indicates premium features should be active.
     *
     * @since 1.0.1
     * @return bool True if premium features should be active.
     */
    public function isPremium(): bool {
        return $this === self::PREMIUM_ACTIVE;
    }
    
    /**
     * Check if upgrade tools should be shown.
     *
     * @since 1.0.1
     * @return bool True if upgrade tools should be shown.
     */
    public function needsUpgradeTools(): bool {
        return match($this) {
            self::FREE, self::SUBSCRIPTION_ACTIVE => true,
            self::PREMIUM_ACTIVE => false,
        };
    }
    
    /**
     * Get human-readable description.
     *
     * @since 1.0.1
     * @return string Human-readable state description.
     */
    public function getDescription(): string {
        return match($this) {
            self::FREE => 'Free version - no premium subscription',
            self::SUBSCRIPTION_ACTIVE => 'Premium subscription active - files need installation',
            self::PREMIUM_ACTIVE => 'Premium fully active - subscription and files available',
        };
    }
}

/**
 * Subscription Data Value Object.
 * 
 * Immutable data structure for subscription information.
 * 
 * @since 1.0.1
 */
class InPipe_Subscription_Data {
    
    /**
     * Subscription status
     * @var string
     */
    public $status;
    
    /**
     * Subscription plan
     * @var string
     */
    public $plan;
    
    /**
     * Expiry timestamp
     * @var string|null
     */
    public $expires_at;
    
    /**
     * Creation timestamp
     * @var string|null
     */
    public $created_at;
    
    /**
     * Last sync timestamp
     * @var string|null
     */
    public $last_synced;
    
    /**
     * Constructor.
     *
     * @since 1.0.1
     * @param string      $status      Subscription status.
     * @param string      $plan        Subscription plan.
     * @param string|null $expires_at  Expiry timestamp.
     * @param string|null $created_at  Creation timestamp.
     * @param string|null $last_synced Last sync timestamp.
     */
    public function __construct(
        string $status,
        string $plan,
        ?string $expires_at,
        ?string $created_at = null,
        ?string $last_synced = null
    ) {
        $this->status = $status;
        $this->plan = $plan;
        $this->expires_at = $expires_at;
        $this->created_at = $created_at;
        $this->last_synced = $last_synced;
    }
    
    /**
     * Check if subscription is currently valid.
     *
     * @since 1.0.1
     * @since 1.0.5 Added 'trialing' to valid statuses and 'trial' to valid plans.
     * @since 2.0.0 Added 'harvest' and 'entry' to valid plans, removed 'business'.
     * @return bool True if subscription is valid.
     */
    public function isValid(): bool {
        $is_active = in_array( $this->status, array( 'active', 'trialing' ), true );
        $is_expired = $this->expires_at ? (time() > strtotime($this->expires_at)) : false;
        $valid_plan = in_array(strtolower($this->plan), ['pro', 'premium', 'trial', 'harvest', 'entry']);

        return $is_active && !$is_expired && $valid_plan;
    }
    
    /**
     * Create from WordPress options array.
     *
     * @since 1.0.1
     * @param array $data WordPress options data.
     * @return self New subscription data instance.
     */
    public static function fromOptions(array $data): self {
        return new self(
            $data['status'] ?? 'inactive',
            $data['plan'] ?? 'free',
            $data['expires_at'] ?? null,
            $data['created_at'] ?? null,
            $data['last_synced'] ?? null
        );
    }
    
    /**
     * Convert to WordPress options array.
     *
     * @since 1.0.1
     * @return array WordPress options array.
     */
    public function toArray(): array {
        return [
            'status' => $this->status,
            'plan' => $this->plan,
            'expires_at' => $this->expires_at,
            'created_at' => $this->created_at,
            'last_synced' => $this->last_synced,
        ];
    }
}

/**
 * InPipe Premium Status Management Class - Modern Implementation.
 *
 * Uses modern PHP 8.1+ features with clean architecture patterns.
 * 
 * @since 1.0.1
 */
final class InPipe_Status_Manager {
    
    // Static cache properties
    private static $subscription_cache = null;
    private static $files_cache = null; 
    private static $state_cache = null;
    
    /**
     * Cache for premium status to avoid repeated calculations.
     *
     * @since 1.0.1
     * @var bool|null Cached premium status.
     */
    private static ?bool $is_premium = null;
    
    /**
     * Cache for premium state to avoid repeated calculations.
     *
     * @since 1.0.1
     * @var InPipe_Premium_State|null Cached premium state.
     */
    private static ?InPipe_Premium_State $premium_state = null;
    
    /**
     * Cache for subscription data.
     *
     * @since 1.0.1
     * @var InPipe_Subscription_Data|null Cached subscription data.
     */
    private static ?InPipe_Subscription_Data $subscription_data = null;
    
    /**
     * Cache for premium files existence.
     *
     * @since 1.0.1
     * @var bool|null Cached files existence status.
     */
    private static ?bool $has_files = null;
    
    /**
     * Database option keys.
     *
     * @since 1.0.1
     */
    private const STATUS_OPTION_KEY = 'inpipe_premium_status';
    private const ENABLED_DATE_KEY = 'inpipe_premium_enabled_date';
    private const SUBSCRIPTION_OPTION_KEY = 'inpipe_subscription';
    private const LAST_SYNC_KEY = 'inpipe_subscription_last_sync';
    
    /**
     * Premium file paths to check.
     *
     * @since 1.0.1
     */
    private const PREMIUM_FILES = [
        'includes/premium/inpipe-premium-functions.php',
        'includes/premium/api/class-inpipe-premium-api-endpoints.php'
    ];
    
    /**
     * Prevent instantiation - static class only.
     *
     * @since 1.0.1
     */
    private function __construct() {}
    
    /**
     * Check if user has a valid and active premium subscription.
     *
     * This method performs a direct database check and avoids the settings manager
     * to prevent circular dependencies during early initialization.
     *
     * @since 1.0.1
     * @since 1.0.2 Updated subscription query to check multiple statuses (active, paused, suspended, expired, cancelled)
     * @since 1.0.5 Added 'trialing' to valid subscription statuses for trial subscriptions.
     * @return bool True if subscription is active and valid, false otherwise.
     */
    public static function inpipe_has_premium_subscription(): bool {
        // Return cached result if already validated
        if ( null !== self::$subscription_cache ) {
            // debug log removed for production
            return self::$subscription_cache;
        }

        global $wpdb;

        $table_key = 'inpipe_pluginsettings';
        $is_valid  = false;

        // debug log removed for production

        // Whitelist enforcement to prevent SQL injection
        if ( ! InPipe_DB_Helper::inpipe_is_table_allowed( $table_key ) ) {
            // debug log removed for production
            self::$subscription_cache = false;
            return false;
        }

        $table_name = $wpdb->prefix . $table_key;

        // Validate table exists using safe prepared statement
        $table_exists = $wpdb->get_var(
            $wpdb->prepare(
                'SHOW TABLES LIKE %s',
                $table_name
            )
        );
        
        if ( $table_exists !== $table_name ) {
            // debug log removed for production
            self::$subscription_cache = false;
            return false;
        }
        
        // debug log removed for production

        // Add try/catch for database fallback handling
        try {
            $subscription = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT subscription_status, subscription_type, subscription_expiry
                    FROM {$table_name}
                    WHERE subscription_status IN (%s, %s, %s, %s, %s, %s)
                    ORDER BY updated_at DESC
                    LIMIT 1",
                    'active',
                    'trialing',
                    'paused',
                    'suspended',
                    'expired',
                    'cancelled'
                ),
                ARRAY_A
            );

            if ( $subscription ) {
                $is_valid = true;

                // debug log removed for production
            }
            // debug log removed for production
        } catch (Exception $e) {
            // Fallback to install.php defaults if query fails (missing columns)
            // debug log removed for production
            
            // Use defaults from install.php: subscription_status = 'inactive'
            $is_valid = false;
        }

        // Cache the result to avoid repeated DB hits
        self::$subscription_cache = $is_valid;

        // debug log removed for production

        return $is_valid;
    }
    
    /**
     * Get current premium state using modern enum.
     *
     * @since 1.0.1
     * @return InPipe_Premium_State Current premium state.
     */
    public static function inpipe_get_premium_state(): InPipe_Premium_State {
        if (self::$state_cache !== null) return self::$state_cache;
        
        // debug log removed for production
        
        $result = self::calculatePremiumState();
        self::$state_cache = $result; // Cache the result
        return $result;
    }
    
    /**
     * Check if premium features are currently active.
     *
     * @since 1.0.1
     * @return bool True if premium features are active, false otherwise.
     */
    public static function inpipe_is_premium_active(): bool {
        // debug log removed for production
        
        if (self::$is_premium !== null) {
            // debug log removed for production
            return self::$is_premium;
        }
        
        $state = self::inpipe_get_premium_state();
        $is_premium = $state->isPremium();
        
        // If premium is active, ensure database flag is set
        if ($is_premium) {
            $db_status = get_option(self::STATUS_OPTION_KEY, 'free');
            if ($db_status !== 'active') {
                // debug log removed for production
                self::inpipe_enable_premium();
            }
        }
        
        // debug log removed for production
        
        return self::$is_premium = $is_premium;
    }
    
    /**
     * Check if premium files are installed.
     *
     * @since 1.0.1
     * @return bool True if premium files are installed, false otherwise
     */
    public static function inpipe_has_premium_files(): bool {
        // Return cached result if available
        if (self::$files_cache !== null) {
            // debug log removed for production
            return self::$files_cache;
        }
        
        $has_files = false;
        $premium_dir = plugin_dir_path(dirname(dirname(__FILE__))) . 'includes/premium';
        
        // debug log removed for production
        
        // Check each required file individually
        foreach (self::PREMIUM_FILES as $file) {
            $file_path = plugin_dir_path(dirname(dirname(__FILE__))) . $file;
            if (file_exists($file_path)) {
                $has_files = true;
                // debug log removed for production
            } else {
                // debug log removed for production
                $has_files = false;
                break; // Exit on first missing file
            }
        }
        
        // If files check passed, verify in options as secondary check
        if ($has_files) {
            $options_check = (
                get_option('inpipe_premium_status') === 'active' || 
                get_option('inpipe_has_premium') === '1'
            );
            
            if (!$options_check) {
                // debug log removed for production
                $has_files = false;
            }
        }
        
        // Cache the result
        self::$files_cache = $has_files;
        
        // debug log removed for production
        
        return $has_files;
    }
    
    /**
     * Check if upgrade tools should be loaded.
     *
     * @since 1.0.1
     * @return bool True if upgrade tools needed, false otherwise.
     */
    public static function inpipe_needs_upgrade_tools(): bool {
        $state = self::inpipe_get_premium_state();
        $needs_tools = $state->needsUpgradeTools();
        
        // debug log removed for production
        
        return $needs_tools;
    }
    
    /**
     * Check if plugin is in free mode.
     *
     * @since 1.0.1
     * @return bool True if in free mode, false if premium.
     */
    public static function inpipe_is_free_mode(): bool {
        $is_free = !self::inpipe_is_premium_active();
        
        // debug log removed for production
        
        return $is_free;
    }
    
    /**
     * Get current plugin mode as string.
     *
     * @since 1.0.1
     * @return string 'premium' or 'free'.
     */
    public static function inpipe_get_current_mode(): string {
        $mode = self::inpipe_is_premium_active() ? 'premium' : 'free';
        
        // debug log removed for production
        
        return $mode;
    }
    
    /**
     * Enable premium mode.
     *
     * @since 1.0.1
     * @return void
     */
    public static function inpipe_enable_premium(): void {
        // debug log removed for production
        
        // Set database flags
        update_option(self::STATUS_OPTION_KEY, 'active', autoload: false);
        update_option(self::ENABLED_DATE_KEY, current_time('mysql'), autoload: false);
        
        // Clear cache to force re-evaluation
        self::inpipe_clear_cache();
        
        // debug log removed for production
        
        /**
         * Fires when premium mode is enabled.
         *
         * @since 1.0.1
         * @param string $enabled_date The date/time when premium was enabled.
         */
        do_action('inpipe_premium_enabled', current_time('mysql'));
    }
    
    /**
     * Disable premium mode (rollback to free).
     *
     * @since 1.0.1
     * @return void
     */
    public static function inpipe_disable_premium(): void {
        // debug log removed for production
        
        // Remove database flags
        update_option(self::STATUS_OPTION_KEY, 'free', autoload: false);
        delete_option(self::ENABLED_DATE_KEY);
        
        // Clear cache
        self::inpipe_clear_cache();
        
        // debug log removed for production
        
        /**
         * Fires when premium mode is disabled.
         *
         * @since 1.0.1
         */
        do_action('inpipe_premium_disabled');
    }
    
    /**
     * Get the premium version number.
     *
     * @since 1.0.1
     * @since 2.0.0 Prefers INPIPE_PREMIUM_VERSION constant over database option.
     * @return string|false Premium version number, or false if not premium.
     */
    public static function inpipe_get_premium_version(): string|false {
        if (!self::inpipe_is_premium_active()) {
            // debug log removed for production
            return false;
        }
        
        // Prefer the constant (set by premium module at load time), fall back to DB option.
        $version = defined( 'INPIPE_PREMIUM_VERSION' ) ? INPIPE_PREMIUM_VERSION : get_option( 'inpipe_premium_version', '1.0.0' );
        
        // debug log removed for production
        
        return $version;
    }
    
    /**
     * Get comprehensive debug information about premium status.
     *
     * @since 1.0.1
     * @return array Debug information array.
     */
    public static function inpipe_get_debug_info(): array {
        // debug log removed for production
        
        $state = self::inpipe_get_premium_state();
        
        $debug_info = [
            'is_premium_active' => self::inpipe_is_premium_active(),
            'premium_state' => $state->value,
            'state_description' => $state->getDescription(),
            'has_subscription' => self::inpipe_has_premium_subscription(),
            'has_files' => self::inpipe_has_premium_files(),
            'subscription_data' => self::getSubscriptionData()?->toArray(),
            'db_status' => get_option(self::STATUS_OPTION_KEY, 'not_set'),
            'premium_version' => self::inpipe_get_premium_version(),
            'enabled_date' => get_option(self::ENABLED_DATE_KEY, 'not_set'),
            'last_sync' => get_option(self::LAST_SYNC_KEY, 'never'),
        ];
        
        // debug log removed for production
        
        return $debug_info;
    }
    
    /**
     * Clear all caches.
     *
     * @since 1.0.1
     * @return void
     */
    public static function inpipe_clear_cache(): void {
        // debug log removed for production
        
        // Clear all caches
        self::$is_premium = null;
        self::$premium_state = null;
        self::$subscription_data = null;
        self::$has_files = null;
        self::$subscription_cache = null;
        self::$files_cache = null;
        self::$state_cache = null;
        
        // Clear any transients or object cache
        wp_cache_delete('inpipe_premium_status', 'options');
        
        // debug log removed for production
    }
    
    /**
     * Sync subscription data from custom table to WordPress options.
     *
     * This method avoids the Settings Manager to prevent circular dependencies.
     *
     * @since 1.0.1
     * @return bool True if sync was successful, false otherwise.
     */
    public static function inpipe_sync_subscription_data(): bool {
        global $wpdb;

        // debug log removed for production

        $table_key = 'inpipe_pluginsettings';

        // Enforce table whitelist to prevent SQL injection
        if ( ! InPipe_DB_Helper::inpipe_is_table_allowed( $table_key ) ) {
            // debug log removed for production
            return false;
        }

        $table_name = $wpdb->prefix . $table_key;

        // Check if table exists using a prepared statement
        $table_exists = $wpdb->get_var(
            $wpdb->prepare(
                'SHOW TABLES LIKE %s',
                $table_name
            )
        );

        if ( $table_exists !== $table_name ) {
            // debug log removed for production
            return false;
        }

        // Add try/catch for database fallback handling
        try {
            $settings = $wpdb->get_row(
                "SELECT subscription_status, subscription_type, subscription_expiry, subscription_creation, updated_at 
                FROM {$table_name} 
                ORDER BY updated_at DESC 
                LIMIT 1"
            );
        } catch (Exception $e) {
            // Query failed - likely missing columns
            // debug log removed for production
            $settings = null;
        }

        if ( ! $settings ) {
            // debug log removed for production

            $default_subscription = new InPipe_Subscription_Data(
                status: 'inactive',
                plan: 'free',
                expires_at: null,
                created_at: current_time( 'mysql', true ),
                last_synced: current_time( 'mysql', true )
            );

            update_option( self::SUBSCRIPTION_OPTION_KEY, $default_subscription->toArray(), false );
            update_option( self::LAST_SYNC_KEY, time(), false );

            // debug log removed for production

            return true;
        }

        // Build subscription object from retrieved row - ensure it matches install.php defaults exactly
        $subscription_data = new InPipe_Subscription_Data(
            status: $settings->subscription_status ?? 'inactive',    // matches install.php default
            plan: $settings->subscription_type ?? 'free',           // matches install.php default
            expires_at: $settings->subscription_expiry ?? null,
            created_at: $settings->subscription_creation ?? null,
            last_synced: current_time( 'mysql', true )
        );

        // Update synced data in wp_options. MERGE over the existing option so that
        // premium-enriched fields (current_period_end, plan_brand_name, subscription_key,
        // outpipes_*, inpipes_*, owned_addons, customer, etc.) survive this normalization.
        // Replacing the option outright here clobbered premium's data on every hourly
        // sync and on every subscription-change event (on_subscription_changed), which
        // was the root cause of stale / mismatched subscription data in the admin. Free
        // still owns and refreshes its canonical fields (status/plan/expires_at/
        // created_at/last_synced); it just no longer drops premium's extra keys.
        $existing_subscription = get_option( self::SUBSCRIPTION_OPTION_KEY, array() );
        if ( ! is_array( $existing_subscription ) ) {
            $existing_subscription = array();
        }
        update_option(
            self::SUBSCRIPTION_OPTION_KEY,
            array_merge( $existing_subscription, $subscription_data->toArray() ),
            false
        );
        update_option( self::LAST_SYNC_KEY, time(), false );

        // Clear transient/plugin cache if any
        self::inpipe_clear_cache();

        // debug log removed for production

        // Also fetch usage data from Subscriber App API
        // This updates inpipe_usage_data and inpipe_last_webhook
        self::inpipe_sync_from_subscriber_app();

        return true;
    }
    
    /**
     * Fetch usage and subscription data from Subscriber App API.
     *
     * Called by inpipe_sync_subscription_data to get fresh data from Subscriber App.
     * Updates inpipe_usage_data option and inpipe_last_webhook timestamp.
     *
     * @since 1.1.0
     * @return bool True if API sync was successful, false otherwise.
     */
    private static function inpipe_sync_from_subscriber_app(): bool {
        global $wpdb;

        // Get subscription key from pluginsettings
        $table_name = $wpdb->prefix . 'inpipe_pluginsettings';
        $subscription_key = $wpdb->get_var(
            "SELECT subscription_key FROM {$table_name}
             WHERE subscription_key IS NOT NULL AND subscription_key != ''
             ORDER BY updated_at DESC LIMIT 1"
        );

        if ( empty( $subscription_key ) ) {
            // debug log removed for production
            return false;
        }

        // Get site URL (normalized domain)
        $site_url = wp_parse_url( site_url(), PHP_URL_HOST );
        if ( empty( $site_url ) ) {
            // debug log removed for production
            return false;
        }

        // Generate HMAC signature for Subscriber App API
        $secret    = $subscription_key . $site_url;
        $signature = hash_hmac( 'sha256', $subscription_key, $secret );

        // Subscriber App API endpoint
        $api_url = 'https://sub.seresa.app/premium-subscriber/v1/wordpress/subscription';

        // debug log removed for production

        // Make the API request
        $response = wp_remote_get( $api_url, array(
            'timeout' => 30,
            'headers' => array(
                'X-WordPress-Signature' => $signature,
                'X-Site-Url'            => $site_url,
                'X-Subscription-Key'    => $subscription_key,
                'Content-Type'          => 'application/json',
                'Accept'                => 'application/json',
            ),
        ) );

        if ( is_wp_error( $response ) ) {
            // debug log removed for production
            return false;
        }

        $status_code = wp_remote_retrieve_response_code( $response );
        if ( $status_code !== 200 ) {
            // debug log removed for production
            return false;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( empty( $body['success'] ) || empty( $body['data'] ) ) {
            // debug log removed for production
            return false;
        }

        $data = $body['data'];

        // Save usage data if present
        if ( ! empty( $data['usage_data'] ) ) {
            $usage_data = array(
                'events_used_this_month'         => $data['usage_data']['events_used_this_month'] ?? 0,
                'events_allowance'               => $data['usage_data']['events_allowance'] ?? 800000,
                'events_remaining'               => $data['usage_data']['events_remaining'] ?? 0,
                'events_overage'                 => $data['usage_data']['events_overage'] ?? 0,
                'events_purchased_remaining'     => $data['usage_data']['events_purchased_remaining'] ?? 0,
                'event_packs_purchased_this_cycle' => $data['usage_data']['event_packs_purchased_this_cycle'] ?? 0,
                'event_pack_size'                => $data['usage_data']['event_pack_size'] ?? 200000,
                'event_pack_price'               => $data['usage_data']['event_pack_price'] ?? 10,
                'event_packs_limit'              => $data['usage_data']['event_packs_limit'] ?? 3,
                'updated_at'                     => current_time( 'mysql', true ),
            );
            update_option( 'inpipe_usage_data', $usage_data, false );

            // debug log removed for production
        }

        // Update last webhook timestamp
        update_option( 'inpipe_last_webhook', current_time( 'mysql', true ), false );

        // debug log removed for production

        return true;
    }

    /**
     * Check if sync is needed based on time interval.
     *
     * @since 1.0.1
     * @return bool True if sync is needed.
     */
    public static function inpipe_needs_sync(): bool {
        $last_sync = get_option(self::LAST_SYNC_KEY, 0);
        $sync_interval = 5 * MINUTE_IN_SECONDS; // 5 minutes
        $needs_sync = (time() - $last_sync) > $sync_interval;
        
        // debug log removed for production
        
        return $needs_sync;
    }
    
    /**
     * Initialize the Status Manager - call this on plugin load.
     *
     * @since 1.0.1
     * @return void
     */
    public static function init(): void {
        // debug log removed for production
        
        // Ensure subscription data exists on first load
        self::ensureSubscriptionDataExists();
        
        // Set up hooks for automatic sync
        add_action('inpipe_subscription_updated', [self::class, 'on_subscription_changed']);
        add_action('inpipe_payment_status_changed', [self::class, 'on_subscription_changed']);
        add_action('inpipe_webhook_processed', [self::class, 'on_subscription_changed']);
        
        // Hook into the upgrade process phases
        add_action('inpipe_subscription_verified', [self::class, 'on_subscription_changed']); // Phase 2
        add_action('inpipe_premium_integrated', [self::class, 'on_premium_integrated']); // Phase 6
        add_action('inpipe_premium_files_installed', [self::class, 'on_premium_files_installed']); // Phase 5
        
        // Schedule periodic sync as fallback - aligned to the top of the hour
        if (!wp_next_scheduled('inpipe_sync_subscription_data')) {
            $next_hour = strtotime(gmdate('Y-m-d H:00:00', time() + HOUR_IN_SECONDS));
            wp_schedule_event($next_hour, 'hourly', 'inpipe_sync_subscription_data');
            // debug log removed for production
        }
        add_action('inpipe_sync_subscription_data', [self::class, 'inpipe_sync_subscription_data']);

        // Check and auto-disable event tracking if subscription is not active on load
        // This catches cases where subscription expired while site was offline
        self::maybe_disable_event_tracking();

        // debug log removed for production
    }
    
    /**
     * Handle subscription changes by forcing immediate sync.
     *
     * @since 1.0.1
     * @since 1.0.7 Added auto-disable of event tracking when subscription becomes inactive.
     * @return void
     */
    public static function on_subscription_changed(): void {
        // Clear all caches when subscription changes
        self::$subscription_cache = null;
        self::$files_cache = null;
        self::$state_cache = null;

        // Force sync of subscription data
        self::inpipe_sync_subscription_data();

        // Log new state
        $new_state = self::inpipe_get_premium_state();

        // debug log removed for production

        // Auto-disable event tracking if subscription is no longer active
        self::maybe_disable_event_tracking();
    }

    /**
     * Auto-disable event tracking when subscription is not active.
     *
     * This prevents events from being tracked when the subscription has expired,
     * been suspended, cancelled, or is otherwise not in an active state.
     *
     * @since 1.0.7
     * @return void
     */
    public static function maybe_disable_event_tracking(): void {
        global $wpdb;

        $table_key = 'inpipe_pluginsettings';

        // Check table whitelist
        if ( ! InPipe_DB_Helper::inpipe_is_table_allowed( $table_key ) ) {
            return;
        }

        $table_name = $wpdb->prefix . $table_key;

        // Check if table exists before querying (table may not exist on fresh free installs)
        $table_exists = $wpdb->get_var(
            $wpdb->prepare(
                'SHOW TABLES LIKE %s',
                $table_name
            )
        );

        if ( $table_exists !== $table_name ) {
            // Table doesn't exist yet - nothing to check
            return;
        }

        // Get current subscription status
        $subscription_status = $wpdb->get_var(
            "SELECT subscription_status FROM {$table_name} ORDER BY updated_at DESC LIMIT 1"
        );

        // Only active and trialing subscriptions should have event tracking enabled
        $active_statuses = array( 'active', 'trialing' );

        if ( ! in_array( $subscription_status, $active_statuses, true ) ) {
            // Get current premium settings
            $premium_settings = get_option( 'inpipe_premium_settings', array() );

            // Check if event tracking is currently enabled
            if ( ! empty( $premium_settings['eventTrackingEnabled'] ) ) {
                // Disable event tracking
                $premium_settings['eventTrackingEnabled'] = false;
                update_option( 'inpipe_premium_settings', $premium_settings );

                // debug log removed for production
            }
        }
    }
    
    /**
     * Hook method called when premium integration is complete
     *
     * @since 1.0.1
     * @return void
     */
    public static function on_premium_integrated(): void {
        self::$subscription_cache = null;
        self::$files_cache = null;
        self::$state_cache = null;
        update_option('inpipe_premium_status', 'active');
        update_option('inpipe_premium_enabled_date', current_time('mysql'));
        self::inpipe_sync_subscription_data();
    }
    
    /**
     * Handle premium files installation (Phase 5).
     *
     * @since 1.0.1
     * @return void
     */
    public static function on_premium_files_installed(): void {
        self::$subscription_cache = null;
        self::$files_cache = null;
        self::$state_cache = null;
        self::inpipe_sync_subscription_data();
    }
    
    /**
     * Ensure subscription data exists in options, create if missing.
     *
     * @since 1.0.1
     * @return void
     */
    private static function ensureSubscriptionDataExists(): void {
        $subscription_data = get_option(self::SUBSCRIPTION_OPTION_KEY, null);
        
        if ($subscription_data === null) {
            // debug log removed for production
            
            self::inpipe_sync_subscription_data();
            
            // debug log removed for production
        }
        // debug log removed for production
    }
    
    /**
     * Calculate premium state based on subscription and files.
     *
     * @since 1.0.1
     * @return InPipe_Premium_State The calculated premium state.
     */
    private static function calculatePremiumState(): InPipe_Premium_State {
        // debug log removed for production
        
        $has_subscription = self::inpipe_has_premium_subscription();
        $has_files = self::inpipe_has_premium_files();
        
        $state = match(true) {
            !$has_subscription => InPipe_Premium_State::FREE,
            $has_subscription && $has_files => InPipe_Premium_State::PREMIUM_ACTIVE,
            default => InPipe_Premium_State::SUBSCRIPTION_ACTIVE,
        };
        
        // debug log removed for production
        
        return $state;
    }
    
    /**
     * Get subscription data from WordPress options with auto-sync fallback.
     *
     * @since 1.0.1
     * @return InPipe_Subscription_Data|null Subscription data or null if not found.
     */
    private static function getSubscriptionData(): ?InPipe_Subscription_Data {
        if (self::$subscription_data !== null) {
            // debug log removed for production
            return self::$subscription_data;
        }
        
        // debug log removed for production
        
        $subscription_array = get_option(self::SUBSCRIPTION_OPTION_KEY, []);
        
        // If options don't exist or are empty, try to sync from custom table
        if (empty($subscription_array) || !is_array($subscription_array)) {
            // debug log removed for production
            
            if (self::inpipe_sync_subscription_data()) {
                // Try again after sync
                $subscription_array = get_option(self::SUBSCRIPTION_OPTION_KEY, []);
                
                // debug log removed for production
            }
        }
        
        // Check if we have data after potential sync
        if (empty($subscription_array) || !is_array($subscription_array)) {
            // debug log removed for production
            return self::$subscription_data = null;
        }
        
        $subscription_data = InPipe_Subscription_Data::fromOptions($subscription_array);
        
        // debug log removed for production
        
        return self::$subscription_data = $subscription_data;
    }
    
    /**
     * Check if premium files actually exist.
     *
     * @since 1.0.1
     * @return bool True if any premium files exist.
     */
    private static function checkPremiumFiles(): bool {
        // debug log removed for production
        
        $found_files = array_filter(
            self::PREMIUM_FILES,
            fn($file) => file_exists(INPIPE_PATH . $file)
        );
        
        $has_files = !empty($found_files);
        
        // debug log removed for production
        
        return $has_files;
    }
    
    /**
     * Debug logging helper.
     *
     * @since 1.0.1
     * @param string $message Log message.
     * @param array  $context Additional context data.
     * @return void
     */
    private static function debugLog(string $message, array $context = []): void {
        if (function_exists('inpipe_debug_log')) {
            inpipe_debug_log($message, $context);
        }
    }
}

// Initialize the Status Manager
add_action('plugins_loaded', [InPipe_Status_Manager::class, 'init']);

// Legacy compatibility functions - will be removed in future version
if (!function_exists('inpipe_is_premium_active')) {
    /**
     * Check if premium features are active.
     *
     * @deprecated 1.0.1 Use InPipe_Status_Manager::inpipe_is_premium_active() instead.
     * @since 1.0.1
     * @return bool True if premium is active.
     */
    function inpipe_is_premium_active(): bool {
        return InPipe_Status_Manager::inpipe_is_premium_active();
    }
}

if (!function_exists('inpipe_get_premium_state')) {
    /**
     * Get current premium state.
     *
     * @deprecated 1.0.1 Use InPipe_Status_Manager::inpipe_get_premium_state() instead.
     * @since 1.0.1
     * @return string For backward compatibility, returns string value of enum.
     */
    function inpipe_get_premium_state(): string {
        return InPipe_Status_Manager::inpipe_get_premium_state()->value;
    }
}

if (!function_exists('inpipe_has_premium_subscription')) {
    /**
     * Check if user has premium subscription.
     *
     * @deprecated 1.0.1 Use InPipe_Status_Manager::inpipe_has_premium_subscription() instead.
     * @since 1.0.1
     * @return bool True if subscription is active.
     */
    function inpipe_has_premium_subscription(): bool {
        return InPipe_Status_Manager::inpipe_has_premium_subscription();
    }
}

if (!function_exists('inpipe_has_premium_files')) {
    /**
     * Check if premium files exist.
     *
     * @deprecated 1.0.1 Use InPipe_Status_Manager::inpipe_has_premium_files() instead.
     * @since 1.0.1
     * @return bool True if premium files exist.
     */
    function inpipe_has_premium_files(): bool {
        return InPipe_Status_Manager::inpipe_has_premium_files();
    }
}

if (!function_exists('inpipe_needs_upgrade_tools')) {
    /**
     * Check if upgrade tools should be loaded.
     *
     * @deprecated 1.0.1 Use InPipe_Status_Manager::inpipe_needs_upgrade_tools() instead.
     * @since 1.0.1
     * @return bool True if upgrade tools needed.
     */
    function inpipe_needs_upgrade_tools(): bool {
        return InPipe_Status_Manager::inpipe_needs_upgrade_tools();
    }
}

if (!function_exists('inpipe_is_free_mode')) {
    /**
     * Check if plugin is in free mode.
     *
     * @deprecated 1.0.1 Use InPipe_Status_Manager::inpipe_is_free_mode() instead.
     * @since 1.0.1
     * @return bool True if in free mode.
     */
    function inpipe_is_free_mode(): bool {
        return InPipe_Status_Manager::inpipe_is_free_mode();
    }
}

if (!function_exists('inpipe_get_current_mode')) {
    /**
     * Get current plugin mode as string.
     *
     * @deprecated 1.0.1 Use InPipe_Status_Manager::inpipe_get_current_mode() instead.
     * @since 1.0.1
     * @return string 'premium' or 'free'.
     */
    function inpipe_get_current_mode(): string {
        return InPipe_Status_Manager::inpipe_get_current_mode();
    }
}

if (!function_exists('inpipe_enable_premium')) {
    /**
     * Enable premium mode.
     *
     * @deprecated 1.0.1 Use InPipe_Status_Manager::inpipe_enable_premium() instead.
     * @since 1.0.1
     * @return void
     */
    function inpipe_enable_premium(): void {
        InPipe_Status_Manager::inpipe_enable_premium();
    }
}

if (!function_exists('inpipe_disable_premium')) {
    /**
     * Disable premium mode.
     *
     * @deprecated 1.0.1 Use InPipe_Status_Manager::inpipe_disable_premium() instead.
     * @since 1.0.1
     * @return void
     */
    function inpipe_disable_premium(): void {
        InPipe_Status_Manager::inpipe_disable_premium();
    }
}

if (!function_exists('inpipe_get_premium_version')) {
    /**
     * Get premium version number.
     *
     * @deprecated 1.0.1 Use InPipe_Status_Manager::inpipe_get_premium_version() instead.
     * @since 1.0.1
     * @return string|false Premium version or false if not premium.
     */
    function inpipe_get_premium_version(): string|false {
        return InPipe_Status_Manager::inpipe_get_premium_version();
    }
}

if (!function_exists('inpipe_get_premium_debug_info')) {
    /**
     * Get premium debug information.
     *
     * @deprecated 1.0.1 Use InPipe_Status_Manager::inpipe_get_debug_info() instead.
     * @since 1.0.1
     * @return array Debug information array.
     */
    function inpipe_get_premium_debug_info(): array {
        return InPipe_Status_Manager::inpipe_get_debug_info();
    }
}

if (!function_exists('inpipe_clear_premium_cache')) {
    /**
     * Clear premium status cache.
     *
     * @deprecated 1.0.1 Use InPipe_Status_Manager::inpipe_clear_cache() instead.
     * @since 1.0.1
     * @return void
     */
    function inpipe_clear_premium_cache(): void {
        InPipe_Status_Manager::inpipe_clear_cache();
    }
}

if (!function_exists('inpipe_sync_subscription_data')) {
    /**
     * Sync subscription data from custom table to options.
     *
     * @since 1.0.1
     * @return bool True if sync successful.
     */
    function inpipe_sync_subscription_data(): bool {
        return InPipe_Status_Manager::inpipe_sync_subscription_data();
    }
}