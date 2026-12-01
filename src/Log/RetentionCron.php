<?php
namespace Augrafi\Consent\Log;

use Augrafi\Consent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Daily purge of consent log rows past the retention period.
 */
class RetentionCron {

	const HOOK = 'agc_purge_log';

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time(), 'daily', self::HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	public static function run(): void {
		global $wpdb;
		$settings = Settings::get();
		( new LogRepository( $wpdb ) )->purge_older_than( (int) $settings['log_retention_months'] );
	}
}
