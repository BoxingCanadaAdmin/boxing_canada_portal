<?php
/**
 * Deleting the plugin keeps the forms and answers. To remove everything, first add
 * define( 'BCFB_REMOVE_ALL_DATA', true );  to wp-config.php.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
wp_clear_scheduled_hook( 'bcfb_hourly' );
if ( ! defined( 'BCFB_REMOVE_ALL_DATA' ) || ! BCFB_REMOVE_ALL_DATA ) {
	return;
}
global $wpdb;
foreach ( array( 'forms', 'versions', 'subjects', 'invites', 'responses', 'graphs' ) as $bcfb_t ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bcfb_{$bcfb_t}" ); // phpcs:ignore
}
delete_option( 'bcfb_db_version' );
delete_option( 'bcfb_started' );
delete_option( 'bcfb_competitions' );
