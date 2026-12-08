<?php
/**
 * AJAX endpoints for scanning and dismissals.
 *
 * @package Cokama\AccessibilityChecker
 */

namespace Cokama\AccessibilityChecker\Admin;

use Cokama\AccessibilityChecker\Data\Dismissals;
use Cokama\AccessibilityChecker\Data\Store;
use Cokama\AccessibilityChecker\Plugin;
use Cokama\AccessibilityChecker\Scan\PayloadSanitizer;
use Cokama\AccessibilityChecker\Scan\Queue;
use Cokama\AccessibilityChecker\Scan\ScanErrors;
use Cokama\AccessibilityChecker\Scan\UrlCollector;
use Cokama\AccessibilityChecker\Support\Settings;
use Cokama\AccessibilityChecker\Support\Url;

/**
 * Every handler checks the nonce and capability first.
 */
final class Ajax {

	/**
	 * Nonce action shared by all admin AJAX calls.
	 */
	const NONCE = 'cokama_ac_admin';

	/**
	 * Register handlers.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'init', array( $this, 'register_input_settings' ) );
		$actions = array(
			'build_queue',
			'queue_status',
			'cancel_queue',
			'check_url',
			'save_result',
			'dismiss',
			'restore',
		);
		foreach ( $actions as $action ) {
			add_action( 'wp_ajax_cokama_ac_' . $action, array( $this, $action ) );
		}
	}

	/**
	 * Settings API sanitisers for scan URLs and axe JSON payloads.
	 *
	 * @return void
	 */
	public function register_input_settings() {
		register_setting(
			'cokama_ac',
			'cokama_ac_scan_url',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_scan_url_option' ),
				'default'           => '',
				'show_in_rest'      => false,
			)
		);
		register_setting(
			'cokama_ac',
			'cokama_ac_payload',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_payload_option' ),
				'default'           => '',
				'show_in_rest'      => false,
			)
		);
		register_setting(
			'cokama_ac',
			'cokama_ac_target',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_target_option' ),
				'default'           => '',
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Trim and strip controls; Url::for_scan does the real validation.
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_scan_url_option( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = (string) $value;
		$value = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value );
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Pass axe JSON through PayloadSanitizer.
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_payload_option( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$payload = PayloadSanitizer::sanitize( $value );
		return null === $payload ? '' : $value;
	}

	/**
	 * Selector / target text.
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_target_option( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		return PayloadSanitizer::clean_text( $value, 512 );
	}

	/**
	 * Verify nonce and capability or stop.
	 *
	 * @return void
	 */
	private function guard() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( Plugin::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that.', 'cokama-accessibility-checker' ) ), 403 );
		}
	}

	/**
	 * Read a POST string.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function post_string( $key ) {
		check_ajax_referer( self::NONCE, 'nonce' );
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * Read a POST URL without sanitize_text_field (which strips %-encoded characters).
	 *
	 * Returns the raw trimmed string so Url::for_scan() can accept paths and
	 * scheme-less hosts. Do not pass this through esc_url_raw() first.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function post_url( $key ) {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
			return '';
		}
		// Keep %-encoding intact for Url::for_scan(); only strip controls via sanitize_option path.
		return sanitize_option( 'cokama_ac_scan_url', wp_unslash( $_POST[ $key ] ) );
	}

	/**
	 * Build a new full-site queue.
	 *
	 * @return void
	 */
	public function build_queue() {
		check_ajax_referer( self::NONCE, 'nonce' );
		$this->guard();
		$sources = array();
		$raw     = isset( $_POST['sources'] ) && is_array( $_POST['sources'] )
			? array_map( 'sanitize_key', (array) wp_unslash( $_POST['sources'] ) )
			: array();
		foreach ( (array) $raw as $source ) {
			if ( is_string( $source ) ) {
				$sources[] = sanitize_key( $source );
			}
		}
		$sources       = array_values( array_unique( $sources ) );
		$max           = absint( self::post_string( 'max_pages' ) );
		$max           = $max > 0 ? $max : UrlCollector::DEFAULT_MAX;
		$best_practice = '1' === self::post_string( 'best_practice' );

		Settings::save( $best_practice, $max, $sources );

		$items = UrlCollector::collect( $sources, $max );
		if ( empty( $items ) ) {
			wp_send_json_error( array( 'message' => __( 'Nothing to scan. Choose at least one kind of content.', 'cokama-accessibility-checker' ) ) );
		}
		wp_send_json_success( Queue::view( Queue::create( $items, $best_practice ) ) );
	}

	/**
	 * Current queue (for resume).
	 *
	 * @return void
	 */
	public function queue_status() {
		check_ajax_referer( self::NONCE, 'nonce' );
		$this->guard();
		wp_send_json_success( Queue::view( Queue::get() ) );
	}

	/**
	 * Cancel the queue (results already saved are kept).
	 *
	 * @return void
	 */
	public function cancel_queue() {
		check_ajax_referer( self::NONCE, 'nonce' );
		$this->guard();
		Queue::clear();
		wp_send_json_success();
	}

	/**
	 * Validate and describe one URL.
	 *
	 * @return void
	 */
	public function check_url() {
		check_ajax_referer( self::NONCE, 'nonce' );
		$this->guard();
		$url = Url::for_scan( self::post_url( 'url' ) );
		if ( '' === $url ) {
			wp_send_json_error(
				array(
					/* translators: %s: site address */
					'message' => sprintf( __( 'Enter the address of a page on this site (%s).', 'cokama-accessibility-checker' ), home_url( '/' ) ),
					'field'   => 'url',
				)
			);
		}
		wp_send_json_success( UrlCollector::describe( $url ) );
	}

	/**
	 * Save one page's result (or error).
	 *
	 * @return void
	 */
	public function save_result() {
		check_ajax_referer( self::NONCE, 'nonce' );
		$this->guard();
		$url = Url::for_scan( self::post_url( 'url' ) );
		if ( '' === $url ) {
			wp_send_json_error( array( 'message' => __( 'Invalid page address.', 'cokama-accessibility-checker' ) ) );
		}
		$page  = array(
			'url'         => $url,
			'label'       => self::post_string( 'label' ),
			'object_type' => sanitize_key( self::post_string( 'object_type' ) ),
			'object_id'   => absint( self::post_string( 'object_id' ) ),
		);
		$index = (int) self::post_string( 'index' );
		$error = sanitize_key( self::post_string( 'error' ) );

		if ( '' !== $error ) {
			$page_id = Store::save_error( $page, ScanErrors::message( $error ) );
		} else {
			// Raw JSON: validated field by field in PayloadSanitizer, never output unescaped.

			$json    = isset( $_POST['payload'] ) && is_string( $_POST['payload'] )
				? (string) sanitize_option( 'cokama_ac_payload', wp_unslash( $_POST['payload'] ) )
				: '';
			$payload = '' === $json ? null : PayloadSanitizer::sanitize( $json );
			if ( null === $payload ) {
				$page_id = Store::save_error( $page, ScanErrors::message( strlen( $json ) > PayloadSanitizer::MAX_BYTES ? 'too_large' : 'axe_error' ) );
			} else {
				$page_id = Store::save_result( $page, $payload );
			}
		}

		if ( $index >= 0 ) {
			Queue::advance( $index, $url );
		}

		$row = $page_id ? Store::get_page( $page_id ) : null;
		if ( null === $row ) {
			wp_send_json_error( array( 'message' => __( 'The result could not be saved.', 'cokama-accessibility-checker' ) ) );
		}
		wp_send_json_success(
			array(
				'pageId'    => (int) $row['id'],
				'status'    => (string) $row['status'],
				'problems'  => (int) $row['problem_nodes'],
				'rules'     => (int) $row['problems'],
				'review'    => (int) $row['review'],
				'error'     => (string) $row['error_message'],
				'detailUrl' => Screens::page_url( (int) $row['id'] ),
			)
		);
	}

	/**
	 * Dismiss an element (or a whole rule).
	 *
	 * @return void
	 */
	public function dismiss() {
		check_ajax_referer( self::NONCE, 'nonce' );
		$this->guard();
		$rule_id = self::post_string( 'rule_id' );
		$target  = isset( $_POST['target'] ) && is_string( $_POST['target'] )
			? (string) sanitize_option( 'cokama_ac_target', wp_unslash( $_POST['target'] ) )
			: '';
		$scope   = self::post_string( 'scope' );
		$reason  = sanitize_key( self::post_string( 'reason' ) );
		$note    = self::post_string( 'note' );
		$page_id = absint( self::post_string( 'page_id' ) );

		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]{0,99}$/', $rule_id ) || '' === $target || strlen( $target ) > 512 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'cokama-accessibility-checker' ) ) );
		}
		if ( 'all' === $scope ) {
			$page_id = 0;
		} elseif ( 0 === $page_id || null === Store::get_page( $page_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'cokama-accessibility-checker' ) ) );
		}
		$note = function_exists( 'mb_substr' ) ? mb_substr( $note, 0, 490 ) : substr( $note, 0, 490 );

		if ( ! Dismissals::add( $rule_id, $target, $page_id, $reason, $note ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose a reason.', 'cokama-accessibility-checker' ) ) );
		}
		Store::reapply_dismissals( $rule_id, $page_id );
		wp_send_json_success( array( 'message' => __( 'Dismissed.', 'cokama-accessibility-checker' ) ) );
	}

	/**
	 * Restore a dismissed item.
	 *
	 * @return void
	 */
	public function restore() {
		$this->guard();
		$row = Dismissals::remove( absint( self::post_string( 'id' ) ) );
		if ( null === $row ) {
			wp_send_json_error( array( 'message' => __( 'That item was already restored.', 'cokama-accessibility-checker' ) ) );
		}
		Store::reapply_dismissals( (string) $row['rule_id'], (int) $row['page_id'] );
		wp_send_json_success( array( 'message' => __( 'Restored.', 'cokama-accessibility-checker' ) ) );
	}
}
