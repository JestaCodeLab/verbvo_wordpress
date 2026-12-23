<?php
defined( 'ABSPATH' ) || exit;

/**
 * What visitors get: translated pages at /fr/, /es/ and so on.
 *
 * Detecting the language takes the prefix off the request before WordPress reads it, so WordPress finds the page as
 * usual. The finished page is then caught as it is sent, its text is translated, and its links are pointed at the same
 * language.
 */
class Verbvo_Frontend {

	/** The language of this request, or null when it is the original language. */
	public static $lang = null;

	/** The request as WordPress sees it: path and query, without the language. Includes the folder WordPress is in. */
	public static $path = '/';

	/** Whether this page's text may be sent to Verbvo. Private and one-off pages stay in the original language. */
	private static $translate_text = true;

	const COOKIE = 'verbvo_lang';

	public static function init() {
		// Headless sites can switch off the rewriting of WordPress's own pages. Only honoured while headless mode is available.
		if ( defined( 'VERBVO_HEADLESS' ) && VERBVO_HEADLESS && ! Verbvo_Settings::get( 'frontend' ) ) {
			return;
		}
		add_action( 'plugins_loaded', array( __CLASS__, 'detect' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'start' ), 0 );
		add_action( 'wp_head', array( __CLASS__, 'head' ), 1 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'keep_language_on_redirect' ) );
		add_filter( 'language_attributes', array( __CLASS__, 'language_attributes' ) );
	}

	// --- Reading the address ---------------------------------------------------------------------------------

	/** The folder WordPress lives in, such as "/blog", or "" at the root. */
	public static function base_path() {
		$path = wp_parse_url( get_option( 'home' ), PHP_URL_PATH );
		return rtrim( (string) $path, '/' );
	}

	/** Cuts the language off the front of the address, remembering which it was. */
	public static function detect() {
		if ( defined( 'WP_ADMIN' ) || defined( 'WP_CLI' ) || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$uri = wp_unslash( $_SERVER['REQUEST_URI'] );
		self::$path = $uri;

		$langs = Verbvo_Settings::public_langs();
		if ( ! $langs ) {
			return;
		}
		$base  = self::base_path();
		$path  = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$query = wp_parse_url( $uri, PHP_URL_QUERY );
		if ( '' !== $base && 0 !== strpos( $path, $base . '/' ) && $path !== $base ) {
			return;
		}
		$rest = substr( $path, strlen( $base ) );
		if ( ! preg_match( '#^/([a-z]{2})(/.*)?$#', $rest, $m ) || ! in_array( $m[1], $langs, true ) ) {
			return;
		}

		self::$lang = $m[1];
		// Extra slashes would make "/fr//example.com" look like a link to another site.
		$tail       = isset( $m[2] ) && '' !== $m[2] ? preg_replace( '#/{2,}#', '/', $m[2] ) : '/';
		$stripped   = $base . $tail;
		$full       = $stripped . ( $query ? '?' . $query : '' );

		self::$path             = $full;
		$_SERVER['REQUEST_URI'] = $full;
		if ( ! empty( $_SERVER['PATH_INFO'] ) ) {
			$info = preg_replace( '#^/' . $m[1] . '(?=/|$)#', '', $_SERVER['PATH_INFO'] );
			$_SERVER['PATH_INFO'] = '' === $info ? '/' : $info;
		}
	}

	/** The page's address on the site, with no language, folder or query, such as "/pricing". Sent to Verbvo to tie text to a page. */
	public static function page_path() {
		$path = (string) wp_parse_url( self::$path, PHP_URL_PATH );
		$path = '' === $path ? '/' : $path;
		return strlen( $path ) > 1 ? rtrim( $path, '/' ) : $path;
	}

	public static function is_excluded( $path ) {
		$lines = preg_split( '/\R/', (string) Verbvo_Settings::get( 'exclude' ) );
		$path  = '/' . trim( (string) $path, '/' );
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$wild = '*' === substr( $line, -1 );
			$line = '/' . trim( rtrim( $line, '*' ), '/' );
			if ( $path === $line || 0 === strpos( $path, $line . '/' ) || ( $wild && 0 === strpos( $path, $line ) ) ) {
				return true;
			}
		}
		return false;
	}

	// --- Building addresses ----------------------------------------------------------------------------------

	private static function origin() {
		$p = wp_parse_url( get_option( 'home' ) );
		return ( isset( $p['scheme'] ) ? $p['scheme'] : 'https' ) . '://' . ( isset( $p['host'] ) ? $p['host'] : '' ) . ( isset( $p['port'] ) ? ':' . $p['port'] : '' );
	}

	/** This page in another language: the same address with the language put in (or taken out, for the original). */
	public static function url_for_lang( $lang, $with_query = true ) {
		$base = self::base_path();
		$path = (string) wp_parse_url( self::$path, PHP_URL_PATH );
		$rest = '' !== $base && 0 === strpos( $path, $base ) ? substr( $path, strlen( $base ) ) : $path;
		$rest = '' === $rest ? '/' : $rest;
		$url  = self::origin() . $base . ( $lang === Verbvo_Settings::source_lang() ? '' : '/' . $lang ) . $rest;
		$q    = wp_parse_url( self::$path, PHP_URL_QUERY );
		return $url . ( $with_query && $q ? '?' . $q : '' );
	}

	/** Points a link on this site at the language of the page it's on. Other sites, files and WordPress's own addresses are left alone. */
	public static function prefix_url( $url, $lang = null ) {
		$lang = $lang ? $lang : self::$lang;
		$url  = trim( (string) $url );
		if ( ! $lang || '' === $url || preg_match( '/^(#|mailto:|tel:|javascript:|data:|sms:)/i', $url ) ) {
			return $url;
		}
		$home = wp_parse_url( get_option( 'home' ) );
		if ( 0 === strpos( $url, '//' ) ) {
			$url = ( isset( $home['scheme'] ) ? $home['scheme'] : 'https' ) . ':' . $url;
		}

		$host = '';
		if ( preg_match( '#^https?://#i', $url ) ) {
			$p = wp_parse_url( $url );
			if ( empty( $p['host'] ) || empty( $home['host'] ) || 0 !== strcasecmp( $p['host'], $home['host'] ) ) {
				return $url;
			}
			$host = $p['scheme'] . '://' . $p['host'] . ( isset( $p['port'] ) ? ':' . $p['port'] : '' );
		} elseif ( '/' === $url[0] ) {
			$p = wp_parse_url( $url );
		} else {
			return $url; // A relative address already follows the page it's on.
		}
		if ( ! is_array( $p ) ) {
			return $url;
		}

		$path = isset( $p['path'] ) ? $p['path'] : '/';
		$base = self::base_path();
		if ( '' !== $base ) {
			if ( 0 !== strpos( $path, $base . '/' ) && $path !== $base ) {
				return $url;
			}
			$path = substr( $path, strlen( $base ) );
			$path = '' === $path ? '/' : $path;
		}
		if ( preg_match( '#^/(wp-admin|wp-content|wp-includes|wp-json|wp-login\.php|wp-cron\.php|xmlrpc\.php|feed)(/|$)#', $path ) ) {
			return $url;
		}
		if ( preg_match( '#^/' . preg_quote( $lang, '#' ) . '(/|$)#', $path ) ) {
			return $url; // Already there.
		}
		if ( preg_match( '#\.([a-z0-9]{2,5})$#i', $path, $ext ) && ! in_array( strtolower( $ext[1] ), array( 'html', 'htm', 'php' ), true ) ) {
			return $url; // A file, such as an image or a PDF.
		}
		if ( self::is_excluded( $path ) ) {
			return $url;
		}

		return $host . $base . '/' . $lang . $path
			. ( isset( $p['query'] ) ? '?' . $p['query'] : '' )
			. ( isset( $p['fragment'] ) ? '#' . $p['fragment'] : '' );
	}

	// --- Serving the page ------------------------------------------------------------------------------------

	public static function start() {
		if ( is_feed() || is_robots() || is_trackback() || is_embed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET';
		if ( 'GET' !== $method || ! Verbvo_Settings::is_connected() ) {
			return;
		}

		if ( null === self::$lang ) {
			self::maybe_redirect_by_browser();
			return;
		}
		if ( self::is_excluded( self::page_path() ) ) {
			// A translated address for a page that stays in the original language.
			wp_safe_redirect( self::url_for_lang( Verbvo_Settings::source_lang() ), 301 );
			exit;
		}
		self::$translate_text = self::may_translate_text();
		ob_start( array( __CLASS__, 'translate_page' ) );
	}

	/**
	 * Pages whose text isn't sent to Verbvo. They still get translated links, so visitors stay in their language.
	 * - 404s and searches: anyone can make up an address or a search, and each would be a new request (and new words).
	 * - Previews, drafts, private and password-protected posts: not public.
	 * - WooCommerce cart, checkout and account pages: they hold people's names, addresses and orders.
	 * Use the verbvo_translate_request filter to change this.
	 */
	private static function may_translate_text() {
		$allow = true;
		if ( is_404() || is_search() || is_preview() || is_customize_preview() ) {
			$allow = false;
		} elseif ( is_singular() ) {
			$post  = get_queried_object();
			$allow = ! $post || ( 'publish' === get_post_status( $post ) && ! post_password_required( $post ) );
		}
		if ( $allow && function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
			$allow = false;
		}
		return (bool) apply_filters( 'verbvo_translate_request', $allow );
	}

	/** On a visitor's first visit, sends them to their browser's language if the site has it. */
	private static function maybe_redirect_by_browser() {
		if ( ! Verbvo_Settings::get( 'auto_redirect' ) || isset( $_COOKIE[ self::COOKIE ] ) || headers_sent() ) {
			return;
		}
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : '';
		if ( '' === $agent || preg_match( '/bot|crawl|spider|slurp|preview|facebookexternalhit|lighthouse/i', $agent ) || is_404() || self::is_excluded( self::page_path() ) ) {
			return;
		}
		$source = Verbvo_Settings::source_lang();
		$public = Verbvo_Settings::public_langs();
		$chosen = $source;
		foreach ( self::browser_languages() as $code ) {
			if ( $code === $source || in_array( $code, $public, true ) ) {
				$chosen = $code;
				break;
			}
		}
		setcookie( self::COOKIE, $chosen, array( 'expires' => time() + YEAR_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(), 'samesite' => 'Lax' ) );
		if ( $chosen !== $source ) {
			wp_safe_redirect( self::url_for_lang( $chosen ), 302 );
			exit;
		}
	}

	/** The visitor's languages, most wanted first, as two-letter codes. */
	public static function browser_languages() {
		$header = isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? $_SERVER['HTTP_ACCEPT_LANGUAGE'] : '';
		$found  = array();
		foreach ( explode( ',', $header ) as $i => $item ) {
			if ( preg_match( '/^\s*([a-zA-Z]{2,3})(?:-[a-zA-Z0-9-]+)?\s*(?:;\s*q=([0-9.]+))?\s*$/', $item, $m ) ) {
				$found[] = array( strtolower( $m[1] ), isset( $m[2] ) ? (float) $m[2] : 1.0, $i );
			}
		}
		usort( $found, function ( $a, $b ) {
			return $b[1] <=> $a[1] ?: $a[2] <=> $b[2];
		} );
		return array_values( array_unique( array_map( function ( $f ) {
			return $f[0];
		}, $found ) ) );
	}

	/** Called with the finished page. If anything goes wrong the visitor gets the page in the original language. */
	public static function translate_page( $html ) {
		if ( false === stripos( $html, '<html' ) ) {
			return $html;
		}
		try {
			return Verbvo_Html::translate(
				$html,
				array( __CLASS__, 'translate_strings' ),
				array( 'rewrite_url' => array( __CLASS__, 'prefix_url' ) )
			);
		} catch ( \Throwable $e ) {
			return $html;
		}
	}

	/**
	 * Translates a list of strings for this page. Translations that are live are kept for an hour so most page views
	 * don't call Verbvo; text still waiting for approval is asked for again every few minutes.
	 */
	public static function translate_strings( $strings ) {
		if ( ! self::$translate_text ) {
			return $strings;
		}
		list( $translated ) = self::translate_for( $strings, self::$lang, self::page_path() );
		return $translated;
	}

	/**
	 * The shared core: translates `$strings` into `$lang` for the page `$page` (a path, or null) and returns
	 * array( translations, pending ), where `pending` is true when something is still waiting for approval in Verbvo.
	 * Used by the page translator above and by the headless REST mode.
	 *
	 * Saved translations are asked for again as soon as something is changed in Verbvo. Until the new ones arrive the
	 * old ones are still used, so an edit never leaves a page part in the original language.
	 */
	public static function translate_for( $strings, $lang, $page ) {
		$stamp   = md5( $lang . '|' . $page . '|' . Verbvo_Settings::cache_version() );
		$changed_at = Verbvo_API::changed_at();
		$saved   = get_transient( 'vb_c_' . $stamp );
		$saved   = is_array( $saved ) ? $saved : array( 'v' => $changed_at, 'live' => array(), 'old' => array() );
		$wait    = get_transient( 'vb_w_' . $stamp );
		$live    = $saved['live'];
		$old     = $saved['old'];
		$wait    = is_array( $wait ) ? $wait : array();
		$outdated = $saved['v'] !== $changed_at;
		if ( $outdated ) {
			$old  = $live + $old;
			$live = array();
			$wait = array();
		}

		$missing = array_values( array_filter( $strings, function ( $s ) use ( $live, $wait ) {
			return ! isset( $live[ $s ] ) && ! isset( $wait[ $s ] );
		} ) );

		// A page can't ask for an unlimited amount of new text in one go, and the whole site can't call Verbvo more than
		// 60 times a minute. Together they stop anyone from running up the word count with made-up pages.
		$missing = array_slice( $missing, 0, 300 );

		$changed = $outdated;
		if ( $missing ) {
			$deadline = microtime( true ) + 10;
			foreach ( self::batches( $missing ) as $batch ) {
				$calls = (int) get_transient( 'vb_budget' );
				if ( microtime( true ) > $deadline || $calls >= 60 ) {
					break;
				}
				set_transient( 'vb_budget', $calls + 1, MINUTE_IN_SECONDS );
				$result = Verbvo_API::translate( $batch, $lang, $page );
				if ( ! $result ) {
					break;
				}
				list( $translations, $flags ) = $result;
				foreach ( $batch as $i => $original ) {
					$t = isset( $translations[ $i ] ) ? $translations[ $i ] : $original;
					$is_live = is_array( $flags ) ? ! empty( $flags[ $i ] ) : $t !== $original;
					if ( $is_live ) {
						$live[ $original ] = $t;
					} else {
						$wait[ $original ] = 1;
					}
					unset( $old[ $original ] ); // Verbvo has answered for this one.
					$changed = true;
				}
			}
		}
		if ( $changed ) {
			set_transient( 'vb_c_' . $stamp, array( 'v' => $changed_at, 'live' => $live, 'old' => $old ), HOUR_IN_SECONDS );
			set_transient( 'vb_w_' . $stamp, $wait, 5 * MINUTE_IN_SECONDS );
		}

		$pending = false;
		$out     = array_map( function ( $s ) use ( $live, $old, &$pending ) {
			if ( isset( $live[ $s ] ) ) {
				return $live[ $s ];
			}
			if ( isset( $old[ $s ] ) ) {
				return $old[ $s ];
			}
			$pending = true;
			return $s;
		}, $strings );
		return array( $out, $pending );
	}

	/** Splits strings into requests the API accepts: at most 100 strings and 20,000 characters. */
	public static function batches( $strings ) {
		$out   = array();
		$batch = array();
		$size  = 0;
		foreach ( $strings as $s ) {
			if ( count( $batch ) === 100 || ( $batch && $size + strlen( $s ) > 20000 ) ) {
				$out[] = $batch;
				$batch = array();
				$size  = 0;
			}
			$batch[] = $s;
			$size   += strlen( $s );
		}
		if ( $batch ) {
			$out[] = $batch;
		}
		return $out;
	}

	// --- Head tags -------------------------------------------------------------------------------------------

	/** Tells search engines about every language of this page. */
	public static function head() {
		if ( Verbvo_Settings::is_connected() ) {
			// Tells the Verbvo script tag, if it is also on this site, to stand down: a site connects one way.
			printf( "<meta name=\"verbvo-plugin\" content=\"%s\" />\n", esc_attr( VERBVO_VERSION ) );
		}
		if ( ! Verbvo_Settings::is_connected() || is_404() || is_search() || self::is_excluded( self::page_path() ) ) {
			return;
		}
		$source = Verbvo_Settings::source_lang();
		foreach ( array_merge( array( $source ), Verbvo_Settings::public_langs() ) as $code ) {
			printf( "<link rel=\"alternate\" hreflang=\"%s\" href=\"%s\" />\n", esc_attr( $code ), esc_url( self::url_for_lang( $code, false ) ) );
		}
		printf( "<link rel=\"alternate\" hreflang=\"x-default\" href=\"%s\" />\n", esc_url( self::url_for_lang( $source, false ) ) );
	}

	public static function language_attributes( $output ) {
		if ( ! self::$lang ) {
			return $output;
		}
		$output = preg_replace( '/\s*(lang|dir)="[^"]*"/', '', $output );
		return $output . ' lang="' . esc_attr( self::$lang ) . '"' . ( Verbvo_Languages::is_rtl( self::$lang ) ? ' dir="rtl"' : '' );
	}

	/** WordPress's own redirects (a missing slash, a changed slug) keep the visitor in their language. */
	public static function keep_language_on_redirect( $url ) {
		return $url && self::$lang ? self::prefix_url( $url ) : $url;
	}
}
