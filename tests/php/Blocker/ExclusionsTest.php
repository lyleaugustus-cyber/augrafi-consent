<?php
namespace Augrafi\Consent\Tests\Blocker;

use Augrafi\Consent\Blocker\Exclusions;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Functions;

class ExclusionsTest extends TestCase {

	protected function set_up() {
		parent::set_up();
		$this->options['agc_settings'] = [ 'enabled' => true ];
		$this->normal_request();
		$_GET = [];
	}

	protected function tear_down() {
		$_GET = [];
		parent::tear_down();
	}

	/** Stubs every WordPress function Exclusions consults so that a plain front-end request results. */
	private function normal_request( array $overrides = [] ): void {
		$defaults = [
			'is_admin'               => false,
			'wp_doing_ajax'          => false,
			'is_feed'                => false,
			'is_customize_preview'   => false,
			'current_user_can'       => false,
			'is_user_logged_in'      => false,
			'headers_list'           => [ 'Content-Type: text/html; charset=UTF-8' ],
			'et_core_is_fb_enabled'  => false,
		];
		foreach ( array_merge( $defaults, $overrides ) as $fn => $value ) {
			Functions\when( $fn )->justReturn( $value );
		}
		Functions\when( 'get_query_var' )->justReturn( '' );
	}

	public function test_runs_on_normal_front_end() {
		$this->assertTrue( Exclusions::should_rewrite() );
	}

	public function test_skips_when_disabled() {
		$this->options['agc_settings'] = [ 'enabled' => false ];
		$this->assertFalse( Exclusions::should_rewrite() );
	}

	public function test_skips_admin_ajax_feed_customizer() {
		foreach ( [ 'is_admin', 'wp_doing_ajax', 'is_feed', 'is_customize_preview' ] as $fn ) {
			$this->normal_request( [ $fn => true ] );
			$this->assertFalse( Exclusions::should_rewrite(), $fn );
		}
	}

	public function test_skips_sitemap() {
		Functions\when( 'get_query_var' )->alias(
			static function ( $var ) {
				return 'sitemap' === $var ? 'posts' : '';
			}
		);
		$this->assertFalse( Exclusions::should_rewrite() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_skips_rest_request() {
		define( 'REST_REQUEST', true );
		$this->normal_request();
		$this->assertFalse( Exclusions::should_rewrite() );
	}

	public function test_skips_divi_builder_query_vars() {
		$this->normal_request( [ 'is_user_logged_in' => true, 'current_user_can' => true ] );
		foreach ( Exclusions::DIVI_BUILDER_VARS as $var ) {
			Functions\when( 'get_query_var' )->alias(
				static function ( $name ) use ( $var ) {
					return $var === $name ? '1' : '';
				}
			);
			$this->assertFalse( Exclusions::should_rewrite(), 'query var ' . $var );
		}
		Functions\when( 'get_query_var' )->justReturn( '' );
		foreach ( Exclusions::DIVI_BUILDER_VARS as $var ) {
			$_GET = [ $var => '1' ];
			$this->assertFalse( Exclusions::should_rewrite(), '$_GET ' . $var );
		}
	}

	public function test_skips_the_builder_canvas_and_preview_requests_of_an_editor() {
		// Verified against Divi 5.19.1: top window ?et_fb=1&PageSpeed=off, canvas iframe adds &app_window=1, previews are ?et_pb_preview=true.
		$this->normal_request( [ 'is_user_logged_in' => true, 'current_user_can' => true ] );
		foreach ( [
			[ 'et_fb' => '1', 'PageSpeed' => 'off' ],
			[ 'et_fb' => '1', 'PageSpeed' => 'off', 'app_window' => '1' ],
			[ 'et_pb_preview' => 'true', 'et_pb_preview_nonce' => 'abc123', 'iframe_id' => 'et-fb-preview-1' ],
			[ 'et_vb_preview_id' => '9', 'preview_nonce' => 'abc123' ],
		] as $params ) {
			$_GET = $params;
			$this->assertFalse( Exclusions::should_rewrite(), http_build_query( $params ) );
		}
		$_GET = [ 'app_window' => '1' ];
		$this->assertTrue( Exclusions::should_rewrite(), 'app_window alone is not a builder request' );
	}

	public function test_builder_vars_are_filterable() {
		$this->normal_request( [ 'is_user_logged_in' => true, 'current_user_can' => true ] );
		\Brain\Monkey\Filters\expectApplied( 'agc_divi_builder_vars' )->andReturn( [ 'my_builder' ] );
		$_GET = [ 'my_builder' => '1' ];
		$this->assertFalse( Exclusions::should_rewrite() );
	}

	public function test_skips_divi_builder_flag_function() {
		$this->normal_request( [ 'et_core_is_fb_enabled' => true, 'is_user_logged_in' => true, 'current_user_can' => true ] );
		$this->assertFalse( Exclusions::should_rewrite() );
	}

	public function test_skips_admins_only_when_option_on() {
		$this->normal_request( [ 'current_user_can' => true ] );
		$this->assertTrue( Exclusions::should_rewrite(), 'option off: admins are rewritten too' );

		$this->options['agc_settings'] = [ 'enabled' => true, 'disable_for_admins' => true ];
		$this->assertFalse( Exclusions::should_rewrite() );

		$this->normal_request( [ 'current_user_can' => false ] );
		$this->assertTrue( Exclusions::should_rewrite(), 'option on: visitors are rewritten' );
	}

	public function test_skips_non_html_content_type() {
		foreach ( [ 'application/json', 'text/plain', 'application/xml' ] as $type ) {
			$this->normal_request( [ 'headers_list' => [ 'X-Foo: bar', 'content-type: ' . $type . '; charset=utf-8' ] ] );
			$this->assertFalse( Exclusions::should_rewrite(), $type );
		}
		$this->normal_request( [ 'headers_list' => [ 'Content-Type: application/xhtml+xml' ] ] );
		$this->assertTrue( Exclusions::should_rewrite() );
		$this->normal_request( [ 'headers_list' => [] ] );
		$this->assertTrue( Exclusions::should_rewrite(), 'no Content-Type header yet: PHP defaults to HTML' );
	}

	public function test_divi_vars_are_filterable() {
		Functions\when( 'get_query_var' )->alias(
			static function ( $name ) {
				return 'et_custom' === $name ? '1' : '';
			}
		);
		$this->assertTrue( Exclusions::should_rewrite() );
		$this->normal_request( [ 'is_user_logged_in' => true, 'current_user_can' => true ] );
		Functions\when( 'get_query_var' )->alias(
			static function ( $name ) {
				return 'et_custom' === $name ? '1' : '';
			}
		);
		\Brain\Monkey\Filters\expectApplied( 'agc_divi_builder_vars' )->once()->andReturn( [ 'et_custom' ] );
		$this->assertFalse( Exclusions::should_rewrite() );
	}

	public function test_editor_with_divi_style_param_is_treated_as_builder() {
		$_GET = [ 'et_pb_new_thing' => '1' ];
		$this->assertTrue( Exclusions::should_rewrite(), 'visitor without edit_posts is rewritten' );

		$this->normal_request( [ 'current_user_can' => true, 'is_user_logged_in' => true ] );
		$this->assertFalse( Exclusions::should_rewrite() );

		$_GET = [ 'et_fb_future' => '1' ];
		$this->assertFalse( Exclusions::should_rewrite() );

		$_GET = [ 'other' => '1' ];
		$this->assertTrue( Exclusions::should_rewrite() );
	}

	public function test_anonymous_visitor_cannot_disable_blocking_with_builder_params() {
		// Not logged in: every builder signal is ignored, however it is spelled.
		foreach ( Exclusions::DIVI_BUILDER_VARS as $var ) {
			$_GET = [ $var => '1' ];
			Functions\when( 'get_query_var' )->alias(
				static function ( $name ) use ( $var ) {
					return $var === $name ? '1' : '';
				}
			);
			$this->assertTrue( Exclusions::should_rewrite(), 'anonymous ' . $var );
		}
		Functions\when( 'get_query_var' )->justReturn( '' );
		$_GET = [ 'et_fb_future' => '1', 'et_pb_x' => '1' ];
		$this->assertTrue( Exclusions::should_rewrite(), 'anonymous catch-all' );
		$_GET = [];
		$this->normal_request( [ 'et_core_is_fb_enabled' => true ] );
		$this->assertTrue( Exclusions::should_rewrite(), 'anonymous with the builder flag function' );
	}

	public function test_logged_in_user_without_edit_posts_cannot_disable_blocking() {
		$this->normal_request( [ 'is_user_logged_in' => true, 'current_user_can' => false ] );
		$_GET = [ 'et_fb' => '1' ];
		$this->assertTrue( Exclusions::should_rewrite() );
	}
}
