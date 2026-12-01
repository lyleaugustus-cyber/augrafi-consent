<?php
namespace Augrafi\Consent\Tests\Rest;

use Augrafi\Consent\Log\LogRepository;
use Augrafi\Consent\Rest\AdminController;
use Augrafi\Consent\Settings\Settings;
use Augrafi\Consent\Style\StyleSettings;
use Augrafi\Consent\Tests\Fakes\FakeWpdb;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Functions;

class AdminControllerTest extends TestCase {

	/** @var FakeWpdb */
	private $db;
	/** @var AdminController */
	private $controller;
	/** @var int */
	private $user = 1;
	/** @var int[] */
	private $admins = [ 1, 2 ];
	/** @var array[] Captured register_rest_route calls. */
	private $routes = [];

	protected function set_up() {
		parent::set_up();
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'is_plugin_active' )->alias(
			static function ( $file ) {
				return 'cookiebot/cookiebot.php' === $file;
			}
		);
		Functions\when( 'get_current_user_id' )->alias( function () { return $this->user; } );
		Functions\when( 'current_user_can' )->alias(
			function ( $cap ) {
				return 'manage_options' === $cap && in_array( $this->user, $this->admins, true );
			}
		);
		Functions\when( 'user_can' )->alias(
			function ( $id, $cap ) {
				return 'manage_options' === $cap && in_array( (int) $id, $this->admins, true );
			}
		);
		Functions\when( 'register_rest_route' )->alias(
			function ( $ns, $route, $args ) {
				$this->routes[ $route ][] = $args;
				return true;
			}
		);
		$this->options['agc_settings'] = [ 'agency_mode' => true, 'agency_users' => [ 1 ] ];
		$this->db                      = new FakeWpdb();
		$this->controller              = new AdminController( new LogRepository( $this->db ) );
	}

	private function request( array $params = [], string $method = 'POST' ): \WP_REST_Request {
		$r = new \WP_REST_Request( $method, '/agc/v1/x' );
		$r->set_header( 'Content-Type', 'application/json' );
		$r->set_body( (string) json_encode( $params ) );
		foreach ( $params as $k => $v ) {
			$r->set_param( $k, $v );
		}
		return $r;
	}

	private function status( $response ): int {
		return $response instanceof \WP_Error ? (int) $response->get_error_data()['status'] : $response->get_status();
	}

	// Permissions -----------------------------------------------------------------

	public function test_routes_registered_exactly_as_scoped() {
		AdminController::register();
		$expected = [ '/settings', '/style', '/style/export', '/style/import', '/style/presets', '/services', '/log', '/log/counts', '/log/export', '/policy/bump', '/me', '/agency/claim' ];
		$this->assertEqualsCanonicalizing( $expected, array_keys( $this->routes ) );
	}

	public function test_editor_role_gets_403() {
		AdminController::register();
		$this->user = 9; // Editor: no manage_options.
		foreach ( $this->routes as $route => $defs ) {
			foreach ( $defs as $def ) {
				$this->assertFalse( (bool) call_user_func( $def['permission_callback'] ), $route );
			}
		}
		$this->user = 2;
		foreach ( $this->routes as $route => $defs ) {
			foreach ( $defs as $def ) {
				$this->assertTrue( (bool) call_user_func( $def['permission_callback'] ), $route );
			}
		}
	}

	// Settings --------------------------------------------------------------------

	public function test_non_agency_admin_does_not_see_custom_rules() {
		$this->options['agc_settings']['custom_rules'] = [ [ 'pattern' => 'abcd.js', 'category' => 'marketing', 'name' => 'A' ] ];
		$this->user = 2;
		$data       = $this->controller->get_settings( $this->request( [], 'GET' ) )->get_data();
		$this->assertArrayNotHasKey( 'custom_rules', $data );
		$this->assertArrayNotHasKey( 'agency_users', $data );
		$this->assertArrayNotHasKey( 'consent_mode', $data );
		$this->assertArrayHasKey( 'consent_months', $data );
	}

	public function test_non_agency_admin_cannot_change_consent_mode() {
		$this->user = 2;
		$response   = $this->controller->update_settings( $this->request( [ 'consent_mode' => 'advanced', 'consent_months' => 6 ] ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayNotHasKey( 'consent_mode', $response->get_data() );
		$this->assertSame( 'basic', Settings::get()['consent_mode'] );
		$this->assertSame( 6, Settings::get()['consent_months'] ); // Other keys still saved.
	}

	public function test_non_agency_cannot_set_custom_rules_or_necessary() {
		$this->user = 2;
		$this->controller->update_settings(
			$this->request(
				[
					'custom_rules'       => [ [ 'pattern' => 'abcd.js', 'category' => 'necessary' ] ],
					'services_necessary' => [ 'ga4' => 'x' ],
				]
			)
		);
		$this->assertSame( [], Settings::get()['custom_rules'] );
		$this->assertSame( [], Settings::get()['services_necessary'] );
	}

	public function test_agency_user_can_change_everything() {
		$response = $this->controller->update_settings(
			$this->request( [ 'consent_mode' => 'advanced', 'custom_rules' => [ [ 'pattern' => 'abcd.js', 'category' => 'marketing' ] ], 'agency_users' => [ 1, 2 ] ] )
		);
		$data = $response->get_data();
		$this->assertSame( 'advanced', $data['consent_mode'] );
		$this->assertCount( 1, $data['custom_rules'] );
		$this->assertSame( [ 1, 2 ], $data['agency_users'] );
	}

	public function test_agency_mode_off_shows_all() {
		$this->options['agc_settings']['agency_mode'] = false;
		$this->user                                    = 2;
		$data = $this->controller->get_settings( $this->request( [], 'GET' ) )->get_data();
		$this->assertArrayHasKey( 'custom_rules', $data );
		$this->assertArrayHasKey( 'consent_mode', $data );

		$this->controller->update_settings( $this->request( [ 'consent_mode' => 'advanced' ] ) );
		$this->assertSame( 'advanced', Settings::get()['consent_mode'] );
	}

	public function test_non_agency_cannot_turn_agency_mode_off() {
		$this->user = 2;
		$this->controller->update_settings( $this->request( [ 'agency_mode' => false ] ) );
		$this->assertTrue( Settings::get()['agency_mode'] );
	}

	public function test_non_agency_cannot_touch_agency_keys_even_with_mode_off() {
		$this->options['agc_settings']['agency_mode'] = false;
		$this->user                                    = 2;
		$this->controller->update_settings( $this->request( [ 'agency_mode' => true, 'agency_users' => [ 2 ] ] ) );
		$this->assertFalse( Settings::get()['agency_mode'] );
		$this->assertSame( [ 1 ], Settings::get()['agency_users'] );
	}

	public function test_cannot_remove_last_agency_user() {
		$response = $this->controller->update_settings( $this->request( [ 'agency_users' => [], 'consent_months' => 3 ] ) );
		$this->assertInstanceOf( \WP_Error::class, $response );
		$this->assertSame( 'agc_last_agency_user', $response->get_error_code() );
		$this->assertSame( 400, $this->status( $response ) );
		$this->assertSame( [ 1 ], Settings::get()['agency_users'] );
		$this->assertSame( 12, Settings::get()['consent_months'] );
	}

	public function test_agency_user_can_replace_agency_users_with_another() {
		$response = $this->controller->update_settings( $this->request( [ 'agency_users' => [ 2 ] ] ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( [ 2 ], Settings::get()['agency_users'] );
	}

	public function test_agency_users_are_written_back_validated() {
		$this->controller->update_settings( $this->request( [ 'agency_users' => [ '-5', '2', 2, 'abc', 0, 1 ] ] ) );
		$this->assertSame( [ 2, 1 ], Settings::get()['agency_users'] );
	}

	public function test_negative_agency_user_id_alone_is_rejected() {
		$response = $this->controller->update_settings( $this->request( [ 'agency_users' => [ '-5' ] ] ) );
		$this->assertSame( 'agc_last_agency_user', $response->get_error_code() );
		$this->assertSame( [ 1 ], Settings::get()['agency_users'] );
	}

	public function test_agency_users_need_at_least_one_administrator() {
		// User 3 exists but cannot manage_options: saving only them would lock everyone out.
		$response = $this->controller->update_settings( $this->request( [ 'agency_users' => [ 3 ] ] ) );
		$this->assertSame( 'agc_last_agency_user', $response->get_error_code() );
		$this->assertSame( 400, $this->status( $response ) );
		$this->assertSame( [ 1 ], Settings::get()['agency_users'] );

		$this->controller->update_settings( $this->request( [ 'agency_users' => [ 3, 2 ] ] ) );
		$this->assertSame( [ 3, 2 ], Settings::get()['agency_users'] );
	}

	// Style -----------------------------------------------------------------------

	public function test_non_agency_cannot_set_custom_css() {
		$this->user = 2;
		$response   = $this->controller->update_style( $this->request( [ 'custom_css' => '.a{color:red}', 'layout' => 'popup' ] ) );
		$this->assertArrayNotHasKey( 'custom_css', $response->get_data() );
		$this->assertSame( '', StyleSettings::get()['custom_css'] );
		$this->assertSame( 'popup', StyleSettings::get()['layout'] );
	}

	public function test_agency_user_can_set_custom_css() {
		$response = $this->controller->update_style( $this->request( [ 'custom_css' => '.a{color:red}' ] ) );
		$this->assertSame( '.a{color:red}', $response->get_data()['custom_css'] );
	}

	public function test_style_get_hides_custom_css_from_non_agency() {
		$this->options['agc_style'] = [ 'custom_css' => '.a{color:red}' ];
		$this->user                 = 2;
		$this->assertArrayNotHasKey( 'custom_css', $this->controller->get_style( $this->request( [], 'GET' ) )->get_data() );
	}

	public function test_style_import_cannot_smuggle_custom_css() {
		$json       = (string) json_encode( [ 'agc_style_version' => 1, 'style' => [ 'layout' => 'popup', 'custom_css' => '.x{color:red}' ] ] );
		$this->user = 2;
		$response   = $this->controller->import_style( $this->request( [ 'json' => $json ] ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'popup', StyleSettings::get()['layout'] );
		$this->assertSame( '', StyleSettings::get()['custom_css'] );
	}

	public function test_style_import_invalid_is_400() {
		$response = $this->controller->import_style( $this->request( [ 'json' => 'not json' ] ) );
		$this->assertInstanceOf( \WP_Error::class, $response );
		$this->assertSame( 'agc_invalid_import', $response->get_error_code() );
		$this->assertSame( 400, $this->status( $response ) );
	}

	public function test_style_export_strips_custom_css_for_non_agency() {
		$this->options['agc_style'] = [ 'custom_css' => '.a{color:red}' ];
		$this->assertStringContainsString( 'custom_css', $this->controller->export_style( $this->request( [], 'GET' ) )->get_data()['json'] );
		$this->user = 2;
		$json       = $this->controller->export_style( $this->request( [], 'GET' ) )->get_data()['json'];
		$this->assertStringNotContainsString( 'custom_css', $json );
	}

	public function test_style_presets() {
		$data = $this->controller->get_presets( $this->request( [], 'GET' ) )->get_data();
		$this->assertArrayHasKey( 'minimal-light', $data );
		$this->assertArrayHasKey( 'label', $data['minimal-light'] );
	}

	// Services / policy / me / claim ------------------------------------------------

	public function test_services_lists_library_with_flags() {
		$this->options['agc_settings']['services_hidden'] = [ 'ga4' ];
		$data  = $this->controller->get_services( $this->request( [], 'GET' ) )->get_data();
		$byId  = array_column( $data, null, 'id' );
		$this->assertArrayHasKey( 'ga4', $byId );
		$this->assertTrue( $byId['ga4']['hidden'] );
		$this->assertSame( 'analytics', $byId['ga4']['effective_category'] );
	}

	public function test_services_hides_necessary_override_from_non_agency() {
		$this->options['agc_settings']['services_necessary'] = [ 'ga4' => 'needed' ];
		$byId = array_column( $this->controller->get_services( $this->request( [], 'GET' ) )->get_data(), null, 'id' );
		$this->assertSame( 'necessary', $byId['ga4']['effective_category'] );
		$this->user = 2;
		$byId       = array_column( $this->controller->get_services( $this->request( [], 'GET' ) )->get_data(), null, 'id' );
		$this->assertSame( 'analytics', $byId['ga4']['effective_category'] );
	}

	public function test_policy_bump() {
		$this->assertSame( 2, $this->controller->bump_policy( $this->request() )->get_data()['policy_version'] );
		$this->assertSame( 2, Settings::get()['policy_version'] );
	}

	public function test_scan_route_registered_with_manage_permission() {
		AdminController::register_scan_route();
		$this->assertArrayHasKey( '/scan', $this->routes );
		$this->assertSame( 'POST', $this->routes['/scan'][0]['methods'] );
		$this->assertSame( [ AdminController::class, 'can_manage' ], $this->routes['/scan'][0]['permission_callback'] );
	}

	public function test_match_site_route_registered_with_manage_permission() {
		AdminController::register_match_site_route();
		$this->assertArrayHasKey( '/style/match-site', $this->routes );
		$this->assertSame( 'GET', $this->routes['/style/match-site'][0]['methods'] );
		$this->assertSame( [ AdminController::class, 'can_manage' ], $this->routes['/style/match-site'][0]['permission_callback'] );
	}

	public function test_match_site_returns_source_style_and_count() {
		Functions\when( 'wp_get_global_settings' )->justReturn( [ 'theme' => [ [ 'slug' => 'primary', 'name' => 'Primary', 'color' => '#336699' ] ] ] );
		Functions\when( 'wp_get_global_styles' )->justReturn( null );
		$data = $this->controller->match_site( $this->request( [], 'GET' ) )->get_data();
		$this->assertSame( 'theme.json', $data['source'] );
		$this->assertSame( '#336699', $data['style']['colors']['primary_bg'] );
		$this->assertSame( 1, $data['matched'] );
	}

	public function test_scan_returns_found_errors_and_service_metadata() {
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
		Functions\when( 'get_posts' )->justReturn( [] );
		Functions\when( 'wp_generate_password' )->justReturn( 'tok' );
		Functions\when( 'set_transient' )->justReturn( true );
		Functions\when( 'delete_transient' )->justReturn( true );
		Functions\when( 'add_query_arg' )->alias( static function ( $a, $u ) { return $u . '?' . http_build_query( $a ); } );
		Functions\when( 'wp_remote_get' )->justReturn( [ 'response' => [ 'code' => 200 ], 'body' => file_get_contents( dirname( __DIR__ ) . '/fixtures/ga4.html' ) ] );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
		Functions\when( 'wp_remote_retrieve_body' )->alias( static function ( $r ) { return $r['body']; } );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );

		$data = $this->controller->scan( $this->request() )->get_data();
		$this->assertSame( [], $data['errors'] );
		$this->assertArrayHasKey( 'ga4', $data['found'] );
		$this->assertSame( 'ga4', $data['services'][0]['id'] );
		$this->assertSame( [ 'id', 'name', 'category' ], array_keys( $data['services'][0] ) );
	}

	public function test_scan_hides_custom_rules_and_necessary_overrides_from_client_admin() {
		$this->options['agc_settings']['custom_rules']       = [ [ 'pattern' => 'secret-tracker.js', 'category' => 'marketing', 'name' => 'Secret rule' ] ];
		$this->options['agc_settings']['services_necessary'] = [ 'ga4' => true ];
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
		Functions\when( 'get_posts' )->justReturn( [] );
		Functions\when( 'wp_generate_password' )->justReturn( 'tok' );
		Functions\when( 'set_transient' )->justReturn( true );
		Functions\when( 'delete_transient' )->justReturn( true );
		Functions\when( 'add_query_arg' )->alias( static function ( $a, $u ) { return $u . '?' . http_build_query( (array) $a ); } );
		Functions\when( 'wp_remote_get' )->justReturn( [ 'body' => file_get_contents( dirname( __DIR__ ) . '/fixtures/ga4.html' ) . '<script src="https://x.test/secret-tracker.js"></script>' ] );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
		Functions\when( 'wp_remote_retrieve_body' )->alias( static function ( $r ) { return $r['body']; } );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );

		$this->user = 2; // Admin but not an agency user.
		$data       = $this->controller->scan( $this->request() )->get_data();
		$this->assertSame( [ 'ga4' ], array_keys( $data['found'] ) );
		$this->assertSame( [ 'ga4' ], array_column( $data['services'], 'id' ) );
		$this->assertSame( 'analytics', $data['services'][0]['category'], 'necessary override not revealed' );

		$this->user = 1; // Agency user sees everything.
		$data       = $this->controller->scan( $this->request() )->get_data();
		$this->assertContains( 'custom-0', array_column( $data['services'], 'id' ) );
		$this->assertSame( 'necessary', $data['services'][ array_search( 'ga4', array_column( $data['services'], 'id' ), true ) ]['category'] );
	}

	public function test_me() {
		Functions\when( 'get_users' )->justReturn( [ (object) [ 'ID' => 1, 'display_name' => 'Ann Agency', 'user_email' => 'ann@example.test' ], (object) [ 'ID' => 2, 'display_name' => 'Cal Client', 'user_email' => 'cal@example.test' ] ] );
		$data = $this->controller->me( $this->request( [], 'GET' ) )->get_data();
		$this->assertTrue( $data['agency'] );
		$this->assertSame( [ 'Cookiebot' ], $data['conflicts'] );
		$this->assertSame( [ [ 'id' => 1, 'name' => 'Ann Agency', 'email' => 'ann@example.test' ], [ 'id' => 2, 'name' => 'Cal Client', 'email' => 'cal@example.test' ] ], $data['users'] );
		$this->assertSame( [], $data['claims'] );
		$this->user = 2;
		$this->assertSame( [ 'agency' => false, 'agency_mode' => true, 'can_claim' => false, 'conflicts' => [ 'Cookiebot' ] ], $this->controller->me( $this->request( [], 'GET' ) )->get_data() );
	}

	public function test_me_lists_claims_with_names_for_agency_users() {
		Functions\when( 'get_users' )->justReturn( [] );
		Functions\when( 'get_userdata' )->alias( static function ( $id ) { return 2 === $id ? (object) [ 'display_name' => 'Cal Client' ] : false; } );
		$this->options['agc_agency_claims'] = [ [ 'user_id' => 2, 'time' => 1700000000 ], [ 'user_id' => 9, 'time' => 1700000100 ] ];
		$claims = $this->controller->me( $this->request( [], 'GET' ) )->get_data()['claims'];
		$this->assertSame( [ [ 'user_id' => 2, 'name' => 'Cal Client', 'time' => 1700000000 ], [ 'user_id' => 9, 'name' => 'User #9', 'time' => 1700000100 ] ], $claims );
	}

	public function test_cookie_policy_route_registered_with_manage_permission() {
		AdminController::register_cookie_policy_route();
		$this->assertArrayHasKey( '/pages/cookie-policy', $this->routes );
		$this->assertSame( 'POST', $this->routes['/pages/cookie-policy'][0]['methods'] );
		$this->assertSame( [ AdminController::class, 'can_manage' ], $this->routes['/pages/cookie-policy'][0]['permission_callback'] );
	}

	public function test_cookie_policy_page_created_as_draft_with_declaration_and_stored() {
		$captured = null;
		Functions\when( 'get_post' )->justReturn( null );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_insert_post' )->alias( static function ( $args ) use ( &$captured ) { $captured = $args; return 77; } );
		Functions\when( 'get_edit_post_link' )->alias( static function ( $id ) { return 'https://example.test/wp-admin/post.php?post=' . $id . '&action=edit'; } );
		$data = $this->controller->create_cookie_policy_page( $this->request() )->get_data();
		$this->assertSame( 'draft', $captured['post_status'] );
		$this->assertSame( 'page', $captured['post_type'] );
		$this->assertSame( 'Cookie Policy', $captured['post_title'] );
		$this->assertStringContainsString( '[agc_cookie_declaration]', $captured['post_content'] );
		$this->assertSame( [ 'id' => 77, 'edit_url' => 'https://example.test/wp-admin/post.php?post=77&action=edit' ], $data );
		$this->assertSame( 77, Settings::get()['cookie_policy_page_id'] );
	}

	public function test_cookie_policy_page_reuses_existing_page() {
		$this->options['agc_settings']['cookie_policy_page_id'] = 55;
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 55, 'post_type' => 'page', 'post_status' => 'publish' ] );
		Functions\when( 'get_edit_post_link' )->alias( static function ( $id ) { return 'edit-' . $id; } );
		Functions\expect( 'wp_insert_post' )->never();
		$this->assertSame( [ 'id' => 55, 'edit_url' => 'edit-55' ], $this->controller->create_cookie_policy_page( $this->request() )->get_data() );
	}

	public function test_cookie_policy_page_recreated_when_stored_page_is_trashed() {
		$this->options['agc_settings']['cookie_policy_page_id'] = 55;
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 55, 'post_type' => 'page', 'post_status' => 'trash' ] );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_insert_post' )->justReturn( 78 );
		Functions\when( 'get_edit_post_link' )->justReturn( 'e' );
		$this->assertSame( 78, $this->controller->create_cookie_policy_page( $this->request() )->get_data()['id'] );
	}

	public function test_cookie_policy_page_insert_failure_is_an_error() {
		Functions\when( 'get_post' )->justReturn( null );
		Functions\when( 'wp_insert_post' )->justReturn( 0 );
		Functions\when( 'is_wp_error' )->justReturn( false );
		$this->assertSame( 500, $this->status( $this->controller->create_cookie_policy_page( $this->request() ) ) );
	}

	public function test_claim_only_when_no_agency_admin_left() {
		$this->user = 2;
		$response   = $this->controller->claim( $this->request() );
		$this->assertInstanceOf( \WP_Error::class, $response );
		$this->assertSame( 403, $this->status( $response ) );
		$this->assertSame( [ 1 ], Settings::get()['agency_users'] );

		$this->admins = [ 2 ]; // User 1 is gone.
		Functions\when( 'get_users' )->justReturn( [] );
		Functions\when( 'get_userdata' )->justReturn( (object) [ 'display_name' => 'Cal Client' ] );
		$response     = $this->controller->claim( $this->request() );
		$this->assertSame( 200, $response->get_status() );
		$this->assertContains( 2, Settings::get()['agency_users'] );
		$this->assertTrue( $response->get_data()['agency'] );
		$this->assertCount( 1, $this->options['agc_agency_claims'] );
	}

	// Log -------------------------------------------------------------------------

	public function test_log_returns_rows_without_ip_hash() {
		$this->db->var_queue     = [ 1 ];
		$this->db->results_queue = [ [ [ 'id' => '5', 'consent_id' => 'c', 'created_at' => '2026-01-01 00:00:00', 'method' => 'custom', 'gpc' => '0', 'policy_version' => '1', 'choices' => '{"analytics":true}', 'path' => '/', 'ip_hash' => 'abc', 'ua_family' => 'Chrome / Linux' ] ] ];
		$data = $this->controller->get_log( $this->request( [ 'from' => '2026-01-01', 'page' => 1 ], 'GET' ) )->get_data();
		$this->assertSame( 1, $data['total'] );
		$this->assertArrayNotHasKey( 'ip_hash', $data['rows'][0] );
		$this->assertSame( [ 'analytics' => true ], $data['rows'][0]['choices'] );
	}

	public function test_log_rejects_bad_inputs() {
		foreach ( [ [ 'from' => '01/02/2026' ], [ 'to' => '2026-02-30' ], [ 'method' => 'hack' ], [ 'page' => 0 ], [ 'page' => 'x' ] ] as $params ) {
			$response = $this->controller->get_log( $this->request( $params, 'GET' ) );
			$this->assertInstanceOf( \WP_Error::class, $response, json_encode( $params ) );
			$this->assertSame( 400, $this->status( $response ) );
		}
		$this->assertSame( 400, $this->status( $this->controller->get_log_counts( $this->request( [ 'from' => 'nope' ], 'GET' ) ) ) );
		$this->assertSame( 400, $this->status( $this->controller->export_log( $this->request( [ 'method' => 'nope' ], 'GET' ) ) ) );
	}

	public function test_log_counts() {
		$this->db->results_queue = [ [ [ 'method' => 'custom', 'c' => '3' ] ] ];
		$data = $this->controller->get_log_counts( $this->request( [ 'from' => '2026-01-01', 'to' => '2026-01-31' ], 'GET' ) )->get_data();
		$this->assertSame( 3, $data['custom'] );
		$this->assertSame( 0, $data['gpc'] );
	}

	public function test_csv_export_has_header_row() {
		$this->db->results_queue = [ [ [ 'created_at' => '2026-01-01 10:00:00', 'consent_id' => 'abc', 'method' => 'custom', 'gpc' => '1', 'policy_version' => '2', 'choices' => '{"analytics":true}', 'path' => '/a', 'ua_family' => 'Chrome / Linux', 'ip_hash' => 'secret' ] ] ];
		$stream = fopen( 'php://memory', 'w+' );
		$this->controller->write_csv( $stream, [] );
		rewind( $stream );
		$lines = explode( "\n", trim( (string) stream_get_contents( $stream ) ) );
		$this->assertSame( 'created_at,consent_id,method,gpc,policy_version,choices,path,ua_family', $lines[0] );
		$this->assertCount( 2, $lines );
		$this->assertStringNotContainsString( 'secret', $lines[1] );
		$this->assertStringStartsWith( '"2026-01-01 10:00:00",abc,custom,1,2,', $lines[1] );
	}

	public function test_csv_export_neutralises_formula_injection() {
		$this->db->results_queue = [ [ [ 'created_at' => '2026-01-01', 'consent_id' => '=1+1', 'method' => '+x', 'gpc' => '0', 'policy_version' => '1', 'choices' => '-2', 'path' => '@SUM(A1)', 'ua_family' => "\tTab" ] ] ];
		$stream = fopen( 'php://memory', 'w+' );
		$this->controller->write_csv( $stream, [] );
		rewind( $stream );
		$rows = [];
		fgetcsv( $stream, 0, ',', '"', '' );
		$row = fgetcsv( $stream, 0, ',', '"', '' );
		$this->assertSame( "'=1+1", $row[1] );
		$this->assertSame( "'+x", $row[2] );
		$this->assertSame( "'-2", $row[5] );
		$this->assertSame( "'@SUM(A1)", $row[6] );
		$this->assertSame( "'\tTab", $row[7] );
		$this->assertSame( '0', $row[3] );
	}
}
