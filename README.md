# Verbvo WordPress plugin

The plugin is in `verbvo-translate/`. Zip that folder to install it.

## How it works

- `Verbvo_Frontend::detect()` takes `/fr/` off the request before WordPress reads it, so `/fr/about/` finds the page `/about/`.
- The finished page is caught with output buffering, and `Verbvo_Html` sends its text (and alt, title, placeholder,
  aria-label and description meta text) to `POST /v1/translate`, then puts the translations back without touching the markup.
  Links, forms and the canonical tag are pointed at the same language.
- Translations that are live are kept for an hour per page and language (transients). `GET /v1/changes` is asked at most once a minute, and after an edit or approval in Verbvo they're asked for again straight away. Text still waiting for approval in
  the dashboard is asked for again every 5 minutes, and the visitor sees the original meanwhile.
- `hreflang` tags and the language switcher link every language of the current page.
- Publishing a post or page schedules a background call to `POST /v1/seo/pages`.
- While connected, the plugin prints `<meta name="verbvo-plugin">` in the page head. The Verbvo script tag looks for it and does nothing if it's there, so a site never runs both.
- The key is checked, and languages and usage read, with `GET /v1/project`.

## Headless mode (v0.2.0)

For sites whose pages are drawn by something else (a Next.js shop, an app) and only read their content from WordPress.
Off unless **both** are true: `define( 'VERBVO_HEADLESS', true );` in `wp-config.php`, and "Headless mode" ticked in Verbvo → Headless
(the tab only appears when the constant is set). Existing sites that update from 0.1.0 see no change.

Ask for a language on any allowed REST address with `?vbv_lang=fr` (or an `X-Verbvo-Lang: fr` header):

```
GET /wp-json/wp/v2/posts?slug=hello&vbv_lang=fr
GET /wp-json/wc/store/v1/products?vbv_lang=fr
```

- Only public GET requests are translated. `context=edit`, errors, drafts and private posts, and the original language are left alone.
- A language must be one of the project's public languages. Anything else is ignored.
- Allowed routes are listed in Verbvo → Headless (default: posts, pages, Store API products). Orders, customers, users, cart, checkout and
  comments are refused whatever the list says.
- Which fields are translated is a per-route list (`Verbvo_Headless::field_map()`): posts and pages title, excerpt and content; products
  name, short and long description and category names. Other plugins add routes with the `verbvo_headless_fields` filter, e.g.
  `$map['/woodin/v1/home-banners'] = array( '*.caption' => 'text', '*.sub' => 'text' );`. Paths walk into the response; `*` is every item of a list;
  the type is `html` (markup kept) or `text`.
- Responses carry `X-Verbvo-Lang` and `X-Verbvo-Status: live|pending`. Text still waiting for approval comes back in the original language with
  `pending`, so the front end can cache it briefly.
- "Where items live" maps a route to the front-end path (`/wp/v2/posts => /insights/{slug}`), so Verbvo groups text by the page people visit and
  new posts are reported with that address.
- "Refresh address": after a published post is saved the plugin calls it (https only, not waiting for an answer) with
  `Authorization: Bearer <secret>` and `{"tags":["posts","posts:<slug>"],"source":"verbvo"}`, so the front end can drop its cache.
- Other code can translate one string: `apply_filters( 'verbvo_translate_string', 'Your order has shipped', 'fr' )`.
- The "also translate this site's own pages at /fr/" box turns the 0.1.0 page translation off for sites nobody visits directly.

Tests: `php verbvo-translate/tests/headless-test.php`.

## Settings

Verbvo → General (secret key, private languages, automation), Language switcher (full names or short codes, flag left, right or none, position, colour), Exclusions.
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
- Not yet: subdomain URLs, translated slugs, the Gutenberg block (use the shortcode), the WooCommerce emails, the visual editor. Headless mode does not tell the front end when a pending translation goes live (the front end sees it on its next fetch).
- Page caches: translated pages are cached like any other (they have their own addresses). Exclude the `verbvo_lang` cookie from the cache when using the browser-language redirect.
- Not tested inside a running WordPress yet.
