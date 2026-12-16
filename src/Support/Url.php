<?php
/**
 * URL helpers: normalising, same-site checks, hashing.
 *
 * @package Cokama\AccessibilityChecker
 */

namespace Cokama\AccessibilityChecker\Support;

/**
 * Static URL helpers.
 */
final class Url {

	/**
	 * Query args the plugin adds and must never be stored.
	 *
	 * @var array<int,string>
	 */
	const OWN_ARGS = array( 'cokama_ac_scan', 'cokama_ac_highlight', 'cokama_ac_rule', '_cokama_ac' );

	/**
	 * Normalise a URL for storage: drop fragment and the plugin's own query args.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function normalize( $url ) {
		$url = trim( (string) $url );
		$pos = strpos( $url, '#' );
		if ( false !== $pos ) {
			$url = substr( $url, 0, $pos );
		}
		return (string) remove_query_arg( self::OWN_ARGS, $url );
	}

	/**
	 * Stable hash for the unique key.
	 *
	 * @param string $url Normalised URL.
	 * @return string
	 */
	public static function hash( $url ) {
		return md5( $url );
	}

	/**
	 * Turn user or link input into a same-origin scan URL on the home host.
	 *
	 * Accepts a full URL, a path such as `/contact/`, a host without a scheme such as
	 * `cokama.com/contact/`, and the www / non-www twin of the home host. Anything else
	 * (other hosts, other ports, credentials, non-http schemes) returns an empty string.
	 * The scan iframe is same-origin, so the returned URL always uses the home host.
	 *
	 * @param string $raw      Raw input.
	 * @param string $home_url Site home URL (injectable for tests).
	 * @return string Absolute http(s) URL on the home host, or empty string.
	 * @since 1.2.18
	 */
	public static function for_scan( $raw, $home_url = '' ) {
		if ( '' === $home_url ) {
			$home_url = home_url( '/' );
		}
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}

		// Bare path: "/contact/" → home + path.
		if ( 0 === strpos( $raw, '/' ) && 0 !== strpos( $raw, '//' ) ) {
			$raw = untrailingslashit( $home_url ) . $raw;
		} elseif ( ! preg_match( '#^[a-z][a-z0-9+.-]*:#i', $raw ) ) {
			// No scheme: "cokama.com/contact/" or "www.cokama.com". Prefer the home scheme.
			$home_scheme = wp_parse_url( $home_url, PHP_URL_SCHEME );
			$scheme      = is_string( $home_scheme ) && '' !== $home_scheme ? $home_scheme : 'https';
			$raw         = $scheme . '://' . ltrim( $raw, '/' );
		}

		$parts = wp_parse_url( $raw );
		$home  = wp_parse_url( $home_url );
		if ( ! is_array( $parts ) || ! is_array( $home ) || empty( $parts['host'] ) || empty( $home['host'] ) ) {
			return '';
		}

		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			return '';
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}

		$host      = strtolower( (string) $parts['host'] );
		$home_host = strtolower( (string) $home['host'] );
		if ( ! self::hosts_are_twins( $host, $home_host ) ) {
			return '';
		}

		$home_port = isset( $home['port'] ) ? (int) $home['port'] : 0;
		$port      = isset( $parts['port'] ) ? (int) $parts['port'] : 0;
		if ( $port !== $home_port ) {
			return '';
		}

		// Always rewrite to the home host/scheme so the iframe stays same-origin.
		$home_scheme = isset( $home['scheme'] ) ? strtolower( (string) $home['scheme'] ) : 'https';
		if ( 'http' !== $home_scheme && 'https' !== $home_scheme ) {
			$home_scheme = 'https';
		}
		$url = $home_scheme . '://' . $home_host;
		if ( $home_port > 0 ) {
			$url .= ':' . $home_port;
		}
		$url .= isset( $parts['path'] ) && '' !== $parts['path'] ? $parts['path'] : '/';
		if ( isset( $parts['query'] ) && '' !== $parts['query'] ) {
			$url .= '?' . $parts['query'];
		}

		$clean = esc_url_raw( self::normalize( $url ), array( 'http', 'https' ) );
		return is_string( $clean ) ? $clean : '';
	}

	/**
	 * Whether a URL is an http(s) URL on this site's front-end host (including the www twin).
	 *
	 * The scan runs in a same-origin iframe, so other hosts could never be scanned anyway;
	 * refusing them up front gives a clear message and keeps stored data to this site.
	 *
	 * @param string $url       URL to test.
	 * @param string $home_url  Site home URL (injectable for tests).
	 * @return bool
	 */
	public static function is_same_site( $url, $home_url = '' ) {
		return '' !== self::for_scan( $url, $home_url );
	}

	/**
	 * Whether admin_url and home_url share the same host and scheme.
	 *
	 * When they differ the scan iframe is cross-origin and cannot be read.
	 *
	 * @param string $home_url  Injectable home URL.
	 * @param string $admin_url Injectable admin URL.
	 * @return bool True when hosts/schemes match (safe to scan).
	 * @since 1.2.18
	 */
	public static function admin_matches_home( $home_url = '', $admin_url = '' ) {
		if ( '' === $home_url ) {
			$home_url = home_url( '/' );
		}
		if ( '' === $admin_url ) {
			$admin_url = admin_url( '/' );
		}
		$home  = wp_parse_url( $home_url );
		$admin = wp_parse_url( $admin_url );
		if ( ! is_array( $home ) || ! is_array( $admin ) || empty( $home['host'] ) || empty( $admin['host'] ) ) {
			return false;
		}
		$home_scheme  = isset( $home['scheme'] ) ? strtolower( (string) $home['scheme'] ) : '';
		$admin_scheme = isset( $admin['scheme'] ) ? strtolower( (string) $admin['scheme'] ) : '';
		return strtolower( (string) $home['host'] ) === strtolower( (string) $admin['host'] )
			&& $home_scheme === $admin_scheme;
	}

	/**
	 * Whether two hosts are the same or www / non-www twins.
	 *
	 * @param string $a Host a.
	 * @param string $b Host b.
	 * @return bool
	 */
	private static function hosts_are_twins( $a, $b ) {
		if ( $a === $b ) {
			return true;
		}
		return ( 'www.' . $a ) === $b || ( 'www.' . $b ) === $a;
	}

	/**
	 * Short readable path for tables, e.g. /about-us/.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function path( $url ) {
		$parts = wp_parse_url( (string) $url );
		if ( ! is_array( $parts ) ) {
			return (string) $url;
		}
		$path = isset( $parts['path'] ) ? $parts['path'] : '/';
		if ( ! empty( $parts['query'] ) ) {
			$path .= '?' . $parts['query'];
		}
		return $path;
	}
}
