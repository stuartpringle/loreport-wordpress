<?php
/**
 * The Books module: a local copy of the author's books and series from
 * LorePort (LorePort D-052).
 *
 * @package LorePort
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keeps a read-only copy of the pen name's books and series in WordPress, so
 * readers' page views never wait on LorePort and page caches work as usual.
 *
 * - Books and series are stored as posts of two private post types, with the
 *   API's record in post meta. Covers are copied into the Media Library, and
 *   copied again only when LorePort says the file changed.
 * - Kept up to date by LorePort's book.* and series.* webhooks (the plugin
 *   registers its own endpoint with its key), with a full check every three
 *   hours as a backup, and a "Sync now" button.
 * - LorePort is the one place books are edited: in WordPress they're read-only,
 *   with "Edit in LorePort" links.
 */
class LorePort_Books {

	/** Post type for books. */
	const BOOK_TYPE = 'loreport_book';

	/** Post type for series. */
	const SERIES_TYPE = 'loreport_series';

	/** The module's settings: enabled, pen_name, featured. */
	const OPTION = 'loreport_books';

	/** The webhook this site registered with LorePort: id, url, secret, error. Not autoloaded. */
	const WEBHOOK_OPTION = 'loreport_books_webhook';

	/** The last sync: time, counts, error. Not autoloaded. */
	const STATE_OPTION = 'loreport_books_state';

	/** WP-Cron event for the regular check. */
	const CRON = 'loreport_books_check';

	/** WP-Cron event for a sync soon (after settings change, or to copy more covers). */
	const SYNC_SOON = 'loreport_books_sync_soon';

	/** WP-Cron event that fetches one book or series a webhook named. */
	const REFRESH = 'loreport_books_refresh';

	/** Covers copied per sync, so one run stays well inside PHP's time limit; the rest follow a minute later. */
	const COVERS_PER_RUN = 8;

	/** The events the plugin asks LorePort for. */
	const EVENTS = array( 'book.created', 'book.updated', 'book.deleted', 'series.created', 'series.updated', 'series.deleted' );

	/** Meta key holding the LorePort ID on book, series and cover posts. */
	const ID_META = '_loreport_id';

	/**
	 * What a saved copy holds. Raised when the plugin keeps more of a book,
	 * so copies saved before are saved again even though LorePort's
	 * updated_at hasn't changed. 2: the book page (praise, sample, sections).
	 * 3: the book's status (draft or ready). 4: its public mood boards and formatted blurb.
	 */
	const SHAPE = 4;

	/** Books and series read this request (post ID => record), so templates don't query twice. */
	private static ?array $books_cache  = null;
	private static ?array $series_cache = null;

	/** Why the last request to LorePort failed. */
	private static ?string $last_error = null;

	/** Covers this run may still copy, and whether some had to wait. */
	private static int $cover_budget = PHP_INT_MAX;
	private static bool $covers_waiting = false;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_post_types' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- every three hours.
		add_action( self::CRON, array( __CLASS__, 'scheduled_sync' ) );
		add_action( self::SYNC_SOON, array( __CLASS__, 'scheduled_sync' ) );
		add_action( self::REFRESH, array( __CLASS__, 'scheduled_refresh' ), 10, 2 );
		add_filter( 'map_meta_cap', array( __CLASS__, 'read_only' ), 10, 4 );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'settings_changed' ), 10, 2 );
		add_action( 'add_option_' . self::OPTION, fn( $option, $value ) => self::settings_changed( array(), $value ), 10, 2 );
		// A new key: remove the webhook registered with the old one, and register with the new.
		add_action( 'update_option_loreport_api_key', array( __CLASS__, 'key_changed' ), 10, 2 );
		add_action( 'add_option_loreport_api_key', fn() => self::key_changed( '', LorePort_Settings::api_key() ), 10, 0 );
		// Disconnect: remove it while the key is still saved ("delete_option" runs before the option goes).
		add_action(
			'delete_option',
			function ( $option ) {
				if ( 'loreport_api_key' === $option ) {
					self::unregister_webhook();
				}
			}
		);
		add_action( 'admin_post_loreport_books_sync', array( __CLASS__, 'sync_now' ) );
		// The regular check, put back if anything cleared it (a cron clean-up plugin, a migration).
		add_action( 'admin_init', fn() => self::enabled() && self::schedule() );
	}

	/* ---------------------------------------------------------------- Settings */

	/**
	 * The module's settings.
	 *
	 * @return array{enabled: bool, pen_name: string, featured: string}
	 */
	public static function settings(): array {
		$saved = (array) get_option( self::OPTION, array() );

		return array(
			'enabled'  => ! empty( $saved['enabled'] ),
			'pen_name' => (string) ( $saved['pen_name'] ?? '' ),
			'featured' => (string) ( $saved['featured'] ?? '' ),
		);
	}

	public static function enabled(): bool {
		return self::settings()['enabled'];
	}

	/**
	 * Cleans the Books tab's form.
	 *
	 * @param mixed $value Submitted settings.
	 */
	public static function sanitize( $value ): array {
		$value = (array) $value;
		$id    = fn( $v ) => preg_match( '/^[0-9a-z]{26}$/', (string) $v ) ? (string) $v : '';

		return array(
			'enabled'  => ! empty( $value['enabled'] ),
			'pen_name' => $id( $value['pen_name'] ?? '' ),
			'featured' => $id( $value['featured'] ?? '' ),
		);
	}

	/**
	 * After the Books tab is saved: turning the module on registers the
	 * webhook and copies the books; turning it off stops both. Changing the
	 * pen name copies again (the other pen name's books are removed).
	 *
	 * @param mixed $old Previous settings.
	 * @param mixed $new New settings.
	 */
	public static function settings_changed( $old, $new ): void {
		$old = self::sanitize( $old );
		$new = self::sanitize( $new );
		delete_transient( 'loreport_status' ); // the permissions needed changed
		if ( ! $new['enabled'] ) {
			if ( $old['enabled'] ) {
				self::unregister_webhook();
				self::unschedule();
				self::purge_caches(); // pages stop showing the books
			}

			return;
		}
		self::schedule();
		if ( ! $old['enabled'] || $old['pen_name'] !== $new['pen_name'] || ! self::webhook() ) {
			// Registering is one quick request; the copying runs straight after, in the background.
			self::register_webhook();
			self::sync_soon();
		} elseif ( $old['featured'] !== $new['featured'] ) {
			self::purge_caches();
		}
	}

	/**
	 * A new API key: register the webhook with it and copy again.
	 *
	 * @param mixed $old Previous key.
	 * @param mixed $new New key.
	 */
	public static function key_changed( $old, $new ): void {
		if ( $old === $new || '' === (string) $new || ! self::enabled() ) {
			return;
		}
		self::unregister_webhook( (string) $old );
		self::register_webhook();
		self::sync_soon();
	}

	/**
	 * Plugin deactivated: LorePort stops sending (the webhook address would answer "not found").
	 * Network-wide, on every site of the network, since WordPress runs this only for the current one.
	 *
	 * @param bool $network_wide Deactivated for the whole network.
	 */
	public static function deactivate( $network_wide = false ): void {
		self::each_site( (bool) $network_wide, array( __CLASS__, 'deactivate_site' ) );
	}

	/** Deactivates the module on the current site. */
	public static function deactivate_site(): void {
		if ( self::enabled() ) {
			self::unregister_webhook();
		}
		self::unschedule();
	}

	/**
	 * Plugin activated again: back as it was (on every site, when network-wide).
	 *
	 * @param bool $network_wide Activated for the whole network.
	 */
	public static function activate( $network_wide = false ): void {
		self::each_site( (bool) $network_wide, array( __CLASS__, 'activate_site' ) );
	}

	/**
	 * Runs a callback on this site, or on every site of the network.
	 *
	 * @param bool     $network_wide Every site.
	 * @param callable $callback     What to run.
	 */
	private static function each_site( bool $network_wide, callable $callback ): void {
		if ( ! $network_wide || ! is_multisite() ) {
			$callback();
			return;
		}
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site ) {
			switch_to_blog( $site );
			$callback();
			restore_current_blog();
		}
	}

	/** Activates the module on the current site. */
	public static function activate_site(): void {
		if ( self::enabled() && '' !== LorePort_Settings::api_key() ) {
			self::schedule();
			self::register_webhook();
			self::sync_soon();
		}
	}

	private static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON );
		wp_clear_scheduled_hook( self::SYNC_SOON );
		wp_unschedule_hook( self::REFRESH );
	}

	/* ---------------------------------------------------------------- Storage */

	public static function register_post_types(): void {
		$common = array(
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_in_rest'        => false,
			'show_in_nav_menus'   => false,
			'rewrite'             => false,
			'query_var'           => false,
			'capability_type'     => 'post',
			'capabilities'        => array( 'create_posts' => 'do_not_allow' ),
			'map_meta_cap'        => true,
		);
		register_post_type(
			self::BOOK_TYPE,
			$common + array(
				'labels'       => array(
					'name'          => __( 'Books from LorePort', 'loreport' ),
					'singular_name' => __( 'Book from LorePort', 'loreport' ),
					'menu_name'     => __( 'Books on this site', 'loreport' ),
					'all_items'     => __( 'Books on this site', 'loreport' ),
					'search_items'  => __( 'Search books', 'loreport' ),
					'not_found'     => __( 'No books copied from LorePort yet.', 'loreport' ),
				),
				// Listed under the LorePort menu once the module is on (LorePort_Books_Admin).
				'show_ui'      => self::enabled(),
				'show_in_menu' => false,
				'supports'     => array( 'title', 'thumbnail' ),
			)
		);
		register_post_type(
			self::SERIES_TYPE,
			$common + array(
				'labels'  => array(
					'name'          => __( 'Series from LorePort', 'loreport' ),
					'singular_name' => __( 'Series from LorePort', 'loreport' ),
				),
				'show_ui' => false,
			)
		);
	}

	/**
	 * Copies from LorePort can't be edited, deleted or made in WordPress: they'd
	 * only be overwritten by the next sync. Edit the book in LorePort instead.
	 *
	 * @param string[] $caps    Capabilities needed.
	 * @param string   $cap     Capability asked for.
	 * @param int      $user_id User.
	 * @param array    $args    Usually the post ID.
	 */
	public static function read_only( array $caps, string $cap, int $user_id, array $args ): array {
		if ( in_array( $cap, array( 'edit_post', 'delete_post' ), true ) && isset( $args[0] ) ) {
			$type = get_post_type( (int) $args[0] );
			if ( self::BOOK_TYPE === $type || self::SERIES_TYPE === $type ) {
				return array( 'do_not_allow' );
			}
		}

		return $caps;
	}

	/**
	 * The local post for a LorePort ID.
	 *
	 * @param string $type     Post type.
	 * @param string $lorepost LorePort ID.
	 */
	private static function find_post( string $type, string $lorepost ): ?WP_Post {
		$posts = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => 'any',
				'posts_per_page'   => 1,
				'no_found_rows'    => true,
				'meta_key'         => self::ID_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one indexed key, only on syncs.
				'meta_value'       => $lorepost, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		return $posts[0] ?? null;
	}

	/**
	 * Every local post of a type, keyed by LorePort ID.
	 *
	 * @param string $type Post type.
	 * @return array<string, WP_Post>
	 */
	private static function all_posts( string $type ): array {
		$posts = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => 'any',
				'posts_per_page'   => -1,
				'no_found_rows'    => true,
			)
		);
		$by_id = array();
		foreach ( $posts as $post ) {
			$by_id[ (string) get_post_meta( $post->ID, self::ID_META, true ) ] = $post;
		}

		return $by_id;
	}

	/**
	 * Saves a book from LorePort, unless the copy is already up to date.
	 *
	 * @param array $book A book as GET /books/{id} returns it.
	 * @return bool Whether anything changed.
	 */
	public static function save_book( array $book ): bool {
		$id = (string) ( $book['id'] ?? '' );
		if ( ! preg_match( '/^[0-9a-z]{26}$/', $id ) || '' === (string) ( $book['title'] ?? '' ) ) {
			return false;
		}
		$post = self::find_post( self::BOOK_TYPE, $id );
		$data = self::clean_book( $book );
		// Compared whole, not by updated_at: some of what's kept (its mood boards) changes without the book changing.
		if ( $post && get_post_meta( $post->ID, '_loreport_data', true ) === $data
			&& self::SHAPE === (int) get_post_meta( $post->ID, '_loreport_shape', true ) ) {
			// The book is up to date; only a cover that couldn't be copied last time is tried again (once a day).
			return self::copy_cover( $post->ID, $book );
		}

		// wp_insert_post() unslashes what it's given (meta included), so slash it first or backslashes are lost.
		$post_id = wp_insert_post(
			wp_slash(
				array(
				'ID'           => $post ? $post->ID : 0,
				'post_type'    => self::BOOK_TYPE,
				'post_status'  => 'publish',
				'post_title'   => sanitize_text_field( (string) $book['title'] ),
				'post_name'    => sanitize_title( (string) ( $book['slug'] ?? $book['title'] ) ),
				'post_excerpt' => sanitize_textarea_field( (string) ( $book['pitch'] ?? '' ) ),
				'post_content' => '',
				'meta_input'   => array(
					self::ID_META          => $id,
					'_loreport_data'       => $data,
					'_loreport_updated_at' => sanitize_text_field( (string) ( $book['updated_at'] ?? '' ) ),
					'_loreport_series_id'  => (string) ( $book['series_id'] ?? '' ),
					'_loreport_shape'      => self::SHAPE,
				),
				)
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return false;
		}
		self::copy_cover( $post_id, $book );
		self::$books_cache = null;

		return true;
	}

	/**
	 * Saves a series from LorePort.
	 *
	 * @param array $series A series as GET /series/{id} returns it.
	 * @return bool Whether anything changed.
	 */
	public static function save_series( array $series ): bool {
		$id = (string) ( $series['id'] ?? '' );
		if ( ! preg_match( '/^[0-9a-z]{26}$/', $id ) ) {
			return false;
		}
		$post = self::find_post( self::SERIES_TYPE, $id );
		$data = self::clean_series( $series );
		if ( $post && get_post_meta( $post->ID, '_loreport_data', true ) === $data ) {
			return false;
		}
		$post_id = wp_insert_post(
			wp_slash(
				array(
				'ID'          => $post ? $post->ID : 0,
				'post_type'   => self::SERIES_TYPE,
				'post_status' => 'publish',
				'post_title'  => $data['name'],
				'post_name'   => sanitize_title( $data['slug'] ?: $data['name'] ),
				'menu_order'  => $data['position'],
				'meta_input'  => array(
					self::ID_META    => $id,
					'_loreport_data' => $data,
				),
				)
			),
			true
		);
		self::$series_cache = null;

		return ! is_wp_error( $post_id );
	}

	/**
	 * Removes a copy, and its cover.
	 *
	 * @param string $type Post type.
	 * @param string $id   LorePort ID.
	 */
	public static function remove( string $type, string $id ): bool {
		$post = self::find_post( $type, $id );
		if ( ! $post ) {
			return false;
		}
		self::delete_post( $post );

		return true;
	}

	private static function delete_post( WP_Post $post ): void {
		$cover = (int) get_post_thumbnail_id( $post );
		if ( $cover && get_post_meta( $cover, '_loreport_cover', true ) ) {
			wp_delete_attachment( $cover, true );
		}
		wp_delete_post( $post->ID, true );
		self::$books_cache  = null;
		self::$series_cache = null;
	}

	/**
	 * What's kept of a book: only the API's known fields, cleaned, so nothing
	 * unexpected is stored or later shown.
	 *
	 * @param array $book From the API.
	 */
	private static function clean_book( array $book ): array {
		$text    = fn( $v ) => is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
		$url     = fn( $v ) => is_string( $v ) && str_starts_with( $v, 'https://' ) ? esc_url_raw( $v ) : '';
		$links   = self::clean_links( $book['retailer_links'] ?? array() );
		$formats = array();
		foreach ( (array) ( $book['formats'] ?? array() ) as $format ) {
			if ( is_array( $format ) ) {
				$formats[] = array(
					'id'     => $text( $format['id'] ?? '' ),
					'format' => sanitize_key( (string) ( $format['format'] ?? '' ) ),
					'isbn'   => $text( $format['isbn'] ?? '' ),
					'asin'   => $text( $format['asin'] ?? '' ),
				);
			}
		}

		return array(
			'id'             => $text( $book['id'] ),
			'pen_name_id'    => $text( $book['pen_name_id'] ?? '' ),
			'slug'           => sanitize_title( (string) ( ( $book['slug'] ?? '' ) ?: $book['title'] ) ),
			'title'          => $text( $book['title'] ),
			'subtitle'       => $text( $book['subtitle'] ?? '' ),
			'series_id'      => $text( $book['series_id'] ?? '' ),
			'series_name'    => $text( $book['series_name'] ?? '' ),
			'series_number'  => $text( $book['series_number'] ?? '' ),
			'tagline'        => $text( $book['tagline'] ?? '' ),
			'pitch'          => sanitize_textarea_field( (string) ( $book['pitch'] ?? '' ) ),
			'blurb'          => sanitize_textarea_field( (string) ( $book['blurb'] ?? '' ) ),
			// The author's formatting (LorePort builds it from an allow-list; filtered again here).
			'blurb_html'     => wp_kses_post( (string) ( $book['blurb_html'] ?? '' ) ),
			'card_blurb'     => sanitize_textarea_field( (string) ( $book['card_blurb'] ?? '' ) ),
			'card_blurb_html' => wp_kses_post( (string) ( $book['card_blurb_html'] ?? '' ) ),
			'cover_url'      => $url( $book['cover']['url'] ?? $book['cover_url'] ?? '' ),
			'release_date'   => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $book['release_date'] ?? '' ) ) ? (string) $book['release_date'] : '',
			'featured'       => ! empty( $book['featured'] ),
			'url'            => $url( $book['url'] ?? '' ),
			'status'         => 'draft' === ( $book['status'] ?? '' ) ? 'draft' : 'ready',
			'page_published' => ! empty( $book['page_published'] ),
			'signup_list_id' => LorePort_Settings::sanitize_list_id( $book['signup_list_id'] ?? '' ),
			'page'           => self::clean_page( (array) ( $book['page'] ?? array() ) ),
			'formats'        => $formats,
			'retailer_links' => $links,
			'mood_boards'    => self::clean_boards( $book['mood_boards'] ?? array() ),
			'updated_at'     => $text( $book['updated_at'] ?? '' ),
		);
	}

	/**
	 * The book page's parts below the book: which sections, in the author's
	 * order, praise quotes and the sample (HTML from LorePort, filtered again).
	 *
	 * @param array $page The book's "page" from the API.
	 * @return array{sections: list<string>, praise: list<array{quote: string, by: string, url: string}>, sample: array{title: string, html: string}|null}
	 */
	private static function clean_page( array $page ): array {
		$sections = array_values( array_unique( array_intersect( array_map( 'strval', (array) ( $page['sections'] ?? array() ) ), array( 'praise', 'join', 'sample', 'series' ) ) ) );
		$praise   = array();
		foreach ( array_slice( (array) ( $page['praise'] ?? array() ), 0, 20 ) as $row ) {
			$quote = is_array( $row ) ? sanitize_textarea_field( (string) ( $row['quote'] ?? '' ) ) : '';
			if ( '' !== $quote ) {
				$praise[] = array(
					'quote' => $quote,
					'by'    => sanitize_text_field( (string) ( $row['by'] ?? '' ) ),
					'url'   => esc_url_raw( (string) ( $row['url'] ?? '' ), array( 'http', 'https' ) ),
				);
			}
		}
		$sample = is_array( $page['sample'] ?? null ) && '' !== trim( (string) ( $page['sample']['html'] ?? '' ) )
			? array(
				'title' => sanitize_text_field( (string) ( $page['sample']['title'] ?? '' ) ),
				'html'  => wp_kses_post( (string) $page['sample']['html'] ),
			)
			: null;

		return array(
			'sections' => array_values( array_filter( $sections, fn( $s ) => match ( $s ) {
				'praise' => array() !== $praise,
				'sample' => null !== $sample,
				default  => true,
			} ) ),
			'praise'   => $praise,
			'sample'   => $sample,
		);
	}

	/**
	 * What's kept of store links (a book's or a series').
	 *
	 * @param mixed $links retailer_links from the API.
	 */
	private static function clean_links( $links ): array {
		$text  = fn( $v ) => is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
		$url   = fn( $v ) => is_string( $v ) && str_starts_with( $v, 'https://' ) ? esc_url_raw( $v ) : '';
		$clean = array();
		foreach ( (array) $links as $link ) {
			if ( ! is_array( $link ) || '' === $url( $link['url'] ?? '' ) ) {
				continue;
			}
			$clean[] = array(
				'id'            => $text( $link['id'] ?? '' ),
				'retailer'      => sanitize_key( (string) ( $link['retailer'] ?? '' ) ),
				'label'         => $text( $link['name'] ?? '' ),
				'custom_label'  => $text( $link['custom_label'] ?? '' ),
				'default_label' => $text( $link['default_label'] ?? '' ),
				'url'           => $url( $link['url'] ),
				'go_url'        => $url( $link['go_url'] ?? '' ),
				'format_id'     => $text( $link['format_id'] ?? '' ),
			);
		}

		return $clean;
	}

	/**
	 * What's kept of a series.
	 *
	 * @param array $series From the API.
	 */
	private static function clean_series( array $series ): array {
		$ids = array_values( array_filter( array_map( 'strval', (array) ( $series['book_ids'] ?? array() ) ), fn( $id ) => (bool) preg_match( '/^[0-9a-z]{26}$/', $id ) ) );

		return array(
			'id'             => sanitize_text_field( (string) $series['id'] ),
			'pen_name_id'    => sanitize_text_field( (string) ( $series['pen_name_id'] ?? '' ) ),
			'slug'           => sanitize_title( (string) ( ( $series['slug'] ?? '' ) ?: ( $series['name'] ?? '' ) ) ),
			'name'           => sanitize_text_field( (string) ( $series['name'] ?? '' ) ),
			'description'    => sanitize_textarea_field( (string) ( $series['description'] ?? '' ) ),
			'description_html' => wp_kses_post( (string) ( $series['description_html'] ?? '' ) ),
			'position'       => max( 0, (int) ( $series['position'] ?? 0 ) ),
			'url'            => is_string( $series['url'] ?? null ) && str_starts_with( $series['url'], 'https://' ) ? esc_url_raw( $series['url'] ) : '',
			'page_published' => ! empty( $series['page_published'] ),
			'book_ids'       => $ids,
			'start_book_id'  => in_array( (string) ( $series['start_book_id'] ?? '' ), $ids, true ) ? (string) $series['start_book_id'] : ( $ids[0] ?? '' ),
			'retailer_links' => self::clean_links( $series['retailer_links'] ?? array() ),
			'mood_boards'    => self::clean_boards( $series['mood_boards'] ?? array() ),
		);
	}

	/**
	 * What's kept of the author's public Pinterest mood boards on a book or series: Pinterest's own addresses
	 * only, and a cover LorePort keeps (so showing the card asks nothing of Pinterest).
	 *
	 * @param mixed $boards mood_boards from the API.
	 * @return list<array{id: string, name: string, url: string, cover_url: string, embed_url: string}>
	 */
	private static function clean_boards( $boards ): array {
		$clean = array();
		foreach ( array_slice( (array) $boards, 0, 12 ) as $board ) {
			$url = is_array( $board ) ? (string) ( $board['url'] ?? '' ) : '';
			if ( ! preg_match( '#^https://([a-z]{2,3}\.|www\.)?pinterest\.[a-z.]{2,6}/#', $url ) ) {
				continue;
			}
			$embed   = (string) ( $board['embed_url'] ?? '' );
			$cover   = (string) ( $board['cover_url'] ?? '' );
			$clean[] = array(
				'id'        => sanitize_text_field( (string) ( $board['id'] ?? '' ) ),
				'name'      => sanitize_text_field( (string) ( $board['name'] ?? '' ) ),
				'url'       => esc_url_raw( $url ),
				'cover_url' => str_starts_with( $cover, 'https://' ) ? esc_url_raw( $cover ) : '',
				// Only when the author chose to show the board itself, and only Pinterest's embed.
				'embed_url' => ! empty( $board['embed'] ) && str_starts_with( $embed, 'https://assets.pinterest.com/ext/embed.html?' ) ? esc_url_raw( $embed ) : '',
			);
		}

		return $clean;
	}

	/* ---------------------------------------------------------------- Covers */

	/**
	 * What identifies a cover's file: LorePort's hash of it, or its address
	 * for a cover kept elsewhere.
	 *
	 * @param array $book From the API.
	 */
	private static function cover_key( array $book ): string {
		$cover = is_array( $book['cover'] ?? null ) ? $book['cover'] : array( 'url' => $book['cover_url'] ?? '' );

		return (string) ( ( $cover['hash'] ?? '' ) ?: ( $cover['url'] ?? '' ) );
	}

	private static function cover_current( int $post_id, array $book ): bool {
		$key   = self::cover_key( $book );
		$thumb = (int) get_post_thumbnail_id( $post_id );

		return '' === $key ? 0 === $thumb : ( $thumb && get_post_meta( $thumb, '_loreport_cover', true ) === $key );
	}

	/**
	 * Copies the cover into the Media Library (resized copies, WebP, lazy
	 * loading and srcset come from WordPress), replacing the old copy.
	 *
	 * @param int   $post_id The book's post.
	 * @param array $book    From the API.
	 */
	private static function copy_cover( int $post_id, array $book ): bool {
		if ( self::cover_current( $post_id, $book ) ) {
			return false;
		}
		// A cover that couldn't be downloaded is tried again after a day, not on every sync.
		$failed = (array) get_post_meta( $post_id, '_loreport_cover_failed', true );
		if ( ( $failed['key'] ?? '' ) === self::cover_key( $book ) && (int) ( $failed['at'] ?? 0 ) > time() - DAY_IN_SECONDS ) {
			return false;
		}
		if ( self::$cover_budget <= 0 ) {
			self::$covers_waiting = true;

			return false;
		}
		--self::$cover_budget;
		$old = (int) get_post_thumbnail_id( $post_id );
		$url = (string) ( $book['cover']['url'] ?? $book['cover_url'] ?? '' );
		$new = 0;
		if ( str_starts_with( $url, 'https://' ) ) {
			$new = self::download_cover( $url, $post_id, (string) $book['title'] );
			if ( ! $new ) {
				update_post_meta(
					$post_id,
					'_loreport_cover_failed',
					array(
						'key' => self::cover_key( $book ),
						'at'  => time(),
					)
				);

				return false; // keep the old cover (pages show LorePort's address until a copy works)
			}
			update_post_meta( $new, '_loreport_cover', self::cover_key( $book ) );
			set_post_thumbnail( $post_id, $new );
		} else {
			delete_post_thumbnail( $post_id );
		}
		if ( $old && $old !== $new && get_post_meta( $old, '_loreport_cover', true ) ) {
			wp_delete_attachment( $old, true );
		}
		delete_post_meta( $post_id, '_loreport_cover_failed' );

		return true;
	}

	/**
	 * Downloads an image (WordPress's safe download: public addresses only)
	 * into the Media Library. Only JPEG, PNG, GIF and WebP are accepted.
	 *
	 * @param string $url     The cover's address.
	 * @param int    $post_id The book's post.
	 * @param string $title   The book's title, for the image's alt text.
	 * @return int The attachment ID, or 0.
	 */
	private static function download_cover( string $url, int $post_id, string $title ): int {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return 0;
		}
		$types = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
		);
		$mime  = (string) wp_get_image_mime( $tmp );
		if ( ! isset( $types[ $mime ] ) ) {
			wp_delete_file( $tmp );

			return 0;
		}
		$file = array(
			'name'     => sanitize_file_name( sanitize_title( $title ) . '-cover.' . $types[ $mime ] ),
			'tmp_name' => $tmp,
		);
		/* translators: %s: book title */
		$id = media_handle_sideload( $file, $post_id, sprintf( __( 'Cover of %s', 'loreport' ), $title ) );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );

			return 0;
		}
		/* translators: %s: book title */
		update_post_meta( $id, '_wp_attachment_image_alt', sprintf( __( 'Cover of %s', 'loreport' ), $title ) );

		return (int) $id;
	}

	/* ---------------------------------------------------------------- Sync */

	public static function schedule(): void {
		// On activation the plugin's init hasn't run, so the schedule is added here too.
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- every three hours.
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'loreport_three_hours', self::CRON );
		}
	}

	/**
	 * Adds the three-hour schedule.
	 *
	 * @param array $schedules WP-Cron schedules.
	 */
	public static function cron_schedules( array $schedules ): array {
		$schedules['loreport_three_hours'] = array(
			'interval' => 3 * HOUR_IN_SECONDS,
			'display'  => __( 'Every three hours (LorePort books)', 'loreport' ),
		);

		return $schedules;
	}

	/**
	 * The regular check: a full sync, and the webhook registered again. Always
	 * registered, not only when the site lost it: LorePort turns a webhook off
	 * after many failed deliveries (say the site was down), and registering
	 * again turns it back on.
	 */
	public static function scheduled_sync(): void {
		if ( ! self::enabled() || '' === LorePort_Settings::api_key() ) {
			return;
		}
		self::register_webhook();
		self::sync();
	}

	/** A sync in the background, as soon as WP-Cron runs. */
	public static function sync_soon( int $delay = 0 ): void {
		if ( ! wp_next_scheduled( self::SYNC_SOON ) ) {
			wp_schedule_single_event( time() + $delay, self::SYNC_SOON );
		}
		if ( 0 === $delay ) {
			spawn_cron();
		}
	}

	/**
	 * Copies every book and series of the chosen pen name (or all), and
	 * removes copies LorePort no longer has. Only changed books are written
	 * and only changed covers downloaded, so a sync with nothing new costs two
	 * requests to LorePort.
	 *
	 * @return array{ok: bool, books: int, series: int, changed: int, error: string}
	 */
	public static function sync(): array {
		$result = array(
			'ok'      => false,
			'books'   => 0,
			'series'  => 0,
			'changed' => 0,
			'error'   => '',
		);
		// One at a time: a webhook arriving during the regular check waits for the next.
		if ( get_transient( 'loreport_books_syncing' ) ) {
			$result['error'] = __( 'A sync is already running.', 'loreport' );

			return $result;
		}
		set_transient( 'loreport_books_syncing', 1, 15 * MINUTE_IN_SECONDS );
		self::$cover_budget   = self::COVERS_PER_RUN;
		self::$covers_waiting = false;

		try {
			$books  = self::fetch_all( 'books' );
			$series = null === $books ? null : self::fetch_all( 'series' );
			if ( null === $books || null === $series ) {
				$result['error'] = (string) self::$last_error;
				self::remember( $result );

				return $result;
			}

			$changed = 0;
			$keep    = array();
			foreach ( $series as $one ) {
				$changed += self::save_series( $one ) ? 1 : 0;
				$keep[]   = (string) $one['id'];
			}
			foreach ( self::all_posts( self::SERIES_TYPE ) as $id => $post ) {
				if ( ! in_array( (string) $id, $keep, true ) ) {
					self::delete_post( $post );
					++$changed;
				}
			}

			$keep = array();
			foreach ( $books as $book ) {
				$changed += self::save_book( $book ) ? 1 : 0;
				$keep[]   = (string) $book['id'];
			}
			foreach ( self::all_posts( self::BOOK_TYPE ) as $id => $post ) {
				if ( ! in_array( (string) $id, $keep, true ) ) {
					self::delete_post( $post );
					++$changed;
				}
			}

			$result = array(
				'ok'      => true,
				'books'   => count( $books ),
				'series'  => count( $series ),
				'changed' => $changed,
				'error'   => '',
			);
			self::remember( $result );
			if ( $changed > 0 ) {
				self::purge_caches();
			}

			return $result;
		} finally {
			delete_transient( 'loreport_books_syncing' );
			self::$cover_budget = PHP_INT_MAX;
			if ( self::$covers_waiting ) {
				self::sync_soon( MINUTE_IN_SECONDS ); // more covers to copy
			}
		}
	}

	/**
	 * Every page of GET /books or GET /series, for the chosen pen name.
	 *
	 * @param string $what "books" or "series".
	 * @return array|null Null when LorePort couldn't be asked.
	 */
	private static function fetch_all( string $what ): ?array {
		$pen_name = self::settings()['pen_name'];
		$all      = array();
		for ( $page = 1; $page <= 50; $page++ ) {
			$query    = array_filter(
				array(
					'per_page' => 100,
					'page'     => $page,
					'pen_name' => $pen_name,
				)
			);
			$response = LorePort_Client::request( 'GET', $what . '?' . http_build_query( $query ), null, '', 20 );
			// A 200 that isn't LorePort's JSON (a firewall's challenge page, a maintenance page) is an error,
			// never an empty list: an empty list would remove every book from the site.
			if ( 200 === $response['status'] && ! is_array( $response['body']['data'] ?? null ) ) {
				self::$last_error = __( 'LorePort\'s answer wasn\'t readable. Nothing was changed; the next check tries again.', 'loreport' );
				return null;
			}
			if ( 200 !== $response['status'] ) {
				// Only a missing permission gets our own words; anything else (such as a
				// plan without the API) is LorePort's own message.
				self::$last_error = 403 === $response['status'] && 'missing_permission' === ( $response['body']['error']['code'] ?? '' )
					? __( 'The API key needs the "Read books" permission (books:read). Make a new key in LorePort with it.', 'loreport' )
					: (string) $response['error'];

				return null;
			}
			foreach ( (array) ( $response['body']['data'] ?? array() ) as $row ) {
				if ( is_array( $row ) && isset( $row['id'] ) ) {
					$all[] = $row;
				}
			}
			if ( empty( $response['body']['meta']['has_more'] ) ) {
				break;
			}
		}

		return $all;
	}

	/**
	 * Remembers the last sync for the Books tab.
	 *
	 * @param array $result From sync().
	 */
	private static function remember( array $result ): void {
		$state = (array) get_option( self::STATE_OPTION, array() );
		$state = array(
			'checked_at' => time(),
			'synced_at'  => $result['ok'] ? time() : (int) ( $state['synced_at'] ?? 0 ),
			'books'      => $result['ok'] ? $result['books'] : (int) ( $state['books'] ?? 0 ),
			'series'     => $result['ok'] ? $result['series'] : (int) ( $state['series'] ?? 0 ),
			'error'      => $result['error'],
		);
		update_option( self::STATE_OPTION, $state, false );
	}

	/**
	 * The last sync.
	 *
	 * @return array{checked_at: int, synced_at: int, books: int, series: int, error: string}
	 */
	public static function state(): array {
		$state = (array) get_option( self::STATE_OPTION, array() );

		return array(
			'checked_at' => (int) ( $state['checked_at'] ?? 0 ),
			'synced_at'  => (int) ( $state['synced_at'] ?? 0 ),
			'books'      => (int) ( $state['books'] ?? 0 ),
			'series'     => (int) ( $state['series'] ?? 0 ),
			'error'      => (string) ( $state['error'] ?? '' ),
		);
	}

	/** The Books tab's "Sync now" button. */
	public static function sync_now(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can\'t change these settings.', 'loreport' ), 403 );
		}
		check_admin_referer( 'loreport_books_sync' );
		self::register_webhook();
		$result = self::sync();
		set_transient(
			'loreport_test_result_' . get_current_user_id(),
			array(
				'ok'      => $result['ok'],
				'message' => $result['ok']
					/* translators: 1: number of books, 2: number of series */
					? sprintf( __( 'Synced: %1$d books and %2$d series from LorePort.', 'loreport' ), $result['books'], $result['series'] )
					/* translators: %s: what went wrong */
					: sprintf( __( 'Couldn\'t sync the books: %s', 'loreport' ), $result['error'] ),
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( LorePort_Settings::url( 'books' ) );
		exit;
	}

	/**
	 * Clears page caches after the books change, so readers see the change
	 * straight away. Covers the common caching plugins; others can hook
	 * loreport_books_changed.
	 */
	public static function purge_caches(): void {
		self::$books_cache  = null;
		self::$series_cache = null;
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache(); // WP Super Cache.
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain(); // WP Rocket.
		}
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook.
		/**
		 * After the copied books or series change.
		 */
		do_action( 'loreport_books_changed' );
	}

	/* ---------------------------------------------------------------- Webhooks */

	/**
	 * The webhook this site registered.
	 *
	 * @return array{id: string, url: string, secret: string}|null
	 */
	public static function webhook(): ?array {
		$hook = (array) get_option( self::WEBHOOK_OPTION, array() );

		return ! empty( $hook['id'] ) && ! empty( $hook['secret'] ) && ( $hook['url'] ?? '' ) === self::webhook_url() ? $hook : null;
	}

	/** Why the webhook couldn't be registered, if it couldn't. */
	public static function webhook_error(): string {
		return (string) ( ( (array) get_option( self::WEBHOOK_OPTION, array() ) )['error'] ?? '' );
	}

	public static function webhook_url(): string {
		return rest_url( 'loreport/v1/books-webhook' );
	}

	/**
	 * Asks LorePort to tell this site when books or series change (POST
	 * /webhooks). LorePort accepts it only on the key's own website, so the
	 * author's part is setting that address on the key.
	 */
	public static function register_webhook(): bool {
		$response = LorePort_Client::request(
			'POST',
			'webhooks',
			array(
				'url'    => self::webhook_url(),
				'events' => self::EVENTS,
			)
		);
		$data     = (array) ( $response['body']['data'] ?? array() );
		if ( in_array( $response['status'], array( 200, 201 ), true ) && ! empty( $data['secret'] ) ) {
			update_option(
				self::WEBHOOK_OPTION,
				array(
					'id'     => sanitize_text_field( (string) $data['id'] ),
					'url'    => self::webhook_url(),
					'secret' => (string) $data['secret'],
					'error'  => '',
				),
				false
			);

			return true;
		}
		$fields = (array) ( $response['body']['error']['fields'] ?? array() );
		$error  = (string) ( reset( $fields )[0] ?? $response['error'] ?? '' );
		// Keep the endpoint already registered (its id and secret): a timeout or a busy LorePort
		// mustn't make every delivery fail its signature, or leave an endpoint nothing can remove.
		$hook          = (array) get_option( self::WEBHOOK_OPTION, array() );
		$hook['error'] = sanitize_text_field( $error );
		update_option( self::WEBHOOK_OPTION, $hook, false );

		return false;
	}

	/**
	 * Tells LorePort to stop (module turned off, key replaced, Disconnect,
	 * plugin deactivated).
	 *
	 * @param string $key The key it was registered with, if not the saved one.
	 */
	public static function unregister_webhook( string $key = '' ): void {
		$hook = (array) get_option( self::WEBHOOK_OPTION, array() );
		if ( ! empty( $hook['id'] ) && preg_match( '/^[0-9a-z]{26}$/', (string) $hook['id'] ) ) {
			LorePort_Client::request( 'DELETE', 'webhooks/' . $hook['id'], null, $key, 5 );
		}
		delete_option( self::WEBHOOK_OPTION );
	}

	public static function register_routes(): void {
		register_rest_route(
			'loreport/v1',
			'/books-webhook',
			array(
				'methods'             => 'POST',
				// Anyone can call it, so every message is checked against the signing secret first.
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'receive' ),
			)
		);
	}

	/**
	 * Whether a webhook really came from LorePort: the signature is an
	 * HMAC-SHA256 of "<time>.<body>" with this site's secret, at most five
	 * minutes old (so a recorded message can't be replayed).
	 *
	 * @param string $header The LorePort-Signature header.
	 * @param string $body   The raw request body.
	 * @param string $secret The signing secret.
	 */
	public static function signature_valid( string $header, string $body, string $secret ): bool {
		$parts = array();
		foreach ( explode( ',', $header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );
			if ( 2 === count( $pair ) ) {
				$parts[ $pair[0] ] = $pair[1];
			}
		}
		$time = (int) ( $parts['t'] ?? 0 );
		if ( '' === $secret || abs( time() - $time ) > 300 || empty( $parts['v1'] ) ) {
			return false;
		}

		return hash_equals( hash_hmac( 'sha256', $time . '.' . $body, $secret ), (string) $parts['v1'] );
	}

	/**
	 * A webhook from LorePort. The message only says what changed: the record
	 * is fetched again, since messages can arrive out of order.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function receive( WP_REST_Request $request ): WP_REST_Response {
		$hook = self::webhook();
		if ( ! $hook || ! self::signature_valid( (string) $request->get_header( 'loreport_signature' ), (string) $request->get_body(), $hook['secret'] ) ) {
			return new WP_REST_Response( array( 'error' => 'bad signature' ), 401 );
		}
		if ( ! self::enabled() ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}

		$message = json_decode( (string) $request->get_body(), true );
		$type    = (string) ( $message['type'] ?? '' );
		$subject = (array) ( $message['data']['book'] ?? $message['data']['series'] ?? array() );
		$id      = (string) ( $subject['id'] ?? '' );
		if ( ! preg_match( '/^[0-9a-z]{26}$/', $id ) || ! preg_match( '/^(book|series)\.(created|updated|deleted)$/', $type, $m ) ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 ); // webhook.test, or nothing we copy
		}

		// Answer straight away and fetch afterwards: LorePort waits only a few
		// seconds, and copying a new cover can take longer. The same book named
		// twice before the fetch runs is fetched once (WP-Cron skips duplicates).
		wp_schedule_single_event( time(), self::REFRESH, array( 'book' === $m[1] ? 'books' : 'series', $id ) );
		spawn_cron();

		return new WP_REST_Response( array( 'ok' => true ), 202 );
	}

	/**
	 * Fetches what a webhook named (WP-Cron).
	 *
	 * @param string $what "books" or "series".
	 * @param string $id   LorePort ID.
	 */
	public static function scheduled_refresh( string $what, string $id ): void {
		if ( ! self::enabled() || ! in_array( $what, array( 'books', 'series' ), true ) || ! preg_match( '/^[0-9a-z]{26}$/', $id ) ) {
			return;
		}
		if ( get_transient( 'loreport_books_syncing' ) ) {
			// A full sync is running and will bring this too; ask again after it, to be sure.
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::REFRESH, array( $what, $id ) );

			return;
		}
		// If LorePort can't be reached, the regular check brings the change later.
		if ( self::refresh( $what, $id ) ) {
			self::purge_caches();
		}
	}

	/**
	 * Fetches one book or series again and saves it, or removes the copy when
	 * LorePort no longer has it (or it belongs to another pen name).
	 *
	 * @param string $what "books" or "series".
	 * @param string $id   LorePort ID.
	 * @return bool|null Whether the copy changed; null if LorePort couldn't be asked.
	 */
	private static function refresh( string $what, string $id ): ?bool {
		$type     = 'books' === $what ? self::BOOK_TYPE : self::SERIES_TYPE;
		$response = LorePort_Client::request( 'GET', $what . '/' . $id );
		if ( 404 === $response['status'] ) {
			return self::remove( $type, $id );
		}
		if ( 200 !== $response['status'] || ! is_array( $response['body']['data'] ?? null ) ) {
			return null;
		}
		$record   = $response['body']['data'];
		$pen_name = self::settings()['pen_name'];
		if ( '' !== $pen_name && (string) ( $record['pen_name_id'] ?? '' ) !== $pen_name ) {
			return self::remove( $type, $id );
		}

		return 'books' === $what ? self::save_book( $record ) : self::save_series( $record );
	}

	/* ---------------------------------------------------------------- Reading */

	/**
	 * Every copied book, in the author's order: series in their order, each in
	 * reading order, then standalones, newest first.
	 *
	 * @return array<int, array> Each book (see clean_book()) with post_id and cover_id added.
	 */
	public static function books(): array {
		if ( null !== self::$books_cache ) {
			return self::$books_cache;
		}
		if ( ! self::enabled() ) {
			return array(); // turned off: the copies stay (turning it on again is quick) but aren't shown
		}
		$series = self::series();
		$rank   = array();
		foreach ( array_values( $series ) as $s => $one ) {
			foreach ( $one['book_ids'] as $b => $book_id ) {
				$rank[ $book_id ] = array( $s, $b );
			}
		}
		$books = array();
		foreach ( self::all_posts( self::BOOK_TYPE ) as $post ) {
			$data = get_post_meta( $post->ID, '_loreport_data', true );
			if ( is_array( $data ) && ! empty( $data['id'] ) ) {
				$books[] = $data + array(
					'post_id'        => $post->ID,
					'cover_id'       => (int) get_post_thumbnail_id( $post ),
					// Copies saved before these were kept (re-saved at the next sync).
					'signup_list_id' => '',
					'status'         => 'ready',
					'page'           => array(
						'sections' => array(),
						'praise'   => array(),
						'sample'   => null,
					),
				);
			}
		}
		usort(
			$books,
			fn( $a, $b ) => array( $rank[ $a['id'] ][0] ?? PHP_INT_MAX, $rank[ $a['id'] ][1] ?? 0, $b['release_date'], $a['title'] )
				<=> array( $rank[ $b['id'] ][0] ?? PHP_INT_MAX, $rank[ $b['id'] ][1] ?? 0, $a['release_date'], $b['title'] )
		);

		return self::$books_cache = $books;
	}

	/**
	 * Every copied series, in the author's order.
	 *
	 * @return array<string, array> LorePort ID => series (see clean_series()).
	 */
	public static function series(): array {
		if ( null !== self::$series_cache ) {
			return self::$series_cache;
		}
		if ( ! self::enabled() ) {
			return array();
		}
		$series = array();
		foreach ( self::all_posts( self::SERIES_TYPE ) as $id => $post ) {
			$data = get_post_meta( $post->ID, '_loreport_data', true );
			if ( is_array( $data ) ) {
				$series[ (string) $id ] = $data + array( 'retailer_links' => array() ); // Copies saved before 0.7.1.
			}
		}
		uasort( $series, fn( $a, $b ) => array( $a['position'], $a['name'] ) <=> array( $b['position'], $b['name'] ) );

		return self::$series_cache = $series;
	}

	/**
	 * The books to show on the site: every copied book but drafts (a new
	 * book in LorePort is a draft until the author marks it ready).
	 */
	public static function shown(): array {
		return array_values( array_filter( self::books(), fn( $b ) => 'draft' !== $b['status'] ) );
	}

	/**
	 * The featured book: the one chosen in the Books tab, else the one featured
	 * in LorePort, else none. Never a draft.
	 */
	public static function featured(): ?array {
		$books  = self::shown();
		$chosen = self::settings()['featured'];
		foreach ( $books as $book ) {
			if ( '' !== $chosen ? $book['id'] === $chosen : $book['featured'] ) {
				return $book;
			}
		}

		return null;
	}

	/**
	 * Removes every copy (uninstall).
	 */
	public static function remove_all(): void {
		foreach ( array( self::BOOK_TYPE, self::SERIES_TYPE ) as $type ) {
			foreach ( self::all_posts( $type ) as $post ) {
				self::delete_post( $post );
			}
		}
	}
}
