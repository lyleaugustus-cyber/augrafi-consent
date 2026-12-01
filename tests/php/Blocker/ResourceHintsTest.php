<?php
namespace Augrafi\Consent\Tests\Blocker;

use Augrafi\Consent\Blocker\ResourceHints;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Functions;

class ResourceHintsTest extends TestCase {

	protected function set_up() {
		parent::set_up();
		$this->options['agc_settings'] = [ 'enabled' => true ];
		foreach ( [ 'is_admin', 'wp_doing_ajax', 'is_feed', 'is_customize_preview', 'current_user_can', 'is_user_logged_in', 'et_core_is_fb_enabled' ] as $fn ) {
			Functions\when( $fn )->justReturn( false );
		}
		Functions\when( 'headers_list' )->justReturn( [ 'Content-Type: text/html' ] );
		Functions\when( 'get_query_var' )->justReturn( '' );
	}

	public function test_tracker_hosts_are_removed_from_dns_prefetch_and_preconnect() {
		$urls = [ '//www.googletagmanager.com', 'https://connect.facebook.net', '//fonts.gstatic.com', [ 'href' => 'https://www.youtube.com', 'crossorigin' => 'anonymous' ], [ 'href' => '//cdn.example.com' ] ];
		foreach ( [ 'dns-prefetch', 'preconnect' ] as $relation ) {
			$out = ResourceHints::filter( $urls, $relation );
			$this->assertSame( [ '//fonts.gstatic.com', [ 'href' => '//cdn.example.com' ] ], array_values( $out ), $relation );
		}
	}

	public function test_other_relation_types_are_untouched() {
		$urls = [ '//www.googletagmanager.com' ];
		$this->assertSame( $urls, ResourceHints::filter( $urls, 'prerender' ) );
	}

	public function test_nothing_changes_when_the_banner_is_off() {
		$this->options['agc_settings'] = [ 'enabled' => false ];
		$urls = [ '//www.googletagmanager.com' ];
		$this->assertSame( $urls, ResourceHints::filter( $urls, 'dns-prefetch' ) );
	}

	public function test_advanced_consent_mode_keeps_google_hints() {
		$this->options['agc_settings']['consent_mode'] = 'advanced';
		$out = ResourceHints::filter( [ '//www.googletagmanager.com', '//connect.facebook.net' ], 'dns-prefetch' );
		$this->assertSame( [ '//www.googletagmanager.com' ], array_values( $out ) );
	}
}
