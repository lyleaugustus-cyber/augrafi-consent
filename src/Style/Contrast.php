<?php
namespace Augrafi\Consent\Style;

defined( 'ABSPATH' ) || exit;

/**
 * WCAG 2.x contrast ratio helpers.
 */
class Contrast {

	const AA_NORMAL = 4.5;

	/** Colour pairs checked against AA: label => [ foreground key, background key ]. */
	const PAIRS = [
		'text/bg'                      => [ 'text', 'bg' ],
		'link/bg'                      => [ 'link', 'bg' ],
		'primary_text/primary_bg'      => [ 'primary_text', 'primary_bg' ],
		'secondary_text/secondary_bg'  => [ 'secondary_text', 'secondary_bg' ],
	];

	/**
	 * Contrast ratio between two #rgb / #rrggbb colours (1 to 21).
	 * Unparseable input yields 1.0, the worst possible ratio.
	 */
	public static function ratio( string $hex_a, string $hex_b ): float {
		$a = self::luminance( $hex_a );
		$b = self::luminance( $hex_b );
		if ( null === $a || null === $b ) {
			return 1.0;
		}
		$lighter = max( $a, $b );
		$darker  = min( $a, $b );
		return ( $lighter + 0.05 ) / ( $darker + 0.05 );
	}

	/**
	 * Pairs in a style that fail WCAG AA (below 4.5:1).
	 *
	 * @param array $style Style array as returned by StyleSettings::get().
	 * @return array<int,array{pair:string,ratio:float}>
	 */
	public static function warnings( array $style ): array {
		$colors   = array_merge( StyleSettings::defaults()['colors'], isset( $style['colors'] ) && is_array( $style['colors'] ) ? $style['colors'] : [] );
		$warnings = [];
		foreach ( self::PAIRS as $label => $keys ) {
			$ratio = self::ratio( (string) $colors[ $keys[0] ], (string) $colors[ $keys[1] ] );
			if ( $ratio < self::AA_NORMAL ) {
				$warnings[] = [
					'pair'  => $label,
					'ratio' => round( $ratio, 2 ),
				];
			}
		}
		return $warnings;
	}

	private static function luminance( string $hex ): ?float {
		if ( ! preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $hex, $m ) ) {
			return null;
		}
		$h = $m[1];
		if ( 3 === strlen( $h ) ) {
			$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		$channels = [];
		foreach ( [ 0, 2, 4 ] as $i ) {
			$c          = hexdec( substr( $h, $i, 2 ) ) / 255;
			$channels[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}
}
