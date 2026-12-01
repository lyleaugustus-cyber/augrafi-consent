<?php
namespace Augrafi\Consent\Tests\Frontend;

use Augrafi\Consent\Frontend\Assets;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;

class AssetsTest extends TestCase {

	protected function set_up() {
		parent::set_up();
		Functions\when( 'wp_json_encode' )->alias(
			static function ( $v, $flags = 0 ) {
				return json_encode( $v, $flags );
			}
		);
		foreach ( [ 'is_admin', 'wp_doing_ajax', 'is_feed', 'is_customize_preview', 'current_user_can', 'is_user_logged_in', 'et_core_is_fb_enabled' ] as $fn ) {
			Functions\when( $fn )->justReturn( false );
		}
		Functions\when( 'headers_list' )->justReturn( [ 'Content-Type: text/html' ] );
		Functions\when( 'get_query_var' )->justReturn( '' );
		Functions\when( 'rest_url' )->alias(
			static function ( $path = '' ) {
				return 'http://example.test/wp-json/' . $path;
			}
		);
		Functions\when( 'wp_get_attachment_image_url' )->alias(
			static function ( $id ) {
				return $id ? 'http://example.test/logo-' . $id . '.png' : false;
			}
		);
		$this->options['agc_settings'] = [ 'enabled' => true ];
	}

	public function test_config_keeps_hidden_services_flagged_so_they_can_be_consented_to() {
		$this->options['agc_settings']['services_hidden'] = [ 'youtube' ];
		$cfg = Assets::config();

		$by_id = [];
		foreach ( $cfg['services'] as $service ) {
			$by_id[ $service['id'] ] = $service;
		}
		$this->assertArrayHasKey( 'youtube', $by_id );
		$this->assertTrue( $by_id['youtube']['hidden'] );
		$this->assertFalse( $by_id['ga4']['hidden'] );
		$this->assertArrayHasKey( 'youtube', $cfg['patterns'] );
		$this->assertContains( 'youtube.com/embed', $cfg['patterns']['youtube'] );
		$this->assertArrayHasKey( 'ga4', $cfg['patterns'] );
		$this->assertSame( array_values( $cfg['services'] ), $cfg['services'] );
	}

	public function test_advanced_consent_mode_leaves_google_tags_out_of_the_guard_patterns() {
		$this->options['agc_settings']['consent_mode'] = 'advanced';
		$cfg = Assets::config();
		foreach ( [ 'ga4', 'gtm', 'google-ads' ] as $id ) {
			$this->assertArrayNotHasKey( $id, $cfg['patterns'], $id );
		}
		$this->assertArrayHasKey( 'meta-pixel', $cfg['patterns'] );
		$this->assertContains( 'ga4', array_column( $cfg['services'], 'id' ), 'still consentable' );

		$this->options['agc_settings']['consent_mode'] = 'basic';
		$this->assertArrayHasKey( 'ga4', Assets::config()['patterns'] );
	}

	public function test_necessary_services_are_listed_but_have_no_patterns() {
		$this->options['agc_settings']['services_necessary'] = [ 'ga4' => 'Needed for the shop' ];
		$cfg = Assets::config();

		$ga4 = array_values( array_filter( $cfg['services'], static function ( $s ) { return 'ga4' === $s['id']; } ) )[0];
		$this->assertSame( 'necessary', $ga4['category'] );
		$this->assertArrayNotHasKey( 'ga4', $cfg['patterns'] );
	}

	public function test_config_carries_settings_and_style() {
		$this->options['agc_settings'] += [ 'policy_version' => 4, 'consent_months' => 6, 'regions' => [ 'us', 'eu' ], 'credit_link' => true, 'consent_mode' => 'advanced' ];
		$this->options['agc_style']    = [ 'layout' => 'popup', 'button_preset' => 'pill', 'preferences_as_link' => true, 'logo_id' => 7, 'logo_size' => 40, 'floating_icon' => 'shield', 'floating_position' => 'br', 'button_order' => 'accept-reject' ];
		$cfg = Assets::config();

		$this->assertSame( 4, $cfg['version'] );
		$this->assertSame( 6, $cfg['months'] );
		$this->assertSame( 'advanced', $cfg['consentMode'] );
		$this->assertTrue( $cfg['creditLink'] );
		$this->assertTrue( $cfg['doNotSell'] );
		$this->assertTrue( $cfg['floatingButton'] );
		$this->assertSame( 'http://example.test/wp-json/agc/v1/consent', $cfg['restUrl'] );
		$this->assertSame( 'popup', $cfg['layout'] );
		$this->assertSame( 'pill', $cfg['buttonPreset'] );
		$this->assertTrue( $cfg['preferencesAsLink'] );
		$this->assertSame( 'http://example.test/logo-7.png', $cfg['logoUrl'] );
		$this->assertSame( 40, $cfg['logoSize'] );
		$this->assertSame( 'shield', $cfg['floatingIcon'] );
		$this->assertSame( 'br', $cfg['floatingPosition'] );
		$this->assertSame( 'accept-reject', $cfg['buttonOrder'] );
		$this->assertSame( 'Accept all', $cfg['texts']['accept'] );
		$this->assertSame( 'Cookie settings', $cfg['texts']['cookie_settings'] );
	}

	public function test_logo_is_empty_without_attachment() {
		$cfg = Assets::config();
		$this->assertSame( '', $cfg['logoUrl'] );
	}

	public function test_print_head_outputs_vars_and_config_marked_to_skip() {
		ob_start();
		Assets::print_head();
		$out = ob_get_clean();

		$this->assertStringContainsString( '<style id="agc-vars">.agc-root{', $out );
		$this->assertMatchesRegularExpression( '/<script id="agc-config" data-agc-skip>window\.agcConfig=\{.*\};<\/script>/s', $out );
		// The JSON must not be able to close the script element early.
		$json = preg_replace( '/^.*window\.agcConfig=|;<\/script>.*$/s', '', $out );
		$this->assertStringNotContainsString( '</', $json );
		$this->assertIsArray( json_decode( $json, true ) );
	}

	public function test_early_guard_is_printed_after_the_config_and_marked_to_skip() {
		$file    = AGC_DIR . 'assets/build/early-guard.js';
		$existed = file_exists( $file );
		$backup  = $existed ? file_get_contents( $file ) : null;
		if ( ! is_dir( dirname( $file ) ) ) {
			mkdir( dirname( $file ), 0777, true );
		}
		file_put_contents( $file, '(()=>{window.agcEarlyGuard={stop(){}}})();' );
		try {
			ob_start();
			Assets::print_head();
			$out = ob_get_clean();
		} finally {
			if ( $existed ) {
				file_put_contents( $file, $backup );
			} else {
				unlink( $file );
			}
		}
		$config_at = strpos( $out, 'id="agc-config"' );
		$guard_at  = strpos( $out, '<script id="agc-early-guard" data-agc-skip>(()=>{window.agcEarlyGuard' );
		$this->assertNotFalse( $guard_at );
		$this->assertGreaterThan( $config_at, $guard_at );
	}

	public function test_nothing_printed_when_disabled() {
		$this->options['agc_settings'] = [ 'enabled' => false ];
		Functions\expect( 'wp_enqueue_script' )->never();
		Functions\expect( 'wp_enqueue_style' )->never();

		Assets::enqueue();
		ob_start();
		Assets::print_head();
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_enqueue_registers_deferred_head_script_and_style() {
		$captured = [];
		Functions\expect( 'wp_enqueue_style' )->once()->andReturnUsing(
			static function ( ...$a ) use ( &$captured ) {
				$captured['style'] = $a;
			}
		);
		Functions\expect( 'wp_enqueue_script' )->once()->andReturnUsing(
			static function ( ...$a ) use ( &$captured ) {
				$captured['script'] = $a;
			}
		);
		Assets::enqueue();

		$this->assertSame( 'agc-frontend', $captured['script'][0] );
		$this->assertStringEndsWith( 'assets/build/frontend.js', $captured['script'][1] );
		$this->assertSame( [ 'strategy' => 'defer', 'in_footer' => false ], $captured['script'][4] );
		$this->assertStringEndsWith( 'assets/build/frontend.css', $captured['style'][1] );
	}

	public function test_script_tag_gets_skip_attribute_for_our_handle_only() {
		$ours  = Assets::mark_script_tag( '<script src="x.js" id="agc-frontend-js" defer></script>', 'agc-frontend' );
		$other = Assets::mark_script_tag( '<script src="y.js" id="other-js"></script>', 'other' );
		$this->assertStringContainsString( ' data-agc-skip', $ours );
		$this->assertSame( '<script src="y.js" id="other-js"></script>', $other );
	}

	public function test_config_encode_failure_prints_nothing_skips_bundle_and_fires_action() {
		Functions\when( 'wp_json_encode' )->justReturn( false );
		Functions\expect( 'wp_enqueue_script' )->never();
		Functions\expect( 'wp_enqueue_style' )->never();
		Actions\expectDone( 'agc_config_error' )->once();

		Assets::enqueue();
		ob_start();
		Assets::print_head();
		$out = ob_get_clean();

		$this->assertSame( '', $out, 'no window.agcConfig={} fallback and no CSS' );
	}

	public function test_texts_are_translated_through_the_string_registry() {
		Functions\when( 'pll__' )->alias(
			static function ( $s ) {
				return 'Accept all' === $s ? 'Tout accepter' : $s;
			}
		);
		$cfg = Assets::config();
		$this->assertSame( 'Tout accepter', $cfg['texts']['accept'] );
		$this->assertSame( 'Reject all', $cfg['texts']['reject'] );
	}
}
