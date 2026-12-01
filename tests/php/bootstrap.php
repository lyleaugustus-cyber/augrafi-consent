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
	if ( ! function_exists( 'wp_kses_uri_attributes' ) ) {
		/** Minimal stand-in for the kses helper the tag processor consults. */
		function wp_kses_uri_attributes() {
			return [ 'action', 'archive', 'background', 'cite', 'classid', 'codebase', 'data', 'formaction', 'href', 'icon', 'longdesc', 'manifest', 'poster', 'profile', 'src', 'usemap', 'xmlns' ];
		}
	}
	// Files differ between WordPress versions (6.3 has far fewer); load whichever exist, dependencies first.
	foreach ( [ 'compat-utf8.php', 'utf8.php', 'class-wp-token-map.php', 'html-api/html5-named-character-references.php', 'html-api/class-wp-html-attribute-token.php', 'html-api/class-wp-html-span.php', 'html-api/class-wp-html-text-replacement.php', 'html-api/class-wp-html-decoder.php', 'html-api/class-wp-html-tag-processor.php' ] as $agc_file ) {
		if ( is_readable( $agc_wp_includes . $agc_file ) ) {
			require_once $agc_wp_includes . $agc_file;
		}
	}
	unset( $agc_wp_includes, $agc_file );
}

// Minimal stand-in so repositories can type-hint \wpdb; WordPress provides the real class at runtime.
if ( ! class_exists( 'wpdb', false ) ) {
	class wpdb {}
}

// Time constants and REST class stand-ins, only when WordPress is not loaded.
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
require_once __DIR__ . '/Stubs/rest.php';
