# Verbvo WordPress plugin

The plugin is in `verbvo-translate/`. Zip that folder to install it.

## How it works

- `Verbvo_Frontend::detect()` takes `/fr/` off the request before WordPress reads it, so `/fr/about/` finds the page `/about/`.
- The finished page is caught with output buffering, and `Verbvo_Html` sends its text (and alt, title, placeholder,
  aria-label and description meta text) to `POST /v1/translate`, then puts the translations back without touching the markup.
  Links, forms and the canonical tag are pointed at the same language.
- Translations that are live are kept for an hour per page and language (transients). Text still waiting for approval in
  the dashboard is asked for again every 5 minutes, and the visitor sees the original meanwhile.
- `hreflang` tags and the language switcher link every language of the current page.
- Publishing a post or page schedules a background call to `POST /v1/seo/pages`.
- While connected, the plugin prints `<meta name="verbvo-plugin">` in the page head. The Verbvo script tag looks for it and does nothing if it's there, so a site never runs both.
- The key is checked, and languages and usage read, with `GET /v1/project`.

## Settings

Verbvo → General (secret key, private languages, automation), Language switcher, Exclusions.
Developing against a local API: `define( 'VERBVO_API_URL', 'http://localhost:4000' );` and `define( 'VERBVO_APP_URL', 'http://localhost:3000' );` in `wp-config.php`.

## Tests

WordPress isn't needed for these. The second one stubs the few WordPress functions it uses.

```
php verbvo-translate/tests/html-test.php
php verbvo-translate/tests/frontend-test.php
```

## Security

- Admin screens and saves need `manage_options` and a nonce. Every value saved is validated (the key against `vb_sk_…`, languages against the project's, colours with `sanitize_hex_color`, paths with `sanitize_text_field`) and every value shown is escaped.
- Translations are inserted HTML-escaped, in text and in attributes, so a translation can't add markup.
- The secret key is stored in a non-autoloaded option, never shown again after saving, and only sent over https (or to localhost while developing). Redirects to other addresses are not followed.
- Text is **not** sent to Verbvo from: 404s, searches, previews, drafts, private and password-protected posts, and WooCommerce cart, checkout and account pages. Their links still stay in the visitor's language. Change this with the `verbvo_translate_request` filter.
- Made-up addresses can't run up the word count: one page asks for at most 300 new strings, and the whole site makes at most 60 calls a minute.
- `/fr//example.com` can't become a link to another site: extra slashes are collapsed.
- Checked with PHP_CodeSniffer (WordPress security and database sniffs, PHP 7.4+ compatibility) and the tests above.

## Known limits

- Text is translated one piece at a time, between tags, so a sentence broken up by `<b>` or `<a>` is sent in parts.
- Not yet: subdomain URLs, translated slugs, the Gutenberg block (use the shortcode), the WooCommerce emails, the visual editor.
- Page caches: translated pages are cached like any other (they have their own addresses). Exclude the `verbvo_lang` cookie from the cache when using the browser-language redirect.
- Not tested inside a running WordPress yet.
