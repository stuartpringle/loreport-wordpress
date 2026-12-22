<?php
/**
 * The press kit: the author's bios, photos, books and contact for podcast
 * hosts, festivals and the press.
 *
 * @package LorePort
 */

defined( 'ABSPATH' ) || exit;

/**
 * [loreport_press_kit] and the "Press kit" choice of the LorePort books
 * block: the pen name's press kit as the author keeps it in LorePort (GET
 * /press-kits). Kits change without a webhook, so a copy is kept and
 * refreshed every few hours in WP-Cron; readers' page views never wait on
 * LorePort. Part of the Books module: nothing shows while it's off.
 */
class LorePort_Press_Kit {

	/** The last kit LorePort sent, and when. */
	const OPTION = 'loreport_press_kit_copy';

	/** WP-Cron event that refreshes the copy. */
	const HOOK = 'loreport_refresh_press_kit';

	/** How old the copy may get before it's refreshed. */
	const MAX_AGE = 3 * HOUR_IN_SECONDS;

	public static function init(): void {
		add_shortcode( 'loreport_press_kit', array( __CLASS__, 'shortcode' ) );
		add_action( self::HOOK, array( __CLASS__, 'refresh' ) );
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'update_option_' . LorePort_Books::OPTION, array( __CLASS__, 'forget' ) );
		add_action( 'update_option_loreport_api_key', array( __CLASS__, 'forget' ) );
	}

	public static function register(): void {
		wp_register_script( 'loreport-press-kit', LOREPORT_URL . 'assets/press-kit.js', array(), LOREPORT_VERSION, array( 'in_footer' => true ) );
	}

	/**
	 * The kit, from the copy. A stale copy is refreshed in the background on
	 * readers' pages, straight away in the admin and the editor's preview. A
	 * failed refresh isn't tried again for five minutes.
	 *
	 * @return array|null The kit as GET /press-kits gives it, or null if there's none.
	 */
	public static function kit(): ?array {
		if ( ! LorePort_Books::enabled() ) {
			return null;
		}
		$copy  = (array) get_option( self::OPTION, array() );
		$have  = array_key_exists( 'kit', $copy );
		$kit   = $have && is_array( $copy['kit'] ) ? $copy['kit'] : null;
		$stale = ! $have || (int) ( $copy['at'] ?? 0 ) < time() - self::MAX_AGE;
		if ( ! $stale || get_transient( 'loreport_press_kit_failed' ) ) {
			return $kit;
		}
		$reader = ! is_admin() && ! wp_doing_cron() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		if ( $reader ) {
			if ( ! wp_next_scheduled( self::HOOK ) ) {
				wp_schedule_single_event( time(), self::HOOK );
			}

			return $kit;
		}

		return self::refresh() ? self::kit_from_copy() : $kit;
	}

	/** The copy as it is now. */
	private static function kit_from_copy(): ?array {
		$copy = (array) get_option( self::OPTION, array() );

		return isset( $copy['kit'] ) && is_array( $copy['kit'] ) ? $copy['kit'] : null;
	}

	/**
	 * Fetches the Books module's pen name's kit (or the first, with no pen
	 * name chosen) and keeps the copy.
	 *
	 * @return bool Whether LorePort answered.
	 */
	public static function refresh(): bool {
		$pen_name = LorePort_Books::settings()['pen_name'];
		$response = LorePort_Client::request( 'GET', 'press-kits' . ( '' !== $pen_name ? '?pen_name=' . rawurlencode( $pen_name ) : '' ) );
		if ( 200 !== $response['status'] ) {
			set_transient( 'loreport_press_kit_failed', 1, 5 * MINUTE_IN_SECONDS );

			return false;
		}
		$data   = (array) ( $response['body']['data'] ?? array() );
		$kit    = isset( $data[0] ) && is_array( $data[0] ) ? self::clean( $data[0] ) : null;
		$before = (array) get_option( self::OPTION, array() );
		update_option(
			self::OPTION,
			array(
				'kit' => $kit,
				'at'  => time(),
			),
			false
		);
		delete_transient( 'loreport_press_kit_failed' );
		if ( ( $before['kit'] ?? null ) !== $kit ) {
			LorePort_Books::purge_caches();
		}

		return true;
	}

	/**
	 * Keeps the fields the template uses, as plain strings and lists.
	 *
	 * @param array $kit The kit from LorePort.
	 */
	private static function clean( array $kit ): array {
		$text  = fn( $value ) => is_scalar( $value ) ? trim( (string) $value ) : '';
		$lines = fn( $value ) => array_values( array_filter( array_map( $text, is_array( $value ) ? $value : array() ) ) );
		$bios  = array();
		foreach ( array( 'line', 'short', 'long' ) as $length ) {
			$bio = $text( $kit['bios'][ $length ] ?? '' );
			if ( '' !== $bio ) {
				$bios[ $length ] = $bio;
			}
		}
		$photos = array();
		foreach ( (array) ( $kit['photos'] ?? array() ) as $photo ) {
			$url = $text( $photo['url'] ?? '' );
			if ( str_starts_with( $url, 'https://' ) ) {
				$photos[] = array(
					'url'    => $url,
					'credit' => $text( $photo['credit'] ?? '' ),
				);
			}
		}
		$books = array();
		foreach ( (array) ( $kit['books'] ?? array() ) as $book ) {
			if ( ! is_array( $book ) || '' === $text( $book['title'] ?? '' ) ) {
				continue;
			}
			$praise = array();
			foreach ( (array) ( $book['praise'] ?? array() ) as $quote ) {
				if ( '' !== $text( $quote['quote'] ?? '' ) ) {
					$praise[] = array(
						'quote' => $text( $quote['quote'] ),
						'by'    => $text( $quote['by'] ?? '' ),
					);
				}
			}
			$isbns = array();
			foreach ( (array) ( $book['isbns'] ?? array() ) as $isbn ) {
				if ( '' !== $text( $isbn['isbn'] ?? '' ) ) {
					$isbns[] = trim( $text( $isbn['label'] ?? '' ) . ' ' . $text( $isbn['isbn'] ) );
				}
			}
			$books[] = array(
				'title'         => $text( $book['title'] ),
				'series'        => $text( $book['series'] ?? '' ),
				'release_date'  => $text( $book['release_date'] ?? '' ),
				'pitch'         => $text( $book['pitch'] ?? '' ),
				'blurb_html'    => (string) ( $book['blurb_html'] ?? '' ),
				'comps'         => $text( $book['comps'] ?? '' ),
				'content_notes' => $text( $book['content_notes'] ?? '' ),
				'cover_url'     => str_starts_with( $text( $book['cover_url'] ?? '' ), 'https://' ) ? $text( $book['cover_url'] ) : '',
				'isbns'         => $isbns,
				'praise'        => array_slice( $praise, 0, 3 ),
				'url'           => $text( $book['url'] ?? '' ),
			);
		}

		return array(
			'source'        => 'own' === ( $kit['source'] ?? '' ) ? 'own' : 'loreport',
			'url'           => $text( $kit['url'] ?? '' ),
			'bios'          => $bios,
			'facts'         => array_values( array_filter( array( '' !== $text( $kit['pronunciation'] ?? '' ) ? sprintf( /* translators: how to say the author's name */ __( 'Say it %s', 'loreport' ), $text( $kit['pronunciation'] ) ) : '', $text( $kit['pronouns'] ?? '' ), $text( $kit['based_in'] ?? '' ), $text( $kit['genres'] ?? '' ) ) ) ),
			'photos'        => $photos,
			'books'         => $books,
			'topics'        => $lines( $kit['topics'] ?? array() ),
			'questions'     => $lines( $kit['questions'] ?? array() ),
			'appearances'   => $lines( $kit['appearances'] ?? array() ),
			'contact'       => is_email( $text( $kit['contact']['email'] ?? '' ) ) ? array(
				'label' => $text( $kit['contact']['label'] ?? '' ),
				'email' => $text( $kit['contact']['email'] ),
			) : null,
			'numbers'       => is_array( $kit['numbers'] ?? null ) ? array(
				'readers'   => max( 0, (int) ( $kit['numbers']['readers'] ?? 0 ) ),
				'open_rate' => isset( $kit['numbers']['open_rate'] ) ? (int) $kit['numbers']['open_rate'] : null,
			) : null,
			'download_url'  => $text( $kit['download_url'] ?? '' ),
			'sheet_url'     => $text( $kit['sheet_url'] ?? '' ),
		);
	}

	/** Forgets the copy (another key or pen name), so it's fetched again. */
	public static function forget(): void {
		delete_option( self::OPTION );
		delete_transient( 'loreport_press_kit_failed' );
	}

	/**
	 * [loreport_press_kit books="yes" downloads="yes"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'books'     => 'yes',
				'downloads' => 'yes',
			),
			(array) $atts,
			'loreport_press_kit'
		);

		return self::render( self::yes( $atts['books'] ), self::yes( $atts['downloads'] ) );
	}

	/**
	 * The press kit; with the author's own kit elsewhere, a link to it.
	 *
	 * @param bool $books     Show the books.
	 * @param bool $downloads Show the zip and one-page sheet buttons (while the kit is public in LorePort).
	 */
	public static function render( bool $books = true, bool $downloads = true ): string {
		$kit = self::kit();
		if ( null === $kit ) {
			return '';
		}
		if ( 'own' === $kit['source'] ) {
			return '' === $kit['url'] ? '' : '<p class="loreport-press-kit__own"><a href="' . esc_url( $kit['url'] ) . '">' . esc_html__( 'Press kit', 'loreport' ) . '</a></p>';
		}
		wp_enqueue_script( 'loreport-press-kit' );

		return LorePort_Books_Display::template(
			'press-kit',
			array(
				'kit'       => $kit,
				'books'     => $books,
				'downloads' => $downloads,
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
