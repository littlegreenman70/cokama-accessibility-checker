<?php
/**
 * PHPStan bootstrap stubs.
 *
 * @package Cokama\AccessibilityChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/wordpress/' );
}
if ( ! defined( 'COKAMA_AC_VERSION' ) ) {
	define( 'COKAMA_AC_VERSION', '1.2.21' );
}
if ( ! defined( 'COKAMA_AC_FILE' ) ) {
	define( 'COKAMA_AC_FILE', '/tmp/cokama-accessibility-checker/cokama-accessibility-checker.php' );
}
if ( ! defined( 'COKAMA_AC_PATH' ) ) {
	define( 'COKAMA_AC_PATH', '/tmp/cokama-accessibility-checker/' );
}
if ( ! defined( 'COKAMA_AC_URL' ) ) {
	define( 'COKAMA_AC_URL', 'https://example.com/wp-content/plugins/cokama-accessibility-checker/' );
}
if ( ! defined( 'COKAMA_AC_MIN_PHP' ) ) {
	define( 'COKAMA_AC_MIN_PHP', '7.4' );
}
if ( ! defined( 'COKAMA_AC_MIN_WP' ) ) {
	define( 'COKAMA_AC_MIN_WP', '6.5' );
}

if ( ! class_exists( '\Cokama\AccessibilityChecker\Vendor\Cokama\Core\Core' ) && is_readable( dirname( __DIR__ ) . '/vendor-prefixed/autoload.php' ) ) {
	require_once dirname( __DIR__ ) . '/vendor-prefixed/autoload.php';
}
