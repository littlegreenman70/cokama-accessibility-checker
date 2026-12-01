<?php
/**
 * Uninstall cleanup for Cokama Accessibility Checker.
 *
 * Removes the plugin's tables, options and transients (on every site of a multisite network).
 *
 * @package Cokama\AccessibilityChecker
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove everything this plugin created on the current site.
 *
 * @return void
 */
function cokama_ac_uninstall_site() {
	global $wpdb;

	foreach ( array( 'cokama_ac_pages', 'cokama_ac_issues', 'cokama_ac_dismissals' ) as $cokama_ac_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $cokama_ac_table ) );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$cokama_ac_options = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'cokama_ac_' ) . '%',
			$wpdb->esc_like( '_transient_cokama_ac_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_cokama_ac_' ) . '%'
		)
	);
	foreach ( (array) $cokama_ac_options as $cokama_ac_option ) {
		if ( 0 === strpos( $cokama_ac_option, '_transient_timeout_' ) ) {
			delete_transient( substr( $cokama_ac_option, strlen( '_transient_timeout_' ) ) );
		} elseif ( 0 === strpos( $cokama_ac_option, '_transient_' ) ) {
			delete_transient( substr( $cokama_ac_option, strlen( '_transient_' ) ) );
		} else {
			delete_option( $cokama_ac_option );
		}
	}
}

if ( is_multisite() ) {
	$cokama_ac_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $cokama_ac_site_ids as $cokama_ac_site_id ) {
		switch_to_blog( (int) $cokama_ac_site_id );
		cokama_ac_uninstall_site();
		restore_current_blog();
	}
} else {
	cokama_ac_uninstall_site();
}
