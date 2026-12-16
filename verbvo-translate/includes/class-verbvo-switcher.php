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

	/** [verbvo_switcher style="dropdown|list" label="long|short" flag="left|right|none"]. Anything left out uses the settings. */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'style' => 'dropdown', 'label' => '', 'flag' => '' ), $atts, 'verbvo_switcher' );
		return self::render( 'list' === $atts['style'] ? 'list' : 'dropdown', array( 'label' => $atts['label'], 'flag' => $atts['flag'] ) );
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

	/** One language's flag, drawn from the plugin's own files (no outside requests). Empty if it has none. */
	private static function flag( $code ) {
		$country = Verbvo_Languages::country( $code );
		if ( '' === $country ) {
			return '';
		}
		return '<img class="verbvo-flag" src="' . esc_url( VERBVO_URL . 'assets/flags/' . $country . '.svg' ) . '" alt="" width="20" height="14" loading="lazy">';
	}

	/** The language as written on the switcher: its own name in full, or a short code. */
	private static function label( $code, $label ) {
		return 'short' === $label ? strtoupper( $code ) : Verbvo_Languages::native_name( $code );
	}

	/** Flag and label in the chosen order. With no flag, just the label. */
	private static function content( $code, $label, $flag ) {
		$text = '<span class="verbvo-label">' . esc_html( self::label( $code, $label ) ) . '</span>';
		$img  = 'none' === $flag ? '' : self::flag( $code );
		return 'right' === $flag ? $text . $img : $img . $text;
	}

	/**
	 * $style is 'floating', 'dropdown' or 'list'. $options may hold 'label' (long|short) and 'flag' (left|right|none);
	 * what isn't given comes from the Language switcher settings.
	 */
	public static function render( $style, $options = array() ) {
		if ( ! Verbvo_Settings::is_connected() ) {
			return '';
		}
		$codes = self::languages();
		if ( count( $codes ) < 2 ) {
			return '';
		}
		$label = isset( $options['label'] ) && in_array( $options['label'], array( 'long', 'short' ), true ) ? $options['label'] : ( 'short' === Verbvo_Settings::get( 'switcher_label' ) ? 'short' : 'long' );
		$flag  = isset( $options['flag'] ) && in_array( $options['flag'], array( 'left', 'right', 'none' ), true ) ? $options['flag'] : Verbvo_Settings::get( 'switcher_flag' );
		$flag  = in_array( $flag, array( 'left', 'right', 'none' ), true ) ? $flag : 'left';

		$current = Verbvo_Frontend::$lang ? Verbvo_Frontend::$lang : Verbvo_Settings::source_lang();
		$items   = '';
		foreach ( $codes as $code ) {
			$items .= sprintf(
				'<li><a href="%s" lang="%s" hreflang="%s" data-verbvo-lang="%s" aria-label="%s"%s>%s</a></li>',
				esc_url( Verbvo_Frontend::url_for_lang( $code ) ),
				esc_attr( $code ),
				esc_attr( $code ),
				esc_attr( $code ),
				esc_attr( Verbvo_Languages::native_name( $code ) ),
				$code === $current ? ' aria-current="true"' : '',
				self::content( $code, $label, $flag ) // Escaped in content().
			);
		}
		$modifiers = ' verbvo-flag-' . $flag . ' verbvo-label-' . $label;

		// translate="no" keeps Verbvo from translating the language names.
		if ( 'list' === $style ) {
			return '<nav class="verbvo-switcher verbvo-list' . esc_attr( $modifiers ) . '" translate="no" aria-label="' . esc_attr__( 'Language', 'verbvo-translate' ) . '"><ul>' . $items . '</ul></nav>';
		}

		$position = 'left' === Verbvo_Settings::get( 'switcher_position' ) ? 'verbvo-left' : 'verbvo-right';
		$classes  = 'verbvo-switcher verbvo-' . $style . ( 'floating' === $style ? ' ' . $position : '' ) . $modifiers;
		$globe    = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></svg>';
		// With no flag the toggle keeps its globe, so it still reads as a language menu.
		$shown = 'none' === $flag ? $globe . '<span class="verbvo-label">' . esc_html( self::label( $current, $label ) ) . '</span>' : self::content( $current, $label, $flag );
		return '<div class="' . esc_attr( $classes ) . '" translate="no">'
			. '<button type="button" class="verbvo-toggle" aria-haspopup="true" aria-expanded="false" aria-label="' . esc_attr( sprintf( /* translators: %s: language name */ __( 'Language: %s', 'verbvo-translate' ), Verbvo_Languages::native_name( $current ) ) ) . '">'
			. $shown . '<span aria-hidden="true">▾</span></button>'
			. '<ul class="verbvo-menu" hidden>' . $items . '</ul></div>';
	}
}
