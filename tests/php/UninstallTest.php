<?php
namespace Augrafi\Consent\Tests;

use Brain\Monkey\Functions;

class UninstallTest extends TestCase {

	/** @var object */
	private $db;
	/** @var string[] */
	private $deleted = [];
	/** @var string[] */
	private $cleared = [];

	protected function set_up() {
		parent::set_up();
		$this->deleted = [];
		$this->cleared = [];
		$this->db      = new class() {
			public $prefix  = 'wp_';
			public $options = 'wp_options';
			public $queries = [];

			public function esc_like( $s ) {
				return addcslashes( $s, '_%\\' );
			}

			public function prepare( $sql, ...$args ) {
				return vsprintf( str_replace( '%s', "'%s'", $sql ), $args );
			}

			public function query( $sql ) {
				$this->queries[] = $sql;
				return 1;
			}
		};
		$GLOBALS['wpdb'] = $this->db;
		Functions\when( 'esc_sql' )->returnArg();
		Functions\when( 'delete_option' )->alias( function ( $name ) { $this->deleted[] = $name; return true; } );
		Functions\when( 'wp_clear_scheduled_hook' )->alias( function ( $hook ) { $this->cleared[] = $hook; } );
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'augrafi-consent/augrafi-consent.php' );
		}
	}

	protected function tear_down() {
		unset( $GLOBALS['wpdb'] );
		parent::tear_down();
	}

	private function run_uninstall(): void {
		include dirname( __DIR__, 2 ) . '/uninstall.php';
	}

	private function dropped(): bool {
		foreach ( $this->db->queries as $q ) {
			if ( 0 === strpos( $q, 'DROP TABLE' ) ) {
				return true;
			}
		}
		return false;
	}

	public function test_uninstall_keeps_log_table_by_default() {
		$this->options['agc_settings'] = [ 'delete_data_on_uninstall' => false ];
		$this->run_uninstall();
		$this->assertFalse( $this->dropped() );
		$this->assertEqualsCanonicalizing( [ 'agc_settings', 'agc_style', 'agc_db_version', 'agc_agency_claims' ], $this->deleted );
		$this->assertSame( [ 'agc_purge_log' ], $this->cleared );
		$this->assertStringContainsString( 'DELETE FROM wp_options', implode( ' ', $this->db->queries ) );
	}

	public function test_uninstall_keeps_log_table_when_settings_never_saved() {
		$this->run_uninstall();
		$this->assertFalse( $this->dropped() );
	}

	public function test_uninstall_drops_table_when_opted_in() {
		$this->options['agc_settings'] = [ 'delete_data_on_uninstall' => true ];
		$this->run_uninstall();
		$this->assertTrue( $this->dropped() );
		$this->assertStringContainsString( '`wp_agc_consent_log`', implode( ' ', $this->db->queries ) );
	}
}
