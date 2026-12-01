<?php
namespace Augrafi\Consent\Conflicts;

defined( 'ABSPATH' ) || exit;

/**
 * Finds other consent plugins that are active, so the dashboard can warn about double banners.
 */
class ConflictDetector {

	/** Plugin main file => display name. */
	const KNOWN = [
		'complianz-gdpr/complianz-gpdr.php'               => 'Complianz',
		'complianz-gdpr-premium/complianz-gpdr-premium.php' => 'Complianz',
		'cookie-law-info/cookie-law-info.php'             => 'CookieYes',
		'cookiebot/cookiebot.php'                         => 'Cookiebot',
		'borlabs-cookie/borlabs-cookie.php'               => 'Borlabs Cookie',
		'gdpr-cookie-compliance/moove-gdpr.php'           => 'GDPR Cookie Compliance',
		'real-cookie-banner/index.php'                    => 'Real Cookie Banner',
		'real-cookie-banner-pro/index.php'                => 'Real Cookie Banner',
		'cookie-notice/cookie-notice.php'                 => 'Cookie Notice',
	];

	/**
	 * @return string[] Display names of active conflicting plugins, each listed once.
	 */
	public static function active(): array {
		if ( ! function_exists( 'is_plugin_active' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$names = [];
		foreach ( self::KNOWN as $file => $name ) {
			if ( is_plugin_active( $file ) && ! in_array( $name, $names, true ) ) {
				$names[] = $name;
			}
		}
		return $names;
	}
}
