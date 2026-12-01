<?php
namespace Augrafi\Consent\Divi;

use Augrafi\Consent\Frontend\PreferencesLink;

defined( 'ABSPATH' ) || exit;

/**
 * Thin server-rendered Divi module; loaded only after ET_Builder_Module is known to exist.
 *
 * TODO-verify against Divi 5 on a real site.
 */
class PreferencesLinkModule extends \ET_Builder_Module {

	public $slug       = 'agc_preferences_link';
	public $vb_support = 'off';

	public function init() {
		$this->name = __( 'Cookie Preferences Link', 'augrafi-consent' );
	}

	public function get_fields() {
		return [
			'text'      => [
				'label'       => __( 'Link text', 'augrafi-consent' ),
				'type'        => 'text',
				'option_category' => 'basic_option',
				'toggle_slug' => 'main_content',
			],
			'alignment' => [
				'label'       => __( 'Alignment', 'augrafi-consent' ),
				'type'        => 'text_align',
				'options'     => function_exists( 'et_builder_get_text_orientation_options' ) ? et_builder_get_text_orientation_options( [ 'justified' ] ) : [ 'left' => 'Left', 'center' => 'Center', 'right' => 'Right' ],
				'option_category' => 'layout',
				'tab_slug'    => 'advanced',
				'toggle_slug' => 'alignment',
			],
		];
	}

	public function get_advanced_fields_config() {
		return [ 'fonts' => [ 'link' => [ 'label' => __( 'Link', 'augrafi-consent' ), 'css' => [ 'main' => '%%order_class%% a' ] ] ] ];
	}

	public function render( $attrs, $content = null, $render_slug = '' ) {
		$align = isset( $this->props['alignment'] ) && in_array( $this->props['alignment'], [ 'left', 'center', 'right' ], true ) ? $this->props['alignment'] : 'left';
		return '<div class="agc-preferences-link-wrap" style="text-align:' . esc_attr( $align ) . '">' . PreferencesLink::render( (string) ( $this->props['text'] ?? '' ) ) . '</div>';
	}
}
