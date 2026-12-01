<?php
namespace Augrafi\Consent\Blocker;

use Augrafi\Consent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether the current request's HTML may be rewritten.
 * Anything that is not a normal front-end HTML page is left alone.
 */
class Exclusions {

	/**
	 * Query vars / URL params that mark the Divi Visual Builder or its previews.
	 *
	 * TODO verify on a real site: this list must be checked against Divi 5 (it was written
	 * without access to Divi 5 source). `et_core_is_fb_enabled()` is also consulted as the builder flag.
	 */
	const DIVI_BUILDER_VARS = [ 'et_fb', 'et_bfb', 'et_pb_preview', 'et_block_layout_preview' ];

	public static function should_rewrite(): bool {
		if ( self::is_scan_request() ) {
			return false;
		}
		$settings = Settings::get();

		if ( empty( $settings['enabled'] ) ) {
			return false;
		}
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		if ( is_feed() || is_customize_preview() || '' !== (string) get_query_var( 'sitemap' ) ) {
			return false;
		}
		if ( self::is_divi_builder() ) {
			return false;
		}
		if ( ! empty( $settings['disable_for_admins'] ) && current_user_can( 'manage_options' ) ) {
			return false;
		}
		return self::is_html_response();
	}

	/** True for the site scanner's own request: both params present and the token matches the stored one. */
	public static function is_scan_request(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- possession of the one-run secret token is the authorisation.
		if ( ! isset( $_GET['agc_scan'], $_GET['agc_scan_token'] ) || ! is_string( $_GET['agc_scan_token'] ) ) {
			return false;
		}
		$given = $_GET['agc_scan_token'];
		// phpcs:enable
		$stored = get_transient( 'agc_scan_token' );
		return is_string( $stored ) && '' !== $stored && hash_equals( $stored, $given );
	}

	/**
	 * The builder check only ever applies to a logged-in editor: query params are
	 * attacker-controlled, so an anonymous visitor must never be able to switch blocking off.
	 */
	private static function is_divi_builder(): bool {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			return false;
		}
		/** Filter so the list can be corrected without a plugin release. @param string[] $vars */
		$vars = (array) apply_filters( 'agc_divi_builder_vars', self::DIVI_BUILDER_VARS );
		foreach ( $vars as $var ) {
			if ( '' !== (string) get_query_var( $var ) || isset( $_GET[ $var ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only detection.
				return true;
			}
		}
		// Catch-all: an editor request carrying any Divi builder-style param.
		foreach ( array_keys( $_GET ) as $name ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 0 === strpos( (string) $name, 'et_fb' ) || 0 === strpos( (string) $name, 'et_pb_' ) ) {
				return true;
			}
		}
		return function_exists( 'et_core_is_fb_enabled' ) && et_core_is_fb_enabled();
	}

	/** True unless a Content-Type header has already been set to something other than HTML. */
	private static function is_html_response(): bool {
		foreach ( headers_list() as $header ) {
			if ( 0 !== stripos( $header, 'content-type:' ) ) {
				continue;
			}
			$type = strtolower( trim( explode( ';', substr( $header, strlen( 'content-type:' ) ), 2 )[0] ) );
			return in_array( $type, [ 'text/html', 'application/xhtml+xml' ], true );
		}
		return true; // PHP sends text/html by default.
	}
}
