<?php
namespace Augrafi\Consent\Tests\Services;

use Augrafi\Consent\Services\ServiceLibrary;
use Augrafi\Consent\Settings\Settings;
use Augrafi\Consent\Tests\TestCase;

class ServiceLibraryTest extends TestCase {

	private function library( array $overrides = [] ): ServiceLibrary {
		return new ServiceLibrary( array_merge( Settings::defaults(), $overrides ) );
	}

	public function test_matches_ga4_by_src() {
		$s = $this->library()->match_url( 'https://www.googletagmanager.com/gtag/js?id=G-ABC' );
		$this->assertSame( 'ga4', $s->id );
	}

	public function test_google_ads_gtag_is_not_ga4() {
		$lib = $this->library();
		$this->assertSame( 'google-ads', $lib->match_url( 'https://www.googletagmanager.com/gtag/js?id=AW-1' )->id );
		$this->assertSame( 'ga4', $lib->match_url( 'https://www.googletagmanager.com/gtag/js?id=G-1' )->id );
	}

	public function test_hubspot_regional_hosts_match() {
		$lib = $this->library();
		foreach ( [ 'https://js-eu1.hs-scripts.com/123.js', 'https://js-na1.hs-scripts.com/1.js', 'https://js.hs-scripts.com/1.js', 'https://js-eu1.hsforms.net/forms/embed/v2.js', 'https://js-eu1.hs-analytics.net/analytics/1/1.js', 'https://js-na1.hs-banner.com/1.js' ] as $url ) {
			$this->assertSame( 'hubspot', $lib->match_url( $url )->id, $url );
		}
	}

	public function test_matches_gtm_container_not_ga4() {
		$s = $this->library()->match_url( 'https://www.googletagmanager.com/gtm.js?id=GTM-XYZ' );
		$this->assertSame( 'gtm', $s->id );
	}

	public function test_matches_meta_pixel_inline() {
		$s = $this->library()->match_inline( "!function(f,b,e,v){};fbq('init', '123'); fbq('track', 'PageView');" );
		$this->assertSame( 'meta-pixel', $s->id );
	}

	public function test_matches_youtube_nocookie_embed() {
		$s = $this->library()->match_url( 'https://www.youtube-nocookie.com/embed/x' );
		$this->assertSame( 'youtube', $s->id );
		$this->assertTrue( $s->embed );
	}

	public function test_unknown_url_returns_null() {
		$this->assertNull( $this->library()->match_url( 'https://example.com/app.js' ) );
	}

	public function test_unknown_inline_returns_null() {
		$this->assertNull( $this->library()->match_inline( 'var a = 1; console.log(a);' ) );
	}

	public function test_matching_is_case_insensitive() {
		$s = $this->library()->match_url( 'HTTPS://WWW.GoogleTagManager.com/GTM.JS?id=GTM-XYZ' );
		$this->assertSame( 'gtm', $s->id );
	}

	public function test_does_not_overmatch_lookalike_paths() {
		$lib = $this->library();
		$this->assertNull( $lib->match_url( 'https://example.com/hotjar-guide.js' ) );
		$this->assertNull( $lib->match_url( 'https://example.com/js/youtube-player-skin.js' ) );
	}

	public function test_custom_rule_becomes_service() {
		$lib = $this->library(
			[ 'custom_rules' => [ [ 'pattern' => 'widget.acme.io', 'category' => 'marketing', 'name' => 'Acme' ] ] ]
		);
		$s = $lib->match_url( 'https://widget.acme.io/embed.js' );
		$this->assertSame( 'custom-0', $s->id );
		$this->assertSame( 'marketing', $s->category );
		$this->assertSame( 'Acme', $s->name );
		$this->assertSame( 'custom-0', $lib->get( 'custom-0' )->id );
	}

	public function test_custom_rule_matches_inline() {
		$lib = $this->library(
			[ 'custom_rules' => [ [ 'pattern' => 'acmeTrack(', 'category' => 'analytics', 'name' => 'Acme' ] ] ]
		);
		$this->assertSame( 'custom-0', $lib->match_inline( 'acmeTrack("x");' )->id );
	}

	public function test_necessary_override() {
		$lib = $this->library( [ 'services_necessary' => [ 'hotjar' => 'needed for X' ] ] );
		$this->assertSame( 'necessary', $lib->effective_category( 'hotjar' ) );
		$this->assertSame( 'analytics', $this->library()->effective_category( 'hotjar' ) );
		$this->assertSame( 'necessary', $this->library()->effective_category( 'recaptcha' ) );
	}

	public function test_effective_category_unknown_id_is_marketing() {
		$this->assertSame( 'marketing', $this->library()->effective_category( 'nope' ) );
	}

	public function test_library_contains_required_ids() {
		$ids = array_map(
			static function ( $s ) {
				return $s->id;
			},
			$this->library()->all()
		);
		foreach ( [ 'ga4', 'gtm', 'google-ads', 'meta-pixel', 'linkedin-insight', 'tiktok-pixel', 'pinterest-tag', 'clarity', 'hotjar', 'hubspot', 'mailchimp', 'youtube', 'vimeo', 'google-maps', 'recaptcha', 'facebook-embed', 'instagram-embed', 'x-embed', 'calendly', 'spotify', 'soundcloud' ] as $id ) {
			$this->assertContains( $id, $ids );
		}
	}

	public function test_embed_flags_and_recaptcha_category() {
		$lib = $this->library();
		foreach ( [ 'youtube', 'vimeo', 'google-maps', 'facebook-embed', 'instagram-embed', 'x-embed', 'calendly', 'spotify', 'soundcloud' ] as $id ) {
			$this->assertTrue( $lib->get( $id )->embed, $id );
		}
		$this->assertFalse( $lib->get( 'ga4' )->embed );
		$this->assertSame( 'necessary', $lib->get( 'recaptcha' )->category );
	}

	public function test_known_embeds_and_scripts_match() {
		$lib   = $this->library();
		$cases = [
			'https://www.google.com/maps/embed?pb=1'                  => 'google-maps',
			'https://www.google.com/recaptcha/api.js?render=abc'      => 'recaptcha',
			'https://player.vimeo.com/video/123'                      => 'vimeo',
			'https://open.spotify.com/embed/track/1'                  => 'spotify',
			'https://w.soundcloud.com/player/?url=x'                  => 'soundcloud',
			'https://assets.calendly.com/assets/external/widget.js'   => 'calendly',
			'https://platform.twitter.com/widgets.js'                 => 'x-embed',
			'https://www.instagram.com/embed.js'                      => 'instagram-embed',
			'https://www.facebook.com/plugins/post.php?href=x'        => 'facebook-embed',
			'https://connect.facebook.net/en_US/fbevents.js'          => 'meta-pixel',
			'https://snap.licdn.com/li.lms-analytics/insight.min.js'  => 'linkedin-insight',
			'https://analytics.tiktok.com/i18n/pixel/events.js'       => 'tiktok-pixel',
			'https://s.pinimg.com/ct/core.js'                         => 'pinterest-tag',
			'https://www.clarity.ms/tag/abc'                          => 'clarity',
			'https://static.hotjar.com/c/hotjar-1.js?sv=6'            => 'hotjar',
			'https://js.hs-scripts.com/123.js'                        => 'hubspot',
			'https://chimpstatic.com/mcjs-connected/js/users/x.js'    => 'mailchimp',
			'https://www.googleadservices.com/pagead/conversion.js'   => 'google-ads',
		];
		foreach ( $cases as $url => $id ) {
			$m = $lib->match_url( $url );
			$this->assertNotNull( $m, $url );
			$this->assertSame( $id, $m->id, $url );
		}
	}

	public function test_every_json_entry_valid() {
		$data = json_decode( file_get_contents( AGC_DIR . 'data/services.json' ), true );
		$this->assertIsArray( $data );
		$ids = [];
		foreach ( $data as $e ) {
			$this->assertContains( $e['category'], Settings::CATEGORIES, $e['id'] );
			$this->assertNotSame( '', trim( $e['name'] ), $e['id'] );
			$this->assertNotEmpty( array_merge( $e['src'], $e['inline'] ), $e['id'] );
			$this->assertNotSame( '', trim( $e['description'] ), $e['id'] );
			$this->assertIsBool( $e['embed'], $e['id'] );
			foreach ( array_merge( $e['src'], $e['inline'] ) as $p ) {
				$this->assertGreaterThanOrEqual( 5, strlen( $p ), $e['id'] . ': pattern too short: ' . $p );
			}
			$this->assertNotContains( $e['id'], $ids );
			$ids[] = $e['id'];
		}
	}

	public function test_match_host_finds_services_by_bare_host() {
		$lib = $this->library();
		foreach ( [ '//www.googletagmanager.com' => [ 'ga4', 'gtm', 'google-ads' ], 'https://connect.facebook.net' => [ 'meta-pixel', 'facebook-embed' ], '//www.youtube.com' => [ 'youtube' ], 'static.hotjar.com' => [ 'hotjar' ], 'HTTPS://WWW.YOUTUBE-NOCOOKIE.COM/' => [ 'youtube' ] ] as $url => $ids ) {
			$match = $lib->match_host( $url );
			$this->assertNotNull( $match, $url );
			$this->assertContains( $match->id, $ids, $url );
		}
	}

	public function test_match_host_does_not_match_lookalike_or_unknown_hosts() {
		$lib = $this->library();
		$this->assertNull( $lib->match_host( '//notyoutube.com' ) );
		$this->assertNull( $lib->match_host( '//youtube.com.example.org' ) );
		$this->assertNull( $lib->match_host( 'https://example.com' ) );
		$this->assertNull( $lib->match_host( '' ) );
		$this->assertNull( $lib->match_host( '/relative/path' ) );
	}

	public function test_match_host_prefers_a_necessary_service_on_the_same_host() {
		$match = $this->library()->match_host( 'https://www.google.com' );
		$this->assertSame( 'necessary', $this->library()->effective_category( $match->id ) );
	}
}
