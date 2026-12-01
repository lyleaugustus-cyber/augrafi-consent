<?php
namespace Augrafi\Consent\Tests\Settings;

use Augrafi\Consent\Settings\Settings;
use Augrafi\Consent\Tests\TestCase;

class SettingsTest extends TestCase {

	public function test_defaults_returned_when_option_missing() {
		$s = Settings::get();
		$this->assertSame( 12, $s['consent_months'] );
		$this->assertFalse( $s['enabled'] );
		$this->assertSame( 'basic', $s['consent_mode'] );
		$this->assertTrue( $s['agency_mode'] );
	}

	public function test_update_clamps_consent_months() {
		$this->assertSame( 1, Settings::update( [ 'consent_months' => 0 ] )['consent_months'] );
		$this->assertSame( 12, Settings::update( [ 'consent_months' => 24 ] )['consent_months'] );
	}

	public function test_update_rejects_unknown_region_and_consent_mode() {
		$s = Settings::update( [ 'regions' => [ 'eu', 'mars' ], 'consent_mode' => 'turbo' ] );
		$this->assertSame( [ 'eu' ], $s['regions'] );
		$this->assertSame( 'basic', $s['consent_mode'] );
	}

	public function test_update_ignores_unknown_keys() {
		$s = Settings::update( [ 'bogus' => 'x' ] );
		$this->assertArrayNotHasKey( 'bogus', $s );
		$this->assertArrayNotHasKey( 'bogus', $this->options['agc_settings'] );
	}

	public function test_custom_rule_with_invalid_category_dropped() {
		$s = Settings::update(
			[
				'custom_rules' => [
					[ 'pattern' => 'a.js', 'category' => 'necessary', 'name' => 'A' ],
					[ 'pattern' => 'b.js', 'category' => 'analytics', 'name' => 'B' ],
					[ 'pattern' => 'c.js', 'category' => 'x', 'name' => 'C' ],
				],
			]
		);
		$this->assertCount( 2, $s['custom_rules'] );
		$this->assertSame( [ 'necessary', 'analytics' ], array_column( $s['custom_rules'], 'category' ) );
	}

	public function test_bump_policy_version_increments() {
		$this->assertSame( 1, Settings::get()['policy_version'] );
		$this->assertSame( 2, Settings::bump_policy_version() );
		$this->assertSame( 2, Settings::get()['policy_version'] );
	}

	public function test_services_change_bumps_policy_version() {
		$s = Settings::update( [ 'services_hidden' => [ 'ga' ] ] );
		$this->assertSame( 2, $s['policy_version'] );
		$s = Settings::update( [ 'services_hidden' => [ 'ga' ] ] );
		$this->assertSame( 2, $s['policy_version'] );
		$s = Settings::update( [ 'services_necessary' => [ 'x' => 'needed' ] ] );
		$this->assertSame( 3, $s['policy_version'] );
		$s = Settings::update( [ 'custom_rules' => [ [ 'pattern' => 'a.js', 'category' => 'marketing', 'name' => 'A' ] ] ] );
		$this->assertSame( 4, $s['policy_version'] );
		$s = Settings::update( [ 'texts' => [ 'title' => 'Hello' ] ] );
		$this->assertSame( 4, $s['policy_version'] );
		$this->assertSame( 'Hello', $s['texts']['title'] );
	}

	public function test_custom_rule_with_non_scalar_pattern_or_name_dropped() {
		$s = Settings::update(
			[
				'custom_rules' => [
					[ 'pattern' => [ 'x.js' ], 'category' => 'marketing', 'name' => 'A' ],
					[ 'pattern' => 'good.js', 'category' => 'marketing', 'name' => [ 'B' ] ],
					[ 'pattern' => 'ok.js', 'category' => 'marketing', 'name' => 'C' ],
				],
			]
		);
		$this->assertSame( [ 'ok.js' ], array_column( $s['custom_rules'], 'pattern' ) );
	}

	public function test_custom_rule_pattern_is_trimmed() {
		$s = Settings::update( [ 'custom_rules' => [ [ 'pattern' => "  tracker.js \n", 'category' => 'analytics' ] ] ] );
		$this->assertSame( 'tracker.js', $s['custom_rules'][0]['pattern'] );
	}

	public function test_custom_rule_pattern_shorter_than_four_chars_dropped() {
		$s = Settings::update(
			[
				'custom_rules' => [
					[ 'pattern' => 'a', 'category' => 'marketing' ],
					[ 'pattern' => ' .js ', 'category' => 'marketing' ],
					[ 'pattern' => 'abc', 'category' => 'marketing' ],
					[ 'pattern' => 'abcd', 'category' => 'marketing' ],
				],
			]
		);
		$this->assertSame( [ 'abcd' ], array_column( $s['custom_rules'], 'pattern' ) );
	}

	public function test_empty_text_falls_back_to_default() {
		$s = Settings::update( [ 'texts' => [ 'accept' => '   ', 'reject' => '', 'title' => 'Hi' ] ] );
		$defaults = Settings::default_texts();
		$this->assertSame( $defaults['accept'], $s['texts']['accept'] );
		$this->assertSame( $defaults['reject'], $s['texts']['reject'] );
		$this->assertSame( 'Hi', $s['texts']['title'] );
	}

	public function test_stored_empty_text_falls_back_to_default_on_read() {
		$this->options['agc_settings'] = [ 'texts' => [ 'save' => '' ] ];
		$this->assertSame( Settings::default_texts()['save'], Settings::get()['texts']['save'] );
	}

	public function test_policy_version_is_int_on_read() {
		$this->options['agc_settings'] = [ 'policy_version' => '7' ];
		$this->assertSame( 7, Settings::get()['policy_version'] );
		$this->assertSame( 8, Settings::bump_policy_version() );
	}
}
