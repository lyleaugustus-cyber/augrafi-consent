<?php
namespace Augrafi\Consent\Update;

defined( 'ABSPATH' ) || exit;

/**
 * Private-release updates through Plugin Update Checker v5.
 *
 * The checker reads a public JSON metadata file at AGC_UPDATE_URL. No token is sent. With no URL
 * configured nothing is registered and no request is made.
 */
class Updater {

	const SLUG = 'augrafi-consent';

	/**
	 * Metadata URL: the AGC_UPDATE_URL constant (empty by default), filterable.
	 */
	public static function update_url(): string {
		$default = defined( 'AGC_UPDATE_URL' ) ? (string) AGC_UPDATE_URL : '';
		/** Filter the update metadata URL. An empty string turns updates off. @param string $url */
		return (string) apply_filters( 'agc_update_url', $default );
	}

	/**
	 * HTTP arguments for update requests. The filter is the hook for a future licence key;
	 * by default nothing is added, so no Authorization header is ever sent.
	 *
	 * @param array $args Arguments the checker built.
	 */
	public static function request_args( array $args ): array {
		/** @param array $args wp_remote_get() arguments. */
		$filtered = apply_filters( 'agc_update_request_args', $args );
		return is_array( $filtered ) ? $filtered : $args;
	}

	/**
	 * @param string        $plugin_file Main plugin file.
	 * @param callable|null $factory     Builds the checker: fn( $url, $plugin_file, $slug ). Defaults to Plugin Update Checker; a seam for tests.
	 * @return object|null The checker, or null when updates are off.
	 */
	public static function boot( string $plugin_file, ?callable $factory = null ) {
		$url = self::update_url();
		if ( '' === $url ) {
			return null;
		}
		if ( null === $factory ) {
			if ( ! class_exists( '\YahnisElsts\PluginUpdateChecker\v5\PucFactory' ) ) {
				return null;
			}
			$factory = [ '\YahnisElsts\PluginUpdateChecker\v5\PucFactory', 'buildUpdateChecker' ];
		}
		$checker = $factory( $url, $plugin_file, self::SLUG );
		$checker->addHttpRequestArgFilter( [ self::class, 'request_args' ] );
		return $checker;
	}
}
