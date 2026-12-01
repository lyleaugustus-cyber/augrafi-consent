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
}
