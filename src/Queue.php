<?php
/**
 * Sends campaigns in small batches.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Background sending with Action Scheduler.
 *
 * Every message is marked "sending" just before it goes out and "sent" right after. If the
 * server stops in between, the result is unknown, and the message is never tried again:
 * missing one email is better than sending it twice.
 */
final class Queue {

	public const GROUP = 'freesletter';

	private const MAX_SECONDS = 20;

	/**
	 * Register background work.
	 */
	public static function register(): void {
		add_action( 'freesletter_send', array( self::class, 'run' ) );
		add_action( 'freesletter_tick', array( self::class, 'tick' ) );
		add_action( 'freesletter_ask', array( self::class, 'ask_imported' ) );
		add_action( 'action_scheduler_init', array( self::class, 'ensure_schedule' ) );
	}

	/**
	 * Make sure the repeating jobs exist.
	 */
	public static function ensure_schedule(): void {
		if ( ! is_admin() || wp_doing_ajax() ) {
			return;
		}
		if ( ! as_has_scheduled_action( 'freesletter_tick', null, self::GROUP ) ) {
			as_schedule_recurring_action( time(), 5 * MINUTE_IN_SECONDS, 'freesletter_tick', array(), self::GROUP );
		}
		if ( ! as_has_scheduled_action( 'freesletter_daily', null, self::GROUP ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, 'freesletter_daily', array(), self::GROUP );
		}
	}

	/**
	 * Every five minutes: start campaigns that are due and restart sending if it stalled.
	 */
	public static function tick(): void {
		global $wpdb;
		$due = $wpdb->get_col(
			$wpdb->prepare( "SELECT id FROM %i WHERE status = 'scheduled' AND scheduled_at <= %s", Schema::table( 'campaigns' ), current_time( 'mysql', true ) )
		);
		foreach ( $due as $id ) {
			Campaigns::start( (int) $id );
		}
		if ( self::sending() ) {
			self::wake();
		}
	}

	/**
	 * Ids of campaigns being sent, oldest first.
	 */
	private static function sending(): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'sending' ORDER BY started_at, id", Schema::table( 'campaigns' ) ) ) );
	}

	/**
	 * Plan the next batch, unless one is already waiting.
	 *
	 * @param int $delay Seconds from now.
	 */
	public static function wake( int $delay = 0 ): void {
		if ( ! function_exists( 'as_schedule_single_action' ) || ! did_action( 'action_scheduler_init' ) ) {
			return;
		}
		$waiting = as_get_scheduled_actions(
			array(
				'hook'         => 'freesletter_send',
				'group'        => self::GROUP,
				'status'       => \ActionScheduler_Store::STATUS_PENDING,
				'date'         => gmdate( 'Y-m-d H:i:s', time() + $delay ),
				'date_compare' => '<=',
				'per_page'     => 1,
			),
			'ids'
		);
		if ( ! $waiting ) {
			as_schedule_single_action( time() + $delay, 'freesletter_send', array(), self::GROUP );
		}
	}

	/**
	 * Send one batch.
	 *
	 * @return int Messages sent.
	 */
	public static function run(): int {
		global $wpdb;
		$lock = substr( 'freesletter_' . md5( DB_NAME . $wpdb->prefix ), 0, 60 );
		// Only one batch at a time. The database frees the lock by itself if PHP dies.
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			self::wake( 30 );
			return 0;
		}
		$sent = 0;
		try {
			self::close_interrupted();
			$room  = self::room_this_hour();
			$todo  = min( (int) Settings::get( 'batch_size' ), $room );
			$until = time() + self::MAX_SECONDS;
			foreach ( self::sending() as $id ) {
				$sent += self::send_some( Campaigns::find( $id ), $todo - $sent, $until );
				self::finish_if_done( $id );
				if ( $sent >= $todo || time() >= $until ) {
					break;
				}
			}
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
		self::plan_next( $room - $sent );
		return $sent;
	}

	/**
	 * Ask imported people to confirm, a batch at a time.
	 */
	public static function ask_imported(): void {
		global $wpdb;
		if ( ! doing_action( 'freesletter_ask' ) ) {
			if ( ! as_has_scheduled_action( 'freesletter_ask', null, self::GROUP ) ) {
				as_schedule_single_action( time(), 'freesletter_ask', array(), self::GROUP );
			}
			return;
		}
		$limit = (int) Settings::get( 'hourly_limit' );
		$size  = $limit ? min( (int) Settings::get( 'batch_size' ), max( 1, intdiv( $limit, 12 ) ) ) : (int) Settings::get( 'batch_size' );
		$ids   = $wpdb->get_col(
			$wpdb->prepare( "SELECT id FROM %i WHERE status = 'pending' AND source = 'import' AND confirm_sent_at IS NULL ORDER BY id LIMIT %d", Schema::table( 'subscribers' ), $size )
		);
		foreach ( $ids as $id ) {
			Subscribers::send_confirmation( (int) $id );
		}
		if ( count( $ids ) === $size ) {
			// Twelve batches an hour keep this within the hourly limit.
			as_schedule_single_action( time() + ( $limit ? 5 * MINUTE_IN_SECONDS : 0 ), 'freesletter_ask', array(), self::GROUP );
		}
	}

	/**
	 * How many messages may still go out in the current hour.
	 */
	public static function room_this_hour(): int {
		global $wpdb;
		$limit = (int) Settings::get( 'hourly_limit' );
		if ( ! $limit ) {
			return PHP_INT_MAX;
		}
		$used = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE sent_at > %s', Schema::table( 'queue' ), gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) );
		return max( 0, $limit - $used );
	}

	/**
	 * Close messages left open by a batch that died.
	 */
	private static function close_interrupted(): void {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET status = 'unknown', error = %s WHERE status = 'sending' AND claimed_at < %s",
				Schema::table( 'queue' ),
				__( 'Sending was interrupted. Not repeated, to avoid a double email.', 'freesletter' ),
				gmdate( 'Y-m-d H:i:s', time() - 5 * MINUTE_IN_SECONDS )
			)
		);
	}

	/**
	 * Send up to a number of messages of one campaign.
	 *
	 * @param object $campaign Campaign.
	 * @param int    $count    Most messages to send.
	 * @param int    $until    Time to stop.
	 */
	private static function send_some( object $campaign, int $count, int $until ): int {
		global $wpdb;
		$table = Schema::table( 'queue' );
		$sent  = 0;
		if ( $count < 1 ) {
			return 0;
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, subscriber_id, attempts FROM %i WHERE campaign_id = %d AND status = 'pending' AND (next_attempt_at IS NULL OR next_attempt_at <= %s) ORDER BY id LIMIT %d",
				$table,
				$campaign->id,
				current_time( 'mysql', true ),
				$count
			)
		);
		if ( ! $rows ) {
			return 0;
		}
		$html = Campaigns::build( $campaign );
		foreach ( $rows as $row ) {
			// Read the state each time, so that Pause works at once.
			$status = $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE id = %d', Schema::table( 'campaigns' ), $campaign->id ) );
			if ( 'sending' !== $status || time() >= $until ) {
				break;
			}
			$claimed = $wpdb->query(
				$wpdb->prepare( "UPDATE %i SET status = 'sending', attempts = attempts + 1, claimed_at = %s WHERE id = %d AND status = 'pending'", $table, current_time( 'mysql', true ), $row->id )
			);
			if ( ! $claimed ) {
				continue;
			}
			$subscriber = Subscribers::find( (int) $row->subscriber_id );
			if ( ! $subscriber || 'confirmed' !== $subscriber->status ) {
				$wpdb->update( $table, array( 'status' => 'skipped' ), array( 'id' => $row->id ) );
				continue;
			}
			$sent += self::send_one( $campaign, $subscriber, $row, $html ) ? 1 : 0;
		}
		return $sent;
	}

	/**
	 * Send one claimed message and store the result.
	 *
	 * @param object $campaign   Campaign.
	 * @param object $subscriber Subscriber.
	 * @param object $row        Queue row as it was before the claim.
	 * @param string $html       Shared HTML.
	 */
	private static function send_one( object $campaign, object $subscriber, object $row, string $html ): bool {
		global $wpdb;
		$table  = Schema::table( 'queue' );
		$coupon = Campaigns::coupon_for( $campaign, (int) $subscriber->id );
		$link   = Frontend\Pages::url(
			'unsubscribe',
			array(
				't' => $subscriber->token,
				'c' => $campaign->id,
			)
		);
		try {
			$ok = Mailer::send(
				$subscriber->email,
				Renderer::subject( $campaign->subject, $subscriber, $coupon ),
				Renderer::personalize( $html, $subscriber, (int) $campaign->id, $coupon ),
				array(
					'List-Unsubscribe: <' . $link . '>',
					'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
					'Precedence: bulk',
				)
			);
		} catch ( \Throwable $e ) {
			// Another plugin broke off the send. It may have gone out, so do not repeat it.
			$wpdb->update(
				$table,
				array(
					'status' => 'unknown',
					'error'  => mb_substr( $e->getMessage(), 0, 255 ),
				),
				array( 'id' => $row->id )
			);
			self::count_failure( $campaign, $e->getMessage() );
			return false;
		}

		if ( $ok ) {
			$wpdb->update(
				$table,
				array(
					'status'  => 'sent',
					'sent_at' => current_time( 'mysql', true ),
					'error'   => '',
				),
				array( 'id' => $row->id )
			);
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET fail_streak = 0 WHERE id = %d AND fail_streak > 0', Schema::table( 'campaigns' ), $campaign->id ) );
			return true;
		}

		$attempts = (int) $row->attempts + 1;
		$again    = $attempts < (int) Settings::get( 'max_attempts' );
		$wpdb->update(
			$table,
			array(
				'status'          => $again ? 'pending' : 'failed',
				'next_attempt_at' => gmdate( 'Y-m-d H:i:s', time() + 5 * MINUTE_IN_SECONDS * $attempts * $attempts ),
				'error'           => mb_substr( Mailer::$last_error, 0, 255 ),
			),
			array( 'id' => $row->id )
		);
		self::count_failure( $campaign, Mailer::$last_error );
		return false;
	}

	/**
	 * Count failures in a row and pause the campaign when there are too many.
	 *
	 * @param object $campaign Campaign.
	 * @param string $error    Error text.
	 */
	private static function count_failure( object $campaign, string $error ): void {
		global $wpdb;
		$table = Schema::table( 'campaigns' );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET fail_streak = fail_streak + 1 WHERE id = %d', $table, $campaign->id ) );
		$streak = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT fail_streak FROM %i WHERE id = %d', $table, $campaign->id ) );
		if ( $streak < (int) Settings::get( 'pause_after_failures' ) ) {
			return;
		}
		/* translators: 1: number of failures, 2: error message */
		$note = sprintf( __( 'Paused after %1$d failures in a row. Last error: %2$s', 'freesletter' ), $streak, $error );
		if ( ! Campaigns::move( (int) $campaign->id, array( 'sending' ), 'paused', array( 'status_note' => mb_substr( $note, 0, 255 ) ) ) ) {
			return;
		}
		/* translators: %s: campaign name */
		$title = sprintf( __( 'Campaign "%s" was paused', 'freesletter' ), $campaign->name );
		// Mail may be what is broken, so show a notice in the dashboard as well.
		update_option( 'freesletter_alert', $title . '. ' . $note, false );
		wp_mail( Settings::get( 'alert_email' ), $title, $note . "\n\n" . admin_url( 'admin.php?page=freesletter-campaigns' ) );
	}

	/**
	 * Mark a campaign as sent when nothing is left.
	 *
	 * @param int $id Campaign id.
	 */
	private static function finish_if_done( int $id ): void {
		global $wpdb;
		$left = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i WHERE campaign_id = %d AND status IN ('pending', 'sending') LIMIT 1", Schema::table( 'queue' ), $id ) );
		if ( ! $left ) {
			Campaigns::move( $id, array( 'sending' ), 'sent', array( 'finished_at' => current_time( 'mysql', true ) ) );
		}
	}

	/**
	 * Plan the next batch for when there is something to send and room to send it.
	 *
	 * @param int $room Messages still allowed this hour.
	 */
	private static function plan_next( int $room ): void {
		global $wpdb;
		$ids = self::sending();
		if ( ! $ids ) {
			return;
		}
		if ( $room < 1 ) {
			$oldest = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(sent_at) FROM %i WHERE sent_at > %s', Schema::table( 'queue' ), gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) );
			self::wake( $oldest ? max( 60, strtotime( $oldest . ' UTC' ) + HOUR_IN_SECONDS - time() ) : 60 );
			return;
		}
		$ready = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM %i q JOIN %i c ON c.id = q.campaign_id AND c.status = 'sending' WHERE q.status = 'pending' AND (q.next_attempt_at IS NULL OR q.next_attempt_at <= %s) LIMIT 1",
				Schema::table( 'queue' ),
				Schema::table( 'campaigns' ),
				current_time( 'mysql', true )
			)
		);
		if ( $ready ) {
			self::wake();
		}
		// Otherwise only retries are left; the five-minute check picks them up.
	}
}
