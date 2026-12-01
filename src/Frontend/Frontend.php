<?php
/**
 * Front-end pieces: scan mode, the "show on page" highlighter, and the admin bar link.
 *
 * @package Cokama\AccessibilityChecker
 */

namespace Cokama\AccessibilityChecker\Frontend;

use Cokama\AccessibilityChecker\Admin\Screens;
use Cokama\AccessibilityChecker\Data\Dismissals;
use Cokama\AccessibilityChecker\Data\Store;
use Cokama\AccessibilityChecker\Plugin;
use Cokama\AccessibilityChecker\Support\RuleGuide;
use Cokama\AccessibilityChecker\Support\Url;
use Cokama\AccessibilityChecker\Support\Wcag;

/**
 * Nothing here runs for visitors: every feature needs a logged-in admin and a nonce.
 */
final class Frontend {

	/**
	 * Cached scan-mode decision.
	 *
	 * @var bool|null
	 */
	private $scan_mode = null;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_filter( 'show_admin_bar', array( $this, 'filter_admin_bar' ), 100 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_highlighter' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar_link' ), 100 );
	}

	/**
	 * Whether this request is a page being scanned by the checker (valid nonce, allowed user).
	 *
	 * @return bool
	 */
	public function is_scan_mode() {
		if ( null !== $this->scan_mode ) {
			return $this->scan_mode;
		}
		$this->scan_mode = false;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the value IS the nonce.
		if ( isset( $_GET['cokama_ac_scan'] ) && is_string( $_GET['cokama_ac_scan'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$nonce           = sanitize_text_field( wp_unslash( $_GET['cokama_ac_scan'] ) );
			$this->scan_mode = (bool) wp_verify_nonce( $nonce, 'cokama_ac_scan' ) && current_user_can( Plugin::capability() );
		}
		return $this->scan_mode;
	}

	/**
	 * Hide the admin bar on pages being scanned so it is not reported as part of the site.
	 *
	 * @param bool $show Current value.
	 * @return bool
	 */
	public function filter_admin_bar( $show ) {
		return $this->is_scan_mode() ? false : $show;
	}

	/**
	 * Load the highlighter when an admin clicks "Show on page".
	 *
	 * @return void
	 */
	public function maybe_enqueue_highlighter() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce verified below.
		if ( ! isset( $_GET['cokama_ac_highlight'], $_GET['_cokama_ac'] ) || ! is_string( $_GET['_cokama_ac'] ) ) {
			return;
		}
		$nonce   = sanitize_text_field( wp_unslash( $_GET['_cokama_ac'] ) );
		$page_id = absint( $_GET['cokama_ac_highlight'] );
		$rule    = isset( $_GET['cokama_ac_rule'] ) && is_string( $_GET['cokama_ac_rule'] ) ? sanitize_key( wp_unslash( $_GET['cokama_ac_rule'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! wp_verify_nonce( $nonce, 'cokama_ac_highlight' ) || ! current_user_can( Plugin::capability() ) ) {
			return;
		}
		$page = Store::get_page( $page_id );
		if ( null === $page ) {
			return;
		}

		$map   = Dismissals::map_for_page( $page_id );
		$items = array();
		foreach ( Store::page_issues( $page_id ) as $issue ) {
			if ( (int) $issue['nodes_active'] < 1 || ( '' !== $rule && $issue['rule_id'] !== $rule ) ) {
				continue;
			}
			$targets = array();
			foreach ( $issue['nodes'] as $node ) {
				if ( null === Dismissals::match( $map, $issue['rule_id'], (string) $node['t'] ) ) {
					$targets[] = (string) $node['t'];
				}
			}
			if ( empty( $targets ) ) {
				continue;
			}
			$guide   = RuleGuide::get( $issue['rule_id'], Store::rule( $issue['rule_id'] ) );
			$items[] = array(
				'rule'    => $issue['rule_id'],
				'title'   => $guide['title'],
				'kind'    => $issue['kind'],
				'impact'  => Wcag::impact_label( (string) $issue['impact'] ),
				'targets' => $targets,
			);
		}

		wp_enqueue_style( 'cokama-ac-highlight', COKAMA_AC_URL . 'assets/css/highlight.css', array(), COKAMA_AC_VERSION );
		wp_enqueue_script( 'cokama-ac-highlight', COKAMA_AC_URL . 'assets/js/highlight.js', array(), COKAMA_AC_VERSION, true );
		wp_localize_script(
			'cokama-ac-highlight',
			'cokama_acHighlight',
			array(
				'items'   => $items,
				'backUrl' => Screens::page_url( $page_id ),
				'strings' => array(
					'panelTitle'  => __( 'Accessibility issues on this page', 'cokama-accessibility-checker' ),
					'problem'     => __( 'Problem', 'cokama-accessibility-checker' ),
					'review'      => __( 'Needs review', 'cokama-accessibility-checker' ),
					'prev'        => __( 'Previous', 'cokama-accessibility-checker' ),
					'next'        => __( 'Next', 'cokama-accessibility-checker' ),
					'close'       => __( 'Hide highlights', 'cokama-accessibility-checker' ),
					'back'        => __( 'Back to results', 'cokama-accessibility-checker' ),
					/* translators: 1: current element number, 2: total elements */
					'position'    => __( 'Element %1$d of %2$d', 'cokama-accessibility-checker' ),
					'notFound'    => __( 'This element was not found on the page now. It may have been fixed, or it only appears after an interaction (for example inside a menu or pop-up).', 'cokama-accessibility-checker' ),
					'none'        => __( 'No open issues to show on this page.', 'cokama-accessibility-checker' ),
					'changedNote' => __( 'Highlights come from the last scan. Rescan after making changes.', 'cokama-accessibility-checker' ),
				),
			)
		);
	}

	/**
	 * "Check accessibility" link in the front-end admin bar.
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 * @return void
	 */
	public function admin_bar_link( $bar ) {
		/**
		 * Filters whether the front-end admin bar shows "Check accessibility".
		 *
		 * @param bool $show Default true.
		 */
		if ( is_admin() || ! current_user_can( Plugin::capability() ) || ! apply_filters( 'cokama_ac_show_admin_bar_link', true ) ) {
			return;
		}
		$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Url::for_scan() validates host/path and rewrites onto home_url().
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		$uri = is_string( $uri ) ? $uri : '/';
		// Rewrite www twin (and strip plugin args) onto the home host so the scan iframe is same-origin.
		$url = Url::for_scan( set_url_scheme( 'http://' . $host . $uri ) );
		if ( '' === $url ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'cokama-ac-check',
				'title' => esc_html__( 'Check accessibility', 'cokama-accessibility-checker' ),
				'href'  => Screens::scan_url( $url ),
			)
		);
	}
}
