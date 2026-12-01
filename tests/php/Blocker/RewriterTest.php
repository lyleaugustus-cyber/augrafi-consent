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

	private const GTAG = '<script async src="https://www.googletagmanager.com/gtag/js?id=G-ABC"></script>';

	/** @return array<string,array{string}> */
	public function tokenisation_probes(): array {
		return [
			'comment opener in attribute value' => [ '<div title="<!--"></div>' ],
			'comment opener in textarea'        => [ '<textarea>a <!-- b</textarea>' ],
			'empty comment <!-->'               => [ '<!-->' ],
			'empty comment <!--->'              => [ '<!--->' ],
			'comment closed by --!>'            => [ '<!-- x --!>' ],
			'stray quote in unquoted value'     => [ "<script data-x=a'b src=\"https://www.googletagmanager.com/gtag/js?id=G-1\"></script><p>" ],
			'stray quote in other tag'          => [ "<div data-x=a'b>" ],
			'apostrophe in style'               => [ '<style>a:after{content:"\'"}</style>' ],
			'title with comment opener'         => [ '<title>a <!-- b</title>' ],
		];
	}

	/**
	 * @dataProvider tokenisation_probes
	 */
	public function test_tracker_after_tricky_markup_is_still_blocked( string $prefix ) {
		$out = $this->rewriter()->rewrite( $prefix . self::GTAG );
		$this->assertStringContainsString( 'data-agc-src="https://www.googletagmanager.com/gtag/js?id=G-ABC"', $out, $prefix );
		$this->assertStringContainsString( 'data-agc-service="ga4"', $out );
	}

	public function test_script_shown_as_text_is_not_rewritten() {
		foreach ( [
			'<textarea><script src="https://static.hotjar.com/c/h.js"></script></textarea>',
			'<title><script src="https://static.hotjar.com/c/h.js"></script></title>',
			'<xmp><script src="https://static.hotjar.com/c/h.js"></script></xmp>',
			'<style><script src="https://static.hotjar.com/c/h.js"></script></style>',
			'<!-- <script src="https://static.hotjar.com/c/h.js"></script> -->',
			'<!--><script src="x"></script>',
			'<div title=\'<script src="https://static.hotjar.com/c/h.js"></script>\'></div>',
		] as $html ) {
			$this->assertStringNotContainsString( 'data-agc', $this->rewriter()->rewrite( $html ), $html );
		}
	}

	public function test_custom_elements_named_like_script_are_ignored() {
		$html = '<script-x src="https://static.hotjar.com/c/h.js"></script-x><noscript-x><img src="https://www.facebook.com/tr?id=1"></noscript-x>';
		$this->assertStringNotContainsString( 'data-agc-service="hotjar"', $this->rewriter()->rewrite( $html ) );
		$this->assertStringContainsString( '<noscript-x>', $this->rewriter()->rewrite( $html ) );
	}

	public function test_every_html_spec_javascript_type_is_blocked() {
		$types = [ 'text/javascript', 'application/javascript', 'application/x-javascript', 'application/ecmascript', 'application/x-ecmascript', 'text/ecmascript', 'text/x-ecmascript', 'text/x-javascript', 'text/jscript', 'text/livescript', 'text/javascript1.0', 'text/javascript1.1', 'text/javascript1.2', 'text/javascript1.3', 'text/javascript1.4', 'text/javascript1.5', 'module', 'TEXT/JavaScript', 'text/javascript; charset=utf-8', 'application/javascript;charset=UTF-8' ];
		foreach ( $types as $type ) {
			$out = $this->rewriter()->rewrite( '<script type="' . $type . '" src="https://static.hotjar.com/c/h.js"></script>' );
			$this->assertStringContainsString( 'data-agc-service="hotjar"', $out, $type );
			$this->assertStringContainsString( 'data-agc-type="' . $type . '"', $out, $type );
		}
		foreach ( [ 'module;charset=utf-8', 'text/javascript2', 'application/json', 'text/babel' ] as $type ) {
			$html = '<script type="' . $type . '" src="https://static.hotjar.com/c/h.js"></script>';
			$this->assertSame( $html, $this->rewriter()->rewrite( $html ), $type );
		}
	}

	public function test_lazy_loaded_iframes_are_blocked() {
		foreach ( [ 'data-src', 'data-lazy-src' ] as $attr ) {
			$html = '<iframe width="560" src="about:blank" ' . $attr . '="https://www.youtube.com/embed/abc" class="lazy"></iframe>';
			$out  = $this->rewriter()->rewrite( $html );
			$this->assertStringContainsString( 'data-agc-src="https://www.youtube.com/embed/abc"', $out, $attr );
			$this->assertStringContainsString( 'data-agc-service="youtube"', $out );
			$this->assertStringContainsString( 'src="about:blank"', $out );
			$this->assertStringNotContainsString( ' ' . $attr . '=', $out );
			$this->assertStringContainsString( 'width="560"', $out );
			$this->assertMatchesRegularExpression( '/class="lazy agc-blocked"/', $out );
		}
	}

	public function test_lazy_attribute_not_matching_is_left_alone() {
		$html = '<iframe src="about:blank" data-src="https://example.com/x"></iframe><img src="/a.jpg" data-src="https://www.youtube.com/embed/abc">';
		$this->assertSame( $html, $this->rewriter()->rewrite( $html ) );
	}

	public function test_src_and_lazy_attribute_both_matching_leave_nothing_loadable() {
		$out = $this->rewriter()->rewrite( '<iframe src="https://www.youtube.com/embed/a" data-src="https://www.youtube.com/embed/b"></iframe>' );
		$this->assertStringContainsString( 'data-agc-src="https://www.youtube.com/embed/a"', $out );
		$this->assertDoesNotMatchRegularExpression( '/\s(?:data-)?src=/', $out );
	}

	public function test_tracker_preload_links_are_removed() {
		$gtag = 'https://www.googletagmanager.com/gtag/js?id=G-ABC';
		foreach ( [ 'preload', 'prefetch', 'modulepreload', 'PRELOAD', 'preload prefetch' ] as $rel ) {
			$html = '<head><link rel="' . $rel . '" href="' . $gtag . '" as="script"><link rel="stylesheet" href="/a.css"></head>';
			$this->assertSame( '<head><link rel="stylesheet" href="/a.css"></head>', $this->rewriter()->rewrite( $html ), $rel );
		}
	}

	public function test_other_links_are_untouched() {
		$html = '<link rel="preload" href="/font.woff2" as="font"><link rel="preload" href="https://www.google.com/recaptcha/api.js" as="script"><link rel="stylesheet" href="https://www.googletagmanager.com/x.css">'
			. '<link rel="preconnect" href="https://fonts.gstatic.com"><link rel="dns-prefetch" href="//cdn.example.com">';
		$this->assertSame( $html, $this->rewriter()->rewrite( $html ) );
	}

	/** @return array<string,array{string}> */
	public function tracker_hint_hrefs() {
		return [
			'ga4 bare //host'     => [ '//www.googletagmanager.com' ],
			'gtm https host'      => [ 'https://www.googletagmanager.com' ],
			'ga4 with trailing /' => [ 'https://www.google-analytics.com/' ],
			'meta bare host'      => [ '//connect.facebook.net' ],
			'meta https host'     => [ 'https://connect.facebook.net' ],
			'youtube bare host'   => [ '//www.youtube.com' ],
			'youtube-nocookie'    => [ 'https://www.youtube-nocookie.com' ],
			'hotjar'              => [ '//static.hotjar.com' ],
			'uppercase host'      => [ '//WWW.GoogleTagManager.com' ],
		];
	}

	/** @dataProvider tracker_hint_hrefs */
	public function test_preconnect_and_dns_prefetch_to_tracker_hosts_are_removed( string $href ) {
		foreach ( [ 'preconnect', 'dns-prefetch', 'preconnect dns-prefetch' ] as $rel ) {
			$html = '<head><link rel="' . $rel . '" href="' . $href . '" crossorigin><link rel="stylesheet" href="/a.css"></head>';
			$this->assertSame( '<head><link rel="stylesheet" href="/a.css"></head>', $this->rewriter()->rewrite( $html ), $rel . ' ' . $href );
		}
	}

	public function test_hints_to_necessary_services_and_other_hosts_stay() {
		$html = '<link rel="preconnect" href="https://www.google.com/recaptcha/"><link rel="dns-prefetch" href="//fonts.googleapis.com"><link rel="preconnect" href="https://example.com">';
		$this->assertSame( $html, $this->rewriter()->rewrite( $html ) );
		// A service the owner marked necessary keeps its hints.
		$out = $this->rewriter( [ 'services_necessary' => [ 'ga4' => 'needed' ] ] )->rewrite( '<link rel="preconnect" href="//www.google-analytics.com">' );
		$this->assertSame( '<link rel="preconnect" href="//www.google-analytics.com">', $out );
	}

	public function test_hint_to_a_host_that_only_contains_a_tracker_name_stays() {
		$html = '<link rel="preconnect" href="https://notgoogletagmanager.com.example.org">';
		$this->assertSame( $html, $this->rewriter()->rewrite( $html ) );
	}

	public function test_pcre_failure_is_reported_and_embeds_still_handled() {
		\Brain\Monkey\Actions\expectDone( 'agc_rewriter_error' )->once();
		$jit   = ini_get( 'pcre.jit' );
		$limit = ini_get( 'pcre.backtrack_limit' );
		ini_set( 'pcre.jit', '0' );
		ini_set( 'pcre.backtrack_limit', '5' );
		try {
			$out = $this->rewriter()->rewrite( str_repeat( '<div class="a b c d e f"></div>', 20 ) . '<iframe src="https://player.vimeo.com/video/1"></iframe>' );
		} finally {
			ini_set( 'pcre.jit', (string) $jit );
			ini_set( 'pcre.backtrack_limit', (string) $limit );
		}
		$this->assertStringContainsString( 'data-agc-service="vimeo"', $out );
	}

	public function test_blocks_wp_rocket_lazy_external_script() {
		$out = $this->rewriter()->rewrite( '<script type="rocketlazyloadscript" data-rocket-src="https://www.googletagmanager.com/gtag/js?id=G-1" async></script>' );

		$this->assertStringContainsString( 'data-agc-src="https://www.googletagmanager.com/gtag/js?id=G-1"', $out );
		$this->assertStringNotContainsString( 'data-rocket-src', $out );
		$this->assertStringNotContainsString( 'data-agc-type', $out );
		$this->assertStringContainsString( 'type="text/plain"', $out );
		$this->assertStringContainsString( 'data-agc-service="ga4"', $out );
	}

	public function test_blocks_wp_rocket_lazy_inline_script() {
		$out = $this->rewriter()->rewrite( '<script type="rocketlazyloadscript">window.dataLayer=[];function gtag(){dataLayer.push(arguments)}gtag(\'config\', \'G-ABC\');</script>' );

		$this->assertStringNotContainsString( 'data-agc-type', $out );
		$this->assertStringContainsString( 'type="text/plain"', $out );
		$this->assertStringContainsString( 'data-agc-service="ga4"', $out );
		$this->assertStringContainsString( 'data-agc-category="analytics"', $out );
	}

	public function test_blocks_litespeed_lazy_external_script() {
		$out = $this->rewriter()->rewrite( '<script type="litespeed/javascript" data-src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>' );

		$this->assertStringContainsString( 'data-agc-src="https://www.googletagmanager.com/gtag/js?id=G-1"', $out );
		$this->assertDoesNotMatchRegularExpression( '/\sdata-src=/', $out );
		$this->assertStringNotContainsString( 'data-agc-type', $out );
		$this->assertStringContainsString( 'type="text/plain"', $out );
		$this->assertStringContainsString( 'data-agc-service="ga4"', $out );
	}

	public function test_blocks_litespeed_lazy_inline_script() {
		$out = $this->rewriter()->rewrite( '<script type="litespeed/javascript">window.dataLayer=[];function gtag(){dataLayer.push(arguments)}gtag(\'config\', \'G-ABC\');</script>' );

		$this->assertStringNotContainsString( 'data-agc-type', $out );
		$this->assertStringContainsString( 'data-agc-service="ga4"', $out );
	}

	public function test_non_tracker_lazy_script_is_untouched() {
		$html = '<script type="rocketlazyloadscript" data-rocket-src="https://example.com/app.js"></script>';
		$this->assertSame( $html, $this->rewriter()->rewrite( $html ) );
	}

	public function test_lazy_script_keeps_module_hint_only() {
		$out = $this->rewriter()->rewrite( '<script type="rocketlazyloadscript" data-rocket-type="module" data-rocket-src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>' );
		$this->assertStringContainsString( 'data-agc-type="module"', $out );
	}

	public function test_advanced_mode_leaves_google_tags() {
		$lib      = new ServiceLibrary( Settings::defaults() );
		$advanced = new Rewriter( $lib, 'advanced' );
		foreach ( [ 'ga4.html', 'gtm.html' ] as $name ) {
			$html = $this->fixture( $name );
			$this->assertSame( $html, $advanced->rewrite( $html ), $name );
		}
		$ads = '<script async src="https://www.googleadservices.com/pagead/conversion.js"></script>';
		$this->assertSame( $ads, $advanced->rewrite( $ads ) );
	}

	public function test_advanced_mode_still_blocks_other_services() {
		$out = ( new Rewriter( new ServiceLibrary( Settings::defaults() ), 'advanced' ) )->rewrite( $this->fixture( 'meta-pixel.html' ) );
		$this->assertStringContainsString( 'data-agc-service="meta-pixel"', $out );
	}

	public function test_basic_mode_blocks_google_tags() {
		$out = ( new Rewriter( new ServiceLibrary( Settings::defaults() ), 'basic' ) )->rewrite( $this->fixture( 'ga4.html' ) );
		$this->assertStringContainsString( 'data-agc-service="ga4"', $out );
	}

	public function test_data_agc_skip_script_is_untouched() {
		$html = '<script data-agc-skip>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag(\'consent\',\'default\',{});</script>';
		$this->assertSame( $html, $this->rewriter()->rewrite( $html ) );
	}
}
