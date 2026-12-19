<?php
/**
 * Writing progress: the author's progress bars ("Book 4: 62% drafted").
 *
 * @package LorePort
 */

defined( 'ABSPATH' ) || exit;

/**
 * [loreport_progress] and the "Writing progress" choice of the LorePort books
 * block: the books whose progress the author shares in LorePort (GET
 * /progress). Progress changes whenever the author logs words, which sends no
 * webhook, so a copy is kept and refreshed hourly in WP-Cron: readers' page
 * views never wait on LorePort. Part of the Books module: nothing shows while
 * it's off.
 */
class LorePort_Progress {

	/** The last progress LorePort sent: items and when. */
	const OPTION = 'loreport_progress_copy';

	/** WP-Cron event that refreshes the copy. */
	const HOOK = 'loreport_refresh_progress';

	/** How old the copy may get before it's refreshed. */
	const MAX_AGE = HOUR_IN_SECONDS;

	public static function init(): void {
		add_shortcode( 'loreport_progress', array( __CLASS__, 'shortcode' ) );
		add_action( self::HOOK, array( __CLASS__, 'refresh' ) );
		add_action( 'update_option_' . LorePort_Books::OPTION, array( __CLASS__, 'forget' ) );
		add_action( 'update_option_loreport_api_key', array( __CLASS__, 'forget' ) );
	}

	/**
	 * The shared progress, from the copy. A stale copy is refreshed in the
	 * background on readers' pages, straight away in the admin and the
	 * editor's preview. A failed refresh isn't tried again for five minutes.
	 *
	 * @return array<int, array> Each with book_id, title, line, percent, stage, words, word_goal, url.
	 */
	public static function items(): array {
		if ( ! LorePort_Books::enabled() ) {
			return array();
		}
		$copy  = (array) get_option( self::OPTION, array() );
		$items = isset( $copy['items'] ) && is_array( $copy['items'] ) ? $copy['items'] : null;
		$stale = null === $items || (int) ( $copy['at'] ?? 0 ) < time() - self::MAX_AGE;
		if ( ! $stale || get_transient( 'loreport_progress_failed' ) ) {
			return $items ?? array();
		}
		$reader = ! is_admin() && ! wp_doing_cron() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		if ( $reader ) {
			if ( ! wp_next_scheduled( self::HOOK ) ) {
				wp_schedule_single_event( time(), self::HOOK );
			}

			return $items ?? array();
		}

		return self::refresh() ?? $items ?? array();
	}

	/**
	 * Fetches the progress for the Books module's pen name and keeps the copy.
	 *
	 * @return array|null Null if LorePort didn't answer.
	 */
	public static function refresh(): ?array {
		$pen_name = LorePort_Books::settings()['pen_name'];
		$response = LorePort_Client::request( 'GET', 'progress' . ( '' !== $pen_name ? '?pen_name=' . rawurlencode( $pen_name ) : '' ) );
		if ( 200 !== $response['status'] ) {
			set_transient( 'loreport_progress_failed', 1, 5 * MINUTE_IN_SECONDS );

			return null;
		}
		$items = array();
		foreach ( (array) ( $response['body']['data'] ?? array() ) as $item ) {
			if ( ! is_array( $item ) || ! preg_match( '/^[0-9a-z]{26}$/', (string) ( $item['book_id'] ?? '' ) ) ) {
				continue;
			}
			$items[] = array(
				'book_id'   => (string) $item['book_id'],
				'title'     => (string) ( $item['title'] ?? '' ),
				'line'      => (string) ( $item['line'] ?? '' ),
				'percent'   => isset( $item['percent'] ) ? max( 0, min( 100, (int) $item['percent'] ) ) : null,
				'stage'     => (string) ( $item['stage'] ?? '' ),
				'words'     => max( 0, (int) ( $item['words'] ?? 0 ) ),
				'word_goal' => isset( $item['word_goal'] ) ? max( 0, (int) $item['word_goal'] ) : null,
				'url'       => (string) ( $item['url'] ?? '' ),
				'event'     => (string) ( $item['event_line'] ?? '' ),
			);
		}
		$events = array();
		foreach ( (array) ( $response['body']['events'] ?? array() ) as $event ) {
			if ( ! is_array( $event ) || '' === (string) ( $event['line'] ?? '' ) ) {
				continue;
			}
			$book_id  = (string) ( $event['book_id'] ?? '' );
			$events[] = array(
				'heading' => (string) ( $event['heading'] ?? $event['title'] ?? '' ),
				'line'    => (string) $event['line'],
				'percent' => isset( $event['percent'] ) ? max( 0, min( 100, (int) $event['percent'] ) ) : null,
				'won'     => ! empty( $event['won'] ),
				'book_id' => preg_match( '/^[0-9a-z]{26}$/', $book_id ) ? $book_id : '',
			);
		}
		$before = (array) get_option( self::OPTION, array() );
		update_option(
			self::OPTION,
			array(
				'items'  => $items,
				'events' => $events,
				'at'     => time(),
			),
			false
		);
		delete_transient( 'loreport_progress_failed' );
		if ( ( $before['items'] ?? null ) !== $items || ( $before['events'] ?? null ) !== $events ) {
			LorePort_Books::purge_caches(); // cached pages show the new numbers
		}

		return $items;
	}

	/**
	 * The writing events the author shares (50K November), from the copy
	 * items() keeps fresh: shown from a month before each starts until a
	 * month after it ends.
	 *
	 * @return array<int, array> Each with heading, line, percent (or null), won, book_id ('' for none).
	 */
	public static function events(): array {
		self::items();
		$copy = (array) get_option( self::OPTION, array() );

		return isset( $copy['events'] ) && is_array( $copy['events'] ) ? $copy['events'] : array();
	}

	/** Forgets the copy (another key or pen name), so it's fetched again. */
	public static function forget(): void {
		delete_option( self::OPTION );
		delete_transient( 'loreport_progress_failed' );
	}

	/**
	 * [loreport_progress book="ID or slug" words="no" link="none|loreport|/book/?book={slug}" title="yes" events="yes"]
	 *
	 * Without book: every book whose progress the author shares, then their
	 * writing events. With book: that book, and events for it.
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'book'  => '',
				'words' => 'no',
				'link'  => 'none',
				'title'  => 'yes',
				'events' => 'yes',
			),
			(array) $atts,
			'loreport_progress'
		);

		return self::render( (string) $atts['book'], self::yes( $atts['words'] ), (string) $atts['link'], self::yes( $atts['title'] ), self::yes( $atts['events'] ) );
	}

	/**
	 * The progress bars.
	 *
	 * @param string $book       A book's LorePort ID or slug, or '' for all.
	 * @param bool   $words      Show "55,800 of 90,000 words".
	 * @param string $link       Where titles lead (as the books shortcodes' link).
	 * @param bool   $show_title Show each book's title.
	 * @param bool   $events     Show the author's writing events (50K November).
	 */
	public static function render( string $book, bool $words = false, string $link = 'none', bool $show_title = true, bool $events = true ): string {
		$items = self::items();
		$shown = $events ? self::events() : array();
		if ( '' !== $book ) {
			$copy  = loreport_get_book( $book );
			$id    = $copy ? $copy['id'] : $book;
			$items = array_values( array_filter( $items, fn( $i ) => $i['book_id'] === $id ) );
			$shown = array_values( array_filter( $shown, fn( $e ) => $e['book_id'] === $id ) );
		}
		if ( ! $items && ! $shown ) {
			return '';
		}
		foreach ( $items as &$item ) {
			// The book's address on this site, from the local copy (drafts aren't linked).
			$copy         = loreport_get_book( $item['book_id'] );
			$item['href'] = 'none' === $link ? '' : ( $copy ? loreport_book_link( $copy, $link ) : ( 'loreport' === $link ? $item['url'] : '' ) );
			if ( ! $events ) {
				$item['event'] = '';
			}
		}
		unset( $item );

		return LorePort_Books_Display::template(
			'progress',
			array(
				'items'      => $items,
				'events'     => $shown,
				'words'      => $words,
				'show_title' => $show_title,
			)
		);
	}

	/**
	 * Whether a yes/no option is on.
	 *
	 * @param mixed $value The option.
	 */
	private static function yes( $value ): bool {
		return in_array( strtolower( trim( (string) $value ) ), array( 'yes', 'true', '1', 'on' ), true );
	}
}
