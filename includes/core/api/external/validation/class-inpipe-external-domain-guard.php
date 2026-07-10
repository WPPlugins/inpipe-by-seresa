<?php
/**
 * External UTM API — domain guard.
 *
 * Confirms `base_url` resolves to this site's own host. FAIL CLOSED (v6.2):
 * off-domain *and* unresolvable-site-host both reject. The UI's import fails
 * open on a misconfigured base; the key-gated API must not copy that.
 *
 * The browser's `new URL()` natively strips userinfo, drops the port, and
 * punycode-encodes IDN. PHP's `parse_url()` does none of that cleanly, so this
 * guard reproduces those steps by hand — it is defense, not over-engineering.
 *
 * @package InPipe
 * @subpackage Core\API\External\Validation
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Same-origin host check for `base_url`.
 */
class InPipe_External_Domain_Guard {

	/**
	 * Whether a candidate URL is on this site's host.
	 *
	 * @param string $base_url Candidate URL (already FILTER_VALIDATE_URL'd by the
	 *                         caller, but re-parsed here defensively).
	 * @return bool True only if the host matches this site (apex/www-equivalent).
	 */
	public function is_allowed( $base_url ) {
		$candidate_host = $this->extract_host( $base_url );
		if ( '' === $candidate_host ) {
			return false; // Unparseable / userinfo trick / no host -> fail closed.
		}

		$site_host = $this->site_host();
		if ( '' === $site_host ) {
			return false; // Unresolvable site host -> fail closed (NOT fail open).
		}

		return $this->hosts_match( $candidate_host, $site_host );
	}

	/**
	 * Extract the canonical host from a URL, reproducing browser semantics.
	 *
	 * Rejects (returns '') on userinfo (`https://site.com@evil.com`), missing
	 * host, or unparseable input.
	 *
	 * @param string $url URL.
	 * @return string Canonical lowercase ASCII host, or '' on rejection.
	 */
	public function extract_host( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		if ( false === $parts || empty( $parts['host'] ) ) {
			return '';
		}

		// Userinfo present (user[:pass]@host) is a spoofing vector — reject.
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		// Belt-and-suspenders: a raw '@' before the host in the authority.
		if ( false !== strpos( $url, '@' ) ) {
			// A schemeless URL ('//host@evil') has no '://' — reject rather than
			// computing a bogus substring offset (false + 3) and trusting it.
			$scheme_pos = strpos( $url, '://' );
			if ( false === $scheme_pos ) {
				return '';
			}
			$after             = substr( $url, $scheme_pos + 3 );
			$authority_segment = strtok( $after, '/?#' );
			if ( false !== strpos( (string) $authority_segment, '@' ) ) {
				return '';
			}
		}

		return $this->canonical_host( $parts['host'] );
	}

	/**
	 * This site's canonical host (from home_url()).
	 *
	 * @return string
	 */
	public function site_host() {
		$home = function_exists( 'home_url' ) ? home_url() : '';
		if ( '' === $home ) {
			return '';
		}
		$parts = wp_parse_url( $home );
		if ( false === $parts || empty( $parts['host'] ) ) {
			return '';
		}
		return $this->canonical_host( $parts['host'] );
	}

	/**
	 * Lowercase, strip trailing dot, and punycode-encode an IDN host.
	 *
	 * @param string $host Raw host.
	 * @return string
	 */
	private function canonical_host( $host ) {
		$host = strtolower( trim( $host ) );
		$host = rtrim( $host, '.' ); // FQDN trailing dot.

		// Punycode-encode IDN so a homograph host compares against the ASCII site host.
		// If ext/intl is absent, encoding is skipped and the raw non-ASCII host
		// simply won't match the (ASCII) site host — fail closed, never fail open.
		if ( preg_match( '/[^\x20-\x7f]/', $host ) && function_exists( 'idn_to_ascii' ) ) {
			$encoded = idn_to_ascii( $host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 );
			if ( is_string( $encoded ) && '' !== $encoded ) {
				$host = strtolower( $encoded );
			}
		}

		return $host;
	}

	/**
	 * Whether two canonical hosts match, treating apex and www as equivalent.
	 *
	 * @param string $a Host A.
	 * @param string $b Host B.
	 * @return bool
	 */
	private function hosts_match( $a, $b ) {
		if ( $a === $b ) {
			return true;
		}
		return $this->strip_www( $a ) === $this->strip_www( $b );
	}

	/**
	 * Strip a leading `www.`.
	 *
	 * @param string $host Host.
	 * @return string
	 */
	private function strip_www( $host ) {
		return preg_replace( '/^www\./', '', $host );
	}
}
