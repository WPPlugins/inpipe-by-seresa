<?php
/**
 * InPipe Encryption Utility (shared core — free + premium).
 *
 * Authenticated reversible encryption for sensitive at-rest values (API keys,
 * credentials) via libsodium `crypto_secretbox` (XSalsa20 + Poly1305). The key
 * is derived from `INPIPE_ENCRYPTION_KEY` (wp-config) or the WordPress auth
 * salts — which live in wp-config, NOT the database — so a DB/backup leak alone
 * cannot decrypt anything.
 *
 * Promoted to core (v1.1.2) from the premium-only encryption util so the free
 * External UTM API can encrypt its keys at rest without depending on premium.
 * Sodium ships with PHP 8.3 (the plugin's hard requirement).
 *
 * @package    InPipe
 * @subpackage Core\Security
 * @since      2.0.0
 * @license    GPL-2.0-or-later
 *
 * LAST AUDITED: 9-Aug-2026 14:59 SGT
 * AUDIT STATUS: ✅ CERTIFIED — phpcs (WordPress) · PHPCompatibility 8.3- · tests 11/11 · lines 90.38%
 *               (WordPress Production Auditor v3.3.0)
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shared sodium encrypt/decrypt.
 */
class InPipe_Encryption {

	/**
	 * Domain-separation suffix mixed into the salt-derived key.
	 *
	 * Retained verbatim so values already encrypted by the premium util keep
	 * decrypting after this class was promoted to core — do NOT change it.
	 *
	 * @since 2.0.0
	 * @var string
	 */
	private const string KEY_DOMAIN = 'inpipe_premium_v1';

	/**
	 * Singleton instance.
	 *
	 * @var InPipe_Encryption|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton.
	 *
	 * @return InPipe_Encryption
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	protected function __construct() {}

	/**
	 * Derive the 32-byte encryption key from wp-config secrets.
	 *
	 * NOTE: the `inpipe_premium_v1` domain-separation suffix is retained verbatim
	 * so values already encrypted by the premium util keep decrypting after this
	 * class is promoted to core — do NOT change it.
	 *
	 * @return string 32 raw bytes.
	 * @throws RuntimeException If WordPress salts are not configured, or the
	 *                          INPIPE_ENCRYPTION_KEY constant is malformed.
	 */
	protected function get_key(): string {
		if ( defined( 'INPIPE_ENCRYPTION_KEY' ) ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding the configured raw 32-byte key, not obfuscation.
			$key = base64_decode( INPIPE_ENCRYPTION_KEY, true );
			if ( false === $key || SODIUM_CRYPTO_SECRETBOX_KEYBYTES !== strlen( $key ) ) {
				throw new RuntimeException(
					esc_html( 'INPIPE_ENCRYPTION_KEY must be base64 of exactly ' . SODIUM_CRYPTO_SECRETBOX_KEYBYTES . ' bytes' )
				);
			}
			return $key;
		}
		if ( ! defined( 'AUTH_KEY' ) || ! defined( 'SECURE_AUTH_KEY' ) ) {
			throw new RuntimeException( 'WordPress security keys not configured in wp-config.php' );
		}
		$logged_in    = defined( 'LOGGED_IN_KEY' ) ? LOGGED_IN_KEY : '';
		$key_material = AUTH_KEY . SECURE_AUTH_KEY . $logged_in . self::KEY_DOMAIN;
		return hash( 'sha256', $key_material, true );
	}

	/**
	 * Encrypt a string (base64( nonce . ciphertext )).
	 *
	 * @param string $plaintext Value to encrypt.
	 * @return string|false Encoded ciphertext, or false on failure/empty.
	 */
	public function encrypt( $plaintext ): string|false {
		$plaintext = (string) $plaintext;
		if ( '' === $plaintext || ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return false;
		}
		try {
			$key       = $this->get_key();
			$nonce     = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$encrypted = sodium_crypto_secretbox( $plaintext, $nonce, $key );
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding binary ciphertext for at-rest storage, not obfuscation.
			$encoded = base64_encode( $nonce . $encrypted );
			$this->safe_memzero( $key );
			return $encoded;
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * Decrypt a value produced by encrypt().
	 *
	 * @param string $encrypted Encoded ciphertext.
	 * @return string|false Plaintext, or false on failure/empty.
	 */
	public function decrypt( $encrypted ): string|false {
		$encrypted = (string) $encrypted;
		if ( '' === $encrypted || ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return false;
		}
		try {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding stored binary ciphertext, not obfuscation.
			$decoded = base64_decode( $encrypted, true );
			if ( false === $decoded || strlen( $decoded ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				return false;
			}
			$nonce      = mb_substr( $decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES, '8bit' );
			$ciphertext = mb_substr( $decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES, null, '8bit' );
			$key        = $this->get_key();
			$plaintext  = sodium_crypto_secretbox_open( $ciphertext, $nonce, $key );
			$this->safe_memzero( $key );
			return false === $plaintext ? false : $plaintext;
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * Best-effort secure wipe of a key from memory.
	 *
	 * `sodium_memzero()` THROWS on the pure-PHP polyfill (paragonie/sodium_compat,
	 * used when the host has no native libsodium extension) — it literally cannot
	 * wipe memory from userland PHP. Calling it directly inside encrypt()/decrypt()
	 * meant a thrown memzero bubbled to the catch and made the WHOLE operation
	 * return false, even though the encrypt/decrypt itself had already succeeded.
	 * On such hosts that silently broke at-rest encryption (e.g. the Spinner API
	 * key never stored → "API key not configured"). Wiping the key is hygiene, not
	 * correctness, so a failure here must never break encryption: swallow it and
	 * fall back to overwriting the variable.
	 *
	 * @since 2.0.4
	 * @param string $secret Key material to wipe (by reference).
	 * @return void
	 */
	private function safe_memzero( string &$secret ): void {
		if ( ! function_exists( 'sodium_memzero' ) ) {
			$secret = '';
			return;
		}
		try {
			sodium_memzero( $secret );
		} catch ( \Throwable $e ) {
			// Polyfill can't securely wipe memory — best-effort overwrite instead.
			$secret = '';
		}
	}

	/**
	 * Whether encryption is available + keys are configured.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return false;
		}
		try {
			$this->get_key();
			return true;
		} catch ( Exception $e ) {
			return false;
		}
	}
}
