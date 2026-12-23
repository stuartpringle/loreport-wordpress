<?php
/**
 * The author's public Pinterest mood boards for a book or series: a card for each (its cover, kept by LorePort, and
 * a link to Pinterest), with the board itself under "Show the board" when the author chose to show it. Nothing loads
 * from Pinterest until a reader opens one. Copy to your theme as loreport/mood-boards.php to change it.
 *
 * @package LorePort
 *
 * @var array  $boards  Boards: id, name, url, cover_url, embed_url ('' unless the board itself may show).
 * @var string $heading The heading's level, h2 or h3.
 */

defined( 'ABSPATH' ) || exit;

$loreport_level = in_array( $heading ?? '', array( 'h2', 'h3' ), true ) ? $heading : 'h2';
?>
<section class="loreport-boards">
	<<?php echo esc_attr( $loreport_level ); ?> class="loreport-boards__heading"><?php echo esc_html( _n( 'Mood board', 'Mood boards', count( $boards ), 'loreport' ) ); ?></<?php echo esc_attr( $loreport_level ); ?>>
	<div class="loreport-boards__grid">
		<?php foreach ( $boards as $loreport_board ) : ?>
			<div class="loreport-boards__board">
				<a class="loreport-boards__card" href="<?php echo esc_url( $loreport_board['url'] ); ?>" target="_blank" rel="noopener">
					<?php if ( '' !== $loreport_board['cover_url'] ) : ?>
						<img src="<?php echo esc_url( $loreport_board['cover_url'] ); ?>" alt="" loading="lazy" decoding="async" width="400" height="300">
					<?php else : ?>
						<span class="loreport-boards__nocover" aria-hidden="true"></span>
					<?php endif; ?>
					<span class="loreport-boards__name"><?php echo esc_html( $loreport_board['name'] ); ?></span>
					<span class="loreport-boards__where"><?php esc_html_e( 'On Pinterest', 'loreport' ); ?></span>
				</a>
				<?php if ( '' !== $loreport_board['embed_url'] ) : ?>
					<details class="loreport-boards__embed">
						<summary><?php esc_html_e( 'Show the board', 'loreport' ); ?></summary>
						<?php /* A lazy frame in a closed details element loads only when it's opened. */ ?>
						<iframe src="<?php echo esc_url( $loreport_board['embed_url'] ); ?>" title="<?php echo esc_attr( $loreport_board['name'] ); ?>" loading="lazy" width="100%" height="600" style="border:0" sandbox="allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox"></iframe>
					</details>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
</section>
