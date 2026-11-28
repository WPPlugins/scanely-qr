<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
function scanely_uninstall_site() {
    global $wpdb;
    wp_unschedule_hook( 'scanely_qr_retry_purchase' );
    wp_unschedule_hook( 'scanely_qr_commerce_sync' );
    foreach ( array( 'scanely_order_events', 'scanely_order_sync' ) as $suffix ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall drops hardcoded plugin tables.
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $suffix ) );
    }
    $names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'scanely_qr_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall option cleanup.
    foreach ( $names as $name ) { delete_option( $name ); }
    foreach ( array( '_transient_scanely_qr_', '_transient_timeout_scanely_qr_' ) as $prefix ) {
        $transients = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall transient cleanup.
        foreach ( $transients as $name ) { delete_option( $name ); }
    }
    delete_transient( 'scanely_connect_error' ); delete_transient( 'scanely_connect_success' );
    // Local library only. Published dynamic destinations remain in Scanely.
    do {
        $ids = get_posts( array( 'post_type' => 'scanely_qr', 'post_status' => 'any', 'posts_per_page' => 100, 'fields' => 'ids' ) );
        foreach ( $ids as $id ) { wp_delete_post( $id, true ); }
    } while ( count( $ids ) === 100 );
}
if ( is_multisite() ) {
    foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $scanely_qr_site_id ) { switch_to_blog( $scanely_qr_site_id ); scanely_uninstall_site(); restore_current_blog(); }
} else { scanely_uninstall_site(); }
