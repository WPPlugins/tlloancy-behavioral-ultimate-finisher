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
		add_filter( 'site_status_tests', array( __CLASS__, 'add_health_test' ) );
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
			content text,
			PRIMARY KEY  (id),
			KEY created_at (created_at)
		) {$charset};"
		);

		update_option( 'tlbuf_db_version', TLBUF_DB_VERSION );
	}

	public static function add( $context, $score, $decision, array $signals, $behavior = '', $content = '' ) {
		if ( ! TLBUF_Settings::get( 'log_enabled' ) ) {
			return;
		}
		global $wpdb;

		// A bot flood must not grow the table without limit between two purges: cap the rows written per hour.
		$bucket = 'tlbuf_lr_' . gmdate( 'YmdH' );
		$count  = (int) get_transient( $bucket );
		/**
		 * Filter how many log rows may be written per hour (decisions are applied either way).
		 *
		 * @param int $max Default 600.
		 */
		if ( $count >= (int) apply_filters( 'tlbuf_log_rate_max', 600 ) ) {
			return;
		}
		set_transient( $bucket, $count + 1, 2 * HOUR_IN_SECONDS );

		$parts = array();
		foreach ( $signals as $id => $weight ) {
			$parts[] = $id . ':' . (int) $weight;
		}

		// The table may not exist yet on a site of a network (created on the first admin visit): never print a DB error on the public site.
		$suppress = $wpdb->suppress_errors( true );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			self::table(),
			array(
				'created_at' => current_time( 'mysql', true ),
				'context'    => substr( sanitize_key( $context ), 0, 20 ),
				'score'      => (int) $score,
				'decision'   => $decision,
				'signals'    => substr( implode( ',', $parts ), 0, 255 ),
				'behavior'   => substr( $behavior, 0, 80 ),
				'content'    => (string) $content,
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
		$wpdb->suppress_errors( $suppress );
	}

	/**
	 * Short readable text of a submission, for the optional content log.
	 *
	 * Only comments and Contact Form 7. Never login, lost password or registration. Never a field that looks like a password, a card or a token. The e-mail address and IP are not kept.
	 *
	 * @param string $context Form label.
	 * @param array  $data    Comment data (comment) or ignored (cf7, read from the submission).
	 * @return string
	 */
	public static function capture_content( $context, array $data = array() ) {
		if ( ! TLBUF_Settings::get( 'log_content' ) ) {
			return '';
		}

		$fields = array();
		if ( 'comment' === $context ) {
			foreach ( array( 'comment_author', 'comment_author_url', 'comment_content' ) as $key ) {
				if ( ! empty( $data[ $key ] ) ) {
					$fields[ $key ] = $data[ $key ];
				}
			}
		} elseif ( 'cf7' === $context && class_exists( 'WPCF7_Submission' ) ) {
			$submission = WPCF7_Submission::get_instance();
			$posted     = $submission ? $submission->get_posted_data() : array();
			foreach ( (array) $posted as $key => $value ) {
				if ( 0 === strpos( $key, '_' ) || 0 === strpos( $key, 'tlbuf_' ) || preg_match( '/pass|pwd|card|cvv|cvc|iban|token|nonce|secret|e-?mail/i', $key ) ) {
					continue;
				}
				$fields[ $key ] = is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value;
			}
		} else {
			return '';
		}

		$out = array();
		foreach ( $fields as $key => $value ) {
			$value = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $value ) ) );
			if ( '' !== $value ) {
				$out[] = sanitize_key( $key ) . ': ' . mb_substr( $value, 0, 200 );
			}
		}
		return mb_substr( implode( ' | ', $out ), 0, 800 );
	}

	public static function add_health_test( $tests ) {
		$tests['direct']['tlbuf_token'] = array(
			'label' => __( 'Behavioral Ultimate Finisher token', 'tlloancy-behavioral-ultimate-finisher' ),
			'test'  => array( __CLASS__, 'health_test' ),
		);
		return $tests;
	}

	/**
	 * Site Health: does the token endpoint answer, and do recent submissions come with a token?
	 */
	public static function health_test() {
		global $wpdb;

		$result = array(
			'label'       => __( 'Behavioral Ultimate Finisher receives tokens from visitors', 'tlloancy-behavioral-ultimate-finisher' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Security', 'tlloancy-behavioral-ultimate-finisher' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'The token request works and recent submissions arrive with a token.', 'tlloancy-behavioral-ultimate-finisher' ) . '</p>',
			'actions'     => '',
			'test'        => 'tlbuf_token',
		);

		$response = rest_do_request( new WP_REST_Request( 'GET', '/tlbuf/v1/token' ) );
		if ( $response->is_error() ) {
			$result['status']      = 'critical';
			$result['label']       = __( 'Behavioral Ultimate Finisher cannot give out tokens', 'tlloancy-behavioral-ultimate-finisher' );
			$result['description'] = '<p>' . esc_html__( 'The REST route /wp-json/tlbuf/v1/token fails. Without a token every submission gets a higher score. Check that a security plugin or a firewall rule does not block the REST API for visitors.', 'tlloancy-behavioral-ultimate-finisher' ) . '</p>';
			return $result;
		}

		$table  = self::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( 7 * DAY_IN_SECONDS ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s', $table, $cutoff ) );
		$no_token = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s AND signals LIKE %s', $table, $cutoff, '%no\\_token:%' ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( $total >= 20 && $no_token / $total > 0.5 ) {
			$result['status']      = 'recommended';
			$result['label']       = __( 'Most recent submissions have no token', 'tlloancy-behavioral-ultimate-finisher' );
			$result['description'] = '<p>' . esc_html__( 'More than half of the submissions of the last 7 days arrived without a valid token. That is normal on a site flooded by bots, but it can also mean a cache or optimization plugin removes the tracker script or the hidden fields. Check the log.', 'tlloancy-behavioral-ultimate-finisher' ) . '</p>';
		}
		return $result;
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
