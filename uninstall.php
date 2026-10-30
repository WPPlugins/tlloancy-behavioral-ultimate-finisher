<?php
/**
 * Remove all plugin data on uninstall.
 *
 * @package TlloancyBehavioralUltimateFinisher
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

delete_option( 'tlbuf_options' );
delete_option( 'tlbuf_db_version' );
wp_clear_scheduled_hook( 'tlbuf_purge_log' );

$tlbuf_table = $wpdb->prefix . 'tlbuf_log';
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $tlbuf_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
