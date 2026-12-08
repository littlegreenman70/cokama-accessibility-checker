<?php
/**
 * Admin screens: Overview, Scan, Pages (and page detail), Issues, Report, Dismissed.
 *
 * @package Cokama\AccessibilityChecker
 */

namespace Cokama\AccessibilityChecker\Admin;

use Cokama\AccessibilityChecker\Data\Dismissals;
use Cokama\AccessibilityChecker\Data\Store;
use Cokama\AccessibilityChecker\Plugin;
use Cokama\AccessibilityChecker\Scan\Queue;
use Cokama\AccessibilityChecker\Scan\UrlCollector;
use Cokama\AccessibilityChecker\Support\ReportBuilder;
use Cokama\AccessibilityChecker\Support\RuleGuide;
use Cokama\AccessibilityChecker\Support\Settings;
use Cokama\AccessibilityChecker\Support\Url;
use Cokama\AccessibilityChecker\Support\Wcag;
use Cokama\AccessibilityChecker\Vendor\Cokama\Core\Core;
use Cokama\AccessibilityChecker\Vendor\Cokama\Core\Strings;
use Cokama\AccessibilityChecker\Vendor\Cokama\Core\UI;

/**
 * Renders all plugin screens. Every value is escaped at output.
 */
final class Screens {

	/**
	 * Pages per screen in the Pages table.
	 */
	const PER_PAGE = 50;

	/**
	 * @var Core
	 */
	private $core;

	/**
	 * @param Core $core Core.
	 */
	public function __construct( Core $core ) {
		$this->core = $core;
	}

	/**
	 * URL of a tab.
	 *
	 * @param string               $tab  Tab key.
	 * @param array<string,scalar> $args Extra query args.
	 * @return string
	 */
	public static function tab_url( $tab, array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => Plugin::PAGE_SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * URL of a page's detail view.
	 *
	 * @param int $page_id Page id.
	 * @return string
	 */
	public static function page_url( $page_id ) {
		return self::tab_url( 'pages', array( 'view' => (int) $page_id ) );
	}

	/**
	 * Scan tab URL that checks one page straight away (nonce-protected).
	 *
	 * @param string $url Front-end URL.
	 * @return string
	 */
	public static function scan_url( $url ) {
		return self::tab_url(
			'scan',
			array(
				'scan_url'   => rawurlencode( $url ),
				'_cokama_ac' => wp_create_nonce( 'cokama_ac_scan_url' ),
			)
		);
	}

	/**
	 * Front-end URL that highlights a page's issues.
	 *
	 * @param array<string,mixed> $page    Page row.
	 * @param string              $rule_id Optional rule filter.
	 * @return string
	 */
	public static function highlight_url( array $page, $rule_id = '' ) {
		$args = array(
			'cokama_ac_highlight' => (int) $page['id'],
			'_cokama_ac'          => wp_create_nonce( 'cokama_ac_highlight' ),
		);
		if ( '' !== $rule_id ) {
			$args['cokama_ac_rule'] = $rule_id;
		}
		return add_query_arg( $args, (string) $page['url'] );
	}

	/**
	 * Menu callback.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( Plugin::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'cokama-accessibility-checker' ) );
		}

		$dismissed = Dismissals::count();
		$tabs      = array(
			'overview'  => __( 'Overview', 'cokama-accessibility-checker' ),
			'scan'      => __( 'Scan', 'cokama-accessibility-checker' ),
			'pages'     => __( 'Pages', 'cokama-accessibility-checker' ),
			'issues'    => __( 'Issues', 'cokama-accessibility-checker' ),
			'report'    => __( 'Report', 'cokama-accessibility-checker' ),
			/* translators: %d: number of dismissed items */
			'dismissed' => $dismissed > 0 ? sprintf( __( 'Dismissed (%d)', 'cokama-accessibility-checker' ), $dismissed ) : __( 'Dismissed', 'cokama-accessibility-checker' ),
		);

		$this->core->page()->render(
			array(
				'title'   => (string) $this->core->config( 'name' ),
				'version' => (string) $this->core->config( 'version' ),
				'tagline' => (string) $this->core->config( 'tagline' ),
				'tabs'    => $tabs,
			),
			function ( $active ) {
				switch ( $active ) {
					case 'scan':
						$this->render_scan();
						break;
					case 'pages':
						$view = 0;
						if ( isset( $_GET['view'], $_GET['_wpnonce'] )
							&& wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ), 'cokama_ac_view' ) ) {
							$view = absint( $_GET['view'] );
						}
						if ( $view > 0 ) {
							$this->render_page_detail( $view );
						} else {
							$this->render_pages();
						}
						break;
					case 'issues':
						$this->render_issues();
						break;
					case 'report':
						$this->render_report();
						break;
					case 'dismissed':
						$this->render_dismissed();
						break;
					default:
						$this->render_overview();
						break;
				}
			}
		);
	}

	/**
	 * Overview tab.
	 *
	 * @return void
	 */
	private function render_overview() {
		$totals = Store::totals();

		if ( 0 === $totals['pages'] ) {
			echo '<div class="iwt-empty">';
			echo '<div class="iwt-empty__icon" aria-hidden="true"><span class="dashicons dashicons-universal-access-alt"></span></div>';
			echo '<h2 class="iwt-empty__title">' . esc_html__( 'Check your whole site for accessibility problems', 'cokama-accessibility-checker' ) . '</h2>';
			echo '<p class="iwt-empty__body">' . esc_html__( 'The scan opens each page in your browser and tests it with axe-core, the engine used by accessibility professionals. Every post type, every page, free. Nothing is sent to any third party.', 'cokama-accessibility-checker' ) . '</p>';
			echo '<p class="iwt-empty__action"><a class="button button-primary button-hero" href="' . esc_url( self::tab_url( 'scan' ) ) . '">' . esc_html__( 'Start a scan', 'cokama-accessibility-checker' ) . '</a></p>';
			echo '</div>';
			$this->render_about();
			return;
		}

		if ( Queue::has_unfinished() ) {
			echo wp_kses( UI::notice( 'warning', __( 'A full-site scan was not finished. Open the Scan tab to resume it.', 'cokama-accessibility-checker' ) ), UI::allowed_html() );
		}

		echo '<div class="cokama-ac-overview">';
		echo '<div class="cokama-ac-score cokama-ac-score--' . esc_attr( self::score_band( $totals['score'] ) ) . '">';
		echo '<span class="cokama-ac-score__value">' . esc_html( (string) $totals['score'] ) . '</span>';
		echo '<span class="cokama-ac-score__label">' . esc_html__( 'Automated score', 'cokama-accessibility-checker' ) . '</span>';
		echo '</div>';
		echo '<div class="iwt-stat-tiles cokama-ac-tiles">';
		self::tile( __( 'Pages checked', 'cokama-accessibility-checker' ), number_format_i18n( $totals['ok_pages'] ), self::tab_url( 'pages' ) );
		/* translators: %d: number of issue types */
		self::tile( __( 'Problems', 'cokama-accessibility-checker' ), number_format_i18n( $totals['problem_nodes'] ), self::tab_url( 'issues' ), sprintf( _n( '%d type of issue', '%d types of issue', $totals['problem_rules'], 'cokama-accessibility-checker' ), $totals['problem_rules'] ) );
		/* translators: %d: number of issue types */
		self::tile( __( 'Needs review', 'cokama-accessibility-checker' ), number_format_i18n( $totals['review_nodes'] ), self::tab_url( 'issues' ) . '#cokama-ac-review', sprintf( _n( '%d type of issue', '%d types of issue', $totals['review_rules'], 'cokama-accessibility-checker' ), $totals['review_rules'] ) );
		echo '</div></div>';

		echo '<p class="cokama-ac-meta">';
		/* translators: 1: pages with no problems, 2: pages checked */
		echo esc_html( sprintf( __( '%1$s of %2$s pages have no automated problems.', 'cokama-accessibility-checker' ), number_format_i18n( $totals['clean_pages'] ), number_format_i18n( $totals['ok_pages'] ) ) ) . ' ';
		if ( $totals['last_scanned'] > 0 ) {
			/* translators: %s: time ago, e.g. "5 minutes" */
			echo esc_html( sprintf( __( 'Last page checked %s ago.', 'cokama-accessibility-checker' ), human_time_diff( $totals['last_scanned'], time() ) ) ) . ' ';
		}
		if ( $totals['error_pages'] > 0 ) {
			/* translators: %s: number of pages */
			echo '<a href="' . esc_url( self::tab_url( 'pages', array( 'status' => 'error' ) ) ) . '">' . esc_html( sprintf( _n( '%s page could not be checked.', '%s pages could not be checked.', $totals['error_pages'], 'cokama-accessibility-checker' ), number_format_i18n( $totals['error_pages'] ) ) ) . '</a>';
		}
		echo '</p>';

		$top = array_slice(
			array_values(
				array_filter(
					Store::aggregate_rules(),
					static function ( $row ) {
						return 'violation' === $row['kind'];
					}
				)
			),
			0,
			8
		);

		if ( empty( $top ) ) {
			echo wp_kses( UI::notice( 'success', __( 'No automated problems found on the pages checked. Remember that automated tests find only part of the picture; see the Report tab for the manual checks to do next.', 'cokama-accessibility-checker' ) ), UI::allowed_html() );
		} else {
			echo '<h2>' . esc_html__( 'Top problems to fix', 'cokama-accessibility-checker' ) . '</h2>';
			self::table_open( __( 'Top problems to fix', 'cokama-accessibility-checker' ) );
			echo '<table class="widefat striped iwt-table cokama-ac-table"><thead><tr>';
			echo '<th scope="col">' . esc_html__( 'Issue', 'cokama-accessibility-checker' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Impact', 'cokama-accessibility-checker' ) . '</th>';
			echo '<th scope="col">WCAG</th>';
			echo '<th scope="col" class="num">' . esc_html__( 'Pages', 'cokama-accessibility-checker' ) . '</th>';
			echo '<th scope="col" class="num">' . esc_html__( 'Elements', 'cokama-accessibility-checker' ) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ( $top as $row ) {
				$meta  = Store::rule( $row['rule_id'] );
				$guide = RuleGuide::get( $row['rule_id'], $meta );
				echo '<tr>';
				echo '<td><a href="' . esc_url( self::tab_url( 'issues' ) . '#cokama-ac-rule-' . $row['rule_id'] ) . '">' . esc_html( $guide['title'] ) . '</a></td>';
				echo wp_kses( '<td>' . self::impact_badge( $row['impact'] ) . '</td>', UI::allowed_html() );
				echo '<td>' . esc_html( self::criteria_text( $meta ) ) . '</td>';
				echo '<td class="num">' . esc_html( number_format_i18n( $row['pages'] ) ) . '</td>';
				echo '<td class="num">' . esc_html( number_format_i18n( $row['nodes'] ) ) . '</td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
			echo '</div>';
		}

		echo '<p class="iwt-toolbar"><a class="button button-primary" href="' . esc_url( self::tab_url( 'scan' ) ) . '">' . esc_html__( 'Scan again', 'cokama-accessibility-checker' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( self::tab_url( 'report' ) ) . '">' . esc_html__( 'Get the report', 'cokama-accessibility-checker' ) . '</a></p>';
		$this->render_about();
	}

	/**
	 * Short "how it works / no overlay" box.
	 *
	 * @return void
	 */
	private function render_about() {
		echo '<div class="cokama-ac-about">';
		echo '<h2>' . esc_html__( 'How this checker works', 'cokama-accessibility-checker' ) . '</h2>';
		echo '<ul>';
		echo '<li>' . esc_html__( 'It tests the real rendered pages, including your theme, plugins and JavaScript, against WCAG 2.2 Level AA.', 'cokama-accessibility-checker' ) . '</li>';
		echo '<li>' . esc_html__( 'Problems are definite failures. "Needs review" items could not be decided automatically and need a person to look.', 'cokama-accessibility-checker' ) . '</li>';
		echo '<li>' . esc_html__( 'It never changes your site and never adds an "accessibility overlay" widget. Overlays do not make a site compliant; fixing the issues does.', 'cokama-accessibility-checker' ) . '</li>';
		echo '<li>' . esc_html__( 'Automated tests find roughly a third of accessibility problems. Use the report\'s manual checklist for the rest.', 'cokama-accessibility-checker' ) . '</li>';
		echo '</ul></div>';
	}

	/**
	 * Scan tab.
	 *
	 * @return void
	 */
	private function render_scan() {
		$settings = Settings::get();
		$types    = UrlCollector::post_types();
		$selected = null === $settings['sources'] ? array_merge( array( 'home', 'templates' ), array_keys( $types ) ) : $settings['sources'];
		$queue    = Queue::get();
		$resume   = null !== $queue && (int) $queue['position'] < count( $queue['items'] );
		if ( isset( $_GET['cokama_ac_cleared'], $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ), 'cokama_ac_cleared' )
			&& '1' === sanitize_text_field( wp_unslash( (string) $_GET['cokama_ac_cleared'] ) ) ) {
			echo wp_kses( UI::notice( 'success', __( 'All scan results were deleted.', 'cokama-accessibility-checker' ) ), UI::allowed_html() );
		}

		echo '<p class="cokama-ac-intro">' . esc_html__( 'Scanning happens in this browser tab: each page is opened out of sight and tested with axe-core. Keep the tab open until it finishes. If you leave, you can resume later.', 'cokama-accessibility-checker' ) . '</p>';

		echo '<div class="cokama-ac-scan-grid">';

		// Full-site scan form.
		echo '<form class="cokama-ac-panel" id="cokama-ac-full-form" data-cokama-ac-full-form>';
		echo '<h2>' . esc_html__( 'Full-site scan', 'cokama-accessibility-checker' ) . '</h2>';
		echo '<fieldset><legend>' . esc_html__( 'What to check', 'cokama-accessibility-checker' ) . '</legend>';
		self::checkbox( 'home', __( 'Home page (and blog page)', 'cokama-accessibility-checker' ), in_array( 'home', $selected, true ) );
		self::checkbox( 'templates', __( 'One of each template: archives, categories, author, search results, 404 page', 'cokama-accessibility-checker' ), in_array( 'templates', $selected, true ) );
		foreach ( $types as $slug => $type ) {
			/* translators: 1: post type name, 2: number published */
			self::checkbox( $slug, sprintf( __( '%1$s (%2$s published)', 'cokama-accessibility-checker' ), $type['label'], number_format_i18n( $type['count'] ) ), in_array( $slug, $selected, true ) );
		}
		echo '</fieldset>';
		echo '<p><label for="cokama-ac-max-pages">' . esc_html__( 'Maximum pages', 'cokama-accessibility-checker' ) . '</label> ';
		echo '<input type="number" id="cokama-ac-max-pages" name="max_pages" min="1" max="' . esc_attr( (string) UrlCollector::HARD_MAX ) . '" value="' . esc_attr( (string) $settings['max_pages'] ) . '" class="small-text" aria-describedby="cokama-ac-max-help"> ';
		echo '<span id="cokama-ac-max-help" class="description">' . esc_html__( 'Newest content first. Each page takes a few seconds.', 'cokama-accessibility-checker' ) . '</span></p>';
		echo '<p><label><input type="checkbox" name="best_practice" value="1"' . checked( $settings['best_practice'], true, false ) . '> ' . esc_html__( 'Include best-practice checks (useful, but not WCAG requirements)', 'cokama-accessibility-checker' ) . '</label></p>';
		echo '<p class="iwt-toolbar">';
		echo '<button type="submit" class="button button-primary" data-cokama-ac-start>' . esc_html__( 'Start full scan', 'cokama-accessibility-checker' ) . '</button> ';
		echo '<button type="button" class="button" data-cokama-ac-resume' . ( $resume ? '' : ' hidden' ) . '>';
		if ( $resume ) {
			/* translators: 1: pages done, 2: total pages */
			echo esc_html( sprintf( __( 'Resume (%1$d of %2$d done)', 'cokama-accessibility-checker' ), (int) $queue['position'], count( $queue['items'] ) ) );
		} else {
			echo esc_html( Strings::get( 'resume' ) );
		}
		echo '</button> ';
		echo '<button type="button" class="button" data-cokama-ac-stop hidden>' . esc_html__( 'Stop', 'cokama-accessibility-checker' ) . '</button>';
		echo '</p></form>';

		if ( ! Url::admin_matches_home() ) {
			echo '<div class="notice notice-warning inline"><p>';
			echo esc_html(
				sprintf(
					/* translators: 1: WordPress Address (admin), 2: Site Address (home) */
					__( 'This site\'s WordPress Address (%1$s) and Site Address (%2$s) use different hosts or schemes. The checker opens each page in a same-origin frame, so it cannot run until both addresses use the same host. In Settings → General, set WordPress Address and Site Address to the same host (for example both with www, or both without), then try again.', 'cokama-accessibility-checker' ),
					admin_url( '/' ),
					home_url( '/' )
				)
			);
			echo '</p></div>';
		}

		// Single page form. type=text so a path such as /contact/ is accepted (type=url rejects it).
		$auto = Plugin::auto_scan_request();
		echo '<form class="cokama-ac-panel" id="cokama-ac-one-form" data-cokama-ac-one-form>';
		echo '<h2>' . esc_html__( 'Check one page', 'cokama-accessibility-checker' ) . '</h2>';
		echo '<p><label for="cokama-ac-one-url">' . esc_html__( 'Page address', 'cokama-accessibility-checker' ) . '</label><br>';
		echo '<input type="text" id="cokama-ac-one-url" name="url" class="large-text" required placeholder="' . esc_attr( home_url( '/' ) ) . '" value="' . esc_attr( null !== $auto ? $auto['url'] : home_url( '/' ) ) . '" aria-describedby="cokama-ac-one-url-error">';
		echo '<span id="cokama-ac-one-url-error" class="notice notice-error inline cokama-ac-field-error" hidden role="alert"></span></p>';
		echo '<p><button type="submit" class="button button-primary" data-cokama-ac-one>' . esc_html__( 'Check page', 'cokama-accessibility-checker' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'A full address, a path such as /contact/, or this site\'s www / non-www twin all work. Tip: every post and page also has a "Check accessibility" link in its row actions and in the admin bar when you view it.', 'cokama-accessibility-checker' ) . '</p>';
		echo '</form>';

		echo '</div>';

		// Progress, live preview and results log.
		echo '<div class="cokama-ac-run" data-cokama-ac-run hidden>';
		echo '<div class="iwt-progress" data-cokama-ac-progress>';
		echo '<div class="iwt-progress__row"><div class="iwt-progress__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="' . esc_attr__( 'Scan progress', 'cokama-accessibility-checker' ) . '"><div class="iwt-progress__bar" style="width:0%"></div></div>';
		echo '<span class="iwt-progress__pct" aria-hidden="true">0%</span></div>';
		echo '<p class="iwt-progress__message" data-cokama-ac-message></p>';
		echo '</div>';
		echo '<p class="screen-reader-text" role="status" aria-live="polite" data-cokama-ac-announce></p>';
		echo '<div class="cokama-ac-run__body">';
		echo '<div class="cokama-ac-stage" data-cokama-ac-stage aria-hidden="true"></div>';
		echo '<ol class="cokama-ac-log" data-cokama-ac-log aria-label="' . esc_attr__( 'Pages checked in this run', 'cokama-accessibility-checker' ) . '"></ol>';
		echo '</div></div>';

		// Clear results.
		if ( Store::totals()['pages'] > 0 ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cokama-ac-clear" data-cokama-ac-clear>';
			echo '<input type="hidden" name="action" value="cokama_ac_clear_results">';
			wp_nonce_field( 'cokama_ac_clear_results' );
			echo '<button type="submit" class="button-link button-link-delete">' . esc_html__( 'Delete all scan results', 'cokama-accessibility-checker' ) . '</button>';
			echo '</form>';
		}
	}

	/**
	 * Pages tab (list).
	 *
	 * @return void
	 */
	private function render_pages() {
		$orderby = 'problems';
		$order   = 'desc';
		$status  = '';
		$paged   = 1;
		if ( isset( $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ), 'cokama_ac_pages' ) ) {
			$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'problems';
			$order   = isset( $_GET['order'] ) && 'asc' === sanitize_key( wp_unslash( (string) $_GET['order'] ) ) ? 'asc' : 'desc';
			$status  = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
			$paged   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		}

		$result = Store::list_pages(
			array(
				'orderby'  => $orderby,
				'order'    => $order,
				'status'   => $status,
				'paged'    => $paged,
				'per_page' => self::PER_PAGE,
			)
		);

		if ( 0 === $result['total'] && '' === $status ) {
			echo '<p>' . esc_html__( 'No pages checked yet.', 'cokama-accessibility-checker' ) . ' <a href="' . esc_url( self::tab_url( 'scan' ) ) . '">' . esc_html__( 'Start a scan', 'cokama-accessibility-checker' ) . '</a></p>';
			return;
		}

		$filters = array(
			''         => __( 'All', 'cokama-accessibility-checker' ),
			'problems' => __( 'With problems', 'cokama-accessibility-checker' ),
			'error'    => __( 'Could not be checked', 'cokama-accessibility-checker' ),
		);
		echo '<ul class="subsubsub">';
		$links = array();
		foreach ( $filters as $key => $label ) {
			$url     = self::tab_url( 'pages', '' === $key ? array() : array( 'status' => $key ) );
			$current = $key === $status ? ' class="current" aria-current="page"' : '';
			$sep     = ( 'error' === $key ) ? '' : ' |';
			$links[] = '<li><a href="' . esc_url( $url ) . '"' . $current . '>' . esc_html( $label ) . '</a>' . $sep . '</li>';
		}
		echo wp_kses( implode( '', $links ), UI::allowed_html() );
		echo '</ul><br class="clear">';

		self::table_open( __( 'Pages checked', 'cokama-accessibility-checker' ) );
		echo '<table class="widefat striped iwt-table cokama-ac-table cokama-ac-pages"><thead><tr>';
		self::sortable_th( 'label', __( 'Page', 'cokama-accessibility-checker' ), $orderby, $order, $status );
		self::sortable_th( 'problems', __( 'Problems', 'cokama-accessibility-checker' ), $orderby, $order, $status, 'num' );
		self::sortable_th( 'review', __( 'Needs review', 'cokama-accessibility-checker' ), $orderby, $order, $status, 'num' );
		echo '<th scope="col" class="num">' . esc_html__( 'Score', 'cokama-accessibility-checker' ) . '</th>';
		self::sortable_th( 'scanned', __( 'Checked', 'cokama-accessibility-checker' ), $orderby, $order, $status );
		echo '</tr></thead><tbody>';
		if ( empty( $result['rows'] ) ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No pages match this filter.', 'cokama-accessibility-checker' ) . '</td></tr>';
		}
		foreach ( $result['rows'] as $page ) {
			$score = Store::page_score( $page );
			echo '<tr>';
			echo '<td><a class="row-title" href="' . esc_url( self::page_url( (int) $page['id'] ) ) . '">' . esc_html( '' !== $page['label'] ? $page['label'] : Url::path( $page['url'] ) ) . '</a>';
			echo '<br><span class="cokama-ac-url">' . esc_html( Url::path( $page['url'] ) ) . '</span>';
			if ( 'error' === $page['status'] ) {
				echo '<br><span class="cokama-ac-error">' . esc_html( $page['error_message'] ) . '</span>';
			}
			echo '</td>';
			echo '<td class="num">' . ( 'ok' === $page['status'] ? esc_html( number_format_i18n( (int) $page['problem_nodes'] ) ) : '—' ) . '</td>';
			echo '<td class="num">' . ( 'ok' === $page['status'] ? esc_html( number_format_i18n( (int) $page['review'] ) ) : '—' ) . '</td>';
			echo '<td class="num">' . ( null === $score ? '—' : '<span class="cokama-ac-score-pill cokama-ac-score--' . esc_attr( self::score_band( $score ) ) . '">' . esc_html( (string) $score ) . '</span>' ) . '</td>';
			echo '<td>' . esc_html( self::ago( (int) $page['scanned_at'] ) ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '</div>';

		$pages = (int) ceil( $result['total'] / self::PER_PAGE );
		if ( $pages > 1 ) {
			$links = paginate_links(
				array(
					'base'      => add_query_arg(
						'paged',
						'%#%',
						self::tab_url(
							'pages',
							array_filter(
								array(
									'orderby' => $orderby,
									'order'   => $order,
									'status'  => $status,
								)
							)
						)
					),
					'format'    => '',
					'current'   => $paged,
					'total'     => $pages,
					'prev_text' => __( '« Previous', 'cokama-accessibility-checker' ),
					'next_text' => __( 'Next »', 'cokama-accessibility-checker' ),
				)
			);
			if ( is_string( $links ) ) {
				echo '<nav class="cokama-ac-pagination" aria-label="' . esc_attr__( 'Pages list navigation', 'cokama-accessibility-checker' ) . '">' . wp_kses_post( $links ) . '</nav>';
			}
		}
	}

	/**
	 * One page's issues.
	 *
	 * @param int $page_id Page id.
	 * @return void
	 */
	private function render_page_detail( $page_id ) {
		$page = Store::get_page( $page_id );
		echo '<p><a href="' . esc_url( self::tab_url( 'pages' ) ) . '">' . esc_html__( '← All pages', 'cokama-accessibility-checker' ) . '</a></p>';
		if ( null === $page ) {
			echo wp_kses( UI::notice( 'error', __( 'That page is not in the results any more. It may have been cleared.', 'cokama-accessibility-checker' ) ), UI::allowed_html() );
			return;
		}

		echo '<div class="cokama-ac-page-head">';
		echo '<h2>' . esc_html( '' !== $page['label'] ? $page['label'] : Url::path( $page['url'] ) ) . '</h2>';
		echo '<p class="cokama-ac-url"><a href="' . esc_url( $page['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $page['url'] ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'cokama-accessibility-checker' ) . '</span></a></p>';
		/* translators: %s: time ago */
		echo '<p class="cokama-ac-meta">' . esc_html( sprintf( __( 'Checked %s', 'cokama-accessibility-checker' ), self::ago( (int) $page['scanned_at'] ) ) );
		if ( '' !== $page['engine'] ) {
			echo ' · axe-core ' . esc_html( $page['engine'] );
		}
		echo '</p>';
		echo '<p class="iwt-toolbar">';
		echo '<button type="button" class="button button-primary" data-cokama-ac-rescan="' . esc_attr( $page['url'] ) . '">' . esc_html__( 'Check again', 'cokama-accessibility-checker' ) . '</button> ';
		if ( 'ok' === $page['status'] && ( (int) $page['problems'] + (int) $page['review'] ) > 0 ) {
			echo '<a class="button" href="' . esc_url( self::highlight_url( $page ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Show issues on the page', 'cokama-accessibility-checker' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'cokama-accessibility-checker' ) . '</span></a>';
		}
		echo '</p></div>';

		// Hidden run area used by "Check again".
		echo '<div class="cokama-ac-run" data-cokama-ac-run hidden><div class="iwt-progress" data-cokama-ac-progress><div class="iwt-progress__row"><div class="iwt-progress__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="' . esc_attr__( 'Scan progress', 'cokama-accessibility-checker' ) . '"><div class="iwt-progress__bar" style="width:0%"></div></div><span class="iwt-progress__pct" aria-hidden="true">0%</span></div><p class="iwt-progress__message" data-cokama-ac-message></p></div><p class="screen-reader-text" role="status" aria-live="polite" data-cokama-ac-announce></p><div class="cokama-ac-run__body"><div class="cokama-ac-stage" data-cokama-ac-stage aria-hidden="true"></div><ol class="cokama-ac-log" data-cokama-ac-log></ol></div></div>';

		if ( 'error' === $page['status'] ) {
			echo wp_kses( UI::notice( 'error', (string) $page['error_message'] ), UI::allowed_html() );
			return;
		}

		$issues = Store::page_issues( $page_id );
		$map    = Dismissals::map_for_page( $page_id );

		echo '<div class="iwt-stat-tiles cokama-ac-tiles">';
		self::tile( __( 'Problems', 'cokama-accessibility-checker' ), number_format_i18n( (int) $page['problem_nodes'] ) );
		self::tile( __( 'Needs review', 'cokama-accessibility-checker' ), number_format_i18n( (int) $page['review'] ) );
		$score = Store::page_score( $page );
		self::tile( __( 'Automated score', 'cokama-accessibility-checker' ), null === $score ? '—' : (string) $score );
		echo '</div>';

		if ( empty( $issues ) ) {
			echo wp_kses( UI::notice( 'success', __( 'No automated problems on this page.', 'cokama-accessibility-checker' ) ), UI::allowed_html() );
			return;
		}

		foreach ( array( 'violation', 'incomplete' ) as $kind ) {
			$group = array_values(
				array_filter(
					$issues,
					static function ( $issue ) use ( $kind ) {
						return $issue['kind'] === $kind;
					}
				)
			);
			if ( empty( $group ) ) {
				continue;
			}
			echo '<section class="iwt-group">';
			echo '<h2 class="iwt-group__heading">' . esc_html( 'violation' === $kind ? __( 'Problems', 'cokama-accessibility-checker' ) : __( 'Needs review', 'cokama-accessibility-checker' ) ) . '</h2>';
			if ( 'incomplete' === $kind ) {
				echo '<p class="description">' . esc_html__( 'The engine could not decide these automatically (for example text over a background image). Look at each one; dismiss it if it is fine.', 'cokama-accessibility-checker' ) . '</p>';
			}
			foreach ( $group as $issue ) {
				$this->issue_card( $issue, $page, $map );
			}
			echo '</section>';
		}
	}

	/**
	 * One issue card on the page detail view.
	 *
	 * @param array<string,mixed>                             $issue Issue row.
	 * @param array<string,mixed>                             $page  Page row.
	 * @param array<string,array<string,array<string,mixed>>> $map   Dismissals map.
	 * @return void
	 */
	private function issue_card( array $issue, array $page, array $map ) {
		$meta     = Store::rule( $issue['rule_id'] );
		$guide    = RuleGuide::get( $issue['rule_id'], $meta );
		$active   = (int) $issue['nodes_active'];
		$total    = (int) $issue['nodes_total'];
		$status   = self::card_status( $issue['kind'], $issue['impact'] );
		$panel_id = 'cokama-ac-issue-' . (int) $issue['id'];
		$users    = array();

		echo '<article class="iwt-result iwt-result--' . esc_attr( $active > 0 ? $status : 'good' ) . ' cokama-ac-issue" id="' . esc_attr( ( 'violation' === $issue['kind'] ? 'cokama-ac-rule-' : 'cokama-ac-review-' ) . $issue['rule_id'] ) . '">';
		echo '<h3 class="iwt-result__heading"><button type="button" class="iwt-result__toggle" aria-expanded="false" aria-controls="' . esc_attr( $panel_id ) . '">';
		echo '<span class="iwt-result__title">' . esc_html( $guide['title'] ) . '</span>';
		echo '<span class="iwt-result__meta">';
		if ( $active > 0 ) {
			echo wp_kses( self::impact_badge( (string) $issue['impact'] ), UI::allowed_html() );
			/* translators: %d: number of elements */
			echo '<span class="cokama-ac-count">' . esc_html( sprintf( _n( '%d element', '%d elements', $active, 'cokama-accessibility-checker' ), $active ) ) . '</span>';
		} else {
			echo '<span class="cokama-ac-count">' . esc_html__( 'All dismissed', 'cokama-accessibility-checker' ) . '</span>';
		}
		echo '<span class="iwt-result__chevron" aria-hidden="true"></span></span></button></h3>';

		echo '<div class="iwt-result__body" id="' . esc_attr( $panel_id ) . '" hidden>';
		self::guide_html( $guide, $meta, $issue['kind'] );

		echo '<h4>' . esc_html__( 'Elements on this page', 'cokama-accessibility-checker' ) . '</h4>';
		echo '<ul class="cokama-ac-nodes">';
		foreach ( $issue['nodes'] as $node ) {
			$target    = (string) $node['t'];
			$dismissal = Dismissals::match( $map, $issue['rule_id'], $target );
			echo '<li class="cokama-ac-node' . ( null !== $dismissal ? ' is-dismissed' : '' ) . '">';
			echo '<p class="cokama-ac-node__target"><code>' . esc_html( $target ) . '</code></p>';
			if ( '' !== $node['h'] ) {
				echo '<pre class="cokama-ac-node__html">' . esc_html( $node['h'] ) . '</pre>';
			}
			if ( '' !== $node['s'] ) {
				echo '<p class="cokama-ac-node__summary">' . nl2br( esc_html( $node['s'] ) ) . '</p>';
			}
			if ( null !== $dismissal ) {
				$uid = (int) $dismissal['user_id'];
				if ( ! isset( $users[ $uid ] ) ) {
					$user          = get_userdata( $uid );
					$users[ $uid ] = $user ? $user->display_name : __( 'Unknown user', 'cokama-accessibility-checker' );
				}
				$reasons = Dismissals::reasons();
				$reason  = isset( $reasons[ $dismissal['reason'] ] ) ? $reasons[ $dismissal['reason'] ] : (string) $dismissal['reason'];
				echo '<p class="cokama-ac-node__dismissed">';
				/* translators: 1: reason, 2: user name, 3: time ago */
				echo esc_html( sprintf( __( 'Dismissed: %1$s (by %2$s, %3$s ago)', 'cokama-accessibility-checker' ), $reason, $users[ $uid ], human_time_diff( (int) $dismissal['created_at'], time() ) ) );
				if ( '' !== $dismissal['note'] ) {
					echo ' · ' . esc_html( $dismissal['note'] );
				}
				echo ' <button type="button" class="button-link" data-cokama-ac-restore="' . esc_attr( (string) $dismissal['id'] ) . '">' . esc_html__( 'Restore', 'cokama-accessibility-checker' ) . '</button>';
				echo '</p>';
			} else {
				echo '<p class="cokama-ac-node__actions">';
				echo '<a href="' . esc_url( self::highlight_url( $page, $issue['rule_id'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Show on page', 'cokama-accessibility-checker' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'cokama-accessibility-checker' ) . '</span></a>';
				echo '</p>';
				self::dismiss_form( $issue['rule_id'], $target, (int) $page['id'] );
			}
			echo '</li>';
		}
		echo '</ul>';
		if ( $total > count( $issue['nodes'] ) ) {
			$more = $total - count( $issue['nodes'] );
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: %d: number of elements not listed */
					_n(
						'%d more element is not listed. Fix the ones above and check again.',
						'%d more elements are not listed. Fix the ones above and check again.',
						$more,
						'cokama-accessibility-checker'
					),
					$more
				)
			) . '</p>';
		}
		echo '</div></article>';
	}

	/**
	 * Inline dismiss form (native <details> so it works with keyboard and screen readers).
	 *
	 * @param string $rule_id Rule id.
	 * @param string $target  Element selector or '*'.
	 * @param int    $page_id Page id (0 for rule-wide from the Issues tab).
	 * @return void
	 */
	private static function dismiss_form( $rule_id, $target, $page_id ) {
		$uid = wp_unique_id( 'cokama-ac-dismiss-' );
		echo '<details class="cokama-ac-dismiss"><summary>' . esc_html( Dismissals::ALL_TARGETS === $target ? __( 'Ignore this issue on every page…', 'cokama-accessibility-checker' ) : __( 'Dismiss…', 'cokama-accessibility-checker' ) ) . '</summary>';
		echo '<form class="cokama-ac-dismiss__form" data-cokama-ac-dismiss>';
		echo '<input type="hidden" name="rule_id" value="' . esc_attr( $rule_id ) . '">';
		echo '<input type="hidden" name="target" value="' . esc_attr( $target ) . '">';
		echo '<input type="hidden" name="page_id" value="' . esc_attr( (string) $page_id ) . '">';
		echo '<p><label for="' . esc_attr( $uid ) . '-reason">' . esc_html__( 'Reason', 'cokama-accessibility-checker' ) . '</label><br>';
		echo '<select id="' . esc_attr( $uid ) . '-reason" name="reason" required><option value="">' . esc_html__( 'Choose…', 'cokama-accessibility-checker' ) . '</option>';
		foreach ( Dismissals::reasons() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		if ( $page_id > 0 ) {
			echo '<fieldset><legend>' . esc_html__( 'Where', 'cokama-accessibility-checker' ) . '</legend>';
			echo '<label><input type="radio" name="scope" value="page" checked> ' . esc_html__( 'Only on this page', 'cokama-accessibility-checker' ) . '</label><br>';
			echo '<label><input type="radio" name="scope" value="all"> ' . esc_html__( 'On every page (for headers, footers and other shared parts)', 'cokama-accessibility-checker' ) . '</label>';
			echo '</fieldset>';
		} else {
			echo '<input type="hidden" name="scope" value="all">';
		}
		echo '<p><label for="' . esc_attr( $uid ) . '-note">' . esc_html__( 'Note (optional)', 'cokama-accessibility-checker' ) . '</label><br>';
		echo '<input type="text" id="' . esc_attr( $uid ) . '-note" name="note" class="regular-text" maxlength="490"></p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Dismiss', 'cokama-accessibility-checker' ) . '</button> <span class="cokama-ac-dismiss__status" role="status"></span></p>';
		echo '</form></details>';
	}

	/**
	 * Issues tab: site-wide by rule.
	 *
	 * @return void
	 */
	private function render_issues() {
		$aggregate = Store::aggregate_rules();
		if ( empty( $aggregate ) ) {
			if ( 0 === Store::totals()['pages'] ) {
				echo '<p>' . esc_html__( 'No pages checked yet.', 'cokama-accessibility-checker' ) . ' <a href="' . esc_url( self::tab_url( 'scan' ) ) . '">' . esc_html__( 'Start a scan', 'cokama-accessibility-checker' ) . '</a></p>';
			} else {
				echo wp_kses( UI::notice( 'success', __( 'No open issues on the pages checked.', 'cokama-accessibility-checker' ) ), UI::allowed_html() );
			}
			return;
		}

		echo '<p class="cokama-ac-intro">' . esc_html__( 'Each issue type is listed once with the pages it affects. Fixing a theme or plugin template often fixes many pages at once.', 'cokama-accessibility-checker' ) . '</p>';

		foreach ( array( 'violation', 'incomplete' ) as $kind ) {
			$group = array_values(
				array_filter(
					$aggregate,
					static function ( $row ) use ( $kind ) {
						return $row['kind'] === $kind;
					}
				)
			);
			if ( empty( $group ) ) {
				continue;
			}
			echo '<section class="iwt-group"' . ( 'incomplete' === $kind ? ' id="cokama-ac-review"' : '' ) . '>';
			/* translators: %d: number of issue types */
			$heading = 'violation' === $kind ? sprintf( __( 'Problems (%d)', 'cokama-accessibility-checker' ), count( $group ) ) : sprintf( __( 'Needs review (%d)', 'cokama-accessibility-checker' ), count( $group ) );
			echo '<h2 class="iwt-group__heading">' . esc_html( $heading ) . '</h2>';
			foreach ( $group as $row ) {
				$meta     = Store::rule( $row['rule_id'] );
				$guide    = RuleGuide::get( $row['rule_id'], $meta );
				$panel_id = 'cokama-ac-agg-' . $kind . '-' . $row['rule_id'];
				echo '<article class="iwt-result iwt-result--' . esc_attr( self::card_status( $kind, $row['impact'] ) ) . ' cokama-ac-issue" id="' . esc_attr( 'violation' === $kind ? 'cokama-ac-rule-' . $row['rule_id'] : 'cokama-ac-review-' . $row['rule_id'] ) . '">';
				echo '<h3 class="iwt-result__heading"><button type="button" class="iwt-result__toggle" aria-expanded="false" aria-controls="' . esc_attr( $panel_id ) . '">';
				echo '<span class="iwt-result__title">' . esc_html( $guide['title'] ) . '</span><span class="iwt-result__meta">';
				echo wp_kses( self::impact_badge( $row['impact'] ), UI::allowed_html() );
				echo '<span class="cokama-ac-count">' . esc_html( \Cokama\AccessibilityChecker\Support\ReportBuilder::elements_on_pages_line( (int) $row['nodes'], (int) $row['pages'] ) ) . '</span>';
				echo '<span class="iwt-result__chevron" aria-hidden="true"></span></span></button></h3>';
				echo '<div class="iwt-result__body" id="' . esc_attr( $panel_id ) . '" hidden>';
				self::guide_html( $guide, $meta, $kind );
				echo '<h4>' . esc_html__( 'Affected pages', 'cokama-accessibility-checker' ) . '</h4><ul class="cokama-ac-affected">';
				foreach ( Store::rule_pages( $row['rule_id'], $kind, 25 ) as $page ) {
					echo '<li><a href="' . esc_url( self::page_url( (int) $page['id'] ) . ( 'violation' === $kind ? '#cokama-ac-rule-' : '#cokama-ac-review-' ) . $row['rule_id'] ) . '">' . esc_html( '' !== $page['label'] ? $page['label'] : Url::path( $page['url'] ) ) . '</a>';
					/* translators: %d: number of elements */
					echo ' <span class="cokama-ac-url">' . esc_html( sprintf( _n( '(%d element)', '(%d elements)', (int) $page['nodes'], 'cokama-accessibility-checker' ), (int) $page['nodes'] ) ) . '</span></li>';
				}
				echo '</ul>';
				if ( $row['pages'] > 25 ) {
					$more_pages = $row['pages'] - 25;
					echo '<p class="description">' . esc_html(
						sprintf(
							/* translators: %d: number of pages */
							_n( '…and %d more page. The Pages tab lists them all.', '…and %d more pages. The Pages tab lists them all.', $more_pages, 'cokama-accessibility-checker' ),
							$more_pages
						)
					) . '</p>';
				}
				self::dismiss_form( $row['rule_id'], Dismissals::ALL_TARGETS, 0 );
				echo '</div></article>';
			}
			echo '</section>';
		}
	}

	/**
	 * Report tab.
	 *
	 * @return void
	 */
	private function render_report() {
		$totals = Store::totals();
		if ( 0 === $totals['ok_pages'] ) {
			echo '<p>' . esc_html__( 'Run a scan first; the report is built from its results.', 'cokama-accessibility-checker' ) . ' <a href="' . esc_url( self::tab_url( 'scan' ) ) . '">' . esc_html__( 'Start a scan', 'cokama-accessibility-checker' ) . '</a></p>';
			return;
		}

		$criteria  = ReportBuilder::criteria_results( Store::aggregate_rules(), Store::rules() );
		$catalogue = Wcag::criteria();

		echo '<p class="cokama-ac-intro">' . esc_html__( 'Results mapped to WCAG 2.2 Level AA and EN 301 549 (the European standard used for the European Accessibility Act and the Web Accessibility Directive). Share it with your developer or keep it as evidence of ongoing work.', 'cokama-accessibility-checker' ) . '</p>';

		echo '<h2>' . esc_html__( 'WCAG 2.2 AA at a glance', 'cokama-accessibility-checker' ) . '</h2>';
		self::table_open( __( 'WCAG 2.2 AA at a glance', 'cokama-accessibility-checker' ) );
		echo '<table class="widefat striped iwt-table cokama-ac-table cokama-ac-criteria"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Success criterion', 'cokama-accessibility-checker' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Level', 'cokama-accessibility-checker' ) . '</th>';
		echo '<th scope="col">EN 301 549</th>';
		echo '<th scope="col">' . esc_html__( 'Result', 'cokama-accessibility-checker' ) . '</th>';
		echo '<th scope="col" class="num">' . esc_html__( 'Pages', 'cokama-accessibility-checker' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $criteria as $sc => $row ) {
			$en = Wcag::en_clause( $sc );
			echo '<tr>';
			echo '<td>' . esc_html( $sc . ' ' . $catalogue[ $sc ][0] ) . '</td>';
			echo '<td>' . esc_html( $catalogue[ $sc ][1] ) . '</td>';
			echo '<td>' . esc_html( '' !== $en ? $en : __( 'WCAG 2.2 only', 'cokama-accessibility-checker' ) ) . '</td>';
			echo '<td><span class="cokama-ac-sc cokama-ac-sc--' . esc_attr( $row['status'] ) . '">' . esc_html( ReportBuilder::status_label( $row['status'] ) ) . '</span></td>';
			echo '<td class="num">' . ( $row['pages'] > 0 ? esc_html( number_format_i18n( $row['pages'] ) ) : '' ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '</div>';

		$markdown = ReportBuilder::build();
		$url      = $this->core->report()->store_for_download( $markdown );
		echo '<h2>' . esc_html__( 'Full report', 'cokama-accessibility-checker' ) . '</h2>';
		echo '<div class="iwt-report-actions">';
		echo wp_kses( UI::copy_button( 'cokama-ac-report-source' ), UI::allowed_html() );
		echo '<a class="button" href="' . esc_url( $url ) . '" data-iwt-download-report download="cokama-accessibility-report.md">' . esc_html( Strings::get( 'download_report' ) ) . '</a>';
		echo '</div>';
		echo '<pre id="cokama-ac-report-source" class="iwt-report-box" tabindex="0">' . esc_html( $markdown ) . '</pre>';

		echo '<div class="cokama-ac-cta"><p><strong>' . esc_html__( 'Need a full audit?', 'cokama-accessibility-checker' ) . '</strong> ';
		echo esc_html__( 'A manual audit covers what automated tools cannot: keyboard use, screen readers, captions and forms. iWorks Ireland can audit, fix and write your accessibility statement.', 'cokama-accessibility-checker' ) . ' ';
		echo '<a href="' . esc_url( 'https://cokama.com/contact-us/?utm_source=wp-plugin&utm_medium=cokama-accessibility-checker&utm_campaign=audit' ) . '" rel="noopener noreferrer">' . esc_html__( 'Talk to iWorks Ireland →', 'cokama-accessibility-checker' ) . '</a></p></div>';
	}

	/**
	 * Dismissed tab.
	 *
	 * @return void
	 */
	private function render_dismissed() {
		$rows = Dismissals::all();
		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'Nothing dismissed. When you mark an issue as not a problem, it is listed here with the reason, who did it and when, so the decision can be reviewed later.', 'cokama-accessibility-checker' ) . '</p>';
			return;
		}
		$reasons = Dismissals::reasons();
		$users   = array();
		self::table_open( __( 'Dismissed items', 'cokama-accessibility-checker' ) );
		echo '<table class="widefat striped iwt-table cokama-ac-table"><thead><tr>';
		foreach ( array( __( 'Issue', 'cokama-accessibility-checker' ), __( 'Element', 'cokama-accessibility-checker' ), __( 'Where', 'cokama-accessibility-checker' ), __( 'Reason', 'cokama-accessibility-checker' ), __( 'By', 'cokama-accessibility-checker' ), __( 'When', 'cokama-accessibility-checker' ), '' ) as $heading ) {
			echo '<th scope="col">' . ( '' !== $heading ? esc_html( $heading ) : '<span class="screen-reader-text">' . esc_html__( 'Actions', 'cokama-accessibility-checker' ) . '</span>' ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$guide = RuleGuide::get( (string) $row['rule_id'], Store::rule( (string) $row['rule_id'] ) );
			$uid   = (int) $row['user_id'];
			if ( ! isset( $users[ $uid ] ) ) {
				$user          = get_userdata( $uid );
				$users[ $uid ] = $user ? $user->display_name : __( 'Unknown user', 'cokama-accessibility-checker' );
			}
			$where = __( 'Every page', 'cokama-accessibility-checker' );
			if ( (int) $row['page_id'] > 0 ) {
				$page  = Store::get_page( (int) $row['page_id'] );
				$where = null !== $page ? ( '' !== $page['label'] ? $page['label'] : Url::path( $page['url'] ) ) : __( '(page no longer in results)', 'cokama-accessibility-checker' );
			}
			echo '<tr>';
			echo '<td>' . esc_html( $guide['title'] ) . '</td>';
			echo '<td>' . ( Dismissals::ALL_TARGETS === $row['target'] ? esc_html__( 'All elements', 'cokama-accessibility-checker' ) : '<code>' . esc_html( $row['target'] ) . '</code>' ) . '</td>';
			echo '<td>' . esc_html( $where ) . '</td>';
			echo '<td>' . esc_html( isset( $reasons[ $row['reason'] ] ) ? $reasons[ $row['reason'] ] : $row['reason'] );
			if ( '' !== $row['note'] ) {
				echo '<br><span class="description">' . esc_html( $row['note'] ) . '</span>';
			}
			echo '</td>';
			echo '<td>' . esc_html( $users[ $uid ] ) . '</td>';
			echo '<td>' . esc_html( self::ago( (int) $row['created_at'] ) ) . '</td>';
			echo '<td><button type="button" class="button" data-cokama-ac-restore="' . esc_attr( (string) $row['id'] ) . '">' . esc_html__( 'Restore', 'cokama-accessibility-checker' ) . '</button></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '</div>';
	}

	/**
	 * "What it means / Why / How to fix / technical" block.
	 *
	 * @param array<string,mixed> $guide From RuleGuide::get().
	 * @param array<string,mixed> $meta  Rule metadata.
	 * @param string              $kind  violation|incomplete.
	 * @return void
	 */
	private static function guide_html( array $guide, array $meta, $kind ) {
		if ( '' !== $guide['why'] ) {
			echo '<div class="iwt-result__section"><h4>' . esc_html( Strings::get( 'why_it_matters' ) ) . '</h4><p>' . esc_html( $guide['why'] ) . '</p></div>';
		}
		echo '<div class="iwt-result__section"><h4>' . esc_html( 'incomplete' === $kind ? __( 'What to check', 'cokama-accessibility-checker' ) : Strings::get( 'how_to_fix' ) ) . '</h4><p>' . esc_html( $guide['fix'] ) . '</p></div>';
		$criteria = self::criteria_text( $meta );
		echo '<p class="cokama-ac-tech">';
		echo esc_html( 'WCAG: ' . $criteria );
		if ( ! empty( $meta['help_url'] ) ) {
			echo ' · <a href="' . esc_url( (string) $meta['help_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Technical guidance (Deque University)', 'cokama-accessibility-checker' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'cokama-accessibility-checker' ) . '</span></a>';
		}
		echo '</p>';
	}

	/**
	 * Criteria text such as "1.4.3 Contrast (Minimum)".
	 *
	 * @param array<string,mixed> $meta Rule metadata.
	 * @return string
	 */
	private static function criteria_text( array $meta ) {
		$tags = isset( $meta['tags'] ) && is_array( $meta['tags'] ) ? $meta['tags'] : array();
		$scs  = Wcag::criteria_from_tags( $tags );
		if ( empty( $scs ) ) {
			return __( 'Best practice', 'cokama-accessibility-checker' );
		}
		$catalogue = Wcag::criteria();
		$parts     = array();
		foreach ( $scs as $sc ) {
			$parts[] = $sc . ' ' . $catalogue[ $sc ][0] . ' (' . $catalogue[ $sc ][1] . ')';
		}
		return implode( ', ', $parts );
	}

	/**
	 * Impact badge HTML (escaped).
	 *
	 * @param string $impact Impact.
	 * @return string
	 */
	private static function impact_badge( $impact ) {
		return '<span class="cokama-ac-impact cokama-ac-impact--' . esc_attr( '' !== $impact ? $impact : 'unknown' ) . '">' . esc_html( Wcag::impact_label( $impact ) ) . '</span>';
	}

	/**
	 * Core card status for an issue.
	 *
	 * @param string $kind   violation|incomplete.
	 * @param string $impact Impact.
	 * @return string
	 */
	private static function card_status( $kind, $impact ) {
		if ( 'incomplete' === $kind ) {
			return 'info';
		}
		return Wcag::impact_weight( $impact ) >= 3 ? 'critical' : 'recommended';
	}

	/**
	 * Score band for colour.
	 *
	 * @param int $score 0-100.
	 * @return string
	 */
	private static function score_band( $score ) {
		if ( $score >= 90 ) {
			return 'good';
		}
		return $score >= 60 ? 'recommended' : 'critical';
	}

	/**
	 * Stat tile.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $url   Optional link.
	 * @param string $sub   Optional sub text.
	 * @return void
	 */
	private static function tile( $label, $value, $url = '', $sub = '' ) {
		echo '<div class="iwt-stat-tile">';
		echo '<p class="iwt-stat-tile__label">' . esc_html( $label ) . '</p>';
		echo '<p class="iwt-stat-tile__value">';
		if ( '' !== $url ) {
			echo '<a href="' . esc_url( $url ) . '">' . esc_html( $value ) . '</a>';
		} else {
			echo esc_html( $value );
		}
		echo '</p>';
		if ( '' !== $sub ) {
			echo '<p class="cokama-ac-tile-sub">' . esc_html( $sub ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Open a horizontally scrollable, keyboard-focusable wrapper for a wide table.
	 *
	 * @param string $label Accessible name of the scroll region.
	 * @return void
	 */
	private static function table_open( $label ) {
		echo '<div class="cokama-ac-table-wrap" role="region" tabindex="0" aria-label="' . esc_attr( $label ) . '">';
	}

	/**
	 * Checkbox for a scan source.
	 *
	 * @param string $value   Value.
	 * @param string $label   Label.
	 * @param bool   $checked Checked.
	 * @return void
	 */
	private static function checkbox( $value, $label, $checked ) {
		echo '<label class="cokama-ac-check"><input type="checkbox" name="sources[]" value="' . esc_attr( $value ) . '"' . checked( $checked, true, false ) . '> ' . esc_html( $label ) . '</label>';
	}

	/**
	 * Sortable column header.
	 *
	 * @param string $key     Sort key.
	 * @param string $label   Label.
	 * @param string $orderby Current sort.
	 * @param string $order   Current order.
	 * @param string $status  Current filter.
	 * @param string $css_class Extra class.
	 * @return void
	 */
	private static function sortable_th( $key, $label, $orderby, $order, $status, $css_class = '' ) {
		$is_current = $key === $orderby;
		$next       = $is_current && 'desc' === $order ? 'asc' : 'desc';
		if ( ! $is_current ) {
			$next = 'label' === $key ? 'asc' : 'desc';
		}
		$args = array(
			'orderby' => $key,
			'order'   => $next,
		);
		if ( '' !== $status ) {
			$args['status'] = $status;
		}
		$aria = $is_current ? ' aria-sort="' . ( 'asc' === $order ? 'ascending' : 'descending' ) . '"' : '';
		echo wp_kses( '<th scope="col" class="' . esc_attr( trim( $css_class . ' cokama-ac-sortable' ) ) . '"' . $aria . '><a href="' . esc_url( self::tab_url( 'pages', $args ) ) . '">' . esc_html( $label ), UI::allowed_html() );
		if ( $is_current ) {
			echo '<span class="cokama-ac-sort" aria-hidden="true">' . ( 'asc' === $order ? '▲' : '▼' ) . '</span>';
		}
		echo '</a></th>';
	}

	/**
	 * "5 minutes ago" or a dash.
	 *
	 * @param int $time Timestamp.
	 * @return string
	 */
	private static function ago( $time ) {
		if ( $time <= 0 ) {
			return '—';
		}
		/* translators: %s: human time difference */
		return sprintf( __( '%s ago', 'cokama-accessibility-checker' ), human_time_diff( $time, time() ) );
	}
}
