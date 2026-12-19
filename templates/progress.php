<?php
/**
 * Writing progress: each book's title, a bar with its percent (when it has a
 * word goal), and the line LorePort shows readers ("62% drafted", "In
 * editing"). Copy to your theme as loreport/progress.php to change it.
 *
 * @package LorePort
 *
 * @var array $items      Each with title, line, percent (or null), words, word_goal (or null), href ('' for no link), event ("Being written for 50K November 2027: 32,000 words", or '').
 * @var array $events     The author's writing events: each with heading ("My 50K November 2027"), line, percent (or null before it starts), won.
 * @var bool  $words      Show the word count.
 * @var bool  $show_title Show each book's title.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="loreport-progress">
	<?php foreach ( $items as $loreport_item ) : ?>
		<div class="loreport-progress__book">
			<?php if ( $show_title ) : ?>
				<p class="loreport-progress__title">
					<?php if ( '' !== $loreport_item['href'] ) : ?>
						<a href="<?php echo esc_url( $loreport_item['href'] ); ?>"><?php echo esc_html( $loreport_item['title'] ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $loreport_item['title'] ); ?>
					<?php endif; ?>
				</p>
			<?php endif; ?>
			<?php if ( null !== $loreport_item['percent'] ) : ?>
				<div class="loreport-progress__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $loreport_item['percent'] ); ?>" aria-label="<?php echo esc_attr( $loreport_item['title'] ); ?>">
					<span style="width: <?php echo esc_attr( (string) $loreport_item['percent'] ); ?>%"></span>
				</div>
			<?php endif; ?>
			<p class="loreport-progress__line">
				<?php echo esc_html( $loreport_item['line'] ); ?>
				<?php if ( $words && $loreport_item['word_goal'] ) : ?>
					<span class="loreport-progress__words">
						<?php
						/* translators: 1: words written, 2: the book's word goal */
						echo esc_html( sprintf( __( '%1$s of %2$s words', 'loreport' ), number_format_i18n( $loreport_item['words'] ), number_format_i18n( $loreport_item['word_goal'] ) ) );
						?>
					</span>
				<?php endif; ?>
			</p>
			<?php if ( '' !== ( $loreport_item['event'] ?? '' ) ) : ?>
				<p class="loreport-progress__event"><?php echo esc_html( $loreport_item['event'] ); ?></p>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
	<?php foreach ( $events ?? array() as $loreport_event ) : ?>
		<div class="loreport-progress__book loreport-progress__book--event<?php echo $loreport_event['won'] ? ' loreport-progress__book--won' : ''; ?>">
			<p class="loreport-progress__title"><?php echo esc_html( $loreport_event['heading'] ); ?></p>
			<?php if ( null !== $loreport_event['percent'] ) : ?>
				<div class="loreport-progress__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $loreport_event['percent'] ); ?>" aria-label="<?php echo esc_attr( $loreport_event['heading'] ); ?>">
					<span style="width: <?php echo esc_attr( (string) $loreport_event['percent'] ); ?>%"></span>
				</div>
			<?php endif; ?>
			<p class="loreport-progress__line"><?php echo esc_html( $loreport_event['line'] ); ?></p>
		</div>
	<?php endforeach; ?>
</div>
