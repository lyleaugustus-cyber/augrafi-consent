<?php
namespace Augrafi\Consent\Tests\Admin;

use Augrafi\Consent\Admin\Menu;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Functions;

class MenuTest extends TestCase {

	public function test_agency_pages_hidden_from_client_admins_while_agency_mode_is_on() {
		$slugs = array_keys( Menu::pages( false ) );
		$this->assertSame( [ 'agc', 'agc-wizard', 'agc-style', 'agc-text', 'agc-log' ], $slugs );
	}

	public function test_all_pages_listed_for_agency_users() {
		$pages = Menu::pages( true );
		$this->assertSame( [ 'agc', 'agc-wizard', 'agc-style', 'agc-text', 'agc-log', 'agc-advanced', 'agc-agency' ], array_keys( $pages ) );
		$this->assertSame( 'style', $pages['agc-style']['page'] );
	}

	public function test_advanced_pages_visible_when_agency_mode_is_off() {
		Functions\when( 'get_current_user_id' )->justReturn( 5 );
		$this->options['agc_settings'] = [ 'agency_mode' => false ];
		$this->assertTrue( Menu::show_agency_pages() );
	}

	public function test_advanced_pages_hidden_for_non_agency_user_when_agency_mode_is_on() {
		Functions\when( 'get_current_user_id' )->justReturn( 5 );
		$this->options['agc_settings'] = [ 'agency_mode' => true, 'agency_users' => [ 1 ] ];
		$this->assertFalse( Menu::show_agency_pages() );
		$this->options['agc_settings']['agency_users'] = [ 5 ];
		$this->assertTrue( Menu::show_agency_pages() );
	}

	public function test_agency_screen_only_for_agency_users_even_when_agency_mode_is_off() {
		$slugs = array_keys( Menu::pages( true, false ) );
		$this->assertContains( 'agc-advanced', $slugs );
		$this->assertNotContains( 'agc-agency', $slugs );
	}
}
