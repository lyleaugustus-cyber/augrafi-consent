<?php
require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
}
if ( ! defined( 'AGC_VERSION' ) ) {
	define( 'AGC_VERSION', 'test' );
}
if ( ! defined( 'AGC_FILE' ) ) {
	define( 'AGC_FILE', dirname( __DIR__, 2 ) . '/augrafi-consent.php' );
}
if ( ! defined( 'AGC_DIR' ) ) {
	define( 'AGC_DIR', dirname( __DIR__, 2 ) . '/' );
}
if ( ! defined( 'AGC_URL' ) ) {
	define( 'AGC_URL', 'http://example.test/wp-content/plugins/augrafi-consent/' );
}
