<?php
namespace Augrafi\Consent\Blocker;

use Augrafi\Consent\Services\ServiceLibrary;
use Augrafi\Consent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * wp_resource_hints filter: WordPress adds dns-prefetch/preconnect links for the hosts of scripts it
 * enqueues. For a paused tracker that is a lookup (or connection) to the tracker before consent, so
 * those hosts are dropped. The Rewriter removes the same links from the final HTML for hints other code printed.
 */
class ResourceHints {

	private const RELATIONS = [ 'dns-prefetch', 'preconnect' ];

	/** In advanced Consent Mode the Google tags load straight away, so their hints stay (see Rewriter). */
	private const ADVANCED_MODE_SERVICES = [ 'ga4', 'gtm', 'google-ads' ];

	/**
	 * @param array  $urls          Hint entries: URL strings or arrays with an `href`.
	 * @param string $relation_type 'dns-prefetch', 'preconnect', 'prefetch' or 'prerender'.
	 * @return array
	 */
	public static function filter( $urls, $relation_type ) {
		if ( ! is_array( $urls ) || ! in_array( $relation_type, self::RELATIONS, true ) || ! Exclusions::should_rewrite() ) {
			return $urls;
		}
		$settings = Settings::get();
		$library  = new ServiceLibrary( $settings );
		$advanced = 'advanced' === $settings['consent_mode'];

		return array_values(
			array_filter(
				$urls,
				static function ( $entry ) use ( $library, $advanced ) {
					$href    = is_array( $entry ) ? (string) ( $entry['href'] ?? '' ) : (string) $entry;
					$service = $library->match_host( $href );
					if ( null === $service || 'necessary' === $library->effective_category( $service->id ) ) {
						return true;
					}
					return $advanced && in_array( $service->id, self::ADVANCED_MODE_SERVICES, true );
				}
			)
		);
	}
}
