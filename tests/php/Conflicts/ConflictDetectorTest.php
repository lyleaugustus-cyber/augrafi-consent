<?php
namespace Augrafi\Consent\Tests\Conflicts;

use Augrafi\Consent\Conflicts\ConflictDetector;
use Augrafi\Consent\Tests\TestCase;
use Brain\Monkey\Functions;

class ConflictDetectorTest extends TestCase {

	public function test_conflict_detects_complianz() {
		Functions\when( 'is_plugin_active' )->alias(
			static function ( $file ) {
				return 'complianz-gdpr/complianz-gpdr.php' === $file;
			}
		);
		$this->assertSame( [ 'Complianz' ], ConflictDetector::active() );
	}

	public function test_conflict_empty_when_none() {
		Functions\when( 'is_plugin_active' )->justReturn( false );
		$this->assertSame( [], ConflictDetector::active() );
	}

	public function test_each_name_listed_once_when_free_and_pro_both_active() {
		Functions\when( 'is_plugin_active' )->justReturn( true );
		$names = ConflictDetector::active();
		$this->assertSame( array_unique( $names ), $names );
		$this->assertContains( 'CookieYes', $names );
		$this->assertContains( 'Cookie Notice', $names );
	}
}
