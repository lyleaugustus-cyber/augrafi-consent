<?php
/**
 * Plugin Name:       Augrafi Consent
 * Description:       Cookie consent banner, script blocking and consent logs for WordPress.
 * Version:           0.1.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Augrafi
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       augrafi-consent
 */

defined( 'ABSPATH' ) || exit;

define( 'AGC_VERSION', '0.1.0' );
define( 'AGC_FILE', __FILE__ );
define( 'AGC_DIR', plugin_dir_path( __FILE__ ) );
define( 'AGC_URL', plugin_dir_url( __FILE__ ) );

// Update metadata URL, supplied by the agency at release time (or with the agc_update_url filter). Empty turns updates off.
if ( ! defined( 'AGC_UPDATE_URL' ) ) {
	define( 'AGC_UPDATE_URL', '' );
}

$agc_autoload = AGC_DIR . 'vendor/autoload.php';
if ( ! is_readable( $agc_autoload ) ) {
	return;
}
require_once $agc_autoload;

\Augrafi\Consent\Plugin::boot( __FILE__ );
