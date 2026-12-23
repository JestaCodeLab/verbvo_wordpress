<?php
// Run with: php tests/headless-test.php   (WordPress is stubbed: this checks our logic, not WordPress.)
define( 'ABSPATH', __DIR__ . '/' );
define( 'VERBVO_VERSION', '0.2.0' );
define( 'VERBVO_URL', 'http://x/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'YEAR_IN_SECONDS', 31536000 );

$GLOBALS['opts'] = array(
	'home'            => 'https://ex.com',
	'verbvo_settings' => array(
		'api_key' => 'vb_sk_abc', 'headless' => 1, 'frontend' => 1,
		'headless_routes' => "/wp/v2/posts\n/wp/v2/pages\n/wc/store/v1/products\n/wc/v3/orders\n/wp/v2/users",
		'headless_paths'  => "/wp/v2/posts => /insights/{slug}\n/wc/store/v1/products => /product/{slug}",
		'revalidate_url'  => 'https://shop.test/api/revalidate', 'revalidate_secret' => 's3cret',
	),
	'verbvo_project'  => array( 'data' => array( 'sourceLang' => 'en', 'targetLangs' => array( 'fr', 'es', 'de' ), 'name' => 'Ex' ), 'at' => time() ),
);
function get_option( $k, $d = false ) { return isset( $GLOBALS['opts'][ $k ] ) ? $GLOBALS['opts'][ $k ] : $d; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function apply_filters( $tag, $value ) { return $value; }
function add_action() {} function add_filter() {} function add_shortcode() {}
$GLOBALS['transients'] = array();
function get_transient( $k ) { return isset( $GLOBALS['transients'][ $k ] ) ? $GLOBALS['transients'][ $k ] : false; }
function set_transient( $k, $v ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_is_post_revision() { return false; }
function wp_is_post_autosave() { return false; }
$GLOBALS['posted'] = array();
function wp_remote_post( $url, $args ) { $GLOBALS['posted'][] = array( $url, $args ); return array(); }

class WP_REST_Request {
	public $route; public $params; public $headers; public $method;
	public function __construct( $route, $params = array(), $headers = array(), $method = 'GET' ) { $this->route = $route; $this->params = $params; $this->headers = $headers; $this->method = $method; }
	public function get_route() { return $this->route; }
	public function get_method() { return $this->method; }
	public function get_param( $k ) { return isset( $this->params[ $k ] ) ? $this->params[ $k ] : null; }
	public function get_header( $k ) { return isset( $this->headers[ $k ] ) ? $this->headers[ $k ] : null; }
}
class WP_REST_Response {
	public $data; public $status; public $headers = array();
	public function __construct( $data, $status = 200 ) { $this->data = $data; $this->status = $status; }
	public function get_data() { return $this->data; }
	public function set_data( $d ) { $this->data = $d; }
	public function get_status() { return $this->status; }
	public function header( $k, $v ) { $this->headers[ $k ] = $v; }
}

class Verbvo_API {
	public static $calls = 0; public static $live = true; public static $pages = array(); public static $changed = ''; public static $down = false;
	public static function changed_at() { return self::$changed; }
	public static function translate( $texts, $lang, $page ) {
		self::$calls++; self::$pages[] = $page;
		if ( self::$down ) {
			return null;
		}
		return array( array_map( function ( $t ) { return strtoupper( $t ); }, $texts ), array_map( function () { return Verbvo_API::$live; }, $texts ) );
	}
}

define( 'VERBVO_TESTS', true );
require __DIR__ . '/../includes/class-verbvo-languages.php';
require __DIR__ . '/../includes/class-verbvo-settings.php';
require __DIR__ . '/../includes/class-verbvo-html.php';
require __DIR__ . '/../includes/class-verbvo-frontend.php';
require __DIR__ . '/../includes/class-verbvo-headless.php';

$fails = 0;
function check( $name, $got, $want ) {
	global $fails;
	$ok = $got === $want;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $ok ? '' : "\n   got:  " . var_export( $got, true ) . "\n   want: " . var_export( $want, true ) ) . "\n";
	if ( ! $ok ) {
		$fails++;
	}
}
function post_item() {
	return array( 'id' => 7, 'slug' => 'hello-world', 'link' => 'https://ex.com/hello', 'title' => array( 'rendered' => 'Hello world' ), 'excerpt' => array( 'rendered' => '<p>A short <b>note</b>.</p>' ), 'content' => array( 'rendered' => '<h2>First</h2><p>Read <a href="/x">this</a> now.</p><img src="/a.jpg" alt="A photo">' ) );
}
function run( $route, $params, $data, $headers = array(), $method = 'GET', $status = 200 ) {
	$res = new WP_REST_Response( $data, $status );
	return Verbvo_Headless::filter_response( $res, null, new WP_REST_Request( $route, $params, $headers, $method ) );
}

// 1. Without the wp-config switch nothing happens, whatever the setting says.
$r = run( '/wp/v2/posts/7', array( 'vbv_lang' => 'fr' ), post_item() );
check( 'off without VERBVO_HEADLESS in wp-config', $r->get_data(), post_item() );
check( 'no Verbvo call was made', Verbvo_API::$calls, 0 );

define( 'VERBVO_HEADLESS', true );

// 2. A request that does not ask for a language is not touched (and costs nothing).
$r = run( '/wp/v2/posts/7', array(), post_item() );
check( 'no vbv_lang: untouched', $r->get_data(), post_item() );
check( 'no vbv_lang: no headers', $r->headers, array() );

// 3. A normal translated request: text translated, markup and attributes kept.
$r = run( '/wp/v2/posts/7', array( 'vbv_lang' => 'fr' ), post_item() );
$d = $r->get_data();
check( 'title translated', $d['title']['rendered'], 'HELLO WORLD' );
check( 'excerpt keeps its markup', $d['excerpt']['rendered'], '<p>A SHORT <b>NOTE</b>.</p>' );
check( 'body keeps headings, links and the image', $d['content']['rendered'], '<h2>FIRST</h2><p>READ <a href="/x">THIS</a> NOW.</p><img src="/a.jpg" alt="A PHOTO">' );
check( 'other fields untouched', array( $d['id'], $d['slug'], $d['link'] ), array( 7, 'hello-world', 'https://ex.com/hello' ) );
check( 'language header', $r->headers['X-Verbvo-Lang'], 'fr' );
check( 'status header is live', $r->headers['X-Verbvo-Status'], 'live' );
check( 'Vary header', $r->headers['Vary'], 'X-Verbvo-Lang' );
check( 'one batched call for the whole item', Verbvo_API::$calls, 1 );
check( 'text is grouped under the front-end page', Verbvo_API::$pages[0], '/insights/hello-world' );

// 4. Asking again is served from the cache.
run( '/wp/v2/posts/7', array( 'vbv_lang' => 'fr' ), post_item() );
check( 'second request makes no new call', Verbvo_API::$calls, 1 );

// 5. The header works too.
$r = run( '/wp/v2/posts/7', array(), post_item(), array( 'x-verbvo-lang' => 'es' ) );
check( 'X-Verbvo-Lang header works', $r->get_data()['title']['rendered'], 'HELLO WORLD' );
check( 'header request answered in es', $r->headers['X-Verbvo-Lang'], 'es' );

// 6. A list: every item is translated.
$list = array( post_item(), array_merge( post_item(), array( 'id' => 8, 'slug' => 'two', 'title' => array( 'rendered' => 'Second post' ) ) ) );
$r    = run( '/wp/v2/posts', array( 'vbv_lang' => 'de' ), $list );
check( 'list: both titles', array( $r->get_data()[0]['title']['rendered'], $r->get_data()[1]['title']['rendered'] ), array( 'HELLO WORLD', 'SECOND POST' ) );

// 7. Requests that must be left alone.
check( 'editor context untouched', run( '/wp/v2/posts/7', array( 'vbv_lang' => 'fr', 'context' => 'edit' ), post_item() )->get_data(), post_item() );
check( 'unknown language untouched', run( '/wp/v2/posts/7', array( 'vbv_lang' => 'xx' ), post_item() )->get_data(), post_item() );
check( 'the original language untouched', run( '/wp/v2/posts/7', array( 'vbv_lang' => 'en' ), post_item() )->get_data(), post_item() );
check( 'POST untouched', run( '/wp/v2/posts', array( 'vbv_lang' => 'fr' ), post_item(), array(), 'POST' )->get_data(), post_item() );
check( 'an error response untouched', run( '/wp/v2/posts/7', array( 'vbv_lang' => 'fr' ), post_item(), array(), 'GET', 404 )->get_data(), post_item() );
check( 'a route not in the list untouched', run( '/wp/v2/media', array( 'vbv_lang' => 'fr' ), post_item() )->get_data(), post_item() );
$order = array( 'id' => 1, 'name' => 'Order for Ama Mensah', 'billing' => array( 'first_name' => 'Ama' ) );
check( 'orders are never translated, even if listed', run( '/wc/v3/orders/1', array( 'vbv_lang' => 'fr' ), $order )->get_data(), $order );
$user = array( 'id' => 3, 'name' => 'Ama Mensah' );
check( 'users are never translated, even if listed', run( '/wp/v2/users/3', array( 'vbv_lang' => 'fr' ), $user )->get_data(), $user );

// 8. WooCommerce products: names, long text and category names.
$product = array( 'id' => 9, 'slug' => 'tee', 'sku' => 'TEE-1', 'name' => 'African Map T-Shirt', 'short_description' => '<p>Soft cotton.</p>', 'description' => '<p>Unisex tee.</p>', 'categories' => array( array( 'id' => 5, 'name' => 'T-Shirts', 'slug' => 't-shirts' ) ), 'prices' => array( 'price' => '20000' ) );
$d = run( '/wc/store/v1/products', array( 'vbv_lang' => 'fr' ), array( $product ) )->get_data()[0];
check( 'product name', $d['name'], 'AFRICAN MAP T-SHIRT' );
check( 'product category name', $d['categories'][0]['name'], 'T-SHIRTS' );
check( 'product slug, sku and prices untouched', array( $d['slug'], $d['sku'], $d['prices'] ), array( 'tee', 'TEE-1', array( 'price' => '20000' ) ) );
check( 'product page path', Verbvo_API::$pages[ count( Verbvo_API::$pages ) - 1 ], '/product/tee' );

// 9. Waiting for approval: the original text, and the status says so.
Verbvo_API::$live = false;
$r = run( '/wp/v2/posts/7', array( 'vbv_lang' => 'fr' ), array_merge( post_item(), array( 'title' => array( 'rendered' => 'Brand new title' ) ) ) );
check( 'pending: original text', $r->get_data()['title']['rendered'], 'Brand new title' );
check( 'pending: status header', $r->headers['X-Verbvo-Status'], 'pending' );
Verbvo_API::$live = true;

// Saved translations are asked for again once something changes in Verbvo, and kept if that fails.
verbvo_translate_string( 'Saved line', 'fr' );
$before = Verbvo_API::$calls;
verbvo_translate_string( 'Saved line', 'fr' );
check( 'unchanged: the saved copy is used', Verbvo_API::$calls, $before );
Verbvo_API::$changed = '2026-12-23T10:00:00Z';
Verbvo_API::$down    = true;
check( 'changed but Verbvo is down: the old translation stays', verbvo_translate_string( 'Saved line', 'fr' ), 'SAVED LINE' );
Verbvo_API::$down = false;
verbvo_translate_string( 'Saved line', 'fr' );
check( 'changed: asked for again', Verbvo_API::$calls, $before + 2 );
verbvo_translate_string( 'Saved line', 'fr' );
check( 'then saved again', Verbvo_API::$calls, $before + 2 );

// 10. Other plugins can ask for one string.
check( 'verbvo_translate_string', verbvo_translate_string( 'Your order has shipped', 'fr' ), 'YOUR ORDER HAS SHIPPED' );
check( 'verbvo_translate_string: original language', verbvo_translate_string( 'Your order has shipped', 'en' ), 'Your order has shipped' );

// 11. The front end is told about saves (https only, published only).
$pub = (object) array( 'post_status' => 'publish', 'post_type' => 'post', 'post_name' => 'hello-world' );
Verbvo_Headless::on_save( 7, $pub, true );
$call = $GLOBALS['posted'][0];
check( 'refresh call address', $call[0], 'https://shop.test/api/revalidate' );
check( 'refresh call body', $call[1]['body'], '{"tags":["posts","posts:hello-world"],"source":"verbvo"}' );
check( 'refresh call is signed', $call[1]['headers']['Authorization'], 'Bearer s3cret' );
check( 'refresh call does not wait', $call[1]['blocking'], false );
Verbvo_Headless::on_save( 7, (object) array( 'post_status' => 'draft', 'post_type' => 'post', 'post_name' => 'd' ), true );
check( 'drafts are not announced', count( $GLOBALS['posted'] ), 1 );
$GLOBALS['opts']['verbvo_settings']['revalidate_url'] = 'http://insecure.test/x';
Verbvo_Headless::on_save( 7, $pub, true );
check( 'plain http is refused', count( $GLOBALS['posted'] ), 1 );

// 12. Reporting pages with their front-end address.
check( 'front path for a post', Verbvo_Headless::front_path( (object) array( 'post_type' => 'post', 'post_name' => 'a b' ) ), '/insights/a%20b' );
check( 'no mapping, no path', Verbvo_Headless::front_path( (object) array( 'post_type' => 'page', 'post_name' => 'about' ) ), null );

echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
exit( $fails ? 1 : 0 );
