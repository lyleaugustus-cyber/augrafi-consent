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

// WordPress core's HTML API, from the roots/wordpress-no-content dev dependency.
// At runtime WordPress 6.3+ provides these classes.
if ( ! class_exists( 'WP_HTML_Tag_Processor', false ) ) {
	$agc_wp_includes = dirname( __DIR__, 2 ) . '/vendor/roots/wordpress-no-content/wp-includes/';
	if ( ! function_exists( 'wp_has_noncharacters' ) ) {
		require_once $agc_wp_includes . 'compat-utf8.php';
		require_once $agc_wp_includes . 'utf8.php';
	}
	if ( ! function_exists( 'wp_kses_uri_attributes' ) ) {
		/** Minimal stand-in for the kses helper the tag processor consults. */
		function wp_kses_uri_attributes() {
			return [ 'action', 'archive', 'background', 'cite', 'classid', 'codebase', 'data', 'formaction', 'href', 'icon', 'longdesc', 'manifest', 'poster', 'profile', 'src', 'usemap', 'xmlns' ];
		}
	}
	require_once $agc_wp_includes . 'class-wp-token-map.php';
	foreach ( [ 'html5-named-character-references', 'class-wp-html-attribute-token', 'class-wp-html-span', 'class-wp-html-text-replacement', 'class-wp-html-decoder', 'class-wp-html-tag-processor' ] as $agc_file ) {
		require_once $agc_wp_includes . 'html-api/' . $agc_file . '.php';
	}
	unset( $agc_wp_includes, $agc_file );
}
