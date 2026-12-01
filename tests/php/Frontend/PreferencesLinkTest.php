<?php
namespace Augrafi\Consent\Tests\Frontend;

use Augrafi\Consent\Frontend\PreferencesLink;
use Augrafi\Consent\Tests\TestCase;

class PreferencesLinkTest extends TestCase {

	public function test_renders_link_with_default_text() {
		$this->assertSame( '<a href="#" class="agc-preferences-link" data-agc-open>Preferences</a>', PreferencesLink::render() );
	}

	public function test_custom_text_is_escaped() {
		$this->assertSame( '<a href="#" class="agc-preferences-link" data-agc-open>&lt;b&gt;Cookies&lt;/b&gt;</a>', PreferencesLink::render( '<b>Cookies</b>' ) );
	}
}
