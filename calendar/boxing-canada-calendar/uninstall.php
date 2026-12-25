<?php
/** Deleting the plugin keeps the events (its table), so reinstalling finds them again. Only caches are removed. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'bccal_ring' );
delete_option( 'bccal_importing' );
delete_site_transient( 'bccal_release' );
