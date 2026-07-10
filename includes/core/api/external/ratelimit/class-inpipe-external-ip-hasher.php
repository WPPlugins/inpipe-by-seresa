<?php
/**
 * External UTM API — IP hasher.
 *
 * HMAC-SHA256 of the client IP with the per-site salt. The raw IP is never
 * stored or logged — recognition needs equality, not the value. Sourced from
 * REMOTE_ADDR; the proxy client IP (X-Forwarded-For) is used only behind the
 * same `trust_proxy_ssl` opt-in.
 *
 * @package InPipe
 * @subpackage Core\API\External\RateLimit
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Obfuscated client-IP identity.
 */
class InPipe_External_IP_Hasher {

	/**
	 * Memoized per-site HMAC salt for the lifetime of this instance.
	 *
	 * @var string
	 */
	private string $salt = '';

	/**
	 * Constructor.
	 *
	 * @param InPipe_External_Settings $settings Settings store.
	 */
	public function __construct(
		private readonly InPipe_External_Settings $settings
	) {}

	/**
	 * HMAC a raw IP with the per-site salt.
	 *
	 * @param string $ip Raw IP.
	 * @return string 64-char hex hash, or '' for an empty IP.
	 */
	public function hash( string $ip ): string {
		if ( '' === $ip ) {
			return '';
		}
		if ( '' === $this->salt ) {
			$this->salt = $this->settings->get_ip_salt();
		}
		return hash_hmac( 'sha256', $ip, $this->salt );
	}

	/**
	 * Resolve the client IP (REMOTE_ADDR; XFF first hop only behind trust_proxy_ssl).
	 *
	 * The proxy hop is validated as a real IP before it is trusted; on failure
	 * we fall through to REMOTE_ADDR rather than hashing attacker-supplied junk.
	 *
	 * @return string
	 */
	public function client_ip(): string {
		if ( $this->settings->get_bool( 'inpipe_ext_api_trust_proxy_ssl' )
			&& ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] )
		) {
			$forwarded = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
			$first     = trim( explode( ',', $forwarded )[0] );
			if ( '' !== $first && false !== filter_var( $first, FILTER_VALIDATE_IP ) ) {
				return $first;
			}
		}
		if ( ! isset( $_SERVER['REMOTE_ADDR'] ) ) {
			return '';
		}
		$remote = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		return false !== filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '';
	}

	/**
	 * Hashed client IP for the current request.
	 *
	 * @return string
	 */
	public function hashed_client_ip(): string {
		return $this->hash( $this->client_ip() );
	}
}
