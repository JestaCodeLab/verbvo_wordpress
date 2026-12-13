<?php
// Run with: php tests/frontend-test.php   (WordPress is stubbed: this checks our logic, not WordPress.)
define( 'ABSPATH', __DIR__ . '/' );
define( 'VERBVO_VERSION', '0.1.0' );
define( 'VERBVO_URL', 'http://x/' );

$GLOBALS['opts'] = array(
	'home'            => 'https://ex.com',
	'verbvo_settings' => array( 'api_key' => 'vb_sk_abc', 'private_langs' => array( 'de' ), 'exclude' => "/checkout\n/my-account*", 'accent' => '#112233', 'switcher_position' => 'right' ),
	'verbvo_project'  => array( 'data' => array( 'sourceLang' => 'en', 'targetLangs' => array( 'fr', 'es', 'de' ), 'name' => 'Ex' ), 'at' => time() ),
);
function get_option( $k, $d = false ) { return isset( $GLOBALS['opts'][ $k ] ) ? $GLOBALS['opts'][ $k ] : $d; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_unslash( $v ) { return $v; }
function esc_attr( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_url( $s ) { return $s; }
function esc_attr__( $s ) { return $s; }
function add_action() {} function add_filter() {} function add_shortcode() {}
function sanitize_hex_color( $c ) { return $c; }
define( 'YEAR_IN_SECONDS', 31536000 );

require __DIR__ . '/../includes/class-verbvo-languages.php';
require __DIR__ . '/../includes/class-verbvo-settings.php';
require __DIR__ . '/../includes/class-verbvo-frontend.php';
require __DIR__ . '/../includes/class-verbvo-switcher.php';

$fails = 0;
function check( $name, $got, $want ) {
	global $fails;
	$ok = $got === $want;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $ok ? '' : "\n   got:  " . var_export( $got, true ) . "\n   want: " . var_export( $want, true ) ) . "\n";
	if ( ! $ok ) {
		$fails++;
	}
}
function request( $uri ) {
	Verbvo_Frontend::$lang = null;
	$_SERVER['REQUEST_URI'] = $uri;
	Verbvo_Frontend::detect();
}

check( 'public languages hide private ones', Verbvo_Settings::public_langs(), array( 'fr', 'es' ) );
check( 'connected', Verbvo_Settings::is_connected(), true );

request( '/fr/shop/shoes/?color=red' );
check( 'language found', Verbvo_Frontend::$lang, 'fr' );
check( 'prefix taken off for WordPress', $_SERVER['REQUEST_URI'], '/shop/shoes/?color=red' );
check( 'page path for the API', Verbvo_Frontend::page_path(), '/shop/shoes' );

request( '/fr' );
check( '/fr alone is the home page', array( Verbvo_Frontend::$lang, $_SERVER['REQUEST_URI'] ), array( 'fr', '/' ) );
request( '/fr/' );
check( '/fr/ is the home page', $_SERVER['REQUEST_URI'], '/' );
request( '/france/' );
check( '/france is not /fr', array( Verbvo_Frontend::$lang, $_SERVER['REQUEST_URI'] ), array( null, '/france/' ) );
request( '/de/shop/' );
check( 'a private language is not routed', Verbvo_Frontend::$lang, null );
request( '/xx/shop/' );
check( 'an unknown language is not routed', Verbvo_Frontend::$lang, null );
request( '/shop/' );
check( 'original language untouched', array( Verbvo_Frontend::$lang, Verbvo_Frontend::$path ), array( null, '/shop/' ) );

request( '/es/about/?a=1' );
check( 'switch to original drops the prefix', Verbvo_Frontend::url_for_lang( 'en' ), 'https://ex.com/about/?a=1' );
check( 'switch to French', Verbvo_Frontend::url_for_lang( 'fr' ), 'https://ex.com/fr/about/?a=1' );
check( 'hreflang urls have no query', Verbvo_Frontend::url_for_lang( 'fr', false ), 'https://ex.com/fr/about/' );

request( '/fr/' );
$p = array( 'Verbvo_Frontend', 'prefix_url' );
check( 'root-relative link', $p( '/about/' ), '/fr/about/' );
check( 'absolute link, kept query and hash', $p( 'https://ex.com/shop/?a=1#top' ), 'https://ex.com/fr/shop/?a=1#top' );
check( 'protocol-relative link', $p( '//ex.com/shop/' ), 'https://ex.com/fr/shop/' );
check( 'other site untouched', $p( 'https://other.com/shop/' ), 'https://other.com/shop/' );
check( 'relative link untouched', $p( 'shop/' ), 'shop/' );
check( 'anchor, mailto, tel untouched', array( $p( '#a' ), $p( 'mailto:a@b.c' ), $p( 'tel:123' ) ), array( '#a', 'mailto:a@b.c', 'tel:123' ) );
check( 'already prefixed untouched', $p( '/fr/about/' ), '/fr/about/' );
check( 'wp internals untouched', array( $p( '/wp-content/a.css' ), $p( '/wp-json/x' ), $p( '/wp-login.php' ), $p( '/feed/' ) ), array( '/wp-content/a.css', '/wp-json/x', '/wp-login.php', '/feed/' ) );
check( 'files untouched', array( $p( '/files/menu.pdf' ), $p( '/a/b.jpg' ) ), array( '/files/menu.pdf', '/a/b.jpg' ) );
check( '.html pages are prefixed', $p( '/old/page.html' ), '/fr/old/page.html' );
check( 'excluded pages untouched', array( $p( '/checkout/' ), $p( '/checkout/pay' ), $p( '/my-account-orders' ) ), array( '/checkout/', '/checkout/pay', '/my-account-orders' ) );
check( 'home link /', $p( '/' ), '/fr/' );
check( 'exclusions are not partial words', Verbvo_Frontend::is_excluded( '/checkouts' ), false );

// WordPress in a folder.
$GLOBALS['opts']['home'] = 'https://ex.com/blog';
request( '/blog/fr/post/' );
check( 'folder: language found', array( Verbvo_Frontend::$lang, $_SERVER['REQUEST_URI'] ), array( 'fr', '/blog/post/' ) );
check( 'folder: link', $p( '/blog/about/' ), '/blog/fr/about/' );
check( 'folder: outside WordPress untouched', $p( '/shop/' ), '/shop/' );
check( 'folder: switch', Verbvo_Frontend::url_for_lang( 'en' ), 'https://ex.com/blog/post/' );
check( 'folder: page path includes folder', Verbvo_Frontend::page_path(), '/blog/post' );
request( '/fr/post/' );
check( 'folder: prefix outside folder not routed', Verbvo_Frontend::$lang, null );
$GLOBALS['opts']['home'] = 'https://ex.com';

// Browser languages
$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'fr-CA,fr;q=0.9,en-US;q=0.8,en;q=0.7';
check( 'browser languages in order', Verbvo_Frontend::browser_languages(), array( 'fr', 'en' ) );
$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en;q=0.5, es;q=0.9, *;q=0.1';
check( 'browser languages by weight', Verbvo_Frontend::browser_languages(), array( 'es', 'en' ) );

// Batches
$many = array_map( function ( $i ) { return "s$i"; }, range( 1, 230 ) );
check( 'batches of 100', array_map( 'count', Verbvo_Frontend::batches( $many ) ), array( 100, 100, 30 ) );
check( 'batches by size', array_map( 'count', Verbvo_Frontend::batches( array( str_repeat( 'a', 15000 ), str_repeat( 'b', 15000 ) ) ) ), array( 1, 1 ) );

// Switcher
request( '/fr/shop/' );
$html = Verbvo_Switcher::render( 'dropdown' );
check( 'switcher has every public language, original first', preg_match_all( '/hreflang="(\w+)"/', $html, $m ) ? $m[1] : null, array( 'en', 'fr', 'es' ) );
check( 'switcher links to the same page', strpos( $html, 'href="https://ex.com/es/shop/"' ) !== false && strpos( $html, 'href="https://ex.com/shop/"' ) !== false, true );
check( 'switcher marks the current language', strpos( $html, 'lang="fr" hreflang="fr" data-verbvo-lang="fr" aria-current="true"' ) !== false, true );
check( 'switcher is not translated', strpos( $html, 'translate="no"' ) !== false, true );
check( 'private language not offered', strpos( $html, 'Deutsch' ) === false, true );
check( 'list style', strpos( Verbvo_Switcher::render( 'list' ), 'verbvo-list' ) !== false, true );
exit( $fails ? 1 : 0 );
