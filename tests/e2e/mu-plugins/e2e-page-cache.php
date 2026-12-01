<?php
/**
 * Plugin Name: AGC E2E page cache
 * Description: A minimal full-page cache (stands in for WP Super Cache): stores the HTML of anonymous GET requests by URL and serves it to every later visitor. Honours DONOTCACHEPAGE. Only active while the file wp-content/e2e-cache-on exists.
 */

( static function () {
	$flag = WP_CONTENT_DIR . '/e2e-cache-on';
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/';
	if ( ! is_file( $flag ) || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || preg_match( '#/wp-(admin|json|login|cron)#', $uri ) ) {
		return;
	}
	foreach ( array_keys( $_COOKIE ) as $name ) {
		if ( 0 === strpos( $name, 'wordpress_logged_in_' ) || 0 === strpos( $name, 'comment_author_' ) ) {
			return; // Logged-in visitors are never cached, as in real cache plugins.
		}
	}
	$dir  = WP_CONTENT_DIR . '/e2e-cache';
	$file = $dir . '/' . md5( $uri ) . '.html';

	if ( is_file( $file ) ) {
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'X-E2E-Cache: HIT' );
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	ob_start(
		static function ( $html ) use ( $dir, $file ) {
			if ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) {
				return $html;
			}
			if ( 200 !== http_response_code() || '' === $html ) {
				return $html;
			}
			if ( ! is_dir( $dir ) ) {
				mkdir( $dir, 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
			file_put_contents( $file, $html ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return $html;
		}
	);
	header( 'X-E2E-Cache: MISS' );
} )();
