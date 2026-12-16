<?php
/**
 * Headless mode: serves translated content through WordPress's data feed (REST), for sites whose pages are drawn by something
 * else (a Next.js shop, an app) and only read their content from WordPress.
 *
 * Nothing here runs unless BOTH are true: VERBVO_HEADLESS is defined as true in wp-config.php, and "Headless mode" is ticked in
 * Verbvo > Headless. Even then it only acts on a request that asks for a language with ?vbv_lang=fr (or the X-Verbvo-Lang
 * header), is a public GET, is not an editor request (context=edit), and is on an allowed route. Everything else is left alone.
 */

defined( 'ABSPATH' ) || defined( 'VERBVO_TESTS' ) || exit;

class Verbvo_Headless {

	const PARAM  = 'vbv_lang';
	const HEADER = 'x-verbvo-lang';

	/** Last result of a translation, for tests and the response headers: 'live' | 'pending'. */
	public static $last_status = 'live';

	public static function init() {
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'filter_response' ), 20, 3 );
		add_action( 'save_post', array( __CLASS__, 'on_save' ), 30, 3 );
	}

	/** Both switches. */
	public static function enabled() {
		return defined( 'VERBVO_HEADLESS' ) && VERBVO_HEADLESS && (bool) Verbvo_Settings::get( 'headless' ) && Verbvo_Settings::is_connected();
	}

	// --- What is translated ---------------------------------------------------------------------------------

	/**
	 * Routes that may be translated, one per line in the settings (a route that starts with one of them is allowed).
	 * Customer, order, cart and account routes are refused whatever the list says.
	 */
	public static function allowed_routes() {
		$lines = preg_split( '/\R/', (string) Verbvo_Settings::get( 'headless_routes' ) );
		$lines = array_values( array_filter( array_map( function ( $l ) {
			$l = trim( $l );
			return '' === $l ? '' : '/' . ltrim( $l, '/' );
		}, $lines ) ) );
		return $lines;
	}

	const NEVER = array( '/wc/v3', '/wc/store/v1/cart', '/wc/store/v1/checkout', '/wc/store/v1/order', '/wp/v2/users', '/wp/v2/comments', '/jwt-auth', '/woodin/v1/login', '/woodin/v1/session' );

	public static function route_allowed( $route ) {
		foreach ( self::NEVER as $never ) {
			if ( 0 === strpos( $route, $never ) ) {
				return false;
			}
		}
		foreach ( self::allowed_routes() as $prefix ) {
			if ( 0 === strpos( $route, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Which fields to translate, per route prefix. A path walks into the response ("title.rendered", "categories.*.name");
	 * `*` means every item of a list. The type is 'html' (keeps markup) or 'text'. Other plugins add their own routes with the
	 * `verbvo_headless_fields` filter.
	 */
	public static function field_map() {
		$map = array(
			'/wp/v2/posts'          => array( 'title.rendered' => 'text', 'excerpt.rendered' => 'html', 'content.rendered' => 'html' ),
			'/wp/v2/pages'          => array( 'title.rendered' => 'text', 'excerpt.rendered' => 'html', 'content.rendered' => 'html' ),
			'/wp/v2/categories'     => array( 'name' => 'text', 'description' => 'text' ),
			'/wp/v2/tags'           => array( 'name' => 'text' ),
			'/wc/store/v1/products' => array( 'name' => 'text', 'short_description' => 'html', 'description' => 'html', 'categories.*.name' => 'text' ),
		);
		return apply_filters( 'verbvo_headless_fields', $map );
	}

	/** The fields for a route: the longest matching prefix wins. */
	public static function fields_for( $route ) {
		$best = null;
		foreach ( self::field_map() as $prefix => $fields ) {
			if ( 0 === strpos( $route, $prefix ) && ( null === $best || strlen( $prefix ) > strlen( $best[0] ) ) ) {
				$best = array( $prefix, $fields );
			}
		}
		return $best ? $best[1] : array();
	}

	/** Where an item lives on the front end, so Verbvo's dashboard groups its text by page. One "route => /path/{slug}" per line. */
	public static function page_for( $route, $item ) {
		if ( ! is_array( $item ) || empty( $item['slug'] ) || ! is_string( $item['slug'] ) ) {
			return null;
		}
		foreach ( preg_split( '/\R/', (string) Verbvo_Settings::get( 'headless_paths' ) ) as $line ) {
			$parts = array_map( 'trim', explode( '=>', $line, 2 ) );
			if ( 2 === count( $parts ) && '' !== $parts[0] && 0 === strpos( $route, '/' . ltrim( $parts[0], '/' ) ) ) {
				$path = str_replace( '{slug}', rawurlencode( $item['slug'] ), $parts[1] );
				return '/' === substr( $path, 0, 1 ) ? $path : null;
			}
		}
		return null;
	}

	/** The front-end path of a post (from "Where items live"), or null. Used to report pages to Verbvo with their real address. */
	public static function front_path( $post ) {
		$routes = array( 'post' => '/wp/v2/posts', 'page' => '/wp/v2/pages', 'product' => '/wc/store/v1/products' );
		if ( ! $post || ! isset( $routes[ $post->post_type ] ) ) {
			return null;
		}
		return self::page_for( $routes[ $post->post_type ], array( 'slug' => $post->post_name ) );
	}

	// --- Reading the request --------------------------------------------------------------------------------

	/** The language asked for, if it is one of the project's public languages (and not the original). */
	public static function requested_lang( $request ) {
		$raw = $request->get_param( self::PARAM );
		if ( ! is_string( $raw ) || '' === $raw ) {
			$raw = $request->get_header( self::HEADER );
		}
		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}
		$lang = strtolower( trim( $raw ) );
		if ( $lang === Verbvo_Settings::source_lang() || ! in_array( $lang, Verbvo_Settings::public_langs(), true ) ) {
			return null;
		}
		return $lang;
	}

	// --- The response ---------------------------------------------------------------------------------------

	public static function filter_response( $result, $server, $request ) {
		// Cheapest checks first: every REST request on the site passes through here.
		if ( ! $request instanceof WP_REST_Request || 'GET' !== $request->get_method() ) {
			return $result;
		}
		if ( null === $request->get_param( self::PARAM ) && null === $request->get_header( self::HEADER ) ) {
			return $result;
		}
		if ( ! self::enabled() || 'edit' === $request->get_param( 'context' ) || ! $result instanceof WP_REST_Response || 200 !== $result->get_status() ) {
			return $result;
		}
		$route = $request->get_route();
		if ( ! self::route_allowed( $route ) ) {
			return $result;
		}
		$lang = self::requested_lang( $request );
		if ( ! $lang ) {
			return $result;
		}
		$fields = self::fields_for( $route );
		if ( ! $fields ) {
			return $result;
		}

		try {
			list( $data, $pending ) = self::translate_data( $result->get_data(), $fields, $lang, $route );
		} catch ( \Throwable $e ) {
			return $result; // Anything wrong: the original text, never an error.
		}
		$result->set_data( $data );
		$result->header( 'X-Verbvo-Lang', $lang );
		$result->header( 'X-Verbvo-Status', $pending ? 'pending' : 'live' );
		$result->header( 'Vary', 'X-Verbvo-Lang' );
		self::$last_status = $pending ? 'pending' : 'live';
		return $result;
	}

	/** True for a list ([a, b, c]) as opposed to one object. */
	private static function is_list( $data ) {
		return is_array( $data ) && ( array() === $data || array_keys( $data ) === range( 0, count( $data ) - 1 ) );
	}

	/** Translates a whole response (one item, or a list of them). Returns array( data, pending ). */
	public static function translate_data( $data, $fields, $lang, $route ) {
		$pending = false;
		if ( self::is_list( $data ) ) {
			foreach ( $data as $i => $item ) {
				if ( is_array( $item ) ) {
					list( $data[ $i ], $p ) = self::translate_item( $item, $fields, $lang, self::page_for( $route, $item ) );
					$pending                = $pending || $p;
				}
			}
			return array( $data, $pending );
		}
		return self::translate_item( $data, $fields, $lang, self::page_for( $route, $data ) );
	}

	/** One item: collect its text, translate it in one batch, put it back. */
	public static function translate_item( $item, $fields, $lang, $page ) {
		// Pass 1: find every piece of text, without changing anything.
		$strings = array();
		$collect = function ( $texts ) use ( &$strings ) {
			foreach ( $texts as $t ) {
				$strings[ $t ] = true;
			}
			return $texts;
		};
		self::walk( $item, $fields, function ( $value, $type ) use ( $collect ) {
			Verbvo_Html::translate( $value, $collect );
			return $value;
		} );
		if ( ! $strings ) {
			return array( $item, false );
		}
		list( $translated, $pending ) = Verbvo_Frontend::translate_for( array_keys( $strings ), $lang, $page );
		$lookup = array_combine( array_keys( $strings ), $translated );

		// Pass 2: the same walk, now with the translations.
		$item = self::walk( $item, $fields, function ( $value, $type ) use ( $lookup ) {
			return Verbvo_Html::translate( $value, function ( $texts ) use ( $lookup ) {
				return array_map( function ( $t ) use ( $lookup ) {
					return isset( $lookup[ $t ] ) ? $lookup[ $t ] : $t;
				}, $texts );
			} );
		} );
		return array( $item, $pending );
	}

	/** Applies `$fn( value, type )` to every string the field paths point at, returning the changed item. */
	public static function walk( $item, $fields, $fn ) {
		foreach ( $fields as $path => $type ) {
			$item = self::walk_path( $item, explode( '.', $path ), $type, $fn );
		}
		return $item;
	}

	private static function walk_path( $node, $segments, $type, $fn ) {
		if ( ! $segments ) {
			return is_string( $node ) && '' !== trim( $node ) ? $fn( $node, $type ) : $node;
		}
		if ( ! is_array( $node ) ) {
			return $node;
		}
		$head = array_shift( $segments );
		if ( '*' === $head ) {
			foreach ( $node as $k => $child ) {
				$node[ $k ] = self::walk_path( $child, $segments, $type, $fn );
			}
		} elseif ( array_key_exists( $head, $node ) ) {
			$node[ $head ] = self::walk_path( $node[ $head ], $segments, $type, $fn );
		}
		return $node;
	}

	// --- Telling the front end something changed ------------------------------------------------------------

	/** After a post is saved, calls the front end's refresh address so it doesn't keep showing old text. */
	public static function on_save( $post_id, $post, $update ) {
		if ( ! self::enabled() || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'publish' !== $post->post_status ) {
			return;
		}
		$url    = (string) Verbvo_Settings::get( 'revalidate_url' );
		$secret = (string) Verbvo_Settings::get( 'revalidate_secret' );
		if ( '' === $url || 0 !== strpos( $url, 'https://' ) ) {
			return;
		}
		$types = array( 'post' => 'posts', 'page' => 'pages', 'product' => 'products' );
		$tags  = array( isset( $types[ $post->post_type ] ) ? $types[ $post->post_type ] : $post->post_type );
		$tags[] = $tags[0] . ':' . $post->post_name;
		wp_remote_post( $url, array(
			'timeout'     => 3,
			'blocking'    => false,
			'redirection' => 0,
			'headers'     => array( 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $secret ),
			'body'        => wp_json_encode( array( 'tags' => $tags, 'source' => 'verbvo' ) ),
		) );
	}
}

/**
 * For other plugins and themes: translate one plain string into a project language. Returns the original when the language
 * isn't available, headless mode is off, or the translation isn't approved yet.
 *
 *   $fr = apply_filters( 'verbvo_translate_string', 'Your order has shipped', 'fr' );
 */
function verbvo_translate_string( $text, $lang ) {
	$lang = strtolower( (string) $lang );
	if ( ! is_string( $text ) || '' === trim( $text ) || $lang === Verbvo_Settings::source_lang() || ! in_array( $lang, Verbvo_Settings::public_langs(), true ) ) {
		return $text;
	}
	if ( ! Verbvo_Headless::enabled() ) {
		return $text;
	}
	list( $out ) = Verbvo_Frontend::translate_for( array( $text ), $lang, null );
	return isset( $out[0] ) ? $out[0] : $text;
}
add_filter( 'verbvo_translate_string', 'verbvo_translate_string', 10, 2 );
