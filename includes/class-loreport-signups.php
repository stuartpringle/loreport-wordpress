<?php
/**
 * Sending signups to LorePort, with a retry queue.
 *
 * @package LorePort
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends signups to LorePort's POST /signups, which treats them like its own
 * signup forms (double opt-in, consent record with the reader's IP address).
 * When LorePort can't be reached, signups wait in a queue and WP-Cron retries
 * them for up to a week.
 */
class LorePort_Signups {

	const QUEUE_OPTION = 'loreport_signup_queue';

	const CRON_HOOK = 'loreport_retry_signups';

	/** Signups kept waiting at most. */
	const QUEUE_LIMIT = 1000;

	/** How long a waiting signup is kept, in days. */
	const QUEUE_DAYS = 7;

	/** WP-Cron event that sends signups queued to go out straight away (comments, checkout). */
	const SEND_HOOK = 'loreport_send_signups';

	/** Signups sent per retry run, so a run stays inside PHP's time limit. */
	const BATCH = 50;

	/** How long a form, once shown, can be sent (cached pages included), in days. */
	const TOKEN_DAYS = 30;

	/** The HTTP status of the last signup sent (0: LorePort couldn't be reached). */
	private static int $last_http = 0;

	public static function init(): void {
		add_action( 'admin_post_nopriv_loreport_signup', array( __CLASS__, 'handle_form' ) );
		add_action( 'admin_post_loreport_signup', array( __CLASS__, 'handle_form' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'retry' ) );
		add_action( self::SEND_HOOK, array( __CLASS__, 'retry' ) );
		add_action( LorePort_Client::LISTS_HOOK, fn() => LorePort_Client::refresh_lists() );
		add_action( 'rest_api_init', array( __CLASS__, 'rest_routes' ) );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			self::schedule_retries();
		}
	}

	public static function schedule_retries(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON_HOOK );
		}
	}

	public static function unschedule_retries(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( self::SEND_HOOK );
		wp_clear_scheduled_hook( LorePort_Client::LISTS_HOOK );
	}

	/**
	 * The fields LorePort takes, cleaned.
	 *
	 * @param array $signup email, list_id, and optionally name, ip, user_agent, source, consent_text.
	 */
	/**
	 * Tags for new readers, from a comma-separated setting or a list: at most 10,
	 * each at most 64 characters (LorePort's limits), without "|" (the token's separator).
	 *
	 * @param string|array $tags Tags.
	 * @return list<string>
	 */
	public static function clean_tags( $tags ): array {
		$tags = is_array( $tags ) ? $tags : explode( ',', (string) $tags );
		$tags = array_map( fn ( $tag ) => mb_substr( trim( str_replace( '|', '', sanitize_text_field( (string) $tag ) ) ), 0, 64 ), $tags );

		return array_slice( array_values( array_unique( array_filter( $tags, 'strlen' ) ) ), 0, 10 );
	}

	private static function clean( array $signup ): array {
		$tags = self::clean_tags( $signup['tags'] ?? array() );

		return array_filter(
			array(
				'email'        => sanitize_email( (string) ( $signup['email'] ?? '' ) ),
				'name'         => isset( $signup['name'] ) ? mb_substr( sanitize_text_field( (string) $signup['name'] ), 0, 255 ) : null,
				'list_id'      => (string) ( $signup['list_id'] ?? '' ),
				'ip'           => isset( $signup['ip'] ) && filter_var( $signup['ip'], FILTER_VALIDATE_IP ) ? (string) $signup['ip'] : null,
				'user_agent'   => isset( $signup['user_agent'] ) ? mb_substr( (string) $signup['user_agent'], 0, 500 ) : null,
				'source'       => isset( $signup['source'] ) ? mb_substr( (string) $signup['source'], 0, 100 ) : null,
				'consent_text' => isset( $signup['consent_text'] ) ? mb_substr( (string) $signup['consent_text'], 0, 1000 ) : null,
				// Held in LorePort until the reader confirms, like any automation they start.
				'tags'         => $tags ? $tags : null,
			),
			fn( $value ) => null !== $value && '' !== $value
		);
	}

	/**
	 * Sends a signup in the background (WP-Cron, straight away), so a comment
	 * or a checkout never waits on LorePort.
	 *
	 * @param array $signup As for submit().
	 * @return string queued, invalid or error.
	 */
	public static function later( array $signup ): string {
		$signup = self::clean( $signup );
		if ( empty( $signup['email'] ) || ! is_email( $signup['email'] ) ) {
			return 'invalid';
		}
		if ( empty( $signup['list_id'] ) || ! self::enqueue( $signup, 0 ) ) {
			return 'error';
		}
		if ( ! wp_next_scheduled( self::SEND_HOOK ) ) {
			wp_schedule_single_event( time(), self::SEND_HOOK );
		}
		spawn_cron();

		return 'queued';
	}

	/**
	 * Sends one signup.
	 *
	 * @param array $signup           email, list_id, and optionally name, ip, user_agent, source, consent_text.
	 * @param bool  $queue_on_failure Keep it to try again if LorePort can't take it now.
	 * @return string pending, subscribed, already, refused, invalid, queued or error; retry when it
	 *                wasn't queued but is worth trying again.
	 */
	public static function submit( array $signup, bool $queue_on_failure = true ): string {
		$signup = self::clean( $signup );
		if ( empty( $signup['email'] ) || ! is_email( $signup['email'] ) ) {
			return 'invalid';
		}
		if ( empty( $signup['list_id'] ) ) {
			return 'error';
		}

		$response        = LorePort_Client::request( 'POST', 'signups', $signup );
		$status          = $response['status'];
		self::$last_http = $status;

		if ( 200 === $status || 201 === $status ) {
			return array(
				'pending_confirmation' => 'pending',
				'subscribed'           => 'subscribed',
			)[ $response['body']['outcome'] ?? '' ] ?? 'already';
		}
		if ( 422 === $status ) {
			$fields = (array) ( $response['body']['error']['fields'] ?? array() );

			return isset( $fields['email'] ) && count( $fields ) === 1 && is_email( $signup['email'] ) ? 'refused' : 'invalid';
		}
		if ( 404 === $status ) {
			// The list doesn't exist (any more): a settings problem, not worth retrying.
			self::log( 'The list ' . $signup['list_id'] . ' wasn\'t found in LorePort. Check the form\'s list.' );

			return 'error';
		}

		// Unreachable, rate-limited, a LorePort error, or a key problem: keep it and try again later.
		self::log( 'Signup will be retried: ' . (string) $response['error'] );
		if ( ! $queue_on_failure ) {
			return 'retry';
		}

		return self::enqueue( $signup, 1 ) ? 'queued' : 'error';
	}

	/**
	 * Signups waiting to be sent, without those past their week.
	 *
	 * @return array<int, array{id: string, signup: array, attempts: int, first_at: int, next_at: int}>
	 */
	public static function queue(): array {
		$queue = array();
		foreach ( (array) get_option( self::QUEUE_OPTION, array() ) as $item ) {
			if ( is_array( $item ) && time() - (int) ( $item['first_at'] ?? 0 ) <= self::QUEUE_DAYS * DAY_IN_SECONDS ) {
				$item['id'] = (string) ( $item['id'] ?? md5( wp_json_encode( $item ) ) );
				$queue[]    = $item;
			}
		}

		return $queue;
	}

	/** Signups that LorePort couldn't take and are waiting for another try (for the settings notice). */
	public static function waiting(): int {
		return count( array_filter( self::queue(), fn( $item ) => (int) $item['attempts'] > 0 ) );
	}

	/**
	 * Adds a signup to the queue. When it's full, the new one is turned away,
	 * so a flood of junk can't push out readers who signed up earlier.
	 *
	 * @param array $signup   Cleaned signup.
	 * @param int   $attempts Tries so far (0: not tried yet, send straight away).
	 */
	private static function enqueue( array $signup, int $attempts ): bool {
		$queue = self::queue();
		if ( count( $queue ) >= self::QUEUE_LIMIT ) {
			self::log( 'The signup queue is full: a signup was turned away.' );

			return false;
		}
		$queue[] = array(
			'id'       => wp_generate_uuid4(),
			'signup'   => $signup,
			'attempts' => $attempts,
			'first_at' => time(),
			'next_at'  => 0 === $attempts ? time() : time() + 5 * MINUTE_IN_SECONDS,
		);
		update_option( self::QUEUE_OPTION, $queue, false );

		return true;
	}

	/**
	 * WP-Cron: sends waiting signups whose time has come, at most BATCH a
	 * run, with growing waits between tries. Stops at the first sign that
	 * LorePort can't be reached. The queue is read again before saving, so
	 * signups added meanwhile aren't lost.
	 */
	public static function retry(): void {
		$due = array_filter( self::queue(), fn( $item ) => (int) $item['next_at'] <= time() );
		if ( ! $due ) {
			return;
		}
		$done    = array();
		$changed = array();
		foreach ( array_slice( $due, 0, self::BATCH ) as $item ) {
			$result = self::submit( (array) $item['signup'], false );
			if ( 'retry' !== $result ) {
				$done[ $item['id'] ] = true; // Sent, or refused for good.
				continue;
			}
			$item['attempts']         = (int) $item['attempts'] + 1;
			$item['next_at']          = time() + min( DAY_IN_SECONDS, 5 * MINUTE_IN_SECONDS * ( 2 ** min( 10, $item['attempts'] ) ) );
			$changed[ $item['id'] ] = $item;
			if ( in_array( self::$last_http, array( 0, 429 ), true ) ) {
				break; // LorePort can't be reached, or asks us to slow down: the rest wait for the next run.
			}
		}

		$queue = array();
		foreach ( self::queue() as $item ) {
			if ( ! isset( $done[ $item['id'] ] ) ) {
				$queue[] = $changed[ $item['id'] ] ?? $item;
			}
		}
		update_option( self::QUEUE_OPTION, $queue, false );
		if ( count( $due ) > self::BATCH && ! in_array( self::$last_http, array( 0, 429 ), true ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::SEND_HOOK ); // more to send
		}
	}

	/**
	 * Removes a reader's waiting signups (the privacy eraser).
	 *
	 * @param string $email The reader's address.
	 * @return int How many were removed.
	 */
	public static function forget( string $email ): int {
		$queue = self::queue();
		$keep  = array_values( array_filter( $queue, fn( $item ) => strtolower( (string) ( $item['signup']['email'] ?? '' ) ) !== strtolower( $email ) ) );
		if ( count( $keep ) !== count( $queue ) ) {
			update_option( self::QUEUE_OPTION, $keep, false );
		}

		return count( $queue ) - count( $keep );
	}

	/** The reader's IP address, as recorded with their consent. Behind a proxy, use the loreport_reader_ip filter. */
	public static function reader_ip(): ?string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = (string) apply_filters( 'loreport_reader_ip', $ip );

		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : null;
	}

	public static function reader_user_agent(): ?string {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : null;
	}

	/**
	 * Form tokens carry the list, when the form was shown and the form's tags,
	 * signed so the list and tags can't be changed (a tag can start an
	 * automation) and bots that post instantly can be spotted.
	 * No nonce: nonces go stale on cached pages.
	 *
	 * @param string       $list_id The list.
	 * @param string|array $tags    Tags for new readers.
	 */
	public static function token( string $list_id, $tags = array() ): string {
		$tags    = self::clean_tags( $tags );
		$payload = $list_id . '|' . time() . ( $tags ? '|' . implode( ',', $tags ) : '' );

		return rtrim( strtr( base64_encode( $payload ), '+/', '-_' ), '=' ) . '.' . substr( wp_hash( 'loreport-form|' . $payload ), 0, 20 );
	}

	/** @return array{list_id: string, shown_at: int, tags: list<string>}|null */
	public static function read_token( string $token ): ?array {
		$parts = explode( '.', $token, 2 );
		if ( 2 !== count( $parts ) ) {
			return null;
		}
		$payload = (string) base64_decode( strtr( $parts[0], '-_', '+/' ), true );
		if ( ! hash_equals( substr( wp_hash( 'loreport-form|' . $payload ), 0, 20 ), $parts[1] ) ) {
			return null;
		}
		$fields = explode( '|', $payload );

		if ( ! in_array( count( $fields ), array( 2, 3 ), true ) || time() - (int) $fields[1] > self::TOKEN_DAYS * DAY_IN_SECONDS ) {
			return null; // An old form: the reader is asked to reload the page.
		}

		return array(
			'list_id'  => $fields[0],
			'shown_at' => (int) $fields[1],
			'tags'     => self::clean_tags( $fields[2] ?? '' ),
		);
	}

	/** admin-post.php?action=loreport_signup: a signup form was sent. */
	public static function handle_form(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- public form; see token().
		$form_id = isset( $_POST['loreport_form'] ) ? sanitize_key( wp_unslash( $_POST['loreport_form'] ) ) : '';
		$token   = isset( $_POST['loreport_token'] ) ? self::read_token( sanitize_text_field( wp_unslash( $_POST['loreport_token'] ) ) ) : null;
		$email   = isset( $_POST['loreport_email'] ) ? sanitize_email( wp_unslash( $_POST['loreport_email'] ) ) : '';
		$name    = isset( $_POST['loreport_name'] ) ? sanitize_text_field( wp_unslash( $_POST['loreport_name'] ) ) : '';
		$trap    = isset( $_POST['loreport_website'] ) ? sanitize_text_field( wp_unslash( $_POST['loreport_website'] ) ) : '';
		$page    = isset( $_POST['loreport_page'] ) ? absint( $_POST['loreport_page'] ) : 0;
		$popup   = isset( $_POST['loreport_where'] ) && 'popup' === $_POST['loreport_where'];
		// phpcs:enable

		if ( null === $token ) {
			$status = 'expired';
		} elseif ( '' !== $trap || time() - $token['shown_at'] < 2 ) {
			$status = 'subscribed'; // A bot: pretend it worked, send nothing.
		} elseif ( ! is_email( $email ) ) {
			$status = 'invalid';
		} elseif ( empty( $_POST['loreport_consent'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public form; see token().
			$status = 'consent';
		} elseif ( self::too_many() ) {
			$status = 'limited';
		} elseif ( '' !== self::sent_recently( $email, $token['list_id'] ) ) {
			// The same address again: LorePort has it already, so don't send (or email) twice; same answer as before.
			$status = self::sent_recently( $email, $token['list_id'] );
		} else {
			$list   = LorePort_Client::find_list( $token['list_id'] );
			$status = self::submit(
				array(
					'email'        => $email,
					'name'         => '' !== $name ? $name : null,
					'list_id'      => $token['list_id'],
					'ip'           => self::reader_ip(),
					'user_agent'   => self::reader_user_agent(),
					// LorePort's automations can start "only through the website's popup" or "its other forms".
					'source'       => $popup ? 'wordpress:popup' : 'wordpress:form' . ( $page ? ':' . $page : '' ),
					'consent_text' => self::consent_text( $list ),
					'tags'         => $token['tags'],
				)
			);
			if ( in_array( $status, array( 'pending', 'subscribed', 'already', 'queued' ), true ) ) {
				self::remember_sent( $email, $token['list_id'], $status );
			}
		}

		if ( wp_doing_ajax() || ( isset( $_SERVER['HTTP_ACCEPT'] ) && str_contains( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ), 'application/json' ) ) ) {
			wp_send_json(
				array(
					'status'  => $status,
					'message' => self::message( $status ),
				),
				in_array( $status, array( 'invalid', 'consent', 'refused', 'error', 'limited', 'expired' ), true ) ? 400 : 200
			);
		}

		$back = wp_get_referer();
		$back = $back ? $back : home_url( '/' );
		wp_safe_redirect( add_query_arg( array( 'loreport_status' => $status, 'loreport_form' => $form_id ), remove_query_arg( array( 'loreport_status', 'loreport_form' ), $back ) ) . ( '' !== $form_id ? '#' . $form_id : '' ) );
		exit;
	}

	/**
	 * What the reader ticks to agree: the list's consent statement in LorePort,
	 * or a plain one if the list has none.
	 *
	 * @param array|null $list The list, from LorePort_Client::find_list().
	 */
	public static function consent_text( ?array $list ): string {
		$text = trim( (string) ( $list['consent_text'] ?? '' ) );

		return '' !== $text ? $text : sprintf(
			/* translators: %s: site name */
			__( 'Yes, email me news and updates from %s. I can unsubscribe at any time.', 'loreport' ),
			get_bloginfo( 'name' )
		);
	}

	/**
	 * Limits: at most 5 signups per IP address in ten minutes, and at most 100
	 * an hour for the whole site, so a bot with many addresses can't make
	 * LorePort email strangers in the author's name. Both are filterable.
	 */
	private static function too_many(): bool {
		return self::over( 'loreport_rate_' . md5( (string) self::reader_ip() ), (int) apply_filters( 'loreport_signups_per_ip', 5 ), 10 * MINUTE_IN_SECONDS )
			|| self::over( 'loreport_rate_site', (int) apply_filters( 'loreport_signups_per_hour', 100 ), HOUR_IN_SECONDS );
	}

	/**
	 * Counts one more in a fixed window; true if the limit is already reached.
	 *
	 * @param string $key    Transient name.
	 * @param int    $limit  Most allowed.
	 * @param int    $window Seconds.
	 */
	private static function over( string $key, int $limit, int $window ): bool {
		$count = get_transient( $key );
		$count = is_array( $count ) ? $count : array(
			'n'     => 0,
			'until' => time() + $window,
		);
		if ( $count['n'] >= $limit ) {
			return true;
		}
		++$count['n'];
		set_transient( $key, $count, max( 1, $count['until'] - time() ) );

		return false;
	}

	/**
	 * What this address got when it joined this list from this site in the last
	 * ten minutes, or ''.
	 *
	 * @param string $email   Address.
	 * @param string $list_id List.
	 */
	private static function sent_recently( string $email, string $list_id ): string {
		return (string) get_transient( 'loreport_sent_' . md5( strtolower( $email ) . '|' . $list_id ) );
	}

	/**
	 * Remembers a sent signup for sent_recently().
	 *
	 * @param string $email   Address.
	 * @param string $list_id List.
	 * @param string $status  What LorePort answered.
	 */
	private static function remember_sent( string $email, string $list_id, string $status ): void {
		set_transient( 'loreport_sent_' . md5( strtolower( $email ) . '|' . $list_id ), $status, 10 * MINUTE_IN_SECONDS );
	}

	/** What to tell the reader. */
	public static function message( string $status ): string {
		$messages = array(
			'pending'    => __( 'Almost done: check your inbox and click the link to confirm.', 'loreport' ),
			'subscribed' => __( 'You\'re subscribed. Thank you!', 'loreport' ),
			'already'    => __( 'You\'re already subscribed. Thank you!', 'loreport' ),
			'queued'     => __( 'Thank you! Your signup is on its way. If you need to confirm it, the email may take a little while.', 'loreport' ),
			'refused'    => __( 'Sorry, that address can\'t be signed up. Please get in touch if you think that\'s a mistake.', 'loreport' ),
			'invalid'    => __( 'Please enter a valid email address.', 'loreport' ),
			'consent'    => __( 'Please tick the box to agree to the emails.', 'loreport' ),
			'limited'    => __( 'Please wait a few minutes and try again.', 'loreport' ),
			'expired'    => __( 'This form is out of date. Please reload the page and try again.', 'loreport' ),
			'error'      => __( 'Sorry, something went wrong. Please try again later.', 'loreport' ),
		);

		return (string) apply_filters( 'loreport_signup_message', $messages[ $status ] ?? $messages['error'], $status );
	}

	/** For the block editor: the account's lists, without exposing the key. */
	public static function rest_routes(): void {
		register_rest_route(
			'loreport/v1',
			'/lists',
			array(
				'methods'             => 'GET',
				'permission_callback' => fn() => current_user_can( 'edit_posts' ),
				'callback'            => fn() => rest_ensure_response(
					array_map(
						fn( $list ) => array(
							'id'   => (string) ( $list['id'] ?? '' ),
							'name' => (string) ( $list['name'] ?? '' ),
						),
						LorePort_Client::lists()
					)
				),
			)
		);
	}

	public static function admin_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! current_user_can( 'manage_options' ) || ( $screen && str_ends_with( (string) $screen->id, '_page_loreport' ) ) ) {
			return;
		}
		if ( '' === LorePort_Settings::api_key() ) {
			echo '<div class="notice notice-info"><p>' . wp_kses_post(
				sprintf(
					/* translators: %s: link to the settings page */
					__( 'LorePort is almost ready: <a href="%s">add your API key</a>.', 'loreport' ),
					esc_url( LorePort_Settings::url( 'connection' ) )
				)
			) . '</p></div>';
		}
	}

	private static function log( string $message ): void {
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( '[LorePort] ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}
