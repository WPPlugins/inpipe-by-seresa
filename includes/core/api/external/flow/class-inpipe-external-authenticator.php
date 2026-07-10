<?php
/**
 * External UTM API — authenticator (step 1).
 *
 * hash_equals the provided key against the stored RO/RW keys and reports a
 * scope + a threat-triage bucket. The prefix is NOT a secret and never grants
 * scope — only a hash_equals match does. The response for `strict` and
 * `moderate` is identical upstream; the bucket only drives the IP penalty.
 *
 * @package InPipe
 * @subpackage Core\API\External\Flow
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scoped key authentication + threat triage.
 */
class InPipe_External_Authenticator {

	/**
	 * Settings store.
	 *
	 * @var InPipe_External_Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param InPipe_External_Settings $settings Settings store.
	 */
	public function __construct( InPipe_External_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Authenticate a provided key.
	 *
	 * @param string $provided_key Raw key from the X-InPipe-Key header.
	 * @return array{authenticated:bool,scope:?string,bucket:string}
	 *   scope  = 'ro' | 'rw' | null
	 *   bucket = 'ok' | 'moderate' | 'strict'
	 */
	public function authenticate( string $provided_key ): array {

		// Verify against the stored HMAC hashes (constant-time) — no plaintext
		// key is ever held in the DB or in memory here.
		if ( $this->settings->verify( 'rw', $provided_key ) ) {
			return array(
				'authenticated' => true,
				'scope'         => 'rw',
				'bucket'        => 'ok',
			);
		}
		if ( $this->settings->verify( 'ro', $provided_key ) ) {
			return array(
				'authenticated' => true,
				'scope'         => 'ro',
				'bucket'        => 'ok',
			);
		}

		// Not constant-time, but the prefix is non-secret and never grants scope —
		// it only triages the IP penalty bucket. See class docblock.
		$has_valid_prefix = str_starts_with( $provided_key, InPipe_External_Settings::KEY_PREFIX_RO )
			|| str_starts_with( $provided_key, InPipe_External_Settings::KEY_PREFIX_RW );

		return array(
			'authenticated' => false,
			'scope'         => null,
			'bucket'        => $has_valid_prefix ? 'moderate' : 'strict',
		);
	}
}
