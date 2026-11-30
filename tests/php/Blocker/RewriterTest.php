<?php
namespace Augrafi\Consent\Tests\Blocker;

use Augrafi\Consent\Blocker\Rewriter;
use Augrafi\Consent\Services\ServiceLibrary;
use Augrafi\Consent\Settings\Settings;
use Augrafi\Consent\Tests\TestCase;

class RewriterTest extends TestCase {

	private function rewriter( array $overrides = [] ): Rewriter {
		return new Rewriter( new ServiceLibrary( array_merge( Settings::defaults(), $overrides ) ) );
	}

	private function fixture( string $name ): string {
		return (string) file_get_contents( __DIR__ . '/../fixtures/' . $name );
	}

	public function test_blocks_ga4_external_and_inline() {
		$out = $this->rewriter()->rewrite( $this->fixture( 'ga4.html' ) );

		$this->assertStringContainsString( 'data-agc-src="https://www.googletagmanager.com/gtag/js?id=G-ABC"', $out );
		$this->assertStringContainsString( 'data-agc-service="ga4"', $out );
		$this->assertStringContainsString( 'data-agc-category="analytics"', $out );
		$this->assertDoesNotMatchRegularExpression( '/<script[^>]*\ssrc=/', $out );
		$this->assertMatchesRegularExpression( '/<script[^>]*type="text\/plain"[^>]*>\s*window\.dataLayer/', $out );
		$this->assertStringContainsString( "gtag('config', 'G-ABC');", $out );
		// async is kept as-is.
		$this->assertMatchesRegularExpression( '/<script[^>]*\sasync[\s>]/', $out );
	}

	public function test_blocks_gtm_inline_and_removes_noscript_iframe() {
		$out = $this->rewriter()->rewrite( $this->fixture( 'gtm.html' ) );

		$this->assertMatchesRegularExpression( '/<script(?=[^>]*\stype="text\/plain")(?=[^>]*data-agc-service="gtm")[^>]*>/', $out );
		$this->assertStringNotContainsString( '<noscript', $out );
		$this->assertStringNotContainsString( 'ns.html', $out );
	}

	public function test_blocks_meta_pixel_and_removes_noscript() {
		$out = $this->rewriter()->rewrite( $this->fixture( 'meta-pixel.html' ) );

		$this->assertStringContainsString( 'data-agc-service="meta-pixel"', $out );
		$this->assertStringContainsString( 'data-agc-category="marketing"', $out );
		$this->assertStringNotContainsString( 'facebook.com/tr', $out );
		// Unrelated noscript is kept.
		$this->assertStringContainsString( '<noscript>Please enable JavaScript to view this site.</noscript>', $out );
	}

	public function test_blocks_youtube_iframe_keeps_dimensions() {
		$out = $this->rewriter()->rewrite( $this->fixture( 'youtube.html' ) );

		$this->assertStringContainsString( 'data-agc-src="https://www.youtube.com/embed/dQw4w9WgXcQ"', $out );
		$this->assertStringContainsString( 'width="560"', $out );
		$this->assertStringContainsString( 'height="315"', $out );
		$this->assertMatchesRegularExpression( '/<iframe[^>]*class="[^"]*agc-blocked/', $out );
		$this->assertStringContainsString( 'data-agc-service="youtube"', $out );
		$this->assertStringContainsString( 'data-agc-category="marketing"', $out );
		$this->assertDoesNotMatchRegularExpression( '/<iframe[^>]*\ssrc=/', $out );
	}

	public function test_existing_iframe_class_is_kept() {
		$html = '<iframe class="wp-embed" src="https://player.vimeo.com/video/1"></iframe>';
		$out  = $this->rewriter()->rewrite( $html );
		$this->assertMatchesRegularExpression( '/class="wp-embed agc-blocked"/', $out );
	}

	public function test_leaves_non_tracker_scripts_untouched() {
		foreach ( [ 'jsonld.html', 'module.html' ] as $name ) {
			$html = $this->fixture( $name );
			$this->assertSame( $html, $this->rewriter()->rewrite( $html ), $name );
		}
	}

	public function test_necessary_service_not_blocked() {
		$html = $this->fixture( 'recaptcha.html' );
		$this->assertSame( $html, $this->rewriter()->rewrite( $html ) );
	}

	public function test_site_owner_can_mark_service_necessary() {
		$html = $this->fixture( 'youtube.html' );
		$out  = $this->rewriter( [ 'services_necessary' => [ 'youtube' => true ] ] )->rewrite( $html );
		$this->assertSame( $html, $out );
	}

	public function test_existing_type_preserved_in_data_attr() {
		$out = $this->rewriter()->rewrite( $this->fixture( 'module-tracker.html' ) );

		$this->assertStringContainsString( 'data-agc-type="module"', $out );
		$this->assertStringContainsString( 'type="text/plain"', $out );
		$this->assertDoesNotMatchRegularExpression( '/\stype="module"/', $out );
		$this->assertStringContainsString( 'data-agc-src="https://www.googletagmanager.com/gtag/js?id=G-ABC"', $out );
		$this->assertMatchesRegularExpression( '/<script[^>]*\sdefer[\s>]/', $out );
	}

	public function test_type_matching_is_case_insensitive_and_javascript_types_are_blocked() {
		$html = '<script TYPE=" Text/JavaScript " src="https://static.hotjar.com/c/hotjar-1.js"></script>';
		$out  = $this->rewriter()->rewrite( $html );
		$this->assertStringContainsString( 'data-agc-service="hotjar"', $out );
		$this->assertStringContainsString( 'data-agc-type=" Text/JavaScript "', $out );
	}

	public function test_non_executable_types_are_never_touched() {
		$body = 'https://www.googletagmanager.com/gtag/js?id=G-ABC fbq(\'init\', \'1\')';
		foreach ( [ 'application/ld+json', 'application/json', 'text/template', 'text/x-template', 'importmap', 'speculationrules', 'text/plain' ] as $type ) {
			$html = '<script type="' . $type . '">' . $body . '</script>';
			$this->assertSame( $html, $this->rewriter()->rewrite( $html ), $type );
		}
	}

	public function test_divi5_page_round_trip() {
		$html = $this->fixture( 'divi5-page.html' );
		$out  = $this->rewriter()->rewrite( $html );

		$this->assertStringContainsString( 'data-agc-src="https://www.youtube.com/embed/dQw4w9WgXcQ?feature=oembed&amp;rel=0"', $out );

		// Apart from the one iframe tag, the page is byte-identical.
		$strip_iframe = static function ( string $page ): string {
			return preg_replace( '/<iframe\b[^>]*>/', '<iframe>', $page );
		};
		$this->assertSame( $strip_iframe( $html ), $strip_iframe( $out ) );

		// The iframe keeps every original attribute, with src moved aside.
		preg_match( '/<iframe\b[^>]*>/', $out, $m );
		foreach ( [ 'title="Company film"', 'width="1080"', 'height="608"', 'frameborder="0"', 'allowfullscreen', 'allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"', 'class="agc-blocked"', 'data-agc-service="youtube"', 'data-agc-category="marketing"' ] as $attr ) {
			$this->assertStringContainsString( $attr, $m[0] );
		}
		$this->assertDoesNotMatchRegularExpression( '/\ssrc=/', $m[0] );

		// The surrounding Divi wrappers, images and other scripts are untouched.
		$this->assertStringContainsString( '<div class="et_pb_module et_pb_video et_pb_video_0">', $out );
		$this->assertStringContainsString( 'src="https://example.test/wp-content/uploads/team.jpg"', $out );
		$this->assertStringContainsString( 'id="divi-custom-script-js"', $out );
		$this->assertStringNotContainsString( 'data-agc-service="', str_replace( 'data-agc-service="youtube"', '', $out ) );
	}

	public function test_malformed_html_does_not_throw() {
		foreach ( [ '<script', '<script src="https://www.googletagmanager.com/gtag/js?id=G-1"', '<iframe src="https://www.youtube.com/embed/x', '<noscript><img src=', '', '<<>><script></', '<div <script>' ] as $html ) {
			$this->assertIsString( $this->rewriter()->rewrite( $html ), $html );
		}
	}

	public function test_unclosed_script_with_tracker_is_still_blocked() {
		$out = $this->rewriter()->rewrite( '<body><script src="https://static.hotjar.com/c/hotjar-1.js">' );
		$this->assertStringContainsString( 'data-agc-service="hotjar"', $out );
		$this->assertStringContainsString( 'type="text/plain"', $out );
	}

	public function test_mixed_page() {
		$out = $this->rewriter()->rewrite( $this->fixture( 'mixed.html' ) );

		// Commented-out script and JSON-LD stay as they were.
		$this->assertStringContainsString( '<!-- <script src="https://www.googletagmanager.com/gtag/js?id=G-IN-COMMENT"></script> -->', $out );
		$this->assertStringContainsString( '<script type="application/ld+json">{"url":"https://www.youtube.com/embed/x"}</script>', $out );
		// A script whose string literal mentions <noscript> is a plain script, not a tracker.
		$this->assertStringContainsString( "<script>var s = \"<noscript><img src='https://www.facebook.com/tr?id=1'></noscript>\"; console.log(s);</script>", $out );

		$this->assertStringContainsString( 'data-agc-service="hotjar"', $out );
		$this->assertStringContainsString( 'data-agc-src="https://www.googletagmanager.com/gtag/js?id=G-XYZ"', $out );
		$this->assertMatchesRegularExpression( '/<script[^>]*data-agc-service="ga4"[^>]*>gtag\(\'config\', \'G-XYZ\'\);<\/script>/', $out );

		// Pixel image blocked, ordinary image untouched.
		$this->assertStringContainsString( 'data-agc-src="https://www.facebook.com/tr?id=1&amp;ev=PageView"', $out );
		$this->assertStringContainsString( '<img src="/logo.png" alt="Logo">', $out );

		// Vimeo blocked; recaptcha and unknown iframes untouched.
		$this->assertStringContainsString( 'data-agc-service="vimeo"', $out );
		$this->assertStringContainsString( '<iframe src="https://www.google.com/recaptcha/api2/anchor?k=abc" class="rc"></iframe>', $out );
		$this->assertStringContainsString( '<iframe src="https://example.com/widget" class="ok"></iframe>', $out );

		// Only the tracker noscript goes.
		$this->assertStringContainsString( '<noscript><img src="/fallback.png" alt="Fallback"></noscript>', $out );
		$this->assertStringNotContainsString( 'px.ads.linkedin.com', $out );
	}

	public function test_rewrite_is_idempotent() {
		$once = $this->rewriter()->rewrite( $this->fixture( 'mixed.html' ) );
		$this->assertSame( $once, $this->rewriter()->rewrite( $once ) );
	}

	public function test_custom_rule_blocks_script() {
		$rewriter = $this->rewriter( [ 'custom_rules' => [ [ 'pattern' => 'tracker.example.org', 'name' => 'Mine', 'category' => 'analytics' ] ] ] );
		$out      = $rewriter->rewrite( '<script src="https://tracker.example.org/t.js"></script>' );
		$this->assertStringContainsString( 'data-agc-service="custom-0"', $out );
		$this->assertStringContainsString( 'data-agc-category="analytics"', $out );
	}
}
