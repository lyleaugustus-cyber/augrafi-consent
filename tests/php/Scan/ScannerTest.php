<?php
namespace Augrafi\Consent\Tests\Scan;

use Augrafi\Consent\Blocker\Exclusions;
use Augrafi\Consent\Scan\Scanner;
use Augrafi\Consent\Services\ServiceLibrary;
use Augrafi\Consent\Settings\Settings;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Functions;

class ScannerTest extends TestCase {

	/** @var array<string,mixed> */
	private $transients = [];
	/** @var int[] Post ids returned by get_posts. */
	private $post_ids = [];

	protected function set_up() {
		parent::set_up();
		$this->transients = [];
		$this->post_ids   = [];
		$_GET             = [];
		Functions\when( 'home_url' )->alias(
			static function ( $path = '' ) {
				return 'https://example.test' . $path;
			}
		);
		Functions\when( 'get_posts' )->alias( function () { return $this->post_ids; } );
		Functions\when( 'get_permalink' )->alias(
			static function ( $id ) {
				return 'https://example.test/p' . $id . '/';
			}
		);
		Functions\when( 'wp_generate_password' )->alias(
			static function () {
				return 'tok' . bin2hex( random_bytes( 8 ) );
			}
		);
		Functions\when( 'set_transient' )->alias(
			function ( $k, $v ) {
				$this->transients[ $k ] = $v;
				return true;
			}
		);
		Functions\when( 'get_transient' )->alias(
			function ( $k ) {
				return $this->transients[ $k ] ?? false;
			}
		);
		Functions\when( 'delete_transient' )->alias(
			function ( $k ) {
				unset( $this->transients[ $k ] );
				return true;
			}
		);
		Functions\when( 'add_query_arg' )->alias(
			static function ( $args, $url ) {
				return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
			}
		);
	}

	protected function tear_down() {
		$_GET = [];
		parent::tear_down();
	}

	private function fixture( string $name ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/' . $name );
	}

	private function scanner( callable $fetch ): Scanner {
		return new Scanner( new ServiceLibrary( Settings::get() ), $fetch );
	}

	public function test_scan_finds_ga4_and_youtube_on_fixture_pages() {
		$this->post_ids = [ 7 ];
		$scanner        = $this->scanner(
			function ( $url ) {
				return false !== strpos( $url, '/p7/' ) ? $this->fixture( 'youtube.html' ) : $this->fixture( 'ga4.html' );
			}
		);
		$result         = $scanner->run();

		$this->assertSame( [], $result['errors'] );
		$this->assertArrayHasKey( 'ga4', $result['found'] );
		$this->assertArrayHasKey( 'youtube', $result['found'] );
		$this->assertSame( [ 'https://example.test/' ], $result['found']['ga4'] );
		$this->assertSame( [ 'https://example.test/p7/' ], $result['found']['youtube'] );
		foreach ( $result['found'] as $urls ) {
			foreach ( $urls as $url ) {
				$this->assertStringNotContainsString( 'agc_scan', $url, 'reported URLs are clean' );
			}
		}
	}

	public function test_scan_reports_fetch_errors_without_failing() {
		$this->post_ids = [ 7 ];
		$result         = $this->scanner(
			function ( $url ) {
				return false !== strpos( $url, '/p7/' ) ? null : $this->fixture( 'ga4.html' );
			}
		)->run();

		$this->assertArrayHasKey( 'ga4', $result['found'] );
		$this->assertCount( 1, $result['errors'] );
		$this->assertStringContainsString( 'https://example.test/p7/', $result['errors'][0] );
		$this->assertStringNotContainsString( 'agc_scan', $result['errors'][0] );
	}

	public function test_scan_reports_throwing_fetch_without_leaking_message() {
		$result = $this->scanner(
			static function () {
				throw new \RuntimeException( 'secret internals' );
			}
		)->run();

		$this->assertCount( 1, $result['errors'] );
		$this->assertStringNotContainsString( 'secret internals', $result['errors'][0] );
	}

	public function test_scan_caps_at_21_urls() {
		$this->post_ids = range( 1, 40 );
		$scanner        = $this->scanner( static function () { return ''; } );
		$this->assertCount( 21, $scanner->urls() );
		$this->assertSame( 'https://example.test/', $scanner->urls()[0] );
	}

	public function test_urls_are_deduplicated() {
		Functions\when( 'get_permalink' )->justReturn( 'https://example.test/' );
		$this->post_ids = [ 1, 2 ];
		$this->assertSame( [ 'https://example.test/' ], $this->scanner( static function () { return ''; } )->urls() );
	}

	public function test_scan_detects_inline_img_and_link_sources() {
		$html   = '<html><body><img src="https://www.facebook.com/tr?id=1&ev=PageView"><link rel="preconnect" href="https://www.googletagmanager.com/gtag/js?id=G-1"></body></html>';
		$result = $this->scanner( static function () use ( $html ) { return $html; } )->run();
		$this->assertArrayHasKey( 'meta-pixel', $result['found'] );
		$this->assertArrayHasKey( 'ga4', $result['found'] );
	}

	public function test_scan_detects_lazy_loader_source_attributes() {
		foreach ( [ 'data-rocket-src', 'data-src', 'data-lazy-src' ] as $attr ) {
			$html   = '<html><body><script type="rocketlazyloadscript" ' . $attr . '="https://www.googletagmanager.com/gtag/js?id=G-1"></script>'
				. '<iframe ' . $attr . "='https://www.youtube.com/embed/abc'></iframe></body></html>";
			$result = $this->scanner( static function () use ( $html ) { return $html; } )->run();
			$this->assertArrayHasKey( 'ga4', $result['found'], $attr . ' on a script' );
			$this->assertArrayHasKey( 'youtube', $result['found'], $attr . ' on an iframe' );
		}
	}

	public function test_scan_token_disables_rewriting_once() {
		$this->options['agc_settings'] = [ 'enabled' => true ];
		Functions\when( 'is_admin' )->justReturn( false );
		Functions\when( 'wp_doing_ajax' )->justReturn( false );
		Functions\when( 'is_feed' )->justReturn( false );
		Functions\when( 'is_customize_preview' )->justReturn( false );
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'is_user_logged_in' )->justReturn( false );
		Functions\when( 'headers_list' )->justReturn( [ 'Content-Type: text/html' ] );
		Functions\when( 'et_core_is_fb_enabled' )->justReturn( false );
		Functions\when( 'get_query_var' )->justReturn( '' );

		$seen = [];
		$this->scanner(
			function ( $url ) use ( &$seen ) {
				parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
				$this->assertSame( '1', $query['agc_scan'] );
				$_GET   = $query;
				$seen[] = Exclusions::should_rewrite();
				$_GET   = [ 'agc_scan' => '1', 'agc_scan_token' => 'wrong' ];
				$seen[] = Exclusions::should_rewrite();
				$_GET   = [];
				return '';
			}
		)->run();

		$this->assertSame( [ false, true ], $seen, 'valid token skips rewriting; wrong token does not' );
		$this->assertArrayNotHasKey( 'agc_scan_token', $this->transients, 'token deleted at end of run' );

		$_GET = [ 'agc_scan' => '1', 'agc_scan_token' => 'anything' ];
		$this->assertTrue( Exclusions::should_rewrite(), 'no token stored: scan params are ignored' );
	}

	public function test_http_fetch_sends_no_cache_headers_and_cache_busting_nonce() {
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
		Functions\when( 'wp_remote_retrieve_body' )->justReturn( 'ok' );
		$calls = [];
		Functions\when( 'wp_remote_get' )->alias(
			static function ( $url, $args ) use ( &$calls ) {
				$calls[] = [ $url, $args ];
				return [];
			}
		);
		$this->assertSame( 'ok', Scanner::http_fetch( 'https://EXAMPLE.test/a/?agc_scan=1' ) );
		Scanner::http_fetch( 'https://EXAMPLE.test/a/?agc_scan=1' );
		$this->assertSame( 'no-cache', $calls[0][1]['headers']['Cache-Control'] );
		$this->assertSame( 'no-cache', $calls[0][1]['headers']['Pragma'] );
		$this->assertSame( 3, $calls[0][1]['redirection'] );
		$this->assertFalse( $calls[0][1]['sslverify'], 'same host compared case-insensitively' );
		$this->assertStringContainsString( 'agc_scan_nonce=', $calls[0][0] );
		$this->assertNotSame( $calls[0][0], $calls[1][0], 'nonce differs per request' );
	}
}
