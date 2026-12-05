<?php
/**
 * Books, as a grid of covers or a list. Copy to your theme as
 * loreport/books.php to change it.
 *
 * @package LorePort
 *
 * @var array  $books   Books (see loreport_get_books()).
 * @var string $layout  "grid" or "list".
 * @var bool   $buttons Show buy buttons under each cover (grid).
 * @var string $link    Where covers and titles lead (see loreport_book_link()).
 */

defined( 'ABSPATH' ) || exit;

$loreport_show_buttons = $buttons ?? true;
$loreport_link_to      = $link ?? 'none';
?>
<div class="loreport-books loreport-books--<?php echo esc_attr( $layout ); ?>">
	<?php foreach ( $books as $loreport_book ) : ?>
		<?php if ( 'list' === $layout ) : ?>
			<?php $loreport_vars = array( 'book' => $loreport_book, 'link' => $loreport_link_to ); ?>
			<?php echo LorePort_Books_Display::template( 'book', $loreport_vars ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template. ?>
		<?php else : ?>
			<?php $loreport_link = loreport_book_link( $loreport_book, $loreport_link_to ); ?>
			<div class="loreport-books__item">
				<?php if ( $loreport_link ) : ?><a href="<?php echo esc_url( $loreport_link ); ?>"><?php endif; ?>
				<?php echo loreport_book_cover( $loreport_book, 'medium', array( 'class' => 'loreport-books__cover' ) ) ?: '<span class="loreport-books__cover loreport-books__nocover" aria-hidden="true"></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
				<span class="loreport-books__title"><?php echo esc_html( $loreport_book['title'] ); ?></span>
				<?php if ( $loreport_link ) : ?></a><?php endif; ?>
				<?php if ( loreport_book_series_line( $loreport_book ) ) : ?>
					<span class="loreport-books__series"><?php echo esc_html( loreport_book_series_line( $loreport_book ) ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $loreport_book['tagline'] ) : ?>
					<span class="loreport-books__tagline"><?php echo esc_html( $loreport_book['tagline'] ); ?></span>
				<?php endif; ?>
				<?php $loreport_buttons = $loreport_show_buttons ? loreport_book_buttons( $loreport_book ) : array(); ?>
				<?php if ( $loreport_buttons ) : ?>
					<span class="loreport-books__buttons">
						<?php foreach ( $loreport_buttons as $loreport_button ) : ?>
							<a class="loreport-books__button" href="<?php echo esc_url( $loreport_button['url'] ); ?>" rel="noopener"><?php echo esc_html( $loreport_button['label'] ); ?></a>
						<?php endforeach; ?>
					</span>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	<?php endforeach; ?>
</div>
