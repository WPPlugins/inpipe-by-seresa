<?php
/**
 * External UTM API — transport gate (step 0).
 *
 * HTTPS enforcement. is_ssl() is authoritative; the X-Forwarded-Proto header is
 * honored ONLY when the admin has knowingly enabled `trust_proxy_ssl` (SSL
 * terminating proxy / Cloudflare) — never blindly. Failure is a uniform 401 at
 * the controller so an unauthenticated caller learns nothing.
 *
 * @package InPipe
 * @subpackage Core\API\External\Flow
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Secure-transport check.
 */
class InPipe_External_Transport_Gate {

	/**
	 * Constructor.
	 *
	 * @param InPipe_External_Settings $settings Settings store.
	 */
	public function __construct(
		private readonly InPipe_External_Settings $settings
	) {}

	/**
	 * Whether the request arrived over a secure transport.
	 *
	 * @since 2.0.0
	 *
	 * @return bool
	 */
	public function is_secure(): bool {
		if ( is_ssl() ) {
			return true;
		}

		if ( $this->settings->get_bool( 'inpipe_ext_api_trust_proxy_ssl' )
			&& isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] )
			&& 'https' === strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) )
		) {
			return true;
		}

		return false;
	}
}
