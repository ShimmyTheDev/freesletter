<?php
/**
 * Mailing lists.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes lists.
 */
final class Lists {

	/**
	 * All lists with their number of confirmed subscribers.
	 *
	 * @param bool $public_only Only lists visitors may choose.
	 */
	public static function all( bool $public_only = false ): array {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.*, COUNT(s.id) AS subscribers FROM %i l
				LEFT JOIN %i m ON m.list_id = l.id AND m.status = 'active'
				LEFT JOIN %i s ON s.id = m.subscriber_id AND s.status = 'confirmed'
				WHERE l.is_public >= %d GROUP BY l.id ORDER BY l.name",
				Schema::table( 'lists' ),
				Schema::table( 'memberships' ),
				Schema::table( 'subscribers' ),
				$public_only ? 1 : 0
			)
		);
	}

	/**
	 * Keep only ids of lists that exist.
	 *
	 * @param mixed $ids         Raw ids.
	 * @param bool  $public_only Only accept public lists.
	 */
	public static function valid_ids( $ids, bool $public_only = false ): array {
		$ids = array_map( 'intval', is_array( $ids ) ? array_filter( $ids, 'is_scalar' ) : array() );
		return array_values( array_intersect( array_map( 'intval', wp_list_pluck( self::all( $public_only ), 'id' ) ), $ids ) );
	}

	/**
	 * The list used when none was chosen: the first public one, else the first.
	 */
	public static function default_ids(): array {
		$lists = self::all( true );
		$lists = $lists ? $lists : self::all();
		usort( $lists, static fn( $a, $b ) => $a->id <=> $b->id );
		return $lists ? array( (int) $lists[0]->id ) : array();
	}

	/**
	 * Create or update a list.
	 *
	 * @param int    $id          0 to create.
	 * @param string $name        Name.
	 * @param string $description Description shown on the preferences page.
	 * @param bool   $is_public   Whether visitors can choose it.
	 */
	public static function save( int $id, string $name, string $description, bool $is_public ): int {
		global $wpdb;
		$data = array(
			'name'        => mb_substr( $name, 0, 190 ),
			'description' => $description,
			'is_public'   => (int) $is_public,
		);
		if ( $id ) {
			$wpdb->update( Schema::table( 'lists' ), $data, array( 'id' => $id ) );
			return $id;
		}
		$wpdb->insert( Schema::table( 'lists' ), $data + array( 'created_at' => current_time( 'mysql', true ) ) );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete a list. Its subscribers are kept.
	 *
	 * @param int $id List id.
	 */
	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'memberships' ), array( 'list_id' => $id ) );
		$wpdb->delete( Schema::table( 'lists' ), array( 'id' => $id ) );
	}
}
