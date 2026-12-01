<?php
namespace Augrafi\Consent\Tests\Divi;

use Augrafi\Consent\Divi\Divi5Integration;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;

class Divi5IntegrationTest extends TestCase {

	public function test_init_adds_hook_without_checking_divi() {
		Divi5Integration::init();
		$this->assertNotFalse( has_action( 'et_builder_ready', [ Divi5Integration::class, 'register_module' ] ) );
	}

	public function test_register_module_is_a_no_op_when_not_divi5() {
		Filters\expectApplied( 'agc_is_divi5' )->andReturn( false );
		Divi5Integration::register_module();
		$this->assertFalse( class_exists( '\\Augrafi\\Consent\\Divi\\PreferencesLinkModule', false ) );
	}

	public function test_register_module_is_a_no_op_without_builder_classes() {
		Divi5Integration::register_module();
		$this->assertFalse( class_exists( '\Augrafi\Consent\Divi\PreferencesLinkModule', false ) );
	}

	/**
	 * Verified against Divi 5.19.1: a module registers a shortcode of its slug, so the slug must not be the plugin's own shortcode tag.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_module_slug_does_not_replace_the_plugin_shortcode() {
		eval( 'class ET_Builder_Module { public $props = []; public function __construct() { $this->init(); } public function init() {} }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- a stand-in for Divi's base class.
		require_once dirname( __DIR__, 3 ) . '/src/Divi/PreferencesLinkModule.php';
		$module = new \Augrafi\Consent\Divi\PreferencesLinkModule();
		$this->assertSame( 'agc_preferences_link_module', $module->slug );
		$this->assertNotSame( 'agc_preferences_link', $module->slug );
	}
}
