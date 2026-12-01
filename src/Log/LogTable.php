<?php
namespace Augrafi\Consent\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the consent log table.
 */
class LogTable {

	const DB_VERSION        = '1';
	const VERSION_OPTION    = 'agc_db_version';

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'agc_consent_log';
	}

	public function install(): void {
		global $wpdb;
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  consent_id CHAR(36) NOT NULL,
  created_at DATETIME NOT NULL,
  policy_version INT NOT NULL DEFAULT 1,
  choices LONGTEXT NOT NULL,
  method VARCHAR(20) NOT NULL,
  gpc TINYINT(1) NOT NULL DEFAULT 0,
  path VARCHAR(255) NOT NULL DEFAULT '',
  ip_hash CHAR(16) NOT NULL DEFAULT '',
  ua_family VARCHAR(64) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY consent_id (consent_id),
  KEY created_at (created_at),
  KEY method (method)
) {$charset};";

		dbDelta( $sql );
		update_option( self::VERSION_OPTION, self::DB_VERSION );
	}

	public function maybe_upgrade(): void {
		if ( get_option( self::VERSION_OPTION, '' ) !== self::DB_VERSION ) {
			$this->install();
		}
	}
}
