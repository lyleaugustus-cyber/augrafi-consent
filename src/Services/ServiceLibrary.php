<?php
namespace Augrafi\Consent\Services;

use Augrafi\Consent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Known trackers and embeds (data/services.json) plus the site's custom rules.
 * Library order matters: the first service whose pattern matches wins.
 */
class ServiceLibrary {

	/** @var Service[] Keyed by id. */
	private $services = [];

	/** @var array<string,string> */
	private $necessary;

	/**
	 * @param array       $settings  Settings array (see Settings::get()).
	 * @param string|null $json_path Path to the services JSON; defaults to the bundled file.
	 */
	public function __construct( array $settings, ?string $json_path = null ) {
		if ( null === $json_path ) {
			$json_path = dirname( __DIR__, 2 ) . '/data/services.json';
		}
		$this->necessary = isset( $settings['services_necessary'] ) && is_array( $settings['services_necessary'] ) ? $settings['services_necessary'] : [];

		$raw  = is_readable( $json_path ) ? file_get_contents( $json_path ) : '';
		$data = '' !== $raw ? json_decode( $raw, true ) : null;
		if ( is_array( $data ) ) {
			foreach ( $data as $entry ) {
				if ( is_array( $entry ) && ! empty( $entry['id'] ) ) {
					$this->services[ $entry['id'] ] = new Service( $entry );
				}
			}
		}

		$rules = isset( $settings['custom_rules'] ) && is_array( $settings['custom_rules'] ) ? $settings['custom_rules'] : [];
		foreach ( array_values( $rules ) as $n => $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['pattern'] ) ) {
				continue;
			}
			$id                      = 'custom-' . $n;
			$this->services[ $id ] = new Service(
				[
					'id'          => $id,
					'name'        => ! empty( $rule['name'] ) ? $rule['name'] : $rule['pattern'],
					'category'    => isset( $rule['category'] ) && in_array( $rule['category'], Settings::CATEGORIES, true ) ? $rule['category'] : 'marketing',
					'src'         => [ $rule['pattern'] ],
					'inline'      => [ $rule['pattern'] ],
					'embed'       => false,
					'description' => '',
				]
			);
		}
	}

	/**
	 * @return Service[]
	 */
	public function all(): array {
		return array_values( $this->services );
	}

	public function get( string $id ): ?Service {
		return $this->services[ $id ] ?? null;
	}

	public function match_url( string $url ): ?Service {
		return $this->match( $url, 'src_patterns' );
	}

	public function match_inline( string $code ): ?Service {
		return $this->match( $code, 'inline_patterns' );
	}

	/**
	 * Category after the site owner's "treat as necessary" overrides.
	 * Unknown ids are treated as marketing, the most restrictive category.
	 */
	public function effective_category( string $id ): string {
		if ( isset( $this->necessary[ $id ] ) ) {
			return 'necessary';
		}
		$service = $this->get( $id );
		return $service ? $service->category : 'marketing';
	}

	private function match( string $haystack, string $property ): ?Service {
		if ( '' === $haystack ) {
			return null;
		}
		foreach ( $this->services as $service ) {
			foreach ( $service->$property as $pattern ) {
				if ( false !== stripos( $haystack, $pattern ) ) {
					return $service;
				}
			}
		}
		return null;
	}
}
