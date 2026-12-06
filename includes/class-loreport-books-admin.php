<?php
/**
 * The Books module in the WordPress admin: the read-only list of copied
 * books, and the Settings → Books tab.
 *
 * @package LorePort
 */

defined( 'ABSPATH' ) || exit;

/**
 * Books copied from LorePort can't be edited here: the list links each one to
 * LorePort's book editor (shown inside WordPress when the key allows it).
 */
class LorePort_Books_Admin {

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_filter( 'manage_' . LorePort_Books::BOOK_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . LorePort_Books::BOOK_TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'bulk_actions-edit-' . LorePort_Books::BOOK_TYPE, '__return_empty_array' );
		add_action( 'admin_notices', array( __CLASS__, 'list_notice' ) );
	}

	public static function menu(): void {
		if ( LorePort_Books::enabled() ) {
			add_submenu_page( LorePort_Admin::MENU, __( 'Books on this site', 'loreport' ), __( 'Books on this site', 'loreport' ), 'edit_posts', 'edit.php?post_type=' . LorePort_Books::BOOK_TYPE );
		}
	}

	/**
	 * Where LorePort's editor for a book opens: inside WordPress (embedded
	 * mode) when the key can show LorePort's pages, else on LorePort itself.
	 * (A books-only key has no pages here: its link came back to this list.)
	 */
	public static function edit_url( string $book_id ): string {
		if ( self::edits_here() ) {
			return LorePort_Admin::url( '/books/' . $book_id );
		}

		return LorePort_Client::base_url() . '/books/' . rawurlencode( $book_id );
	}

	/** Whether LorePort's book editor opens inside WordPress. */
	public static function edits_here(): bool {
		return in_array( 'books', LorePort_Admin::sections(), true );
	}

	/** The "Edit in LorePort" link, in a new tab when it leaves WordPress. */
	private static function edit_link( string $book_id, string $class = '' ): string {
		$here = self::edits_here();

		return sprintf(
			'<a%s href="%s"%s>%s</a>',
			'' !== $class ? ' class="' . esc_attr( $class ) . '"' : '',
			esc_url( self::edit_url( $book_id ) ),
			$here ? '' : ' target="_blank" rel="noopener"',
			esc_html__( 'Edit in LorePort', 'loreport' ) . ( $here ? '' : ' <span aria-hidden="true">&#8599;</span><span class="screen-reader-text">' . esc_html__( '(opens in a new tab)', 'loreport' ) . '</span>' )
		);
	}

	/**
	 * The list's columns.
	 *
	 * @param array $columns Default columns.
	 */
	public static function columns( array $columns ): array {
		return array(
			'loreport_cover'  => __( 'Cover', 'loreport' ),
			'title'           => __( 'Title', 'loreport' ),
			'loreport_series' => __( 'Series', 'loreport' ),
			'loreport_links'  => __( 'Buy buttons', 'loreport' ),
			'loreport_edit'   => '',
		);
	}

	/**
	 * One cell.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id The book's post.
	 */
	public static function column( string $column, int $post_id ): void {
		$book = get_post_meta( $post_id, '_loreport_data', true );
		if ( ! is_array( $book ) ) {
			return;
		}
		switch ( $column ) {
			case 'loreport_cover':
				echo get_the_post_thumbnail( $post_id, array( 48, 72 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress's own markup.
				break;
			case 'loreport_series':
				echo esc_html( loreport_book_series_line( $book ) ?: '—' );
				if ( 'draft' === ( $book['status'] ?? 'ready' ) ) {
					echo '<br><strong>' . esc_html__( 'Draft: not shown on this site until it\'s marked ready in LorePort', 'loreport' ) . '</strong>';
				}
				if ( LorePort_Books::featured() && LorePort_Books::featured()['id'] === $book['id'] ) {
					echo '<br><strong>' . esc_html__( 'Featured', 'loreport' ) . '</strong>';
				}
				break;
			case 'loreport_links':
				echo esc_html( implode( ', ', wp_list_pluck( loreport_book_buttons( $book ), 'label' ) ) ?: '—' );
				break;
			case 'loreport_edit':
				echo self::edit_link( (string) $book['id'], 'button' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in edit_link().
				break;
		}
	}

	/**
	 * Row links: only "Edit in LorePort".
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    The post.
	 */
	public static function row_actions( array $actions, WP_Post $post ): array {
		if ( LorePort_Books::BOOK_TYPE !== $post->post_type ) {
			return $actions;
		}
		$id = (string) get_post_meta( $post->ID, LorePort_Books::ID_META, true );

		return array( 'loreport_edit' => self::edit_link( $id ) );
	}

	/** Above the list: where these come from. */
	public static function list_notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . LorePort_Books::BOOK_TYPE !== $screen->id ) {
			return;
		}
		$state = LorePort_Books::state();
		echo '<div class="notice notice-info"><p>';
		echo esc_html__( 'These are copies of your books from LorePort, kept up to date automatically. Edit a book in LorePort and this site follows within moments.', 'loreport' ) . ' ';
		if ( $state['synced_at'] ) {
			/* translators: %s: time since the last sync, such as "5 mins" */
			echo esc_html( sprintf( __( 'Last checked %s ago.', 'loreport' ), human_time_diff( $state['synced_at'] ) ) ) . ' ';
		}
		echo '<a href="' . esc_url( LorePort_Settings::url( 'books' ) ) . '">' . esc_html__( 'Books settings', 'loreport' ) . '</a>';
		echo '</p></div>';
	}

	/* ---------------------------------------------------------------- Settings tab */



	/** Settings → Books. */
	public static function render_tab(): void {
		$settings = LorePort_Books::settings();
		$state    = LorePort_Books::state();
		$hook     = LorePort_Books::webhook();
		$error    = LorePort_Books::webhook_error();
		$names    = '' !== LorePort_Settings::api_key() ? LorePort_Client::pen_names() : array();
		$books    = LorePort_Books::books();
		?>
		<p class="loreport-lead"><?php esc_html_e( 'Show your books on this site from LorePort: edit a book once in LorePort and your site follows. The site keeps its own copy (with the covers in the Media Library), so pages stay fast and keep working even if LorePort can\'t be reached.', 'loreport' ); ?></p>

		<form method="post" action="options.php">
			<?php settings_fields( LorePort_Settings::GROUPS['books'] ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Books', 'loreport' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( LorePort_Books::OPTION ); ?>[enabled]" value="1" <?php checked( $settings['enabled'] ); ?>> <?php esc_html_e( 'Copy my books from LorePort to this site', 'loreport' ); ?></label>
						<p class="description"><?php esc_html_e( 'The API key needs the "Read books" permission (books:read), and this site\'s address set on the key in LorePort (Settings → API and webhooks), so LorePort can tell the site when a book changes.', 'loreport' ); ?></p></td>
				</tr>
				<?php if ( count( $names ) > 1 ) : ?>
					<tr>
						<th scope="row"><label for="loreport-books-pen-name"><?php esc_html_e( 'Pen name', 'loreport' ); ?></label></th>
						<td><select id="loreport-books-pen-name" name="<?php echo esc_attr( LorePort_Books::OPTION ); ?>[pen_name]">
							<option value=""><?php esc_html_e( 'All pen names', 'loreport' ); ?></option>
							<?php foreach ( $names as $name ) : ?>
								<option value="<?php echo esc_attr( (string) ( $name['id'] ?? '' ) ); ?>" <?php selected( $settings['pen_name'], (string) ( $name['id'] ?? '' ) ); ?>><?php echo esc_html( (string) ( $name['name'] ?? '' ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Which pen name\'s books this site shows.', 'loreport' ); ?></p></td>
					</tr>
				<?php else : ?>
					<input type="hidden" name="<?php echo esc_attr( LorePort_Books::OPTION ); ?>[pen_name]" value="<?php echo esc_attr( $settings['pen_name'] ); ?>">
				<?php endif; ?>
				<?php if ( $books ) : ?>
					<tr>
						<th scope="row"><label for="loreport-books-featured"><?php esc_html_e( 'Featured book', 'loreport' ); ?></label></th>
						<td><select id="loreport-books-featured" name="<?php echo esc_attr( LorePort_Books::OPTION ); ?>[featured]">
							<option value=""><?php esc_html_e( 'The one featured in LorePort', 'loreport' ); ?></option>
							<?php foreach ( $books as $book ) : ?>
								<option value="<?php echo esc_attr( $book['id'] ); ?>" <?php selected( $settings['featured'], $book['id'] ); ?>><?php echo esc_html( $book['title'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'For [loreport_featured_book] and the block\'s "featured book".', 'loreport' ); ?></p></td>
					</tr>
				<?php else : ?>
					<input type="hidden" name="<?php echo esc_attr( LorePort_Books::OPTION ); ?>[featured]" value="<?php echo esc_attr( $settings['featured'] ); ?>">
				<?php endif; ?>
			</table>
			<?php submit_button(); ?>
		</form>

		<?php if ( $settings['enabled'] ) : ?>
			<h2><?php esc_html_e( 'Status', 'loreport' ); ?></h2>
			<ul class="loreport-books-status">
				<li>
					<?php
					if ( $state['synced_at'] ) {
						/* translators: 1: number of books, 2: number of series, 3: time since, such as "5 mins" */
						echo esc_html( sprintf( __( '%1$d books and %2$d series copied, last checked %3$s ago.', 'loreport' ), $state['books'], $state['series'], human_time_diff( $state['synced_at'] ) ) );
					} else {
						esc_html_e( 'Not copied yet.', 'loreport' );
					}
					?>
				</li>
				<?php if ( '' !== $state['error'] ) : ?>
					<?php /* translators: %s: what went wrong */ ?>
					<li class="loreport-books-status__problem"><?php echo esc_html( sprintf( __( 'The last check didn\'t work: %s', 'loreport' ), $state['error'] ) ); ?></li>
				<?php endif; ?>
				<li>
					<?php
					if ( $hook ) {
						esc_html_e( 'LorePort tells this site straight away when a book or series changes.', 'loreport' );
					} else {
						/* translators: %s: why */
						echo esc_html( sprintf( __( 'LorePort can\'t tell this site about changes yet (%s). Changes still arrive within three hours.', 'loreport' ), $error ?: __( 'not set up', 'loreport' ) ) );
					}
					?>
				</li>
			</ul>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="loreport_books_sync">
				<?php wp_nonce_field( 'loreport_books_sync' ); ?>
				<?php submit_button( __( 'Sync now', 'loreport' ), 'secondary', 'submit', false ); ?>
				<a class="button-link" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . LorePort_Books::BOOK_TYPE ) ); ?>"><?php esc_html_e( 'See the books on this site', 'loreport' ); ?></a>
			</form>

			<h2><?php esc_html_e( 'Showing your books', 'loreport' ); ?></h2>
			<p><?php esc_html_e( 'Add the "LorePort books" block, or use these shortcodes:', 'loreport' ); ?></p>
			<table class="widefat striped loreport-options">
				<tbody>
					<tr><td><code>[loreport_books]</code></td><td><?php esc_html_e( 'Every book as a grid of covers with buy buttons. Options: series="SERIES_ID", limit="6", layout="list" (each book in full), buttons="no", link (see below).', 'loreport' ); ?></td></tr>
					<tr><td><code>[loreport_book slug="..."]</code></td><td><?php esc_html_e( 'One book with its buy buttons (or id="BOOK_ID").', 'loreport' ); ?></td></tr>
					<tr><td><code>[loreport_series slug="..."]</code></td><td><?php esc_html_e( 'A series in reading order, marking where to start (or id="SERIES_ID").', 'loreport' ); ?></td></tr>
					<tr><td><code>[loreport_featured_book]</code></td><td><?php esc_html_e( 'The featured book.', 'loreport' ); ?></td></tr>
					<tr><td><code>[loreport_book_page slug="..."]</code></td><td><?php esc_html_e( 'A book\'s page, as on LorePort but in your site\'s design: the book, then praise, the signup form, the sample and the rest of the series, as you set them up in LorePort. Without slug it shows the book in the address (?book=the-slug), so one page can show every book. Options: sections="praise,join,sample,series" (your own choice and order), name="no", link.', 'loreport' ); ?></td></tr>
					<tr><td><code>[loreport_book_link slug="..."]</code></td><td><?php esc_html_e( 'A link to the book\'s page on LorePort (once published). Options: text="Read more", link.', 'loreport' ); ?></td></tr>
					<tr><td><code>link="..."</code></td><td><?php esc_html_e( 'Where covers and titles lead: nowhere (the default), "loreport" (the book\'s LorePort page), or an address on your site with {slug} in it, such as link="/book/?book={slug}" for a page with [loreport_book_page] on it.', 'loreport' ); ?></td></tr>
				</tbody>
			</table>
			<p><?php esc_html_e( 'Theme developers: loreport_get_books(), loreport_get_book(), loreport_get_series(), loreport_get_featured_book(), loreport_book_buttons(), loreport_book_cover(), loreport_book_link() and loreport_book_page_sections() return the same books, and the templates can be replaced from your theme (see the plugin\'s README).', 'loreport' ); ?></p>
		<?php endif; ?>
		<?php
	}
}
