<?php
namespace Augrafi\Consent\Admin;

use Augrafi\Consent\Access\AgencyMode;
use Augrafi\Consent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The "Augrafi Consent" admin menu. Every screen is the same React root; `data-page` picks the screen.
 */
class Menu {

	const CAPABILITY = 'manage_options';
	const HANDLE     = 'agc-admin';

	/** @var string[] Hook suffixes of our pages, filled by register(). */
	private static $hooks = [];

	public static function init(): void {
		add_action( 'admin_menu', [ self::class, 'register' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'enqueue' ] );
	}

	/**
	 * Menu pages: slug => [ title, page ]. `page` is the value of `data-page` on the React root.
	 * Advanced is included when $with_agency is true; Agency when $with_agency_screen is true (defaults to $with_agency).
	 */
	public static function pages( bool $with_agency, ?bool $with_agency_screen = null ): array {
		$with_agency_screen = null === $with_agency_screen ? $with_agency : $with_agency_screen;
		$pages = [
			'agc'        => [ 'title' => __( 'Dashboard', 'augrafi-consent' ), 'page' => 'dashboard' ],
			'agc-wizard' => [ 'title' => __( 'Setup wizard', 'augrafi-consent' ), 'page' => 'wizard' ],
			'agc-style'  => [ 'title' => __( 'Style', 'augrafi-consent' ), 'page' => 'style' ],
			'agc-text'   => [ 'title' => __( 'Banner text', 'augrafi-consent' ), 'page' => 'text' ],
			'agc-log'    => [ 'title' => __( 'Consent log', 'augrafi-consent' ), 'page' => 'log' ],
		];
		if ( $with_agency ) {
			$pages['agc-advanced'] = [ 'title' => __( 'Advanced', 'augrafi-consent' ), 'page' => 'advanced' ];
		}
		// The Agency screen manages the agency itself, so only agency users get it, whatever Agency mode says.
		if ( $with_agency_screen ) {
			$pages['agc-agency'] = [ 'title' => __( 'Agency', 'augrafi-consent' ), 'page' => 'agency' ];
		}
		return $pages;
	}

	/** Advanced and Agency show for agency users, or for everyone while Agency mode is off. */
	public static function show_agency_pages(): bool {
		return AgencyMode::is_agency_user( (int) get_current_user_id() ) || ! Settings::get()['agency_mode'];
	}

	public static function register(): void {
		$pages = self::pages( self::show_agency_pages(), AgencyMode::is_agency_user( (int) get_current_user_id() ) );
		foreach ( $pages as $slug => $info ) {
			if ( 'agc' === $slug ) {
				add_menu_page( __( 'Augrafi Consent', 'augrafi-consent' ), __( 'Augrafi Consent', 'augrafi-consent' ), self::CAPABILITY, $slug, [ self::class, 'render' ], 'dashicons-shield', 80 );
			}
			$hook = add_submenu_page( 'agc', $info['title'] . ' - ' . __( 'Augrafi Consent', 'augrafi-consent' ), $info['title'], self::CAPABILITY, $slug, [ self::class, 'render' ] );
			if ( $hook ) {
				self::$hooks[ $hook ] = $info['page'];
			}
		}
	}

	public static function render(): void {
		$slug  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'agc'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which screen to show.
		$pages = self::pages( true );
		$page  = isset( $pages[ $slug ] ) ? $pages[ $slug ]['page'] : 'dashboard';
		echo '<div class="wrap"><div id="agc-admin" data-page="' . esc_attr( $page ) . '"></div></div>';
	}

	/** admin_enqueue_scripts callback: the app and its preview CSS, on our pages only. */
	public static function enqueue( string $hook ): void {
		if ( ! isset( self::$hooks[ $hook ] ) ) {
			return;
		}
		$base = AGC_URL . 'assets/build/';
		wp_enqueue_media();
		wp_enqueue_style( self::HANDLE, $base . 'admin.css', [], AGC_VERSION );
		wp_enqueue_script( self::HANDLE, $base . 'admin.js', [ 'wp-element', 'wp-api-fetch', 'wp-i18n' ], AGC_VERSION, true );
		wp_set_script_translations( self::HANDLE, 'augrafi-consent' );

		// wp-api-fetch already carries the REST nonce middleware on admin pages; only the page name, preview stylesheet and logo are passed here.
		$style = \Augrafi\Consent\Style\StyleSettings::get();
		$logo  = $style['logo_id'] ? wp_get_attachment_image_url( (int) $style['logo_id'], 'full' ) : '';
		$data  = [
			'page'           => self::$hooks[ $hook ],
			'frontendCssUrl' => $base . 'frontend.css?ver=' . AGC_VERSION,
			'logoUrl'        => $logo ? (string) $logo : '',
			'exportUrl'      => rest_url( 'agc/v1/log/export' ),
			'pageUrls'       => [
				'wizard' => admin_url( 'admin.php?page=agc-wizard' ),
				'style'  => admin_url( 'admin.php?page=agc-style' ),
				'log'    => admin_url( 'admin.php?page=agc-log' ),
			],
		];
		wp_add_inline_script( self::HANDLE, 'window.agcAdmin=' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
	}
}
