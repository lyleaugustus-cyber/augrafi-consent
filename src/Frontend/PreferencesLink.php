<?php
namespace Augrafi\Consent\Frontend;

use Augrafi\Consent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The "Cookie preferences" link. The front end opens the preferences modal for any [data-agc-open] click.
 */
class PreferencesLink {

	/**
	 * @param string $text Link text; empty uses the "Preferences" text from Settings.
	 */
	public static function render( string $text = '' ): string {
		if ( '' === trim( $text ) ) {
			$text = (string) Settings::get()['texts']['preferences'];
		}
		return '<a href="#" class="agc-preferences-link" data-agc-open>' . esc_html( $text ) . '</a>';
	}
}
