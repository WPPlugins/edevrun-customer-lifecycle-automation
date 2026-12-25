<?php
/**
 * Removes plugin data on uninstall, only when the merchant ticked "Delete all Lifecycle Automation data".
 * Orders, products and coupons are never touched.
 *
 * @package Fltd
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$fltd_settings = get_option( 'fltd_settings', array() );

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'edevrun-customer-lifecycle-automation' );
}

if ( is_array( $fltd_settings ) && ! empty( $fltd_settings['delete_data'] ) ) {
	global $wpdb;
	foreach ( array( 'workflows', 'runs', 'logs', 'contacts', 'carts', 'deliveries' ) as $fltd_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables on uninstall.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'fltd_' . $fltd_table ) );
	}
	foreach ( array( 'fltd_settings', 'fltd_secret', 'fltd_webhook_secret', 'fltd_db_version', 'fltd_review_ask' ) as $fltd_option ) {
		delete_option( $fltd_option );
	}
	delete_metadata( 'user', 0, 'fltd_more_dismissed', '', true );
}
