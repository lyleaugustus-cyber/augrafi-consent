<?php
/**
 * Plugin Name: AGC E2E trackers
 * Description: Adds trackers through wp_enqueue_script, to prove they are blocked like hand-pasted ones.
 */

add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_enqueue_script( 'e2e-gtm', 'https://www.googletagmanager.com/gtm.js?id=GTM-E2E0001&src=enqueue', [], null, false ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
		wp_enqueue_script( 'e2e-fbevents', 'https://connect.facebook.net/en_US/fbevents.js?src=enqueue', [], null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
	}
);
