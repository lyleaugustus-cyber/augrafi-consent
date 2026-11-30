<?php
/**
 * Global helper functions (autoloaded by Composer).
 *
 * @package Augrafi\Consent
 */

use Augrafi\Consent\Consent\ConsentCookie;
use Augrafi\Consent\Services\ServiceLibrary;
use Augrafi\Consent\Settings\Settings;

if ( ! function_exists( 'agc_has_consent' ) ) {
	/**
	 * Whether the current visitor consented to a service id or category.
	 * Use it to gate your own tracking code, e.g. agc_has_consent( 'analytics' ).
	 *
	 * @param string $key Service id or category (necessary, preferences, analytics, marketing).
	 */
	function agc_has_consent( string $key ): bool {
		static $cache = null;

		if ( null === $cache ) {
			$settings = Settings::get();
			$raw      = isset( $_COOKIE[ ConsentCookie::NAME ] ) && is_string( $_COOKIE[ ConsentCookie::NAME ] )
				? wp_unslash( $_COOKIE[ ConsentCookie::NAME ] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- parsed and validated by ConsentCookie::parse().
				: null;
			$state    = ConsentCookie::parse( $raw, (int) $settings['policy_version'], (int) $settings['consent_months'] );
			$cache    = [
				'state' => $state,
				'lib'   => new ServiceLibrary( $settings ),
			];
		}

		if ( 'necessary' === $key ) {
			return true;
		}
		return null !== $cache['state'] && ConsentCookie::has( $cache['state'], $key, $cache['lib'] );
	}
}
