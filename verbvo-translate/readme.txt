=== Verbvo AI Translation ===
Contributors: verbvo
Tags: translation, multilingual, ai, seo, languages
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 0.3.1
License: GPLv2 or later

Translate your site into more languages with Verbvo. Translated pages live at /fr/, /es/ and so on.

== Description ==

Verbvo translates the text of your pages with AI and lets you review it in the Verbvo dashboard. Visitors only see translations that have been approved.

* Translated pages at /fr/, /es/, ... with hreflang tags for search engines
* A language switcher with flags: a floating pill, or the [verbvo_switcher] shortcode (dropdown or list). Full names or short codes, flag left, right or off, in your theme's font
* New posts and pages are reported to Verbvo for SEO autopilot
* Optional redirect to the visitor's browser language on their first visit
* Pages you list under Exclusions stay in the original language

This plugin sends your page text to Verbvo (verbvo.com) to be translated. You need a Verbvo account and a secret key.

== Installation ==

1. Upload the verbvo-translate folder to /wp-content/plugins/ and activate it.
2. Open Verbvo in the admin menu, paste your secret key (Verbvo → Developers → API keys) and save.
3. If translated pages show a 404, open Settings → Permalinks and save once.

== Changelog ==

= 0.3.1 =
* Edits and approvals made in Verbvo now show on the site within about a minute instead of up to an hour.

= 0.3.0 =
* Language switcher: flags (drawn from files inside the plugin, no outside requests), full names (Français) or short codes (FR), flag on the left or right of the name or none, and the menu now uses your theme's font. The shortcode takes label="long|short" and flag="left|right|none" to override the settings for one spot.
* Sites that already use the switcher will now see flags on the left of each language. Choose "No flags" in Verbvo → Language switcher to keep the old look.
* Includes headless mode (0.2.0), which stays off unless you turn it on.

= 0.2.0 =
* Headless mode for sites whose pages are drawn by an app or a separate front end: translated content through the REST feed (?vbv_lang=fr), a field list per route, a refresh call to the front end after saves, and a verbvo_translate_string filter. Off unless VERBVO_HEADLESS is true in wp-config.php.

= 0.1.0 =
* First version.
