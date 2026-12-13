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

## Known limits

- Text is translated one piece at a time, between tags, so a sentence broken up by `<b>` or `<a>` is sent in parts.
- Not yet: subdomain URLs, translated slugs, the Gutenberg block (use the shortcode), the WooCommerce emails, the visual editor.
- Page caches: translated pages are cached like any other (they have their own addresses). Exclude the `verbvo_lang` cookie from the cache when using the browser-language redirect.
- Not tested inside a running WordPress yet.
