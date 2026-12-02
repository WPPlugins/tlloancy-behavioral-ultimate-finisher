<?php
/**
 * Remove all plugin data on uninstall.
 *
 * @package TlloancyBehavioralUltimateFinisher
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove what the plugin stored for the current site.
 */
function tlbuf_uninstall_site() {
	global $wpdb;

	delete_option( 'tlbuf_options' );
	delete_option( 'tlbuf_db_version' );
	wp_clear_scheduled_hook( 'tlbuf_purge_log' );

	$tlbuf_table = $wpdb->prefix . 'tlbuf_log';
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $tlbuf_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

	// Verdict kept on comments.
	$wpdb->query( "DELETE FROM {$wpdb->commentmeta} WHERE meta_key IN ( '_tlbuf_score', '_tlbuf_signals' )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	// Token counters and log-rate counters (stored as options when there is no object cache).
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_tlbuf\\_%' OR option_name LIKE '\\_transient\\_timeout\\_tlbuf\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $tlbuf_site_id ) {
		switch_to_blog( $tlbuf_site_id );
		tlbuf_uninstall_site();
		restore_current_blog();
	}
} else {
	tlbuf_uninstall_site();
}

// User meta is shared across a network: remove the verdict kept on users once.
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key IN ( 'tlbuf_score', 'tlbuf_signals' )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
