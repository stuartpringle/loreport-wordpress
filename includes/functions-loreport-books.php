<?php
/**
 * Functions for themes: the author's books from LorePort, from this site's
 * own copy (so they cost no request to LorePort). See the Books module in
 * README.md.
 *
 * @package LorePort
 */

defined( 'ABSPATH' ) || exit;

/**
 * The author's books, in their order: series in the author's order, each in
 * reading order, then standalones, newest first.
 *
 * Each book is an array: id, pen_name_id, slug, title, subtitle, series_id,
 * series_name, series_number, tagline, pitch, blurb, blurb_html (the author's
 * formatting), card_blurb, card_blurb_html, mood_boards (public Pinterest boards:
 * id, name, url, cover_url, embed_url), cover_url, cover_id (the
 * Media Library copy, 0 if none), release_date (Y-m-d or ''), featured, url
 * (its LorePort page), page_published, signup_list_id (the list its page's
 * signup form joins, or ''), page (what its book page shows below the book:
 * sections, praise, sample; see loreport_book_page_sections()), formats,
 * retailer_links and post_id. Drafts (a book's status in LorePort) are never
 * included, here or in loreport_get_book() and the featured book.
 *
 * @param array $args series (a series ID: only its books), limit (how many),
 *                    exclude (book IDs to leave out).
 * @return array<int, array>
 */
function loreport_get_books( array $args = array() ): array {
	$args  = wp_parse_args(
		$args,
		array(
			'series'  => '',
			'limit'   => 0,
			'exclude' => array(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- filters an array, not a query.
		)
	);
	$books = LorePort_Books::shown(); // drafts never show
	if ( '' !== (string) $args['series'] ) {
		$books = array_values( array_filter( $books, fn( $b ) => $b['series_id'] === (string) $args['series'] ) );
	}
	if ( $args['exclude'] ) {
		$books = array_values( array_filter( $books, fn( $b ) => ! in_array( $b['id'], (array) $args['exclude'], true ) ) );
	}
	if ( (int) $args['limit'] > 0 ) {
		$books = array_slice( $books, 0, (int) $args['limit'] );
	}

	/**
	 * The books a theme or shortcode is about to show.
	 *
	 * @param array $books The books.
	 * @param array $args  What was asked for.
	 */
	return (array) apply_filters( 'loreport_books', $books, $args );
}

/**
 * One book, by its LorePort ID or its slug.
 *
 * @param string $id_or_slug LorePort ID or slug.
 */
function loreport_get_book( string $id_or_slug ): ?array {
	foreach ( LorePort_Books::shown() as $book ) {
		if ( $book['id'] === $id_or_slug || $book['slug'] === $id_or_slug ) {
			return $book;
		}
	}

	return null;
}

/**
 * The book named in the page's address (?book=the-slug), for one page that
 * shows whichever book a reader picked: [loreport_book_page] with no book.
 */
function loreport_requested_book(): ?array {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which public book to show.
	$slug = isset( $_GET['book'] ) ? sanitize_title( wp_unslash( (string) $_GET['book'] ) ) : '';

	return '' !== $slug ? loreport_get_book( $slug ) : null;
}

/**
 * Where a book's cover and title lead, as the shortcodes' "link" option says:
 * "none" (nowhere), "loreport" (its page on LorePort, once published), or an
 * address on this site with {slug} or {id} in it, such as "/book/?book={slug}"
 * (a page with [loreport_book_page] on it) or "/books/{slug}/".
 *
 * @param array  $book A book.
 * @param string $link The link option.
 * @return string The address, or '' for no link.
 */
function loreport_book_link( array $book, string $link ): string {
	$link = trim( $link );
	if ( '' === $link || 'none' === $link ) {
		$url = '';
	} elseif ( 'loreport' === $link ) {
		$url = $book['page_published'] ? $book['url'] : '';
	} elseif ( str_starts_with( $link, '/' ) || str_starts_with( $link, 'https://' ) || str_starts_with( $link, 'http://' ) ) {
		$url = strtr(
			$link,
			array(
				'{slug}' => rawurlencode( $book['slug'] ),
				'{id}'   => rawurlencode( $book['id'] ),
			)
		);
		$url = esc_url_raw( str_starts_with( $url, '/' ) ? home_url( $url ) : $url );
	} else {
		$url = '';
	}

	/**
	 * Where a book links to in the books grid and series lists.
	 *
	 * @param string $url  The address, or '' for none.
	 * @param array  $book The book.
	 * @param string $link The shortcode's link option.
	 */
	return (string) apply_filters( 'loreport_book_link', $url, $book, $link );
}

/**
 * The sections a book page shows below the book, in the author's order:
 * "praise", "join" (the signup form), "sample" and "series".
 *
 * @param array $book A book.
 * @return string[]
 */
function loreport_book_page_sections( array $book ): array {
	$sections = (array) ( $book['page']['sections'] ?? array() );
	if ( '' === $book['signup_list_id'] ) {
		$sections = array_diff( $sections, array( 'join' ) );
	}
	if ( '' === $book['series_id'] ) {
		$sections = array_diff( $sections, array( 'series' ) );
	}
	// Public mood boards come last, as on LorePort's own book page.
	if ( array() !== ( $book['mood_boards'] ?? array() ) ) {
		$sections[] = 'boards';
	}

	return array_values( $sections );
}

/**
 * The author's series in their order, or one series by ID or slug.
 *
 * Each series: id, pen_name_id, slug, name, description, position, url,
 * page_published, book_ids (reading order), start_book_id (where new
 * readers should start) and retailer_links (where to buy the whole series,
 * shaped like a book's; see loreport_series_buttons()).
 *
 * @param string $id_or_slug Leave empty for all.
 * @return array|null All series (a list), or one series (null if not found).
 */
function loreport_get_series( string $id_or_slug = '' ): ?array {
	$series = LorePort_Books::series();
	if ( '' === $id_or_slug ) {
		return array_values( $series );
	}
	foreach ( $series as $one ) {
		if ( $one['id'] === $id_or_slug || ( '' !== $one['slug'] && $one['slug'] === $id_or_slug ) ) {
			return $one;
		}
	}

	return null;
}

/** The featured book: chosen in LorePort → Settings → Books, else the one featured in LorePort. */
function loreport_get_featured_book(): ?array {
	return LorePort_Books::featured();
}

/**
 * "Book 2 of The Drowned Coast", the series' name, or ''.
 *
 * @param array $book A book.
 */
function loreport_book_series_line( array $book ): string {
	if ( '' === $book['series_name'] ) {
		return '';
	}

	/* translators: 1: number in the series, 2: series name */
	return '' !== $book['series_number'] ? sprintf( __( 'Book %1$s of %2$s', 'loreport' ), $book['series_number'], $book['series_name'] ) : $book['series_name'];
}

/**
 * A store link's address: LorePort's click counter with this site as the
 * source, or the store's own address when LorePort gave no counted link
 * (go_url empty or the same as url), so a store never gets ?src.
 *
 * @param array  $link A store link.
 * @param string $host This site's host name.
 */
function loreport_counted_url( array $link, string $host ): string {
	if ( '' === $link['go_url'] || $link['go_url'] === $link['url'] ) {
		return $link['url'];
	}

	return add_query_arg( 'src', rawurlencode( $host ), $link['go_url'] );
}

/**
 * The book's buy buttons, in the author's order: the author's own text or
 * one made from store and format ("Read on Kindle", "Paperback"), going
 * through LorePort's click counter with this site as the source.
 *
 * @param array $book A book.
 * @return array<int, array{label: string, url: string, retailer: string}>
 */
function loreport_book_buttons( array $book ): array {
	$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$buttons = array();
	foreach ( $book['retailer_links'] as $link ) {
		$url       = loreport_counted_url( $link, $host );
		$buttons[] = array(
			'label'    => $link['custom_label'] ?: ( $link['default_label'] ?: $link['label'] ),
			'url'      => $url,
			'retailer' => $link['retailer'],
		);
	}

	/**
	 * A book's buy buttons.
	 *
	 * @param array $buttons Each with label, url and retailer.
	 * @param array $book    The book.
	 */
	return (array) apply_filters( 'loreport_book_buttons', $buttons, $book );
}

/**
 * The series' own buy buttons (such as Amazon's series page), in the
 * author's order, through LorePort's click counter with this site as the
 * source.
 *
 * @param array $series A series.
 * @return array<int, array{label: string, url: string, retailer: string}>
 */
function loreport_series_buttons( array $series ): array {
	$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$buttons = array();
	foreach ( (array) ( $series['retailer_links'] ?? array() ) as $link ) {
		$buttons[] = array(
			'label'    => $link['custom_label'] ?: ( $link['default_label'] ?: $link['label'] ),
			'url'      => loreport_counted_url( $link, $host ),
			'retailer' => $link['retailer'],
		);
	}

	/**
	 * A series' buy buttons.
	 *
	 * @param array $buttons Each with label, url and retailer.
	 * @param array $series  The series.
	 */
	return (array) apply_filters( 'loreport_series_buttons', $buttons, $series );
}

/**
 * The cover as an <img> (the Media Library copy, with srcset and lazy
 * loading), or '' without one.
 *
 * @param array        $book A book.
 * @param string|int[] $size Image size.
 * @param array        $attr Extra attributes.
 */
function loreport_book_cover( array $book, $size = 'medium', array $attr = array() ): string {
	/* translators: %s: book title */
	$attr += array( 'alt' => sprintf( __( 'Cover of %s', 'loreport' ), $book['title'] ) );
	if ( $book['cover_id'] ) {
		return (string) wp_get_attachment_image( $book['cover_id'], $size, false, $attr );
	}
	if ( '' !== $book['cover_url'] ) {
		return sprintf( '<img src="%s" alt="%s" loading="lazy" decoding="async">', esc_url( $book['cover_url'] ), esc_attr( $attr['alt'] ) );
	}

	return '';
}
