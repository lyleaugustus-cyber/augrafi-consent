<?php
namespace Augrafi\Consent\Tests\Fakes;

/**
 * Records calls and returns canned results; there is no real database in tests.
 */
class FakeWpdb extends \wpdb {

	public $prefix    = 'wp_';
	public $insert_id = 0;

	/** @var array<int,array{0:string,1:array,2:?array}> */
	public $inserts = [];
	/** @var string[] Every prepared SQL string, in order. */
	public $prepared = [];
	/** @var string[] Every SQL string handed to query(), get_results() or get_var(). */
	public $queries = [];

	public $insert_result = 1;
	public $query_result  = 0;
	/** @var array[] Queue of result sets for get_results(). */
	public $results_queue = [];
	/** @var array Queue of values for get_var(). */
	public $var_queue = [];

	public function get_charset_collate() {
		return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci';
	}

	public function insert( $table, $data, $format = null ) {
		$this->inserts[] = [ $table, $data, $format ];
		if ( $this->insert_result ) {
			$this->insert_id++;
		}
		return $this->insert_result;
	}

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$i   = 0;
		$sql = preg_replace_callback(
			'/%[dsf]/',
			static function ( $m ) use ( &$i, $args ) {
				$v = $args[ $i++ ];
				if ( '%d' === $m[0] ) {
					return (string) (int) $v;
				}
				if ( '%f' === $m[0] ) {
					return (string) (float) $v;
				}
				return "'" . addslashes( (string) $v ) . "'";
			},
			$query
		);
		$this->prepared[] = $sql;
		return $sql;
	}

	public function query( $sql ) {
		$this->queries[] = $sql;
		return $this->query_result;
	}

	public function get_results( $sql = null, $output = 'OBJECT' ) {
		$this->queries[] = $sql;
		return array_shift( $this->results_queue ) ?? [];
	}

	public function get_var( $sql = null ) {
		$this->queries[] = $sql;
		return array_shift( $this->var_queue );
	}
}
