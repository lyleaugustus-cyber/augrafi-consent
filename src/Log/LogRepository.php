<?php
namespace Augrafi\Consent\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the consent log table.
 */
class LogRepository {

	const METHODS      = [ 'accept_all', 'reject_all', 'custom', 'gpc', 'embed_placeholder' ];
	const EXPORT_BATCH = 500;
	const MAX_PER_PAGE = 200;

	/** @var \wpdb */
	private $db;

	public function __construct( \wpdb $db ) {
		$this->db = $db;
	}

	private function table(): string {
		return $this->db->prefix . 'agc_consent_log';
	}

	/**
	 * Insert one log row. Returns the new id, or 0 on failure.
	 *
	 * @param array $row consent_id, policy_version, choices (array), method, gpc, path, ip (raw), user_agent (raw).
	 */
	public function insert( array $row ): int {
		$choices = isset( $row['choices'] ) ? $row['choices'] : [];
		$data    = [
			'consent_id'     => substr( (string) ( $row['consent_id'] ?? '' ), 0, 36 ),
			'created_at'     => gmdate( 'Y-m-d H:i:s' ),
			'policy_version' => (int) ( $row['policy_version'] ?? 0 ),
			'choices'        => (string) wp_json_encode( $choices ),
			'method'         => substr( (string) ( $row['method'] ?? '' ), 0, 20 ),
			'gpc'            => empty( $row['gpc'] ) ? 0 : 1,
			'path'           => self::clean_path( (string) ( $row['path'] ?? '' ) ),
			'ip_hash'        => IpHasher::hash( (string) ( $row['ip'] ?? '' ) ),
			'ua_family'      => self::ua_family( (string) ( $row['user_agent'] ?? '' ) ),
		];
		$result  = $this->db->insert( $this->table(), $data, [ '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s', '%s' ] );
		return $result ? (int) $this->db->insert_id : 0;
	}

	/**
	 * @return array{rows: array, total: int}
	 */
	public function query( array $filters, int $page, int $per_page ): array {
		$per_page = max( 1, min( self::MAX_PER_PAGE, $per_page ) );
		$page     = max( 1, $page );
		$where    = $this->where( $filters );
		$table    = $this->table();

		$total = (int) $this->db->get_var( $this->prepare( "SELECT COUNT(*) FROM {$table}{$where['sql']}", $where['args'] ) );
		$rows  = $this->db->get_results(
			$this->db->prepare(
				"SELECT * FROM {$table}{$where['sql']} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
				array_merge( $where['args'], [ $per_page, ( $page - 1 ) * $per_page ] )
			),
			'ARRAY_A'
		);
		return [
			'rows'  => is_array( $rows ) ? $rows : [],
			'total' => $total,
		];
	}

	/**
	 * Row counts per method between two inclusive 'Y-m-d' dates.
	 *
	 * @return array<string,int>
	 */
	public function counts( string $from, string $to ): array {
		$where  = $this->where( [ 'from' => $from, 'to' => $to ] );
		$table  = $this->table();
		$rows   = $this->db->get_results(
			$this->prepare( "SELECT method, COUNT(*) AS c FROM {$table}{$where['sql']} GROUP BY method", $where['args'] ),
			'ARRAY_A'
		);
		$counts = array_fill_keys( self::METHODS, 0 );
		foreach ( is_array( $rows ) ? $rows : [] as $r ) {
			$counts[ $r['method'] ] = (int) $r['c'];
		}
		return $counts;
	}

	/**
	 * Yield matching rows oldest first, fetched in fixed-size batches.
	 */
	public function export_rows( array $filters ): \Generator {
		$where  = $this->where( $filters );
		$table  = $this->table();
		$offset = 0;
		do {
			$batch = $this->db->get_results(
				$this->db->prepare(
					"SELECT * FROM {$table}{$where['sql']} ORDER BY created_at ASC, id ASC LIMIT %d OFFSET %d",
					array_merge( $where['args'], [ self::EXPORT_BATCH, $offset ] )
				),
				'ARRAY_A'
			);
			$batch = is_array( $batch ) ? $batch : [];
			foreach ( $batch as $row ) {
				yield $row;
			}
			$offset += self::EXPORT_BATCH;
		} while ( count( $batch ) === self::EXPORT_BATCH );
	}

	/**
	 * Delete rows older than $months calendar months. Returns rows deleted.
	 */
	public function purge_older_than( int $months ): int {
		if ( $months < 1 ) {
			return 0;
		}
		$cutoff  = gmdate( 'Y-m-d H:i:s', (int) strtotime( "-{$months} months", time() ) );
		$deleted = $this->db->query( $this->db->prepare( "DELETE FROM {$this->table()} WHERE created_at < %s", $cutoff ) );
		return (int) $deleted;
	}

	/**
	 * Browser family and OS only, no version numbers.
	 */
	public static function ua_family( string $ua ): string {
		$browser = 'Other';
		foreach ( [
			'Edge'    => '/Edg(e|A|iOS)?\//',
			'Opera'   => '/OPR\/|Opera/',
			'Firefox' => '/Firefox\/|FxiOS\//',
			'Chrome'  => '/Chrome\/|CriOS\//',
			'Safari'  => '/Safari\//',
		] as $name => $pattern ) {
			if ( preg_match( $pattern, $ua ) ) {
				$browser = $name;
				break;
			}
		}

		$os = 'Other';
		foreach ( [
			'Windows' => '/Windows/',
			'Android' => '/Android/',
			'iOS'     => '/iPhone|iPad|iPod/',
			'macOS'   => '/Macintosh|Mac OS X/',
			'Linux'   => '/Linux|X11/',
		] as $name => $pattern ) {
			if ( preg_match( $pattern, $ua ) ) {
				$os = $name;
				break;
			}
		}
		return $browser . ' / ' . $os;
	}

	/**
	 * URL path only: no scheme, host, query or fragment; max 255 chars.
	 */
	private static function clean_path( string $url ): string {
		$path = parse_url( $url, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) {
			$path = '/';
		}
		return substr( $path, 0, 255 );
	}

	/**
	 * wpdb::prepare() rejects a query with no placeholders, so pass those through as they are.
	 */
	private function prepare( string $sql, array $args ): string {
		return $args ? (string) $this->db->prepare( $sql, $args ) : $sql;
	}

	/**
	 * @return array{sql: string, args: array}
	 */
	private function where( array $filters ): array {
		$parts = [];
		$args  = [];

		$from = $this->valid_date( $filters['from'] ?? '' );
		if ( null !== $from ) {
			$parts[] = 'created_at >= %s';
			$args[]  = $from . ' 00:00:00';
		}
		$to = $this->valid_date( $filters['to'] ?? '' );
		if ( null !== $to ) {
			$parts[] = 'created_at < %s';
			$args[]  = gmdate( 'Y-m-d', strtotime( $to . ' UTC' ) + 86400 ) . ' 00:00:00';
		}
		if ( isset( $filters['method'] ) && in_array( $filters['method'], self::METHODS, true ) ) {
			$parts[] = 'method = %s';
			$args[]  = $filters['method'];
		}
		if ( isset( $filters['consent_id'] ) && '' !== (string) $filters['consent_id'] ) {
			$parts[] = 'consent_id = %s';
			$args[]  = (string) $filters['consent_id'];
		}

		return [
			'sql'  => $parts ? ' WHERE ' . implode( ' AND ', $parts ) : '',
			'args' => $args,
		];
	}

	private function valid_date( $value ): ?string {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		return $value;
	}
}
