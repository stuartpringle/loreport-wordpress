<?php
/**
 * A series: its name, description, buy buttons for the whole series, and its books in reading order, with
 * "Start here" on the book new readers should begin with, then its public mood boards. Copy to your theme
 * as loreport/series.php to change it.
 *
 * @package LorePort
 *
 * @var array $series A series (see loreport_get_series()).
 * @var array $books  Its books in reading order.
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="loreport-series">
	<h2 class="loreport-series__name"><?php echo esc_html( $series['name'] ); ?></h2>
	<?php if ( '' !== ( $series['description_html'] ?? '' ) ) : ?>
		<?php echo wp_kses_post( $series['description_html'] ); ?>
	<?php elseif ( '' !== $series['description'] ) : ?>
		<?php echo wp_kses_post( wpautop( esc_html( $series['description'] ) ) ); ?>
	<?php endif; ?>
	<?php $loreport_buttons = loreport_series_buttons( $series ); ?>
	<?php if ( $loreport_buttons ) : ?>
		<p class="loreport-book__buttons loreport-series__buttons">
			<?php foreach ( $loreport_buttons as $loreport_button ) : ?>
				<a class="loreport-book__button wp-element-button" href="<?php echo esc_url( $loreport_button['url'] ); ?>" rel="noopener"><?php echo esc_html( $loreport_button['label'] ); ?></a>
			<?php endforeach; ?>
		</p>
	<?php endif; ?>
	<?php foreach ( $books as $loreport_book ) : ?>
		<?php if ( count( $books ) > 1 && $loreport_book['id'] === $series['start_book_id'] ) : ?>
			<p class="loreport-series__start"><?php esc_html_e( 'Start here', 'loreport' ); ?></p>
		<?php endif; ?>
		<?php echo LorePort_Books_Display::template( 'book', array( 'book' => $loreport_book ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template. ?>
	<?php endforeach; ?>
	<?php if ( ! empty( $series['mood_boards'] ) ) : ?>
		<?php echo LorePort_Books_Display::template( 'mood-boards', array( 'boards' => $series['mood_boards'], 'heading' => 'h3' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template. ?>
	<?php endif; ?>
</section>
