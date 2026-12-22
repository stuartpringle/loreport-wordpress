# LorePort for WordPress

The WordPress plugin for [LorePort](https://loreport.ca), the newsletter service for fiction authors: a signup form block and shortcode, opt-in checkboxes on the comment form and WooCommerce checkout, and the author's books (the Books module). It uses LorePort's public API ([docs](https://loreport.ca/docs/api)).

`readme.txt` is the WordPress.org description. Decision record: D-029 in the LorePort repository.

## Layout

- `loreport.php`: plugin header and bootstrap.
- `includes/`: one class per job. `LorePort_Client` (API calls), `LorePort_Settings` (LorePort → Settings), `LorePort_Admin` (the LorePort menu, built from LorePort's `GET /embed-menu` and cached for a day, with a built-in fallback: LorePort's pages embedded in a frame; dashboard widget), `LorePort_Popup`, `LorePort_Signups` (sending signups, form handling, spam checks, retry queue), `LorePort_Form` (shortcode and block rendering), `LorePort_Comments`, `LorePort_WooCommerce`, `LorePort_Privacy`, `LorePort_MailPoet` (read-only access to MailPoet's tables), `LorePort_Import` (the "Import from MailPoet" tab and its step runner, LorePort D-040), and the Books module (LorePort D-052): `LorePort_Books` (the local copy, sync, webhook), `LorePort_Books_Display` (shortcodes, block, templates), `LorePort_Books_Admin` (the Books tab and the read-only list) and `functions-loreport-books.php` (functions for themes).
- `blocks/signup/`, `blocks/books/`: the blocks. Plain JavaScript using the editor's own scripts, so there's no build step; `index.asset.php` lists its dependencies by hand.
- `assets/`: the form's CSS, the small script that sends forms in the background, and `import.js`, which runs the MailPoet import step by step.
- `templates/`: the Books module's templates (`books.php`, `book.php`, `series.php`). A theme replaces one by copying it to `loreport/<name>.php` in its own folder.
- `uninstall.php`: removes everything the plugin stored (options, transients, the copied books and their covers, comment marks, scheduled events) on every site of a network, and the books webhook in LorePort.

## Books module

Off until turned on in LorePort → Settings → Books. Then:

- **Storage.** Books and series are posts of two private post types, `loreport_book` and `loreport_series` (no front-end URLs, no editing: `map_meta_cap` refuses edit and delete). The API record, cleaned to its known fields, is in `_loreport_data`; the LorePort ID in `_loreport_id`. Covers are copied into the Media Library (JPEG, PNG, GIF or WebP only) and copied again only when LorePort's `cover.hash` changes.
- **Staying current.** The plugin registers its own webhook with its key (`POST /api/v1/webhooks`, `book.*` and `series.*`), at `/wp-json/loreport/v1/books-webhook`. LorePort accepts it only on the key's website, so the author sets the site's address on the key. Messages are checked against the signing secret (HMAC-SHA256 of `t.body`, at most five minutes old); the receiver answers at once (202) and a WP-Cron event fetches the record from the API, rather than trusting the message (LorePort waits only 10 seconds and turns a webhook off after 20 failures). A full sync runs every three hours and from "Sync now", and registers the webhook again each time, which also turns it back on if LorePort had turned it off. Turning the module on, changing the pen name or the key registers the webhook straight away and syncs in the background, copying at most 8 covers per run (the rest a minute later). The webhook is removed in LorePort when the module is turned off, the key replaced, the site disconnected or the plugin deactivated. With the module off, the copies stay but nothing is shown. After a change, page caches are purged (W3 Total Cache, WP Super Cache, WP Rocket, LiteSpeed) and `loreport_books_changed` fires.
- **Showing them.** Everything is drawn on the site from its copy, in the theme's design, through templates in `templates/` that a theme replaces with its own `loreport/<name>.php`: `[loreport_books]` (a grid of covers with buy buttons, or `layout="list"`), `[loreport_book]`, `[loreport_series]`, `[loreport_featured_book]`, `[loreport_book_page]` (`book-page.php`: the book, then the sections the author switched on in LorePort, in their order: praise, the signup form for the book's list, the sample, the rest of the series; without `slug` it shows `?book=`, so one page serves every book, and the browser title becomes the book's) and `[loreport_book_link]` (a link to the LorePort page). Nothing links to LorePort unless asked: `link="none|loreport|/book/?book={slug}"` decides where covers and titles lead. The "LorePort books" block offers the same, including a book's page. Copies saved before a version that keeps more fields are saved again at the next sync (`LorePort_Books::SHAPE`), since LorePort's `updated_at` doesn't change when the API gains a field.
- **Press kit.** `LorePort_Press_Kit`: `[loreport_press_kit]` and the block's "Press kit" choice draw `templates/press-kit.php` from LorePort's `GET /press-kits` (the module's pen name, or the first kit). Kits send no webhook, so a cleaned copy (`loreport_press_kit_copy`, not autoloaded) is refreshed every three hours in WP-Cron (`loreport_refresh_press_kit`), the same way as progress. An `own` kit renders only a link. The contact address goes through `antispambot()`; Copy buttons use `assets/press-kit.js`, enqueued only with the kit.
- **Writing progress.** `LorePort_Progress`: `[loreport_progress]` and the block's "Writing progress" choice draw `templates/progress.php` from LorePort's `GET /progress` (books whose progress the author shares, for the module's pen name). Progress changes whenever the author logs words, which sends no webhook, so a copy (`loreport_progress_copy`, not autoloaded) is refreshed hourly in WP-Cron (`loreport_refresh_progress`), straight away in the admin and editor; a failed refresh waits five minutes; page caches are purged only when the numbers changed.
- **For themes.** `loreport_get_books( [ 'series' => ..., 'limit' => ..., 'exclude' => [...] ] )`, `loreport_get_book( $id_or_slug )`, `loreport_get_series( $id_or_slug = '' )`, `loreport_get_featured_book()`, `loreport_book_buttons( $book )` (the author's button text, through LorePort's click counter with `src` set to this site), `loreport_series_buttons( $series )` (the same for a series' own store links), `loreport_book_series_line( $book )`, `loreport_book_cover( $book, $size )`, `loreport_book_link( $book, $link )`, `loreport_book_page_sections( $book )` and `loreport_requested_book()`. Filters: `loreport_books`, `loreport_book_buttons`, `loreport_series_buttons`, `loreport_book_link`.

## Rules

- Everything is prefixed `loreport_` / `LorePort_`. Escape all output, sanitize all input.
- The API key never leaves the server.
- The Books module sends nothing about readers: it only reads books and series.
- Readers' details are sent only to `POST /api/v1/signups` (the retry queue keeps them at most a week, and Tools → Export/Erase Personal Data cover it), and, when an administrator runs "Import from MailPoet", to LorePort's `/api/v1/imports` endpoints. The import only reads MailPoet's tables, never changes them.
- Checkboxes are never ticked by default (CASL, GDPR).
- Readers' page views never wait on LorePort: the lists are a saved copy refreshed in WP-Cron, comment and checkout signups are queued and sent by WP-Cron, and the books are a local copy.
- Public signups are limited per IP (5 in ten minutes, `loreport_signups_per_ip`), per site (100 an hour, `loreport_signups_per_hour`) and per address (once in ten minutes); form tokens last 30 days.
- Supports WordPress 6.4+ and PHP 8.0+.

## Testing

On a throwaway WordPress site with WooCommerce (never a client site). Point it at a LorePort copy with `define( 'LOREPORT_API_URL', 'https://...' );` in `wp-config.php` if needed. Check with the Plugin Check plugin before a release.

The MailPoet reader was also checked, with Stuart's go-ahead, against gracepringle.com's real MailPoet data (2026-11-18): the classes were loaded for one `wp eval-file` run only, read-only, with progress in memory, sending to LorePort dev. Nothing was installed or written on that site.

## Licence

GPL-2.0-or-later. See `LICENSE`.
