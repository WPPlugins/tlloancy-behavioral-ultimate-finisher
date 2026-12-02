<?php
/**
 * Applies the decision on comments, registration, login and Contact Form 7.
 *
 * @package TlloancyBehavioralUltimateFinisher
 */

defined( 'ABSPATH' ) || exit;

class TLBUF_Guard {

	public static function init() {
		add_filter( 'pre_comment_approved', array( __CLASS__, 'check_comment' ), 20, 2 );
		add_filter( 'registration_errors', array( __CLASS__, 'check_registration' ), 20 );
		add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'check_registration' ), 20 );
		add_filter( 'wp_authenticate_user', array( __CLASS__, 'check_login' ), 20 );
		add_action( 'lostpassword_post', array( __CLASS__, 'check_lostpassword' ), 20 );
		add_filter( 'wpcf7_spam', array( __CLASS__, 'check_cf7' ), 20 );

		// Keep the verdict on accepted comments and new users, to study what got through.
		add_action( 'comment_post', array( __CLASS__, 'save_comment_verdict' ), 10 );
		add_action( 'user_register', array( __CLASS__, 'save_user_verdict' ), 10 );
		add_filter( 'manage_edit-comments_columns', array( __CLASS__, 'comment_column' ) );
		add_action( 'manage_comments_custom_column', array( __CLASS__, 'comment_column_value' ), 10, 2 );
		add_filter( 'manage_users_columns', array( __CLASS__, 'user_column' ) );
		add_filter( 'manage_users_custom_column', array( __CLASS__, 'user_column_value' ), 10, 3 );
	}

	/**
	 * Result of the last decision per form in this request.
	 *
	 * @var array
	 */
	private static $last = array();

	/**
	 * Score once per request and form, apply the mode, log the result.
	 *
	 * @return string pass|observed|spam|blocked
	 */
	public static function decide( $context, array $data = array() ) {
		static $done = array();
		if ( isset( $done[ $context ] ) ) {
			return $done[ $context ];
		}

		/**
		 * Filter whether a form is checked at all. Return false to let a request through unscored,
		 * e.g. a login sent by an app or an AJAX form that cannot carry the tracker.
		 *
		 * @param bool   $check   True by default.
		 * @param string $context Form label: comment, register, login, lostpassword, cf7.
		 */
		if ( ! apply_filters( 'tlbuf_should_check', true, $context ) ) {
			$done[ $context ] = 'pass';
			return 'pass';
		}

		$result = TLBUF_Scorer::evaluate( $context );
		$mode   = TLBUF_Settings::get( 'mode' );

		if ( ! $result['flagged'] ) {
			$decision = 'pass';
		} elseif ( 'observe' === $mode ) {
			$decision = 'observed';
		} elseif ( 'spam' === $mode ) {
			$decision = 'spam';
		} else {
			$decision = 'blocked';
		}

		$content = 'pass' === $decision ? '' : TLBUF_Log::capture_content( $context, $data );
		TLBUF_Log::add( $context, $result['total'], $decision, $result['signals'], $result['behavior'], $content );

		self::$last[ $context ] = array(
			'score'   => $result['total'],
			'signals' => TLBUF_Settings::format_signals( self::signals_string( $result['signals'] ) ),
		);

		$done[ $context ] = $decision;
		return $decision;
	}

	private static function signals_string( array $signals ) {
		$parts = array();
		foreach ( $signals as $id => $weight ) {
			$parts[] = $id . ':' . (int) $weight;
		}
		return implode( ',', $parts );
	}

	public static function save_comment_verdict( $comment_id ) {
		if ( ! isset( self::$last['comment'] ) || ! TLBUF_Settings::get( 'log_enabled' ) ) {
			return;
		}
		update_comment_meta( $comment_id, '_tlbuf_score', (int) self::$last['comment']['score'] );
		update_comment_meta( $comment_id, '_tlbuf_signals', self::$last['comment']['signals'] );
	}

	public static function save_user_verdict( $user_id ) {
		if ( ! isset( self::$last['register'] ) || ! TLBUF_Settings::get( 'log_enabled' ) ) {
			return;
		}
		update_user_meta( $user_id, 'tlbuf_score', (int) self::$last['register']['score'] );
		update_user_meta( $user_id, 'tlbuf_signals', self::$last['register']['signals'] );
	}

	private static function verdict_text( $score, $signals ) {
		if ( '' === (string) $score ) {
			return '';
		}
		/* translators: 1: score, 2: list of signals. */
		return '' === $signals ? sprintf( __( 'Score %d', 'tlloancy-behavioral-ultimate-finisher' ), (int) $score ) : sprintf( __( 'Score %1$d: %2$s', 'tlloancy-behavioral-ultimate-finisher' ), (int) $score, $signals );
	}

	public static function comment_column( $columns ) {
		$columns['tlbuf'] = __( 'Behavior', 'tlloancy-behavioral-ultimate-finisher' );
		return $columns;
	}

	public static function comment_column_value( $column, $comment_id ) {
		if ( 'tlbuf' === $column ) {
			echo esc_html( self::verdict_text( get_comment_meta( $comment_id, '_tlbuf_score', true ), (string) get_comment_meta( $comment_id, '_tlbuf_signals', true ) ) );
		}
	}

	public static function user_column( $columns ) {
		$columns['tlbuf'] = __( 'Behavior', 'tlloancy-behavioral-ultimate-finisher' );
		return $columns;
	}

	public static function user_column_value( $value, $column, $user_id ) {
		if ( 'tlbuf' !== $column ) {
			return $value;
		}
		return esc_html( self::verdict_text( get_user_meta( $user_id, 'tlbuf_score', true ), (string) get_user_meta( $user_id, 'tlbuf_signals', true ) ) );
	}

	private static function rejected( $decision ) {
		return in_array( $decision, array( 'spam', 'blocked' ), true );
	}

	private static function message() {
		return __( 'Your submission looks automated and was not accepted. Please reload the page and try again.', 'tlloancy-behavioral-ultimate-finisher' );
	}

	public static function check_comment( $approved, $commentdata ) {
		if ( ! TLBUF_Settings::get( 'ctx_comments' ) || is_wp_error( $approved ) || in_array( $approved, array( 'spam', 'trash' ), true ) ) {
			return $approved;
		}
		$type = isset( $commentdata['comment_type'] ) ? $commentdata['comment_type'] : '';
		if ( ! in_array( $type, array( '', 'comment', 'review' ), true ) || current_user_can( 'moderate_comments' ) ) {
			return $approved;
		}

		$decision = self::decide( 'comment', (array) $commentdata );
		if ( 'spam' === $decision ) {
			return 'spam';
		}
		if ( 'blocked' === $decision ) {
			return new WP_Error( 'tlbuf_blocked', self::message(), 403 );
		}
		return $approved;
	}

	public static function check_registration( $errors ) {
		if ( ! TLBUF_Settings::get( 'ctx_register' ) || ! $errors instanceof WP_Error ) {
			return $errors;
		}
		if ( self::rejected( self::decide( 'register' ) ) ) {
			$errors->add( 'tlbuf_blocked', self::message() );
		}
		return $errors;
	}

	public static function check_login( $user ) {
		if ( is_wp_error( $user ) || ! TLBUF_Settings::get( 'ctx_login' ) ) {
			return $user;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $method || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $user;
		}
		if ( self::rejected( self::decide( 'login' ) ) ) {
			return new WP_Error( 'tlbuf_blocked', self::message() );
		}
		return $user;
	}

	public static function check_lostpassword( $errors ) {
		if ( ! TLBUF_Settings::get( 'ctx_lostpassword' ) || ! $errors instanceof WP_Error ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $method || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( self::rejected( self::decide( 'lostpassword' ) ) ) {
			$errors->add( 'tlbuf_blocked', self::message() );
		}
	}

	public static function check_cf7( $spam ) {
		if ( $spam || ! TLBUF_Settings::get( 'ctx_cf7' ) ) {
			return $spam;
		}
		return self::rejected( self::decide( 'cf7' ) ) ? true : $spam;
	}
}
