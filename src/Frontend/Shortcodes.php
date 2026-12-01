<?php
namespace Augrafi\Consent\Frontend;

use Augrafi\Consent\Services\ServiceLibrary;
use Augrafi\Consent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Public shortcodes: preferences link, "Do not sell" link and the cookie declaration table.
 */
class Shortcodes {

	/** Hook on init. */
	public static function register(): void {
		add_shortcode( 'agc_preferences_link', [ self::class, 'preferences_link' ] );
		add_shortcode( 'agc_do_not_sell_link', [ self::class, 'do_not_sell_link' ] );
		add_shortcode( 'agc_cookie_declaration', [ self::class, 'cookie_declaration' ] );
	}

	/**
	 * @param array|string $atts Shortcode attributes (WordPress passes '' when there are none).
	 */
	public static function preferences_link( $atts = [] ): string {
		$atts = shortcode_atts( [ 'text' => '' ], (array) $atts );
		return PreferencesLink::render( (string) $atts['text'] );
	}

	/**
	 * Only for sites that serve visitors in the USA; the front end opens the preferences with marketing switched off.
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function do_not_sell_link( $atts = [] ): string {
		$settings = Settings::get();
		if ( ! in_array( 'us', (array) $settings['regions'], true ) ) {
			return '';
		}
		$atts = shortcode_atts( [ 'text' => '' ], (array) $atts );
		$text = '' !== trim( (string) $atts['text'] ) ? (string) $atts['text'] : (string) $settings['texts']['do_not_sell'];
		return '<a href="#" class="agc-dns-link" data-agc-open="dns">' . esc_html( $text ) . '</a>';
	}

	/**
	 * A table per category listing the services the visitor can see in the preferences (hidden services left out).
	 *
	 * @param array|string $atts Unused.
	 */
	public static function cookie_declaration( $atts = [] ): string {
		$settings = Settings::get();
		$library  = new ServiceLibrary( $settings );
		$hidden   = (array) $settings['services_hidden'];
		$labels   = [
			'necessary'   => __( 'Necessary', 'augrafi-consent' ),
			'preferences' => __( 'Preferences', 'augrafi-consent' ),
			'analytics'   => __( 'Analytics', 'augrafi-consent' ),
			'marketing'   => __( 'Marketing', 'augrafi-consent' ),
		];

		$groups = array_fill_keys( array_keys( $labels ), [] );
		foreach ( $library->all() as $service ) {
			if ( in_array( $service->id, $hidden, true ) ) {
				continue;
			}
			$groups[ $library->effective_category( $service->id ) ][] = $service;
		}

		$out = '<div class="agc-declaration-wrap">';
		foreach ( $groups as $category => $services ) {
			if ( ! $services ) {
				continue;
			}
			$out .= '<h3>' . esc_html( $labels[ $category ] ) . '</h3>';
			$out .= '<table class="agc-declaration"><thead><tr>';
			foreach ( [ __( 'Service', 'augrafi-consent' ), __( 'Purpose', 'augrafi-consent' ), __( 'Cookies', 'augrafi-consent' ), __( 'Privacy policy', 'augrafi-consent' ) ] as $head ) {
				$out .= '<th scope="col">' . esc_html( $head ) . '</th>';
			}
			$out .= '</tr></thead><tbody>';
			foreach ( $services as $service ) {
				$policy = $service->policy_url
					? '<a href="' . esc_url( $service->policy_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Privacy policy', 'augrafi-consent' ) . '</a>'
					: '';
				$out   .= '<tr><td>' . esc_html( $service->name ) . '</td><td>' . esc_html( $service->description ) . '</td><td>'
					. esc_html( implode( ', ', $service->cookies ) ) . '</td><td>' . $policy . '</td></tr>';
			}
			$out .= '</tbody></table>';
		}
		return $out . '</div>';
	}
}
