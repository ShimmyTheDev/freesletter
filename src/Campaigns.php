<?php
/**
 * Campaigns.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Stores campaigns and moves them through their states.
 */
final class Campaigns {

	/**
	 * State labels for display.
	 */
	public static function status_labels(): array {
		return array(
			'draft'     => __( 'Draft', 'freesletter' ),
			'scheduled' => __( 'Scheduled', 'freesletter' ),
			'sending'   => __( 'Sending', 'freesletter' ),
			'paused'    => __( 'Paused', 'freesletter' ),
			'sent'      => __( 'Sent', 'freesletter' ),
			'cancelled' => __( 'Cancelled', 'freesletter' ),
		);
	}

	/**
	 * Find one. The audience is decoded.
	 *
	 * @param int $id Campaign id.
	 */
	public static function find( int $id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'campaigns' ), $id ) );
		if ( $row ) {
			$row->audience = (array) json_decode( $row->audience, true );
		}
		return $row;
	}

	/**
	 * All campaigns, newest first.
	 */
	public static function all(): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC', Schema::table( 'campaigns' ) ) );
	}

	/**
	 * Create or change a draft.
	 *
	 * @param int   $id   0 to create.
	 * @param array $data Unslashed values.
	 * @return int Campaign id, 0 when it can no longer be edited.
	 */
	public static function save( int $id, array $data ): int {
		global $wpdb;
		$templates = Renderer::templates();
		$template  = isset( $templates[ $data['template'] ?? '' ] ) ? $data['template'] : 'announcement';
		$content   = (string) ( $data['content'] ?? '' );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			$content = wp_kses_post( $content );
		}
		$row = array(
			'name'        => mb_substr( trim( (string) ( $data['name'] ?? '' ) ), 0, 190 ),
			'subject'     => mb_substr( trim( (string) ( $data['subject'] ?? '' ) ), 0, 255 ),
			'preheader'   => mb_substr( trim( (string) ( $data['preheader'] ?? '' ) ), 0, 255 ),
			'template'    => $template,
			'content'     => $content,
			'coupon_code' => mb_substr( trim( (string) ( $data['coupon_code'] ?? '' ) ), 0, 100 ),
			'audience'    => wp_json_encode( Segments::sanitize( (array) ( $data['audience'] ?? array() ) ) ),
		);
		if ( '' === $row['name'] ) {
			$row['name'] = '' === $row['subject'] ? __( 'Untitled campaign', 'freesletter' ) : mb_substr( $row['subject'], 0, 190 );
		}
		if ( $id ) {
			$old = self::find( $id );
			if ( ! $old || 'draft' !== $old->status ) {
				return 0;
			}
			$wpdb->update( Schema::table( 'campaigns' ), $row, array( 'id' => $id ) );
			return $id;
		}
		$wpdb->insert( Schema::table( 'campaigns' ), $row + array( 'created_at' => current_time( 'mysql', true ) ) );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Copy a campaign into a new draft.
	 *
	 * @param int $id Campaign id.
	 */
	public static function duplicate( int $id ): int {
		global $wpdb;
		$old = self::find( $id );
		if ( ! $old ) {
			return 0;
		}
		$wpdb->insert(
			Schema::table( 'campaigns' ),
			array(
				/* translators: %s: campaign name */
				'name'        => mb_substr( sprintf( __( '%s (copy)', 'freesletter' ), $old->name ), 0, 190 ),
				'subject'     => $old->subject,
				'preheader'   => $old->preheader,
				'template'    => $old->template,
				'content'     => $old->content,
				'coupon_code' => $old->coupon_code,
				'audience'    => wp_json_encode( $old->audience ),
				'created_at'  => current_time( 'mysql', true ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete a campaign with its queue and events.
	 *
	 * @param int $id Campaign id.
	 */
	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'campaigns' ), array( 'id' => $id ) );
		$wpdb->delete( Schema::table( 'queue' ), array( 'campaign_id' => $id ) );
		$wpdb->delete( Schema::table( 'events' ), array( 'campaign_id' => $id ) );
	}

	/**
	 * Change the state, but only from an expected one.
	 *
	 * @param int    $id   Campaign id.
	 * @param array  $from Allowed current states.
	 * @param string $to   New state.
	 * @param array  $data Other columns to set.
	 * @return bool Whether this call made the change.
	 */
	public static function move( int $id, array $from, string $to, array $data = array() ): bool {
		global $wpdb;
		foreach ( $from as $status ) {
			if ( $wpdb->update(
				Schema::table( 'campaigns' ),
				array( 'status' => $to ) + $data,
				array(
					'id'     => $id,
					'status' => $status,
				)
			) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Send later.
	 *
	 * @param int    $id    Campaign id.
	 * @param string $local Date and time in the site's time zone.
	 */
	public static function schedule( int $id, string $local ): bool {
		$gmt = get_gmt_from_date( str_replace( 'T', ' ', $local ) );
		return $gmt > '2000' && self::move( $id, array( 'draft' ), 'scheduled', array( 'scheduled_at' => $gmt ) );
	}

	/**
	 * Fill the queue and start sending. Both happen together or not at all.
	 *
	 * @param int $id Campaign id.
	 */
	public static function start( int $id ): bool {
		global $wpdb;
		$campaign = self::find( $id );
		if ( ! $campaign ) {
			return false;
		}
		$wpdb->query( 'START TRANSACTION' );
		$started = self::move(
			$id,
			array( 'draft', 'scheduled' ),
			'sending',
			array(
				'started_at'  => current_time( 'mysql', true ),
				'status_note' => '',
				'fail_streak' => 0,
			)
		);
		if ( $started ) {
			// phpcs:ignore WordPress.DB.PreparedSQL -- Prepared in Segments::sql().
			$filled  = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (campaign_id, subscriber_id) SELECT %d, matching.id FROM ', Schema::table( 'queue' ), $id ) . '(' . Segments::sql( $campaign->audience ) . ') matching' );
			$started = false !== $filled;
		}
		if ( $started ) {
			$wpdb->query( 'COMMIT' );
		} else {
			$wpdb->query( 'ROLLBACK' );
		}
		if ( $started ) {
			Queue::wake();
		}
		return $started;
	}

	/**
	 * Resume after a pause.
	 *
	 * @param int $id Campaign id.
	 */
	public static function resume( int $id ): bool {
		$done = self::move(
			$id,
			array( 'paused' ),
			'sending',
			array(
				'fail_streak' => 0,
				'status_note' => '',
			)
		);
		if ( $done ) {
			delete_option( 'freesletter_alert' );
			Queue::wake();
		}
		return $done;
	}

	/**
	 * Try failed messages again. Messages whose result is unknown are left alone.
	 *
	 * @param int $id Campaign id.
	 */
	public static function retry_failed( int $id ): bool {
		global $wpdb;
		$rows = $wpdb->query(
			$wpdb->prepare( "UPDATE %i SET status = 'pending', attempts = 0, next_attempt_at = NULL WHERE campaign_id = %d AND status = 'failed'", Schema::table( 'queue' ), $id )
		);
		if ( $rows && self::move( $id, array( 'sent' ), 'sending', array( 'finished_at' => null ) ) ) {
			Queue::wake();
		}
		return (bool) $rows;
	}

	/**
	 * Build the shared HTML of a campaign.
	 *
	 * @param object $campaign Campaign.
	 */
	public static function build( object $campaign ): string {
		$content = 'html' === $campaign->template ? $campaign->content : wpautop( $campaign->content );
		// The subject doubles as the headline. Personal tags in it are filled in later.
		return Renderer::build( $campaign->template, $content, $campaign->subject, $campaign->preheader );
	}

	/**
	 * Coupon code shown to one reader.
	 *
	 * @param object $campaign      Campaign.
	 * @param int    $subscriber_id Subscriber id.
	 */
	public static function coupon_for( object $campaign, int $subscriber_id ): string {
		return '' !== $campaign->coupon_code ? $campaign->coupon_code : Coupons::code_for( $subscriber_id );
	}

	/**
	 * Send a test to one address, without tracking.
	 *
	 * @param object $campaign Campaign.
	 * @param string $email    Address.
	 */
	public static function send_test( object $campaign, string $email ): bool {
		$reader = self::sample_reader( $email );
		$coupon = $campaign->coupon_code ? $campaign->coupon_code : 'TEST-COUPON';
		$html   = Renderer::personalize( self::build( $campaign ), $reader, 0, $coupon );
		/* translators: %s: email subject */
		return Mailer::send( $email, sprintf( __( '[Test] %s', 'freesletter' ), Renderer::subject( $campaign->subject, $reader, $coupon ) ), $html );
	}

	/**
	 * Made-up reader for previews and tests.
	 *
	 * @param string $email Address.
	 */
	public static function sample_reader( string $email ): object {
		$user = wp_get_current_user();
		return (object) array(
			'id'         => 0,
			'email'      => $email,
			'first_name' => $user->first_name ? $user->first_name : 'Anna',
			'last_name'  => $user->last_name ? $user->last_name : 'Example',
			'token'      => 'preview',
		);
	}
}
