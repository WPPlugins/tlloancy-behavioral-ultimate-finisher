<?php
/**
 * Score log stored in a small custom table. No IP address, no personal data.
 *
 * @package TlloancyBehavioralUltimateFinisher
 */

defined( 'ABSPATH' ) || exit;

class TLBUF_Log {

	const MAX_ROWS = 5000;

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'tlbuf_log';
	}

	public static function init() {
		add_action( 'tlbuf_purge_log', array( __CLASS__, 'purge' ) );
		add_action( 'admin_init', array( __CLASS__, 'maintain' ) );
	}

	public static function activate() {
		self::install();
		self::schedule();
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'tlbuf_purge_log' );
	}

	public static function maintain() {
		if ( get_option( 'tlbuf_db_version' ) !== TLBUF_DB_VERSION ) {
			self::install();
		}
		self::schedule();
	}

	private static function schedule() {
		if ( ! wp_next_scheduled( 'tlbuf_purge_log' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'tlbuf_purge_log' );
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			context varchar(20) NOT NULL,
			score smallint(5) unsigned NOT NULL DEFAULT 0,
			decision varchar(10) NOT NULL,
			signals varchar(255) NOT NULL DEFAULT '',
			behavior varchar(80) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created_at (created_at)
		) {$charset};"
		);

		update_option( 'tlbuf_db_version', TLBUF_DB_VERSION );
	}

	public static function add( $context, $score, $decision, array $signals, $behavior = '' ) {
		if ( ! TLBUF_Settings::get( 'log_enabled' ) ) {
			return;
		}
		global $wpdb;

		$parts = array();
		foreach ( $signals as $id => $weight ) {
			$parts[] = $id . ':' . (int) $weight;
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			self::table(),
			array(
				'created_at' => current_time( 'mysql', true ),
				'context'    => substr( sanitize_key( $context ), 0, 20 ),
				'score'      => (int) $score,
				'decision'   => $decision,
				'signals'    => substr( implode( ',', $parts ), 0, 255 ),
				'behavior'   => substr( $behavior, 0, 80 ),
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s' )
		);
	}

	public static function purge() {
		global $wpdb;
		$table  = self::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( (int) TLBUF_Settings::get( 'log_days' ) * DAY_IN_SECONDS ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $table, $cutoff ) );

		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		if ( $count > self::MAX_ROWS ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i ORDER BY id ASC LIMIT %d', $table, $count - self::MAX_ROWS ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	public static function recent( $limit = 50 ) {
		global $wpdb;
		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', $table, (int) $limit ) );
	}

	public static function stats( $days = 30 ) {
		global $wpdb;
		$table  = self::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( (int) $days * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT decision, COUNT(*) AS total FROM %i WHERE created_at >= %s GROUP BY decision', $table, $cutoff ) );

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row->decision ] = (int) $row->total;
		}
		return $out;
	}

	public static function clear() {
		global $wpdb;
		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $table ) );
	}
}
