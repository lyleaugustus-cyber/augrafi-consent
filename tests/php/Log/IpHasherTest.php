<?php
namespace Augrafi\Consent\Tests\Log;

use Augrafi\Consent\Log\IpHasher;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Functions;

class IpHasherTest extends TestCase {

	protected function set_up() {
		parent::set_up();
		Functions\when( 'wp_salt' )->justReturn( 'salt-value' );
	}

	public function test_ip_hash_stable_and_16_chars() {
		$a = IpHasher::hash( '203.0.113.7' );
		$this->assertSame( 16, strlen( $a ) );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{16}$/', $a );
		$this->assertSame( $a, IpHasher::hash( '203.0.113.7' ) );
		$this->assertNotSame( $a, IpHasher::hash( '203.0.113.8' ) );
		$this->assertSame( substr( hash_hmac( 'sha256', '203.0.113.7', 'salt-valueagc' ), 0, 16 ), $a );
	}
}
