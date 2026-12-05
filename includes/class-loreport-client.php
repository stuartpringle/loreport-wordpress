<?php
/**
 * Talks to the LorePort API (https://loreport.ca/docs/api).
 *
 * @package LorePort
 */

defined( 'ABSPATH' ) || exit;

/**
 * A small client for LorePort's API, version 1. Every call is made from the
 * WordPress server with the site's API key; the key never reaches a browser.
 */
class LorePort_Client {

	/**
	 * Where LorePort is. Override with the LOREPORT_API_URL constant (for example
	 * to test against a development copy) or the loreport_api_url filter.
	 */
	public static function base_url(): string {
		$url = defined( 'LOREPORT_API_URL' ) ? (string) LOREPORT_API_URL : 'https://loreport.ca';

		return untrailingslashit( (string) apply_filters( 'loreport_api_url', $url ) );
	}

	/**
	 * Calls the API.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path under /api/v1, such as "lists".
	 * @param array|null $body   JSON body.
	 * @param string     $key    API key to use instead of the saved one (for testing a new key).
	 * @param int        $timeout Seconds to wait (imports send bigger requests).
	 * @return array{status: int, body: array, error: string|null} status 0 means LorePort couldn't be reached.
	 */
	public static function request( string $method, string $path, ?array $body = null, string $key = '', int $timeout = 10 ): array {
		$key = '' !== $key ? $key : LorePort_Settings::api_key();
		if ( '' === $key ) {
			return array(
				'status' => 0,
				'body'   => array(),
				'error'  => __( 'No LorePort API key is saved yet.', 'loreport' ),
			);
		}

		$args = array(
			'method'      => $method,
			'timeout'     => $timeout,
			'redirection' => 0,
			'headers'     => array(
				'Authorization' => 'Bearer ' . $key,
				'Accept'        => 'application/json',
				'Content-Type'  => 'application/json',
				'User-Agent'    => 'LorePort-WordPress/' . LOREPORT_VERSION . '; ' . home_url( '/' ),
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( self::base_url() . '/api/v1/' . ltrim( $path, '/' ), $args );
		if ( is_wp_error( $response ) ) {
			return array(
				'status' => 0,
				'body'   => array(),
				'error'  => $response->get_error_message(),
			);
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$decoded = is_array( $decoded ) ? $decoded : array();

		return array(
			'status' => $status,
			'body'   => $decoded,
			'error'  => $status >= 400 ? (string) ( $decoded['error']['message'] ?? sprintf( 'HTTP %d', $status ) ) : null,
		);
	}

	/** The last lists LorePort sent: lists and when. Autoloaded, since forms on every page read it. */
	const LISTS_OPTION = 'loreport_lists_copy';

	/** WP-Cron event that refreshes the lists, so readers' page views never wait on LorePort. */
	const LISTS_HOOK = 'loreport_refresh_lists';

	/**
	 * The account's lists. The last copy LorePort sent is kept (and used while
	 * LorePort can't be reached) and refreshed after ten minutes: in the
	 * background on readers' pages, straight away in the admin. A failed
	 * refresh isn't tried again for five minutes.
	 *
	 * @param bool $fresh Ask LorePort now (the settings page's Test connection).
	 * @return array<int, array> Each with id, name, double_opt_in and consent_text; empty if never fetched.
	 */
	public static function lists( bool $fresh = false ): array {
		$copy  = (array) get_option( self::LISTS_OPTION, array() );
		$lists = isset( $copy['lists'] ) && is_array( $copy['lists'] ) ? $copy['lists'] : null;
		$stale = null === $lists || (int) ( $copy['at'] ?? 0 ) < time() - 10 * MINUTE_IN_SECONDS;
		if ( ! $fresh && ( ! $stale || get_transient( 'loreport_lists_failed' ) || '' === LorePort_Settings::api_key() ) ) {
			return $lists ?? array();
		}
		$reader = ! $fresh && ! is_admin() && ! wp_doing_cron() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		if ( $reader && null !== $lists ) {
			if ( ! wp_next_scheduled( self::LISTS_HOOK ) ) {
				wp_schedule_single_event( time(), self::LISTS_HOOK );
			}

			return $lists;
		}

		return self::refresh_lists( $reader ? 3 : 10 ) ?? $lists ?? array();
	}

	/**
	 * Fetches the lists and keeps the copy.
	 *
	 * @param int $timeout Seconds to wait.
	 * @return array|null Null if LorePort didn't answer.
	 */
	public static function refresh_lists( int $timeout = 10 ): ?array {
		$response = self::request( 'GET', 'lists', null, '', $timeout );
		if ( 200 !== $response['status'] ) {
			set_transient( 'loreport_lists_failed', 1, 5 * MINUTE_IN_SECONDS );

			return null;
		}
		$lists = array_values( array_filter( (array) ( $response['body']['data'] ?? array() ), 'is_array' ) );
		update_option(
			self::LISTS_OPTION,
			array(
				'lists' => $lists,
				'at'    => time(),
			),
			true
		);
		delete_transient( 'loreport_lists_failed' );

		return $lists;
	}

	/**
	 * The account's pen names (GET /pen-names), asked once per page load.
	 *
	 * @return array<int, array> Each with id and name.
	 */
	public static function pen_names(): array {
		static $names = null;
		if ( null === $names ) {
			$response = self::request( 'GET', 'pen-names' );
			$names    = 200 === $response['status'] ? array_values( array_filter( (array) ( $response['body']['data'] ?? array() ), 'is_array' ) ) : array();
		}

		return $names;
	}

	/** Forgets the lists (another key, or a change made from here), so they're fetched again. */
	public static function forget_lists(): void {
		delete_option( self::LISTS_OPTION );
		delete_transient( 'loreport_lists_failed' );
	}

	/**
	 * One list by ID, from the cached lists.
	 *
	 * @param string $list_id List ID.
	 * @return array|null
	 */
	public static function find_list( string $list_id ): ?array {
		foreach ( self::lists() as $list ) {
			if ( ( $list['id'] ?? '' ) === $list_id ) {
				return $list;
			}
		}

		return null;
	}
}
