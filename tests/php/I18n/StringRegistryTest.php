<?php
namespace Augrafi\Consent\Tests\I18n;

use Augrafi\Consent\I18n\StringRegistry;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;

class StringRegistryTest extends TestCase {

	public function test_translate_is_a_pass_through_without_translations() {
		StringRegistry::register();
		$this->assertSame( 'Accept all', StringRegistry::translate( 'accept', 'Accept all' ) );
	}

	public function test_registers_every_text_with_wpml() {
		$calls = [];
		Functions\when( 'icl_register_string' )->alias(
			static function ( $context, $name, $value ) use ( &$calls ) {
				$calls[] = [ $context, $name, $value ];
			}
		);
		StringRegistry::register();

		$names = array_column( $calls, 1 );
		$this->assertContains( 'accept', $names );
		$this->assertContains( 'do_not_sell', $names );
		$this->assertCount( count( \Augrafi\Consent\Settings\Settings::default_texts() ), $calls );
		foreach ( $calls as $call ) {
			$this->assertSame( 'Augrafi Consent', $call[0] );
		}
		$accept = array_values( array_filter( $calls, static function ( $c ) { return 'accept' === $c[1]; } ) )[0];
		$this->assertSame( 'Accept all', $accept[2] );
	}

	public function test_registers_every_text_with_polylang() {
		$calls = [];
		Functions\when( 'pll_register_string' )->alias(
			static function ( $name, $value, $context, $multiline = false ) use ( &$calls ) {
				$calls[] = [ $name, $value, $context, $multiline ];
			}
		);
		StringRegistry::register();

		$this->assertCount( count( \Augrafi\Consent\Settings\Settings::default_texts() ), $calls );
		$message = array_values( array_filter( $calls, static function ( $c ) { return 'message' === $c[0]; } ) )[0];
		$this->assertSame( 'Augrafi Consent', $message[2] );
		$this->assertTrue( $message[3], 'long text is registered as multiline' );
	}

	public function test_registers_edited_values_not_defaults() {
		$this->options['agc_settings'] = [ 'texts' => [ 'accept' => 'Yes please' ] ];
		$seen = null;
		Functions\when( 'icl_register_string' )->alias(
			static function ( $context, $name, $value ) use ( &$seen ) {
				if ( 'accept' === $name ) {
					$seen = $value;
				}
			}
		);
		StringRegistry::register();
		$this->assertSame( 'Yes please', $seen );
	}

	public function test_translate_uses_wpml_filter() {
		Filters\expectApplied( 'wpml_translate_single_string' )->once()->with( 'Accept all', 'Augrafi Consent', 'accept' )->andReturn( 'Alles akzeptieren' );
		$this->assertSame( 'Alles akzeptieren', StringRegistry::translate( 'accept', 'Accept all' ) );
	}

	public function test_translate_uses_polylang() {
		Functions\when( 'pll__' )->alias(
			static function ( $s ) {
				return 'Accept all' === $s ? 'Tout accepter' : $s;
			}
		);
		$this->assertSame( 'Tout accepter', StringRegistry::translate( 'accept', 'Accept all' ) );
	}

	public function test_translate_texts_maps_whole_array() {
		Functions\when( 'pll__' )->alias(
			static function ( $s ) {
				return strtoupper( $s );
			}
		);
		$out = StringRegistry::translate_texts( [ 'accept' => 'Accept all', 'reject' => 'Reject all' ] );
		$this->assertSame( [ 'accept' => 'ACCEPT ALL', 'reject' => 'REJECT ALL' ], $out );
	}
}
