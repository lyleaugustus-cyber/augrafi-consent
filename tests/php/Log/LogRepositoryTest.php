<?php
namespace Augrafi\Consent\Tests\Log;

use Augrafi\Consent\Log\LogRepository;
use Augrafi\Consent\Log\LogTable;
use Augrafi\Consent\Log\RetentionCron;
use Augrafi\Consent\Tests\Fakes\FakeWpdb;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Functions;

class LogRepositoryTest extends TestCase {

	/** @var FakeWpdb */
	private $db;
	/** @var LogRepository */
	private $repo;

	protected function set_up() {
		parent::set_up();
		Functions\when( 'wp_salt' )->justReturn( 'salt-value' );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		$this->db   = new FakeWpdb();
		$this->repo = new LogRepository( $this->db );
	}

	private function row( array $o = [] ): array {
		return array_merge(
			[
				'consent_id'     => '3f2b8c1e-5d4a-4e6f-9a7b-1c2d3e4f5a6b',
				'policy_version' => 2,
				'choices'        => [ 'analytics' => true, 'marketing' => false ],
				'method'         => 'custom',
				'gpc'            => true,
				'path'           => '/privacy/',
				'ip'             => '203.0.113.7',
				'user_agent'     => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
			],
			$o
		);
	}

	public function test_insert_never_contains_raw_ip() {
		$id = $this->repo->insert( $this->row() );
		$this->assertSame( 1, $id );
		[ $table, $data ] = $this->db->inserts[0];
		$this->assertSame( 'wp_agc_consent_log', $table );
		$this->assertStringNotContainsString( '203.0.113.7', json_encode( $data ) );
		$this->assertArrayNotHasKey( 'ip', $data );
		$this->assertSame( 16, strlen( $data['ip_hash'] ) );
		$this->assertSame( '{"analytics":true,"marketing":false}', $data['choices'] );
		$this->assertSame( 1, $data['gpc'] );
		$this->assertSame( 'Chrome / Windows', $data['ua_family'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $data['created_at'] );
	}

	public function test_insert_returns_zero_on_failure() {
		$this->db->insert_result = false;
		$this->assertSame( 0, $this->repo->insert( $this->row() ) );
	}

	public function test_path_trimmed_to_path_only() {
		$this->repo->insert( $this->row( [ 'path' => 'https://example.com/shop/item?utm=1&email=a@b.c#top' ] ) );
		$this->assertSame( '/shop/item', $this->db->inserts[0][1]['path'] );
		$this->repo->insert( $this->row( [ 'path' => '/a/b?x=1' ] ) );
		$this->assertSame( '/a/b', $this->db->inserts[1][1]['path'] );
		$this->repo->insert( $this->row( [ 'path' => '/' . str_repeat( 'a', 400 ) ] ) );
		$this->assertSame( 255, strlen( $this->db->inserts[2][1]['path'] ) );
	}

	public function test_query_builds_prepared_filters() {
		$this->db->var_queue     = [ '3' ];
		$this->db->results_queue = [ [ [ 'id' => '9' ] ] ];
		$out                     = $this->repo->query(
			[
				'from'       => '2026-01-05',
				'to'         => '2026-01-31',
				'method'     => 'accept_all',
				'consent_id' => 'abc',
			],
			2,
			500
		);
		$this->assertSame( 3, $out['total'] );
		$this->assertSame( [ [ 'id' => '9' ] ], $out['rows'] );
		$sql = $this->db->prepared[1];
		$this->assertStringContainsString( "created_at >= '2026-01-05 00:00:00'", $sql );
		$this->assertStringContainsString( "created_at < '2026-02-01 00:00:00'", $sql );
		$this->assertStringContainsString( "method = 'accept_all'", $sql );
		$this->assertStringContainsString( "consent_id = 'abc'", $sql );
		$this->assertStringContainsString( 'ORDER BY created_at DESC, id DESC', $sql );
		$this->assertStringContainsString( 'LIMIT 200 OFFSET 200', $sql );
	}

	public function test_query_ignores_invalid_filters() {
		$this->db->var_queue = [ '0' ];
		$this->repo->query( [ 'from' => 'nope', 'method' => 'bogus' ], 1, 0 );
		$sql = $this->db->prepared[0];
		$this->assertStringNotContainsString( 'WHERE', $sql );
		$this->assertStringContainsString( 'LIMIT 1 OFFSET 0', $sql );
	}

	public function test_purge_uses_months_cutoff() {
		$this->db->query_result = 4;
		$before                 = time();
		$this->assertSame( 4, $this->repo->purge_older_than( 36 ) );
		$sql = $this->db->prepared[0];
		$this->assertStringContainsString( 'DELETE FROM wp_agc_consent_log WHERE created_at < ', $sql );
		preg_match( "/< '([^']+)'/", $sql, $m );
		$cutoff = strtotime( $m[1] . ' UTC' );
		$this->assertEqualsWithDelta( strtotime( '-36 months', $before ), $cutoff, 5 );
		// Calendar months, not 30-day blocks: 36 months is never exactly 1080 days.
		$this->assertNotEqualsWithDelta( $before - 36 * 30 * 86400, $cutoff, 86400 );
	}

	public function test_purge_noop_below_one_month() {
		$this->assertSame( 0, $this->repo->purge_older_than( 0 ) );
		$this->assertSame( [], $this->db->queries );
	}

	public function test_export_rows_batches_in_ascending_order() {
		$batch1 = [];
		for ( $i = 1; $i <= 500; $i++ ) {
			$batch1[] = [ 'id' => (string) $i ];
		}
		$this->db->results_queue = [ $batch1, [ [ 'id' => '501' ] ] ];
		$ids                     = [];
		foreach ( $this->repo->export_rows( [ 'method' => 'gpc' ] ) as $r ) {
			$ids[] = $r['id'];
		}
		$this->assertCount( 501, $ids );
		$this->assertCount( 2, $this->db->prepared );
		$this->assertStringContainsString( 'ORDER BY created_at ASC, id ASC LIMIT 500 OFFSET 0', $this->db->prepared[0] );
		$this->assertStringContainsString( 'LIMIT 500 OFFSET 500', $this->db->prepared[1] );
		$this->assertStringContainsString( "method = 'gpc'", $this->db->prepared[0] );
	}

	public function test_counts_per_method() {
		$this->db->results_queue = [ [ [ 'method' => 'accept_all', 'c' => '5' ], [ 'method' => 'custom', 'c' => '2' ] ] ];
		$counts                  = $this->repo->counts( '2026-01-01', '2026-01-31' );
		$this->assertSame( 5, $counts['accept_all'] );
		$this->assertSame( 2, $counts['custom'] );
		$this->assertSame( 0, $counts['reject_all'] );
	}

	/**
	 * @dataProvider ua_cases
	 */
	public function test_ua_family_strips_versions( string $ua, string $expected ) {
		$this->assertSame( $expected, LogRepository::ua_family( $ua ) );
	}

	public function ua_cases(): array {
		return [
			'chrome win'   => [ 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36', 'Chrome / Windows' ],
			'edge win'     => [ 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126.0.0.0 Safari/537.36 Edg/126.0.0.0', 'Edge / Windows' ],
			'firefox lin'  => [ 'Mozilla/5.0 (X11; Linux x86_64; rv:127.0) Gecko/20100101 Firefox/127.0', 'Firefox / Linux' ],
			'safari mac'   => [ 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15', 'Safari / macOS' ],
			'safari ios'   => [ 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1', 'Safari / iOS' ],
			'chrome andr'  => [ 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/126.0.0.0 Mobile Safari/537.36', 'Chrome / Android' ],
			'unknown'      => [ '', 'Other / Other' ],
		];
	}

	public function test_table_install_runs_dbdelta_and_stores_version() {
		$GLOBALS['wpdb'] = $this->db;
		$captured        = null;
		Functions\when( 'dbDelta' )->alias(
			function ( $sql ) use ( &$captured ) {
				$captured = $sql;
			}
		);
		( new LogTable() )->install();
		$this->assertStringContainsString( 'CREATE TABLE wp_agc_consent_log', $captured );
		$this->assertStringContainsString( 'utf8mb4', $captured );
		$this->assertSame( '1', $this->options['agc_db_version'] );
	}

	public function test_maybe_upgrade_only_when_version_differs() {
		$GLOBALS['wpdb'] = $this->db;
		$calls           = 0;
		Functions\when( 'dbDelta' )->alias(
			function () use ( &$calls ) {
				$calls++;
			}
		);
		$this->options['agc_db_version'] = '1';
		( new LogTable() )->maybe_upgrade();
		$this->assertSame( 0, $calls );
		unset( $this->options['agc_db_version'] );
		( new LogTable() )->maybe_upgrade();
		$this->assertSame( 1, $calls );
	}

	public function test_cron_schedule_and_unschedule() {
		Functions\expect( 'wp_next_scheduled' )->once()->with( 'agc_purge_log' )->andReturn( false );
		Functions\expect( 'wp_schedule_event' )->once()->with( \Mockery::type( 'int' ), 'daily', 'agc_purge_log' );
		RetentionCron::schedule();

		Functions\expect( 'wp_clear_scheduled_hook' )->once()->with( 'agc_purge_log' );
		RetentionCron::unschedule();
		$this->assertTrue( true );
	}

	public function test_cron_schedule_skips_when_already_scheduled() {
		Functions\when( 'wp_next_scheduled' )->justReturn( 123 );
		Functions\expect( 'wp_schedule_event' )->never();
		RetentionCron::schedule();
		$this->assertTrue( true );
	}

	public function test_cron_run_purges_with_setting() {
		$GLOBALS['wpdb']                              = $this->db;
		$this->options['agc_settings']                = [ 'log_retention_months' => 12 ];
		RetentionCron::run();
		$this->assertStringContainsString( 'DELETE FROM wp_agc_consent_log', $this->db->prepared[0] );
	}
}
