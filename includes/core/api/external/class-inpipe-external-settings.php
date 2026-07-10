<?php
/**
 * External UTM API — settings store.
 *
 * Toggles, limits, storage cap, trust-proxy and the per-site IP salt live in
 * independent `wp_options` rows (non-sensitive). The two scoped **API keys are
 * stored ENCRYPTED at rest in `wp_inpipe_pluginsettings`** (`ext_api_key_*_enc`)
 * via the shared `InPipe_Encryption` (libsodium, key derived from the wp-config
 * auth salts — NOT in the DB), plus a masked display string. Reversible: the key
 * can be decrypted server-side to display/copy anytime (the mask shows only the
 * last 6 chars), but a DB/backup leak
 * alone is useless without the wp-config secret.
 *
 * @package InPipe
 * @subpackage Core\API\External
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the External UTM API settings.
 */
class InPipe_External_Settings {

	const string KEY_PREFIX_RO = 'inpipe_utm_ro_';
	const string KEY_PREFIX_RW = 'inpipe_utm_rw_';

	/**
	 * Constructor.
	 *
	 * @param object|null $plugin_settings Optional settings manager (testing).
	 *   Reads/writes the inpipe_pluginsettings row; lazily resolved when null.
	 */
	public function __construct( private ?object $plugin_settings = null ) {}

	/**
	 * Default values for the wp_options-backed settings (§4). API keys are NOT
	 * here — they live encrypted in pluginsettings. The per-operation rate limits
	 * are NOT here either — they are hard-coded in InPipe_External_Rate_Limiter::LIMITS
	 * (not admin-editable; §7).
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'inpipe_ext_api_enabled'              => 0,
			'inpipe_ext_api_read_enabled'         => 0,
			'inpipe_ext_api_write_enabled'        => 0, // Also gates Delete (v6.3).
			'inpipe_ext_api_trust_proxy_ssl'      => 0,
			'inpipe_ext_api_ip_salt'              => '',
			// Bounded backstop against a runaway create loop. Raised 500 → 10,000
			// (v6.6): links live in the dedicated, indexed wp_inpipe_utm_codes
			// table — not autoloaded wp_options — so a high cap costs no page-load.
			'inpipe_ext_api_storage_cap'          => 10000,
			'inpipe_ext_api_trash_retention_days' => 30,
		);
	}

	/**
	 * Every wp_options key this layer owns — used by uninstall cleanup (§6).
	 * (Key hashes live in pluginsettings, dropped with that table on uninstall.)
	 *
	 * @return string[]
	 */
	public static function option_keys() {
		return array_keys( self::defaults() );
	}

	/**
	 * Get an option, falling back to its registered default.
	 *
	 * @param string $key Option key.
	 * @return mixed
	 */
	public function get( $key ) {
		$defaults = self::defaults();
		$default  = isset( $defaults[ $key ] ) ? $defaults[ $key ] : false;
		return get_option( $key, $default );
	}

	/**
	 * Get a boolean toggle.
	 *
	 * @param string $key Option key.
	 * @return bool
	 */
	public function get_bool( $key ) {
		return (bool) $this->get( $key );
	}

	/**
	 * Get an integer option (clamped to >= 0).
	 *
	 * @param string $key Option key.
	 * @return int
	 */
	public function get_int( $key ) {
		return max( 0, (int) $this->get( $key ) );
	}

	/**
	 * Persist an option.
	 *
	 * @param string $key   Option key.
	 * @param mixed  $value Value.
	 * @return bool
	 */
	public function set( $key, $value ) {
		return update_option( $key, $value );
	}

	/**
	 * Ensure the IP salt and both API keys exist.
	 *
	 * @return array{ro:?string,rw:?string} Plaintext of any NEWLY minted keys
	 *   (shown once); null for a scope that already had a key.
	 */
	public function ensure_provisioned() {
		if ( '' === (string) $this->get( 'inpipe_ext_api_ip_salt' ) ) {
			$this->set( 'inpipe_ext_api_ip_salt', self::mint_salt() );
		}
		return $this->provision_missing_keys();
	}

	/**
	 * Mint any API key that doesn't exist yet.
	 *
	 * @return array{ro:?string,rw:?string}
	 */
	public function provision_missing_keys() {
		$revealed = array( 'ro' => null, 'rw' => null );
		foreach ( array( 'ro', 'rw' ) as $scope ) {
			if ( '' === $this->get_enc( $scope ) ) {
				$key                = $this->regenerate_key( $scope );
				$revealed[ $scope ] = false === $key ? null : $key; // Keep the ?string contract.
			}
		}
		return $revealed;
	}

	/**
	 * Regenerate one scoped key: encrypt + store it (reversible, at rest) with a
	 * mask, and return the plaintext. The old key stops working immediately.
	 *
	 * @param string $scope 'ro' | 'rw'.
	 * @return string|false The new plaintext key, or false on unknown scope.
	 */
	public function regenerate_key( $scope ) {
		$prefix = $this->prefix_for( $scope );
		if ( '' === $prefix ) {
			return false;
		}
		try {
			$key = $prefix . bin2hex( random_bytes( 16 ) );
		} catch ( Exception $e ) {
			return false; // No entropy — fail closed, never store a weak key.
		}
		$enc = $this->encryption()->encrypt( $key );
		if ( false === $enc ) {
			return false; // encryption unavailable — do not store plaintext.
		}
		$this->plugin_settings()->update_setting( "ext_api_key_{$scope}_enc", $enc );
		$this->plugin_settings()->update_setting( "ext_api_key_{$scope}_mask", self::mask( $key ) );
		return $key;
	}

	/**
	 * Decrypt and return the full plaintext key for a scope.
	 *
	 * @param string $scope 'ro' | 'rw'.
	 * @return string Plaintext key, or '' if none / undecryptable.
	 */
	public function get_key( $scope ) {
		$enc = $this->get_enc( $scope );
		if ( '' === $enc ) {
			return '';
		}
		$plain = $this->encryption()->decrypt( $enc );
		return false === $plain ? '' : $plain;
	}

	/**
	 * Verify a provided key against the stored (decrypted) key (constant time).
	 *
	 * @param string $scope    'ro' | 'rw'.
	 * @param string $provided Raw provided key.
	 * @return bool
	 */
	public function verify( $scope, $provided ) {
		$stored = $this->get_key( $scope );
		if ( '' === $stored ) {
			return false;
		}
		return hash_equals( $stored, (string) $provided );
	}

	/**
	 * The raw (still-encrypted) stored value for a scope.
	 *
	 * @param string $scope 'ro' | 'rw'.
	 * @return string
	 */
	public function get_enc( $scope ) {
		return (string) $this->plugin_settings()->get_setting( "ext_api_key_{$scope}_enc", '' );
	}

	/**
	 * Stored masked display string for a scope.
	 *
	 * @param string $scope 'ro' | 'rw'.
	 * @return string
	 */
	public function get_mask( $scope ) {
		return (string) $this->plugin_settings()->get_setting( "ext_api_key_{$scope}_mask", '' );
	}

	/**
	 * Whether both keys are provisioned.
	 *
	 * @return bool
	 */
	public function has_keys() {
		return '' !== $this->get_enc( 'ro' ) && '' !== $this->get_enc( 'rw' );
	}

	/**
	 * The shared encryption helper.
	 *
	 * @return object
	 */
	private function encryption() {
		return InPipe_Encryption::get_instance();
	}

	/**
	 * The per-site HMAC salt for IP hashing (wp_options).
	 *
	 * @return string
	 */
	public function get_ip_salt() {
		$salt = (string) $this->get( 'inpipe_ext_api_ip_salt' );
		if ( '' === $salt ) {
			$salt = self::mint_salt();
			$this->set( 'inpipe_ext_api_ip_salt', $salt );
		}
		return $salt;
	}

	/**
	 * Prefix for a scope.
	 *
	 * @param string $scope Scope.
	 * @return string '' on unknown scope.
	 */
	private function prefix_for( $scope ) {
		if ( 'ro' === $scope ) {
			return self::KEY_PREFIX_RO;
		}
		if ( 'rw' === $scope ) {
			return self::KEY_PREFIX_RW;
		}
		return '';
	}

	/**
	 * Mask a key for display: dotted hint + last 6 chars.
	 *
	 * @param string $key Full key.
	 * @return string
	 */
	private static function mask( $key ) {
		$key = (string) $key;
		if ( '' === $key ) {
			return '';
		}
		$tail = strlen( $key ) > 6 ? substr( $key, -6 ) : $key;
		return '••••••••' . $tail;
	}

	/**
	 * Lazily resolve the plugin settings manager.
	 *
	 * @return object
	 */
	private function plugin_settings() {
		if ( null === $this->plugin_settings ) {
			$this->plugin_settings = new InPipe_Settings_Manager();
		}
		return $this->plugin_settings;
	}

	/**
	 * Mint the per-site IP salt.
	 *
	 * @return string
	 */
	private static function mint_salt() {
		if ( function_exists( 'wp_salt' ) ) {
			return hash_hmac( 'sha256', uniqid( 'inpipe_ext_', true ), wp_salt() );
		}
		try {
			return bin2hex( random_bytes( 32 ) );
		} catch ( Exception $e ) {
			return hash_hmac( 'sha256', uniqid( 'inpipe_ext_', true ), (string) microtime( true ) );
		}
	}
}
