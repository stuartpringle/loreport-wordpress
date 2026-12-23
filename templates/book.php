<?php
/**
 * One book: cover, title, series, tagline, pitch or blurb, and buy buttons.
 * Copy to your theme as loreport/book.php to change it.
 *
 * @package LorePort
 *
 * @var array $book     A book (see loreport_get_books()).
 * @var bool   $featured Shown as the featured book (optional).
 * @var string $heading  The title's heading tag: h2, h3 (default) or h4 (optional).
 * @var string $link     Where the title leads (see loreport_book_link(); optional).
 */

defined( 'ABSPATH' ) || exit;

$loreport_featured = ! empty( $featured );
$loreport_upcoming = '' !== $book['release_date'] && $book['release_date'] > current_time( 'Y-m-d' );
$loreport_anchor   = LorePort_Books_Display::anchor( 'book-' . ( $book['slug'] ?: $book['id'] ) );
$loreport_heading  = in_array( $heading ?? '', array( 'h1', 'h2', 'h3', 'h4' ), true ) ? $heading : 'h3';
$loreport_link     = loreport_book_link( $book, (string) ( $link ?? 'none' ) );
?>
<article class="loreport-book<?php echo $loreport_featured ? ' loreport-book--featured' : ''; ?>"<?php echo $loreport_anchor ? ' id="' . esc_attr( $loreport_anchor ) . '"' : ''; ?>>
	<div class="loreport-book__cover"><?php echo loreport_book_cover( $book, $loreport_featured ? 'large' : 'medium' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></div>
	<div class="loreport-book__body">
		<?php if ( loreport_book_series_line( $book ) ) : ?>
			<p class="loreport-book__series"><?php echo esc_html( loreport_book_series_line( $book ) ); ?></p>
		<?php endif; ?>
		<<?php echo esc_attr( $loreport_heading ); ?> class="loreport-book__title">
			<?php if ( $loreport_link ) : ?>
				<a href="<?php echo esc_url( $loreport_link ); ?>"><?php echo esc_html( $book['title'] ); ?></a>
			<?php else : ?>
				<?php echo esc_html( $book['title'] ); ?>
			<?php endif; ?>
		</<?php echo esc_attr( $loreport_heading ); ?>>
		<?php if ( '' !== $book['subtitle'] ) : ?>
			<p class="loreport-book__subtitle"><?php echo esc_html( $book['subtitle'] ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $book['tagline'] ) : ?>
			<p class="loreport-book__tagline"><?php echo esc_html( $book['tagline'] ); ?></p>
		<?php endif; ?>
		<?php if ( $loreport_upcoming ) : ?>
			<?php /* translators: %s: release date */ ?>
			<p class="loreport-book__soon"><?php echo esc_html( sprintf( __( 'Coming %s', 'loreport' ), date_i18n( get_option( 'date_format' ), strtotime( $book['release_date'] ) ) ) ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $book['pitch'] || '' !== $book['blurb'] ) : ?>
			<?php if ( ( '' === $book['pitch'] || $loreport_featured ) && '' !== $book['blurb'] && '' !== ( $book['blurb_html'] ?? '' ) ) : ?>
				<div class="loreport-book__about"><?php echo wp_kses_post( $book['blurb_html'] ); ?></div>
			<?php else : ?>
				<div class="loreport-book__about"><?php echo wp_kses_post( wpautop( esc_html( '' !== $book['pitch'] && ! $loreport_featured ? $book['pitch'] : ( $book['blurb'] ?: $book['pitch'] ) ) ) ); ?></div>
			<?php endif; ?>
		<?php endif; ?>
		<?php $loreport_buttons = loreport_book_buttons( $book ); ?>
		<?php if ( $loreport_buttons ) : ?>
			<p class="loreport-book__buttons">
				<?php foreach ( $loreport_buttons as $loreport_button ) : ?>
					<a class="loreport-book__button wp-element-button" href="<?php echo esc_url( $loreport_button['url'] ); ?>" rel="noopener"><?php echo esc_html( $loreport_button['label'] ); ?></a>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>
	</div>
</article>
