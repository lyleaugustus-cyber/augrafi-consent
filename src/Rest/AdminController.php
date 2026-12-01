<?php
namespace Augrafi\Consent\Rest;

use Augrafi\Consent\Access\AgencyMode;
use Augrafi\Consent\Conflicts\ConflictDetector;
use Augrafi\Consent\Log\LogRepository;
use Augrafi\Consent\Scan\Scanner;
use Augrafi\Consent\Style\SiteMatcher;
use Augrafi\Consent\Services\ServiceLibrary;
use Augrafi\Consent\Settings\Settings;
use Augrafi\Consent\Style\StyleSettings;

defined( 'ABSPATH' ) || exit;

/**
 * Admin REST API for the React screens. Every route needs `manage_options`; WordPress core
 * handles the REST nonce (cookie auth with X-WP-Nonce). Agency-mode restrictions are applied
 * here, server-side, on both reads and writes.
 */
class AdminController {

	const NAMESPACE_ = 'agc/v1';
	const CSV_COLUMNS = [ 'created_at', 'consent_id', 'method', 'gpc', 'policy_version', 'choices', 'path', 'ua_family' ];
	const PER_PAGE    = 50;

	/** @var LogRepository */
	private $log;

	public function __construct( LogRepository $log ) {
		$this->log = $log;
	}

	/**
	 * Permission callback for every admin route, including routes added by later tasks.
	 */
	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Hook on rest_api_init.
	 *
	 * Extension point: later tasks (site scan, match-site style) add their routes by hooking
	 * `agc_register_admin_routes`, which receives the namespace, and reusing can_manage() as
	 * their permission callback.
	 */
	public static function register(): void {
		$routes = [
			'/settings'       => [ [ 'GET', 'get_settings' ], [ 'POST', 'update_settings' ] ],
			'/style'          => [ [ 'GET', 'get_style' ], [ 'POST', 'update_style' ] ],
			'/style/export'   => [ [ 'GET', 'export_style' ] ],
			'/style/import'   => [ [ 'POST', 'import_style' ] ],
			'/style/presets'  => [ [ 'GET', 'get_presets' ] ],
			'/services'       => [ [ 'GET', 'get_services' ] ],
			'/log'            => [ [ 'GET', 'get_log' ] ],
			'/log/counts'     => [ [ 'GET', 'get_log_counts' ] ],
			'/log/export'     => [ [ 'GET', 'export_log' ] ],
			'/policy/bump'    => [ [ 'POST', 'bump_policy' ] ],
			'/me'             => [ [ 'GET', 'me' ] ],
			'/agency/claim'   => [ [ 'POST', 'claim' ] ],
		];
		foreach ( $routes as $route => $handlers ) {
			foreach ( $handlers as $handler ) {
				list( $http, $method ) = $handler;
				register_rest_route(
					self::NAMESPACE_,
					$route,
					[
						'methods'             => $http,
						'permission_callback' => [ self::class, 'can_manage' ],
						'callback'            => static function ( $request ) use ( $method ) {
							global $wpdb;
							return ( new self( new LogRepository( $wpdb ) ) )->$method( $request );
						},
					]
				);
			}
		}
		do_action( 'agc_register_admin_routes', self::NAMESPACE_ );
	}

	/**
	 * Hook on agc_register_admin_routes.
	 */
	public static function register_scan_route(): void {
		register_rest_route(
			self::NAMESPACE_,
			'/scan',
			[
				'methods'             => 'POST',
				'permission_callback' => [ self::class, 'can_manage' ],
				'callback'            => static function ( $request ) {
					global $wpdb;
					return ( new self( new LogRepository( $wpdb ) ) )->scan( $request );
				},
			]
		);
	}

	/**
	 * Hook on agc_register_admin_routes.
	 */
	public static function register_match_site_route(): void {
		register_rest_route(
			self::NAMESPACE_,
			'/style/match-site',
			[
				'methods'             => 'GET',
				'permission_callback' => [ self::class, 'can_manage' ],
				'callback'            => [ self::class, 'match_site' ],
			]
		);
	}

	/**
	 * Hook on agc_register_admin_routes.
	 */
	public static function register_cookie_policy_route(): void {
		register_rest_route(
			self::NAMESPACE_,
			'/pages/cookie-policy',
			[
				'methods'             => 'POST',
				'permission_callback' => [ self::class, 'can_manage' ],
				'callback'            => static function ( $request ) {
					global $wpdb;
					return ( new self( new LogRepository( $wpdb ) ) )->create_cookie_policy_page( $request );
				},
			]
		);
	}

	// Settings --------------------------------------------------------------------

	public function get_settings( $request ) {
		return new \WP_REST_Response( $this->settings_view(), 200 );
	}

	public function update_settings( $request ) {
		$user    = $this->user();
		$partial = AgencyMode::filter_for_write( $this->body( $request ), AgencyMode::restricted_settings(), $user );

		if ( array_key_exists( 'agency_users', $partial ) ) {
			$ids = [];
			foreach ( is_array( $partial['agency_users'] ) ? $partial['agency_users'] : [] as $id ) {
				if ( is_scalar( $id ) && (int) $id > 0 ) {
					$ids[] = (int) $id;
				}
			}
			$ids    = array_values( array_unique( $ids ) );
			$admins = array_filter(
				$ids,
				static function ( $id ) {
					return user_can( $id, 'manage_options' );
				}
			);
			if ( ! $admins ) {
				return $this->error( 'agc_last_agency_user', __( 'At least one agency user who can manage options must remain.', 'augrafi-consent' ) );
			}
			$partial['agency_users'] = $ids;
		}

		Settings::update( $partial );
		return new \WP_REST_Response( $this->settings_view(), 200 );
	}

	// Style -----------------------------------------------------------------------

	public function get_style( $request ) {
		return new \WP_REST_Response( $this->style_view(), 200 );
	}

	public function update_style( $request ) {
		StyleSettings::update( AgencyMode::filter_for_write( $this->body( $request ), AgencyMode::restricted_style(), $this->user() ) );
		return new \WP_REST_Response( $this->style_view(), 200 );
	}

	public function export_style( $request ) {
		$json = StyleSettings::export_json();
		if ( ! AgencyMode::is_agency_user( $this->user() ) ) {
			$data = json_decode( $json, true );
			if ( is_array( $data ) && isset( $data['style'] ) && is_array( $data['style'] ) ) {
				$data['style'] = AgencyMode::filter_for_user( $data['style'], AgencyMode::restricted_style(), $this->user() );
				$json          = (string) json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
			}
		}
		return new \WP_REST_Response( [ 'json' => $json ], 200 );
	}

	public function import_style( $request ) {
		$json = $this->body( $request )['json'] ?? '';
		if ( ! is_string( $json ) ) {
			return $this->error( 'agc_invalid_import', __( 'This is not a valid style export.', 'augrafi-consent' ) );
		}
		// Imports go through the same lock as a normal save: drop restricted style keys first.
		$data = json_decode( $json, true );
		if ( is_array( $data ) && isset( $data['style'] ) && is_array( $data['style'] ) ) {
			$data['style'] = AgencyMode::filter_for_write( $data['style'], AgencyMode::restricted_style(), $this->user() );
			$json          = (string) json_encode( $data );
		}
		try {
			StyleSettings::import_json( $json );
		} catch ( \InvalidArgumentException $e ) {
			return $this->error( 'agc_invalid_import', $e->getMessage() );
		}
		return new \WP_REST_Response( $this->style_view(), 200 );
	}

	public function get_presets( $request ) {
		return new \WP_REST_Response( StyleSettings::presets(), 200 );
	}

	// Services --------------------------------------------------------------------

	public function get_services( $request ) {
		// Built from the filtered settings, so a client admin sees neither custom rules nor "necessary" overrides.
		$settings = AgencyMode::filter_for_user( Settings::get(), AgencyMode::restricted_settings(), $this->user() );
		$library  = new ServiceLibrary( $settings );
		$hidden   = isset( $settings['services_hidden'] ) ? $settings['services_hidden'] : [];
		$out      = [];
		foreach ( $library->all() as $service ) {
			$out[] = [
				'id'                 => $service->id,
				'name'               => $service->name,
				'category'           => $service->category,
				'effective_category' => $library->effective_category( $service->id ),
				'hidden'             => in_array( $service->id, $hidden, true ),
				'embed'              => $service->embed,
				'cookies'            => $service->cookies,
				'policy_url'         => $service->policy_url,
				'description'        => $service->description,
			];
		}
		return new \WP_REST_Response( $out, 200 );
	}

	public static function match_site( $request ) {
		return new \WP_REST_Response( SiteMatcher::match_with_source(), 200 );
	}

	// Scan ------------------------------------------------------------------------

	public function scan( $request ) {
		// Detection uses the full settings so blocking-relevant matches are complete.
		$result = ( new Scanner( new ServiceLibrary( Settings::get() ) ) )->run();

		// The response is built like get_services: client admins see neither custom rules nor "necessary" overrides.
		$agency   = AgencyMode::is_agency_user( $this->user() );
		$view     = AgencyMode::filter_for_user( Settings::get(), AgencyMode::restricted_settings(), $this->user() );
		$library  = new ServiceLibrary( $view );
		$found    = [];
		$services = [];
		foreach ( $result['found'] as $id => $urls ) {
			if ( ! $agency && 0 === strpos( (string) $id, 'custom-' ) ) {
				continue;
			}
			$service = $library->get( (string) $id );
			if ( ! $service ) {
				continue;
			}
			$found[ $id ] = $urls;
			$services[]   = [
				'id'       => $service->id,
				'name'     => $service->name,
				'category' => $library->effective_category( $service->id ),
			];
		}
		return new \WP_REST_Response(
			[
				'found'    => $found,
				'errors'   => $result['errors'],
				'services' => $services,
			],
			200
		);
	}

	// Log -------------------------------------------------------------------------

	public function get_log( $request ) {
		$filters = $this->log_filters( $request, true );
		if ( $filters instanceof \WP_Error ) {
			return $filters;
		}
		$page = $this->page( $request );
		if ( $page instanceof \WP_Error ) {
			return $page;
		}
		$result = $this->log->query( $filters, $page, self::PER_PAGE );
		$rows   = [];
		foreach ( $result['rows'] as $row ) {
			$choices = json_decode( (string) ( $row['choices'] ?? '' ), true );
			$rows[]  = [
				'id'             => (int) ( $row['id'] ?? 0 ),
				'created_at'     => (string) ( $row['created_at'] ?? '' ),
				'consent_id'     => (string) ( $row['consent_id'] ?? '' ),
				'method'         => (string) ( $row['method'] ?? '' ),
				'gpc'            => ! empty( $row['gpc'] ),
				'policy_version' => (int) ( $row['policy_version'] ?? 0 ),
				'choices'        => is_array( $choices ) ? $choices : [],
				'path'           => (string) ( $row['path'] ?? '' ),
				'ua_family'      => (string) ( $row['ua_family'] ?? '' ),
			];
		}
		return new \WP_REST_Response(
			[
				'rows'     => $rows,
				'total'    => $result['total'],
				'page'     => $page,
				'per_page' => self::PER_PAGE,
				'pages'    => (int) ceil( $result['total'] / self::PER_PAGE ),
			],
			200
		);
	}

	public function get_log_counts( $request ) {
		$filters = $this->log_filters( $request, false );
		if ( $filters instanceof \WP_Error ) {
			return $filters;
		}
		return new \WP_REST_Response( $this->log->counts( (string) ( $filters['from'] ?? '' ), (string) ( $filters['to'] ?? '' ) ), 200 );
	}

	/**
	 * Stream the filtered log as a CSV download and end the request.
	 */
	public function export_log( $request ) {
		$filters = $this->log_filters( $request, true );
		if ( $filters instanceof \WP_Error ) {
			return $filters;
		}
		if ( ! headers_sent() ) {
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="agc-consent-log-' . gmdate( 'Y-m-d' ) . '.csv"' );
			header( 'Cache-Control: no-store' );
		}
		$stream = fopen( 'php://output', 'w' );
		$this->write_csv( $stream, $filters );
		fclose( $stream );
		exit;
	}

	/**
	 * Write the header row and every matching log row to a stream.
	 *
	 * @param resource $stream  Writable stream.
	 * @param array    $filters Log filters.
	 */
	public function write_csv( $stream, array $filters ): void {
		fputcsv( $stream, self::CSV_COLUMNS, ',', '"', '' );
		foreach ( $this->log->export_rows( $filters ) as $row ) {
			$cells = [];
			foreach ( self::CSV_COLUMNS as $column ) {
				$cells[] = self::csv_safe( (string) ( $row[ $column ] ?? '' ) );
			}
			fputcsv( $stream, $cells, ',', '"', '' );
		}
	}

	/**
	 * Stop spreadsheets running a cell as a formula.
	 */
	public static function csv_safe( string $cell ): string {
		return '' !== $cell && false !== strpos( "=+-@\t\r", $cell[0] ) ? "'" . $cell : $cell;
	}

	// Policy, identity ---------------------------------------------------------------

	public function bump_policy( $request ) {
		return new \WP_REST_Response( [ 'policy_version' => Settings::bump_policy_version() ], 200 );
	}

	public function me( $request ) {
		return new \WP_REST_Response( $this->me_data(), 200 );
	}

	public function claim( $request ) {
		$user = $this->user();
		if ( ! AgencyMode::can_claim() ) {
			return $this->error( 'agc_cannot_claim', __( 'Agency control cannot be claimed.', 'augrafi-consent' ), 403 );
		}
		try {
			AgencyMode::claim( $user );
		} catch ( \RuntimeException $e ) {
			return $this->error( 'agc_cannot_claim', __( 'Agency control cannot be claimed.', 'augrafi-consent' ), 403 );
		}
		return new \WP_REST_Response( $this->me_data(), 200 );
	}

	// Pages -----------------------------------------------------------------------

	/**
	 * Create the draft "Cookie Policy" page holding the declaration shortcode, or return the one already stored.
	 */
	public function create_cookie_policy_page( $request ) {
		$stored = (int) Settings::get()['cookie_policy_page_id'];
		if ( $stored > 0 ) {
			$post = get_post( $stored );
			if ( $post && 'page' === $post->post_type && 'trash' !== $post->post_status ) {
				return new \WP_REST_Response( [ 'id' => $stored, 'edit_url' => (string) get_edit_post_link( $stored, 'raw' ) ], 200 );
			}
		}
		$id = wp_insert_post(
			[
				'post_title'   => __( 'Cookie Policy', 'augrafi-consent' ),
				'post_content' => '[agc_cookie_declaration]',
				'post_status'  => 'draft',
				'post_type'    => 'page',
			]
		);
		if ( is_wp_error( $id ) || (int) $id <= 0 ) {
			return $this->error( 'agc_page_failed', __( 'The page could not be created.', 'augrafi-consent' ), 500 );
		}
		Settings::update( [ 'cookie_policy_page_id' => (int) $id ] );
		return new \WP_REST_Response( [ 'id' => (int) $id, 'edit_url' => (string) get_edit_post_link( (int) $id, 'raw' ) ], 200 );
	}

	// Helpers ---------------------------------------------------------------------

	private function me_data(): array {
		$agency = AgencyMode::is_agency_user( $this->user() );
		$data   = [
			'agency'      => $agency,
			'agency_mode' => (bool) Settings::get()['agency_mode'],
			'can_claim'   => AgencyMode::can_claim(),
			'conflicts'   => ConflictDetector::active(),
		];
		if ( $agency ) {
			// Only agency users manage the agency list, so only they get the account picker and the claim log.
			$data['users']  = $this->admin_users();
			$data['claims'] = $this->claims();
		}
		return $data;
	}

	/**
	 * @return array[] Administrators, for the agency user picker.
	 */
	private function admin_users(): array {
		$out = [];
		foreach ( get_users( [ 'capability' => 'manage_options', 'fields' => [ 'ID', 'display_name', 'user_email' ] ] ) as $user ) {
			$out[] = [
				'id'    => (int) $user->ID,
				'name'  => (string) $user->display_name,
				'email' => (string) $user->user_email,
			];
		}
		return $out;
	}

	/**
	 * @return array[] Who claimed agency control and when.
	 */
	private function claims(): array {
		$stored = get_option( AgencyMode::CLAIMS_OPTION, [] );
		$out    = [];
		foreach ( is_array( $stored ) ? $stored : [] as $claim ) {
			if ( ! is_array( $claim ) || empty( $claim['user_id'] ) ) {
				continue;
			}
			$id    = (int) $claim['user_id'];
			$user  = get_userdata( $id );
			$out[] = [
				'user_id' => $id,
				'name'    => $user ? (string) $user->display_name : sprintf( 'User #%d', $id ),
				'time'    => (int) ( $claim['time'] ?? 0 ),
			];
		}
		return $out;
	}

	private function settings_view(): array {
		return AgencyMode::filter_for_user( Settings::get(), AgencyMode::restricted_settings(), $this->user() );
	}

	private function style_view(): array {
		return AgencyMode::filter_for_user( StyleSettings::get(), AgencyMode::restricted_style(), $this->user() );
	}

	private function user(): int {
		return (int) get_current_user_id();
	}

	private function body( $request ): array {
		$data = $request->get_json_params();
		if ( ! is_array( $data ) ) {
			$data = $request->get_body_params();
		}
		return is_array( $data ) ? $data : [];
	}

	/**
	 * Validate from, to, method and (optionally) consent_id.
	 *
	 * @return array|\WP_Error
	 */
	private function log_filters( $request, bool $with_search ) {
		$filters = [];
		foreach ( [ 'from', 'to' ] as $key ) {
			$value = $request->get_param( $key );
			if ( null === $value || '' === $value ) {
				continue;
			}
			if ( ! is_string( $value ) || ! self::is_date( $value ) ) {
				/* translators: %s: parameter name */
				return $this->error( 'agc_invalid_date', sprintf( __( 'Parameter %s must be a date in YYYY-MM-DD format.', 'augrafi-consent' ), $key ) );
			}
			$filters[ $key ] = $value;
		}
		if ( $with_search ) {
			$method = $request->get_param( 'method' );
			if ( null !== $method && '' !== $method ) {
				if ( ! is_string( $method ) || ! in_array( $method, LogRepository::METHODS, true ) ) {
					return $this->error( 'agc_invalid_method', __( 'Unknown consent method.', 'augrafi-consent' ) );
				}
				$filters['method'] = $method;
			}
			$consent_id = $request->get_param( 'consent_id' );
			if ( is_string( $consent_id ) && '' !== $consent_id ) {
				$filters['consent_id'] = substr( $consent_id, 0, 36 );
			}
		}
		return $filters;
	}

	/**
	 * @return int|\WP_Error
	 */
	private function page( $request ) {
		$page = $request->get_param( 'page' );
		if ( null === $page || '' === $page ) {
			return 1;
		}
		if ( ( is_int( $page ) || ( is_string( $page ) && ctype_digit( $page ) ) ) && (int) $page >= 1 ) {
			return (int) $page;
		}
		return $this->error( 'agc_invalid_page', __( 'Page must be 1 or higher.', 'augrafi-consent' ) );
	}

	private static function is_date( string $value ): bool {
		$d = \DateTime::createFromFormat( '!Y-m-d', $value );
		return false !== $d && $d->format( 'Y-m-d' ) === $value;
	}

	private function error( string $code, string $message, int $status = 400 ): \WP_Error {
		return new \WP_Error( $code, $message, [ 'status' => $status ] );
	}
}
