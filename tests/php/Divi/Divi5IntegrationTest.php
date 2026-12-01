<?php
namespace Augrafi\Consent\Tests\Divi;

use Augrafi\Consent\Divi\Divi5Integration;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;

class Divi5IntegrationTest extends TestCase {

	public function test_no_hook_registered_without_divi5() {
		Filters\expectApplied( 'agc_is_divi5' )->andReturn( false );
		Divi5Integration::init();
		$this->assertFalse( has_action( 'et_builder_ready', [ Divi5Integration::class, 'register_module' ] ) );
	}

	public function test_hook_registered_with_divi5() {
		Filters\expectApplied( 'agc_is_divi5' )->andReturn( true );
		Divi5Integration::init();
		$this->assertNotFalse( has_action( 'et_builder_ready', [ Divi5Integration::class, 'register_module' ] ) );
	}

	public function test_register_module_is_a_no_op_without_builder_classes() {
		Divi5Integration::register_module();
		$this->assertFalse( class_exists( '\Augrafi\Consent\Divi\PreferencesLinkModule', false ) );
	}
}
