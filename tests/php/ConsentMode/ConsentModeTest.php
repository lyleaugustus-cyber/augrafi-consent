<?php
namespace Augrafi\Consent\Tests\ConsentMode;

use Augrafi\Consent\ConsentMode\ConsentMode;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Functions;

class ConsentModeTest extends TestCase {

	protected function set_up() {
		parent::set_up();
		Functions\when( 'wp_json_encode' )->alias(
			static function ( $v ) {
				return json_encode( $v );
			}
		);
		foreach ( [ 'is_admin', 'wp_doing_ajax', 'is_feed', 'is_customize_preview', 'current_user_can', 'is_user_logged_in', 'et_core_is_fb_enabled' ] as $fn ) {
			Functions\when( $fn )->justReturn( false );
		}
		Functions\when( 'headers_list' )->justReturn( [ 'Content-Type: text/html' ] );
		Functions\when( 'get_query_var' )->justReturn( '' );
		$this->options['agc_settings'] = [ 'enabled' => true ];
	}

	/** @return array<string,mixed> */
	private function defaults_from_script(): array {
		$script = ConsentMode::head_script();
		$this->assertSame( 1, preg_match( "/gtag\('consent','default',(\{.*?\})\)/", $script, $m ) );
		return json_decode( $m[1], true );
	}

	public function test_head_script_denies_all_but_security() {
		$d = $this->defaults_from_script();
		foreach ( [ 'ad_storage', 'ad_user_data', 'ad_personalization', 'analytics_storage', 'functionality_storage', 'personalization_storage' ] as $k ) {
			$this->assertSame( 'denied', $d[ $k ], $k );
		}
		$this->assertSame( 'granted', $d['security_storage'] );
	}

	public function test_wait_for_update_500() {
		$this->assertSame( 500, $this->defaults_from_script()['wait_for_update'] );
	}

	public function test_script_defines_datalayer_and_is_marked_skip() {
		$script = ConsentMode::head_script();
		$this->assertStringContainsString( 'id="agc-consent-mode"', $script );
		$this->assertStringContainsString( 'data-agc-skip', $script );
		$this->assertStringContainsString( 'window.dataLayer=window.dataLayer||[]', $script );
		$this->assertStringContainsString( 'function gtag(){dataLayer.push(arguments)}', $script );
		$this->assertStringStartsWith( '<script', $script );
		$this->assertStringEndsWith( '</script>', $script );
	}

	public function test_print_outputs_script_only_when_rewriting() {
		ob_start();
		ConsentMode::print_head_script();
		$this->assertStringContainsString( 'agc-consent-mode', (string) ob_get_clean() );

		Functions\when( 'is_admin' )->justReturn( true );
		ob_start();
		ConsentMode::print_head_script();
		$this->assertSame( '', ob_get_clean() );
	}
}
