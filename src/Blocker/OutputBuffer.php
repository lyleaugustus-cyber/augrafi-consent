<?php
namespace Augrafi\Consent\Blocker;

use Augrafi\Consent\Services\ServiceLibrary;
use Augrafi\Consent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Buffers the front-end page and runs it through the Rewriter.
 * The output never depends on the visitor's consent, so full-page caches stay valid.
 */
class OutputBuffer {

	public static function start(): void {
		if ( Exclusions::is_scan_request() ) {
			self::protect_scan_response();
			return;
		}
		if ( ! Exclusions::should_rewrite() ) {
			return;
		}
		ob_start( [ self::class, 'callback' ] );
	}

	/**
	 * The scan response is the raw, un-blocked page: it must never be cached or indexed.
	 * Runs at the start of template_redirect (priority 0), after WordPress has decided the request
	 * but before any output, so headers can still be sent and cache plugins still read DONOTCACHEPAGE.
	 */
	private static function protect_scan_response(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex' );
		}
	}

	/**
	 * Output-buffer callback. Must never throw: on any failure the page is sent unchanged.
	 */
	public static function callback( string $html ): string {
		try {
			if ( ! Exclusions::should_rewrite() || false === stripos( $html, '<html' ) ) {
				return $html;
			}
			$settings = Settings::get();
			$rewriter = new Rewriter( new ServiceLibrary( $settings ), (string) $settings['consent_mode'] );
			return $rewriter->rewrite( $html );
		} catch ( \Throwable $e ) {
			try {
				do_action( 'agc_rewriter_error', $e );
			} catch ( \Throwable $ignored ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
				// A failing listener must not break the page.
			}
			return $html;
		}
	}
}
