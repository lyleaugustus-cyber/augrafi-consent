<?php
namespace Augrafi\Consent\Tests\Style;

use Augrafi\Consent\Style\Contrast;
use Augrafi\Consent\Style\StyleSettings;
use Augrafi\Consent\Tests\TestCase;

class ContrastTest extends TestCase {

	public function test_black_on_white_is_21() {
		$this->assertEqualsWithDelta( 21.0, Contrast::ratio( '#000000', '#ffffff' ), 0.01 );
		$this->assertEqualsWithDelta( 21.0, Contrast::ratio( '#fff', '#000' ), 0.01, 'short hex and order do not matter' );
	}

	public function test_warning_for_light_grey_on_white() {
		$style                   = StyleSettings::defaults();
		$style['colors']['text'] = '#cccccc';
		$warnings                = Contrast::warnings( $style );

		$this->assertCount( 1, $warnings );
		$this->assertSame( 'text/bg', $warnings[0]['pair'] );
		$this->assertLessThan( 4.5, $warnings[0]['ratio'] );
	}

	public function test_defaults_have_no_warnings() {
		$this->assertSame( [], Contrast::warnings( StyleSettings::defaults() ) );
	}
}
