<?php
namespace Augrafi\Consent\Tests\Style;

use Augrafi\Consent\Style\Contrast;
use Augrafi\Consent\Style\StyleSettings;
use Augrafi\Consent\Tests\TestCase;

class StyleSettingsTest extends TestCase {

	public function test_invalid_hex_falls_back_to_default() {
		$style = StyleSettings::update( [ 'colors' => [ 'bg' => 'red', 'text' => '#12', 'link' => '#ABC' ] ] );
		$this->assertSame( StyleSettings::defaults()['colors']['bg'], $style['colors']['bg'] );
		$this->assertSame( StyleSettings::defaults()['colors']['text'], $style['colors']['text'] );
		$this->assertSame( '#aabbcc', $style['colors']['link'], 'short hex expanded and lowercased' );
	}

	public function test_ranges_clamped() {
		$style = StyleSettings::update(
			[
				'box_width'       => 9999,
				'overlay_opacity' => 5,
				'font_size'       => 2,
				'radius_banner'   => -4,
				'radius_button'   => 99,
				'border_width'    => 10,
				'shadow'          => 7,
				'logo_size'       => 1,
			]
		);
		$this->assertSame( 600, $style['box_width'] );
		$this->assertSame( 0.9, $style['overlay_opacity'] );
		$this->assertSame( 12, $style['font_size'] );
		$this->assertSame( 0, $style['radius_banner'] );
		$this->assertSame( 32, $style['radius_button'] );
		$this->assertSame( 4, $style['border_width'] );
		$this->assertSame( 3, $style['shadow'] );
		$this->assertSame( 16, $style['logo_size'] );
	}

	public function test_enums_enforced() {
		$style = StyleSettings::update( [ 'layout' => 'nope', 'button_preset' => 'x', 'floating_position' => 'tl', 'unknown' => 1 ] );
		$this->assertSame( 'bar-bottom', $style['layout'] );
		$this->assertSame( 'solid', $style['button_preset'] );
		$this->assertSame( 'bl', $style['floating_position'] );
		$this->assertArrayNotHasKey( 'unknown', $style );
	}

	public function test_custom_css_cannot_close_style_tag() {
		$style = StyleSettings::update( [ 'custom_css' => ".a{color:red}</style><script>alert(1)</script>\n@import url(//evil.test/x.css);\n</STYLE >.b{top:0}" ] );
		$css   = $style['custom_css'];
		$this->assertStringNotContainsString( '<', $css );
		$this->assertStringNotContainsStringIgnoringCase( '</style', $css );
		$this->assertStringNotContainsStringIgnoringCase( '@import', $css );
		$this->assertStringContainsString( '.a{color:red}', $css );
		$this->assertStringContainsString( '.b{top:0}', $css );
	}

	public function test_font_family_whitelist() {
		$style = StyleSettings::update( [ 'font_family' => "Georgia, 'Times New Roman'; } body{x:y" ] );
		$this->assertStringStartsWith( "Georgia, 'Times New Roman'", $style['font_family'] );
		$this->assertDoesNotMatchRegularExpression( '/[;{}:]/', $style['font_family'] );
		$this->assertSame( 'inherit', StyleSettings::update( [ 'font_family' => '{};' ] )['font_family'] );
	}

	public function test_to_css_outputs_variables() {
		$css = StyleSettings::to_css( StyleSettings::update( [ 'custom_css' => '.agc-root{outline:0}' ] ) );
		$this->assertStringStartsWith( '.agc-root{', $css );
		$this->assertStringContainsString( '--agc-primary-bg:#1d4ed8;', $css );
		$this->assertStringContainsString( '--agc-radius-button:', $css );
		$this->assertStringContainsString( '--agc-box-width:400px;', $css );
		$this->assertStringContainsString( '--agc-overlay-opacity:0.5;', $css );
		$this->assertStringContainsString( '--agc-shadow:1;', $css );
		$this->assertStringContainsString( '--agc-font-family:inherit;', $css );
		$this->assertGreaterThan( strpos( $css, '}' ), strpos( $css, '.agc-root{outline:0}' ), 'custom css follows the variables block' );
	}

	public function test_import_roundtrip_equals_export() {
		StyleSettings::update( [ 'layout' => 'popup', 'colors' => [ 'bg' => '#101010' ], 'custom_css' => '.x{y:z}', 'logo_id' => 42 ] );
		$json = StyleSettings::export_json();
		$data = json_decode( $json, true );
		$this->assertSame( 1, $data['agc_style_version'] );
		$this->assertArrayNotHasKey( 'logo_id', $data['style'] );

		$expected       = StyleSettings::get();
		$this->options  = [];
		$imported       = StyleSettings::import_json( $json );
		$expected['logo_id'] = 0;
		$this->assertSame( $expected, $imported );
		$this->assertSame( $imported, StyleSettings::get() );
		$this->assertSame( $json, StyleSettings::export_json() );
	}

	public function test_import_rejects_garbage() {
		foreach ( [ 'not json', '[]', '{"style":{"layout":"popup"}}', '{"agc_style_version":2,"style":{}}', '{"agc_style_version":1,"style":"x"}' ] as $bad ) {
			try {
				StyleSettings::import_json( $bad );
				$this->fail( "Accepted: $bad" );
			} catch ( \InvalidArgumentException $e ) {
				$this->assertNotSame( '', $e->getMessage() );
			}
		}
		$this->assertArrayNotHasKey( StyleSettings::OPTION, $this->options );
	}

	public function test_presets_all_pass_contrast() {
		$presets = StyleSettings::presets();
		$this->assertSame( [ 'minimal-light', 'minimal-dark', 'rounded-card', 'bold-bar', 'glass' ], array_keys( $presets ) );
		foreach ( $presets as $slug => $preset ) {
			$this->assertNotSame( '', $preset['label'] );
			$this->assertSame( [], Contrast::warnings( $preset['style'] ), "Preset $slug fails AA" );
			$this->assertSame( array_keys( StyleSettings::defaults() ), array_keys( $preset['style'] ) );
		}
	}
}
