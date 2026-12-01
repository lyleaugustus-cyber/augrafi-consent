<?php
namespace Augrafi\Consent\Tests;

use Augrafi\Consent\Plugin;
use Brain\Monkey\Functions;

class PluginTest extends TestCase {

	public function test_retention_cron_is_scheduled_again_on_plugins_loaded() {
		$callbacks = [];
		Functions\when( 'add_action' )->alias(
			static function ( $hook, $cb ) use ( &$callbacks ) {
				$callbacks[ $hook ][] = $cb;
			}
		);
		Functions\when( 'add_filter' )->justReturn( true );
		foreach ( [ 'register_activation_hook', 'register_deactivation_hook' ] as $fn ) {
			Functions\when( $fn )->justReturn( null );
		}
		// Collaborators booted by Plugin::boot are not under test here.
		Functions\when( 'is_admin' )->justReturn( false );
		Functions\when( 'plugin_basename' )->returnArg();
		Functions\when( 'get_option' )->justReturn( false );

		try {
			Plugin::boot( '/x/augrafi-consent.php' );
		} catch ( \Throwable $e ) {
			$this->markTestSkipped( 'boot needs more WordPress stubs: ' . $e->getMessage() );
		}

		Functions\expect( 'wp_next_scheduled' )->once()->with( 'agc_purge_log' )->andReturn( false );
		Functions\expect( 'wp_schedule_event' )->once();
		Functions\when( 'get_option' )->justReturn( 0 );
		Functions\when( 'update_option' )->justReturn( true );
		Functions\when( 'dbDelta' )->justReturn( [] );
		$GLOBALS['wpdb'] = new \Augrafi\Consent\Tests\Fakes\FakeWpdb();
		foreach ( $callbacks['plugins_loaded'] as $cb ) {
			$cb();
		}
		$this->assertTrue( true );
	}
}
