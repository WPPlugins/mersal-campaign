<?php
/**
 * Uninstall cleanup for Mersal Campaign.
 *
 * @package Mersal_Campaign
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Drop custom tables.
$mcamp_campaigns = $wpdb->prefix . 'mcamp_campaigns';
$mcamp_queue     = $wpdb->prefix . 'mcamp_queue';
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $mcamp_queue ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $mcamp_campaigns ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables.

// Remove options.
$mcamp_options = array(
	'mcamp_settings',
	'mcamp_settings_rev',
	'mcamp_stats',
	'mcamp_log',
	'mcamp_activated_at',
	'mcamp_light_default_applied',
	'mcamp_db_version',
	'mcamp_sso_token',
	'mcamp_api_key',
	'mcamp_mersal_user',
	'mcamp_site_url',
	'mcamp_gateways',
	'mcamp_sso_unlinked',
	'mcamp_connect_last_error',
	'mcamp_connect_error_code',
	'mcamp_gateways_synced_at',
	'mcamp_notifications',
	'mcamp_legacy_import_done',
);
foreach ( $mcamp_options as $mcamp_option ) {
	delete_option( $mcamp_option );
}

// Remove all transients.
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- no API deletes transients by prefix.
	$wpdb->prepare(
		'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
		$wpdb->options,
		$wpdb->esc_like( '_transient_mcamp_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_mcamp_' ) . '%'
	)
);

// Remove user meta.
delete_metadata( 'user', 0, 'mcamp_notif_seen', '', true );

// Clear the recurring sender.
wp_clear_scheduled_hook( 'mcamp_cron_send' );
wp_clear_scheduled_hook( 'mcamp_gateway_sync' );
