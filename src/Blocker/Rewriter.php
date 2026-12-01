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

	/** Script types that execute JavaScript (HTML spec "JavaScript MIME type" list, plus module). Anything else is data. */
	private const EXECUTABLE_TYPES = [
		'',
		'module',
		'application/ecmascript',
		'application/javascript',
		'application/x-ecmascript',
		'application/x-javascript',
		'text/ecmascript',
		'text/javascript',
		'text/javascript1.0',
		'text/javascript1.1',
		'text/javascript1.2',
		'text/javascript1.3',
		'text/javascript1.4',
		'text/javascript1.5',
		'text/jscript',
		'text/livescript',
		'text/x-ecmascript',
		'text/x-javascript',
		// Cache/performance plugins rename executable scripts to these types and move src to a data attribute.
		'rocketlazyloadscript',
		'litespeed/javascript',
	];

	/** Types lazy-loading plugins use, and the attributes they move src into (in priority order, after src). */
	private const LAZY_SCRIPT_TYPES = [ 'rocketlazyloadscript', 'litespeed/javascript' ];
	private const LAZY_SCRIPT_SRC_ATTRS = [ 'data-rocket-src', 'data-src' ];

	/** Link rel values that make the browser fetch the target before any consent. */
	private const FETCHING_RELS = [ 'preload', 'prefetch', 'modulepreload' ];

	/** Link rel values that only open a connection or look up DNS: still tell the tracker (or its resolver) who is visiting. */
	private const HINT_RELS = [ 'preconnect', 'dns-prefetch' ];

	/** Attributes a lazy-loader script copies into src later. */
	private const LAZY_IFRAME_ATTRS = [ 'data-src', 'data-lazy-src' ];

	/** Attribute list of a start tag: quotes only open a value right after "=", as in the HTML tokenizer. */
	private const ATTRS = '(?:[^>=]++|=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s>]*+))*+';

	/**
	 * Walks the document once, in order, consuming each construct as the browser would, so that
	 * comments, attribute values, textareas and script bodies are units and never mistaken for markup.
	 * A script or noscript left unclosed runs to the end of the document.
	 * Named groups: so/sb/sc script open/body/close, no/nb noscript open/body, lk link, rt raw-text element.
	 * Anything else matched (comments, other tags) is returned unchanged.
	 */
	private const BLOCK_PATTERN = '~<!--(?:-?>|(?:[^-]++|-(?!-!?>))*+(?:--!?>|\z))'
		. '|(?<so><script(?=[\s/>])' . self::ATTRS . '>)(?<sb>[^<]*+(?:<(?!/script(?=[\s/>]))[^<]*+)*+)(?<sc>(?:</script(?=[\s/>])[^>]*+>)?)'
		. '|(?<no><noscript(?=[\s/>])' . self::ATTRS . '>)(?<nb>[^<]*+(?:<(?!/noscript(?=[\s/>]))[^<]*+)*+)(?:</noscript(?=[\s/>])[^>]*+>)?'
		. '|(?<lk><link(?=[\s/>])' . self::ATTRS . '>)'
		. '|<(?<rt>textarea|title|style|xmp|noembed|noframes|iframe)(?=[\s/>])' . self::ATTRS . '>[^<]*+(?:<(?!/(?P=rt)(?=[\s/>]))[^<]*+)*+(?:</(?P=rt)(?=[\s/>])[^>]*+>)?'
		. '|<[a-z][^\s/>]*+' . self::ATTRS . '>~i';

	/** @var ServiceLibrary */
	private $library;

	/** Services Google Consent Mode "advanced" lets load straight away, in denied state. */
	private const ADVANCED_MODE_SERVICES = [ 'ga4', 'gtm', 'google-ads' ];

	/** @var string 'basic' or 'advanced'. In advanced mode the Google tags above are not blocked. */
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
			// PCRE gave up (e.g. a limit was hit): scripts stay as they were, but report it and still handle embeds.
			if ( function_exists( 'do_action' ) ) {
				do_action( 'agc_rewriter_error', preg_last_error() );
			}
			$result = $html;
		}

		return $this->rewrite_embeds( $result );
	}

	/**
	 * @param string[] $m Regex match; see BLOCK_PATTERN for the groups.
	 */
	private function rewrite_block( array $m ): string {
		if ( isset( $m['so'] ) && '' !== $m['so'] ) {
			$open = $this->block_script( $m['so'], $m['sb'] );
			return null === $open ? $m[0] : $open . $m['sb'] . ( $m['sc'] ?? '' );
		}
		if ( isset( $m['no'] ) && '' !== $m['no'] ) {
			return $this->noscript_loads_blockable( $m['nb'] ) ? '' : $m[0];
		}
		if ( isset( $m['lk'] ) && '' !== $m['lk'] ) {
			return $this->is_blockable_preload( $m['lk'] ) ? '' : $m[0];
		}
		return $m[0]; // Comment, raw-text element or other tag.
	}

	/** A preload/prefetch of a tracker file, or a preconnect/dns-prefetch to its host, reaches the tracker (or leaks a lookup) before consent. */
	private function is_blockable_preload( string $link_tag ): bool {
		$p = new \WP_HTML_Tag_Processor( $link_tag );
		if ( ! $p->next_tag( 'link' ) ) {
			return false;
		}
		$rel  = $p->get_attribute( 'rel' );
		$href = $p->get_attribute( 'href' );
		if ( ! is_string( $rel ) || ! is_string( $href ) || '' === trim( $href ) ) {
			return false;
		}
		$tokens = preg_split( '/\s+/', strtolower( trim( $rel ) ) );
		if ( array_intersect( $tokens, self::FETCHING_RELS ) && null !== $this->blocking_category( $this->library->match_url( $href ) ) ) {
			return true;
		}
		// Hints usually carry only a host, so they are matched on the host.
		return (bool) array_intersect( $tokens, self::HINT_RELS ) && null !== $this->blocking_category( $this->library->match_host( $href ) );
	}

	/**
	 * @return string|null The rewritten opening tag, or null to leave the script alone.
	 */
	private function block_script( string $open_tag, string $body ): ?string {
		// The processor treats a script without its closer as incomplete, so give it one and strip it after.
		$p = new \WP_HTML_Tag_Processor( $open_tag . '</script>' );
		if ( ! $p->next_tag( 'script' ) || null !== $p->get_attribute( 'data-agc-service' ) || null !== $p->get_attribute( 'data-agc-skip' ) ) {
			return null; // Already handled, or one of our own scripts (e.g. the Consent Mode default).
		}

		$type = $p->get_attribute( 'type' );
		if ( ! is_string( $type ) ) {
			$type = ''; // Absent, or a bare "type" attribute: both run as JavaScript.
		}
		if ( ! $this->is_executable_type( $type ) ) {
			return null;
		}

		$src        = $p->get_attribute( 'src' );
		$lazy_attrs = [];
		$is_lazy    = in_array( strtolower( trim( explode( ';', $type, 2 )[0] ) ), self::LAZY_SCRIPT_TYPES, true );
		if ( $is_lazy ) {
			foreach ( self::LAZY_SCRIPT_SRC_ATTRS as $attr ) {
				$value = $p->get_attribute( $attr );
				if ( is_string( $value ) ) {
					$lazy_attrs[] = $attr;
					if ( null === $src ) {
						$src = $value;
					}
				}
			}
		}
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

		if ( $is_lazy ) {
			// The lazy type is only the cache plugin's marker; restoring it would leave the script inert.
			// Restore as a classic script, keeping only a module hint.
			if ( 'module' === strtolower( trim( (string) $p->get_attribute( 'data-rocket-type' ) ) ) ) {
				$p->set_attribute( 'data-agc-type', 'module' );
			}
		} elseif ( null !== $p->get_attribute( 'type' ) ) {
			$p->set_attribute( 'data-agc-type', $type );
		}
		if ( is_string( $src ) ) {
			$p->set_attribute( 'data-agc-src', $src );
			$p->remove_attribute( 'src' );
			foreach ( $lazy_attrs as $attr ) {
				$p->remove_attribute( $attr );
			}
		}
		$p->set_attribute( 'type', 'text/plain' );
		$p->set_attribute( 'data-agc-service', $service->id );
		$p->set_attribute( 'data-agc-category', $category );

		return substr( $p->get_updated_html(), 0, -strlen( '</script>' ) );
	}

	/** Case-insensitive, ignoring MIME parameters such as ";charset=utf-8" (the spec compares the essence). */
	private function is_executable_type( string $type ): bool {
		$essence = strtolower( trim( explode( ';', $type, 2 )[0] ) );
		if ( 'module' === strtolower( trim( $type ) ) ) {
			return true;
		}
		return 'module' !== $essence && in_array( $essence, self::EXECUTABLE_TYPES, true );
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
			if ( null !== $p->get_attribute( 'data-agc-service' ) ) {
				continue;
			}

			// src first, then (iframes only) the attributes lazy-loaders copy into src later.
			$attrs   = 'IFRAME' === $tag ? array_merge( [ 'src' ], self::LAZY_IFRAME_ATTRS ) : [ 'src' ];
			$service = null;
			$url     = '';
			$matched = [];
			foreach ( $attrs as $attr ) {
				$value = $p->get_attribute( $attr );
				if ( ! is_string( $value ) || '' === trim( $value ) ) {
					continue;
				}
				$candidate = $this->library->match_url( $value );
				if ( null === $this->blocking_category( $candidate ) ) {
					continue;
				}
				$matched[] = $attr;
				if ( null === $service ) {
					$service = $candidate;
					$url     = $value;
				}
			}
			if ( null === $service ) {
				continue;
			}

			$p->set_attribute( 'data-agc-src', $url );
			foreach ( $matched as $attr ) {
				$p->remove_attribute( $attr );
			}
			$p->set_attribute( 'data-agc-service', $service->id );
			$p->set_attribute( 'data-agc-category', $this->library->effective_category( $service->id ) );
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
		if ( 'advanced' === $this->consent_mode && in_array( $service->id, self::ADVANCED_MODE_SERVICES, true ) ) {
			return null;
		}
		$category = $this->library->effective_category( $service->id );
		return 'necessary' === $category ? null : $category;
	}
}
