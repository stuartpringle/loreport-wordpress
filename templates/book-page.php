<?php
/**
 * A book's page: the book, then the sections the author chose in LorePort
 * (praise, the signup form, a sample, the rest of the series) in their order.
 * Copy to your theme as loreport/book-page.php to change it.
 *
 * @package LorePort
 *
 * @var array      $book         The book (see loreport_get_books()).
 * @var string[]   $sections     Sections to show, in order: praise, join, sample, series, boards (mood boards).
 * @var array      $series_books The books in its series, in reading order ([] without one).
 * @var array|null $series       Its series (see loreport_get_series()), or null.
 * @var string     $link         Where other books in the series lead (see loreport_book_link()).
 * @var bool       $show_name    Ask for a name in the signup form.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="loreport-book-page">
	<?php $loreport_vars = array( 'book' => $book, 'featured' => true, 'heading' => 'h2' ); ?>
	<?php echo LorePort_Books_Display::template( 'book', $loreport_vars ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template. ?>

	<?php foreach ( $sections as $loreport_section ) : ?>
		<?php if ( 'praise' === $loreport_section ) : ?>
			<section class="loreport-book-page__section loreport-book-page__praise">
				<?php /* translators: %s: book title */ ?>
				<h2><?php echo esc_html( sprintf( __( 'Praise for %s', 'loreport' ), $book['title'] ) ); ?></h2>
				<?php foreach ( $book['page']['praise'] as $loreport_quote ) : ?>
					<figure class="loreport-book-page__quote">
						<blockquote><?php echo wp_kses_post( wpautop( esc_html( $loreport_quote['quote'] ) ) ); ?></blockquote>
						<?php if ( '' !== $loreport_quote['by'] ) : ?>
							<figcaption>
								<?php if ( '' !== $loreport_quote['url'] ) : ?>
									<a href="<?php echo esc_url( $loreport_quote['url'] ); ?>" rel="noopener nofollow"><?php echo esc_html( $loreport_quote['by'] ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $loreport_quote['by'] ); ?>
								<?php endif; ?>
							</figcaption>
						<?php endif; ?>
					</figure>
				<?php endforeach; ?>
			</section>

		<?php elseif ( 'join' === $loreport_section ) : ?>
			<section class="loreport-book-page__section loreport-book-page__join">
				<h2><?php esc_html_e( 'Hear about new books first', 'loreport' ); ?></h2>
				<?php $loreport_form = array( 'listId' => $book['signup_list_id'], 'showName' => $show_name, 'layout' => 'inline', 'formStyle' => 'plain' ); ?>
				<?php echo LorePort_Form::render( $loreport_form ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the form escapes its own parts. ?>
			</section>

		<?php elseif ( 'sample' === $loreport_section ) : ?>
			<section class="loreport-book-page__section loreport-book-page__sample">
				<h2><?php esc_html_e( 'Read a sample', 'loreport' ); ?></h2>
				<details>
					<summary><?php echo esc_html( '' !== $book['page']['sample']['title'] ? $book['page']['sample']['title'] : __( 'Read the first chapter', 'loreport' ) ); ?></summary>
					<div class="loreport-book-page__chapter">
						<?php if ( '' !== $book['page']['sample']['title'] ) : ?>
							<h3><?php echo esc_html( $book['page']['sample']['title'] ); ?></h3>
						<?php endif; ?>
						<?php echo wp_kses_post( $book['page']['sample']['html'] ); ?>
					</div>
				</details>
			</section>

		<?php elseif ( 'boards' === $loreport_section && ! empty( $book['mood_boards'] ) ) : ?>
			<div class="loreport-book-page__section loreport-book-page__boards">
				<?php echo LorePort_Books_Display::template( 'mood-boards', array( 'boards' => $book['mood_boards'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template. ?>
			</div>

		<?php elseif ( 'series' === $loreport_section && count( $series_books ) > 1 ) : ?>
			<?php
			$loreport_ids      = array_column( $series_books, 'id' );
			$loreport_position = array_search( $book['id'], $loreport_ids, true );
			$loreport_start    = $series ? loreport_get_book( $series['start_book_id'] ) : null;
			$loreport_start    = $loreport_start && $loreport_start['id'] !== $book['id'] ? $loreport_start : null;
			$loreport_start_to = $loreport_start ? loreport_book_link( $loreport_start, $link ) : '';
			?>
			<section class="loreport-book-page__section loreport-book-page__series">
				<?php if ( false !== $loreport_position ) : ?>
					<?php /* translators: 1: the book's place in the series, 2: how many books */ ?>
					<p class="loreport-book-page__kicker"><?php echo esc_html( sprintf( __( 'Book %1$d of %2$d', 'loreport' ), $loreport_position + 1, count( $series_books ) ) ); ?></p>
				<?php endif; ?>
				<h2><?php echo esc_html( $book['series_name'] ); ?></h2>
				<?php if ( $loreport_start && $loreport_start_to ) : ?>
					<p class="loreport-book-page__start">
						<?php esc_html_e( 'New to the series?', 'loreport' ); ?>
						<?php /* translators: %s: book title */ ?>
						<a href="<?php echo esc_url( $loreport_start_to ); ?>"><?php echo esc_html( sprintf( __( 'Start with %s', 'loreport' ), $loreport_start['title'] ) ); ?></a>
					</p>
				<?php endif; ?>
				<ol class="loreport-book-page__series-books">
					<?php foreach ( $series_books as $loreport_item ) : ?>
						<?php
						$loreport_here = $loreport_item['id'] === $book['id'];
						$loreport_to   = $loreport_here ? '' : loreport_book_link( $loreport_item, $link );
						?>
						<li<?php echo $loreport_here ? ' class="is-here" aria-current="page"' : ''; ?>>
							<?php if ( $loreport_to ) : ?><a href="<?php echo esc_url( $loreport_to ); ?>"><?php endif; ?>
							<?php echo loreport_book_cover( $loreport_item, 'medium', array( 'alt' => '' ) ) ?: '<span class="loreport-books__nocover" aria-hidden="true"></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
							<span class="loreport-book-page__series-title"><?php echo esc_html( $loreport_item['title'] ); ?></span>
							<?php if ( $loreport_to ) : ?></a><?php endif; ?>
							<?php if ( $loreport_here ) : ?>
								<span class="loreport-book-page__note"><?php esc_html_e( 'This book', 'loreport' ); ?></span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ol>
			</section>
		<?php endif; ?>
	<?php endforeach; ?>
</div>
