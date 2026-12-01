<?php
namespace Augrafi\Consent\Scan;

use Augrafi\Consent\Services\ServiceLibrary;

defined( 'ABSPATH' ) || exit;

/**
 * Fetches the site's own pages server-side and lists which known services appear in the raw HTML.
 * Requests carry a one-run token so the output buffer leaves the HTML un-rewritten
 * (see Exclusions::should_rewrite()).
 */
class Scanner {

	const TOKEN_TRANSIENT = 'agc_scan_token';
	const TOKEN_TTL       = 120;
	const MAX_CONTENT     = 20;
	/** Source attributes: the real one plus those lazy-loading / delay plugins park the URL in. */
	const LAZY_SRC_ATTRIBUTES = [ 'src', 'data-rocket-src', 'data-src', 'data-lazy-src' ];

	/** @var ServiceLibrary */
	private $library;

	/** @var callable */
	private $fetch;

	/**
	 * @param ServiceLibrary $library Known services.
	 * @param callable|null  $fetch   `fn( string $url ): ?string` returning the body, or null on failure.
	 */
	public function __construct( ServiceLibrary $library, ?callable $fetch = null ) {
		$this->library = $library;
		$this->fetch   = $fetch ?? [ self::class, 'http_fetch' ];
	}

	/**
	 * The home page plus up to 20 most recent published pages and posts.
	 *
	 * @return string[]
	 */
	public function urls(): array {
		$urls = [ home_url( '/' ) ];
		$ids  = get_posts(
			[
				'post_type'        => [ 'page', 'post' ],
				'post_status'      => 'publish',
				'posts_per_page'   => self::MAX_CONTENT,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			]
		);
		foreach ( array_slice( (array) $ids, 0, self::MAX_CONTENT ) as $id ) {
			$link = get_permalink( $id );
			if ( is_string( $link ) && '' !== $link ) {
				$urls[] = $link;
			}
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * @return array{found: array<string,string[]>, errors: string[]}
	 */
	public function run(): array {
		$token = wp_generate_password( 32, false );
		set_transient( self::TOKEN_TRANSIENT, $token, self::TOKEN_TTL );

		$found  = [];
		$errors = [];
		try {
			foreach ( $this->urls() as $url ) {
				$scan_url = add_query_arg( [ 'agc_scan' => '1', 'agc_scan_token' => $token ], $url );
				try {
					$html = ( $this->fetch )( $scan_url );
				} catch ( \Throwable $e ) {
					$html = null;
				}
				if ( ! is_string( $html ) ) {
					/* translators: %s: page URL */
					$errors[] = sprintf( __( 'Could not fetch %s.', 'augrafi-consent' ), $url );
					continue;
				}
				foreach ( $this->detect( $html ) as $id ) {
					if ( ! isset( $found[ $id ] ) || ! in_array( $url, $found[ $id ], true ) ) {
						$found[ $id ][] = $url;
					}
				}
			}
		} finally {
			delete_transient( self::TOKEN_TRANSIENT );
		}
		return [
			'found'  => $found,
			'errors' => $errors,
		];
	}

	/**
	 * Default fetcher: GET with a short timeout, no cookies; body on 2xx, else null.
	 */
	public static function http_fetch( string $url ): ?string {
		$args = [
			'timeout'     => 10,
			'redirection' => 3,
			'cookies'     => [],
			'headers'     => [
				'Cache-Control' => 'no-cache',
				'Pragma'        => 'no-cache',
			],
			'user-agent'  => 'AugrafiConsentScanner/1.0',
		];
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$home = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		if ( is_string( $host ) && is_string( $home ) && 0 === strcasecmp( $host, $home ) ) {
			$args['sslverify'] = false; // Same-host loopback with a self-signed certificate is common on dev and staging.
		}
		// A unique argument per request defeats caches that ignore the scan params.
		$url      = add_query_arg( [ 'agc_scan_nonce' => wp_generate_password( 12, false ) ], $url );
		$response = wp_remote_get( $url, $args );
		if ( is_wp_error( $response ) ) {
			return null;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		return $code >= 200 && $code < 300 ? (string) wp_remote_retrieve_body( $response ) : null;
	}

	/**
	 * Service ids whose patterns appear in the page's script, iframe, img and link tags.
	 *
	 * @return string[]
	 */
	private function detect( string $html ): array {
		$ids = [];
		$add = function ( $service ) use ( &$ids ): void {
			if ( $service ) {
				$ids[ $service->id ] = true;
			}
		};

		if ( preg_match_all( '#<script\b([^>]*)>(.*?)</script\s*>#is', $html, $scripts, PREG_SET_ORDER ) ) {
			foreach ( $scripts as $script ) {
				foreach ( self::LAZY_SRC_ATTRIBUTES as $name ) {
					$src = $this->attribute( $script[1], $name );
					if ( '' !== $src ) {
						$add( $this->library->match_url( $src ) );
					}
				}
				if ( '' !== trim( $script[2] ) ) {
					$add( $this->library->match_inline( $script[2] ) );
				}
			}
		}
		if ( preg_match_all( '#<(iframe|img|link)\b([^>]*)>#i', $html, $tags, PREG_SET_ORDER ) ) {
			foreach ( $tags as $tag ) {
				$names = 'link' === strtolower( $tag[1] ) ? [ 'href' ] : ( 'iframe' === strtolower( $tag[1] ) ? self::LAZY_SRC_ATTRIBUTES : [ 'src' ] );
				foreach ( $names as $name ) {
					$url = $this->attribute( $tag[2], $name );
					if ( '' !== $url ) {
						$add( $this->library->match_url( $url ) );
					}
				}
			}
		}
		return array_keys( $ids );
	}

	private function attribute( string $attributes, string $name ): string {
		if ( preg_match( '#(?:^|\s)' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))#i', $attributes, $m ) ) {
			return html_entity_decode( '' !== $m[1] ? $m[1] : ( isset( $m[2] ) && '' !== $m[2] ? $m[2] : ( $m[3] ?? '' ) ) );
		}
		return '';
	}
}
