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
}
