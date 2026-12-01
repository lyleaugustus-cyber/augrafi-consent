<?php
namespace Augrafi\Consent\Tests\Style;

use Augrafi\Consent\Style\StyleSettings;
use Augrafi\Consent\Tests\TestCase;

/**
 * The JS toCss() test compares against tests/fixtures. These tests fail when PHP to_css() drifts,
 * so a stale fixture cannot keep the JS test green. Regenerate with tests/php/bin/dump-style-css.php.
 */
class StyleCssFixtureTest extends TestCase {

	public function test_default_fixture_matches_to_css() {
		$fixture = (string) file_get_contents( dirname( __DIR__, 2 ) . '/fixtures/style-css.txt' );
		$this->assertSame( $fixture, StyleSettings::to_css( StyleSettings::defaults() ) );
	}

	public function test_custom_fixture_matches_to_css() {
		$data = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/fixtures/style-css-custom.json' ), true );
		$this->assertSame( $data['css'], StyleSettings::to_css( $data['style'] ) );
	}
}
