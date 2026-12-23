<?php
/**
 * The signup form: [loreport_signup] shortcode and the "LorePort signup" block.
 *
 * @package LorePort
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders signup forms. They post to admin-post.php, so they work without
 * JavaScript; with it, form.js sends them in the background instead.
 */
class LorePort_Form {

	/** Forms on this page so far, for stable IDs. */
	private static int $count = 0;

	/** Signup forms on this page itself (not in a popup), so the popup doesn't open over one. */
	private static int $on_page = 0;

	/** How many signup forms this page has shown so far (popups not counted). */
	public static function rendered(): int {
		return self::$on_page;
	}

	public static function init(): void {
		add_shortcode( 'loreport_signup', array( __CLASS__, 'shortcode' ) );
		// Assets first: the block names the form stylesheet (block.json "style"),
		// which is how it reaches the block editor's frame as well as the page.
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	public static function register_assets(): void {
		wp_register_style( 'loreport-form', LOREPORT_URL . 'assets/form.css', array(), LOREPORT_VERSION );
		wp_register_script(
			'loreport-form',
			LOREPORT_URL . 'assets/form.js',
			array(),
			LOREPORT_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	public static function register_block(): void {
		register_block_type(
			LOREPORT_DIR . 'blocks/signup',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);
	}

	/**
	 * [loreport_signup list="..." name="yes|no" button="..." title="..." description="..." layout="stacked|inline" style="card|plain"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'list'        => '',
				'name'        => 'yes',
				'button'      => '',
				'title'       => '',
				'description' => '',
				'layout'      => 'stacked',
				'style'       => 'card',
				'tag'         => '',
			),
			(array) $atts,
			'loreport_signup'
		);

		return self::render(
			array(
				'listId'     => (string) $atts['list'],
				'showName'   => ! in_array( strtolower( (string) $atts['name'] ), array( 'no', 'false', '0' ), true ),
				'buttonText'  => (string) $atts['button'],
				'title'       => (string) $atts['title'],
				'description' => (string) $atts['description'],
				'layout'      => (string) $atts['layout'],
				'formStyle'   => (string) $atts['style'],
				'tags'        => (string) $atts['tag'],
			)
		);
	}

	/** @param array $attributes Block attributes. */
	public static function render_block( array $attributes ): string {
		return self::render( array( '__block' => true ) + $attributes );
	}

	/**
	 * The form's HTML.
	 *
	 * @param array $options listId, showName, buttonText, title, tags (comma-separated, for new
	 *                       readers), description (em, strong and br
	 *                       allowed), layout (stacked, inline), formStyle (card, plain); __preview
	 *                       shows an admin's preview even before signups can work.
	 */
	public static function render( array $options ): string {
		$list_id = LorePort_Settings::sanitize_list_id( (string) ( $options['listId'] ?? '' ) );
		$list_id = '' !== $list_id ? $list_id : LorePort_Settings::default_list();
		// An admin's popup preview shows the form even before it can work, so it can be
		// set up first; the button stays off and says why.
		$preview_only = ! empty( $options['__preview'] ) && current_user_can( 'manage_options' )
			&& ( ! LorePort_Settings::signups_ready() || '' === $list_id );
		if ( $preview_only ) {
			$why = ! LorePort_Settings::signups_ready()
				? __( 'Preview: this site\'s LorePort key can\'t add subscribers yet, so signing up here is off.', 'loreport' )
				: __( 'Preview: choose a list for the popup before it can take signups.', 'loreport' );
		} elseif ( ! LorePort_Settings::signups_ready() ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return '';
			}
			$why = '' === LorePort_Settings::api_key()
				? __( 'LorePort signup form: add your API key and choose a list under LorePort → Settings. (Only admins see this.)', 'loreport' )
				: __( 'LorePort signup form: this site\'s key can\'t add subscribers yet, so visitors don\'t see this form. See LorePort → Settings. (Only admins see this.)', 'loreport' );

			return '<p class="loreport-signup__setup">' . esc_html( $why ) . '</p>';
		}
		if ( '' === $list_id && ! $preview_only ) {
			return current_user_can( 'manage_options' )
				? '<p class="loreport-signup__setup">' . esc_html__( 'LorePort signup form: add your API key and choose a list under LorePort → Settings. (Only admins see this.)', 'loreport' ) . '</p>'
				: '';
		}

		wp_enqueue_style( 'loreport-form' );
		wp_enqueue_script( 'loreport-form' );

		++self::$count;
		if ( empty( $options['__popup'] ) ) {
			++self::$on_page;
		}
		$form_id = 'loreport-signup-' . self::$count;
		$list    = '' !== $list_id ? LorePort_Client::find_list( $list_id ) : null;
		$consent = LorePort_Signups::consent_text( $list );
		$button  = '' !== trim( (string) ( $options['buttonText'] ?? '' ) ) ? (string) $options['buttonText'] : __( 'Subscribe', 'loreport' );
		$title   = trim( (string) ( $options['title'] ?? '' ) );
		// Tags can start automations in LorePort, so a draft by someone who can't publish (a Contributor
		// previewing it) gets no signed tags: they apply once an editor has published the post.
		$tags = (array) ( $options['tags'] ?? array() );
		$post = get_post();
		if ( $tags && $post && 'publish' !== $post->post_status && ! user_can( (int) $post->post_author, 'publish_posts' ) ) {
			$tags = array();
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only reads which message to show.
		$status = isset( $_GET['loreport_form'], $_GET['loreport_status'] ) && sanitize_key( wp_unslash( $_GET['loreport_form'] ) ) === $form_id
			? sanitize_key( wp_unslash( $_GET['loreport_status'] ) ) : '';
		// phpcs:enable
		$good = in_array( $status, array( 'pending', 'subscribed', 'already', 'queued' ), true );

		$description = trim( (string) ( $options['description'] ?? '' ) );
		$layout      = 'inline' === ( $options['layout'] ?? '' ) ? 'inline' : 'stacked';
		$style       = 'plain' === ( $options['formStyle'] ?? '' ) ? 'plain' : 'card';
		$show_name   = ! empty( $options['showName'] ?? true );
		$classes     = array( 'loreport-signup', 'loreport-signup--' . $layout, 'loreport-signup--' . $style );
		if ( $good ) {
			$classes[] = 'is-done';
		}
		$wrapper = function_exists( 'get_block_wrapper_attributes' ) && ! empty( $options['__block'] )
			? get_block_wrapper_attributes( array( 'class' => implode( ' ', $classes ), 'id' => $form_id ) )
			: 'class="' . esc_attr( implode( ' ', $classes ) ) . '" id="' . esc_attr( $form_id ) . '"';

		ob_start();
		?>
		<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above or by WordPress. ?>>
			<form class="loreport-signup__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php if ( '' !== $title || '' !== $description ) : ?>
					<div class="loreport-signup__header">
						<?php if ( '' !== $title ) : ?>
							<p class="loreport-signup__title"><?php echo esc_html( $title ); ?></p>
						<?php endif; ?>
						<?php if ( '' !== $description ) : ?>
							<p class="loreport-signup__description"><?php echo wp_kses( $description, LorePort_Popup::FORMATTING ); ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<input type="hidden" name="action" value="loreport_signup">
				<input type="hidden" name="loreport_form" value="<?php echo esc_attr( $form_id ); ?>">
				<input type="hidden" name="loreport_token" value="<?php echo esc_attr( $preview_only ? '' : LorePort_Signups::token( $list_id, $tags ) ); ?>">
				<input type="hidden" name="loreport_page" value="<?php echo esc_attr( (string) get_queried_object_id() ); ?>">
				<?php if ( ! empty( $options['__popup'] ) ) : ?>
					<input type="hidden" name="loreport_where" value="popup">
				<?php endif; ?>
				<div class="loreport-signup__fields">
					<?php if ( $show_name ) : ?>
						<p class="loreport-signup__field loreport-signup__field--name">
							<label for="<?php echo esc_attr( $form_id ); ?>-name"><?php esc_html_e( 'Name', 'loreport' ); ?> <span class="loreport-signup__optional"><?php esc_html_e( '(optional)', 'loreport' ); ?></span></label>
							<input type="text" id="<?php echo esc_attr( $form_id ); ?>-name" name="loreport_name" autocomplete="name" maxlength="255" placeholder="<?php echo esc_attr( 'inline' === $layout ? __( 'Your name', 'loreport' ) : '' ); ?>">
						</p>
					<?php endif; ?>
					<p class="loreport-signup__field loreport-signup__field--email">
						<label for="<?php echo esc_attr( $form_id ); ?>-email"><?php esc_html_e( 'Email', 'loreport' ); ?></label>
						<input type="email" id="<?php echo esc_attr( $form_id ); ?>-email" name="loreport_email" autocomplete="email" required maxlength="254" placeholder="<?php echo esc_attr( __( 'you@example.com', 'loreport' ) ); ?>">
					</p>
					<div class="loreport-signup__trap" aria-hidden="true">
						<label for="<?php echo esc_attr( $form_id ); ?>-website"><?php esc_html_e( 'Leave this empty', 'loreport' ); ?></label>
						<input type="text" id="<?php echo esc_attr( $form_id ); ?>-website" name="loreport_website" tabindex="-1" autocomplete="off">
					</div>
					<p class="loreport-signup__consent">
						<label class="loreport-optin">
							<input type="checkbox" name="loreport_consent" value="1" required>
							<span><?php echo esc_html( $consent ); ?></span>
						</label>
					</p>
					<p class="loreport-signup__submit">
						<button type="submit" class="loreport-signup__button wp-element-button"<?php echo $preview_only ? ' disabled' : ''; ?>><span class="loreport-signup__button-text"><?php echo esc_html( $button ); ?></span></button>
					</p>
					<?php if ( $preview_only ) : ?>
						<p class="loreport-signup__setup"><?php echo esc_html( $why ); ?></p>
					<?php endif; ?>
				</div>
				<div class="loreport-signup__message<?php echo '' !== $status ? ( $good ? ' is-good' : ' is-bad' ) : ''; ?>" role="status" aria-live="polite">
					<svg class="loreport-signup__check" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="11" fill="currentColor" opacity=".15"/><path d="M7 12.5l3.2 3.2L17 9" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
					<span class="loreport-signup__message-text"><?php echo '' !== $status ? esc_html( LorePort_Signups::message( $status ) ) : ''; ?></span>
				</div>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
