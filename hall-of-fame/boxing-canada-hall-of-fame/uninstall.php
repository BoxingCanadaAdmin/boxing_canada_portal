<?php
/**
 * Deleting the plugin keeps the profiles, photos and suggestions. To remove everything, first add
 * define( 'BCHOF_REMOVE_ALL_DATA', true );  to wp-config.php.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
if ( ! defined( 'BCHOF_REMOVE_ALL_DATA' ) || ! BCHOF_REMOVE_ALL_DATA ) {
	return;
}
global $wpdb;
foreach ( array( 'members', 'versions', 'suggestions', 'champions', 'awards' ) as $bchof_t ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bchof_{$bchof_t}" ); // phpcs:ignore
}
foreach ( array( 'bchof_db_version', 'bchof_settings', 'bchof_loaded', 'bchof_champions_loaded', 'bchof_champions_u23', 'bchof_awards_loaded' ) as $bchof_o ) {
	delete_option( $bchof_o );
}
$bchof_up  = wp_upload_dir( null, false );
$bchof_dir = trailingslashit( $bchof_up['basedir'] ) . 'boxing-canada-hall-of-fame/';
foreach ( array_merge( (array) glob( $bchof_dir . '*/*' ), (array) glob( $bchof_dir . '*/.htaccess' ) ) as $bchof_f ) {
	if ( is_file( $bchof_f ) ) {
		wp_delete_file( $bchof_f );
	}
}
