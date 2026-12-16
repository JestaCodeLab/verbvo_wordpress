<?php
/**
 * Plugin Name:       Verbvo AI Translation
 * Description:       Translate your WordPress site into more languages with Verbvo. Translated pages live at /fr/, /es/ and so on, with a language switcher and SEO tags.
 * Version:           0.3.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Verbvo
 * Author URI:        https://verbvo.com
 * License:           GPL-2.0-or-later
 * Text Domain:       verbvo-translate
 */

defined( 'ABSPATH' ) || exit;

define( 'VERBVO_VERSION', '0.3.0' );
define( 'VERBVO_FILE', __FILE__ );
define( 'VERBVO_DIR', plugin_dir_path( __FILE__ ) );
define( 'VERBVO_URL', plugin_dir_url( __FILE__ ) );

require_once VERBVO_DIR . 'includes/class-verbvo-languages.php';
require_once VERBVO_DIR . 'includes/class-verbvo-settings.php';
require_once VERBVO_DIR . 'includes/class-verbvo-api.php';
require_once VERBVO_DIR . 'includes/class-verbvo-html.php';
require_once VERBVO_DIR . 'includes/class-verbvo-frontend.php';
require_once VERBVO_DIR . 'includes/class-verbvo-switcher.php';
require_once VERBVO_DIR . 'includes/class-verbvo-pages.php';
require_once VERBVO_DIR . 'includes/class-verbvo-headless.php';

Verbvo_Frontend::init();
Verbvo_Switcher::init();
Verbvo_Pages::init();
Verbvo_Headless::init(); // Does nothing unless VERBVO_HEADLESS is true in wp-config.php and headless mode is ticked.

if ( is_admin() ) {
	require_once VERBVO_DIR . 'includes/class-verbvo-admin.php';
	Verbvo_Admin::init();
}
