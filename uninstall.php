<?php
/**
 * Removes the settings and the consent log when the plugin is deleted.
 *
 * @package IsuDev\Consent
 */

declare( strict_types = 1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'isudev_consent_log' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
delete_option( 'isudev_consent' );
delete_option( 'isudev_consent_db' );
delete_option( 'external_updates-isudev-consent' ); // Update checker state.
wp_clear_scheduled_hook( 'isudev_consent_prune' );
