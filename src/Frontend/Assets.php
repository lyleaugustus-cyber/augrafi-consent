<?php
namespace Augrafi\Consent\Frontend;

use Augrafi\Consent\Blocker\Exclusions;
use Augrafi\Consent\Blocker\Rewriter;
use Augrafi\Consent\I18n\StringRegistry;
use Augrafi\Consent\Services\ServiceLibrary;
use Augrafi\Consent\Settings\Settings;
use Augrafi\Consent\Style\StyleSettings;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the banner's CSS variables and configuration, and enqueues the bundle.
 * Everything is skipped on the same requests the Rewriter skips.
 */
class Assets {

	const HANDLE = 'agc-frontend';

	/** wp_enqueue_scripts callback: the stylesheet and the deferred head script. */
	public static function enqueue(): void {
		if ( ! Exclusions::should_rewrite() ) {
			return;
		}
		if ( false === self::encoded_config() ) {
			// Without a config the banner would throw, so the bundle is not loaded at all.
			do_action( 'agc_config_error' );
			return;
		}
		$base = AGC_URL . 'assets/build/';
		wp_enqueue_style( self::HANDLE, $base . 'frontend.css', [], AGC_VERSION );
		wp_enqueue_script( self::HANDLE, $base . 'frontend.js', [], AGC_VERSION, [ 'strategy' => 'defer', 'in_footer' => false ] );
	}

	/** wp_head callback (before scripts are printed): CSS variables, then the config the bundle reads. */
	public static function print_head(): void {
		if ( ! Exclusions::should_rewrite() ) {
			return;
		}
		$json = self::encoded_config();
		if ( false === $json ) {
			return; // enqueue() already reported it and skipped the bundle.
		}
		$css = StyleSettings::to_css( StyleSettings::get() );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS is sanitised by StyleSettings; JSON is encoded with the HEX flags, so it cannot close the tag.
		echo '<style id="agc-vars">' . $css . "</style>\n";
		// data-agc-skip keeps our own Rewriter from pausing this script (the patterns it lists would match).
		echo '<script id="agc-config" data-agc-skip>window.agcConfig=' . $json . ";</script>\n";
		// Pauses tags injected (by a tag manager, say) before the deferred bundle boots; the bundle takes over from it.
		$early = self::early_guard_source();
		if ( '' !== $early ) {
			echo '<script id="agc-early-guard" data-agc-skip>' . $early . "</script>\n";
		}
		// phpcs:enable
	}

	/** The built early-guard script, or '' when the build is missing. */
	private static function early_guard_source(): string {
		$file = AGC_DIR . 'assets/build/early-guard.js';
		if ( ! is_readable( $file ) ) {
			return '';
		}
		$js = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local build file.
		// Never let the file close the element it is printed in.
		return false === stripos( $js, '</script' ) ? trim( $js ) : '';
	}

	/** @return string|false The config as JSON that cannot close a script tag, or false when encoding fails. */
	private static function encoded_config() {
		return wp_json_encode( self::config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	}

	/** script_loader_tag filter: our bundle must never be paused by the Rewriter. */
	public static function mark_script_tag( string $tag, string $handle ): string {
		if ( self::HANDLE !== $handle ) {
			return $tag;
		}
		return preg_replace( '/^<script\b/', '<script data-agc-skip', $tag, 1 );
	}

	/**
	 * The `window.agcConfig` object (see AgcConfig in config.ts).
	 *
	 * `services` lists every service, hidden ones flagged `hidden: true`: the preferences
	 * dialog does not show them, but they are consented to with their category (Accept all,
	 * a category switch), so tags a tag manager injects later can start. `patterns` lists
	 * every non-necessary service so the front-end guard pauses them until then.
	 */
	public static function config(): array {
		$settings = Settings::get();
		$style    = StyleSettings::get();
		$library  = new ServiceLibrary( $settings );
		$hidden   = (array) $settings['services_hidden'];

		$services = [];
		$patterns = [];
		foreach ( $library->all() as $service ) {
			$category = $library->effective_category( $service->id );
			// Advanced Consent Mode lets the Google tags load in denied state, so the browser guard must not pause them either.
			$loads_anyway = 'advanced' === $settings['consent_mode'] && in_array( $service->id, Rewriter::ADVANCED_MODE_SERVICES, true );
			if ( 'necessary' !== $category && ! $loads_anyway ) {
				$patterns[ $service->id ] = $service->src_patterns;
			}
			$services[] = [
				'id'          => $service->id,
				'name'        => $service->name,
				'category'    => $category,
				'description' => $service->description,
				'policyUrl'   => $service->policy_url,
				'embed'       => $service->embed,
				'hidden'      => in_array( $service->id, $hidden, true ),
			];
		}

		$logo = $style['logo_id'] ? wp_get_attachment_image_url( (int) $style['logo_id'], 'full' ) : '';

		return [
			'version'           => (int) $settings['policy_version'],
			'months'            => (int) $settings['consent_months'],
			'services'          => $services,
			'consentMode'       => $settings['consent_mode'],
			'restUrl'           => rest_url( 'agc/v1/consent' ),
			'texts'             => array_merge( StringRegistry::translate_texts( $settings['texts'] ), self::interface_texts() ),
			'regions'           => array_values( $settings['regions'] ),
			'floatingButton'    => (bool) $settings['floating_button'],
			'doNotSell'         => in_array( 'us', (array) $settings['regions'], true ),
			'buttonOrder'       => $style['button_order'],
			'layout'            => $style['layout'],
			'creditLink'        => (bool) $settings['credit_link'],
			'patterns'          => $patterns,
			'buttonPreset'      => $style['button_preset'],
			'preferencesAsLink' => (bool) $style['preferences_as_link'],
			'logoUrl'           => $logo ? (string) $logo : '',
			'logoSize'          => (int) $style['logo_size'],
			'floatingIcon'      => $style['floating_icon'],
			'floatingPosition'  => $style['floating_position'],
		];
	}

	/** Fixed interface strings (not editable in settings), translated here so the bundle needs no i18n runtime. */
	private static function interface_texts(): array {
		return [
			'cat_necessary'   => __( 'Necessary', 'augrafi-consent' ),
			'cat_preferences' => __( 'Preferences', 'augrafi-consent' ),
			'cat_analytics'   => __( 'Analytics', 'augrafi-consent' ),
			'cat_marketing'   => __( 'Marketing', 'augrafi-consent' ),
			'always_on'       => __( 'Always on', 'augrafi-consent' ),
			'cookie_settings' => __( 'Cookie settings', 'augrafi-consent' ),
			'close'           => __( 'Close', 'augrafi-consent' ),
			'consent_id'      => __( 'Your consent ID', 'augrafi-consent' ),
			'gpc'             => __( "Your browser's Global Privacy Control signal is on, so marketing is off unless you turn it on here.", 'augrafi-consent' ),
			'show_services'   => __( 'Show services in {name}', 'augrafi-consent' ),
			'privacy_policy'  => __( 'Privacy policy', 'augrafi-consent' ),
			'always_allow'    => __( 'Always allow {name}', 'augrafi-consent' ),
			'credit'          => __( 'Consent by Augrafi', 'augrafi-consent' ),
		];
	}
}
