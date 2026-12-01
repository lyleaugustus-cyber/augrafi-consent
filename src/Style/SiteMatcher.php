<?php
namespace Augrafi\Consent\Style;

defined( 'ABSPATH' ) || exit;

/**
 * "Match my site": reads the site's brand colours and body font and returns a partial banner style.
 *
 * Order: Divi 5 global colours and fonts, then the block theme's theme.json, else nothing.
 * Nothing is saved here; the admin merges the result into the editor.
 */
class SiteMatcher {

	// Divi 5 storage, verified against Divi 5.19.1 (includes/builder-5/server/Packages/GlobalData/GlobalData.php).
	// Divi keeps its theme settings in ONE option, `et_divi` (`'et_' . $shortname`, stored in one row), as an array:
	//  - `et_global_data.global_colors`: map `gcid-<uuid>` => [ color, label, folder, status (active|inactive|temporary), lastUpdated, usedInPosts ].
	//  - the five built-in global colours live in plain Customizer keys of the same option (below), never in `global_colors`.
	//  - `body_font` / `heading_font`: a font name, or `none` for the theme default.
	// Each path entry: option name, then the key path to the value inside it. Filterable for future Divi changes.
	const DIVI5_COLOR_PATHS = [
		[ 'option' => 'et_divi', 'path' => [ 'et_global_data', 'global_colors' ] ],
	];
	const DIVI5_FONT_PATHS = [
		[ 'option' => 'et_divi', 'path' => [ 'body_font' ] ],
	];
	/** Divi's built-in global colours (GlobalData::$customizer_colors): `et_divi` key, label, default when unset. Ordered so the more specific roles are found first. */
	const DIVI5_CUSTOMIZER_COLORS = [
		[ 'key' => 'accent_color', 'label' => 'Primary Color', 'default' => '#2ea3f2' ],
		[ 'key' => 'link_color', 'label' => 'Link Color', 'default' => '#2ea3f2' ],
		[ 'key' => 'font_color', 'label' => 'Body Text Color', 'default' => '#666666' ],
		[ 'key' => 'header_color', 'label' => 'Heading Text Color', 'default' => '#666666' ],
		[ 'key' => 'secondary_accent_color', 'label' => 'Secondary Color', 'default' => '#2ea3f2' ],
	];

	/** Style keys that Divi/theme data can set, and the label words that select them (first match wins). */
	const ROLE_WORDS = [
		'primary' => '/primary/',
		'link'    => '/secondary|accent|link/',
		'bg'      => '/background|base|\bbg\b/',
		'text'    => '/text|body|heading|foreground|contrast/',
	];

	/**
	 * Partial style (`colors.*`, `font_family`) or [].
	 */
	public static function match(): array {
		return self::match_with_source()['style'];
	}

	/**
	 * @return array{source:string,style:array,matched:int} source is divi5, theme.json or none; matched counts source colours mapped to roles, not derived ones (button text, secondary).
	 */
	public static function match_with_source(): array {
		$source = 'divi5';
		$style  = self::is_divi5() ? self::from_divi5() : [];
		if ( ! $style ) {
			$source = 'theme.json';
			$style  = self::from_theme_json();
		}
		if ( ! $style ) {
			return [ 'source' => 'none', 'style' => [], 'matched' => 0 ];
		}
		return [ 'source' => $source, 'style' => $style, 'matched' => count( array_intersect_key( $style['colors'], array_flip( [ 'primary_bg', 'link', 'bg', 'text' ] ) ) ) ];
	}

	/**
	 * Divi 5.19.1 defines no `ET_BUILDER_5_VERSION`. The builder version constants carry the theme version
	 * (`ET_BUILDER_VERSION` from the theme header, defined on `init`; `ET_BUILDER_PRODUCT_VERSION`, a literal in
	 * includes/builder/functions.php) and Divi 4 defines 4.x values, so a version of 5 or more means Divi 5.
	 */
	public static function is_divi5(): bool {
		$detected = false;
		foreach ( [ 'ET_BUILDER_PRODUCT_VERSION', 'ET_BUILDER_VERSION' ] as $constant ) {
			if ( defined( $constant ) && version_compare( (string) constant( $constant ), '5.0', '>=' ) ) {
				$detected = true;
				break;
			}
		}
		return (bool) apply_filters( 'agc_is_divi5', $detected );
	}

	// Divi 5 ----------------------------------------------------------------------

	private static function from_divi5(): array {
		$entries = [];
		// The site's own global colours first: an explicit choice beats Divi's built-in ones.
		foreach ( (array) apply_filters( 'agc_divi5_global_color_paths', self::DIVI5_COLOR_PATHS ) as $where ) {
			$list = self::read_path( $where );
			if ( ! is_array( $list ) ) {
				continue;
			}
			foreach ( $list as $item ) {
				if ( ! is_array( $item ) || self::inactive( $item ) ) {
					continue;
				}
				$hex = StyleSettings::valid_hex( $item['color'] ?? null );
				if ( null !== $hex ) {
					$entries[] = [ 'label' => (string) ( $item['label'] ?? '' ), 'color' => $hex, 'fallback' => true ];
				}
			}
			if ( $entries ) {
				break;
			}
		}
		// Then the built-in Customizer colours (always part of Divi 5's global colours, default when never changed).
		$divi = get_option( 'et_divi', null );
		if ( is_array( $divi ) ) {
			foreach ( (array) apply_filters( 'agc_divi5_customizer_colors', self::DIVI5_CUSTOMIZER_COLORS ) as $def ) {
				if ( ! is_array( $def ) || ! isset( $def['key'], $def['label'] ) ) {
					continue;
				}
				$hex = StyleSettings::valid_hex( $divi[ $def['key'] ] ?? ( $def['default'] ?? null ) );
				if ( null !== $hex ) {
					$entries[] = [ 'label' => (string) $def['label'], 'color' => $hex, 'fallback' => false ];
				}
			}
		}
		$style = self::build_style( $entries );
		if ( $style ) {
			$font = self::divi5_font();
			if ( null !== $font ) {
				$style['font_family'] = $font;
			}
		}
		return $style;
	}

	private static function divi5_font(): ?string {
		foreach ( (array) apply_filters( 'agc_divi5_global_font_paths', self::DIVI5_FONT_PATHS ) as $where ) {
			$value = self::read_path( $where );
			if ( ! is_string( $value ) || '' === trim( $value ) ) {
				continue;
			}
			$name = trim( explode( '|', $value )[0] );
			if ( '' === $name || 'none' === strtolower( $name ) || 'default' === strtolower( $name ) ) {
				continue;
			}
			$font = StyleSettings::font_family( "'" . str_replace( [ '"', "'" ], '', $name ) . "', sans-serif" );
			if ( 'inherit' !== $font ) {
				return $font;
			}
		}
		return null;
	}

	/**
	 * @param mixed $where Entry of the paths filter: [ 'option' => string, 'path' => string[] ].
	 * @return mixed
	 */
	private static function read_path( $where ) {
		if ( ! is_array( $where ) || empty( $where['option'] ) || ! is_string( $where['option'] ) ) {
			return null;
		}
		$value = get_option( $where['option'], null );
		foreach ( (array) ( $where['path'] ?? [] ) as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return null;
			}
			$value = $value[ $key ];
		}
		return $value;
	}

	/** Divi 5 stores `status` (active|inactive|temporary); colours converted from Divi 4 may still carry `active` (yes|no). */
	private static function inactive( array $item ): bool {
		if ( array_key_exists( 'status', $item ) ) {
			return 'active' !== $item['status'];
		}
		if ( array_key_exists( 'active', $item ) ) {
			return false === $item['active'] || 'no' === strtolower( (string) $item['active'] );
		}
		return false;
	}

	// theme.json ------------------------------------------------------------------

	private static function from_theme_json(): array {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return [];
		}
		$palette = wp_get_global_settings( [ 'color', 'palette' ] );
		$entries = [];
		$seen    = [];
		if ( is_array( $palette ) ) {
			// Theme and custom colours are the brand; the core defaults only fill a slug the theme did not define.
			foreach ( [ 'custom', 'theme', 'default' ] as $origin ) {
				foreach ( is_array( $palette[ $origin ] ?? null ) ? $palette[ $origin ] : [] as $item ) {
					$slug = is_array( $item ) ? (string) ( $item['slug'] ?? '' ) : '';
					$hex  = is_array( $item ) ? StyleSettings::valid_hex( $item['color'] ?? null ) : null;
					if ( null === $hex || isset( $seen[ $slug ] ) ) {
						continue;
					}
					$seen[ $slug ] = true;
					$entries[]     = [ 'label' => $slug . ' ' . (string) ( $item['name'] ?? '' ), 'color' => $hex, 'fallback' => 'default' !== $origin ];
				}
			}
		}
		$style = self::build_style( $entries );
		if ( $style ) {
			$font = self::theme_json_font();
			if ( null !== $font ) {
				$style['font_family'] = $font;
			}
		}
		return $style;
	}

	private static function theme_json_font(): ?string {
		if ( ! function_exists( 'wp_get_global_styles' ) ) {
			return null;
		}
		$value = wp_get_global_styles( [ 'typography', 'fontFamily' ] );
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return null;
		}
		if ( preg_match( '/^var:preset\|font-family\|(.+)$/', $value, $m ) ) {
			$value = null;
			$all   = function_exists( 'wp_get_global_settings' ) ? wp_get_global_settings( [ 'typography', 'fontFamilies' ] ) : [];
			foreach ( is_array( $all ) ? $all : [] as $origin ) {
				foreach ( is_array( $origin ) ? $origin : [] as $family ) {
					if ( is_array( $family ) && ( $family['slug'] ?? null ) === $m[1] && is_string( $family['fontFamily'] ?? null ) ) {
						$value = $family['fontFamily'];
						break 2;
					}
				}
			}
			if ( null === $value ) {
				return null;
			}
		}
		$font = StyleSettings::font_family( $value );
		return 'inherit' === $font ? null : $font;
	}

	// Shared ----------------------------------------------------------------------

	/**
	 * Turn ordered colour entries into a partial style, or [] when no colour was mapped.
	 *
	 * @param array<int,array{label:string,color:string,fallback:bool}> $entries Valid colours in site order.
	 */
	private static function build_style( array $entries ): array {
		$roles  = [];
		$unused = [];
		foreach ( $entries as $entry ) {
			$label = strtolower( $entry['label'] );
			$taken = false;
			foreach ( self::ROLE_WORDS as $role => $pattern ) {
				if ( preg_match( $pattern, $label ) ) {
					$taken = true;
					if ( ! isset( $roles[ $role ] ) ) {
						$roles[ $role ] = $entry['color'];
					}
					break;
				}
			}
			if ( ! $taken && $entry['fallback'] ) {
				$unused[] = $entry['color'];
			}
		}
		// Unlabelled colours by site order: first is the primary, second the link.
		foreach ( [ 'primary', 'link' ] as $role ) {
			if ( ! isset( $roles[ $role ] ) && $unused ) {
				$roles[ $role ] = array_shift( $unused );
			}
		}
		if ( ! isset( $roles['primary'] ) && isset( $roles['link'] ) ) {
			$roles['primary'] = $roles['link'];
		}
		if ( ! $roles ) {
			return [];
		}

		$colors = [];
		if ( isset( $roles['primary'] ) ) {
			$colors['primary_bg']   = $roles['primary'];
			$colors['primary_text'] = self::readable_on( $roles['primary'] );
		}
		foreach ( [ 'link', 'bg', 'text' ] as $key ) {
			if ( isset( $roles[ $key ] ) ) {
				$colors[ $key ] = $roles[ $key ];
			}
		}
		if ( isset( $roles['bg'], $roles['text'] ) ) {
			$colors['secondary_bg']     = $roles['bg'];
			$colors['secondary_text']   = $roles['text'];
			$colors['secondary_border'] = $roles['text'];
		}
		return [ 'colors' => $colors ];
	}

	/** #000000 or #ffffff, whichever contrasts more with the background. */
	private static function readable_on( string $bg ): string {
		return Contrast::ratio( '#000000', $bg ) >= Contrast::ratio( '#ffffff', $bg ) ? '#000000' : '#ffffff';
	}
}
