<?php
/**
 * URL helper tests.
 *
 * @package IWorksIE\AccessibilityChecker
 */

namespace IWorksIE\AccessibilityChecker\Tests\Unit;

use Brain\Monkey\Functions;
use IWorksIE\AccessibilityChecker\Support\Url;

/**
 * @covers \IWorksIE\AccessibilityChecker\Support\Url
 */
final class UrlTest extends TestCase {

	/**
	 * Stub esc_url_raw / remove_query_arg / untrailingslashit used by for_scan.
	 *
	 * @return void
	 */
	private function stub_url_helpers() {
		Functions\when( 'esc_url_raw' )->alias(
			static function ( $url ) {
				return $url;
			}
		);
		Functions\when( 'remove_query_arg' )->alias(
			static function ( $keys, $url ) {
				$parts = explode( '?', $url, 2 );
				if ( 2 !== count( $parts ) ) {
					return $url;
				}
				parse_str( $parts[1], $query );
				foreach ( (array) $keys as $key ) {
					unset( $query[ $key ] );
				}
				return $parts[0] . ( $query ? '?' . http_build_query( $query ) : '' );
			}
		);
		Functions\when( 'untrailingslashit' )->alias(
			static function ( $url ) {
				return rtrim( (string) $url, '/' );
			}
		);
	}

	public function test_same_site_and_www_twins() {
		$this->stub_url_helpers();
		$home = 'https://example.test/';

		$this->assertTrue( Url::is_same_site( 'https://example.test/about/', $home ) );
		$this->assertTrue( Url::is_same_site( 'http://EXAMPLE.test/?p=1', $home ) );
		$this->assertTrue( Url::is_same_site( 'https://www.example.test/', $home ) );
		$this->assertSame( 'https://example.test/', Url::for_scan( 'https://www.example.test/', $home ) );

		$www_home = 'https://www.example.test/';
		$this->assertTrue( Url::is_same_site( 'https://example.test/about/', $www_home ) );
		$this->assertSame( 'https://www.example.test/about/', Url::for_scan( 'https://example.test/about/', $www_home ) );

		$this->assertFalse( Url::is_same_site( 'https://evil.test/', $home ) );
		$this->assertFalse( Url::is_same_site( 'https://example.test.evil.test/', $home ) );
		$this->assertFalse( Url::is_same_site( 'https://example.test:8080/', $home ) );
		$this->assertFalse( Url::is_same_site( 'javascript:alert(1)', $home ) );
		$this->assertFalse( Url::is_same_site( 'https://user:pw@example.test/', $home ) );
		$this->assertFalse( Url::is_same_site( 'https://shop.example.test/', $home ) );
		$this->assertTrue( Url::is_same_site( 'https://example.test/x' ) );
	}

	public function test_for_scan_accepts_path_and_scheme_less() {
		$this->stub_url_helpers();
		$home = 'https://example.test/';

		$this->assertSame( 'https://example.test/contact/', Url::for_scan( '/contact/', $home ) );
		$this->assertSame( 'https://example.test/contact/', Url::for_scan( 'example.test/contact/', $home ) );
		$this->assertSame( 'https://example.test/', Url::for_scan( 'www.example.test', $home ) );
		$this->assertSame( '', Url::for_scan( 'https://example.com/', $home ) );
		$this->assertSame( '', Url::for_scan( 'https://shop.example.test/', $home ) );
		$this->assertSame( '', Url::for_scan( 'https://example.test:8080/', $home ) );
		$this->assertSame( '', Url::for_scan( 'https://user:pw@example.test/', $home ) );
		$this->assertSame( '', Url::for_scan( 'javascript:alert(1)', $home ) );
		$this->assertSame( '', Url::for_scan( '', $home ) );
	}

	public function test_admin_matches_home() {
		$this->assertTrue( Url::admin_matches_home( 'https://example.test/', 'https://example.test/wp-admin/' ) );
		$this->assertFalse( Url::admin_matches_home( 'https://example.test/', 'https://www.example.test/wp-admin/' ) );
		$this->assertFalse( Url::admin_matches_home( 'https://example.test/', 'http://example.test/wp-admin/' ) );
	}

	public function test_normalize_strips_fragment_and_own_args() {
		Functions\when( 'remove_query_arg' )->alias(
			static function ( $keys, $url ) {
				$parts = explode( '?', $url, 2 );
				if ( 2 !== count( $parts ) ) {
					return $url;
				}
				parse_str( $parts[1], $query );
				foreach ( (array) $keys as $key ) {
					unset( $query[ $key ] );
				}
				return $parts[0] . ( $query ? '?' . http_build_query( $query ) : '' );
			}
		);
		$this->assertSame( 'https://example.test/a/?x=1', Url::normalize( 'https://example.test/a/?x=1&iwieac_scan=abc#top' ) );
		$this->assertSame( 'https://example.test/a/', Url::normalize( ' https://example.test/a/#frag ' ) );
	}

	public function test_path() {
		$this->assertSame( '/a/b/?s=x', Url::path( 'https://example.test/a/b/?s=x' ) );
		$this->assertSame( '/', Url::path( 'https://example.test' ) );
	}
}
