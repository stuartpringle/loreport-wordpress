=== LorePort ===
Contributors: loreport
Tags: newsletter, email, signup form, mailing list, authors
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 0.12.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Newsletter signup forms and your books for LorePort authors: signup block, opt-in checkboxes on comments and checkout, and your books.

== Description ==

[LorePort](https://loreport.ca) is a newsletter service for fiction authors. This plugin connects your WordPress site to your LorePort account so readers can join your lists from your site.

* **Signup form** as a block ("LorePort signup") or the `[loreport_signup]` shortcode. Choose the list, a heading and description, whether to ask for a name, the button text, a card or plain look, and a stacked or inline layout. It uses your theme's fonts, colours and button style, suits light and dark themes, and works without JavaScript.
* **Consent done properly.** Signups are treated exactly like LorePort's own signup forms: if your list asks readers to confirm by email, they get the confirmation email, and LorePort records their consent (the wording, time, IP address and browser).
* **Comment form and WooCommerce checkout checkboxes**, never ticked in advance, so commenters and customers can choose to join a list. Works with both the classic and the block checkout.
* **Tags per form:** every form, the popup and both checkboxes can tag the readers who sign up through them (`[loreport_signup tag="soul-threads-ebook"]`, or "Tag new readers" in the block and settings). A "Gets a tag" automation in LorePort can then send them something, such as a free eBook. On lists that ask readers to confirm, it waits until they do. The tags are signed into the form, so visitors can't change them.
* **No lost signups.** If LorePort can't be reached for a moment, signups wait on your site and are retried automatically.
* **Spam protection** without captchas: a hidden field, a time check, a limit per visitor and per hour for the whole site, and the same address sent only once in ten minutes.
* **Your books, from LorePort** (optional): your books and series copied to your site and kept up to date as you edit them in LorePort, shown in your theme's design with the "LorePort books" block, shortcodes or your theme's own templates: a grid of covers with buy buttons, one book, a series, or a whole book page with praise, a sample and a signup form. And progress bars for the books you're writing ("62% drafted"), from the words you log in LorePort, and your press kit for podcast hosts, festivals and the press.
* **A popup** on every page or just some, opened by any button or menu link to `#loreport-popup`, or on its own: after a delay, and on computers optionally when the visitor moves to leave. It can show an image beside the form (a book cover from the Media Library, or one of your LorePort books), a description with *italics* for book titles, and a note under the form linking to your privacy policy. Phones and tablets have their own delay and wait for a later page of the visit (Google ranks pages lower when a popup covers them as soon as someone arrives from a search). After someone closes it, it stays away for a week; after they sign up (through any LorePort form on your site) or arrive from one of your LorePort newsletters, for a year or for good (all adjustable). It never opens on its own over pages you choose or pages with a signup form already, and **Preview the popup** shows it to you while it's still switched off. It works with page caching, closes with Escape or a click outside, and takes its colours from your page.
* **LorePort inside WordPress:** your Dashboard, Newsletters (with surveys and polls, sections and layouts, and link clicks), Subscribers (with lists and signup links) and Books are LorePort's own pages, shown in the LorePort menu, so they're always the same as in LorePort. The menu itself comes from LorePort, so new pages appear without a plugin update. Plus a dashboard widget with the newest subscribers.

The plugin works on every LorePort plan, the free one included: what you can do follows your plan, so free authors get the free things (signup forms, the popup, your books, the MailPoet import, LorePort's pages inside WordPress) and paid authors get the paid ones too. On the free plan, LorePort takes up to 60 requests a minute and 5,000 a day from your site, far more than signups and book updates need; if a busy day goes over, signups wait on your site and are sent the next day, and nothing is lost.

You need a LorePort account and an API key with the "Read pen names, lists and tags" and "Send signups" permissions. To manage subscribers, lists and newsletters from WordPress, also give the key the "Show your Dashboard, Newsletters, Subscribers and Books inside your website" permission and enter your site's address on it.

== External services ==

This plugin connects to the LorePort API (https://loreport.ca/api/v1), the service that manages your mailing list and your books. Every request is made from your WordPress server with your API key; the key never reaches a browser.

* **Signups:** whenever a reader submits a signup form, or a commenter or customer ticks the newsletter box (sent once the comment is approved, or the order paid). Sent: the reader's email address, their name if given, their IP address, their browser's user agent, the list, the consent wording and where on your site they signed up.
* **Your lists, pen names and menu:** loaded for the settings page, the block editor and the LorePort menu, and refreshed every ten minutes or so while forms are shown. Nothing about readers is sent.
* **Dashboard widget:** when an administrator opens the WordPress dashboard, it loads your list totals and newest subscribers (their email addresses, names and lists) from LorePort to show them there.
* **LorePort's pages in the menu:** WordPress asks LorePort for a one-time sign-in link with your API key; everything in the frame then goes straight between your browser and LorePort.
* **Books (only if you turn it on):** your books and series are fetched from LorePort when you turn it on, every three hours, and when LorePort tells your site something changed. For that, the plugin registers a webhook with LorePort (your site's address for it, and which changes to send), and LorePort then sends your site a short signed message on each change. Book covers are downloaded from the address LorePort gives (usually loreport.ca) into your Media Library. Nothing about readers is sent.
* **Import from MailPoet (only when an administrator runs it):** your MailPoet subscribers (email addresses, names, status, signup details including IP addresses and times, tags), lists, and if chosen your sent newsletters with their totals, readers' opens and clicks, automations, form wording, confirmation email, sender addresses and saved templates are sent to LorePort.
* LorePort's terms: https://loreport.ca/terms. LorePort's API documentation: https://loreport.ca/docs/api.

== Installation ==

1. Install and activate the plugin.
2. In LorePort, go to Settings → API and webhooks and make a key with the "Read pen names, lists and tags" and "Send signups" permissions.
3. In WordPress, go to LorePort → Settings, paste the key, choose a default list, and save. Use "Test the connection" to check it.
4. Add the "LorePort signup" block to a page, or use `[loreport_signup]`. For a popup, switch it on under LorePort → Settings → Popup, and link any button or menu item to `#loreport-popup`.

== Frequently Asked Questions ==

= How do I connect a different LorePort account? =

Go to LorePort → Settings and use Disconnect. It revokes the key in LorePort (unless you untick that) and removes the key, your list choices and any signups still waiting to be sent. Then paste a key from the other account.

= My site is behind a proxy or CDN and every signup has the same IP address =

The plugin records `REMOTE_ADDR`. Behind a trusted proxy, set the real address with the `loreport_reader_ip` filter, for example from your CDN's client-IP header.

= Can I change how the form looks? =

The block has Look (card or plain), Layout (stacked or inline), colour and spacing settings. For more, set CSS custom properties on `.loreport-signup`, such as `--loreport-accent`, `--loreport-radius` and `--loreport-field-radius`, or style the `loreport-signup__*` classes; the plugin's rules are deliberately easy to override.

= Can I change the messages readers see? =

Yes, with the `loreport_signup_message` filter (it receives the message and a status: pending, subscribed, already, queued, refused, invalid, consent, limited, expired or error).

= Can I test against a development copy of LorePort? =

Define `LOREPORT_API_URL` in wp-config.php, or use the `loreport_api_url` filter.

== Screenshots ==

1. A signup form block in a book page (card style), with an inline form below it. Forms take your theme's fonts and colours.
2. The popup, opened by any button or link to #loreport-popup, or on its own after a delay.
3. The newsletter checkbox on the comment form (never ticked in advance). WooCommerce checkout gets the same.
4. The "LorePort signup" block in the editor: choose the list, heading, look, layout and button text.
5. LorePort → Settings, Information tab: adding forms, and your lists with their IDs.
6. The Popup and comment form tab.

== Changelog ==

= 0.12.2 =
* Opening the popup no longer jumps the page to the top on themes whose full-height body has an overflow of its own: scrolling stops on the body rather than the html element, and the position is put back if a theme still moves it.

= 0.12.1 =
* The popup waits while someone is typing in another form (a comment, a search box) instead of opening over it and taking the focus; it tries again a few seconds after they move on, and checks once more that it wasn't closed in the meantime.
* A theme's own popup text colour wins (`dialog.loreport-popup { color: #fff; }`): the built-in rule has zero specificity, and `--loreport-popup-color` sets it.

= 0.12.0 =
* Mood boards: the public Pinterest mood boards you attach to a book or series in LorePort show at the end of its book page and series (a card with the board's cover that links to Pinterest, and "Show the board" when you chose to show the board itself; nothing loads from Pinterest until a reader opens it). `sections="boards"` on `[loreport_book_page]` shows them alone. Changes to boards reach the site at the next regular check (every three hours) or "Sync now".
* Book blurbs and series descriptions keep your formatting from LorePort (bold, italics, lists).
* Fixes: a webhook re-registration that fails (LorePort busy or out of reach) no longer forgets the working webhook, which made book updates wait for the next check. An answer that isn't LorePort's (a firewall's check page) is no longer read as "no books", which removed the site's books until the next check. Signup retries stop when LorePort asks the site to slow down. Deleting the plugin no longer fails on some sites, network deactivation stops LorePort's book updates on every site of a network, and the dashboard widget says when LorePort couldn't be reached instead of asking for a permission. A Contributor's unpublished draft no longer gets signed tags on its signup forms: they apply once the post is published.

= 0.11.0 =
* Press kit: show the press kit you keep in LorePort (Settings → Pen names → Press kit) on your own site, with the "LorePort books" block's "Press kit" choice or `[loreport_press_kit]` (`books="no"` to leave out the books, `downloads="no"` for no download buttons). Bios with Copy buttons, photos, your chosen books with comps, content notes, ISBNs and praise, talking points, questions to ask, where you've been heard, and your press address (hidden from address-collecting bots). While the kit is public in LorePort it also offers the zip of photos and covers and the one-page sheet. If you keep your press kit elsewhere, it links there. Checked every few hours in the background. Needs Books turned on, and LorePort's latest version.

= 0.10.1 =
* The readme now says the plugin works on every LorePort plan, the free one included (LorePort changed this on 2026-12-22), with the free plan's request allowance. No code changes.

= 0.10.0 =
* Writing progress shows writing events you share in LorePort, such as 50K November: a bar of its own, and a line under the book you're writing for it. `events="no"` on `[loreport_progress]`, or the block's "Show writing events" switch, leaves them out.

= 0.9.0 =
* Writing progress: progress bars for the books whose progress you share in LorePort (Writing → a book → "Show readers how it's going"), with the same words LorePort's own pages use ("62% drafted", "In editing"). Use the "LorePort books" block's "Writing progress" choice or `[loreport_progress]` (`book="..."` for one book, `words="yes"` for "55,800 of 90,000 words", `link="loreport"` or an address on your site for the titles, `events="no"` to leave out writing events). Writing events you share in LorePort, such as 50K November, get their own bar from a month before they start until a month after they end, and a book being written for one says so under its progress. The numbers are checked every hour in the background, so pages never wait on LorePort. Needs Books turned on, and LorePort's latest version.

= 0.8.0 =
* The popup can show an image beside the form (a Media Library image or a LorePort book's cover; small above the form on phones), keeps *italics*, **bold** and line breaks in its description, and can have a note under the form with a link to your privacy policy.
* When it opens on its own: optionally when a visitor on a computer moves to leave the page; on phones and tablets after their own delay (30 seconds) and only from the second page of the visit; never over pages you choose, or pages that already have a LorePort signup form.
* Separate "remember" times: after closing it (a week by default), and after signing up (a year, or for good). Signing up through any LorePort form on the site counts, and so does arriving from a link in one of your LorePort newsletters (LorePort adds utm_source=loreport to links to your own site).
* "Preview the popup" (Settings → Popup) opens it on your home page straight away, even while it's off. Only admins see the preview.
* "Ask for their first name" for the site-wide popup.
* Tags per form: "Tag new readers" on the popup, the signup block, the comment and checkout checkboxes, and `tag="..."` on `[loreport_signup]` and `[loreport_popup]`, so a LorePort "Gets a tag" automation can send them something (it waits until they confirm, where the list asks).
* It never appears on 404 pages, feeds or embeds.
* Forms are sent in the background again, as intended (they were always reloading the page).

= 0.7.6 =
* A key made for Books only shows as "Connected for Books", with what to add to use signup forms too.
* While the key can't add subscribers, forms, the popup and the opt-in checkboxes stay hidden from visitors. Their settings tabs say why and can still be filled in; the switches that put them on the site wait until the key can.
* The WooCommerce tab only shows when WooCommerce is active.
* Import from MailPoet lists every permission it needs (imports:write and lists:read).

= 0.7.5 =
* Signups through the popup are labelled as coming from the popup, so a LorePort automation can start "only through your website's popup" (for example, to send a free eBook to readers who signed up there).

= 0.7.4 =
* Fix: "Edit in LorePort" on the books list did nothing when the API key can't show LorePort's pages inside WordPress (a books-only key). It now opens the book in LorePort, in a new tab.

= 0.7.3 =
* Books: books that are drafts in LorePort (a new book is a draft until you mark it Ready) don't show on your site: not in the grid, the featured book, series or book pages. The site's list of books marks them.

= 0.7.2 =
* Books: a store link LorePort can't count (go_url the same as the store's address) now goes straight to the store, without this site's name added to the store's address.

= 0.7.1 =
* Books: a series' own store links from LorePort (such as Amazon's page for the whole series) are kept with the series and shown as buttons by [loreport_series]. Themes get them from loreport_series_buttons( $series ) or a series' retailer_links.



= 0.7.0 =
* Books: show your books from LorePort on your site. Turn it on in LorePort → Settings → Books. The site keeps its own copy of your books and series (covers in the Media Library), updated within moments when you edit a book in LorePort, and checked every three hours as well. Show them with the "LorePort books" block or the [loreport_books], [loreport_book], [loreport_series], [loreport_featured_book], [loreport_book_page] (a book's whole page: praise, signup form, sample and series, as set up in LorePort; one page can show every book with ?book=) and [loreport_book_link] shortcodes. Books show on your site rather than linking to LorePort, unless you ask for links; themes can use loreport_get_books() and the other functions, and replace the templates. Books are edited in LorePort ("Edit in LorePort" in the list of books on this site). Needs a key with the "Read books" permission and this site's address set on the key.
* Signups from comments and WooCommerce checkout are sent in the background, so posting a comment or paying never waits on LorePort. Checkout signs the customer up once the order is paid (failed and abandoned orders no longer do).
* Spam protection: a limit for the whole site (100 signups an hour, `loreport_signups_per_hour` filter), the same address sent only once in ten minutes, and forms shown more than 30 days ago ask the reader to reload the page.
* Pages with forms no longer wait on LorePort: the lists are kept on your site and refreshed in the background, and a failed refresh isn't retried for five minutes.
* Waiting signups are sent 50 at a time, and a queue that's full turns new signups away rather than dropping earlier ones.
* Tools → Export and Erase Personal Data now include signups waiting to reach LorePort and comments' newsletter marks.
* The MailPoet import carries on if LorePort started an import but its answer was lost, and reads MailPoet's list names once per import.
* Deleting the plugin removes everything it stored, on every site of a network.
* The dashboard widget gets every list's totals in one request (LorePort sends them with the lists).
* With a key that can't show LorePort's pages (such as one that only reads books), the LorePort menu shows just the books and the settings, and doesn't keep asking LorePort for its pages. The Books tab shows LorePort's own message when a key is refused for a reason other than a missing permission.
* Smaller fixes: error messages in the import show apostrophes properly; LorePort's pages only open LorePort's own addresses; the embedded pages' messages can be translated.


= 0.6.0 =
* Import from MailPoet: on sites with MailPoet, LorePort → Settings has an "Import from MailPoet" tab. It brings your subscribers over with their status, original signup details and tags, makes a LorePort list for each MailPoet list (or adds them to one you choose), and optionally your sent newsletters with their totals, readers' opens and clicks, automations (kept until LorePort runs automations, with who already went through them), your signup form's wording and confirmation email, sender addresses and saved templates. MailPoet isn't changed, and running it again adds nothing twice. Needs a LorePort key with the "Import from another newsletter service" permission.

= 0.5.0 =
* The LorePort menu now has all of LorePort's everyday pages: Dashboard, Newsletters with Surveys & polls, Sections & layouts and Link clicks, Subscribers with Lists and Signup links, and Books. The menu comes from LorePort, so new LorePort pages show up here without a plugin update (until it's connected, or if LorePort can't be reached, the plugin shows these pages). LorePort's own settings still open in LorePort.
* The LorePort menu now opens on the Dashboard. Old links to the Subscribers, Lists and Newsletters pages still work.

= 0.4.3 =
* The settings page is in tabs: Information (adding forms, your list IDs), Popup and comment form, WooCommerce, and Connection (the API key, testing the connection and disconnecting). Each tab saves only its own settings.
* At a glance: a Connected / Not connected badge beside the settings title, and the saved API key shows as a masked key with a tick (or a warning if LorePort refuses it), with "Replace the key" to change it.
* The signup block's preview in the editor now looks like the form on the page (the form's stylesheet wasn't loaded in the editor).

= 0.4.2 =
* Disconnect (LorePort → Settings): to connect the site to a different LorePort account or pen name. It revokes the key in LorePort too, unless you untick that.
* The Refresh button on LorePort's "signed out" notice always signs in again.

= 0.4.1 =
* When LorePort's session in the frame ends (after a long idle spell), the page signs in again by itself and reopens the same page.
* The Website page is now called Settings.

= 0.4.0 =
* Subscribers, Lists and Newsletters are now LorePort's own pages, shown inside WordPress (LorePort menu): everything you do in LorePort's back end except pen names, plan, billing and sending setup, always up to date with LorePort. Needs the key's "Show Subscribers, Lists and Newsletters inside your website" permission and this site's address on the key.
* Settings moved to LorePort → Settings.

= 0.3.1 =
* Adding someone in the admin records that they agreed and how (with an optional confirmation email first), instead of treating them as a website signup.

= 0.3.0 =
* A signup popup: switch it on for every page in Settings → LorePort, or place it with [loreport_popup]. Any button or menu link to #loreport-popup opens it, and so does [loreport_popup_button]. It can also open on its own after a delay, at most once a month per visitor.
* A LorePort menu in the admin: an overview (lists with subscriber counts, recent newsletters with opens, clicks, bounces and spam complaints, plan usage) and a Subscribers page (search, filter by list and status, add someone, fix a name or email, tags, unsubscribe).
* A dashboard widget with totals and the newest subscribers.

= 0.2.3 =
* Name and email fields side by side always line up (their labels and boxes share rows), whatever the browser or extensions add.

= 0.2.2 =
* Signup forms have a consent checkbox (unticked, required) with the list's consent statement, or a plain one if the list has none. The form isn't sent without it.

= 0.2.1 =
* The signup form's designed styles (card and plain looks, inline layout, focus rings, spinner, success and error panels) now ship with the plugin; 0.2.0 had the new markup but the old stylesheet.

= 0.2.0 =
* Comment signups wait until the comment is approved; spam never signs anyone up.
* A designed signup form: card or plain look, stacked or inline layout, an optional description, the theme's button style, a success panel and a sending spinner, for light and dark themes.

= 0.1.0 =
* First version: settings, signup block and shortcode, comment and WooCommerce checkboxes, retry queue, privacy-policy text.
