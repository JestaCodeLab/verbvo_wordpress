<?php
defined( 'ABSPATH' ) || exit;

/** Talks to the Verbvo API with the site's secret key. Every call returns array( data|null, error message|null ). */
class Verbvo_API {

	private static function request( $method, $path, $body = null, $timeout = 15 ) {
		$key = Verbvo_Settings::get( 'api_key' );
		if ( '' === $key ) {
			return array( null, 'Add your secret key first.' );
		}
		// The key is a password. It only travels over https, except to a server on this computer while developing.
		$parts = wp_parse_url( Verbvo_Settings::api_url() );
		$local = isset( $parts['host'] ) && in_array( $parts['host'], array( 'localhost', '127.0.0.1', '::1' ), true );
		if ( empty( $parts['scheme'] ) || ( 'https' !== $parts['scheme'] && ! $local ) ) {
			return array( null, 'The Verbvo address must start with https://.' );
		}
		$args = array(
			'method'     => $method,
			'timeout'    => $timeout,
			'user-agent' => 'Verbvo-WordPress/' . VERBVO_VERSION,
			'headers'    => array( 'Authorization' => 'Bearer ' . $key, 'X-Verbvo-Client' => 'wordpress/' . VERBVO_VERSION ),
			'redirection' => 0,
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$response = wp_remote_request( Verbvo_Settings::api_url() . $path, $args );
		if ( is_wp_error( $response ) ) {
			return array( null, 'Verbvo couldn’t be reached: ' . $response->get_error_message() );
		}
		$status = wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status >= 300 || ! is_array( $data ) ) {
			$message = is_array( $data ) && ! empty( $data['error'] ) ? $data['error'] : 'Verbvo returned ' . $status . '.';
			return array( null, $message );
		}
		return array( $data, null );
	}

	/** Checks the key and refreshes what the plugin knows about the project. */
	public static function sync() {
		list( $data, $error ) = self::request( 'GET', '/v1/project' );
		update_option(
			Verbvo_Settings::PROJECT,
			array( 'data' => $data, 'error' => $error, 'at' => time() ),
			false
		);
		Verbvo_Settings::bump_cache();
		return array( $data, $error );
	}

	/**
	 * A stamp that changes when someone edits or approves a translation in Verbvo. Asked for at most once a minute;
	 * if Verbvo can't be reached, the last answer stands.
	 */
	public static function changed_at() {
		$seen = get_transient( 'vb_changed' );
		if ( false !== $seen ) {
			return (string) $seen;
		}
		list( $data ) = self::request( 'GET', '/v1/changes', null, 3 );
		if ( is_array( $data ) ) {
			$seen = isset( $data['changedAt'] ) ? (string) $data['changedAt'] : '';
			update_option( 'verbvo_changed_at', $seen, false );
		} else {
			$seen = (string) get_option( 'verbvo_changed_at', '' );
		}
		set_transient( 'vb_changed', $seen, MINUTE_IN_SECONDS );
		return $seen;
	}

	/** Translates a list of strings. Returns array( translations, live flags ) in the same order, or null on failure. */
	public static function translate( $texts, $lang, $page, $timeout = 8 ) {
		$body = array( 'to' => $lang, 'content' => array_values( $texts ) );
		if ( $page ) {
			$body['page'] = $page;
		}
		list( $data ) = self::request( 'POST', '/v1/translate', $body, $timeout );
		if ( ! $data || empty( $data['translations'] ) || ! is_array( $data['translations'] ) ) {
			return null;
		}
		return array( $data['translations'], isset( $data['live'] ) && is_array( $data['live'] ) ? $data['live'] : null );
	}

	/** Tells SEO autopilot about a page. */
	public static function register_page( $page ) {
		return self::request( 'POST', '/v1/seo/pages', $page, 60 );
	}
}
