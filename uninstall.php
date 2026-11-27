<?php
/** Remove everything the watchdog stored. It never changes WooCommerce's own webhooks. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

function dwiw_uninstall_site(): void {
	global $wpdb;
	foreach ( array( 'dwiw_settings', 'dwiw_state', 'dwiw_notices', 'dwiw_installed_at', 'dwiw_schema' ) as $option ) {
		delete_option( $option );
	}
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'dwiw_check', array(), 'dwiw' );
	}
	foreach ( array( '_transient_dwiw_', '_transient_timeout_dwiw_' ) as $prefix ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall removes ephemeral plugin state; do not cache deletions.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( $prefix ) . '%' ) );
	}
}

if ( is_multisite() ) {
	$dwiw_offset = 0;
	do {
		$dwiw_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $dwiw_offset,
			)
		);
		foreach ( $dwiw_ids as $dwiw_site_id ) {
			switch_to_blog( $dwiw_site_id );
			dwiw_uninstall_site();
			restore_current_blog();
		}
		$dwiw_offset += count( $dwiw_ids );
	} while ( 100 === count( $dwiw_ids ) );
} else {
	dwiw_uninstall_site();
}
