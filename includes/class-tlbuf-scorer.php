<?php
/**
 * Behavior scoring. Pure detection: it never blocks anything by itself.
 *
 * @package TlloancyBehavioralUltimateFinisher
 */

defined( 'ABSPATH' ) || exit;

class TLBUF_Scorer {

	/**
	 * Create a signed timestamp token, given to the browser by the REST endpoint.
	 */
	public static function issue_token() {
		$ts = time();
		return $ts . '.' . self::sign( $ts );
	}

	private static function sign( $ts ) {
		return substr( hash_hmac( 'sha256', 'tlbuf|' . (int) $ts, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Return the token timestamp, or false when the token is missing, forged or stale.
	 */
	private static function parse_token( $token ) {
		$parts = explode( '.', $token );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
			return false;
		}
		$ts = (int) $parts[0];
		if ( ! hash_equals( self::sign( $ts ), $parts[1] ) ) {
			return false;
		}
		$age = time() - $ts;
		if ( $age < -60 || $age > DAY_IN_SECONDS ) {
			return false;
		}
		return $ts;
	}

	/**
	 * Count the uses of a token. True once it was used more often than a real visitor would.
	 *
	 * A transient holds only a counter keyed by a hash of the token, nothing else.
	 */
	private static function token_reused( $token ) {
		$key  = 'tlbuf_t_' . substr( md5( $token ), 0, 20 );
		$uses = (int) get_transient( $key ) + 1;
		set_transient( $key, $uses, DAY_IN_SECONDS );

		/**
		 * Filter how many submissions may share one token before it counts as replayed.
		 *
		 * @param int $max Default 5.
		 */
		return $uses > (int) apply_filters( 'tlbuf_replay_max', 5 );
	}

	/**
	 * Parse the counters sent by the tracker, e.g. "m12.k30.t0.s2.f3.u0.w0.h0.e85".
	 * Counters of browser-made events: mouse, keys, touch, scroll, focus. "u" counts events fired by scripts. Flags: webdriver, headless window.
	 * "e" is the elapsed time since page load in tenths of a second.
	 */
	private static function parse_stats( $raw ) {
		if ( ! preg_match( '/^m(\d{1,3})\.k(\d{1,3})\.t(\d{1,3})\.s(\d{1,3})\.f(\d{1,3})\.u(\d{1,3})\.w([01])\.h([01])\.e(\d{1,5})$/', $raw, $m ) ) {
			return null;
		}
		return array(
			'human'     => (int) $m[1] + (int) $m[2] + (int) $m[3] + (int) $m[4] + (int) $m[5],
			'untrusted' => (int) $m[6],
			'webdriver' => (int) $m[7],
			'headless'  => (int) $m[8],
			'elapsed'   => (int) $m[9] / 10,
		);
	}

	/**
	 * Score the current request.
	 *
	 * @param string $context Form label used in the log.
	 * @return array { score: int (0-100), total: int, signals: array<string,int>, flagged: bool }
	 */
	public static function evaluate( $context = 'custom' ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- public forms, heuristic check only.
		$trap  = isset( $_POST['tlbuf_trap'] ) ? sanitize_text_field( wp_unslash( $_POST['tlbuf_trap'] ) ) : '';
		$token = isset( $_POST['tlbuf_token'] ) ? sanitize_text_field( wp_unslash( $_POST['tlbuf_token'] ) ) : '';
		$raw   = isset( $_POST['tlbuf_b'] ) ? sanitize_text_field( wp_unslash( $_POST['tlbuf_b'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$signals = array();

		if ( '' !== $trap ) {
			$signals['honeypot'] = (int) TLBUF_Settings::get( 'w_honeypot' );
		}

		$ts    = self::parse_token( $token );
		$stats = self::parse_stats( $raw );

		if ( false === $ts ) {
			$signals['no_token'] = (int) TLBUF_Settings::get( 'w_no_token' );
		}

		// Server time when the token is valid. Otherwise the browser-reported time: it can be forged, but only to skip this signal.
		$elapsed = false !== $ts ? time() - $ts : ( null !== $stats ? $stats['elapsed'] : null );
		if ( null !== $elapsed && $elapsed < (int) TLBUF_Settings::get( 'min_seconds' ) ) {
			$signals['fast'] = (int) TLBUF_Settings::get( 'w_fast' );
		}

		if ( null === $stats ) {
			// No counters at all: the script did not run, or the form was posted directly. With no token as well, the two scores add up to the default threshold.
			$signals['no_counters'] = (int) TLBUF_Settings::get( 'w_no_counters' );
			// A valid token comes from the tracker, so counters must come with it. No token and no counters: no JavaScript, no interaction score on top.
			if ( false !== $ts ) {
				$signals['no_interaction'] = (int) TLBUF_Settings::get( 'w_no_interaction' );
			}
		} else {
			if ( 0 === $stats['human'] ) {
				$signals['no_interaction'] = (int) TLBUF_Settings::get( 'w_no_interaction' );
			}
			if ( 1 === $stats['webdriver'] ) {
				$signals['webdriver'] = (int) TLBUF_Settings::get( 'w_webdriver' );
			}
			// Password managers fire a few script events per field. Typing simulation fires dozens.
			if ( $stats['untrusted'] >= (int) apply_filters( 'tlbuf_synthetic_min', 10 ) ) {
				$signals['synthetic'] = (int) TLBUF_Settings::get( 'w_synthetic' );
			}
			if ( 1 === $stats['headless'] ) {
				$signals['headless'] = (int) TLBUF_Settings::get( 'w_headless' );
			}
		}

		// A valid token reused many times: a bot that fetched one token and replays it.
		if ( false !== $ts && self::token_reused( $token ) ) {
			$signals['replay'] = (int) TLBUF_Settings::get( 'w_replay' );
		}

		$signals = array_filter( $signals );
		$total   = (int) array_sum( $signals );
		$score   = min( 100, $total );

		/**
		 * Filter the behavior score (0-100) of a submission.
		 *
		 * @param int    $score   Current score.
		 * @param string $context Form label.
		 * @param array  $signals Triggered signals and their weights.
		 */
		$filtered = (int) apply_filters( 'tlbuf_behavior_score', $score, $context, $signals );
		$filtered = max( 0, min( 100, $filtered ) );

		return array(
			'score'    => $filtered,
			// Real sum of the signals, shown in the log. Only differs from the score when it went over 100 and no filter changed it.
			'total'    => $filtered === $score ? $total : $filtered,
			'signals'  => $signals,
			'flagged'  => $filtered >= (int) TLBUF_Settings::get( 'threshold' ),
			'behavior' => null !== $stats ? $raw : '',
		);
	}
}
