<?php
namespace Augrafi\Consent\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings, stored in the single autoloaded option `agc_settings`.
 */
class Settings {

	const OPTION     = 'agc_settings';
	const REGIONS    = [ 'eu', 'za', 'us', 'other' ];
	const MODES      = [ 'basic', 'advanced' ];
	const CATEGORIES = [ 'necessary', 'preferences', 'analytics', 'marketing' ];
	const MIN_PATTERN_LENGTH = 4;

	/**
	 * Default values for every setting.
	 */
	public static function defaults(): array {
		return [
			'enabled'                 => false,
			'wizard_done'             => false,
			'regions'                 => [],
			'company_name'            => '',
			'contact_email'           => '',
			'privacy_page_id'         => 0,
			'cookie_policy_page_id'   => 0,
			'services_hidden'         => [],
			'services_necessary'      => [],
			'custom_rules'            => [],
			'consent_months'          => 12,
			'policy_version'          => 1,
			'consent_mode'            => 'basic',
			'disable_for_admins'      => false,
			'floating_button'         => true,
			'credit_link'             => false,
			'log_retention_months'    => 36,
			'delete_data_on_uninstall' => false,
			'agency_mode'             => true,
			'agency_users'            => [],
			'texts'                   => self::default_texts(),
		];
	}

	/**
	 * Default editable strings.
	 */
	public static function default_texts(): array {
		return [
			'title'                  => __( 'We value your privacy', 'augrafi-consent' ),
			'message'                => __( 'We use cookies to run this site, understand how it is used and, with your permission, to show relevant content. You can accept all, reject all or choose.', 'augrafi-consent' ),
			'accept'                 => __( 'Accept all', 'augrafi-consent' ),
			'reject'                 => __( 'Reject all', 'augrafi-consent' ),
			'preferences'            => __( 'Preferences', 'augrafi-consent' ),
			'save'                   => __( 'Save choices', 'augrafi-consent' ),
			'necessary_description'  => __( 'Needed for the site to work. These are always on.', 'augrafi-consent' ),
			'preferences_description' => __( 'Remember your settings, such as language or region.', 'augrafi-consent' ),
			'analytics_description'  => __( 'Help us understand how visitors use the site.', 'augrafi-consent' ),
			'marketing_description'  => __( 'Used to show you relevant ads and measure campaigns.', 'augrafi-consent' ),
			'placeholder'            => __( 'This content needs your consent to load.', 'augrafi-consent' ),
			'placeholder_button'     => __( 'Allow and load', 'augrafi-consent' ),
			'do_not_sell'            => __( 'Do not sell or share my personal information', 'augrafi-consent' ),
		];
	}

	/**
	 * Current settings: stored values merged over defaults.
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, [] );
		if ( ! is_array( $stored ) ) {
			$stored = [];
		}
		$defaults = self::defaults();
		$merged   = array_merge( $defaults, array_intersect_key( $stored, $defaults ) );
		$texts    = isset( $stored['texts'] ) && is_array( $stored['texts'] ) ? $stored['texts'] : [];

		$merged['texts'] = array_merge( $defaults['texts'], array_intersect_key( $texts, $defaults['texts'] ) );
		// An empty label would leave a button with no accessible name (WCAG), so empty falls back to the default.
		foreach ( $merged['texts'] as $name => $text ) {
			if ( ! is_string( $text ) || '' === trim( $text ) ) {
				$merged['texts'][ $name ] = $defaults['texts'][ $name ];
			}
		}
		$merged['policy_version'] = (int) $merged['policy_version'];
		return $merged;
	}

	/**
	 * Sanitise a partial update, merge it into the current settings and save.
	 * Changing the service lists or custom rules bumps the policy version.
	 *
	 * @param array $partial Keys to change.
	 * @return array Full settings after saving.
	 */
	public static function update( array $partial ): array {
		$current  = self::get();
		$updated  = $current;
		$defaults = self::defaults();

		foreach ( $partial as $key => $value ) {
			if ( ! array_key_exists( $key, $defaults ) || 'policy_version' === $key ) {
				continue;
			}
			$updated[ $key ] = self::sanitize( $key, $value, $current[ $key ] );
		}

		foreach ( [ 'services_hidden', 'services_necessary', 'custom_rules' ] as $key ) {
			if ( $updated[ $key ] !== $current[ $key ] ) {
				$updated['policy_version'] = $current['policy_version'] + 1;
				break;
			}
		}

		update_option( self::OPTION, $updated, true );
		return $updated;
	}

	/**
	 * Increment the policy version, which asks returning visitors to re-consent.
	 */
	public static function bump_policy_version(): int {
		$settings                   = self::get();
		$settings['policy_version'] = $settings['policy_version'] + 1;
		update_option( self::OPTION, $settings, true );
		return $settings['policy_version'];
	}

	/**
	 * @param string $key     Setting key.
	 * @param mixed  $value   Raw value.
	 * @param mixed  $current Current value, used as fallback.
	 * @return mixed
	 */
	private static function sanitize( string $key, $value, $current ) {
		switch ( $key ) {
			case 'enabled':
			case 'wizard_done':
			case 'disable_for_admins':
			case 'floating_button':
			case 'credit_link':
			case 'delete_data_on_uninstall':
			case 'agency_mode':
				return (bool) $value;

			case 'regions':
				return array_values( array_unique( array_intersect( self::strings( $value ), self::REGIONS ) ) );

			case 'company_name':
				return sanitize_text_field( (string) $value );

			case 'contact_email':
				return sanitize_email( (string) $value );

			case 'privacy_page_id':
			case 'cookie_policy_page_id':
				return absint( $value );

			case 'services_hidden':
				return array_values( array_unique( array_filter( array_map( 'sanitize_text_field', self::strings( $value ) ), 'strlen' ) ) );

			case 'services_necessary':
				$out = [];
				if ( is_array( $value ) ) {
					foreach ( $value as $id => $reason ) {
						$id = sanitize_text_field( (string) $id );
						if ( '' !== $id && is_scalar( $reason ) ) {
							$out[ $id ] = sanitize_text_field( (string) $reason );
						}
					}
				}
				return $out;

			case 'custom_rules':
				return self::sanitize_rules( $value );

			case 'consent_months':
				return max( 1, min( 12, (int) $value ) );

			case 'log_retention_months':
				return max( 1, (int) $value );

			case 'consent_mode':
				return in_array( $value, self::MODES, true ) ? $value : 'basic';

			case 'agency_users':
				return array_values( array_unique( array_filter( array_map( 'absint', is_array( $value ) ? $value : [] ) ) ) );

			case 'texts':
				$texts = $current;
				if ( is_array( $value ) ) {
					foreach ( $value as $name => $text ) {
						if ( array_key_exists( $name, $texts ) && is_scalar( $text ) ) {
							$clean          = sanitize_text_field( (string) $text );
							$texts[ $name ] = '' !== $clean ? $clean : self::default_texts()[ $name ];
						}
					}
				}
				return $texts;
		}

		return $current;
	}

	private static function sanitize_rules( $value ): array {
		$out = [];
		if ( ! is_array( $value ) ) {
			return $out;
		}
		foreach ( $value as $rule ) {
			if ( ! is_array( $rule ) || ! isset( $rule['pattern'], $rule['category'] ) ) {
				continue;
			}
			if ( ! in_array( $rule['category'], self::CATEGORIES, true ) ) {
				continue;
			}
			if ( ! is_scalar( $rule['pattern'] ) || ( isset( $rule['name'] ) && ! is_scalar( $rule['name'] ) ) ) {
				continue;
			}
			$pattern = trim( sanitize_text_field( (string) $rule['pattern'] ) );
			// A very short pattern would match almost every script URL.
			if ( mb_strlen( $pattern, 'UTF-8' ) < self::MIN_PATTERN_LENGTH ) {
				continue;
			}
			$out[] = [
				'pattern'  => $pattern,
				'category' => $rule['category'],
				'name'     => sanitize_text_field( (string) ( $rule['name'] ?? '' ) ),
			];
		}
		return $out;
	}

	private static function strings( $value ): array {
		return is_array( $value ) ? array_filter( $value, 'is_string' ) : [];
	}
}
