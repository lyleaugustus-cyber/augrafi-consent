<?php
namespace Augrafi\Consent\Tests\Blocker;

use Augrafi\Consent\Blocker\OutputBuffer;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Functions;

class OutputBufferTest extends TestCase {

	private const PAGE = '<!doctype html><html><head><script async src="https://www.googletagmanager.com/gtag/js?id=G-1"></script></head><body><p>Hi</p></body></html>';

	protected function set_up() {
		parent::set_up();
		$this->options['agc_settings'] = [ 'enabled' => true ];
		foreach ( [ 'is_admin', 'wp_doing_ajax', 'is_feed', 'is_customize_preview', 'current_user_can', 'is_user_logged_in', 'et_core_is_fb_enabled' ] as $fn ) {
			Functions\when( $fn )->justReturn( false );
		}
		Functions\when( 'headers_list' )->justReturn( [ 'Content-Type: text/html' ] );
		Functions\when( 'get_query_var' )->justReturn( '' );
		unset( $_COOKIE['agc_consent'] );
	}

	protected function tear_down() {
		unset( $_COOKIE['agc_consent'] );
		parent::tear_down();
	}

	public function test_rewrites_html_on_front_end() {
		$out = OutputBuffer::callback( self::PAGE );
		$this->assertStringContainsString( 'data-agc-service="ga4"', $out );
	}

	public function test_output_is_identical_with_and_without_consent_cookie() {
		$without = OutputBuffer::callback( self::PAGE );

		$_COOKIE['agc_consent'] = rawurlencode( '{"v":1,"c":{"preferences":true,"analytics":true,"marketing":true}}' );
		$with = OutputBuffer::callback( self::PAGE );

		$this->assertSame( $without, $with );
	}

	public function test_returns_input_unchanged_when_excluded() {
		Functions\when( 'is_admin' )->justReturn( true );
		$this->assertSame( self::PAGE, OutputBuffer::callback( self::PAGE ) );
	}

	public function test_returns_input_unchanged_without_html_tag() {
		$fragment = '<script src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>';
		$this->assertSame( $fragment, OutputBuffer::callback( $fragment ) );
	}

	public function test_html_tag_check_is_case_insensitive() {
		$out = OutputBuffer::callback( strtoupper( '<html><body>' ) . '<script src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>' );
		$this->assertStringContainsString( 'data-agc-service="ga4"', $out );
	}

	public function test_callback_never_throws_and_reports_the_error() {
		$error = null;
		\Brain\Monkey\Actions\expectDone( 'agc_rewriter_error' )->once()->whenHappen(
			static function ( $e ) use ( &$error ) {
				$error = $e;
			}
		);
		Functions\when( 'get_option' )->alias(
			static function () {
				throw new \RuntimeException( 'boom' );
			}
		);

		$this->assertSame( self::PAGE, OutputBuffer::callback( self::PAGE ) );
		$this->assertInstanceOf( \RuntimeException::class, $error );
	}

	public function test_start_does_not_buffer_when_excluded() {
		Functions\when( 'is_admin' )->justReturn( true );
		$level = ob_get_level();
		OutputBuffer::start();
		$this->assertSame( $level, ob_get_level() );
	}

	public function test_start_buffers_and_rewrites_on_flush() {
		$level = ob_get_level();
		ob_start(); // Captures what our buffer passes on when flushed.
		OutputBuffer::start();
		$this->assertSame( $level + 2, ob_get_level() );
		echo self::PAGE;
		ob_end_flush();
		$out = ob_get_clean();
		$this->assertSame( $level, ob_get_level() );
		$this->assertStringContainsString( 'data-agc-service="ga4"', $out );
	}

	public function test_throwing_error_listener_cannot_escape() {
		Functions\when( 'get_option' )->alias(
			static function () {
				throw new \RuntimeException( 'boom' );
			}
		);
		\Brain\Monkey\Actions\expectDone( 'agc_rewriter_error' )->once()->whenHappen(
			static function () {
				throw new \LogicException( 'listener' );
			}
		);
		$this->assertSame( self::PAGE, OutputBuffer::callback( self::PAGE ) );
	}

	public function test_valid_scan_request_is_marked_uncacheable() {
		Functions\when( 'get_transient' )->justReturn( 'secret' );
		$_GET = [ 'agc_scan' => '1', 'agc_scan_token' => 'secret' ];
		$nocache = 0;
		Functions\when( 'nocache_headers' )->alias(
			static function () use ( &$nocache ) {
				$nocache++;
			}
		);
		OutputBuffer::start();
		$_GET = [];
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE );
		$this->assertSame( 1, $nocache );
	}

	public function test_normal_request_is_not_marked_uncacheable() {
		Functions\when( 'nocache_headers' )->alias(
			static function () {
				throw new \LogicException( 'must not be called' );
			}
		);
		$level = ob_get_level();
		OutputBuffer::start();
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
		$this->assertTrue( true );
	}
}
