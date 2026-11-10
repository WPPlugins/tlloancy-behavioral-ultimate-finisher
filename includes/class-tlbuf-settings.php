<?php
/**
 * Settings storage and admin page.
 *
 * @package TlloancyBehavioralUltimateFinisher
 */

defined( 'ABSPATH' ) || exit;

class TLBUF_Settings {

	const OPTION = 'tlbuf_options';
	const PAGE   = 'tlloancy-behavioral-ultimate-finisher';

	/**
	 * Cached options.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Hook suffix of the settings page, set when the menu is registered.
	 *
	 * @var string
	 */
	private static $hook = '';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy' ) );
		add_action( 'admin_post_tlbuf_clear_log', array( __CLASS__, 'handle_clear_log' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'reset_cache' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TLBUF_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function defaults() {
		return array(
			'mode'             => 'block',
			'threshold'        => 70,
			'min_seconds'      => 3,
			'w_honeypot'       => 100,
			'w_no_token'       => 50,
			'w_no_counters'    => 20,
			'w_fast'           => 60,
			'w_no_interaction' => 40,
			'w_webdriver'      => 30,
			'w_headless'       => 30,
			'w_synthetic'      => 40,
			'w_replay'         => 30,
			'ctx_comments'     => 1,
			'ctx_register'     => 1,
			'ctx_login'        => 1,
			'ctx_lostpassword' => 1,
			'ctx_cf7'          => 1,
			'log_enabled'      => 1,
			'log_content'      => 0,
			'log_days'         => 30,
		);
	}

	public static function get( $key ) {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			$saved       = is_array( $saved ) ? $saved : array();
			self::$cache = wp_parse_args( $saved, self::defaults() );
			// Sites that already saved their settings keep today's behavior: the lost password form is protected only on new installs.
			if ( ! empty( $saved ) && ! isset( $saved['ctx_lostpassword'] ) ) {
				self::$cache['ctx_lostpassword'] = 0;
			}
		}
		return isset( self::$cache[ $key ] ) ? self::$cache[ $key ] : null;
	}

	public static function reset_cache() {
		self::$cache = null;
	}

	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$out      = array();

		$modes       = array( 'observe', 'spam', 'block' );
		$out['mode'] = ( isset( $input['mode'] ) && in_array( $input['mode'], $modes, true ) ) ? $input['mode'] : $defaults['mode'];

		$ranges = array(
			'threshold'        => array( 1, 100 ),
			'min_seconds'      => array( 1, 60 ),
			'w_honeypot'       => array( 0, 100 ),
			'w_no_token'       => array( 0, 100 ),
			'w_no_counters'    => array( 0, 100 ),
			'w_fast'           => array( 0, 100 ),
			'w_no_interaction' => array( 0, 100 ),
			'w_webdriver'      => array( 0, 100 ),
			'w_headless'       => array( 0, 100 ),
			'w_synthetic'      => array( 0, 100 ),
			'w_replay'         => array( 0, 100 ),
			'log_days'         => array( 1, 365 ),
		);
		foreach ( $ranges as $key => $range ) {
			$value       = isset( $input[ $key ] ) ? absint( $input[ $key ] ) : $defaults[ $key ];
			$out[ $key ] = max( $range[0], min( $range[1], $value ) );
		}

		foreach ( array( 'ctx_comments', 'ctx_register', 'ctx_login', 'ctx_lostpassword', 'ctx_cf7', 'log_enabled', 'log_content' ) as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		return $out;
	}

	public static function register() {
		register_setting(
			'tlbuf_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	public static function add_menu() {
		self::$hook = add_options_page(
			__( 'tlloancy Behavioral Ultimate Finisher', 'tlloancy-behavioral-ultimate-finisher' ),
			__( 'Behavioral Ultimate Finisher', 'tlloancy-behavioral-ultimate-finisher' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Radar chart on the settings page: styles, script and translated strings.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_admin( $hook ) {
		if ( '' === self::$hook || self::$hook !== $hook ) {
			return;
		}

		wp_enqueue_style( 'tlbuf-admin', TLBUF_URL . 'assets/css/tlbuf-admin.css', array(), TLBUF_VERSION );
		wp_enqueue_script( 'tlbuf-admin', TLBUF_URL . 'assets/js/tlbuf-admin.js', array(), TLBUF_VERSION, true );

		$signals = array();
		foreach ( self::signal_labels() as $key => $label ) {
			$signals[] = array(
				'key'   => $key,
				'label' => $label,
			);
		}

		wp_localize_script(
			'tlbuf-admin',
			'tlbufRadar',
			array(
				'option'  => self::OPTION,
				'signals' => $signals,
				'i18n'    => array(
					'title'      => __( 'Signal weights', 'tlloancy-behavioral-ultimate-finisher' ),
					'hint'       => __( 'Each axis is one signal. The ring around the helmet blends their colors, and the helmet frowns as the filter gets stricter.', 'tlloancy-behavioral-ultimate-finisher' ),
					'strictness' => __( 'Strictness', 'tlloancy-behavioral-ultimate-finisher' ),
					'detail'     => __( '%s of single signals and pairs of signals reach the flag score.', 'tlloancy-behavioral-ultimate-finisher' ),
					'percent'    => __( '%s%%', 'tlloancy-behavioral-ultimate-finisher' ),
					'observe'    => __( 'Observe mode: nothing is blocked.', 'tlloancy-behavioral-ultimate-finisher' ),
					'flag'       => __( 'Flag at %d', 'tlloancy-behavioral-ultimate-finisher' ),
					'alt'        => __( 'Radar chart of the score of each signal.', 'tlloancy-behavioral-ultimate-finisher' ),
				),
			)
		);
	}

	public static function privacy_policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p>' . esc_html__( 'This site filters spam with tlloancy Behavioral Ultimate Finisher. It sets no cookie, stores no IP address and sends nothing to a third-party service. For each protected submission it keeps the date, the form, a score, the decision and counters of mouse, keyboard, touch and scroll events (numbers only), and deletes them automatically.', 'tlloancy-behavioral-ultimate-finisher' ) . '</p>';
		$text .= '<p>' . esc_html__( 'When the content log is enabled, the text of submissions that were flagged or rejected (name and message of a comment, fields of a Contact Form 7 form, never a password) is also kept for the same period, to check that no real message was rejected by mistake.', 'tlloancy-behavioral-ultimate-finisher' ) . '</p>';
		wp_add_privacy_policy_content( __( 'tlloancy Behavioral Ultimate Finisher', 'tlloancy-behavioral-ultimate-finisher' ), wp_kses_post( $text ) );
	}

	public static function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'tlloancy-behavioral-ultimate-finisher' ) . '</a>' );
		return $links;
	}

	public static function handle_clear_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'tlloancy-behavioral-ultimate-finisher' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tlbuf_clear_log' );
		TLBUF_Log::clear();
		wp_safe_redirect( add_query_arg( 'tlbuf_cleared', 1, admin_url( 'options-general.php?page=' . self::PAGE ) ) );
		exit;
	}

	private static function number_row( $key, $label, $min, $max, $description = '' ) {
		printf(
			'<tr><th scope="row"><label for="tlbuf-%1$s">%2$s</label></th><td><input type="number" id="tlbuf-%1$s" name="%3$s[%1$s]" value="%4$d" min="%5$d" max="%6$d" class="small-text" />',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( self::OPTION ),
			(int) self::get( $key ),
			(int) $min,
			(int) $max
		);
		if ( '' !== $description ) {
			echo '<p class="description">' . esc_html( $description ) . '</p>';
		}
		echo '</td></tr>';
	}

	private static function checkbox( $key, $label ) {
		printf(
			'<label style="display:block;margin-bottom:4px;"><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s /> %4$s</label>',
			esc_attr( self::OPTION ),
			esc_attr( $key ),
			checked( (int) self::get( $key ), 1, false ),
			esc_html( $label )
		);
	}

	private static function decision_labels() {
		return array(
			'pass'     => __( 'Passed this filter', 'tlloancy-behavioral-ultimate-finisher' ),
			'observed' => __( 'Flagged (observe mode)', 'tlloancy-behavioral-ultimate-finisher' ),
			'spam'     => __( 'Marked as spam', 'tlloancy-behavioral-ultimate-finisher' ),
			'blocked'  => __( 'Rejected', 'tlloancy-behavioral-ultimate-finisher' ),
		);
	}

	private static function context_labels() {
		return array(
			'comment'  => __( 'Comment', 'tlloancy-behavioral-ultimate-finisher' ),
			'register' => __( 'Registration', 'tlloancy-behavioral-ultimate-finisher' ),
			'login'    => __( 'Login', 'tlloancy-behavioral-ultimate-finisher' ),
			'lostpassword' => __( 'Lost password', 'tlloancy-behavioral-ultimate-finisher' ),
			'cf7'      => __( 'Contact Form 7', 'tlloancy-behavioral-ultimate-finisher' ),
		);
	}

	private static function signal_labels() {
		return array(
			'honeypot'       => __( 'Honeypot', 'tlloancy-behavioral-ultimate-finisher' ),
			'no_token'       => __( 'No valid token', 'tlloancy-behavioral-ultimate-finisher' ),
			'no_counters'    => __( 'No counters', 'tlloancy-behavioral-ultimate-finisher' ),
			'fast'           => __( 'Too fast', 'tlloancy-behavioral-ultimate-finisher' ),
			'no_interaction' => __( 'No interaction', 'tlloancy-behavioral-ultimate-finisher' ),
			'webdriver'      => __( 'Automation flag', 'tlloancy-behavioral-ultimate-finisher' ),
			'headless'       => __( 'Headless window', 'tlloancy-behavioral-ultimate-finisher' ),
			'synthetic'      => __( 'Synthetic events', 'tlloancy-behavioral-ultimate-finisher' ),
			'replay'         => __( 'Token replayed', 'tlloancy-behavioral-ultimate-finisher' ),
		);
	}

	public static function format_signals( $raw ) {
		$labels = self::signal_labels();
		$out    = array();
		foreach ( explode( ',', (string) $raw ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}
			$bits  = array_pad( explode( ':', $pair, 2 ), 2, 0 );
			$label = isset( $labels[ $bits[0] ] ) ? $labels[ $bits[0] ] : $bits[0];
			$out[] = sprintf( '%1$s (%2$d)', $label, (int) $bits[1] );
		}
		return implode( ', ', $out );
	}

	private static function render_stats() {
		$stats  = TLBUF_Log::stats( 30 );
		$labels = self::decision_labels();
		echo '<h2>' . esc_html__( 'Last 30 days', 'tlloancy-behavioral-ultimate-finisher' ) . '</h2>';
		echo '<p>';
		$parts = array();
		foreach ( $labels as $key => $label ) {
			$count   = isset( $stats[ $key ] ) ? (int) $stats[ $key ] : 0;
			$parts[] = '<strong>' . esc_html( number_format_i18n( $count ) ) . '</strong> ' . esc_html( $label );
		}
		echo wp_kses( implode( ' &middot; ', $parts ), array( 'strong' => array() ) );
		echo '</p>';
	}

	private static function render_log() {
		$rows = TLBUF_Log::recent( 50 );
		echo '<h2>' . esc_html__( 'Recent submissions', 'tlloancy-behavioral-ultimate-finisher' ) . '</h2>';
		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'Nothing logged yet.', 'tlloancy-behavioral-ultimate-finisher' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Time', 'tlloancy-behavioral-ultimate-finisher' ), __( 'Form', 'tlloancy-behavioral-ultimate-finisher' ), __( 'Score', 'tlloancy-behavioral-ultimate-finisher' ), __( 'Decision', 'tlloancy-behavioral-ultimate-finisher' ), __( 'Signals', 'tlloancy-behavioral-ultimate-finisher' ), __( 'Behavior', 'tlloancy-behavioral-ultimate-finisher' ), __( 'Content', 'tlloancy-behavioral-ultimate-finisher' ) ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$decisions   = self::decision_labels();
		$contexts    = self::context_labels();
		$date_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		foreach ( $rows as $row ) {
			$behavior_html = '' !== $row->behavior ? '<code>' . esc_html( $row->behavior ) . '</code>' : '';
			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td>%3$d</td><td>%4$s</td><td>%5$s</td><td>%6$s</td><td>%7$s</td></tr>',
				esc_html( get_date_from_gmt( $row->created_at, $date_format ) ),
				esc_html( isset( $contexts[ $row->context ] ) ? $contexts[ $row->context ] : $row->context ),
				(int) $row->score,
				esc_html( isset( $decisions[ $row->decision ] ) ? $decisions[ $row->decision ] : $row->decision ),
				esc_html( self::format_signals( $row->signals ) ),
				wp_kses( $behavior_html, array( 'code' => array() ) ),
				wp_kses( ! empty( $row->content ) ? '<small>' . esc_html( $row->content ) . '</small>' : '', array( 'small' => array() ) )
			);
		}
		echo '</tbody></table>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:12px;">';
		echo '<input type="hidden" name="action" value="tlbuf_clear_log" />';
		wp_nonce_field( 'tlbuf_clear_log' );
		submit_button( __( 'Clear log', 'tlloancy-behavioral-ultimate-finisher' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$modes = array(
			'observe' => __( 'Observe only: log scores, never block (useful to calibrate)', 'tlloancy-behavioral-ultimate-finisher' ),
			'spam'    => __( 'Mark comments as spam, reject other forms', 'tlloancy-behavioral-ultimate-finisher' ),
			'block'   => __( 'Reject every flagged submission', 'tlloancy-behavioral-ultimate-finisher' ),
		);
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php if ( isset( $_GET['tlbuf_cleared'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Log cleared.', 'tlloancy-behavioral-ultimate-finisher' ); ?></p></div>
			<?php endif; ?>

			<?php self::render_stats(); ?>

			<div id="tlbuf-radar" class="tlbuf-radar"></div>

			<form method="post" action="options.php">
				<?php settings_fields( 'tlbuf_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Mode', 'tlloancy-behavioral-ultimate-finisher' ); ?></th>
						<td>
							<?php foreach ( $modes as $value => $label ) : ?>
								<label style="display:block;margin-bottom:4px;">
									<input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>[mode]" value="<?php echo esc_attr( $value ); ?>" <?php checked( self::get( 'mode' ), $value ); ?> />
									<?php echo esc_html( $label ); ?>
								</label>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Protected forms', 'tlloancy-behavioral-ultimate-finisher' ); ?></th>
						<td>
							<?php
							self::checkbox( 'ctx_comments', __( 'Comments (including WooCommerce reviews)', 'tlloancy-behavioral-ultimate-finisher' ) );
							self::checkbox( 'ctx_register', __( 'User registration (WordPress and WooCommerce)', 'tlloancy-behavioral-ultimate-finisher' ) );
							self::checkbox( 'ctx_cf7', __( 'Contact Form 7', 'tlloancy-behavioral-ultimate-finisher' ) );
							self::checkbox( 'ctx_login', __( 'Login', 'tlloancy-behavioral-ultimate-finisher' ) );
							self::checkbox( 'ctx_lostpassword', __( 'Lost password (this is a separate page: ticking Login does not cover it)', 'tlloancy-behavioral-ultimate-finisher' ) );
							echo '<p class="description">' . esc_html__( 'Locked out? Add define( \'TLBUF_DISABLED\', true ); to wp-config.php to turn the plugin off.', 'tlloancy-behavioral-ultimate-finisher' ) . '</p>';
							?>
						</td>
					</tr>
					<?php
					self::number_row( 'threshold', __( 'Flag at score', 'tlloancy-behavioral-ultimate-finisher' ), 1, 100, __( 'A submission is flagged when its total score reaches this value. The log shows the real sum, which can go over 100.', 'tlloancy-behavioral-ultimate-finisher' ) );
					self::number_row( 'min_seconds', __( 'Minimum fill time (seconds)', 'tlloancy-behavioral-ultimate-finisher' ), 1, 60, __( 'Submissions sent faster than this after the form was loaded get the "fast" score.', 'tlloancy-behavioral-ultimate-finisher' ) );
					self::number_row( 'w_honeypot', __( 'Score: honeypot filled', 'tlloancy-behavioral-ultimate-finisher' ), 0, 100 );
					self::number_row( 'w_no_token', __( 'Score: no valid token', 'tlloancy-behavioral-ultimate-finisher' ), 0, 100, __( 'Direct POST without JavaScript, or a forged or expired token. On its own it stays below the threshold, so a visitor whose token request was blocked but whose script ran still passes.', 'tlloancy-behavioral-ultimate-finisher' ) );
					self::number_row( 'w_no_counters', __( 'Score: no behavior counters', 'tlloancy-behavioral-ultimate-finisher' ), 0, 100, __( 'No behavior counters at all: the script did not run, or the form was posted directly. Together with a missing token it reaches the default threshold, so raw bots are rejected. Visitors with JavaScript disabled are rejected too: lower this score if your audience needs it.', 'tlloancy-behavioral-ultimate-finisher' ) );
					self::number_row( 'w_fast', __( 'Score: submitted too fast', 'tlloancy-behavioral-ultimate-finisher' ), 0, 100 );
					self::number_row( 'w_no_interaction', __( 'Score: no human interaction', 'tlloancy-behavioral-ultimate-finisher' ), 0, 100, __( 'No mouse, keyboard, touch, scroll or focus event before the submission.', 'tlloancy-behavioral-ultimate-finisher' ) );
					self::number_row( 'w_webdriver', __( 'Score: automation flag', 'tlloancy-behavioral-ultimate-finisher' ), 0, 100, __( 'The browser reports navigator.webdriver. Easy to hide, so never rely on it alone.', 'tlloancy-behavioral-ultimate-finisher' ) );
					self::number_row( 'w_headless', __( 'Score: headless window', 'tlloancy-behavioral-ultimate-finisher' ), 0, 100, __( 'The browser window reports a size of 0 x 0, typical of headless browsers. Some embedded browsers do the same, so keep it below the threshold.', 'tlloancy-behavioral-ultimate-finisher' ) );
					self::number_row( 'w_synthetic', __( 'Score: synthetic events', 'tlloancy-behavioral-ultimate-finisher' ), 0, 100, __( 'Ten or more keystrokes or clicks fired by a script instead of the browser, which is how simple bots simulate typing. Password managers only fire a few.', 'tlloancy-behavioral-ultimate-finisher' ) );
					self::number_row( 'w_replay', __( 'Score: token replayed', 'tlloancy-behavioral-ultimate-finisher' ), 0, 100, __( 'The same token came with more than 5 submissions: a bot that fetched one token and reuses it.', 'tlloancy-behavioral-ultimate-finisher' ) );
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Log', 'tlloancy-behavioral-ultimate-finisher' ); ?></th>
						<td><?php self::checkbox( 'log_enabled', __( 'Keep a log of scores (no IP address, no personal data)', 'tlloancy-behavioral-ultimate-finisher' ) ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Content log', 'tlloancy-behavioral-ultimate-finisher' ); ?></th>
						<td>
							<?php self::checkbox( 'log_content', __( 'Also keep the text of flagged or rejected comments and Contact Form 7 messages', 'tlloancy-behavioral-ultimate-finisher' ) ); ?>
							<p class="description"><?php esc_html_e( 'Off by default. It is personal data: mention it in your privacy policy (suggested text is available in Settings > Privacy). Passwords, login, lost password and registration are never kept; fields are cut short; the content follows the retention period below.', 'tlloancy-behavioral-ultimate-finisher' ); ?></p>
						</td>
					</tr>
					<?php self::number_row( 'log_days', __( 'Keep log for (days)', 'tlloancy-behavioral-ultimate-finisher' ), 1, 365 ); ?>
				</table>
				<?php submit_button(); ?>
			</form>

			<?php self::render_log(); ?>

			<h2><?php esc_html_e( 'Using it with another anti-spam plugin', 'tlloancy-behavioral-ultimate-finisher' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: 1: PHP function call, 2: filter name. */
					esc_html__( 'From your own code, call %1$s to get the score, the signals and the flagged status of the current submission. To adjust the score, use the %2$s filter.', 'tlloancy-behavioral-ultimate-finisher' ),
					'<code>tlbuf_evaluate( \'my-plugin\' )</code>',
					'<code>tlbuf_behavior_score</code>'
				);
				?>
			</p>
		</div>
		<?php
	}
}
