<?php
/**
 * Front end: tracker script, token endpoint and hidden fields.
 *
 * @package TlloancyBehavioralUltimateFinisher
 */

defined( 'ABSPATH' ) || exit;

class TLBUF_Frontend {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'enqueue' ) );

		add_action( 'comment_form_after_fields', array( __CLASS__, 'comment_fields' ) );
		add_action( 'comment_form_logged_in_after', array( __CLASS__, 'comment_fields' ) );
		add_action( 'register_form', array( __CLASS__, 'register_fields' ) );
		add_action( 'woocommerce_register_form', array( __CLASS__, 'register_fields' ) );
		add_action( 'login_form', array( __CLASS__, 'login_fields' ) );
		add_action( 'woocommerce_login_form', array( __CLASS__, 'login_fields' ) );
		add_action( 'lostpassword_form', array( __CLASS__, 'lostpassword_fields' ) );
		add_action( 'woocommerce_lostpassword_form', array( __CLASS__, 'lostpassword_fields' ) );
		add_filter( 'wpcf7_form_elements', array( __CLASS__, 'cf7_elements' ) );
	}

	public static function register_route() {
		register_rest_route(
			'tlbuf/v1',
			'/token',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_token' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function rest_token() {
		$response = new WP_REST_Response( array( 't' => TLBUF_Scorer::issue_token() ) );
		$response->header( 'Cache-Control', 'no-store, max-age=0' );
		return $response;
	}

	public static function enqueue() {
		$active = TLBUF_Settings::get( 'ctx_comments' ) || TLBUF_Settings::get( 'ctx_register' ) || TLBUF_Settings::get( 'ctx_login' ) || TLBUF_Settings::get( 'ctx_lostpassword' ) || TLBUF_Settings::get( 'ctx_cf7' );

		/**
		 * Filter whether the tracker script is loaded on the current page.
		 *
		 * @param bool $active True when at least one protected form is enabled.
		 */
		if ( ! apply_filters( 'tlbuf_enqueue_script', $active ) ) {
			return;
		}

		wp_register_script(
			'tlbuf-tracker',
			TLBUF_URL . 'assets/js/tlbuf-tracker.js',
			array(),
			TLBUF_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			'tlbuf-tracker',
			'window.tlbufConfig = ' . wp_json_encode( array( 'endpoint' => esc_url_raw( rest_url( 'tlbuf/v1/token' ) ) ) ) . ';',
			'before'
		);
		wp_enqueue_script( 'tlbuf-tracker' );
	}

	private static function fields() {
		echo '<div class="tlbuf-fields" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;" aria-hidden="true">';
		echo '<label>' . esc_html__( 'Leave this field empty', 'tlloancy-behavioral-ultimate-finisher' ) . '<input type="text" name="tlbuf_trap" value="" tabindex="-1" autocomplete="off" /></label>';
		echo '<input type="hidden" name="tlbuf_token" value="" /><input type="hidden" name="tlbuf_b" value="" />';
		echo '</div>';
	}

	public static function comment_fields() {
		if ( TLBUF_Settings::get( 'ctx_comments' ) ) {
			self::fields();
		}
	}

	public static function register_fields() {
		if ( TLBUF_Settings::get( 'ctx_register' ) ) {
			self::fields();
		}
	}

	public static function login_fields() {
		if ( TLBUF_Settings::get( 'ctx_login' ) ) {
			self::fields();
		}
	}

	public static function lostpassword_fields() {
		if ( TLBUF_Settings::get( 'ctx_lostpassword' ) ) {
			self::fields();
		}
	}

	public static function cf7_elements( $html ) {
		if ( ! TLBUF_Settings::get( 'ctx_cf7' ) ) {
			return $html;
		}
		ob_start();
		self::fields();
		return $html . ob_get_clean();
	}
}
