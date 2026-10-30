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
		add_filter( 'wpcf7_spam', array( __CLASS__, 'check_cf7' ), 20 );
	}

	/**
	 * Score once per request and form, apply the mode, log the result.
	 *
	 * @return string pass|observed|spam|blocked
	 */
	public static function decide( $context ) {
		static $done = array();
		if ( isset( $done[ $context ] ) ) {
			return $done[ $context ];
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

		TLBUF_Log::add( $context, $result['score'], $decision, $result['signals'], $result['behavior'] );

		$done[ $context ] = $decision;
		return $decision;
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

		$decision = self::decide( 'comment' );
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

	public static function check_cf7( $spam ) {
		if ( $spam || ! TLBUF_Settings::get( 'ctx_cf7' ) ) {
			return $spam;
		}
		return self::rejected( self::decide( 'cf7' ) ) ? true : $spam;
	}
}
