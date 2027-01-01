<?php
/**
 * Deleting the plugin removes the GitHub token and the settings, and keeps the imported bouts and what people
 * tagged on them. To remove those too, first add  define( 'BCAR_REMOVE_ALL_DATA', true );  to wp-config.php. The videos are on YouTube and the
 * analyses in the bout-analysis repository: nothing is lost there either way.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
foreach ( array( 'bcar_settings', 'bcar_log', 'bcar_last_import', 'bcar_queue' ) as $bcar_o ) {
	delete_option( $bcar_o );
}
delete_site_option( 'bcar_auto_update_set' );
delete_site_transient( 'bcar_release' );
wp_clear_scheduled_hook( 'bcar_import' );
if ( ! defined( 'BCAR_REMOVE_ALL_DATA' ) || ! BCAR_REMOVE_ALL_DATA ) {
	return;
}
global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bcar_bouts" ); // phpcs:ignore
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bcar_tags" ); // phpcs:ignore
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bcar_ref_tags" ); // phpcs:ignore
delete_option( 'bcar_db_version' );
