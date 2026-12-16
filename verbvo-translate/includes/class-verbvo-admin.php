<?php
defined( 'ABSPATH' ) || exit;

/** The Verbvo screen in wp-admin: connection, languages, switcher and exclusions. */
class Verbvo_Admin {

	const SLUG = 'verbvo';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_verbvo_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_verbvo_sync', array( __CLASS__, 'sync' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( VERBVO_FILE ), array( __CLASS__, 'action_links' ) );
	}

	private static function app_url() {
		return defined( 'VERBVO_APP_URL' ) ? rtrim( VERBVO_APP_URL, '/' ) : 'https://verbvo.com';
	}

	private static function url( $tab = 'general', $extra = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $extra ), admin_url( 'admin.php' ) );
	}

	public static function menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- A fixed icon for the menu, not user data.
			 '<svg xmlns="http://www.w3.org/2000/svg" viewBox="2583 -568 660 660"><path d="M2712 -248 A201 201 0 1 1 2913 -47 L2712 -47 Z" fill="none" stroke="#a7aaad" stroke-width="118" stroke-linejoin="miter"/></svg>' );
		add_menu_page( 'Verbvo', 'Verbvo', 'manage_options', self::SLUG, array( __CLASS__, 'render' ), $icon, 58 );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">Settings</a>' );
		return $links;
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'verbvo-admin', VERBVO_URL . 'assets/admin.css', array(), VERBVO_VERSION );
	}

	// --- Saving ----------------------------------------------------------------------------------------------

	private static function notice( $type, $message ) {
		set_transient( 'verbvo_notice_' . get_current_user_id(), array( $type, $message ), 60 );
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can’t do that.', 'verbvo-translate' ), 403 );
		}
		check_admin_referer( 'verbvo_save' );
		$tab  = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'general';
		$post = wp_unslash( $_POST );
		$new  = array();
		$sync = false;

		if ( 'general' === $tab ) {
			$key = isset( $post['api_key'] ) ? trim( $post['api_key'] ) : '';
			if ( '' !== $key && ! preg_match( '/^vb_sk_[\w-]{1,100}$/', $key ) ) {
				self::notice( 'error', 'That isn’t a secret key. It starts with vb_sk_ and is in Verbvo under Developers.' );
				wp_safe_redirect( self::url( $tab ) );
				exit;
			}
			if ( '' !== $key && $key !== Verbvo_Settings::get( 'api_key' ) ) {
				$new['api_key'] = $key;
				$sync           = true;
			}
			// Languages left unticked are private.
			$project = Verbvo_Settings::project();
			if ( ! empty( $project['data']['targetLangs'] ) ) {
				$shown = isset( $post['langs'] ) && is_array( $post['langs'] ) ? array_map( 'sanitize_key', $post['langs'] ) : array();
				$new['private_langs'] = array_values( array_diff( $project['data']['targetLangs'], $shown ) );
			}
			$new['translate_new'] = empty( $post['translate_new'] ) ? 0 : 1;
			$new['auto_redirect'] = empty( $post['auto_redirect'] ) ? 0 : 1;
		} elseif ( 'switcher' === $tab ) {
			$new['switcher']          = isset( $post['switcher'] ) && 'none' === $post['switcher'] ? 'none' : 'floating';
			$new['switcher_position'] = isset( $post['switcher_position'] ) && 'left' === $post['switcher_position'] ? 'left' : 'right';
			$new['switcher_label']    = isset( $post['switcher_label'] ) && 'short' === $post['switcher_label'] ? 'short' : 'long';
			$new['switcher_flag']     = isset( $post['switcher_flag'] ) && in_array( $post['switcher_flag'], array( 'right', 'none' ), true ) ? $post['switcher_flag'] : 'left';
			$accent                   = isset( $post['accent'] ) ? sanitize_hex_color( $post['accent'] ) : '';
			$new['accent']            = $accent ? $accent : '#2A4BE0';
		} elseif ( 'exclusions' === $tab ) {
			$lines = preg_split( '/\R/', isset( $post['exclude'] ) ? $post['exclude'] : '' );
			$lines = array_filter( array_map( function ( $l ) {
				$l = trim( sanitize_text_field( $l ) );
				return '' === $l ? '' : '/' . ltrim( $l, '/' );
			}, $lines ) );
			$new['exclude'] = implode( "\n", array_unique( $lines ) );
			Verbvo_Settings::bump_cache();
		} elseif ( 'headless' === $tab && defined( 'VERBVO_HEADLESS' ) && VERBVO_HEADLESS ) {
			$new['headless'] = empty( $post['headless'] ) ? 0 : 1;
			$new['frontend'] = empty( $post['frontend'] ) ? 0 : 1;
			$clean = function ( $text, $max ) {
				$lines = preg_split( '/\R/', is_string( $text ) ? $text : '' );
				$lines = array_filter( array_map( 'sanitize_text_field', array_map( 'trim', array_slice( $lines, 0, $max ) ) ) );
				return implode( "\n", array_unique( $lines ) );
			};
			$new['headless_routes'] = $clean( isset( $post['headless_routes'] ) ? $post['headless_routes'] : '', 50 );
			$new['headless_paths']  = $clean( isset( $post['headless_paths'] ) ? $post['headless_paths'] : '', 50 );
			$url = isset( $post['revalidate_url'] ) ? esc_url_raw( trim( $post['revalidate_url'] ), array( 'https' ) ) : '';
			$new['revalidate_url'] = $url;
			$secret = isset( $post['revalidate_secret'] ) ? trim( $post['revalidate_secret'] ) : '';
			if ( '' !== $secret ) {
				$new['revalidate_secret'] = sanitize_text_field( $secret );
			}
			if ( ! empty( $post['revalidate_clear'] ) ) {
				$new['revalidate_secret'] = '';
			}
		}

		Verbvo_Settings::save( $new );
		if ( $sync ) {
			list( , $error ) = Verbvo_API::sync();
			self::notice( $error ? 'error' : 'success', $error ? $error : 'Connected. Your languages are ready.' );
		} else {
			self::notice( 'success', 'Settings saved.' );
		}
		wp_safe_redirect( self::url( $tab ) );
		exit;
	}

	public static function sync() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can’t do that.', 'verbvo-translate' ), 403 );
		}
		check_admin_referer( 'verbvo_save' );
		list( , $error ) = Verbvo_API::sync();
		self::notice( $error ? 'error' : 'success', $error ? $error : 'Synced with Verbvo.' );
		wp_safe_redirect( self::url() );
		exit;
	}

	// --- Screens ---------------------------------------------------------------------------------------------

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = array( 'general' => 'General', 'switcher' => 'Language switcher', 'exclusions' => 'Exclusions' );
		if ( defined( 'VERBVO_HEADLESS' ) && VERBVO_HEADLESS ) {
			$tabs['headless'] = 'Headless'; // Only visible on sites that opted in in wp-config.php.
		}
		$want = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification
		$tab  = isset( $tabs[ $want ] ) ? $want : 'general';

		echo '<div class="wrap verbvo-wrap">';
		echo '<div class="verbvo-title"><span class="verbvo-mark"><svg width="22" height="22" viewBox="2583 -568 660 660" aria-hidden="true"><path d="M2712 -248 A201 201 0 1 1 2913 -47 L2712 -47 Z" fill="none" stroke="#FFC400" stroke-width="118" stroke-linejoin="miter"/></svg></span>';
		echo '<h1>Verbvo — AI Translation</h1><span class="verbvo-version">v' . esc_html( VERBVO_VERSION ) . '</span></div>';

		self::notices();
		self::status();

		echo '<nav class="verbvo-tabs" aria-label="Verbvo">';
		foreach ( $tabs as $id => $label ) {
			printf( '<a href="%s"%s>%s</a>', esc_url( self::url( $id ) ), $id === $tab ? ' class="active" aria-current="page"' : '', esc_html( $label ) );
		}
		echo '</nav><div class="verbvo-grid"><div class="verbvo-card">';
		call_user_func( array( __CLASS__, 'tab_' . $tab ) );
		echo '</div><aside class="verbvo-side">';
		self::side();
		echo '</aside></div></div>';
	}

	private static function notices() {
		$key    = 'verbvo_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( $notice ) {
			delete_transient( $key );
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', 'error' === $notice[0] ? 'error' : 'success', esc_html( $notice[1] ) );
		}
	}

	/** The connection banner. */
	private static function status() {
		$project = Verbvo_Settings::project();
		if ( '' === Verbvo_Settings::get( 'api_key' ) ) {
			echo '<div class="verbvo-status verbvo-warn"><div><b>Not connected yet</b><p>Paste your secret key below. You’ll find it in Verbvo under Developers → API keys.</p></div>';
			echo '<a class="verbvo-button" href="' . esc_url( self::app_url() . '/dashboard/settings/developers' ) . '" target="_blank" rel="noopener">Get your key ↗</a></div>';
			return;
		}
		if ( empty( $project['data'] ) ) {
			$error = isset( $project['error'] ) && $project['error'] ? $project['error'] : 'The key hasn’t been checked yet.';
			echo '<div class="verbvo-status verbvo-bad"><div><b>Not connected</b><p>' . esc_html( $error ) . '</p></div>';
			echo self::sync_link( 'Try again' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		$d    = $project['data'];
		$site = ! empty( $d['siteUrl'] ) ? wp_parse_url( $d['siteUrl'], PHP_URL_HOST ) : $d['name'];
		$line = sprintf(
			'%s plan · %s of %s words used · Last sync %s ago',
			$d['plan']['name'],
			number_format_i18n( $d['wordsUsed'] ),
			number_format_i18n( $d['plan']['words'] ),
			human_time_diff( $project['at'] )
		);
		echo '<div class="verbvo-status verbvo-ok"><div><b>Connected to ' . esc_html( $site ) . '</b><p>' . esc_html( $line ) . '</p></div>';
		echo '<a class="verbvo-button" href="' . esc_url( self::app_url() . '/dashboard' ) . '" target="_blank" rel="noopener">Open Verbvo dashboard ↗</a>';
		echo self::sync_link( 'Sync now' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function sync_link( $label ) {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=verbvo_sync' ), 'verbvo_save' );
		return '<a class="verbvo-link" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	}

	private static function form_start( $tab ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="verbvo_save"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		wp_nonce_field( 'verbvo_save' );
	}

	private static function form_end() {
		echo '<p class="verbvo-save"><button type="submit" class="verbvo-button">Save changes</button></p></form>';
	}

	private static function row( $label, $for = '' ) {
		echo '<div class="verbvo-row">' . ( $for ? '<label for="' . esc_attr( $for ) . '">' : '<span class="verbvo-label">' ) . esc_html( $label ) . ( $for ? '</label>' : '</span>' ) . '<div class="verbvo-field">';
	}

	private static function row_end() {
		echo '</div></div>';
	}

	private static function tab_general() {
		$s       = Verbvo_Settings::all();
		$project = Verbvo_Settings::project();
		$d       = ! empty( $project['data'] ) ? $project['data'] : null;
		$masked  = $s['api_key'] ? 'vb_sk_••••' . substr( $s['api_key'], -4 ) : '';

		self::form_start( 'general' );

		self::row( 'Secret key', 'verbvo-key' );
		printf( '<input id="verbvo-key" name="api_key" type="password" autocomplete="off" class="verbvo-input verbvo-mono" placeholder="%s" value="">', esc_attr( $masked ? $masked : 'vb_sk_…' ) );
		echo '<p class="verbvo-help">' . ( $masked ? 'A key is saved. Paste a new one to replace it.' : 'Find this in Verbvo → Developers → API keys.' ) . '</p>';
		self::row_end();

		if ( $d ) {
			self::row( 'Original language' );
			echo '<span class="verbvo-plain">' . esc_html( Verbvo_Languages::english_name( $d['sourceLang'] ) ) . ' (' . esc_html( $d['sourceLang'] ) . ')</span>';
			echo '<p class="verbvo-help">Set in Verbvo under Languages.</p>';
			self::row_end();

			self::row( 'Translated languages' );
			if ( $d['targetLangs'] ) {
				echo '<div class="verbvo-chips">';
				foreach ( $d['targetLangs'] as $code ) {
					$on = ! in_array( $code, (array) $s['private_langs'], true );
					printf(
						'<label class="verbvo-chip"><input type="checkbox" name="langs[]" value="%s"%s> %s <code>/%s</code></label>',
						esc_attr( $code ),
						checked( $on, true, false ),
						esc_html( Verbvo_Languages::english_name( $code ) ),
						esc_html( $code )
					);
				}
				echo '</div><p class="verbvo-help">Untick a language to keep it private: it stays translated in Verbvo but visitors can’t see it.</p>';
			} else {
				echo '<p class="verbvo-plain">No languages yet.</p>';
			}
			echo '<a class="verbvo-link" href="' . esc_url( self::app_url() . '/dashboard' ) . '" target="_blank" rel="noopener">+ Add a language in Verbvo</a>';
			self::row_end();
		}

		self::row( 'URL structure' );
		echo '<label class="verbvo-check"><input type="radio" checked disabled> Subdirectory <code>' . esc_html( preg_replace( '#^https?://#', '', home_url( '/fr/' ) ) ) . '</code></label>';
		echo '<label class="verbvo-check verbvo-soon"><input type="radio" disabled> Subdomain <code>fr.example.com</code> <em>Coming soon</em></label>';
		echo '<label class="verbvo-check verbvo-soon"><input type="radio" disabled> Translate URL slugs too <em>Coming soon</em></label>';
		self::row_end();

		self::row( 'Automation' );
		printf( '<label class="verbvo-check"><input type="checkbox" name="translate_new" value="1"%s> Tell Verbvo about new posts and pages when published</label>', checked( $s['translate_new'], 1, false ) );
		printf( '<label class="verbvo-check"><input type="checkbox" name="auto_redirect" value="1"%s> Send visitors to their browser’s language on their first visit</label>', checked( $s['auto_redirect'], 1, false ) );
		echo '<p class="verbvo-help">If you use a page cache, exclude the verbvo_lang cookie from it so the redirect works.</p>';
		self::row_end();

		self::form_end();
	}

	private static function tab_switcher() {
		$s = Verbvo_Settings::all();
		self::form_start( 'switcher' );

		self::row( 'Show a switcher' );
		printf( '<label class="verbvo-check"><input type="radio" name="switcher" value="floating"%s> Floating pill on every page</label>', checked( $s['switcher'], 'floating', false ) );
		printf( '<label class="verbvo-check"><input type="radio" name="switcher" value="none"%s> Nowhere automatically (I’ll add it with the shortcode)</label>', checked( $s['switcher'], 'none', false ) );
		self::row_end();

		self::row( 'Pill position' );
		printf( '<label class="verbvo-check"><input type="radio" name="switcher_position" value="right"%s> Bottom right</label>', checked( $s['switcher_position'], 'right', false ) );
		printf( '<label class="verbvo-check"><input type="radio" name="switcher_position" value="left"%s> Bottom left</label>', checked( $s['switcher_position'], 'left', false ) );
		self::row_end();

		self::row( 'Language names' );
		printf( '<label class="verbvo-check"><input type="radio" name="switcher_label" value="long"%s> Full names (Français, Español)</label>', checked( $s['switcher_label'], 'long', false ) );
		printf( '<label class="verbvo-check"><input type="radio" name="switcher_label" value="short"%s> Short codes (FR, ES)</label>', checked( $s['switcher_label'], 'short', false ) );
		self::row_end();

		self::row( 'Flags' );
		printf( '<label class="verbvo-check"><input type="radio" name="switcher_flag" value="left"%s> Flag on the left of the name</label>', checked( $s['switcher_flag'], 'left', false ) );
		printf( '<label class="verbvo-check"><input type="radio" name="switcher_flag" value="right"%s> Flag on the right of the name</label>', checked( $s['switcher_flag'], 'right', false ) );
		printf( '<label class="verbvo-check"><input type="radio" name="switcher_flag" value="none"%s> No flags</label>', checked( $s['switcher_flag'], 'none', false ) );
		echo '<p class="verbvo-help">The menu uses your theme’s font, so it looks like part of your site.</p>';
		self::row_end();

		self::row( 'Colour', 'verbvo-accent' );
		printf( '<input id="verbvo-accent" type="color" name="accent" value="%s">', esc_attr( $s['accent'] ) );
		echo '<p class="verbvo-help">Used for the pill and the selected language.</p>';
		self::row_end();

		self::form_end();
	}

	private static function tab_headless() {
		$s = Verbvo_Settings::all();
		self::form_start( 'headless' );
		echo '<p class="verbvo-help">For sites whose pages are drawn by something else (an app, a Next.js shop) and only read content from WordPress. '
			. 'Ask for a language with <code>?vbv_lang=fr</code> on a REST address, for example <code>/wp-json/wp/v2/posts?vbv_lang=fr</code>, or send an <code>X-Verbvo-Lang</code> header. Only public, published content is translated.</p>';

		self::row( 'Headless mode' );
		printf( '<label class="verbvo-check"><input type="checkbox" name="headless" value="1"%s> Serve translated content through the REST feed</label>', checked( $s['headless'], 1, false ) );
		printf( '<label class="verbvo-check"><input type="checkbox" name="frontend" value="1"%s> Also translate this WordPress site’s own pages at /fr/ (untick if visitors never see them)</label>', checked( $s['frontend'], 1, false ) );
		self::row_end();

		self::row( 'Routes that can be translated', 'verbvo-routes' );
		printf( '<textarea id="verbvo-routes" name="headless_routes" rows="5" class="verbvo-input verbvo-mono" placeholder="/wp/v2/posts">%s</textarea>', esc_textarea( $s['headless_routes'] ) );
		echo '<p class="verbvo-help">One REST route per line; anything under it is allowed. Customer, order, cart, account and user routes are never translated.</p>';
		self::row_end();

		self::row( 'Where items live on your site', 'verbvo-paths' );
		printf( '<textarea id="verbvo-paths" name="headless_paths" rows="4" class="verbvo-input verbvo-mono" placeholder="/wp/v2/posts =&gt; /insights/{slug}&#10;/wc/store/v1/products =&gt; /product/{slug}">%s</textarea>', esc_textarea( $s['headless_paths'] ) );
		echo '<p class="verbvo-help">So Verbvo groups each item’s text under the page people actually visit.</p>';
		self::row_end();

		self::row( 'Refresh address', 'verbvo-revalidate' );
		printf( '<input id="verbvo-revalidate" name="revalidate_url" type="url" class="verbvo-input verbvo-mono" placeholder="https://example.com/api/revalidate" value="%s">', esc_attr( $s['revalidate_url'] ) );
		echo '<p class="verbvo-help">Called (https only) after a post is saved, so your site doesn’t keep showing old text. Sends <code>{"tags":["posts","posts:slug"]}</code>.</p>';
		self::row_end();

		self::row( 'Refresh secret', 'verbvo-revalidate-secret' );
		printf( '<input id="verbvo-revalidate-secret" name="revalidate_secret" type="password" autocomplete="off" class="verbvo-input verbvo-mono" placeholder="%s" value="">', esc_attr( $s['revalidate_secret'] ? 'A secret is saved. Paste a new one to replace it.' : 'Sent as Authorization: Bearer …' ) );
		if ( $s['revalidate_secret'] ) {
			echo '<label class="verbvo-check"><input type="checkbox" name="revalidate_clear" value="1"> Remove the saved secret</label>';
		}
		self::row_end();

		self::form_end();
	}

	private static function tab_exclusions() {
		self::form_start( 'exclusions' );
		self::row( 'Pages to leave alone', 'verbvo-exclude' );
		printf( '<textarea id="verbvo-exclude" name="exclude" rows="8" class="verbvo-input verbvo-mono" placeholder="/checkout&#10;/my-account&#10;/privacy">%s</textarea>', esc_textarea( Verbvo_Settings::get( 'exclude' ) ) );
		echo '<p class="verbvo-help">One address per line. Everything under it stays in the original language, and isn’t reported to Verbvo.</p>';
		self::row_end();
		self::form_end();
	}

	private static function side() {
		$s      = Verbvo_Settings::all();
		$source = Verbvo_Settings::source_lang();
		$flag  = isset( $s['switcher_flag'] ) ? $s['switcher_flag'] : 'left';
		$label = 'short' === ( isset( $s['switcher_label'] ) ? $s['switcher_label'] : 'long' ) ? strtoupper( $source ) : Verbvo_Languages::native_name( $source );
		$img   = '<img class="verbvo-flag" src="' . esc_url( VERBVO_URL . 'assets/flags/' . Verbvo_Languages::country( $source ) . '.svg' ) . '" alt="" width="20" height="14"> ';
		$inner = 'none' === $flag ? esc_html( $label ) : ( 'right' === $flag ? esc_html( $label ) . ' ' . $img : $img . esc_html( $label ) );
		echo '<div class="verbvo-card verbvo-pad"><h2>Switcher preview</h2><div class="verbvo-preview">';
		printf(
			'<span class="verbvo-pill" style="background:%s;%s">%s ▾</span>',
			esc_attr( $s['accent'] ),
			'left' === $s['switcher_position'] ? 'left:14px' : 'right:14px',
			$inner // Escaped above.
		);
		echo '</div><p class="verbvo-help">' . ( 'floating' === $s['switcher'] ? 'Floating pill · bottom ' . esc_html( $s['switcher_position'] ) . '.' : 'Not shown automatically.' ) . ' <a href="' . esc_url( self::url( 'switcher' ) ) . '">Customize</a></p></div>';
		echo '<div class="verbvo-card verbvo-pad"><h2>Add to a menu or page</h2><p class="verbvo-help">Use the shortcode. It follows the settings above, and these options override them:</p>';
		echo '<code class="verbvo-code">[verbvo_switcher style="dropdown"]</code><code class="verbvo-code">[verbvo_switcher style="list"]</code>';
		echo '<code class="verbvo-code">[verbvo_switcher label="short" flag="right"]</code><p class="verbvo-help">label: long or short · flag: left, right or none.</p></div>';
	}
}
