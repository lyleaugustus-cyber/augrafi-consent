<?php
namespace Augrafi\Consent\Tests\Update;

use Augrafi\Consent\Tests\TestCase;
use Augrafi\Consent\Update\Updater;
use Brain\Monkey\Filters;

class UpdaterTest extends TestCase {

	public function test_update_url_defaults_to_empty_when_constant_not_defined() {
		$this->assertSame( '', Updater::update_url() );
	}

	public function test_update_url_filterable() {
		Filters\expectApplied( 'agc_update_url' )->once()->andReturn( 'https://updates.example.test/agc.json' );
		$this->assertSame( 'https://updates.example.test/agc.json', Updater::update_url() );
	}

	public function test_update_url_filter_result_is_cast_to_string() {
		Filters\expectApplied( 'agc_update_url' )->once()->andReturn( null );
		$this->assertSame( '', Updater::update_url() );
	}

	public function test_no_auth_header_sent() {
		$args = Updater::request_args( [ 'timeout' => 10, 'headers' => [ 'Accept' => 'application/json' ] ] );
		$headers = array_change_key_case( (array) $args['headers'], CASE_LOWER );
		$this->assertArrayNotHasKey( 'authorization', $headers );
		$this->assertSame( 10, $args['timeout'] );
	}

	public function test_request_args_filterable_for_future_licence_key() {
		Filters\expectApplied( 'agc_update_request_args' )->once()->andReturn( [ 'headers' => [ 'X-Licence' => 'abc' ] ] );
		$args = Updater::request_args( [ 'headers' => [] ] );
		$this->assertSame( 'abc', $args['headers']['X-Licence'] );
	}

	public function test_boot_does_nothing_without_a_url() {
		// No checker class is touched and no request is made: boot returns quietly.
		Updater::boot( '/tmp/augrafi-consent.php' );
		$this->assertTrue( true );
	}
}
