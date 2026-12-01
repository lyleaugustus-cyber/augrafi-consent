<?php
namespace Augrafi\Consent\Tests\Rest;

use Augrafi\Consent\Log\IpHasher;
use Augrafi\Consent\Log\LogRepository;
use Augrafi\Consent\Rest\ConsentController;
use Augrafi\Consent\Services\ServiceLibrary;
use Augrafi\Consent\Settings\Settings;
use Augrafi\Consent\Tests\Fakes\FakeWpdb;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Functions;

class ConsentControllerTest extends TestCase {

	const UUID = '3f2b8c1e-5d4a-4e6f-9a7b-1c2d3e4f5a6b';

	/** @var FakeWpdb */
	private $db;
	/** @var ConsentController */
	private $controller;
	/** @var array<string,mixed> */
	private $transients = [];
	/** @var array<string,int> */
	private $transient_ttl = [];

	protected function set_up() {
		parent::set_up();
		Functions\when( 'wp_salt' )->justReturn( 'salt-value' );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'get_transient' )->alias(
			function ( $key ) {
				return array_key_exists( $key, $this->transients ) ? $this->transients[ $key ] : false;
			}
		);
		Functions\when( 'set_transient' )->alias(
			function ( $key, $value, $ttl = 0 ) {
				$this->transients[ $key ]    = $value;
				$this->transient_ttl[ $key ] = $ttl;
				return true;
			}
		);
		$this->options['agc_settings'] = [ 'policy_version' => 2 ];
		$this->db                      = new FakeWpdb();
		$this->controller              = new ConsentController(
			new LogRepository( $this->db ),
			new ServiceLibrary( Settings::defaults() )
		);
		$_SERVER['REMOTE_ADDR']     = '203.0.113.7';
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';
	}

	protected function tear_down() {
		unset( $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT'] );
		parent::tear_down();
	}

	private function payload( array $o = [] ): array {
		return array_merge(
			[
				'id'   => self::UUID,
				'v'    => 2,
				'm'    => 'custom',
				's'    => [ 'ga4' => 1, 'youtube' => 0 ],
				'gpc'  => false,
				'path' => '/privacy/',
			],
			$o
		);
	}

	private function request( array $body, string $type = 'application/json' ): \WP_REST_Request {
		$r = new \WP_REST_Request( 'POST', '/agc/v1/consent' );
		$r->set_header( 'Content-Type', $type );
		$r->set_body( json_encode( $body ) );
		return $r;
	}

	private function assertError( $result, string $code, int $status ) {
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $status, $result->get_error_data()['status'] );
	}

	public function test_valid_payload_inserts_row() {
		$res = $this->controller->handle( $this->request( $this->payload() ) );
		$this->assertInstanceOf( \WP_REST_Response::class, $res );
		$this->assertSame( 201, $res->get_status() );
		$this->assertSame( [ 'ok' => true ], $res->get_data() );
		$this->assertCount( 1, $this->db->inserts );
		$data = $this->db->inserts[0][1];
		$this->assertSame( self::UUID, $data['consent_id'] );
		$this->assertSame( 2, $data['policy_version'] );
		$this->assertSame( 'custom', $data['method'] );
		$this->assertSame( '{"ga4":true,"youtube":false}', $data['choices'] );
		$this->assertSame( '/privacy/', $data['path'] );
		$this->assertSame( IpHasher::hash( '203.0.113.7' ), $data['ip_hash'] );
		$this->assertSame( 'Chrome / Windows', $data['ua_family'] );
	}

	public function test_accepts_text_plain_body_from_send_beacon() {
		$res = $this->controller->handle( $this->request( $this->payload(), 'text/plain;charset=UTF-8' ) );
		$this->assertSame( 201, $res->get_status() );
		$this->assertCount( 1, $this->db->inserts );
	}

	public function test_rejects_bad_uuid() {
		foreach ( [ 'nope', '3f2b8c1e-5d4a-1e6f-9a7b-1c2d3e4f5a6b', '', 123 ] as $id ) {
			$this->assertError( $this->controller->handle( $this->request( $this->payload( [ 'id' => $id ] ) ) ), 'agc_invalid_id', 400 );
		}
		$this->assertCount( 0, $this->db->inserts );
	}

	public function test_rejects_unknown_method() {
		foreach ( [ 'gpc', 'bogus', '' ] as $m ) {
			$this->assertError( $this->controller->handle( $this->request( $this->payload( [ 'm' => $m ] ) ) ), 'agc_invalid_method', 400 );
		}
		$this->assertCount( 0, $this->db->inserts );
	}

	public function test_rejects_stale_version() {
		$this->assertError( $this->controller->handle( $this->request( $this->payload( [ 'v' => 1 ] ) ) ), 'agc_stale_version', 400 );
		$this->assertCount( 0, $this->db->inserts );
	}

	public function test_unknown_service_keys_dropped() {
		$this->controller->handle( $this->request( $this->payload( [ 's' => [ 'ga4' => true, 'evil-tracker' => true, '<script>' => 1 ] ] ) ) );
		$this->assertSame( '{"ga4":true}', $this->db->inserts[0][1]['choices'] );
	}

	public function test_invalid_body_rejected() {
		$r = new \WP_REST_Request( 'POST', '/agc/v1/consent' );
		$r->set_body( 'not json' );
		$this->assertError( $this->controller->handle( $r ), 'agc_invalid_body', 400 );
		$this->assertError( $this->controller->handle( $this->request( $this->payload( [ 's' => 'x' ] ) ) ), 'agc_invalid_body', 400 );
	}

	public function test_oversized_body_rejected_with_413() {
		$this->assertError( $this->controller->handle( $this->request( $this->payload( [ 'path' => '/' . str_repeat( 'a', 9000 ) ] ) ) ), 'agc_body_too_large', 413 );
		$this->assertCount( 0, $this->db->inserts );
	}

	public function test_invalid_path_is_logged_as_root() {
		foreach ( [ 'https://evil.test/x', str_repeat( '/a', 200 ), 5 ] as $path ) {
			$this->controller->handle( $this->request( $this->payload( [ 'path' => $path ] ) ) );
		}
		foreach ( $this->db->inserts as $ins ) {
			$this->assertSame( '/', $ins[1]['path'] );
		}
	}

	public function test_forwarded_header_is_ignored_for_ip() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.9';
		$this->controller->handle( $this->request( $this->payload() ) );
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
		$this->assertSame( IpHasher::hash( '203.0.113.7' ), $this->db->inserts[0][1]['ip_hash'] );
	}

	public function test_rate_limited_after_120_by_default() {
		for ( $i = 1; $i <= 120; $i++ ) {
			$res = $this->controller->handle( $this->request( $this->payload() ) );
			$this->assertSame( 201, $res->get_status(), "request $i" );
		}
		$blocked = $this->controller->handle( $this->request( $this->payload() ) );
		$this->assertInstanceOf( \WP_REST_Response::class, $blocked );
		$this->assertSame( 429, $blocked->get_status() );
		$this->assertSame( 'agc_rate_limited', $blocked->get_data()['code'] );
		$this->assertCount( 120, $this->db->inserts );
		$key = 'agc_rl_' . IpHasher::hash( '203.0.113.7' );
		$this->assertArrayHasKey( $key, $this->transients );
		$this->assertGreaterThan( 0, $this->transient_ttl[ $key ] );
		$this->assertLessThanOrEqual( HOUR_IN_SECONDS, $this->transient_ttl[ $key ] );
	}

	public function test_rate_limited_response_has_retry_after_until_window_reset() {
		$key = 'agc_rl_' . IpHasher::hash( '203.0.113.7' );
		$this->transients[ $key ] = [ 'count' => 120, 'expires' => time() + 1800 ];
		$blocked = $this->controller->handle( $this->request( $this->payload() ) );
		$this->assertSame( 429, $blocked->get_status() );
		$retry = (int) $blocked->get_headers()['Retry-After'];
		$this->assertGreaterThan( 1700, $retry );
		$this->assertLessThanOrEqual( 1800, $retry );
	}

	public function test_rate_limit_is_filterable() {
		\Brain\Monkey\Filters\expectApplied( 'agc_consent_rate_limit' )->andReturn( 2 );
		$this->assertSame( 201, $this->controller->handle( $this->request( $this->payload() ) )->get_status() );
		$this->assertSame( 201, $this->controller->handle( $this->request( $this->payload() ) )->get_status() );
		$this->assertSame( 429, $this->controller->handle( $this->request( $this->payload() ) )->get_status() );
	}

	public function test_rate_limit_is_per_ip() {
		for ( $i = 0; $i < 121; $i++ ) {
			$this->controller->handle( $this->request( $this->payload() ) );
		}
		$_SERVER['REMOTE_ADDR'] = '203.0.113.8';
		$this->assertSame( 201, $this->controller->handle( $this->request( $this->payload() ) )->get_status() );
	}

	public function test_insert_failure_returns_500() {
		$this->db->insert_result = 0;
		$this->assertError( $this->controller->handle( $this->request( $this->payload() ) ), 'agc_log_failed', 500 );
	}
}
