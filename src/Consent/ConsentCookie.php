<?php
namespace Augrafi\Consent\Consent;

use Augrafi\Consent\Services\ServiceLibrary;
use Augrafi\Consent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Server-side reader for the `agc_consent` cookie written by the browser.
 *
 * Value is encodeURIComponent(JSON) of
 * {"id":uuid,"v":policy_version,"t":unix_seconds,"s":{service_id:0|1},"m":mode,"gpc":0|1,"am":[service ids]}.
 */
class ConsentCookie {

	const NAME      = 'agc_consent';
	const MAX_BYTES = 4096;

	/**
	 * Parse and validate a raw cookie value.
	 *
	 * @param string|null $raw            Cookie value, URL-encoded or already decoded.
	 * @param int         $policy_version Current policy version; other versions are stale.
	 * @param int         $months         Consent lifetime in months.
	 * @return array|null Normalised state, or null when missing, invalid, stale or expired.
	 */
	public static function parse( ?string $raw, int $policy_version, int $months ): ?array {
		if ( null === $raw || '' === $raw || strlen( $raw ) > self::MAX_BYTES ) {
			return null;
		}

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			$decoded = rawurldecode( $raw );
			$data    = $decoded !== $raw ? json_decode( $decoded, true ) : null;
		}
		if ( ! is_array( $data ) || ( [] !== $data && array_keys( $data ) === range( 0, count( $data ) - 1 ) ) ) {
			return null;
		}
		if ( ! isset( $data['s'], $data['v'], $data['t'] ) || ! is_array( $data['s'] ) || ! is_int( $data['v'] ) || ! is_int( $data['t'] ) ) {
			return null;
		}
		if ( $data['v'] !== $policy_version ) {
			return null;
		}

		$now = time();
		if ( $data['t'] < $now - $months * 30 * 86400 || $data['t'] > $now + 86400 ) {
			return null;
		}

		$services = [];
		foreach ( $data['s'] as $id => $on ) {
			$services[ (string) $id ] = empty( $on ) ? 0 : 1;
		}
		$am = [];
		if ( isset( $data['am'] ) && is_array( $data['am'] ) ) {
			foreach ( $data['am'] as $id ) {
				if ( is_string( $id ) ) {
					$am[] = $id;
				}
			}
		}

		return [
			'id'  => isset( $data['id'] ) && is_string( $data['id'] ) ? $data['id'] : '',
			'v'   => $data['v'],
			't'   => $data['t'],
			's'   => $services,
			'm'   => isset( $data['m'] ) && is_string( $data['m'] ) ? $data['m'] : '',
			'gpc' => empty( $data['gpc'] ) ? 0 : 1,
			'am'  => $am,
		];
	}

	/**
	 * Whether the visitor consented to a service or a whole category.
	 *
	 * @param array          $state Parsed state from parse().
	 * @param string         $key   Service id or category.
	 * @param ServiceLibrary $lib   Service library (effective categories).
	 */
	public static function has( array $state, string $key, ServiceLibrary $lib ): bool {
		if ( 'necessary' === $key ) {
			return true;
		}
		$on = isset( $state['s'] ) && is_array( $state['s'] ) ? $state['s'] : [];

		if ( in_array( $key, Settings::CATEGORIES, true ) ) {
			$settings = Settings::get();
			$hidden   = is_array( $settings['services_hidden'] ) ? $settings['services_hidden'] : [];
			$found    = false;
			foreach ( $lib->all() as $service ) {
				if ( in_array( $service->id, $hidden, true ) || $lib->effective_category( $service->id ) !== $key ) {
					continue;
				}
				$found = true;
				if ( empty( $on[ $service->id ] ) ) {
					return false;
				}
			}
			return $found;
		}

		if ( null === $lib->get( $key ) ) {
			return false;
		}
		if ( 'necessary' === $lib->effective_category( $key ) ) {
			return true;
		}
		return ! empty( $on[ $key ] );
	}
}
