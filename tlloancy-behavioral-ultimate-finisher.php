<?php
/**
 * Plugin Name:       tlloancy Behavioral Ultimate Finisher
 * Plugin URI:        https://codeberg.org/tlloancy/tlloancy-behavioral-ultimate-finisher
 * Description:       Invisible behavioral spam filter for comments and forms. No CAPTCHA, no cookies, no external service.
 * Version:           1.2.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            tlloancy
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tlloancy-behavioral-ultimate-finisher
 * Domain Path:       /languages
 *
 * @package TlloancyBehavioralUltimateFinisher
 */

defined( 'ABSPATH' ) || exit;

define( 'TLBUF_VERSION', '1.2.0' );
define( 'TLBUF_DB_VERSION', '3' );
define( 'TLBUF_FILE', __FILE__ );
define( 'TLBUF_DIR', plugin_dir_path( __FILE__ ) );
define( 'TLBUF_URL', plugin_dir_url( __FILE__ ) );

require_once TLBUF_DIR . 'includes/class-tlbuf-settings.php';
require_once TLBUF_DIR . 'includes/class-tlbuf-log.php';
require_once TLBUF_DIR . 'includes/class-tlbuf-scorer.php';
require_once TLBUF_DIR . 'includes/class-tlbuf-guard.php';
require_once TLBUF_DIR . 'includes/class-tlbuf-frontend.php';

register_activation_hook( __FILE__, array( 'TLBUF_Log', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'TLBUF_Log', 'deactivate' ) );

/**
 * Boot the plugin.
 */
function tlbuf_init() {
	TLBUF_Settings::init();
	TLBUF_Log::init();

	// Emergency switch: define( 'TLBUF_DISABLED', true ); in wp-config.php turns off every check and the tracker.
	if ( defined( 'TLBUF_DISABLED' ) && TLBUF_DISABLED ) {
		return;
	}

	TLBUF_Guard::init();
	TLBUF_Frontend::init();
}
add_action( 'plugins_loaded', 'tlbuf_init' );

/**
 * Public API: score the current submission without taking any action.
 *
 * Other anti-spam plugins can call this from their own checks.
 *
 * @param string $context Free-form label used in the log, e.g. "my-plugin".
 * @return array { score: int (0-100), total: int, signals: array<string,int>, flagged: bool }
 */
function tlbuf_evaluate( $context = 'custom' ) {
	return TLBUF_Scorer::evaluate( $context );
}
