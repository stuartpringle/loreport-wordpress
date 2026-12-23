<?php
/**
 * Showing the books: shortcodes, the "LorePort books" block and templates.
 *
 * @package LorePort
 */

defined( 'ABSPATH' ) || exit;

/**
 * [loreport_books], [loreport_book], [loreport_series], [loreport_featured_book],
 * [loreport_book_page] and [loreport_book_link], and the block that offers
 * the same. Everything is drawn on this site, from its copy of the books. Each draws a
 * template from templates/, which a theme can replace by putting its own
 * copy in its folder as loreport/<name>.php.
 */
class LorePort_Books_Display {

	public static function init(): void {
		add_shortcode( 'loreport_books', array( __CLASS__, 'books_shortcode' ) );
		add_shortcode( 'loreport_book', array( __CLASS__, 'book_shortcode' ) );
		add_shortcode( 'loreport_series', array( __CLASS__, 'series_shortcode' ) );
		add_shortcode( 'loreport_featured_book', array( __CLASS__, 'featured_shortcode' ) );
		add_shortcode( 'loreport_book_page', array( __CLASS__, 'book_page_shortcode' ) );
		add_shortcode( 'loreport_book_link', array( __CLASS__, 'book_link_shortcode' ) );
		add_filter( 'document_title_parts', array( __CLASS__, 'page_title' ) );
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register(): void {
		wp_register_style( 'loreport-books', LOREPORT_URL . 'assets/books.css', array(), LOREPORT_VERSION );
		register_block_type( LOREPORT_DIR . 'blocks/books', array( 'render_callback' => array( __CLASS__, 'render_block' ) ) );
	}

	/** The block editor's lists of books and series (this site's copy). */
	public static function register_routes(): void {
		register_rest_route(
			'loreport/v1',
			'/books-options',
			array(
				'methods'             => 'GET',
				'permission_callback' => fn() => current_user_can( 'edit_posts' ),
				'callback'            => fn() => rest_ensure_response(
					array(
						'books'  => array_map(
							fn( $b ) => array(
								'id'   => $b['id'],
								/* translators: %s: book title */
								'name' => 'draft' === $b['status'] ? sprintf( __( '%s (draft: not shown)', 'loreport' ), $b['title'] ) : $b['title'],
							),
							LorePort_Books::books()
						),
						'series' => array_values(
							array_map(
								fn( $s ) => array(
									'id'   => $s['id'],
									'name' => $s['name'],
								),
								LorePort_Books::series()
							)
						),
					)
				),
			)
		);
	}

	/**
	 * [loreport_books series="SERIES_ID" limit="6" layout="grid|list" buttons="yes|no" link="none|loreport|/book/?book={slug}"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function books_shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'series'  => '',
				'limit'   => 0,
				'layout'  => 'grid',
				'buttons' => 'yes',
				'link'    => 'none',
			),
			(array) $atts,
			'loreport_books'
		);

		return self::books( (string) $atts['series'], (int) $atts['limit'], (string) $atts['layout'], self::yes( $atts['buttons'] ), (string) $atts['link'] );
	}

	/**
	 * [loreport_book_page slug="silver-blood" link="..." sections="praise,join,sample,series,boards" name="yes|no"]
	 *
	 * The book's page, as on LorePort but in this site's design: the book,
	 * then praise, the signup form, the sample and the rest of the series, in
	 * the author's order. Without id or slug it shows the book in the
	 * address (?book=the-slug), so one page can serve every book.
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function book_page_shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'       => '',
				'slug'     => '',
				'link'     => 'none',
				'sections' => '',
				'name'     => 'yes',
			),
			(array) $atts,
			'loreport_book_page'
		);
		$wanted = (string) ( $atts['id'] ?: $atts['slug'] );
		$book   = '' !== $wanted ? loreport_get_book( $wanted ) : loreport_requested_book();
		if ( ! $book ) {
			return '' === $wanted && current_user_can( 'edit_posts' )
				? '<p class="loreport-book-page__setup">' . esc_html__( 'LorePort book page: give the shortcode a book (slug="...") or open this page with ?book=the-book-slug. Only editors see this.', 'loreport' ) . '</p>'
				: '';
		}

		$sections = loreport_book_page_sections( $book );
		if ( '' !== trim( (string) $atts['sections'] ) ) {
			// The site's own choice and order, limited to what the book has.
			$sections = array_values( array_unique( array_intersect( array_map( 'trim', explode( ',', strtolower( (string) $atts['sections'] ) ) ), $sections ) ) );
		}

		return self::template(
			'book-page',
			array(
				'book'         => $book,
				'sections'     => $sections,
				'series_books' => '' !== $book['series_id'] ? loreport_get_books( array( 'series' => $book['series_id'] ) ) : array(),
				'series'       => '' !== $book['series_id'] ? loreport_get_series( $book['series_id'] ) : null,
				'link'         => (string) $atts['link'],
				'show_name'    => self::yes( $atts['name'] ),
			)
		);
	}

	/**
	 * [loreport_book_link slug="silver-blood" text="Read more" link="loreport"]
	 *
	 * A link to the book: its LorePort page by default (once published), or
	 * any address on this site with {slug} or {id} in it.
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function book_link_shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'   => '',
				'slug' => '',
				'text' => '',
				'link' => 'loreport',
			),
			(array) $atts,
			'loreport_book_link'
		);
		$book = loreport_get_book( (string) ( $atts['id'] ?: $atts['slug'] ) );
		$url  = $book ? loreport_book_link( $book, (string) $atts['link'] ) : '';
		if ( '' === $url ) {
			return '';
		}
		/* translators: %s: book title */
		$text = '' !== trim( (string) $atts['text'] ) ? (string) $atts['text'] : sprintf( __( 'More about %s', 'loreport' ), $book['title'] );

		return '<a class="loreport-book-link" href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>';
	}

	/**
	 * On a page that shows the book in its address, the browser tab and
	 * search engines get the book's title rather than the page's.
	 *
	 * @param array $parts Title parts.
	 */
	public static function page_title( array $parts ): array {
		$post = is_singular() ? get_post() : null;
		if ( $post && has_shortcode( (string) $post->post_content, 'loreport_book_page' ) ) {
			$book = loreport_requested_book();
			if ( $book ) {
				$parts['title'] = $book['title'];
			}
		}

		return $parts;
	}

	/**
	 * Whether a yes/no option is on.
	 *
	 * @param mixed $value The option.
	 */
	private static function yes( $value ): bool {
		return ! in_array( strtolower( trim( (string) $value ) ), array( 'no', 'false', '0', 'off', '' ), true );
	}

	/**
	 * [loreport_book id="BOOK_ID"] or [loreport_book slug="silver-blood"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function book_shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'   => '',
				'slug' => '',
			),
			(array) $atts,
			'loreport_book'
		);
		$book = loreport_get_book( (string) ( $atts['id'] ?: $atts['slug'] ) );

		return $book ? self::template( 'book', array( 'book' => $book ) ) : '';
	}

	/**
	 * [loreport_series id="SERIES_ID"] or [loreport_series slug="soul-threads"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function series_shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'   => '',
				'slug' => '',
			),
			(array) $atts,
			'loreport_series'
		);

		return self::series( (string) ( $atts['id'] ?: $atts['slug'] ) );
	}

	/** [loreport_featured_book] */
	public static function featured_shortcode(): string {
		$book = loreport_get_featured_book();

		return $book ? self::template(
			'book',
			array(
				'book'     => $book,
				'featured' => true,
			)
		) : '';
	}

	/**
	 * The block: books, one series, one book, or the featured book.
	 *
	 * @param array $attributes Block attributes.
	 */
	public static function render_block( array $attributes ): string {
		$show = (string) ( $attributes['show'] ?? 'books' );
		$html = match ( $show ) {
			'series'   => self::series( (string) ( $attributes['seriesId'] ?? '' ) ),
			'book'     => self::book_shortcode( array( 'id' => (string) ( $attributes['bookId'] ?? '' ) ) ),
			'featured' => self::featured_shortcode(),
			'page'     => self::book_page_shortcode( array( 'id' => (string) ( $attributes['bookId'] ?? '' ), 'link' => (string) ( $attributes['link'] ?? 'none' ) ) ),
			'presskit' => LorePort_Press_Kit::render( (bool) ( $attributes['buttons'] ?? true ), (bool) ( $attributes['downloads'] ?? true ) ),
			'progress' => LorePort_Progress::render( (string) ( $attributes['bookId'] ?? '' ), (bool) ( $attributes['words'] ?? false ), (string) ( $attributes['link'] ?? 'none' ), true, (bool) ( $attributes['events'] ?? true ) ),
			default    => self::books( (string) ( $attributes['seriesId'] ?? '' ), (int) ( $attributes['limit'] ?? 0 ), (string) ( $attributes['layout'] ?? 'grid' ), (bool) ( $attributes['buttons'] ?? true ), (string) ( $attributes['link'] ?? 'none' ) ),
		};
		if ( '' === $html && defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			// Only in the editor's preview: say why it's empty.
			$html = '<p>' . esc_html( 'progress' === $show
				? __( 'No writing progress to show. In LorePort, open Writing, track a book and switch on Show readers how it\'s going; Books must be on in LorePort → Settings → Books.', 'loreport' )
				: ( 'presskit' === $show ? __( 'No press kit to show. In LorePort, open Settings → Pen names → Press kit and save it; Books must be on in LorePort → Settings → Books.', 'loreport' ) : __( 'No books to show yet. Turn on Books in LorePort → Settings → Books, and check what this block shows.', 'loreport' ) ) ) . '</p>';
		}

		return '' === $html ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	private static function books( string $series, int $limit, string $layout, bool $buttons = true, string $link = 'none' ): string {
		$books = loreport_get_books(
			array(
				'series' => $series,
				'limit'  => $limit,
			)
		);

		return $books ? self::template(
			'books',
			array(
				'books'   => $books,
				'layout'  => in_array( $layout, array( 'grid', 'list' ), true ) ? $layout : 'grid',
				'buttons' => $buttons,
				'link'    => $link,
			)
		) : '';
	}

	private static function series( string $id_or_slug ): string {
		$series = '' !== $id_or_slug ? loreport_get_series( $id_or_slug ) : null;
		if ( ! $series ) {
			return '';
		}

		return self::template(
			'series',
			array(
				'series' => $series,
				'books'  => loreport_get_books( array( 'series' => $series['id'] ) ),
			)
		);
	}

	/**
	 * An element ID the first time it's asked for on a page, '' after that, so
	 * a book shown twice (a grid and the featured book) doesn't repeat its ID.
	 *
	 * @param string $id The ID wanted.
	 */
	public static function anchor( string $id ): string {
		static $used = array();
		if ( isset( $used[ $id ] ) ) {
			return '';
		}
		$used[ $id ] = true;

		return $id;
	}

	/**
	 * Draws a template: the theme's loreport/<name>.php if it has one, else the plugin's.
	 *
	 * @param string $name Template name.
	 * @param array  $vars Variables for it.
	 */
	public static function template( string $name, array $vars ): string {
		wp_enqueue_style( 'loreport-books' );
		$file = locate_template( 'loreport/' . $name . '.php' ) ?: LOREPORT_DIR . 'templates/' . $name . '.php';
		ob_start();
		( static function ( string $loreport_file, array $loreport_vars ) {
			extract( $loreport_vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- template variables, documented in each template.
			include $loreport_file;
		} )( $file, $vars );

		return (string) ob_get_clean();
	}
}
