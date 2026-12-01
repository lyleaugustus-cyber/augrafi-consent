<?php
namespace Augrafi\Consent\Access;

use Augrafi\Consent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Agency mode: hides risky settings from client admins. The REST controllers call
 * these helpers so the lock is enforced on the server, not only in the UI.
 */
class AgencyMode {

	const CLAIMS_OPTION = 'agc_agency_claims';

	/**
	 * Settings keys hidden from non-agency users while Agency mode is on.
	 *
	 * @return string[]
	 */
	public static function restricted_settings(): array {
		return [ 'custom_rules', 'services_necessary', 'consent_mode', 'disable_for_admins', 'agency_mode', 'agency_users', 'delete_data_on_uninstall' ];
	}

	/**
	 * Style keys hidden from non-agency users while Agency mode is on.
	 *
	 * @return string[]
	 */
	public static function restricted_style(): array {
		return [ 'custom_css' ];
	}

	/**
	 * Settings keys only an agency user may change, whether or not Agency mode is on.
	 *
	 * @return string[]
	 */
	public static function always_locked(): array {
		return [ 'agency_mode', 'agency_users' ];
	}

	public static function is_agency_user( int $user_id ): bool {
		return $user_id > 0 && in_array( $user_id, self::agency_users(), true );
	}

	/**
	 * Remove restricted keys when Agency mode is on and the user is not an agency user.
	 */
	public static function filter_for_user( array $data, array $restricted, int $user_id ): array {
		if ( self::is_agency_user( $user_id ) || ! Settings::get()['agency_mode'] ) {
			return $data;
		}
		return array_diff_key( $data, array_flip( $restricted ) );
	}

	/**
	 * Same as filter_for_user(), and a non-agency user can never change the agency
	 * switch or the agency user list, even with Agency mode off.
	 */
	public static function filter_for_write( array $data, array $restricted, int $user_id ): array {
		$data = self::filter_for_user( $data, $restricted, $user_id );
		if ( ! self::is_agency_user( $user_id ) ) {
			$data = array_diff_key( $data, array_flip( self::always_locked() ) );
		}
		return $data;
	}

	/**
	 * Activation hook: the activating user becomes an agency user when there is none yet.
	 */
	public static function on_activation(): void {
		$user_id = (int) get_current_user_id();
		if ( $user_id > 0 && ! self::agency_users() ) {
			Settings::update( [ 'agency_users' => [ $user_id ] ] );
		}
	}

	/**
	 * True when no agency user is left: every listed account is deleted or no longer an administrator.
	 */
	public static function can_claim(): bool {
		foreach ( self::agency_users() as $id ) {
			if ( user_can( $id, 'manage_options' ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Make the user an agency user and record who claimed control and when.
	 *
	 * @throws \RuntimeException When the user is not an administrator or an agency admin still exists.
	 */
	public static function claim( int $user_id ): void {
		if ( $user_id <= 0 || ! user_can( $user_id, 'manage_options' ) || ! self::can_claim() ) {
			throw new \RuntimeException( 'Agency control cannot be claimed.' );
		}
		Settings::update( [ 'agency_users' => array_merge( self::agency_users(), [ $user_id ] ) ] );

		$claims = get_option( self::CLAIMS_OPTION, [] );
		if ( ! is_array( $claims ) ) {
			$claims = [];
		}
		$claims[] = [
			'user_id' => $user_id,
			'time'    => time(),
		];
		update_option( self::CLAIMS_OPTION, $claims, false );
	}

	/**
	 * @return int[]
	 */
	private static function agency_users(): array {
		return array_map( 'intval', Settings::get()['agency_users'] );
	}
}
