<?php
/**
 * Opens, clicks, unsubscribes and orders.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Stores and counts events, and signs tracking links.
 */
final class Events {

	/**
	 * Store an event.
	 *
	 * @param string $type          Event type.
	 * @param int    $campaign_id   Campaign id or 0.
	 * @param int    $subscriber_id Subscriber id or 0.
	 * @param array  $extra         Optional url, order_id, amount.
	 */
	public static function add( string $type, int $campaign_id, int $subscriber_id, array $extra = array() ): void {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'events' ),
			array(
				'type'          => $type,
				'campaign_id'   => $campaign_id,
				'subscriber_id' => $subscriber_id,
				'order_id'      => (int) ( $extra['order_id'] ?? 0 ),
				'amount'        => (float) ( $extra['amount'] ?? 0 ),
				'url'           => (string) ( $extra['url'] ?? '' ),
				'created_at'    => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Signature that stops tracking links from being changed to point elsewhere.
	 *
	 * @param int    $campaign_id   Campaign id.
	 * @param int    $subscriber_id Subscriber id.
	 * @param string $url           Target address, empty for opens.
	 */
	public static function sign( int $campaign_id, int $subscriber_id, string $url = '' ): string {
		return substr( hash_hmac( 'sha256', "$campaign_id|$subscriber_id|$url", Settings::secret() ), 0, 32 );
	}

	/**
	 * Address of the open-tracking image.
	 *
	 * @param int $campaign_id   Campaign id.
	 * @param int $subscriber_id Subscriber id.
	 */
	public static function open_url( int $campaign_id, int $subscriber_id ): string {
		return Frontend\Pages::url(
			'open',
			array(
				'c' => $campaign_id,
				's' => $subscriber_id,
				'k' => self::sign( $campaign_id, $subscriber_id ),
			)
		);
	}

	/**
	 * Address that records a click and then goes to the target.
	 *
	 * @param int    $campaign_id   Campaign id.
	 * @param int    $subscriber_id Subscriber id.
	 * @param string $url           Target address.
	 */
	public static function click_url( int $campaign_id, int $subscriber_id, string $url ): string {
		return Frontend\Pages::url(
			'click',
			array(
				'c' => $campaign_id,
				's' => $subscriber_id,
				'u' => rtrim( strtr( base64_encode( $url ), '+/', '-_' ), '=' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- URL encoding, not obfuscation.
				'k' => self::sign( $campaign_id, $subscriber_id, $url ),
			)
		);
	}
}
