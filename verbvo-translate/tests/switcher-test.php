<?php
// Run with: php tests/switcher-test.php   (WordPress is stubbed: this checks our logic, not WordPress.)
define( 'ABSPATH', __DIR__ . '/' );
define( 'VERBVO_VERSION', '0.1.0' );
define( 'VERBVO_URL', 'http://x/' );
function __( $s ) { return $s; }

$GLOBALS['opts'] = array(
	'home'            => 'https://ex.com',
	'verbvo_settings' => array( 'api_key' => 'vb_sk_abc', 'private_langs' => array( 'de' ), 'exclude' => "/checkout\n/my-account*", 'accent' => '#112233', 'switcher_position' => 'right', 'switcher_label' => 'long', 'switcher_flag' => 'left' ),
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
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
$GLOBALS['transients'] = array();
function get_transient( $k ) { return isset( $GLOBALS['transients'][ $k ] ) ? $GLOBALS['transients'][ $k ] : false; }
function set_transient( $k, $v ) { $GLOBALS['transients'][ $k ] = $v; return true; }
$GLOBALS['conditions'] = array();
foreach ( array( 'is_404', 'is_search', 'is_preview', 'is_customize_preview', 'is_singular', 'is_cart', 'is_checkout', 'is_account_page' ) as $fn ) {
	eval( "function $fn() { return ! empty( \$GLOBALS['conditions']['$fn'] ); }" );
}
function get_queried_object() { return $GLOBALS['post']; }
function get_post_status( $p ) { return $p->post_status; }
function post_password_required( $p ) { return ! empty( $p->post_password ); }
function apply_filters( $tag, $value ) { return $value; }
class Verbvo_API {
	public static $calls = 0;
	public static function translate( $texts, $lang, $page ) {
		self::$calls++;
		return array( array_map( function ( $t ) { return strtoupper( $t ); }, $texts ), array_map( function () { return true; }, $texts ) );
	}
}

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


function with_setting( $k, $v ) { $GLOBALS['opts']['verbvo_settings'][ $k ] = $v; }
$_SERVER['REQUEST_URI'] = '/shop/';
Verbvo_Frontend::$lang = 'fr';

// Defaults: full names, flag on the left.
$html = Verbvo_Switcher::render( 'dropdown' );
check( 'full names by default', strpos( $html, '>Français<' ) !== false && strpos( $html, '>Español<' ) !== false, true );
check( 'private language left out', strpos( $html, 'Deutsch' ), false );
check( 'flags are the plugin\'s own files', strpos( $html, 'src="http://x/assets/flags/FR.svg"' ) !== false, true );
check( 'flag comes before the name', strpos( $html, 'FR.svg' ) < strpos( $html, '>Français<' ), true );
check( 'original language has a flag too', strpos( $html, 'assets/flags/GB.svg' ) !== false, true );
check( 'flags are decoration', strpos( $html, 'alt=""' ) !== false, true );
check( 'links keep a readable name for screen readers', strpos( $html, 'aria-label="Español"' ) !== false, true );
check( 'toggle names the current language', strpos( $html, 'aria-label="Language: Français"' ) !== false, true );

// Short codes.
with_setting( 'switcher_label', 'short' );
$html = Verbvo_Switcher::render( 'dropdown' );
check( 'short codes', strpos( $html, '>FR<' ) !== false && strpos( $html, '>ES<' ) !== false && strpos( $html, '>EN<' ) !== false, true );
check( 'no full names when short', strpos( $html, '>Français<' ), false );

// Flag on the right.
with_setting( 'switcher_flag', 'right' );
$html = Verbvo_Switcher::render( 'dropdown' );
check( 'flag after the name', strpos( $html, '>FR<' ) < strpos( $html, 'FR.svg' ), true );
check( 'right-flag class for the stylesheet', strpos( $html, 'verbvo-flag-right' ) !== false, true );

// No flags: just text, and the toggle keeps its globe.
with_setting( 'switcher_flag', 'none' );
$html = Verbvo_Switcher::render( 'dropdown' );
check( 'no flag images', strpos( $html, '<img' ), false );
check( 'globe icon stays on the toggle', strpos( $html, '<svg' ) !== false, true );

// The shortcode can override the settings.
with_setting( 'switcher_label', 'long' );
with_setting( 'switcher_flag', 'left' );
$html = Verbvo_Switcher::render( 'list', array( 'label' => 'short', 'flag' => 'right' ) );
check( 'shortcode label overrides', strpos( $html, '>FR<' ) !== false && strpos( $html, '>Français<' ) === false, true );
check( 'shortcode flag overrides', strpos( $html, '>FR<' ) < strpos( $html, 'FR.svg' ), true );
$html = Verbvo_Switcher::render( 'list', array( 'label' => 'nonsense', 'flag' => 'sideways' ) );
check( 'bad shortcode values fall back to the settings', strpos( $html, '>Français<' ) !== false && strpos( $html, 'FR.svg' ) < strpos( $html, '>Français<' ), true );

// Floating pill and list both work.
check( 'floating pill', strpos( Verbvo_Switcher::render( 'floating' ), 'verbvo-floating' ) !== false, true );
check( 'list has no dropdown', strpos( Verbvo_Switcher::render( 'list' ), 'verbvo-menu' ), false );
check( 'names are not machine-translated', strpos( Verbvo_Switcher::render( 'dropdown' ), 'translate="no"' ) !== false, true );

// Every language has a flag file.
$missing = array();
foreach ( array_keys( Verbvo_Languages::ALL ) as $code ) {
	if ( ! file_exists( __DIR__ . '/../assets/flags/' . Verbvo_Languages::country( $code ) . '.svg' ) ) {
		$missing[] = $code;
	}
}
check( 'a flag file for every language', $missing, array() );

echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
exit( $fails ? 1 : 0 );
