<?php
namespace Augrafi\Consent\Blocker;

use Augrafi\Consent\Services\Service;
use Augrafi\Consent\Services\ServiceLibrary;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrites front-end HTML so known trackers and embeds arrive paused until the
 * visitor consents. The front-end activator (Task 7) reads the data-agc-*
 * attributes added here to bring them back to life.
 *
 * Everything the rewriter does not change is returned byte-for-byte.
 */
class Rewriter {

	/** Script types that execute JavaScript. Anything else (JSON-LD, templates, import maps...) is data. */
	private const EXECUTABLE_TYPES = [
		'',
		'text/javascript',
		'module',
		'application/javascript',
		'application/x-javascript',
		'application/ecmascript',
		'text/ecmascript',
	];

	/**
	 * Walks the document once, in order, so comments and script bodies are consumed as units:
	 * a "<script>" inside a comment, or "<noscript>" inside a JS string, is never mistaken for markup.
	 * A script or noscript left unclosed runs to the end of the document, as a browser would parse it.
	 * Groups: 1-3 script open/body/close, 4-6 noscript open/body/close.
	 */
	private const BLOCK_PATTERN = '~<!--[^-]*+(?:-(?!->)[^-]*+)*+(?:-->|\z)'
		. '|(<script\b(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>)([^<]*+(?:<(?!/script\b)[^<]*+)*+)((?:</script\b[^>]*+>)?)'
		. '|(<noscript\b[^>]*+>)([^<]*+(?:<(?!/noscript\b)[^<]*+)*+)((?:</noscript\b[^>]*+>)?)~i';

	/** @var ServiceLibrary */
	private $library;

	/** @var string 'basic' or 'advanced'. Stored for the advanced-mode behaviour added later. */
	private $consent_mode;

	public function __construct( ServiceLibrary $library, string $consent_mode = 'basic' ) {
		$this->library      = $library;
		$this->consent_mode = $consent_mode;
	}

	public function rewrite( string $html ): string {
		if ( '' === $html ) {
			return $html;
		}

		$result = preg_replace_callback( self::BLOCK_PATTERN, [ $this, 'rewrite_block' ], $html );
		if ( null === $result ) {
			// PCRE gave up (e.g. a limit was hit); still handle iframes and images on the original.
			$result = $html;
		}

		return $this->rewrite_embeds( $result );
	}

	/**
	 * @param string[] $m Regex match; see BLOCK_PATTERN for the groups.
	 */
	private function rewrite_block( array $m ): string {
		if ( isset( $m[1] ) && '' !== $m[1] ) {
			$open = $this->block_script( $m[1], $m[2] );
			return null === $open ? $m[0] : $open . $m[2] . $m[3];
		}
		if ( isset( $m[4] ) && '' !== $m[4] ) {
			return $this->noscript_loads_blockable( $m[5] ) ? '' : $m[0];
		}
		return $m[0]; // Comment.
	}

	/**
	 * @return string|null The rewritten opening tag, or null to leave the script alone.
	 */
	private function block_script( string $open_tag, string $body ): ?string {
		// The processor treats a script without its closer as incomplete, so give it one and strip it after.
		$p = new \WP_HTML_Tag_Processor( $open_tag . '</script>' );
		if ( ! $p->next_tag( 'script' ) || null !== $p->get_attribute( 'data-agc-service' ) ) {
			return null;
		}

		$type = $p->get_attribute( 'type' );
		if ( ! is_string( $type ) ) {
			$type = ''; // Absent, or a bare "type" attribute: both run as JavaScript.
		}
		if ( ! in_array( strtolower( trim( $type ) ), self::EXECUTABLE_TYPES, true ) ) {
			return null;
		}

		$src = $p->get_attribute( 'src' );
		if ( null === $src ) {
			$service = $this->library->match_inline( $body );
		} elseif ( is_string( $src ) && '' !== trim( $src ) ) {
			$service = $this->library->match_url( $src );
		} else {
			return null; // Empty src: the browser runs nothing.
		}

		$category = $this->blocking_category( $service );
		if ( null === $category ) {
			return null;
		}

		if ( null !== $p->get_attribute( 'type' ) ) {
			$p->set_attribute( 'data-agc-type', $type );
		}
		if ( is_string( $src ) ) {
			$p->set_attribute( 'data-agc-src', $src );
			$p->remove_attribute( 'src' );
		}
		$p->set_attribute( 'type', 'text/plain' );
		$p->set_attribute( 'data-agc-service', $service->id );
		$p->set_attribute( 'data-agc-category', $category );

		return substr( $p->get_updated_html(), 0, -strlen( '</script>' ) );
	}

	/**
	 * A noscript fallback for a blocked tracker (GTM iframe, Meta pixel image) would load
	 * for visitors without JavaScript, who cannot consent. Look at what it would fetch.
	 */
	private function noscript_loads_blockable( string $inner_html ): bool {
		$p = new \WP_HTML_Tag_Processor( $inner_html );
		while ( $p->next_tag() ) {
			$src = $p->get_attribute( 'src' );
			if ( is_string( $src ) && '' !== trim( $src ) && null !== $this->blocking_category( $this->library->match_url( $src ) ) ) {
				return true;
			}
		}
		return false;
	}

	private function rewrite_embeds( string $html ): string {
		$p = new \WP_HTML_Tag_Processor( $html );
		while ( $p->next_tag() ) {
			$tag = $p->get_tag();
			if ( 'IFRAME' !== $tag && 'IMG' !== $tag ) {
				continue;
			}
			$src = $p->get_attribute( 'src' );
			if ( ! is_string( $src ) || '' === trim( $src ) || null !== $p->get_attribute( 'data-agc-service' ) ) {
				continue;
			}
			$service  = $this->library->match_url( $src );
			$category = $this->blocking_category( $service );
			if ( null === $category ) {
				continue;
			}

			$p->set_attribute( 'data-agc-src', $src );
			$p->remove_attribute( 'src' );
			$p->set_attribute( 'data-agc-service', $service->id );
			$p->set_attribute( 'data-agc-category', $category );
			if ( 'IFRAME' === $tag ) {
				$p->add_class( 'agc-blocked' );
			}
		}
		return $p->get_updated_html();
	}

	/**
	 * @return string|null The category to block under, or null when nothing should be blocked.
	 */
	private function blocking_category( ?Service $service ): ?string {
		if ( null === $service ) {
			return null;
		}
		$category = $this->library->effective_category( $service->id );
		return 'necessary' === $category ? null : $category;
	}
}
