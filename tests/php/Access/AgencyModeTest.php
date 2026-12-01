<?php
namespace Augrafi\Consent\Tests\Access;

use Augrafi\Consent\Access\AgencyMode;
use Augrafi\Consent\Settings\Settings;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Functions;

class AgencyModeTest extends TestCase {

	/** @var int[] User ids that currently have manage_options. */
	private $admins = [];

	protected function set_up() {
		parent::set_up();
		Functions\when( 'user_can' )->alias(
			function ( $id, $cap ) {
				return 'manage_options' === $cap && in_array( (int) $id, $this->admins, true );
			}
		);
		Functions\when( 'current_user_can' )->alias(
			function ( $cap ) {
				return 'manage_options' === $cap && in_array( $this->current_user, $this->admins, true );
			}
		);
		Functions\when( 'get_current_user_id' )->alias(
			function () {
				return $this->current_user;
			}
		);
	}

	/** @var int */
	private $current_user = 0;

	public function test_activator_becomes_agency_user() {
		$this->current_user = 5;
		AgencyMode::on_activation();
		$this->assertSame( [ 5 ], Settings::get()['agency_users'] );
	}

	public function test_activation_keeps_existing_agency_users() {
		$this->options['agc_settings'] = [ 'agency_users' => [ 2 ] ];
		$this->current_user            = 5;
		AgencyMode::on_activation();
		$this->assertSame( [ 2 ], Settings::get()['agency_users'] );
	}

	public function test_activation_without_user_adds_nobody() {
		$this->current_user = 0;
		AgencyMode::on_activation();
		$this->assertSame( [], Settings::get()['agency_users'] );
	}

	public function test_is_agency_user() {
		$this->options['agc_settings'] = [ 'agency_users' => [ 2, 9 ] ];
		$this->assertTrue( AgencyMode::is_agency_user( 9 ) );
		$this->assertFalse( AgencyMode::is_agency_user( 3 ) );
		$this->assertFalse( AgencyMode::is_agency_user( 0 ) );
	}

	public function test_restricted_lists() {
		$this->assertSame( [ 'custom_rules', 'services_necessary', 'consent_mode', 'disable_for_admins', 'agency_mode', 'agency_users', 'delete_data_on_uninstall' ], AgencyMode::restricted_settings() );
		$this->assertSame( [ 'custom_css' ], AgencyMode::restricted_style() );
	}

	public function test_filter_removes_restricted_keys_for_non_agency_when_mode_on() {
		$this->options['agc_settings'] = [ 'agency_mode' => true, 'agency_users' => [ 1 ] ];
		$out = AgencyMode::filter_for_user( [ 'consent_mode' => 'advanced', 'enabled' => true ], AgencyMode::restricted_settings(), 2 );
		$this->assertSame( [ 'enabled' => true ], $out );
	}

	public function test_filter_keeps_everything_for_agency_user() {
		$this->options['agc_settings'] = [ 'agency_mode' => true, 'agency_users' => [ 1 ] ];
		$data = [ 'consent_mode' => 'advanced', 'enabled' => true ];
		$this->assertSame( $data, AgencyMode::filter_for_user( $data, AgencyMode::restricted_settings(), 1 ) );
	}

	public function test_agency_mode_off_shows_all() {
		$this->options['agc_settings'] = [ 'agency_mode' => false, 'agency_users' => [ 1 ] ];
		$data = [ 'consent_mode' => 'advanced', 'custom_rules' => [], 'enabled' => true ];
		$this->assertSame( $data, AgencyMode::filter_for_user( $data, AgencyMode::restricted_settings(), 2 ) );
	}

	public function test_filter_for_write_always_locks_agency_keys_for_non_agency() {
		$this->options['agc_settings'] = [ 'agency_mode' => false, 'agency_users' => [ 1 ] ];
		$out = AgencyMode::filter_for_write( [ 'agency_mode' => true, 'agency_users' => [ 2 ], 'consent_mode' => 'advanced' ], AgencyMode::restricted_settings(), 2 );
		$this->assertSame( [ 'consent_mode' => 'advanced' ], $out );
	}

	public function test_claim_only_when_no_agency_admin_left() {
		$this->options['agc_settings'] = [ 'agency_users' => [ 1, 2 ] ];
		$this->admins                  = [ 1 ];
		$this->assertFalse( AgencyMode::can_claim() );

		// User 1 is demoted, user 2 was deleted: nobody left.
		$this->admins = [ 3 ];
		$this->assertTrue( AgencyMode::can_claim() );
	}

	public function test_can_claim_when_list_empty() {
		$this->assertTrue( AgencyMode::can_claim() );
	}

	public function test_claim_adds_user_and_logs() {
		$this->options['agc_settings'] = [ 'agency_users' => [ 1 ] ];
		$this->admins                  = [ 3 ];
		$this->current_user            = 3;
		AgencyMode::claim( 3 );
		$this->assertSame( [ 1, 3 ], Settings::get()['agency_users'] );
		$log = $this->options['agc_agency_claims'];
		$this->assertCount( 1, $log );
		$this->assertSame( 3, $log[0]['user_id'] );
		$this->assertArrayHasKey( 'time', $log[0] );
	}

	public function test_claim_refused_while_an_agency_admin_exists() {
		$this->options['agc_settings'] = [ 'agency_users' => [ 1 ] ];
		$this->admins                  = [ 1, 3 ];
		$this->expectException( \RuntimeException::class );
		AgencyMode::claim( 3 );
	}

	public function test_claim_refused_without_manage_options() {
		$this->admins = [];
		$this->expectException( \RuntimeException::class );
		AgencyMode::claim( 4 );
	}
}
