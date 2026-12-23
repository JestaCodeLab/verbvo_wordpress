<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'verbvo_settings' );
delete_option( 'verbvo_project' );
delete_option( 'verbvo_cache_version' );
delete_option( 'verbvo_changed_at' );

// Saved translations are transients, which WordPress clears by itself when they expire.
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_vb\_%' OR option_name LIKE '\_transient\_timeout\_vb\_%' OR option_name LIKE '\_transient\_verbvo\_notice\_%'" ); // phpcs:ignore WordPress.DB
