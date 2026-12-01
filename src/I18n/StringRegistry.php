<?php
namespace Augrafi\Consent\I18n;

use Augrafi\Consent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Makes the editable banner texts translatable with WPML or Polylang.
 * Without either plugin everything is a pass-through.
 */
class StringRegistry {

	const CONTEXT = 'Augrafi Consent';

	/** Register every `texts.*` value under the "Augrafi Consent" context. */
	public static function register(): void {
		$texts = Settings::get()['texts'];
		foreach ( $texts as $name => $value ) {
			$name  = (string) $name;
			$value = (string) $value;
			if ( function_exists( 'icl_register_string' ) ) {
				icl_register_string( self::CONTEXT, $name, $value );
			}
			if ( function_exists( 'pll_register_string' ) ) {
				pll_register_string( $name, $value, self::CONTEXT, strlen( $value ) > 60 );
			}
		}
	}

	/** The translated value for one text, or $value when no translation plugin is active. */
	public static function translate( string $name, string $value ): string {
		if ( function_exists( 'pll__' ) ) {
			$value = (string) pll__( $value );
		}
		// WPML answers this filter; with no listener WordPress returns the value unchanged.
		return (string) apply_filters( 'wpml_translate_single_string', $value, self::CONTEXT, $name );
	}

	/**
	 * @param array<string,string> $texts Text name => value.
	 * @return array<string,string>
	 */
	public static function translate_texts( array $texts ): array {
		foreach ( $texts as $name => $value ) {
			$texts[ $name ] = self::translate( (string) $name, (string) $value );
		}
		return $texts;
	}
}
