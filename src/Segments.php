<?php
/**
 * Audience rules.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the audience of a campaign into a query.
 */
final class Segments {

	/**
	 * Clean audience input.
	 *
	 * @param array $input Raw values.
	 */
	public static function sanitize( array $input ): array {
		$date = static fn( $v ) => is_string( $v ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : '';
		$pick = static fn( $v, $allowed ) => in_array( $v, $allowed, true ) ? $v : '';
		return array(
			'lists'         => Lists::valid_ids( $input['lists'] ?? array() ),
			'signed_after'  => $date( $input['signed_after'] ?? '' ),
			'signed_before' => $date( $input['signed_before'] ?? '' ),
			'clicks'        => $pick( $input['clicks'] ?? '', array( 'clicked', 'not_clicked' ) ),
			'clicks_days'   => max( 0, (int) ( $input['clicks_days'] ?? 0 ) ),
			'orders'        => $pick( $input['orders'] ?? '', array( 'customers', 'non_customers', 'lapsed' ) ),
			'orders_days'   => max( 0, (int) ( $input['orders_days'] ?? 0 ) ),
			'products'      => array_values( array_filter( wp_parse_id_list( $input['products'] ?? array() ) ) ),
		);
	}

	/**
	 * Query that selects the ids of matching, confirmed subscribers.
	 *
	 * @param array $audience Cleaned audience.
	 * @return string Prepared SQL.
	 */
	public static function sql( array $audience ): string {
		global $wpdb;
		$a      = self::sanitize( $audience );
		$where  = array( "s.status = 'confirmed'" );
		$values = array( Schema::table( 'subscribers' ) );
		$add    = static function ( string $sql, ...$args ) use ( &$where, &$values ) {
			$where[] = $sql;
			$values  = array_merge( $values, $args );
		};

		// A list that was deleted must narrow the audience to nobody, not widen it to everybody.
		if ( ! empty( $audience['lists'] ) ) {
			$ids = $a['lists'] ? $a['lists'] : array( 0 );
			$add( "s.id IN (SELECT subscriber_id FROM %i WHERE status = 'active' AND list_id IN (" . self::marks( $ids ) . '))', Schema::table( 'memberships' ), ...$ids );
		}
		if ( $a['signed_after'] ) {
			$add( 's.created_at >= %s', get_gmt_from_date( $a['signed_after'] . ' 00:00:00' ) );
		}
		if ( $a['signed_before'] ) {
			$add( 's.created_at < %s', get_gmt_from_date( gmdate( 'Y-m-d', strtotime( $a['signed_before'] . ' +1 day' ) ) . ' 00:00:00' ) );
		}
		if ( $a['clicks'] ) {
			$add(
				's.id ' . ( 'clicked' === $a['clicks'] ? 'IN' : 'NOT IN' ) . " (SELECT subscriber_id FROM %i WHERE type = 'click' AND created_at >= %s)",
				Schema::table( 'events' ),
				self::days_ago( $a['clicks_days'] )
			);
		}

		if ( $a['orders'] || $a['products'] ) {
			if ( ! Plugin::has_woo() ) {
				$add( '1 = 0' ); // Shop rules cannot match without a shop.
			} else {
				$orders = "SELECT c.email FROM {$wpdb->prefix}wc_customer_lookup c JOIN {$wpdb->prefix}wc_order_stats o ON o.customer_id = c.customer_id"
					. " WHERE o.parent_id = 0 AND o.status IN ('wc-processing', 'wc-completed') AND c.email IS NOT NULL";
				if ( 'non_customers' === $a['orders'] ) {
					$add( "s.email NOT IN ($orders)" );
				} elseif ( $a['orders'] ) {
					$add( "s.email IN ($orders)" );
				}
				if ( 'lapsed' === $a['orders'] ) {
					$add( "s.email NOT IN ($orders AND o.date_created_gmt >= %s)", self::days_ago( max( 1, $a['orders_days'] ) ) );
				}
				if ( $a['products'] ) {
					$add(
						"s.email IN ($orders AND o.order_id IN (SELECT order_id FROM {$wpdb->prefix}wc_order_product_lookup WHERE product_id IN (" . self::marks( $a['products'] ) . ')))',
						...$a['products']
					);
				}
			}
		}
		// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- Parts above hold only fixed text and placeholders.
		return $wpdb->prepare( 'SELECT s.id FROM %i s WHERE ' . implode( ' AND ', $where ), $values );
	}

	/**
	 * Number of matching subscribers.
	 *
	 * @param array $audience Audience.
	 */
	public static function count( array $audience ): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM (' . self::sql( $audience ) . ') matching' ); // phpcs:ignore WordPress.DB.PreparedSQL -- Prepared in sql().
	}

	/**
	 * Placeholders for a list of ids.
	 *
	 * @param int[] $ids Ids.
	 */
	private static function marks( array $ids ): string {
		return implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	}

	/**
	 * UTC time some days ago; 0 means "ever".
	 *
	 * @param int $days Days.
	 */
	private static function days_ago( int $days ): string {
		return $days ? gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) : '1970-01-01 00:00:00';
	}
}
