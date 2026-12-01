<?php
namespace Augrafi\Consent\Tests\Consent;

use Augrafi\Consent\Consent\ConsentCookie;
use Augrafi\Consent\Services\ServiceLibrary;
use Augrafi\Consent\Settings\Settings;
use Augrafi\Consent\Tests\TestCase;

class ConsentCookieTest extends TestCase {

	private function state( array $overrides = [] ): array {
		return array_merge(
			[
				'id'  => '3f2b8c1e-5d4a-4e6f-9a7b-1c2d3e4f5a6b',
				'v'   => 2,
				't'   => time() - 60,
				's'   => [ 'ga4' => 1, 'gtm' => 1, 'youtube' => 0 ],
				'm'   => 'custom',
				'gpc' => 0,
				'am'  => [ 'ga4' ],
			],
			$overrides
		);
	}

	private function raw( array $state ): string {
		return rawurlencode( json_encode( $state ) );
	}

	private function library( array $overrides = [] ): ServiceLibrary {
		$settings = array_merge( Settings::defaults(), $overrides );
		$this->options[ Settings::OPTION ] = $settings;
		return new ServiceLibrary( $settings );
	}

	public function test_parse_valid_cookie() {
		$state  = $this->state();
		$parsed = ConsentCookie::parse( $this->raw( $state ), 2, 12 );
		$this->assertSame( $state, $parsed );
		// A value PHP has already URL-decoded parses too.
		$this->assertSame( $state, ConsentCookie::parse( json_encode( $state ), 2, 12 ) );
	}

	public function test_parse_rejects_garbage() {
		$old = error_reporting( E_ALL );
		$this->assertNull( ConsentCookie::parse( null, 2, 12 ) );
		$this->assertNull( ConsentCookie::parse( '', 2, 12 ) );
		$this->assertNull( ConsentCookie::parse( 'not json at all', 2, 12 ) );
		$this->assertNull( ConsentCookie::parse( '%7Bbroken', 2, 12 ) );
		$this->assertNull( ConsentCookie::parse( '[1,2,3]', 2, 12 ) );
		$this->assertNull( ConsentCookie::parse( '"str"', 2, 12 ) );
		$no_s = $this->state();
		unset( $no_s['s'] );
		$this->assertNull( ConsentCookie::parse( json_encode( $no_s ), 2, 12 ) );
		$this->assertNull( ConsentCookie::parse( json_encode( $this->state( [ 's' => 'x' ] ) ), 2, 12 ) );
		$this->assertNull( ConsentCookie::parse( json_encode( $this->state( [ 't' => 'soon' ] ) ), 2, 12 ) );
		$this->assertNull( ConsentCookie::parse( str_repeat( 'a', 5000 ), 2, 12 ) );
		$this->assertNull( ConsentCookie::parse( json_encode( $this->state( [ 'id' => str_repeat( 'a', 5000 ) ] ) ), 2, 12 ) );
		error_reporting( $old );
	}

	public function test_parse_rejects_future_timestamp() {
		$this->assertNull( ConsentCookie::parse( json_encode( $this->state( [ 't' => time() + 3 * 86400 ] ) ), 2, 12 ) );
		$this->assertNotNull( ConsentCookie::parse( json_encode( $this->state( [ 't' => time() + 3600 ] ) ), 2, 12 ) );
	}

	public function test_parse_rejects_stale_version() {
		$this->assertNull( ConsentCookie::parse( $this->raw( $this->state( [ 'v' => 1 ] ) ), 2, 12 ) );
	}

	public function test_parse_rejects_expired() {
		$old = $this->state( [ 't' => time() - 13 * 30 * 86400 ] );
		$this->assertNull( ConsentCookie::parse( $this->raw( $old ), 2, 12 ) );
		$this->assertNotNull( ConsentCookie::parse( $this->raw( $old ), 2, 12 + 1 + 1 ) );
	}

	public function test_has_service() {
		$lib   = $this->library();
		$state = $this->state();
		$this->assertTrue( ConsentCookie::has( $state, 'ga4', $lib ) );
		$this->assertFalse( ConsentCookie::has( $state, 'youtube', $lib ) );
		$this->assertFalse( ConsentCookie::has( $state, 'hotjar', $lib ), 'absent from s means off' );
	}

	public function test_has_category_requires_all_services() {
		$lib   = $this->library( [ 'services_hidden' => [ 'clarity', 'hotjar' ] ] );
		$state = $this->state( [ 's' => [ 'ga4' => 1, 'gtm' => 1 ] ] );
		$this->assertFalse( ConsentCookie::has( $state, 'analytics', $lib ), 'hidden services count: a category is granted only when every service is on' );
		$state['s']['clarity'] = 1;
		$state['s']['hotjar']  = 1;
		$this->assertTrue( ConsentCookie::has( $state, 'analytics', $lib ) );
		$state['s']['gtm'] = 0;
		$this->assertFalse( ConsentCookie::has( $state, 'analytics', $lib ) );
		$this->assertFalse( ConsentCookie::has( $state, 'marketing', $lib ) );
	}

	public function test_category_with_no_visible_services_is_false() {
		$lib = $this->library();
		$this->assertFalse( ConsentCookie::has( $this->state(), 'preferences', $lib ) );
	}

	public function test_necessary_always_true() {
		$lib = $this->library();
		$this->assertTrue( ConsentCookie::has( $this->state( [ 's' => [] ] ), 'necessary', $lib ) );
		$this->assertTrue( ConsentCookie::has( $this->state( [ 's' => [] ] ), 'recaptcha', $lib ) );
		$lib = $this->library( [ 'services_necessary' => [ 'youtube' => true ] ] );
		$this->assertTrue( ConsentCookie::has( $this->state( [ 's' => [] ] ), 'youtube', $lib ) );
	}

	public function test_unknown_service_false() {
		$lib = $this->library();
		$this->assertFalse( ConsentCookie::has( $this->state( [ 's' => [ 'nope' => 1 ] ] ), 'nope', $lib ) );
		$this->assertFalse( ConsentCookie::has( $this->state(), 'bogus-category', $lib ) );
	}
}

