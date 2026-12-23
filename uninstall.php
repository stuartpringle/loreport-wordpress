<?php
/**
 * Removes everything the plugin stored when it's deleted, on every site of a
 * network: settings, the signup queue, the copied books and their covers,
 * cached answers from LorePort, scheduled events, and comments' "subscribe
 * once approved" marks. Orders keep their notes (they're the shop's record).
 *
 * @package LorePort
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// WordPress loads only this file when deleting a plugin; the API client names the version in its User-Agent.
defined( 'LOREPORT_VERSION' ) || define( 'LOREPORT_VERSION', 'uninstall' );

/**
 * Cleans one site.
 */
function loreport_uninstall_site(): void {
	global $wpdb;

	// Books module: ask LorePort to stop sending this site book changes.
	$hook = (array) get_option( 'loreport_books_webhook', array() );
	$key  = (string) get_option( 'loreport_api_key', '' );
	if ( '' !== $key && ! empty( $hook['id'] ) && preg_match( '/^[0-9a-z]{26}$/', (string) $hook['id'] ) ) {
		require_once __DIR__ . '/includes/class-loreport-client.php';
		LorePort_Client::request( 'DELETE', 'webhooks/' . $hook['id'], null, $key, 5 );
	}

	// The copied books and series, and their covers.
	foreach ( get_posts(
		array(
			'post_type'      => array( 'loreport_book', 'loreport_series' ),
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	) as $post_id ) {
		$cover = (int) get_post_thumbnail_id( $post_id );
		if ( $cover && get_post_meta( $cover, '_loreport_cover', true ) ) {
			wp_delete_attachment( $cover, true );
		}
		wp_delete_post( $post_id, true );
	}

	foreach ( array( 'loreport_api_key', 'loreport_default_list', 'loreport_comments', 'loreport_woocommerce', 'loreport_popup', 'loreport_signup_queue', 'loreport_lists_copy', 'loreport_books', 'loreport_books_webhook', 'loreport_books_state', 'loreport_progress_copy', 'loreport_press_kit_copy', 'loreport_signups_ready' ) as $option ) {
		delete_option( $option );
	}

	// Every cached answer and limit counter (lists, menu, status, imports, rate limits...).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off clean-up.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_loreport_' ) . '%', $wpdb->esc_like( '_transient_timeout_loreport_' ) . '%' ) );
	wp_cache_flush_group( 'transient' );

	delete_metadata( 'comment', 0, '_loreport_subscribe', '', true );

	foreach ( array( 'loreport_retry_signups', 'loreport_send_signups', 'loreport_refresh_lists', 'loreport_books_check', 'loreport_books_sync_soon', 'loreport_refresh_progress', 'loreport_refresh_press_kit' ) as $event ) {
		wp_clear_scheduled_hook( $event );
	}
	wp_unschedule_hook( 'loreport_books_refresh' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $loreport_site ) {
		switch_to_blog( $loreport_site );
		loreport_uninstall_site();
		restore_current_blog();
	}
} else {
	loreport_uninstall_site();
}
