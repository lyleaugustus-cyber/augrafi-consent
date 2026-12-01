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

	private function divi_colors( array $colors ): void {
		$this->options['et_divi'] = [ 'et_global_data' => [ 'global_colors' => $colors ] ];
	}

	public function test_divi5_globals_mapped_to_style() {
		$this->divi5();
		$this->divi_colors(
			[
				'gcid-a' => [ 'color' => '#112233', 'active' => 'yes', 'label' => 'Text Color' ],
				'gcid-b' => [ 'color' => '#ff6600', 'active' => 'yes', 'label' => 'Primary Color' ],
				'gcid-c' => [ 'color' => '#0066cc', 'active' => 'yes', 'label' => 'Secondary Color' ],
				'gcid-d' => [ 'color' => '#fafafa', 'active' => 'yes', 'label' => 'Background' ],
				'gcid-e' => [ 'color' => '#abcdef', 'active' => 'no', 'label' => 'Disabled' ],
			]
		);
		$this->options['et_global_data'] = [ 'global_fonts' => [ 'body_font' => 'Open Sans|600' ] ];

		$result = SiteMatcher::match_with_source();
		$this->assertSame( 'divi5', $result['source'] );
		$this->assertSame( 8, $result['matched'] );
		$c = $result['style']['colors'];
		$this->assertSame( '#ff6600', $c['primary_bg'] );
		$this->assertSame( '#0066cc', $c['link'] );
		$this->assertSame( '#fafafa', $c['bg'] );
		$this->assertSame( '#112233', $c['text'] );
		$this->assertSame( '#fafafa', $c['secondary_bg'] );
		$this->assertSame( '#112233', $c['secondary_text'] );
		$this->assertSame( '#112233', $c['secondary_border'] );
		$this->assertSame( SiteMatcher::match(), $result['style'] );
	}

	public function test_divi5_unlabelled_colours_use_order() {
		$this->divi5();
		$this->options['et_global_data'] = [
			'global_colors' => [
				'gcid-1' => [ 'color' => '#ff0000', 'active' => 'yes' ],
				'gcid-2' => [ 'color' => '#00ff00', 'active' => 'yes' ],
			],
		];
		$style = SiteMatcher::match();
		$this->assertSame( '#ff0000', $style['colors']['primary_bg'] );
		$this->assertSame( '#00ff00', $style['colors']['link'] );
		$this->assertArrayNotHasKey( 'secondary_bg', $style['colors'] );
	}

	public function test_divi5_font_is_used_when_colours_found() {
		$this->divi5();
		$this->divi_colors( [ 'g' => [ 'color' => '#ff6600', 'active' => 'yes', 'label' => 'Primary' ] ] );
		$this->options['et_global_data'] = [ 'global_fonts' => [ 'body_font' => 'Open Sans|600' ] ];
		$style = SiteMatcher::match();
		$this->assertSame( "'Open Sans', sans-serif", $style['font_family'] );
	}

	public function test_invalid_divi_colours_are_dropped() {
		$this->divi5();
		$this->divi_colors(
			[
				'a' => [ 'color' => 'url(x)', 'active' => 'yes', 'label' => 'Primary' ],
				'b' => [ 'color' => 'rgba(0,0,0,.5)', 'active' => 'yes', 'label' => 'Secondary' ],
			]
		);
		$this->palette = [];
		$this->assertSame( [], SiteMatcher::match() );
	}

	public function test_divi_paths_are_filterable() {
		$this->divi5();
		Filters\expectApplied( 'agc_divi5_global_color_paths' )->andReturn( [ [ 'option' => 'my_divi', 'path' => [ 'colors' ] ] ] );
		$this->options['my_divi'] = [ 'colors' => [ [ 'color' => '#123456', 'label' => 'Primary' ] ] ];
		$this->assertSame( '#123456', SiteMatcher::match()['colors']['primary_bg'] );
	}

	public function test_divi_ignored_when_not_divi5() {
		$this->divi5( false );
		$this->divi_colors( [ 'g' => [ 'color' => '#ff6600', 'active' => 'yes', 'label' => 'Primary' ] ] );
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
}
