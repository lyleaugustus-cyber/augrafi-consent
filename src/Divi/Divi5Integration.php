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
	 * Verified against Divi 5.19.1: Divi 5 keeps a backward-compatibility layer for Divi 4 modules. A class extending
	 * `ET_Builder_Module` and created on `et_builder_ready` is registered as a shortcode module: Divi loads the shortcode
	 * framework lazily and fires `et_builder_ready` itself (includes/builder/class-et-builder-module-shortcode-manager.php,
	 * `register_third_party_modules()`), records the slug in `et_divi[all_third_party_shortcode_slugs]`, renders it on the
	 * front end, and sends its definition to the Visual Builder (REST `divi/v1/settings-data/after-app-load`). A native Divi 5
	 * module (block.json plus a JS bundle built with Divi's `@divi/*` packages) is not needed and is not implemented here.
	 * Everything is guarded, so a mismatch does nothing.
	 */
	public static function register_module(): void {
		if ( ! SiteMatcher::is_divi5() || ! class_exists( '\ET_Builder_Module' ) ) {
			return;
		}
		require_once __DIR__ . '/PreferencesLinkModule.php';
		new PreferencesLinkModule();
	}
}
