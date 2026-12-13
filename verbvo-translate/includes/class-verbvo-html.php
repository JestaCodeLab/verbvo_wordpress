<?php
/**
 * Translates the text in a page of HTML without touching its markup.
 *
 * The page is cut into tags and text. Only the text between tags, and a few attributes (alt, title, placeholder,
 * aria-label, the description meta tags), go to the translator. Everything else is put back exactly as it was.
 * This class doesn't depend on WordPress, so it can be tested on its own.
 */

defined( 'ABSPATH' ) || defined( 'VERBVO_TESTS' ) || exit;

class Verbvo_Html {

	/** Elements whose contents are never translated. */
	const SKIP_TAGS = array( 'pre', 'code', 'kbd', 'samp', 'textarea', 'noscript', 'template', 'svg', 'math' );

	/** Elements with no closing tag. */
	const VOID_TAGS = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' );

	/** Attributes that hold text people read. */
	const TEXT_ATTRS = array( 'alt', 'title', 'placeholder', 'aria-label' );

	/** Longest single piece of text sent for translation. */
	const MAX_TEXT = 3000;

	/**
	 * @param string   $html      The page.
	 * @param callable $translate Takes a list of strings, returns a list of the same length (an original comes back as itself).
	 * @param array    $options   'rewrite_url' => callable( string $url ): string, applied to links, forms and the canonical tag.
	 */
	public static function translate( $html, $translate, $options = array() ) {
		$parts = preg_split(
			'/(<!--.*?-->|<script\b.*?<\/script>|<style\b.*?<\/style>|<![^>]*>|<\/?[a-zA-Z][^\s>\/]*(?:"[^"]*"|\'[^\']*\'|[^>"\'])*+>)/is',
			$html,
			-1,
			PREG_SPLIT_DELIM_CAPTURE
		);
		if ( ! is_array( $parts ) ) {
			return $html; // The page was too complicated to cut up. Leave it alone.
		}

		$rewrite  = isset( $options['rewrite_url'] ) ? $options['rewrite_url'] : null;
		$jobs     = array(); // [ part index, attribute name or null, original text ]
		$skipping = null;    // [ tag name, depth ] while inside an element that isn't translated.

		foreach ( $parts as $i => $part ) {
			$is_tag = ( $i % 2 ) === 1;

			if ( ! $is_tag ) {
				if ( $skipping ) {
					continue;
				}
				$text = self::decode( $part );
				if ( self::worth_translating( $text ) ) {
					$jobs[] = array( $i, null, trim( $text ) );
				}
				continue;
			}

			if ( ! preg_match( '/^<(\/?)([a-zA-Z][^\s>\/]*)/', $part, $m ) ) {
				continue; // A comment, doctype or script.
			}
			$closing = '' !== $m[1];
			$name    = strtolower( $m[2] );

			if ( $skipping ) {
				if ( $name === $skipping[0] ) {
					$skipping[1] += $closing ? -1 : 1;
					if ( $skipping[1] <= 0 ) {
						$skipping = null;
					}
				}
				continue;
			}
			if ( $closing ) {
				continue;
			}

			$attrs = self::attributes( $part );

			$opts_out = isset( $attrs['translate'] ) && 'no' === strtolower( $attrs['translate'] )
				|| ( isset( $attrs['class'] ) && preg_match( '/(^|\s)notranslate(\s|$)/', $attrs['class'] ) );
			if ( ( $opts_out || in_array( $name, self::SKIP_TAGS, true ) ) && ! in_array( $name, self::VOID_TAGS, true ) && '/>' !== substr( $part, -2 ) ) {
				$skipping = array( $name, 1 );
				continue;
			}

			foreach ( self::TEXT_ATTRS as $attr ) {
				if ( isset( $attrs[ $attr ] ) && self::worth_translating( $attrs[ $attr ] ) ) {
					$jobs[] = array( $i, $attr, trim( $attrs[ $attr ] ) );
				}
			}
			if ( 'input' === $name && isset( $attrs['value'], $attrs['type'] ) && in_array( strtolower( $attrs['type'] ), array( 'submit', 'button', 'reset' ), true ) && self::worth_translating( $attrs['value'] ) ) {
				$jobs[] = array( $i, 'value', trim( $attrs['value'] ) );
			}
			if ( 'meta' === $name && isset( $attrs['content'] ) ) {
				$key = strtolower( isset( $attrs['name'] ) ? $attrs['name'] : ( isset( $attrs['property'] ) ? $attrs['property'] : '' ) );
				if ( in_array( $key, array( 'description', 'og:title', 'og:description', 'twitter:title', 'twitter:description' ), true ) && self::worth_translating( $attrs['content'] ) ) {
					$jobs[] = array( $i, 'content', trim( $attrs['content'] ) );
				}
			}

			if ( $rewrite ) {
				$url_attr = null;
				if ( 'a' === $name || 'area' === $name ) {
					$url_attr = 'href';
				} elseif ( 'form' === $name ) {
					$url_attr = 'action';
				} elseif ( 'link' === $name && isset( $attrs['rel'] ) && 'canonical' === strtolower( $attrs['rel'] ) ) {
					$url_attr = 'href';
				} elseif ( 'meta' === $name && isset( $attrs['property'] ) && 'og:url' === strtolower( $attrs['property'] ) ) {
					$url_attr = 'content';
				}
				if ( $url_attr && isset( $attrs[ $url_attr ] ) ) {
					$new = call_user_func( $rewrite, $attrs[ $url_attr ] );
					if ( is_string( $new ) && $new !== $attrs[ $url_attr ] ) {
						$parts[ $i ] = self::set_attribute( $parts[ $i ], $url_attr, $new );
					}
				}
			}
		}

		if ( $jobs ) {
			$unique = array_values( array_unique( array_map( function ( $job ) {
				return $job[2];
			}, $jobs ) ) );
			$result = call_user_func( $translate, $unique );
			$map    = array();
			foreach ( $unique as $n => $original ) {
				$map[ $original ] = isset( $result[ $n ] ) && is_string( $result[ $n ] ) && '' !== trim( $result[ $n ] ) ? $result[ $n ] : $original;
			}

			foreach ( $jobs as $job ) {
				list( $i, $attr, $original ) = $job;
				$translated = $map[ $original ];
				if ( $translated === $original ) {
					continue;
				}
				if ( null === $attr ) {
					// Keep the spaces around the text as they were.
					preg_match( '/^(\s*)(.*?)(\s*)$/s', $parts[ $i ], $edge );
					$parts[ $i ] = $edge[1] . htmlspecialchars( $translated, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . $edge[3];
				} else {
					$parts[ $i ] = self::set_attribute( $parts[ $i ], $attr, $translated );
				}
			}
		}

		return implode( '', $parts );
	}

	private static function decode( $text ) {
		return html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/** Text with letters in it, and not so long it can't be one request. */
	private static function worth_translating( $text ) {
		$text = trim( self::decode( $text ) );
		return '' !== $text && strlen( $text ) <= self::MAX_TEXT && 1 === preg_match( '/\p{L}/u', $text );
	}

	/** The attributes of a tag, with entities decoded. */
	private static function attributes( $tag ) {
		$out = array();
		if ( preg_match_all( '/(?<![\w:-])([a-zA-Z_:][\w:.-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/', $tag, $found, PREG_SET_ORDER ) ) {
			foreach ( $found as $f ) {
				if ( isset( $f[4] ) && '' !== $f[4] ) {
					$value = $f[4];
				} elseif ( isset( $f[3] ) && '' !== $f[3] ) {
					$value = $f[3];
				} else {
					$value = $f[2];
				}
				$out[ strtolower( $f[1] ) ] = self::decode( $value );
			}
		}
		return $out;
	}

	/** Puts a new value into one attribute of a tag, escaped and double-quoted. */
	private static function set_attribute( $tag, $name, $value ) {
		$escaped = htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		$pattern = '/(?<![\w:-])(' . preg_quote( $name, '/' ) . ')\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+)/i';
		return preg_replace_callback( $pattern, function ( $m ) use ( $escaped ) {
			return $m[1] . '="' . $escaped . '"';
		}, $tag, 1 );
	}
}
