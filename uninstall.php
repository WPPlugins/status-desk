<?php
/**
 * Uninstall: remove plugin data only when the administrator opted in.
 *
 * Orders are never deleted or changed. Data of the Pro add-on is left to the
 * add-on's own uninstall routine. On multisite, each site decides for itself
 * (its own "Delete all Status Desk data" setting).
 *
 * @package StatusDesk
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Delete the Status Desk data of the current site, if this site opted in.
$status_desk_uninstall_site = static function () {
	global $wpdb;

	$settings = get_option( 'status_desk_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['delete_on_remove'] ) ) {
		return;
	}

	delete_option( 'status_desk_settings' );
	delete_option( 'status_desk_db_version' );
	delete_option( 'status_desk_usage' );
	delete_transient( 'status_desk_stale_fact' );

	// Settings of the per-status customer emails.
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'woocommerce_sdesk_customer_' ) . '%' ) ) as $option ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time cleanup.
		delete_option( $option );
	}

	// "Customer email sent" marks on orders (legacy and HPOS storage), in chunks. Orders themselves are not changed.
	$tables    = array( $wpdb->postmeta => 'meta_id' );
	$hpos_meta = $wpdb->prefix . 'wc_orders_meta';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $hpos_meta ) ) ) === $hpos_meta ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time cleanup.
		$tables[ $hpos_meta ] = 'id';
	}
	foreach ( $tables as $table => $id_column ) {
		do {
			$ids = array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT %i FROM %i WHERE meta_key = %s LIMIT 5000', $id_column, $table, '_status_desk_emailed' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time cleanup.
			if ( ! empty( $ids ) ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE %i IN ( ' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ' )', array_merge( array( $table, $id_column ), $ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %d placeholder per id.
			}
			$found = count( $ids );
		} while ( 5000 === $found );
	}
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'status_desk_send_status_email_later' );
	}
	wp_cache_flush();

	// User meta is shared by all sites of a network, so it is only removed on single sites.
	if ( ! is_multisite() ) {
		delete_metadata( 'user', 0, 'status_desk_actions_notice_dismissed', '', true );
	}
};

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $status_desk_site_id ) {
		switch_to_blog( $status_desk_site_id );
		$status_desk_uninstall_site();
		restore_current_blog();
	}
} else {
	$status_desk_uninstall_site();
}
