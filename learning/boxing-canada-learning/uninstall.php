<?php
/**
 * Deleting the plugin keeps the courses, slides and people's results: they may be needed for coach and official
 * qualifications. To remove everything, first add  define( 'BCL_REMOVE_ALL_DATA', true );  to wp-config.php.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
if ( ! defined( 'BCL_REMOVE_ALL_DATA' ) || ! BCL_REMOVE_ALL_DATA ) {
	return;
}
global $wpdb;
foreach ( array( 'courses', 'versions', 'enrolments', 'attempts', 'sessions', 'attendance', 'answers' ) as $bcl_t ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bcl_{$bcl_t}" ); // phpcs:ignore
}
delete_option( 'bcl_db_version' );
delete_option( 'bcl_settings' );
