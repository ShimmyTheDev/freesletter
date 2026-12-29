<?php
/**
 * Links orders to campaigns and signup coupons.
 *
 * @package Freesletter
 */

namespace Freesletter\Woo;

use Freesletter\Events;
use Freesletter\Schema;
use Freesletter\Settings;
use Freesletter\Subscribers;

defined( 'ABSPATH' ) || exit;

/**
 * An order counts for the campaign whose link the buyer clicked last, within the chosen
 * number of days. It matches on the billing address, so no cookie is needed.
 */
final class Attribution {

	/**
	 * Register hooks.
	 */
	public static function register(): void {
		add_action( 'woocommerce_order_status_changed', array( self::class, 'sync' ) );
		add_action( 'woocommerce_order_refunded', array( self::class, 'sync' ) );
	}

	/**
	 * Record the current value of an order. Safe to run many times.
	 *
	 * @param int $order_id Order id.
	 */
	public static function sync( $order_id ): void {
		global $wpdb;
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$events = Schema::table( 'events' );
		$old    = $wpdb->get_results( $wpdb->prepare( 'SELECT type, campaign_id, subscriber_id FROM %i WHERE order_id = %d', $events, $order_id ), OBJECT_K );
		$wpdb->delete( $events, array( 'order_id' => $order_id ) );
		$value = (float) $order->get_total() - (float) $order->get_total_refunded();
		if ( ! $order->is_paid() || $value <= 0 ) {
			return;
		}
		$extra = array(
			'order_id' => $order_id,
			'amount'   => $value,
		);

		// Once linked, an order stays with its campaign, even after later clicks.
		$click = $old['order'] ?? self::last_click( $order );
		if ( $click ) {
			Events::add( 'order', (int) $click->campaign_id, (int) $click->subscriber_id, $extra );
		}
		foreach ( $order->get_coupon_codes() as $code ) {
			$owner = $wpdb->get_var( $wpdb->prepare( 'SELECT subscriber_id FROM %i WHERE code = %s', Schema::table( 'coupons' ), $code ) );
			if ( null !== $owner ) {
				Events::add( 'coupon', 0, (int) $owner, $extra );
				break;
			}
		}
	}

	/**
	 * Last campaign click of the buyer before the order.
	 *
	 * @param \WC_Order $order Order.
	 */
	private static function last_click( $order ): ?object {
		global $wpdb;
		$subscriber = Subscribers::find_by_email( (string) $order->get_billing_email() );
		$created    = $order->get_date_created();
		if ( ! $subscriber || ! $created ) {
			return null;
		}
		$time = $created->getTimestamp();
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT campaign_id, subscriber_id FROM %i WHERE subscriber_id = %d AND type = 'click' AND created_at BETWEEN %s AND %s ORDER BY id DESC LIMIT 1",
				Schema::table( 'events' ),
				$subscriber->id,
				gmdate( 'Y-m-d H:i:s', $time - (int) Settings::get( 'attribution_days' ) * DAY_IN_SECONDS ),
				gmdate( 'Y-m-d H:i:s', $time )
			)
		);
	}
}
