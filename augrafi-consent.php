<?php
/**
 * Plugin Name:       Augrafi Consent
 * Description:       Cookie consent banner, script blocking and consent logs for WordPress.
 * Version:           0.1.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Augrafi
 * License:           GPL-2.0-or-later
 * Text Domain:       augrafi-consent
 */

defined( 'ABSPATH' ) || exit;

define( 'AGC_VERSION', '0.1.0' );
define( 'AGC_FILE', __FILE__ );
define( 'AGC_DIR', plugin_dir_path( __FILE__ ) );
define( 'AGC_URL', plugin_dir_url( __FILE__ ) );

$agc_autoload = AGC_DIR . 'vendor/autoload.php';
if ( ! is_readable( $agc_autoload ) ) {
	return;
}
require_once $agc_autoload;

\Augrafi\Consent\Plugin::boot( __FILE__ );
