<?php
namespace Augrafi\Consent\Tests\Frontend;

use Augrafi\Consent\Frontend\Shortcodes;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Functions;

class ShortcodesTest extends TestCase {

	protected function set_up() {
		parent::set_up();
		Functions\when( 'shortcode_atts' )->alias(
			static function ( $defaults, $atts ) {
				return array_merge( $defaults, array_intersect_key( (array) $atts, $defaults ) );
			}
		);
		Functions\when( 'esc_url' )->returnArg();
	}

	public function test_registers_three_shortcodes() {
		$names = [];
		Functions\when( 'add_shortcode' )->alias(
			static function ( $tag ) use ( &$names ) {
				$names[] = $tag;
			}
		);
		Shortcodes::register();
		$this->assertSame( [ 'agc_preferences_link', 'agc_do_not_sell_link', 'agc_cookie_declaration' ], $names );
	}

	public function test_preferences_link_uses_text_attribute() {
		$this->assertSame( '<a href="#" class="agc-preferences-link" data-agc-open>Cookies</a>', Shortcodes::preferences_link( [ 'text' => 'Cookies' ] ) );
		$this->assertStringContainsString( '>Preferences</a>', Shortcodes::preferences_link( '' ) );
	}

	public function test_do_not_sell_hidden_without_us_region() {
		$this->options['agc_settings'] = [ 'regions' => [ 'eu' ] ];
		$this->assertSame( '', Shortcodes::do_not_sell_link( [] ) );
	}

	public function test_do_not_sell_shown_with_us_region() {
		$this->options['agc_settings'] = [ 'regions' => [ 'eu', 'us' ] ];
		$html                          = Shortcodes::do_not_sell_link( [] );
		$this->assertSame( '<a href="#" class="agc-dns-link" data-agc-open="dns">Do not sell or share my personal information</a>', $html );
		$this->assertStringContainsString( '>Opt out</a>', Shortcodes::do_not_sell_link( [ 'text' => 'Opt out' ] ) );
	}

	public function test_declaration_excludes_hidden_services() {
		$this->options['agc_settings'] = [ 'services_hidden' => [ 'ga4' ] ];
		$html                          = Shortcodes::cookie_declaration();
		$this->assertStringNotContainsString( 'Google Analytics', $html );
		$this->assertStringContainsString( 'YouTube', $html );
	}

	public function test_declaration_groups_by_category_and_lists_details() {
		$html = Shortcodes::cookie_declaration();
		$this->assertLessThan( strpos( $html, '<h3>Marketing</h3>' ), strpos( $html, '<h3>Analytics</h3>' ) );
		$this->assertStringContainsString( '<table class="agc-declaration"', $html );
		$this->assertStringContainsString( '_ga', $html );
		$this->assertStringContainsString( 'rel="noopener"', $html );
		$this->assertStringContainsString( 'target="_blank"', $html );
		$this->assertStringContainsString( 'https://policies.google.com/privacy', $html );
	}

	public function test_declaration_uses_overridden_category_and_escapes_custom_rules() {
		$this->options['agc_settings'] = [
			'services_necessary' => [ 'ga4' => 'needed' ],
			'custom_rules'       => [ [ 'pattern' => 'evil-tracker.js', 'category' => 'analytics', 'name' => '<script>x</script>' ] ],
		];
		$html = Shortcodes::cookie_declaration();
		$this->assertStringNotContainsString( '<script>x', $html );
		$this->assertStringContainsString( '&lt;script&gt;x', $html );
		// GA4 now sits in the Necessary table, which comes first.
		$this->assertLessThan( strpos( $html, '<h3>Analytics</h3>' ), strpos( $html, 'Google Analytics' ) );
	}

	public function test_link_text_attributes_are_escaped() {
		$this->options['agc_settings'] = [ 'regions' => [ 'us' ] ];
		$evil                          = '"><script>alert(1)</script>';
		foreach ( [ Shortcodes::preferences_link( [ 'text' => $evil ] ), Shortcodes::do_not_sell_link( [ 'text' => $evil ] ) ] as $html ) {
			$this->assertStringNotContainsString( '<script>', $html );
			$this->assertStringContainsString( '&lt;script&gt;', $html );
		}
	}
}
