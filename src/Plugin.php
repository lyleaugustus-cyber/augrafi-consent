<?php
namespace Augrafi\Consent;

defined( 'ABSPATH' ) || exit;

class Plugin {

	/**
	 * Bootstrap the plugin. Later features register their hooks here.
	 */
	public static function boot( string $plugin_file ): void {
		// Priority 0: start early so this is the outer buffer; its callback runs last, on the output of any inner (cache/optimiser) buffers.
		add_action( 'template_redirect', [ Blocker\OutputBuffer::class, 'start' ], 0 );
		add_filter( 'wp_resource_hints', [ Blocker\ResourceHints::class, 'filter' ], 10, 2 );
		// Priority 1: the denied-by-default signal must come before any Google tag in <head>.
		add_action( 'wp_head', [ ConsentMode\ConsentMode::class, 'print_head_script' ], 1 );
		// Priority 1: our deferred bundle is queued first. Config and CSS variables print at wp_head 2, before scripts (9) and styles (8).
		add_action( 'wp_enqueue_scripts', [ Frontend\Assets::class, 'enqueue' ], 1 );
		add_action( 'wp_head', [ Frontend\Assets::class, 'print_head' ], 2 );
		add_filter( 'script_loader_tag', [ Frontend\Assets::class, 'mark_script_tag' ], 10, 2 );

		// Consent log: table created on activation, upgraded when agc_db_version differs, purged daily.
		register_activation_hook(
			$plugin_file,
			static function (): void {
				( new Log\LogTable() )->install();
				Log\RetentionCron::schedule();
				Access\AgencyMode::on_activation();
			}
		);
		register_deactivation_hook( $plugin_file, [ Log\RetentionCron::class, 'unschedule' ] );
		add_action(
			'plugins_loaded',
			static function (): void {
				( new Log\LogTable() )->maybe_upgrade();
				// Idempotent: restores the purge job if it was lost (cron cleared, site migrated).
				Log\RetentionCron::schedule();
			}
		);
		add_action( 'rest_api_init', [ Rest\ConsentController::class, 'register' ] );
		add_action( 'rest_api_init', [ Rest\AdminController::class, 'register' ] );
		add_action( 'agc_register_admin_routes', [ Rest\AdminController::class, 'register_scan_route' ] );
		add_action( 'agc_register_admin_routes', [ Rest\AdminController::class, 'register_match_site_route' ] );
		add_action( 'agc_register_admin_routes', [ Rest\AdminController::class, 'register_cookie_policy_route' ] );
		add_action( 'init', [ Frontend\Shortcodes::class, 'register' ] );
		add_action( Log\RetentionCron::HOOK, [ Log\RetentionCron::class, 'run' ] );

		// Translation plugins list our texts once their own hooks are ready.
		add_action( 'init', [ I18n\StringRegistry::class, 'register' ], 20 );
		Update\Updater::boot( $plugin_file );

		Divi\Divi5Integration::init();
		Admin\Menu::init();
	}
}
