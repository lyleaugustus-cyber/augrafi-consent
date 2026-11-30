<?php
namespace Augrafi\Consent\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Yoast\PHPUnitPolyfills\TestCases\TestCase as PolyfillTestCase;

abstract class TestCase extends PolyfillTestCase {

	/** @var array<string,mixed> In-memory option store. */
	protected $options = [];

	protected function set_up() {
		parent::set_up();
		Monkey\setUp();
		$this->options = [];

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'sanitize_text_field' )->alias(
			static function ( $v ) {
				return trim( strip_tags( (string) $v ) );
			}
		);
		Functions\when( 'sanitize_email' )->alias(
			static function ( $v ) {
				return trim( (string) $v );
			}
		);
		Functions\when( 'absint' )->alias(
			static function ( $v ) {
				return abs( (int) $v );
			}
		);
		Functions\when( 'get_option' )->alias(
			function ( $name, $default = false ) {
				return array_key_exists( $name, $this->options ) ? $this->options[ $name ] : $default;
			}
		);
		Functions\when( 'update_option' )->alias(
			function ( $name, $value, $autoload = null ) {
				$this->options[ $name ] = $value;
				return true;
			}
		);
	}

	protected function tear_down() {
		Monkey\tearDown();
		parent::tear_down();
	}
}
