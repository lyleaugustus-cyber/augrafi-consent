<?php
/**
 * Writes the CSS fixtures the JS toCss() test compares against.
 * Run from the plugin root: php tests/php/bin/dump-style-css.php
 */
namespace {
	require_once dirname( __DIR__ ) . '/bootstrap.php';

	if ( ! function_exists( 'absint' ) ) {
		function absint( $value ) {
			return abs( (int) $value );
		}
	}
	if ( ! function_exists( 'get_option' ) ) {
		function get_option( $name, $default = false ) {
			return $default;
		}
	}

	use Augrafi\Consent\Style\StyleSettings;
}

namespace Augrafi\Consent\Tools {
	use Augrafi\Consent\Style\StyleSettings;

	$dir     = dirname( __DIR__, 2 ) . '/fixtures/';
	$custom  = [
		'box_width'       => 520,
		'overlay_opacity' => 0.35,
		'font_family'     => "Georgia, 'Times New Roman', serif",
		'font_size'       => 17,
		'radius_banner'   => 20,
		'radius_button'   => 0,
		'border_width'    => 3,
		'shadow'          => 2,
		'logo_size'       => 64,
		'colors'          => [ 'bg' => '#101820', 'text' => '#f5f5f5', 'primary_bg' => '#ffcc00', 'primary_text' => '#000000' ],
		'custom_css'      => '.agc-banner{letter-spacing:.01em}',
	];
	file_put_contents( $dir . 'style-css.txt', StyleSettings::to_css( StyleSettings::defaults() ) );
	file_put_contents(
		$dir . 'style-css-custom.json',
		json_encode(
			[
				'style' => array_merge( StyleSettings::defaults(), $custom, [ 'colors' => array_merge( StyleSettings::defaults()['colors'], $custom['colors'] ) ] ),
				'css'   => StyleSettings::to_css( $custom ),
			],
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		) . "\n"
	);
	echo "Wrote fixtures.\n";
}
