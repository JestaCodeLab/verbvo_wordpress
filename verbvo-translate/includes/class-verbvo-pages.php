<?php
defined( 'ABSPATH' ) || exit;

/** Tells Verbvo about new pages and posts when they're published, so they show up in the dashboard and SEO autopilot. */
class Verbvo_Pages {

	const EVENT = 'verbvo_register_page';

	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_publish' ), 10, 3 );
		add_action( self::EVENT, array( __CLASS__, 'register' ) );
	}

	public static function on_publish( $new, $old, $post ) {
		if ( 'publish' !== $new || 'publish' === $old || ! $post || 'attachment' === $post->post_type ) {
			return;
		}
		if ( ! empty( $post->post_password ) || ! is_post_type_viewable( $post->post_type ) || ! Verbvo_Settings::is_connected() || ! Verbvo_Settings::get( 'translate_new' ) ) {
			return;
		}
		// Registering a page writes every language, which takes a while, so it happens in the background.
		wp_schedule_single_event( time(), self::EVENT, array( (int) $post->ID ) );
	}

	/** The page as Verbvo wants it described. Public so it can be tested. */
	public static function describe( $post ) {
		$permalink = get_permalink( $post );
		$path      = (string) wp_parse_url( $permalink, PHP_URL_PATH );
		$text      = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) ) );
		$summary   = has_excerpt( $post ) ? wp_strip_all_tags( $post->post_excerpt ) : $text;
		// Headless sites: report the page at the address people actually visit, not WordPress's own link.
		$front = Verbvo_Headless::enabled() ? Verbvo_Headless::front_path( $post ) : null;
		if ( $front ) {
			$path      = $front;
			$permalink = '';
		}
		return array(
			'path'        => $path,
			'title'       => wp_strip_all_tags( get_the_title( $post ) ),
			'description' => wp_html_excerpt( $summary, 160, '' ),
			'canonical'   => $permalink, // Empty for a headless page: it points to itself.
			'words'       => str_word_count( $text ),
			'source'      => 'WordPress ' . $post->post_type,
		);
	}

	public static function register( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status || post_password_required( $post ) || ! Verbvo_Settings::is_connected() ) {
			return;
		}
		$page = self::describe( $post );
		if ( '' === $page['title'] || Verbvo_Frontend::is_excluded( $page['path'] ) ) {
			return;
		}
		Verbvo_API::register_page( $page );
	}
}
