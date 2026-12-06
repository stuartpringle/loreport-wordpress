<?php
/**
 * The signup popup: on every page (LorePort → Settings → Popup), or placed
 * with [loreport_popup]; opened by [loreport_popup_button], any link to
 * #loreport-popup (a Button block, a menu item) or data-loreport-open.
 *
 * Whether it opens on its own is decided in the browser (assets/form.js), so
 * it works with full-page caching: PHP only puts it on the page.
 *
 * @package LorePort
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders popups. The popup is a <dialog>; assets/form.js opens and closes it.
 */
class LorePort_Popup {

	const OPTION = 'loreport_popup';

	/** The admin preview: ?loreport_popup=preview opens it straight away. */
	const PREVIEW = 'loreport_popup';

	/** Formatting allowed in the description and the note. */
	const FORMATTING = array(
		'em'     => array(),
		'strong' => array(),
		'br'     => array(),
	);

	/** Popups already on this page, so the site-wide one isn't added twice. */
	private static array $rendered = array();

	public static function init(): void {
		add_shortcode( 'loreport_popup', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'loreport_popup_button', array( __CLASS__, 'button_shortcode' ) );
		add_action( 'wp_footer', array( __CLASS__, 'site_wide' ), 5 );
		// W3 Total Cache's lazy loading swaps images in only once they're on screen,
		// so the image would be blank as the popup opens: the browser's own lazy
		// loading (and form.js loading it just before) does it instead.
		add_filter( 'w3tc_lazyload_excludes', array( __CLASS__, 'lazyload_excludes' ) );
	}

	/** Defaults, also used for anything missing from the saved settings. */
	public static function defaults(): array {
		return array(
			'enabled'          => false,
			'list'             => '',
			'title'            => '',
			'description'      => '',
			'button'           => '',
			'tags'             => '',
			'show_name'        => true,
			'image_id'         => 0,
			'book_id'          => 0,
			'note'             => '',
			'privacy_page'     => 0, // 0: the site's privacy policy page; -1: no link; else a page.
			'delay'            => 0,
			'exit_intent'      => false,
			'touch_delay'      => 30,
			'touch_min_views'  => 2,
			'dismiss_days'     => 7,
			'signed_up_days'   => 365,
			'signed_up_always' => false,
			'skip_pages'       => array(),
		);
	}

	/**
	 * The site-wide popup's settings.
	 *
	 * @return array<string, mixed> See defaults().
	 */
	public static function settings(): array {
		return self::sanitize( array_merge( self::defaults(), (array) get_option( self::OPTION, array() ) ) );
	}

	public static function sanitize( $value ): array {
		// Ticked boxes only are sent with the form, so a missing one is off;
		// other fields fall back to their defaults.
		$value = (array) $value;
		foreach ( self::defaults() as $name => $default ) {
			if ( ! is_bool( $default ) && ! array_key_exists( $name, $value ) ) {
				$value[ $name ] = $default;
			}
		}
		$days  = fn ( $n ) => max( 0, min( 3650, absint( $n ) ) );

		return array(
			'enabled'          => ! empty( $value['enabled'] ),
			'list'             => LorePort_Settings::sanitize_list_id( $value['list'] ?? '' ),
			'title'            => sanitize_text_field( (string) $value['title'] ),
			'description'      => trim( wp_kses( (string) $value['description'], self::FORMATTING ) ),
			'button'           => sanitize_text_field( (string) $value['button'] ),
			'tags'             => implode( ', ', LorePort_Signups::clean_tags( (string) $value['tags'] ) ),
			'show_name'        => ! empty( $value['show_name'] ),
			'image_id'         => absint( $value['image_id'] ),
			'book_id'          => absint( $value['book_id'] ),
			'note'             => trim( wp_kses( (string) $value['note'], self::FORMATTING ) ),
			'privacy_page'     => max( -1, (int) $value['privacy_page'] ),
			'delay'            => max( 0, min( 600, absint( $value['delay'] ) ) ),
			'exit_intent'      => ! empty( $value['exit_intent'] ),
			'touch_delay'      => max( 0, min( 600, absint( $value['touch_delay'] ) ) ),
			'touch_min_views'  => max( 1, min( 10, absint( $value['touch_min_views'] ) ) ),
			'dismiss_days'     => $days( $value['dismiss_days'] ),
			'signed_up_days'   => max( 1, $days( $value['signed_up_days'] ) ),
			'signed_up_always' => ! empty( $value['signed_up_always'] ),
			'skip_pages'       => array_values( array_unique( array_filter( array_map( 'absint', (array) $value['skip_pages'] ) ) ) ),
		);
	}

	/** Whether this is an admin's preview of the popup (?loreport_popup=preview). */
	public static function is_preview(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, and only for admins.
		return isset( $_GET[ self::PREVIEW ] ) && 'preview' === $_GET[ self::PREVIEW ] && current_user_can( 'manage_options' );
	}

	/** The address that previews the site-wide popup (the home page, opened straight away). */
	public static function preview_url(): string {
		return add_query_arg( self::PREVIEW, 'preview', home_url( '/' ) );
	}

	/** The site-wide popup, in the footer of every page when it's switched on. */
	public static function site_wide(): void {
		$settings = self::settings();
		$preview  = self::is_preview();
		if ( ( ! $settings['enabled'] && ! $preview ) || is_admin() || is_404() || is_feed() || is_embed() || isset( self::$rendered['loreport-popup'] ) ) {
			return;
		}

		$options = array(
			'id'         => 'loreport-popup',
			'listId'     => $settings['list'],
			'title'      => '' !== $settings['title'] ? $settings['title'] : __( 'Join the newsletter', 'loreport' ),
			'buttonText' => $settings['button'],
			'showName'   => $settings['show_name'],
			'tags'       => $settings['tags'],
		) + self::options_from( $settings );
		// Pages to skip, and pages that already have a signup form: it's still
		// there for buttons that open it, but never opens on its own.
		if ( ! $preview && ( LorePort_Form::rendered() > 0 || ( $settings['skip_pages'] && is_page( $settings['skip_pages'] ) ) ) ) {
			$options['delay']       = 0;
			$options['exit_intent'] = false;
		}
		$options['preview'] = $preview;

		echo self::render( $options ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in render().
	}

	/**
	 * Render options from the site-wide settings (shortcode popups share its timing).
	 *
	 * @param array $settings From settings().
	 */
	private static function options_from( array $settings ): array {
		return array(
			'description'     => $settings['description'],
			'image'           => self::image_id( $settings ),
			'note'            => $settings['note'],
			'privacy_page'    => $settings['privacy_page'],
			'delay'           => $settings['delay'],
			'exit_intent'     => $settings['exit_intent'],
			'touch_delay'     => $settings['touch_delay'],
			'touch_min_views' => $settings['touch_min_views'],
			'dismiss_days'    => $settings['dismiss_days'],
			'signed_up_days'  => $settings['signed_up_always'] ? 0 : $settings['signed_up_days'],
		);
	}

	/**
	 * The image beside the form: a book's cover (Books module) or a Media Library image.
	 *
	 * @param array $settings From settings().
	 */
	public static function image_id( array $settings ): int {
		if ( $settings['book_id'] > 0 && LorePort_Books::enabled() && LorePort_Books::BOOK_TYPE === get_post_type( $settings['book_id'] ) ) {
			return (int) get_post_thumbnail_id( $settings['book_id'] );
		}

		return (int) $settings['image_id'];
	}

	/**
	 * [loreport_popup list="..." title="..." description="..." button="..." name="no" delay="20"
	 *  exit="yes" image="123" note="..." tag="ebook, soul-threads" id="..."]
	 *
	 * The description, image, note and the remembering and phone timing come
	 * from the site-wide popup's settings unless given. It opens on its own
	 * only with delay="..." or exit="yes".
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'          => 'loreport-popup',
				'list'        => '',
				'title'       => '',
				'description' => '',
				'button'      => '',
				'name'        => 'yes',
				'delay'       => '0',
				'exit'        => '',
				'image'       => '',
				'note'        => '',
				'tag'         => '',
			),
			(array) $atts,
			'loreport_popup'
		);
		$no = fn ( $v ) => in_array( strtolower( (string) $v ), array( 'no', 'false', '0' ), true );

		$options = array(
			'id'          => (string) $atts['id'],
			'listId'      => (string) $atts['list'],
			'title'       => (string) $atts['title'],
			'buttonText'  => (string) $atts['button'],
			'showName'    => ! $no( $atts['name'] ),
			'delay'       => (int) $atts['delay'],
			'exit_intent' => '' !== $atts['exit'] && ! $no( $atts['exit'] ),
			'tags'        => (string) $atts['tag'],
			'preview'     => false,
		) + self::options_from( self::settings() );
		if ( '' !== trim( (string) $atts['description'] ) ) {
			$options['description'] = wp_kses( (string) $atts['description'], self::FORMATTING );
		}
		if ( '' !== (string) $atts['image'] ) {
			$options['image'] = absint( $atts['image'] );
		}
		if ( '' !== (string) $atts['note'] ) {
			$options['note'] = wp_kses( (string) $atts['note'], self::FORMATTING );
		}

		return self::render( $options );
	}

	/**
	 * [loreport_popup_button text="Get the newsletter" class="..." popup="..."]
	 *
	 * @param array|string $atts    Shortcode attributes.
	 * @param string|null  $content Optional content for the button.
	 */
	public static function button_shortcode( $atts, $content = null ): string {
		$atts = shortcode_atts(
			array(
				'text'  => __( 'Get the newsletter', 'loreport' ),
				'class' => 'loreport-popup-button wp-element-button',
				'popup' => '',
			),
			(array) $atts,
			'loreport_popup_button'
		);
		wp_enqueue_style( 'loreport-form' );
		wp_enqueue_script( 'loreport-form' );

		$label = null !== $content && '' !== trim( $content ) ? wp_kses_post( do_shortcode( $content ) ) : esc_html( (string) $atts['text'] );

		return '<button type="button" class="' . esc_attr( (string) $atts['class'] ) . '" data-loreport-open="' . esc_attr( sanitize_html_class( (string) $atts['popup'] ) ) . '">' . $label . '</button>';
	}

	/**
	 * The note under the form, with {words} linked to the privacy policy.
	 *
	 * @param string $note         The note.
	 * @param int    $privacy_page 0: the site's privacy policy page; -1: no link; else a page ID.
	 */
	public static function note_html( string $note, int $privacy_page ): string {
		$note = wp_kses( $note, self::FORMATTING );
		$url  = 0 === $privacy_page ? get_privacy_policy_url() : ( $privacy_page > 0 ? (string) get_permalink( $privacy_page ) : '' );

		return (string) preg_replace_callback(
			'/\{([^{}]+)\}/',
			static fn ( $m ) => '' !== $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . $m[1] . '</a>' : $m[1],
			$note
		);
	}

	/**
	 * A popup with the signup form.
	 *
	 * @param array $options id, delay, exit_intent, touch_delay, touch_min_views, dismiss_days,
	 *                       signed_up_days (0: for good), image, note, privacy_page, preview, and
	 *                       LorePort_Form::render() options.
	 */
	public static function render( array $options ): string {
		$id = sanitize_html_class( (string) ( $options['id'] ?? '' ) );
		$id = '' !== $id ? $id : 'loreport-popup';
		if ( isset( self::$rendered[ $id ] ) ) {
			return '';
		}
		$preview = ! empty( $options['preview'] );

		$form = LorePort_Form::render( array( 'formStyle' => 'plain', '__popup' => true, '__preview' => $preview ) + $options );
		if ( ! str_contains( $form, 'loreport-signup__form' ) ) {
			return $form; // Not set up yet: only admins see why (and nothing for visitors).
		}
		self::$rendered[ $id ] = true;

		$label = '' !== trim( (string) ( $options['title'] ?? '' ) ) ? (string) $options['title'] : __( 'Newsletter signup', 'loreport' );
		$delay = max( 0, (int) ( $options['delay'] ?? 0 ) );
		$data  = array(
			// Without a delay or exit intent, only buttons open it.
			'data-loreport-delay'          => $delay > 0 ? (string) $delay : '',
			'data-loreport-exit'           => empty( $options['exit_intent'] ) ? '' : '1',
			'data-loreport-touch-delay'    => (string) max( 0, (int) ( $options['touch_delay'] ?? 30 ) ),
			'data-loreport-touch-views'    => (string) max( 1, (int) ( $options['touch_min_views'] ?? 2 ) ),
			'data-loreport-dismiss-days'   => (string) max( 0, (int) ( $options['dismiss_days'] ?? 7 ) ),
			'data-loreport-signed-up-days' => (string) max( 0, (int) ( $options['signed_up_days'] ?? 365 ) ),
			'data-loreport-preview'        => $preview ? '1' : '',
		);
		$attributes = '';
		foreach ( $data as $name => $value ) {
			if ( '' !== $value ) {
				$attributes .= ' ' . $name . '="' . esc_attr( $value ) . '"';
			}
		}

		$image = (int) ( $options['image'] ?? 0 );
		$art   = $image > 0 ? wp_get_attachment_image(
			$image,
			'medium',
			false,
			array(
				'class'          => 'loreport-popup__image',
				'alt'            => trim( (string) get_post_meta( $image, '_wp_attachment_image_alt', true ) ),
				'loading'        => 'lazy',
				'sizes'          => '(max-width: 600px) 110px, 220px',
				// Some themes' retina.js pins hidden images to 0x0.
				'data-no-retina' => '',
				// Other lazy-load plugins' swap-in would leave it blank as the popup opens.
				'data-no-lazy'   => '1',
				'data-skip-lazy' => '1',
			)
		) : '';
		$note  = self::note_html( (string) ( $options['note'] ?? '' ), (int) ( $options['privacy_page'] ?? 0 ) );

		return '<dialog id="' . esc_attr( $id ) . '" class="loreport-popup' . ( '' !== $art ? ' loreport-popup--art' : '' ) . '" aria-label="' . esc_attr( $label ) . '"' . $attributes . '>'
			. '<div class="loreport-popup__panel">'
			. '<button type="button" class="loreport-popup__close" data-loreport-close aria-label="' . esc_attr__( 'Close', 'loreport' ) . '">&times;</button>'
			. ( '' !== $art ? '<div class="loreport-popup__art">' . $art . '</div>' : '' )
			. '<div class="loreport-popup__body">'
			. $form
			. ( '' !== trim( $note ) ? '<p class="loreport-popup__note">' . $note . '</p>' : '' )
			. '</div></div></dialog>';
	}

	/**
	 * Keeps the popup's image out of W3 Total Cache's lazy loading.
	 *
	 * @param mixed $excludes Class names and strings W3TC skips.
	 */
	public static function lazyload_excludes( $excludes ): array {
		$excludes   = (array) $excludes;
		$excludes[] = 'loreport-popup__image';

		return $excludes;
	}
}
