<?php
namespace Augrafi\Consent\Tests\Style;

use Augrafi\Consent\Style\SiteMatcher;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;

class SiteMatcherTest extends TestCase {

	/** @var array|null Theme.json palette returned by the wp_get_global_settings stub. */
	private $palette = null;
	/** @var array */
	private $font_families = [];
	/** @var string|null */
	private $global_font = null;

	protected function set_up() {
		parent::set_up();
		$this->palette       = null;
		$this->font_families = [];
		$this->global_font   = null;
		Functions\when( 'wp_get_global_settings' )->alias(
			function ( $path = [] ) {
				if ( [ 'color', 'palette' ] === $path ) {
					return $this->palette;
				}
				if ( [ 'typography', 'fontFamilies' ] === $path ) {
					return $this->font_families;
				}
				return null;
			}
		);
		Functions\when( 'wp_get_global_styles' )->alias(
			function ( $path = [] ) {
				return [ 'typography', 'fontFamily' ] === $path ? $this->global_font : null;
			}
		);
	}

	private function divi5( bool $on = true ): void {
		Filters\expectApplied( 'agc_is_divi5' )->andReturn( $on );
	}

	/** Divi 5.19.1 shape: `et_divi` option, `et_global_data.global_colors` keyed `gcid-<uuid>`; built-in colours and fonts are plain keys. */
	private function divi_colors( array $colors, array $extra = [] ): void {
		$this->options['et_divi'] = array_merge( [ 'et_global_data' => [ 'global_colors' => $colors ] ], $extra );
	}

	/** One global colour entry as Divi 5 stores it. */
	private static function gc( string $color, string $label, string $status = 'active' ): array {
		return [ 'color' => $color, 'folder' => '', 'label' => $label, 'lastUpdated' => '2026-12-01T10:00:00.000Z', 'status' => $status, 'usedInPosts' => [] ];
	}

	public function test_divi5_globals_mapped_to_style() {
		$this->divi5();
		$this->divi_colors(
			[
				'gcid-8ce98ce1-4460-49e4-9cd7-b148b47c216c' => self::gc( '#ff6600', 'Brand Primary' ),
				'gcid-27d27316-00ff-460e-9cc1-5df31af25225' => self::gc( '#fafafa', 'Page Background' ),
				'gcid-3cf7c930-5f16-4c4e-9613-90a9edb8c65a' => self::gc( '#abcdef', 'Old Primary', 'inactive' ),
				'gcid-98eb727a-9088-4709-8ec8-2fee0213c5c3' => self::gc( '#bbbbbb', 'Scratch', 'temporary' ),
			],
			[ 'font_color' => '#112233', 'link_color' => '#0066cc', 'body_font' => 'Open Sans' ]
		);

		$result = SiteMatcher::match_with_source();
		$this->assertSame( 'divi5', $result['source'] );
		$this->assertSame( 4, $result['matched'] );
		$c = $result['style']['colors'];
		$this->assertSame( '#ff6600', $c['primary_bg'], 'the site\'s own global colour beats the built-in Primary Color' );
		$this->assertSame( '#0066cc', $c['link'] );
		$this->assertSame( '#fafafa', $c['bg'] );
		$this->assertSame( '#112233', $c['text'] );
		$this->assertSame( '#fafafa', $c['secondary_bg'] );
		$this->assertSame( '#112233', $c['secondary_text'] );
		$this->assertSame( '#112233', $c['secondary_border'] );
		$this->assertNotContains( '#abcdef', $c, 'inactive colours are ignored' );
		$this->assertNotContains( '#bbbbbb', $c, 'temporary colours are ignored' );
		$this->assertSame( "'Open Sans', sans-serif", $result['style']['font_family'] );
		$this->assertSame( SiteMatcher::match(), $result['style'] );
	}

	public function test_divi5_built_in_customizer_colours_are_the_global_colours() {
		$this->divi5();
		$this->options['et_divi'] = [ 'accent_color' => '#e02b20', 'link_color' => '#0a0a0a', 'font_color' => '#333333', 'header_color' => '#000000', 'secondary_accent_color' => '#7ebec5' ];
		$c = SiteMatcher::match()['colors'];
		$this->assertSame( '#e02b20', $c['primary_bg'] );
		$this->assertSame( '#0a0a0a', $c['link'], 'Link Color, not Secondary Color' );
		$this->assertSame( '#333333', $c['text'], 'Body Text Color comes before Heading Text Color' );
		$this->assertArrayNotHasKey( 'bg', $c, 'Divi has no page background global colour' );
	}

	public function test_divi5_never_customised_uses_divis_defaults() {
		$this->divi5();
		$this->options['et_divi'] = [ 'et_global_data' => [ 'global_colors' => [] ] ];
		$c = SiteMatcher::match()['colors'];
		$this->assertSame( '#2ea3f2', $c['primary_bg'] );
		$this->assertSame( '#2ea3f2', $c['link'] );
		$this->assertSame( '#666666', $c['text'] );
	}

	public function test_divi5_without_the_et_divi_option_is_not_matched() {
		// e.g. Divi Builder plugin only: no theme settings to read, so theme.json decides.
		$this->divi5();
		$this->palette = [];
		$this->assertSame( 'none', SiteMatcher::match_with_source()['source'] );
	}

	public function test_divi5_unlabelled_colours_use_order() {
		$this->divi5();
		// Customizer colours absent from the option (not an array): only the unlabelled global colours are left.
		$this->options['et_divi'] = [
			'et_global_data' => [
				'global_colors' => [
					'gcid-1' => self::gc( '#ff0000', '' ),
					'gcid-2' => self::gc( '#00ff00', '' ),
				],
			],
		];
		Filters\expectApplied( 'agc_divi5_customizer_colors' )->andReturn( [] );
		$style = SiteMatcher::match();
		$this->assertSame( '#ff0000', $style['colors']['primary_bg'] );
		$this->assertSame( '#00ff00', $style['colors']['link'] );
		$this->assertArrayNotHasKey( 'secondary_bg', $style['colors'] );
	}

	public function test_divi4_converted_colours_with_active_flag_still_read() {
		$this->divi5();
		Filters\expectApplied( 'agc_divi5_customizer_colors' )->andReturn( [] );
		$this->divi_colors(
			[
				'gcid-a' => [ 'color' => '#112233', 'active' => 'yes', 'label' => 'Primary' ],
				'gcid-b' => [ 'color' => '#abcdef', 'active' => 'no', 'label' => 'Secondary' ],
			]
		);
		$c = SiteMatcher::match()['colors'];
		$this->assertSame( '#112233', $c['primary_bg'] );
		$this->assertArrayNotHasKey( 'link', $c, 'the inactive Secondary is skipped' );
	}

	public function test_divi5_body_font_none_is_ignored() {
		$this->divi5();
		$this->divi_colors( [ 'g' => self::gc( '#ff6600', 'Primary' ) ], [ 'body_font' => 'none' ] );
		$this->assertArrayNotHasKey( 'font_family', SiteMatcher::match() );
	}

	public function test_invalid_divi_colours_are_dropped() {
		$this->divi5();
		Filters\expectApplied( 'agc_divi5_customizer_colors' )->andReturn( [] );
		$this->divi_colors(
			[
				'a' => self::gc( 'url(x)', 'Primary' ),
				'b' => self::gc( 'rgba(0,0,0,.5)', 'Secondary' ),
				'c' => self::gc( '$variable({"type":"color","value":{"name":"gcid-primary-color"}})$', 'Link' ),
			]
		);
		$this->palette = [];
		$this->assertSame( [], SiteMatcher::match() );
	}

	public function test_divi_paths_are_filterable() {
		$this->divi5();
		Filters\expectApplied( 'agc_divi5_global_color_paths' )->andReturn( [ [ 'option' => 'my_divi', 'path' => [ 'colors' ] ] ] );
		Filters\expectApplied( 'agc_divi5_customizer_colors' )->andReturn( [] );
		$this->options['my_divi'] = [ 'colors' => [ [ 'color' => '#123456', 'label' => 'Primary' ] ] ];
		$this->assertSame( '#123456', SiteMatcher::match()['colors']['primary_bg'] );
	}

	public function test_divi_ignored_when_not_divi5() {
		$this->divi5( false );
		$this->divi_colors( [ 'g' => self::gc( '#ff6600', 'Primary' ) ] );
		$this->palette = [];
		$this->assertSame( [], SiteMatcher::match() );
	}

	public function test_theme_json_fallback() {
		$this->divi5( false );
		$this->palette = [
			'default' => [ [ 'slug' => 'vivid-red', 'name' => 'Vivid red', 'color' => '#cf2e2e' ] ],
			'theme'   => [
				[ 'slug' => 'base', 'name' => 'Base', 'color' => '#ffffff' ],
				[ 'slug' => 'contrast', 'name' => 'Contrast', 'color' => '#111111' ],
				[ 'slug' => 'accent-1', 'name' => 'Accent 1', 'color' => '#ffee58' ],
				[ 'slug' => 'odd', 'name' => 'Odd', 'color' => 'var(--x)' ],
			],
		];
		$this->font_families = [ 'theme' => [ [ 'slug' => 'inter', 'name' => 'Inter', 'fontFamily' => '"Inter", sans-serif' ] ] ];
		$this->global_font   = 'var:preset|font-family|inter';

		$result = SiteMatcher::match_with_source();
		$this->assertSame( 'theme.json', $result['source'] );
		$c = $result['style']['colors'];
		$this->assertSame( '#ffffff', $c['bg'] );
		$this->assertSame( '#111111', $c['text'] );
		$this->assertSame( '#ffee58', $c['link'] );
		$this->assertSame( '#ffee58', $c['primary_bg'] );
		$this->assertSame( '#000000', $c['primary_text'] );
		$this->assertSame( '"Inter", sans-serif', $result['style']['font_family'] );
		$this->assertNotContains( '#cf2e2e', $c );
	}

	public function test_theme_json_font_not_resolvable_is_skipped() {
		$this->divi5( false );
		$this->palette     = [ 'theme' => [ [ 'slug' => 'primary', 'name' => 'Primary', 'color' => '#336699' ] ] ];
		$this->global_font = 'var:preset|font-family|missing';
		$style             = SiteMatcher::match();
		$this->assertArrayNotHasKey( 'font_family', $style );
		$this->assertSame( '#336699', $style['colors']['primary_bg'] );
	}

	public function test_no_source_returns_empty() {
		$this->divi5( false );
		$this->palette = [];
		$this->assertSame( [], SiteMatcher::match() );
		$this->assertSame( [ 'source' => 'none', 'style' => [], 'matched' => 0 ], SiteMatcher::match_with_source() );
	}

	public function test_primary_text_picks_readable_colour() {
		$this->divi5( false );
		$this->palette = [ 'theme' => [ [ 'slug' => 'primary', 'name' => 'Primary', 'color' => '#003366' ] ] ];
		$this->assertSame( '#ffffff', SiteMatcher::match()['colors']['primary_text'] );
		$this->palette = [ 'theme' => [ [ 'slug' => 'primary', 'name' => 'Primary', 'color' => '#ffe066' ] ] ];
		$this->assertSame( '#000000', SiteMatcher::match()['colors']['primary_text'] );
	}

	public function test_is_divi5_defaults_to_false_without_constants() {
		Filters\expectApplied( 'agc_is_divi5' )->with( false )->andReturn( false );
		$this->assertFalse( SiteMatcher::is_divi5() );
	}

	/**
	 * Divi 5.19.1 has no ET_BUILDER_5_VERSION; the theme version is in ET_BUILDER_VERSION / ET_BUILDER_PRODUCT_VERSION.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_is_divi5_from_builder_version_constants() {
		define( 'ET_BUILDER_VERSION', '5.19.1' );
		Filters\expectApplied( 'agc_is_divi5' )->with( true )->andReturn( true );
		$this->assertTrue( SiteMatcher::is_divi5() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_is_divi5_from_product_version_constant() {
		define( 'ET_BUILDER_PRODUCT_VERSION', '5.19.1' );
		Filters\expectApplied( 'agc_is_divi5' )->with( true )->andReturn( true );
		$this->assertTrue( SiteMatcher::is_divi5() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_divi4_versions_are_not_divi5() {
		define( 'ET_BUILDER_VERSION', '4.27.4' );
		define( 'ET_BUILDER_PRODUCT_VERSION', '4.27.4' );
		Filters\expectApplied( 'agc_is_divi5' )->with( false )->andReturn( false );
		$this->assertFalse( SiteMatcher::is_divi5() );
	}
}
