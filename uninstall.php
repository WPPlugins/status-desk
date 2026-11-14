<?php
/**
 * Removes plugin data on uninstall when the site opted in.
 *
 * @package StatusDesk
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

defined( 'STATUS_DESK_OPTION' ) || define( 'STATUS_DESK_OPTION', 'status_desk_settings' );
require_once __DIR__ . '/includes/class-icons.php';
require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-pause.php';

// Data of the current site.
$status_desk_uninstall_site = static function () {
	global $wpdb;

	// Orders still in a Status Desk status move to a standard status, so they stay visible (normally done when the plugin was turned off).
	\StatusDesk\Settings::flush_cache();
	\StatusDesk\Pause::pause();

	$settings = get_option( 'status_desk_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['delete_on_remove'] ) ) {
		return;
	}

	// Data of early Status Desk versions that Pro also uses: removed only when Pro is not installed and never ran.
	$pro_keep = file_exists( dirname( __DIR__ ) . '/status-desk-pro/status-desk-pro.php' ) || false !== get_option( 'status_desk_pro_version', false ) || false !== get_option( 'status_desk_pro_state', false );

	delete_option( 'status_desk_settings' );
	delete_option( 'status_desk_db_version' );
	delete_option( 'status_desk_usage' );
	delete_option( 'status_desk_since' );
	delete_option( \StatusDesk\Pause::FLAG );
	delete_option( \StatusDesk\Pause::NOTICE );
	delete_option( \StatusDesk\Pause::LOCK );
	delete_transient( 'status_desk_stale_fact' );
	if ( ! $pro_keep ) {
		delete_option( 'status_desk_pro_settings' );
	}

	// Settings of the per-status customer emails.
	$prefix = 'woocommerce_sdesk_customer_';
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) ) as $option ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time cleanup.
		if ( 0 === strpos( (string) $option, $prefix ) ) {
			delete_option( $option );
		}
	}

	// Order meta in post and HPOS tables, in chunks.
	$keys = array( '_status_desk_emailed', \StatusDesk\Pause::FROM, \StatusDesk\Pause::TO );
	if ( ! $pro_keep ) {
		$keys[] = '_status_desk_history';
	}
	$tables    = array( $wpdb->postmeta => 'meta_id' );
	$hpos_meta = $wpdb->prefix . 'wc_orders_meta';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $hpos_meta ) ) ) === $hpos_meta ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time cleanup.
		$tables[ $hpos_meta ] = 'id';
	}
	foreach ( $tables as $table => $id_column ) {
		foreach ( $keys as $key ) {
			do {
				$ids = array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT %i FROM %i WHERE meta_key = %s LIMIT 5000', $id_column, $table, $key ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time cleanup.
				if ( ! empty( $ids ) ) {
					$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE %i IN ( ' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ' )', array_merge( array( $table, $id_column ), $ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %d placeholder per id.
				}
				$found = count( $ids );
			} while ( 5000 === $found );
		}
	}
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'status_desk_send_status_email_later' );
	}
	wp_cache_delete( 'alloptions', 'options' );
	if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
		wp_cache_flush_group( 'post_meta' );
		wp_cache_flush_group( 'orders' );
	}

	// User meta is removed on single sites only.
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
		\StatusDesk\Settings::flush_cache();
		$status_desk_uninstall_site();
		restore_current_blog();
	}
} else {
	$status_desk_uninstall_site();
}
