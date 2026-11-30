<?php
namespace Augrafi\Consent\ConsentMode;

use Augrafi\Consent\Blocker\Exclusions;

defined( 'ABSPATH' ) || exit;

/**
 * Google Consent Mode v2: prints the default (denied) signal in <head>.
 * The browser-side update after the visitor chooses lives in consent-mode.ts.
 */
class ConsentMode {

	/** Default state before any choice. security_storage is always granted. */
	private const DEFAULTS = [
		'ad_storage'              => 'denied',
		'ad_user_data'            => 'denied',
		'ad_personalization'      => 'denied',
		'analytics_storage'       => 'denied',
		'functionality_storage'   => 'denied',
		'personalization_storage' => 'denied',
		'security_storage'        => 'granted',
		'wait_for_update'         => 500,
	];

	/**
	 * The inline script element. data-agc-skip keeps our own Rewriter from blocking it.
	 */
	public static function head_script(): string {
		$defaults = wp_json_encode( self::DEFAULTS );
		return '<script id="agc-consent-mode" data-agc-skip>'
			. 'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}'
			. "gtag('consent','default'," . $defaults . ');'
			. '</script>';
	}

	/** wp_head callback. Same pages as the Rewriter: not admin, feeds, builders, etc. */
	public static function print_head_script(): void {
		if ( ! Exclusions::should_rewrite() ) {
			return;
		}
		echo self::head_script(), "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static script; values are wp_json_encode'd constants.
	}
}
