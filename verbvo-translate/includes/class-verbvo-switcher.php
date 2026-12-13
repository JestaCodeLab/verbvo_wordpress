<?php
defined( 'ABSPATH' ) || exit;

/** The language switcher: a floating pill, or a dropdown or list placed with the [verbvo_switcher] shortcode. */
class Verbvo_Switcher {

	public static function init() {
		add_shortcode( 'verbvo_switcher', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_footer', array( __CLASS__, 'floating' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function assets() {
		if ( ! Verbvo_Settings::is_connected() ) {
			return;
		}
		wp_enqueue_style( 'verbvo-switcher', VERBVO_URL . 'assets/switcher.css', array(), VERBVO_VERSION );
		wp_enqueue_script( 'verbvo-switcher', VERBVO_URL . 'assets/switcher.js', array(), VERBVO_VERSION, true );
		$accent = sanitize_hex_color( Verbvo_Settings::get( 'accent' ) );
		wp_add_inline_style( 'verbvo-switcher', ':root{--vb-accent:' . ( $accent ? $accent : '#2A4BE0' ) . '}' );
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'style' => 'dropdown' ), $atts, 'verbvo_switcher' );
		return self::render( 'list' === $atts['style'] ? 'list' : 'dropdown' );
	}

	public static function floating() {
		if ( 'floating' === Verbvo_Settings::get( 'switcher' ) ) {
			echo self::render( 'floating' ); // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped in render().
		}
	}

	/** The languages shown: the original plus the public ones, original first. */
	private static function languages() {
		$source = Verbvo_Settings::source_lang();
		return array_merge( array( $source ), Verbvo_Settings::public_langs() );
	}

	/** $style is 'floating', 'dropdown' or 'list'. */
	public static function render( $style ) {
		if ( ! Verbvo_Settings::is_connected() ) {
			return '';
		}
		$codes = self::languages();
		if ( count( $codes ) < 2 ) {
			return '';
		}
		$current = Verbvo_Frontend::$lang ? Verbvo_Frontend::$lang : Verbvo_Settings::source_lang();
		$items   = '';
		foreach ( $codes as $code ) {
			$items .= sprintf(
				'<li><a href="%s" lang="%s" hreflang="%s" data-verbvo-lang="%s"%s>%s</a></li>',
				esc_url( Verbvo_Frontend::url_for_lang( $code ) ),
				esc_attr( $code ),
				esc_attr( $code ),
				esc_attr( $code ),
				$code === $current ? ' aria-current="true"' : '',
				esc_html( Verbvo_Languages::native_name( $code ) )
			);
		}

		// translate="no" keeps Verbvo from translating the language names.
		if ( 'list' === $style ) {
			return '<nav class="verbvo-switcher verbvo-list" translate="no" aria-label="' . esc_attr__( 'Language', 'verbvo-translate' ) . '"><ul>' . $items . '</ul></nav>';
		}

		$position = 'left' === Verbvo_Settings::get( 'switcher_position' ) ? 'verbvo-left' : 'verbvo-right';
		$classes  = 'verbvo-switcher verbvo-' . $style . ( 'floating' === $style ? ' ' . $position : '' );
		$globe    = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></svg>';
		return '<div class="' . esc_attr( $classes ) . '" translate="no">'
			. '<button type="button" class="verbvo-toggle" aria-haspopup="true" aria-expanded="false" aria-label="' . esc_attr__( 'Language', 'verbvo-translate' ) . '">'
			. $globe . '<span>' . esc_html( Verbvo_Languages::native_name( $current ) ) . '</span><span aria-hidden="true">▾</span></button>'
			. '<ul class="verbvo-menu" hidden>' . $items . '</ul></div>';
	}
}
