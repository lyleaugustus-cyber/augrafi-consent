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
	}
}
