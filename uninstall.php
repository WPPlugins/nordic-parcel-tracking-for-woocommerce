<?php
/**
 * Uninstall: remove the plugin's own options and cached data. Order data (tracking numbers
 * saved on orders) is intentionally kept – it belongs to the shop's order history.
 *
 * @package NordicParcelTracking
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'nordicpt_live_status_enabled', 'nordicpt_postnord_api_key', 'nordicpt_email_ids' ) as $nordicpt_option ) {
	delete_option( $nordicpt_option );
	delete_site_option( $nordicpt_option );
}

// Transients: PostNord status cache (nordicpt_pn_*) and rate-limit counters (nordicpt_rl_*).
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup of our own transients; no API exists for prefix deletion.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_nordicpt_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_nordicpt_' ) . '%',
		$wpdb->esc_like( '_site_transient_nordicpt_' ) . '%',
		$wpdb->esc_like( '_site_transient_timeout_nordicpt_' ) . '%'
	)
);
