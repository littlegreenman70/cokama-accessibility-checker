<?php
/**
 * Main admin screen translates under de_DE.
 *
 * @package Cokama\AccessibilityChecker
 */

namespace Cokama\AccessibilityChecker\Tests\Integration;

use Cokama\AccessibilityChecker\Admin\Screens;
use Cokama\AccessibilityChecker\Plugin;
use WP_UnitTestCase;

/**
 * Proof test for the bundled German translation catalog.
 */
final class TranslationTest extends WP_UnitTestCase {

	/**
	 * Render the main screen and assert a known German string appears while the English does not.
	 *
	 * @return void
	 */
	public function test_main_screen_is_translated_in_german() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$switched = switch_to_locale( 'de_DE' );
		$loaded   = load_textdomain( 'cokama-accessibility-checker', COKAMA_AC_PATH . 'languages/cokama-accessibility-checker-de_DE.mo' );
		try {
			$this->assertTrue( $switched );
			$this->assertTrue( $loaded );
			$plugin = Plugin::instance();
			$core   = $plugin->core();
			if ( null === $core ) {
				$plugin->boot();
				$core = $plugin->core();
			}
			$this->assertNotNull( $core );
		$screens = new Screens( $core );
			ob_start();
			$screens->render();
			$html = (string) ob_get_clean();
			$this->assertStringContainsString( 'Übersicht', $html );
			$this->assertStringNotContainsString( 'Overview', $html );
		} finally {
			restore_previous_locale();
		}
	}
}
