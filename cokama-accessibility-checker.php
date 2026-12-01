<?php
/**
 * Plugin Name:       Cokama Accessibility Checker
 * Plugin URI:        https://iworks.ie/wp-tools/accessibility-checker/
 * Description:       Free full-site accessibility checker built on axe-core. Plain-English fixes and a WCAG 2.2 AA / EN 301 549 report. No overlay, nothing locked, nothing sent to third parties.
 * Version:           1.2.20
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            iWorks Ireland
 * Author URI:        https://iworks.ie/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cokama-accessibility-checker
 * Domain Path:       /languages
 *
 * @package Cokama\AccessibilityChecker
 */

defined( 'ABSPATH' ) || exit;

define( 'COKAMA_AC_VERSION', '1.2.20' );
define( 'COKAMA_AC_FILE', __FILE__ );
define( 'COKAMA_AC_PATH', plugin_dir_path( __FILE__ ) );
define( 'COKAMA_AC_URL', plugin_dir_url( __FILE__ ) );
define( 'COKAMA_AC_MIN_PHP', '7.4' );
define( 'COKAMA_AC_MIN_WP', '6.5' );

/**
 * Admin notice when requirements are not met.
 *
 * @param string $message Notice text.
 * @return void
 */
function cokama_ac_requirements_notice( $message ) {
	add_action(
		'admin_notices',
		static function () use ( $message ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
		}
	);
}

if ( version_compare( PHP_VERSION, COKAMA_AC_MIN_PHP, '<' ) ) {
	cokama_ac_requirements_notice(
		sprintf(
			/* translators: 1: required PHP version, 2: current PHP version */
			__( 'Cokama Accessibility Checker requires PHP %1$s or higher. This site is running PHP %2$s.', 'cokama-accessibility-checker' ),
			COKAMA_AC_MIN_PHP,
			PHP_VERSION
		)
	);
	return;
}

global $wp_version;
if ( isset( $wp_version ) && version_compare( $wp_version, COKAMA_AC_MIN_WP, '<' ) ) {
	cokama_ac_requirements_notice(
		sprintf(
			/* translators: 1: required WordPress version, 2: current WordPress version */
			__( 'Cokama Accessibility Checker requires WordPress %1$s or higher. This site is running WordPress %2$s.', 'cokama-accessibility-checker' ),
			COKAMA_AC_MIN_WP,
			$wp_version
		)
	);
	return;
}

$cokama_ac_prefixed = COKAMA_AC_PATH . 'vendor-prefixed/autoload.php';
if ( ! is_readable( $cokama_ac_prefixed ) ) {
	cokama_ac_requirements_notice(
		__( 'Cokama Accessibility Checker is missing its vendor-prefixed library. Run composer install, or install the release zip from wordpress.org.', 'cokama-accessibility-checker' )
	);
	return;
}
require_once $cokama_ac_prefixed;

$cokama_ac_autoload = COKAMA_AC_PATH . 'vendor/autoload.php';
if ( is_readable( $cokama_ac_autoload ) ) {
	require_once $cokama_ac_autoload;
} else {
	spl_autoload_register(
		static function ( $class_name ) {
			$prefix = 'Cokama\\AccessibilityChecker\\';
			if ( 0 !== strpos( $class_name, $prefix ) ) {
				return;
			}
			$relative = substr( $class_name, strlen( $prefix ) );
			$file     = COKAMA_AC_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

register_activation_hook( __FILE__, array( '\Cokama\AccessibilityChecker\Install\Schema', 'activate' ) );

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( '\Cokama\AccessibilityChecker\Vendor\Cokama\Core\Core' ) ) {
			cokama_ac_requirements_notice(
				__( 'Cokama Accessibility Checker could not load its shared tools library.', 'cokama-accessibility-checker' )
			);
			return;
		}
		// Boot after init so __() / translate() are not called too early (WP 6.7+).
		add_action(
			'init',
			static function () {
				\Cokama\AccessibilityChecker\Plugin::instance()->boot();
			},
			5
		);
	},
	5
);
