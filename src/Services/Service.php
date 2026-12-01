<?php
namespace Augrafi\Consent\Services;

defined( 'ABSPATH' ) || exit;

/**
 * A known tracker or embed. Treat the properties as read-only.
 */
class Service {

	/** @var string */
	public $id;
	/** @var string */
	public $name;
	/** @var string */
	public $category;
	/** @var string[] Case-insensitive substrings matched against script/iframe URLs. */
	public $src_patterns;
	/** @var string[] Case-insensitive substrings matched against inline code. */
	public $inline_patterns;
	/** @var string[] Cookie names the service is known to set. */
	public $cookies;
	/** @var string */
	public $policy_url;
	/** @var bool True when the service renders visible content (so a placeholder is shown). */
	public $embed;
	/** @var string */
	public $description;

	public function __construct( array $data ) {
		$this->id              = (string) ( $data['id'] ?? '' );
		$this->name            = (string) ( $data['name'] ?? '' );
		$this->category        = (string) ( $data['category'] ?? 'marketing' );
		$this->src_patterns    = self::strings( $data['src'] ?? [] );
		$this->inline_patterns = self::strings( $data['inline'] ?? [] );
		$this->cookies         = self::strings( $data['cookies'] ?? [] );
		$this->policy_url      = (string) ( $data['policy_url'] ?? '' );
		$this->embed           = (bool) ( $data['embed'] ?? false );
		$this->description     = (string) ( $data['description'] ?? '' );
	}

	/**
	 * @param mixed $value Raw list.
	 * @return string[]
	 */
	private static function strings( $value ): array {
		return is_array( $value ) ? array_values( array_filter( array_map( 'strval', $value ), 'strlen' ) ) : [];
	}
}
