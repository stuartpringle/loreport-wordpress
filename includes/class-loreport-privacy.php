<?php
/**
 * Suggested privacy-policy wording.
 *
 * @package LorePort
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds a suggested paragraph to WordPress's privacy-policy guide (Settings →
 * Privacy → Policy guide), and joins Tools → Export / Erase Personal Data for
 * what the plugin keeps on this site: signups waiting to reach LorePort, and
 * a comment's "subscribe once approved" mark. (Subscribers themselves live in
 * LorePort, which handles requests for them.)
 */
class LorePort_Privacy {

	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'suggest' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Adds the exporter.
	 *
	 * @param array $exporters Exporters.
	 */
	public static function register_exporter( array $exporters ): array {
		$exporters['loreport'] = array(
			'exporter_friendly_name' => __( 'LorePort newsletter signups', 'loreport' ),
			'callback'               => array( __CLASS__, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Adds the eraser.
	 *
	 * @param array $erasers Erasers.
	 */
	public static function register_eraser( array $erasers ): array {
		$erasers['loreport'] = array(
			'eraser_friendly_name' => __( 'LorePort newsletter signups', 'loreport' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * A reader's waiting signups and comment marks.
	 *
	 * @param string $email The reader's address.
	 */
	public static function export( string $email ): array {
		$items = array();
		foreach ( LorePort_Signups::queue() as $item ) {
			$signup = (array) $item['signup'];
			if ( strtolower( (string) ( $signup['email'] ?? '' ) ) !== strtolower( $email ) ) {
				continue;
			}
			$data = array(
				array(
					'name'  => __( 'Email', 'loreport' ),
					'value' => (string) $signup['email'],
				),
				array(
					'name'  => __( 'Signed up', 'loreport' ),
					'value' => wp_date( 'Y-m-d H:i', (int) $item['first_at'] ),
				),
			);
			foreach ( array(
				'name'         => __( 'Name', 'loreport' ),
				'ip'           => __( 'IP address', 'loreport' ),
				'user_agent'   => __( 'Browser', 'loreport' ),
				'source'       => __( 'Where', 'loreport' ),
				'consent_text' => __( 'What they agreed to', 'loreport' ),
			) as $field => $label ) {
				if ( isset( $signup[ $field ] ) ) {
					$data[] = array(
						'name'  => $label,
						'value' => (string) $signup[ $field ],
					);
				}
			}
			$items[] = array(
				'group_id'    => 'loreport-signups',
				'group_label' => __( 'Newsletter signups waiting to reach LorePort', 'loreport' ),
				'item_id'     => 'loreport-signup-' . $item['id'],
				'data'        => $data,
			);
		}
		foreach ( self::marked_comments( $email ) as $comment_id ) {
			$items[] = array(
				'group_id'    => 'loreport-comments',
				'group_label' => __( 'Newsletter signups waiting for a comment to be approved', 'loreport' ),
				'item_id'     => 'loreport-comment-' . $comment_id,
				'data'        => array(
					array(
						'name'  => __( 'Comment', 'loreport' ),
						'value' => get_comment_link( $comment_id ),
					),
				),
			);
		}

		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Removes a reader's waiting signups and comment marks (so they won't be
	 * signed up later either).
	 *
	 * @param string $email The reader's address.
	 */
	public static function erase( string $email ): array {
		$removed = LorePort_Signups::forget( $email );
		foreach ( self::marked_comments( $email ) as $comment_id ) {
			delete_comment_meta( $comment_id, LorePort_Comments::META );
			++$removed;
		}

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * The reader's comments that will sign them up once approved.
	 *
	 * @param string $email The reader's address.
	 * @return int[]
	 */
	private static function marked_comments( string $email ): array {
		return array_map(
			'intval',
			get_comments(
				array(
					'author_email' => $email,
					'meta_key'     => LorePort_Comments::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only for privacy requests.
					'fields'       => 'ids',
					'status'       => 'all',
				)
			)
		);
	}

	public static function suggest(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text for the newsletter signup forms and checkboxes provided by the LorePort plugin. Change it to match how you use them.', 'loreport' ) . '</p>'
			. '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'loreport' ) . '</strong> '
			. esc_html__( 'When you sign up for our newsletter (with a signup form, or by ticking the box when you comment or buy something), we send your email address, your name if you give it, your IP address, your browser\'s user agent and the time to LorePort (loreport.ca), which manages our mailing list and sends our newsletters. This is our record of your consent. If our list asks you to confirm, LorePort emails you a link first. If LorePort can\'t be reached at that moment, these details are kept on this website for up to a week while we try again, then deleted. You can unsubscribe at any time with the link in every newsletter. LorePort\'s privacy policy explains how it handles your data.', 'loreport' )
			. '</p>';

		wp_add_privacy_policy_content( 'LorePort', wp_kses_post( $text ) );
	}
}
