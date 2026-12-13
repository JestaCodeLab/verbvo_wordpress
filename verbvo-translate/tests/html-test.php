<?php
// Run with: php tests/html-test.php
define( 'VERBVO_TESTS', true );
require __DIR__ . '/../includes/class-verbvo-html.php';

$fails = 0;
function check( $name, $ok, $detail = '' ) {
	global $fails;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $ok ? '' : "  $detail" ) . "\n";
	if ( ! $ok ) {
		$fails++;
	}
}

$dict = array( 'Shop' => 'Boutique', 'Add to cart' => 'Ajouter au panier', 'Search…' => 'Rechercher…', "Don't miss out" => 'Ne manquez rien', 'Logo' => 'Logo FR', 'About' => 'À propos', 'Great shoes & more' => 'Super chaussures & plus' );
$seen = array();
$tr   = function ( $list ) use ( $dict, &$seen ) {
	$seen = array_merge( $seen, $list );
	return array_map( function ( $s ) use ( $dict ) {
		return isset( $dict[ $s ] ) ? $dict[ $s ] : $s;
	}, $list );
};

$html = <<<HTML
<!doctype html><html lang="en"><head><title>Shop</title>
<meta name="description" content="Great shoes &amp; more"><link rel="canonical" href="https://ex.com/shop/">
<style>.a > .b { color: red }</style><script>var x = "Shop"; if (a<b) {}</script></head>
<body class="shop">
<h1 data-title="Shop">  Shop  </h1><p>Don&#039;t miss out</p>
<img src="a.png" alt="Logo"><input type="text" placeholder="Search…"><input type="submit" value="Add to cart">
<pre>Shop</pre><code>Add to cart</code><div class="notranslate"><span>Shop</span><div>Shop</div> Shop</div><span translate="no">Shop</span> <b>About</b>
<a href="/about/" title="About">About</a><a href='https://ex.com/x'>12345</a><form action="/search/"></form>
<!-- Shop --><textarea>Shop</textarea> <p>Shop</p>
</body></html>
HTML;

$out = Verbvo_Html::translate( $html, $tr, array( 'rewrite_url' => function ( $u ) {
	return 0 === strpos( $u, '/' ) ? '/fr' . $u : ( 0 === strpos( $u, 'https://ex.com' ) ? str_replace( 'https://ex.com', 'https://ex.com/fr', $u ) : $u );
} ) );

check( 'title translated', false !== strpos( $out, '<title>Boutique</title>' ) );
check( 'meta description translated and escaped', false !== strpos( $out, 'content="Super chaussures &amp; plus"' ), $out );
check( 'script and style untouched', false !== strpos( $out, 'var x = "Shop"; if (a<b) {}' ) && false !== strpos( $out, '.a > .b { color: red }' ) );
check( 'spaces around text kept', false !== strpos( $out, '<h1 data-title="Shop">  Boutique  </h1>' ), $out );
check( 'entities decoded before sending', in_array( "Don't miss out", $seen, true ) && false !== strpos( $out, '<p>Ne manquez rien</p>' ) );
check( 'alt, placeholder, button value', false !== strpos( $out, 'alt="Logo FR"' ) && false !== strpos( $out, 'placeholder="Rechercher…"' ) && false !== strpos( $out, 'value="Ajouter au panier"' ) );
check( 'data-title is not translated', false !== strpos( $out, 'data-title="Shop"' ) );
check( 'pre, code, textarea untouched', false !== strpos( $out, '<pre>Shop</pre>' ) && false !== strpos( $out, '<code>Add to cart</code>' ) && false !== strpos( $out, '<textarea>Shop</textarea>' ) );
check( 'notranslate subtree untouched, nested divs ok', false !== strpos( $out, '<div class="notranslate"><span>Shop</span><div>Shop</div> Shop</div>' ), $out );
check( 'translate="no" untouched', false !== strpos( $out, '<span translate="no">Shop</span>' ) );
check( 'text after skipped block is translated', false !== strpos( $out, '<p>Boutique</p>' ) );
check( 'root-relative link rewritten', false !== strpos( $out, 'href="/fr/about/"' ), $out );
check( 'title attr on link', false !== strpos( $out, 'title="À propos"' ) );
check( 'absolute link and canonical rewritten', false !== strpos( $out, 'href="https://ex.com/fr/x"' ) && false !== strpos( $out, 'rel="canonical" href="https://ex.com/fr/shop/"' ), $out );
check( 'form action rewritten', false !== strpos( $out, 'action="/fr/search/"' ) );
check( 'numbers-only text not sent', ! in_array( '12345', $seen, true ) );
check( 'comment untouched', false !== strpos( $out, '<!-- Shop -->' ) );
check( 'each string sent once', count( $seen ) === count( array_unique( $seen ) ) );
check( 'untranslated page is byte-identical when nothing changes', Verbvo_Html::translate( $html, function ( $l ) { return $l; } ) === $html );

// Hostile input must not hang or crash: the page comes back, and quickly.
$start = microtime( true );
$nasty = '<div ' . str_repeat( 'a="', 5000 ) . str_repeat( '<p>x</p>', 20000 ) . '<a href="' . str_repeat( '"', 30000 );
$out   = Verbvo_Html::translate( $nasty, function ( $l ) { return $l; } );
check( 'broken markup comes back and fast', is_string( $out ) && ( microtime( true ) - $start ) < 2, round( microtime( true ) - $start, 2 ) . 's' );
$start = microtime( true );
$big   = str_repeat( '<p class="x" data-a=\'1\'>Some text &amp; more <b>bold</b></p>' . "\n", 20000 );
$out   = Verbvo_Html::translate( $big, function ( $l ) { return array_map( 'strtoupper', $l ); } );
check( 'a 1 MB page is handled in under 2 s', strlen( $big ) > 900000 && ( microtime( true ) - $start ) < 2 && false !== strpos( $out, '<p class="x" data-a=\'1\'>SOME TEXT &amp; MORE' ), round( microtime( true ) - $start, 2 ) . 's' );

// A translation can't add markup.
$out = Verbvo_Html::translate( '<p title="a">Hello</p>', function ( $l ) { return array( '<script>alert(1)</script>', '"><img src=x onerror=alert(1)>' ); } );
check( 'translations are escaped in text and attributes', false === strpos( $out, '<script>' ) && false === strpos( $out, '<img' ) && false !== strpos( $out, '&lt;script&gt;' ), $out );
exit( $fails ? 1 : 0 );
