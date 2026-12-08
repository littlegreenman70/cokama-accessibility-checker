<?php
/**
 * PHPUnit bootstrap.
 *
 * @package Cokama\AccessibilityChecker
 */

$cokama_ac_root = dirname( __DIR__ );

require_once $cokama_ac_root . '/vendor/autoload.php';

$cokama_ac_prefixed = $cokama_ac_root . '/vendor-prefixed/autoload.php';
if ( is_readable( $cokama_ac_prefixed ) ) {
	require_once $cokama_ac_prefixed;
}

$cokama_ac_suite = getenv( 'COKAMA_AC_TESTSUITE' );
if ( ! $cokama_ac_suite ) {
	$cokama_ac_suite = 'unit';
}

if ( 'integration' === $cokama_ac_suite ) {
	$cokama_ac_wp_tests = getenv( 'WP_TESTS_DIR' );
	if ( ! $cokama_ac_wp_tests ) {
		$cokama_ac_wp_tests = $cokama_ac_root . '/tests/wordpress/wordpress-tests-lib';
	}
	if ( ! is_readable( $cokama_ac_wp_tests . '/includes/functions.php' ) ) {
		fwrite( STDERR, "WP test suite not found at {$cokama_ac_wp_tests}. Run bin/install-wp-tests.sh first.\n" );
		exit( 1 );
	}
	require_once $cokama_ac_wp_tests . '/includes/functions.php';

	tests_add_filter(
		'muplugins_loaded',
		static function () use ( $cokama_ac_root ) {
			$plugin = $cokama_ac_root . '/cokama-accessibility-checker.php';
			if ( is_readable( $plugin ) ) {
				require $plugin;
			}
		}
	);

	require_once $cokama_ac_wp_tests . '/includes/bootstrap.php';
}
