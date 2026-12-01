<?php
namespace Augrafi\Consent\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Banner style, stored in the single option `agc_style`.
 */
class StyleSettings {

	const OPTION         = 'agc_style';
	const EXPORT_VERSION = 1;

	const LAYOUTS      = [ 'bar-bottom', 'bar-top', 'box-bl', 'box-br', 'box-tl', 'box-tr', 'popup' ];
	const BUTTONS      = [ 'solid', 'outline', 'pill' ];
	const ORDERS       = [ 'reject-accept', 'accept-reject' ];
	const ICONS        = [ 'cookie', 'shield', 'gear' ];
	const FLOAT_POSITIONS = [ 'bl', 'br' ];

	/**
	 * Default style. Every checked colour pair passes WCAG AA.
	 */
	public static function defaults(): array {
		return [
			'layout'               => 'bar-bottom',
			'box_width'            => 400,
			'colors'               => [
				'bg'               => '#ffffff',
				'text'             => '#1f2937',
				'link'             => '#1d4ed8',
				'primary_bg'       => '#1d4ed8',
				'primary_text'     => '#ffffff',
				'secondary_bg'     => '#ffffff',
				'secondary_text'   => '#1f2937',
				'secondary_border' => '#6b7280',
				'toggle_on'        => '#1d4ed8',
				'overlay'          => '#000000',
			],
			'overlay_opacity'      => 0.5,
			'font_family'          => 'inherit',
			'font_size'            => 15,
			'radius_banner'        => 8,
			'radius_button'        => 6,
			'border_width'         => 1,
			'shadow'               => 1,
			'button_preset'        => 'solid',
			'preferences_as_link'  => false,
			'button_order'         => 'reject-accept',
			'logo_id'              => 0,
			'logo_size'            => 32,
			'floating_icon'        => 'cookie',
			'floating_position'    => 'bl',
			'custom_css'           => '',
		];
	}

	/**
	 * Current style: stored values merged over defaults.
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, [] );
		return self::build( is_array( $stored ) ? $stored : [], self::defaults() );
	}

	/**
	 * Sanitise a partial update, merge it into the current style and save.
	 *
	 * @param array $partial Keys to change; `colors` may be partial too.
	 * @return array Full style after saving.
	 */
	public static function update( array $partial ): array {
		$updated = self::build( $partial, self::get() );
		update_option( self::OPTION, $updated, true );
		return $updated;
	}

	/**
	 * Bundled presets: slug => [ label, style ] where style is a full, sanitised style.
	 */
	public static function presets(): array {
		$raw = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/presets.json' ), true );
		if ( ! is_array( $raw ) ) {
			return [];
		}
		$labels = [
			'minimal-light' => __( 'Minimal light', 'augrafi-consent' ),
			'minimal-dark'  => __( 'Minimal dark', 'augrafi-consent' ),
			'rounded-card'  => __( 'Rounded card', 'augrafi-consent' ),
			'bold-bar'      => __( 'Bold bar', 'augrafi-consent' ),
			'glass'         => __( 'Glass', 'augrafi-consent' ),
		];
		$out    = [];
		foreach ( $labels as $slug => $label ) {
			if ( isset( $raw[ $slug ] ) && is_array( $raw[ $slug ] ) ) {
				$out[ $slug ] = [
					'label' => $label,
					'style' => self::build( $raw[ $slug ], self::defaults() ),
				];
			}
		}
		return $out;
	}

	/**
	 * Current style as shareable JSON. `logo_id` is left out because attachment ids
	 * do not transfer between sites.
	 */
	public static function export_json(): string {
		$style = self::get();
		unset( $style['logo_id'] );
		return (string) json_encode(
			[
				'agc_style_version' => self::EXPORT_VERSION,
				'style'             => $style,
			],
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
	}

	/**
	 * Import a style exported by export_json(), validating it through update().
	 *
	 * @throws \InvalidArgumentException When the JSON is invalid or has an unknown version.
	 * @return array Full style after saving.
	 */
	public static function import_json( string $json ): array {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || ! isset( $data['agc_style_version'] ) || self::EXPORT_VERSION !== $data['agc_style_version'] ) {
			throw new \InvalidArgumentException( __( 'This is not a valid style export.', 'augrafi-consent' ) );
		}
		if ( ! isset( $data['style'] ) || ! is_array( $data['style'] ) ) {
			throw new \InvalidArgumentException( __( 'The style export has no style data.', 'augrafi-consent' ) );
		}
		unset( $data['style']['logo_id'] );
		return self::update( $data['style'] );
	}

	/**
	 * CSS for the banner: a variables block on `.agc-root`, then the custom CSS.
	 *
	 * The front-end CSS and its JS mirror must use exactly these names. A variable is
	 * `--agc-` plus the key with underscores turned into hyphens:
	 *
	 *   --agc-bg --agc-text --agc-link
	 *   --agc-primary-bg --agc-primary-text
	 *   --agc-secondary-bg --agc-secondary-text --agc-secondary-border
	 *   --agc-toggle-on --agc-overlay            (colours, #rrggbb)
	 *   --agc-overlay-opacity                     (0 to 0.9, unitless)
	 *   --agc-box-width --agc-font-size --agc-radius-banner --agc-radius-button
	 *   --agc-border-width --agc-logo-size        (px)
	 *   --agc-shadow                              (0 to 3, unitless level)
	 *   --agc-font-family                         (`inherit` or a font list)
	 *
	 * Layout, button preset, order, icon and position are not variables; the front end
	 * reads them from agcConfig and sets classes.
	 *
	 * @param array $style Style as returned by get().
	 */
	public static function to_css( array $style ): string {
		$style = self::build( $style, self::defaults() );
		$vars  = [];
		foreach ( $style['colors'] as $key => $value ) {
			$vars[ $key ] = $value;
		}
		$vars['overlay_opacity'] = $style['overlay_opacity'];
		$vars['box_width']       = $style['box_width'] . 'px';
		$vars['font_family']     = $style['font_family'];
		$vars['font_size']       = $style['font_size'] . 'px';
		$vars['radius_banner']   = $style['radius_banner'] . 'px';
		$vars['radius_button']   = $style['radius_button'] . 'px';
		$vars['border_width']    = $style['border_width'] . 'px';
		$vars['shadow']          = $style['shadow'];
		$vars['logo_size']       = $style['logo_size'] . 'px';

		$css = '.agc-root{';
		foreach ( $vars as $key => $value ) {
			$css .= '--agc-' . str_replace( '_', '-', $key ) . ':' . $value . ';';
		}
		$css .= '}';
		if ( '' !== $style['custom_css'] ) {
			$css .= "\n" . $style['custom_css'];
		}
		return $css;
	}

	/**
	 * Merge sanitised values from $input over $base. Invalid values fall back to the default.
	 */
	private static function build( array $input, array $base ): array {
		$defaults = self::defaults();
		$out      = array_merge( $defaults, array_intersect_key( $base, $defaults ) );

		foreach ( $input as $key => $value ) {
			if ( ! array_key_exists( $key, $defaults ) ) {
				continue;
			}
			if ( 'colors' === $key ) {
				$colors = array_merge( $defaults['colors'], is_array( $base['colors'] ?? null ) ? array_intersect_key( $base['colors'], $defaults['colors'] ) : [] );
				if ( is_array( $value ) ) {
					foreach ( $value as $name => $hex ) {
						if ( array_key_exists( $name, $defaults['colors'] ) ) {
							$colors[ $name ] = self::hex( $hex, $defaults['colors'][ $name ] );
						}
					}
				}
				$out['colors'] = $colors;
				continue;
			}
			$out[ $key ] = self::sanitize( $key, $value, $defaults[ $key ] );
		}
		return $out;
	}

	/**
	 * @param string $key     Style key.
	 * @param mixed  $value   Raw value.
	 * @param mixed  $default Default for the key.
	 * @return mixed
	 */
	private static function sanitize( string $key, $value, $default ) {
		switch ( $key ) {
			case 'layout':
				return self::choice( $value, self::LAYOUTS, $default );
			case 'button_preset':
				return self::choice( $value, self::BUTTONS, $default );
			case 'button_order':
				return self::choice( $value, self::ORDERS, $default );
			case 'floating_icon':
				return self::choice( $value, self::ICONS, $default );
			case 'floating_position':
				return self::choice( $value, self::FLOAT_POSITIONS, $default );
			case 'box_width':
				return self::clamp_int( $value, 280, 600 );
			case 'font_size':
				return self::clamp_int( $value, 12, 20 );
			case 'radius_banner':
			case 'radius_button':
				return self::clamp_int( $value, 0, 32 );
			case 'border_width':
				return self::clamp_int( $value, 0, 4 );
			case 'shadow':
				return self::clamp_int( $value, 0, 3 );
			case 'logo_size':
				return self::clamp_int( $value, 16, 96 );
			case 'overlay_opacity':
				return is_numeric( $value ) ? max( 0.0, min( 0.9, round( (float) $value, 2 ) ) ) : $default;
			case 'preferences_as_link':
				return (bool) $value;
			case 'logo_id':
				return absint( $value );
			case 'font_family':
				return self::font_family( $value );
			case 'custom_css':
				return self::custom_css( $value );
		}
		return $default;
	}

	private static function choice( $value, array $allowed, $default ) {
		return is_string( $value ) && in_array( $value, $allowed, true ) ? $value : $default;
	}

	private static function clamp_int( $value, int $min, int $max ): int {
		return max( $min, min( $max, (int) ( is_numeric( $value ) ? $value : $min ) ) );
	}

	/**
	 * Validate #rgb / #rrggbb; returns lowercase #rrggbb, or the default when invalid.
	 */
	private static function hex( $value, string $default ): string {
		if ( ! is_string( $value ) || ! preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', trim( $value ), $m ) ) {
			return $default;
		}
		$h = strtolower( $m[1] );
		if ( 3 === strlen( $h ) ) {
			$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		return '#' . $h;
	}

	/**
	 * Normalised #rrggbb for a valid #rgb / #rrggbb value, or null. For callers that must drop invalid colours.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function valid_hex( $value ): ?string {
		$hex = self::hex( $value, '' );
		return '' === $hex ? null : $hex;
	}

	/**
	 * `inherit`, or a font list of letters, digits, spaces, hyphens, commas and quotes.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function font_family( $value ): string {
		if ( ! is_string( $value ) ) {
			return 'inherit';
		}
		$font = trim( preg_replace( '/[^A-Za-z0-9 ,\'"\-]/', '', $value ) );
		// Unbalanced quotes would swallow the rest of the stylesheet.
		if ( substr_count( $font, '"' ) % 2 || substr_count( $font, "'" ) % 2 ) {
			$font = str_replace( [ '"', "'" ], '', $font );
		}
		return '' === $font || 'inherit' === strtolower( $font ) ? 'inherit' : $font;
	}

	/**
	 * Strip `<` (so no tag can be opened or closed) and `@import` (no external requests).
	 */
	private static function custom_css( $value ): string {
		$css = is_string( $value ) ? $value : '';
		do {
			$before = $css;
			$css    = str_replace( '<', '', $css );
			$css    = preg_replace( '/@import\b[^;]*;?/i', '', $css );
		} while ( $css !== $before );
		return trim( $css );
	}
}
