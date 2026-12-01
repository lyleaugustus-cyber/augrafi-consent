<?php
namespace Augrafi\Consent\Rest;

use Augrafi\Consent\Log\IpHasher;
use Augrafi\Consent\Log\LogRepository;
use Augrafi\Consent\Services\ServiceLibrary;
use Augrafi\Consent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Public endpoint that records a visitor's consent decision as proof of consent.
 */
class ConsentController {

	const NAMESPACE_    = 'agc/v1';
	const ROUTE         = '/consent';
	const METHODS       = [ 'accept_all', 'reject_all', 'custom', 'embed_placeholder' ];
	const MAX_BODY      = 8192;
	const MAX_PATH      = 255;
	const RATE_LIMIT    = 120;
	const RATE_PREFIX   = 'agc_rl_';
	const UUID_V4_REGEX = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';

	/** @var LogRepository */
	private $log;
	/** @var ServiceLibrary */
	private $services;

	public function __construct( LogRepository $log, ServiceLibrary $services ) {
		$this->log      = $log;
		$this->services = $services;
	}

	/**
	 * Hook on rest_api_init. The controller is built per request, when the route runs.
	 */
	public static function register(): void {
		register_rest_route(
			self::NAMESPACE_,
			self::ROUTE,
			[
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function ( $request ) {
					global $wpdb;
					$controller = new self( new LogRepository( $wpdb ), new ServiceLibrary( Settings::get() ) );
					return $controller->handle( $request );
				},
			]
		);
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle( $request ) {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';

		$retry_after = $this->rate_limited( $ip );
		if ( $retry_after > 0 ) {
			// A response (not a WP_Error) so the Retry-After header reaches the client.
			$response = new \WP_REST_Response(
				[
					'code'    => 'agc_rate_limited',
					'message' => __( 'Too many requests.', 'augrafi-consent' ),
					'data'    => [ 'status' => 429 ],
				],
				429
			);
			$response->header( 'Retry-After', (string) $retry_after );
			return $response;
		}

		$raw = (string) $request->get_body();
		if ( strlen( $raw ) > self::MAX_BODY ) {
			return $this->error( 'agc_body_too_large', __( 'Request body too large.', 'augrafi-consent' ), 413 );
		}

		// navigator.sendBeacon posts text/plain, so WordPress does not parse the JSON for us.
		$body = $request->get_json_params();
		if ( empty( $body ) || ! is_array( $body ) ) {
			$body = json_decode( $raw, true );
		}
		if ( ! is_array( $body ) ) {
			return $this->error( 'agc_invalid_body', __( 'Invalid request body.', 'augrafi-consent' ) );
		}

		$id = isset( $body['id'] ) && is_string( $body['id'] ) ? $body['id'] : '';
		if ( 1 !== preg_match( self::UUID_V4_REGEX, $id ) ) {
			return $this->error( 'agc_invalid_id', __( 'Invalid consent id.', 'augrafi-consent' ) );
		}

		$method = isset( $body['m'] ) && is_string( $body['m'] ) ? $body['m'] : '';
		if ( ! in_array( $method, self::METHODS, true ) ) {
			return $this->error( 'agc_invalid_method', __( 'Invalid consent method.', 'augrafi-consent' ) );
		}

		$settings = Settings::get();
		$version  = isset( $body['v'] ) && ( is_int( $body['v'] ) || ( is_string( $body['v'] ) && ctype_digit( $body['v'] ) ) ) ? (int) $body['v'] : -1;
		if ( $version !== (int) $settings['policy_version'] ) {
			return $this->error( 'agc_stale_version', __( 'Policy version is out of date.', 'augrafi-consent' ) );
		}

		if ( ! isset( $body['s'] ) || ! is_array( $body['s'] ) ) {
			return $this->error( 'agc_invalid_body', __( 'Invalid request body.', 'augrafi-consent' ) );
		}
		$choices = [];
		foreach ( $body['s'] as $service_id => $on ) {
			$service_id = (string) $service_id;
			if ( null !== $this->services->get( $service_id ) ) {
				$choices[ $service_id ] = filter_var( $on, FILTER_VALIDATE_BOOLEAN );
			}
		}

		$path = isset( $body['path'] ) && is_string( $body['path'] ) ? $body['path'] : '';
		if ( '' === $path || '/' !== $path[0] || strlen( $path ) > self::MAX_PATH || ( isset( $path[1] ) && '/' === $path[1] ) ) {
			$path = '/';
		}

		$inserted = $this->log->insert(
			[
				'consent_id'     => $id,
				'policy_version' => $version,
				'choices'        => $choices,
				'method'         => $method,
				'gpc'            => isset( $body['gpc'] ) && filter_var( $body['gpc'], FILTER_VALIDATE_BOOLEAN ),
				'path'           => $path,
				'ip'             => $ip,
				'user_agent'     => $ua,
			]
		);
		if ( ! $inserted ) {
			return $this->error( 'agc_log_failed', __( 'Could not record consent.', 'augrafi-consent' ), 500 );
		}
		return new \WP_REST_Response( [ 'ok' => true ], 201 );
	}

	/**
	 * Count this request against the caller's hourly budget. The window opens at the first request.
	 *
	 * @return int 0 when allowed; otherwise the seconds until the window resets.
	 */
	private function rate_limited( string $ip ): int {
		$key   = self::RATE_PREFIX . IpHasher::hash( $ip );
		$state = get_transient( $key );
		$now   = time();
		/** Requests per IP per hour. Raise it behind a shared NAT. @param int $limit */
		$limit = max( 1, (int) apply_filters( 'agc_consent_rate_limit', self::RATE_LIMIT ) );

		if ( ! is_array( $state ) || ! isset( $state['count'], $state['expires'] ) || $state['expires'] <= $now ) {
			set_transient( $key, [ 'count' => 1, 'expires' => $now + HOUR_IN_SECONDS ], HOUR_IN_SECONDS );
			return 0;
		}
		if ( (int) $state['count'] >= $limit ) {
			return max( 1, (int) $state['expires'] - $now );
		}
		set_transient( $key, [ 'count' => (int) $state['count'] + 1, 'expires' => (int) $state['expires'] ], max( 1, (int) $state['expires'] - $now ) );
		return 0;
	}

	private function error( string $code, string $message, int $status = 400 ): \WP_Error {
		return new \WP_Error( $code, $message, [ 'status' => $status ] );
	}
}
