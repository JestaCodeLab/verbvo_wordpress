<?php
defined( 'ABSPATH' ) || exit;

/** The plugin's saved settings, and what the plugin last learned about the project from Verbvo. */
class Verbvo_Settings {

	const OPTION  = 'verbvo_settings';
	const PROJECT = 'verbvo_project';

	public static function defaults() {
		return array(
			'api_key'            => '',
			// Languages switched off here are translated but not shown to visitors (private). Empty list = none switched off.
			'private_langs'      => array(),
			'translate_new'      => 1,
			'auto_redirect'      => 0,
			'switcher'           => 'floating', // floating | none (the shortcode always works).
			'switcher_position'  => 'right',
			'switcher_label'     => 'long',     // long (Français) | short (FR).
			'switcher_flag'      => 'left',     // left | right | none.
			'accent'             => '#2A4BE0',
			'exclude'            => '',         // One path per line. Anything under it stays in the original language.
			// Headless mode (see class-verbvo-headless.php). Does nothing unless VERBVO_HEADLESS is true in wp-config.php too.
			'headless'           => 0,
			'frontend'           => 1,          // 0 = don't rewrite this site's own pages at /fr/ (headless sites don't show them).
			'headless_routes'    => "/wp/v2/posts\n/wp/v2/pages\n/wc/store/v1/products",
			'headless_paths'     => '',         // One "route => /front-end/path/{slug}" per line.
			'revalidate_url'     => '',         // https address on the front end that is called after a post is saved.
			'revalidate_secret'  => '',
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function save( $values ) {
		$old = self::all();
		$new = array_merge( $old, $values );
		update_option( self::OPTION, $new, false );
		if ( $new['api_key'] !== $old['api_key'] ) {
			delete_option( self::PROJECT );
			self::bump_cache();
		}
	}

	/** Where the Verbvo API is. Define VERBVO_API_URL in wp-config.php to point at another one while developing. */
	public static function api_url() {
		return defined( 'VERBVO_API_URL' ) ? rtrim( VERBVO_API_URL, '/' ) : 'https://api.verbvo.com';
	}

	public static function project() {
		$p = get_option( self::PROJECT );
		return is_array( $p ) ? $p : null;
	}

	/** Makes every saved translation on this site be asked for again. */
	public static function bump_cache() {
		update_option( 'verbvo_cache_version', time(), false );
	}

	public static function cache_version() {
		return (string) get_option( 'verbvo_cache_version', '1' );
	}

	/** Languages visitors can use: the project's, minus the private ones. Empty until the plugin is connected. */
	public static function public_langs() {
		$project = self::project();
		if ( empty( $project['data']['targetLangs'] ) ) {
			return array();
		}
		$private = (array) self::get( 'private_langs' );
		return array_values( array_filter( $project['data']['targetLangs'], function ( $code ) use ( $private ) {
			return Verbvo_Languages::is_valid( $code ) && ! in_array( $code, $private, true );
		} ) );
	}

	public static function source_lang() {
		$project = self::project();
		return ! empty( $project['data']['sourceLang'] ) ? $project['data']['sourceLang'] : 'en';
	}

	public static function is_connected() {
		return '' !== self::get( 'api_key' ) && ! empty( self::project()['data'] );
	}
}
