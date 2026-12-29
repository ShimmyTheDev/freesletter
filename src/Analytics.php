<?php
/**
 * Numbers for the reports.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only statistics.
 */
final class Analytics {

	/**
	 * Results of several campaigns, keyed by campaign id.
	 *
	 * @param int[] $ids Campaign ids.
	 */
	public static function campaigns( array $ids ): array {
		global $wpdb;
		$out = array();
		foreach ( $ids as $id ) {
			$out[ (int) $id ] = array_fill_keys( array( 'total', 'pending', 'sent', 'failed', 'skipped', 'opens', 'clicks', 'unsubscribes', 'orders' ), 0 ) + array( 'revenue' => 0.0 );
		}
		if ( ! $out ) {
			return $out;
		}
		$marks = implode( ',', array_fill( 0, count( $out ), '%d' ) );
		// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- $marks holds only placeholders.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT campaign_id, status, COUNT(*) AS n FROM %i WHERE campaign_id IN ($marks) GROUP BY campaign_id, status", array_merge( array( Schema::table( 'queue' ) ), array_keys( $out ) ) )
		);
		foreach ( $rows as $row ) {
			$key                                = array(
				'sending' => 'pending',
				'unknown' => 'failed',
			)[ $row->status ] ?? $row->status;
			$out[ $row->campaign_id ][ $key ]  += (int) $row->n;
			$out[ $row->campaign_id ]['total'] += (int) $row->n;
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT campaign_id, type, COUNT(DISTINCT subscriber_id) AS people, COUNT(*) AS n, SUM(amount) AS amount FROM %i WHERE campaign_id IN ($marks) GROUP BY campaign_id, type",
				array_merge( array( Schema::table( 'events' ) ), array_keys( $out ) )
			)
		);
		// phpcs:enable
		foreach ( $rows as $row ) {
			$campaign = &$out[ $row->campaign_id ];
			switch ( $row->type ) {
				case 'open':
					$campaign['opens'] = (int) $row->people;
					break;
				case 'click':
					$campaign['clicks'] = (int) $row->people;
					break;
				case 'unsubscribe':
					$campaign['unsubscribes'] = (int) $row->n;
					break;
				case 'order':
					$campaign['orders']  = (int) $row->n;
					$campaign['revenue'] = (float) $row->amount;
					break;
			}
			unset( $campaign );
		}
		return $out;
	}

	/**
	 * Most clicked links of a campaign.
	 *
	 * @param int $id Campaign id.
	 */
	public static function links( int $id ): array {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT url, COUNT(*) AS clicks, COUNT(DISTINCT subscriber_id) AS people FROM %i WHERE campaign_id = %d AND type = 'click' GROUP BY url ORDER BY people DESC, clicks DESC LIMIT 20",
				Schema::table( 'events' ),
				$id
			)
		);
	}

	/**
	 * Failed messages of a campaign.
	 *
	 * @param int $id Campaign id.
	 */
	public static function failures( int $id ): array {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.email, q.error, q.status FROM %i q LEFT JOIN %i s ON s.id = q.subscriber_id WHERE q.campaign_id = %d AND q.status IN ('failed', 'unknown') ORDER BY q.id LIMIT 100",
				Schema::table( 'queue' ),
				Schema::table( 'subscribers' ),
				$id
			)
		);
	}

	/**
	 * New and lost subscribers per day.
	 *
	 * @param int $days Number of days.
	 * @return array<string, array{joined: int, left: int}>
	 */
	public static function growth( int $days ): array {
		global $wpdb;
		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$out[ wp_date( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = array(
				'joined' => 0,
				'left'   => 0,
			);
		}
		$since = gmdate( 'Y-m-d H:i:s', time() - ( $days + 1 ) * DAY_IN_SECONDS );
		foreach ( array(
			'joined' => 'confirmed_at',
			'left'   => 'unsubscribed_at',
		) as $key => $column ) {
			foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT %i FROM %i WHERE %i > %s', $column, Schema::table( 'subscribers' ), $column, $since ) ) as $time ) {
				$day = get_date_from_gmt( $time, 'Y-m-d' );
				if ( isset( $out[ $day ] ) ) {
					++$out[ $day ][ $key ];
				}
			}
		}
		return $out;
	}

	/**
	 * Signup coupons: issued, used, order value.
	 */
	public static function coupons(): array {
		global $wpdb;
		$used = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(amount), 0) AS amount FROM %i WHERE type = 'coupon'", Schema::table( 'events' ) ) );
		return array(
			'issued'  => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE code <> ''", Schema::table( 'coupons' ) ) ),
			'used'    => (int) $used->n,
			'revenue' => (float) $used->amount,
		);
	}
}
