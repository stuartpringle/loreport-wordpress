<?php
/**
 * The press kit: bios with Copy buttons, photos, books, talking points and
 * how to get in touch. Copy to your theme as loreport/press-kit.php to
 * change it.
 *
 * @package LorePort
 *
 * @var array $kit       bios (line, short, long: only those written), facts (pronunciation, pronouns, where, genres),
 *                       photos (url, credit), books (title, series, release_date, pitch, blurb_html, comps,
 *                       content_notes, cover_url, isbns, praise, url), topics, questions, appearances,
 *                       contact (label, email, or null), numbers (readers, open_rate, or null), download_url, sheet_url.
 * @var bool  $books     Show the books.
 * @var bool  $downloads Show the zip and one-page sheet buttons.
 */

defined( 'ABSPATH' ) || exit;

$loreport_lengths = array(
	'line'  => __( 'In one line', 'loreport' ),
	'short' => __( 'Short', 'loreport' ),
	'long'  => __( 'Long', 'loreport' ),
);
?>
<div class="loreport-press-kit">
	<?php if ( $kit['facts'] ) : ?>
		<p class="loreport-press-kit__facts"><?php echo esc_html( implode( ' · ', $kit['facts'] ) ); ?></p>
	<?php endif; ?>
	<?php if ( $downloads && ( '' !== $kit['download_url'] || '' !== $kit['sheet_url'] ) ) : ?>
		<p class="loreport-press-kit__downloads">
			<?php if ( '' !== $kit['download_url'] ) : ?>
				<a class="wp-element-button" href="<?php echo esc_url( $kit['download_url'] ); ?>"><?php esc_html_e( 'Download everything (zip)', 'loreport' ); ?></a>
			<?php endif; ?>
			<?php if ( '' !== $kit['sheet_url'] ) : ?>
				<a href="<?php echo esc_url( $kit['sheet_url'] ); ?>"><?php esc_html_e( 'One-page sheet (PDF)', 'loreport' ); ?></a>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<?php if ( $kit['bios'] ) : ?>
		<section class="loreport-press-kit__section">
			<h2><?php esc_html_e( 'About', 'loreport' ); ?></h2>
			<?php foreach ( $kit['bios'] as $loreport_length => $loreport_bio ) : ?>
				<div class="loreport-press-kit__bio">
					<p class="loreport-press-kit__bio-head">
						<strong><?php echo esc_html( $loreport_lengths[ $loreport_length ] ); ?></strong>
						<button type="button" class="loreport-press-kit__copy" data-loreport-copy="<?php echo esc_attr( $loreport_bio ); ?>" data-loreport-copied="<?php esc_attr_e( 'Copied', 'loreport' ); ?>"><?php esc_html_e( 'Copy', 'loreport' ); ?></button>
					</p>
					<p><?php echo nl2br( esc_html( $loreport_bio ) ); ?></p>
				</div>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>

	<?php if ( $kit['photos'] ) : ?>
		<section class="loreport-press-kit__section">
			<h2><?php esc_html_e( 'Photos', 'loreport' ); ?></h2>
			<div class="loreport-press-kit__photos">
				<?php foreach ( $kit['photos'] as $loreport_photo ) : ?>
					<figure>
						<a href="<?php echo esc_url( $loreport_photo['url'] ); ?>"><img src="<?php echo esc_url( $loreport_photo['url'] ); ?>" alt="" loading="lazy"></a>
						<figcaption><?php echo esc_html( '' !== $loreport_photo['credit'] ? $loreport_photo['credit'] . ' · ' : '' ); ?><a href="<?php echo esc_url( $loreport_photo['url'] ); ?>" download><?php esc_html_e( 'Full size', 'loreport' ); ?></a></figcaption>
					</figure>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( $books && $kit['books'] ) : ?>
		<section class="loreport-press-kit__section">
			<h2><?php esc_html_e( 'Books', 'loreport' ); ?></h2>
			<?php foreach ( $kit['books'] as $loreport_book ) : ?>
				<div class="loreport-press-kit__book">
					<?php if ( '' !== $loreport_book['cover_url'] ) : ?>
						<div class="loreport-press-kit__cover">
							<img src="<?php echo esc_url( $loreport_book['cover_url'] ); ?>" alt="" loading="lazy">
							<a href="<?php echo esc_url( $loreport_book['cover_url'] ); ?>" download><?php esc_html_e( 'Cover, full size', 'loreport' ); ?></a>
						</div>
					<?php endif; ?>
					<div>
						<h3><?php echo esc_html( $loreport_book['title'] ); ?></h3>
						<?php
						$loreport_meta = array_filter( array( $loreport_book['series'], '' !== $loreport_book['release_date'] ? date_i18n( get_option( 'date_format' ), strtotime( $loreport_book['release_date'] ) ) : '' ) );
						?>
						<?php if ( $loreport_meta ) : ?>
							<p class="loreport-press-kit__meta"><?php echo esc_html( implode( ' · ', $loreport_meta ) ); ?></p>
						<?php endif; ?>
						<?php if ( '' !== $loreport_book['pitch'] ) : ?>
							<p><em><?php echo esc_html( $loreport_book['pitch'] ); ?></em></p>
						<?php endif; ?>
						<?php if ( '' !== $loreport_book['blurb_html'] ) : ?>
							<div class="loreport-press-kit__blurb"><?php echo wp_kses_post( $loreport_book['blurb_html'] ); ?></div>
						<?php endif; ?>
						<?php if ( '' !== $loreport_book['comps'] ) : ?>
							<?php /* translators: comparable books or authors */ ?>
							<p class="loreport-press-kit__meta"><?php echo esc_html( sprintf( __( 'For fans of %s', 'loreport' ), $loreport_book['comps'] ) ); ?></p>
						<?php endif; ?>
						<?php if ( '' !== $loreport_book['content_notes'] ) : ?>
							<?php /* translators: the book's content notes */ ?>
							<p class="loreport-press-kit__meta"><?php echo esc_html( sprintf( __( 'Content notes: %s', 'loreport' ), $loreport_book['content_notes'] ) ); ?></p>
						<?php endif; ?>
						<?php if ( $loreport_book['isbns'] ) : ?>
							<p class="loreport-press-kit__meta">ISBN: <?php echo esc_html( implode( ' · ', $loreport_book['isbns'] ) ); ?></p>
						<?php endif; ?>
						<?php foreach ( $loreport_book['praise'] as $loreport_quote ) : ?>
							<blockquote class="loreport-press-kit__praise">“<?php echo esc_html( $loreport_quote['quote'] ); ?>”<?php echo '' !== $loreport_quote['by'] ? ' <cite>— ' . esc_html( $loreport_quote['by'] ) . '</cite>' : ''; ?></blockquote>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>

	<?php foreach ( array( 'topics' => __( 'Talking points', 'loreport' ), 'questions' => __( 'Questions to ask', 'loreport' ), 'appearances' => __( 'Heard on', 'loreport' ) ) as $loreport_key => $loreport_heading ) : ?>
		<?php if ( $kit[ $loreport_key ] ) : ?>
			<section class="loreport-press-kit__section">
				<h2><?php echo esc_html( $loreport_heading ); ?></h2>
				<ul>
					<?php foreach ( $kit[ $loreport_key ] as $loreport_line ) : ?>
						<li><?php echo make_clickable( esc_html( $loreport_line ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped, then links added ?></li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endif; ?>
	<?php endforeach; ?>

	<?php if ( $kit['numbers'] ) : ?>
		<section class="loreport-press-kit__section">
			<h2><?php esc_html_e( 'Newsletter', 'loreport' ); ?></h2>
			<?php /* translators: a rounded number of newsletter readers */ ?>
			<p><?php echo esc_html( sprintf( __( 'About %s readers', 'loreport' ), number_format_i18n( $kit['numbers']['readers'] ) ) ); ?><?php if ( null !== $kit['numbers']['open_rate'] ) : ?><br><?php /* translators: a percentage */ ?><?php echo esc_html( sprintf( __( '%d%% typical open rate', 'loreport' ), $kit['numbers']['open_rate'] ) ); ?><?php endif; ?></p>
		</section>
	<?php endif; ?>

	<?php if ( $kit['contact'] ) : ?>
		<section class="loreport-press-kit__section">
			<h2><?php esc_html_e( 'Get in touch', 'loreport' ); ?></h2>
			<p><strong><?php echo esc_html( '' !== $kit['contact']['label'] ? $kit['contact']['label'] : __( 'Contact', 'loreport' ) ); ?></strong><br>
			<?php
			// antispambot() returns the address as HTML entities, so it isn't escaped again; it passed is_email() when the copy was made.
			$loreport_email = antispambot( $kit['contact']['email'] );
			?>
			<a href="mailto:<?php echo $loreport_email; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php echo $loreport_email; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a></p>
		</section>
	<?php endif; ?>
</div>
