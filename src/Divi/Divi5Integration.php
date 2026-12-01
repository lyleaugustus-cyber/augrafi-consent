<?php
namespace Augrafi\Consent\Divi;

use Augrafi\Consent\Style\SiteMatcher;

defined( 'ABSPATH' ) || exit;

/**
 * Divi 5 only. Divi 4 gets no module.
 */
class Divi5Integration {

	/**
	 * Hook the module registration; Divi 5 is detected when the hook fires (register_module).
	 */
	public static function init(): void {
		// Not gated on Divi here: plugins load before the Divi theme defines its constants. The hook never fires without Divi.
		add_action( 'et_builder_ready', [ self::class, 'register_module' ] );
	}

	/**
	 * Register the "Cookie Preferences Link" module.
	 *
	 * TODO-verify against Divi 5 on a real site: the registration hook and the module base class are
	 * assumed from Divi's legacy-compatible module API. Everything is guarded, so a mismatch does nothing.
	 */
	public static function register_module(): void {
		if ( ! SiteMatcher::is_divi5() || ! class_exists( '\ET_Builder_Module' ) ) {
			return;
		}
		require_once __DIR__ . '/PreferencesLinkModule.php';
		new PreferencesLinkModule();
	}
}
