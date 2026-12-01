<?php
/**
 * Runs when the plugin is deleted from the Plugins screen. Uses plain WordPress functions only:
 * the Composer autoloader may already be gone.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Read the choice before the settings option is removed.
$agc_settings = get_option( 'agc_settings', [] );
$agc_drop_log = is_array( $agc_settings ) && ! empty( $agc_settings['delete_data_on_uninstall'] );

wp_clear_scheduled_hook( 'agc_purge_log' );

foreach ( [ 'agc_settings', 'agc_style', 'agc_db_version', 'agc_agency_claims' ] as $agc_option ) {
	delete_option( $agc_option );
}

// Transients (and their timeouts) kept in the options table, e.g. the scan token.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_agc_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_agc_' ) . '%'
	)
);

// The consent log is proof of consent, so it stays unless the site owner chose to delete it.
if ( $agc_drop_log ) {
	$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . 'agc_consent_log' ) . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name built from the trusted prefix.
}
