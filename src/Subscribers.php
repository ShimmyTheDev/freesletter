<?php
/**
 * Subscribers: storage and the signup, confirm and unsubscribe rules.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Every change of a subscriber's status goes through this class.
 */
final class Subscribers {

	public const STATUSES = array( 'pending', 'confirmed', 'unsubscribed', 'bounced' );

	private const CONFIRM_COOLDOWN = 2 * MINUTE_IN_SECONDS;

	/**
	 * Status labels for display.
	 */
	public static function status_labels(): array {
		return array(
			'pending'      => __( 'Pending', 'freesletter' ),
			'confirmed'    => __( 'Confirmed', 'freesletter' ),
			'unsubscribed' => __( 'Unsubscribed', 'freesletter' ),
			'bounced'      => __( 'Bounced', 'freesletter' ),
		);
	}

	/**
	 * Find by id.
	 *
	 * @param int $id Subscriber id.
	 */
	public static function find( int $id ): ?object {
		return self::find_by( 'id', (string) $id );
	}

	/**
	 * Find by email address.
	 *
	 * @param string $email Address.
	 */
	public static function find_by_email( string $email ): ?object {
		return self::find_by( 'email', self::normalize( $email ) );
	}

	/**
	 * Find by the token used in preference and unsubscribe links.
	 *
	 * @param string $token Token.
	 */
	public static function find_by_token( string $token ): ?object {
		return 40 === strlen( $token ) ? self::find_by( 'token', $token ) : null;
	}

	/**
	 * Find by the token used in confirmation links.
	 *
	 * @param string $token Token.
	 */
	public static function find_by_confirm_token( string $token ): ?object {
		return 40 === strlen( $token ) ? self::find_by( 'confirm_token', $token ) : null;
	}

	/**
	 * Find by one column.
	 *
	 * @param string $column Column name.
	 * @param string $value  Value.
	 */
	private static function find_by( string $column, string $value ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE %i = %s', Schema::table( 'subscribers' ), $column, $value ) );
	}

	/**
	 * Lower-case and trim an address.
	 *
	 * @param string $email Address.
	 */
	public static function normalize( string $email ): string {
		return strtolower( trim( $email ) );
	}

	/**
	 * A random link token.
	 */
	private static function token(): string {
		return bin2hex( random_bytes( 20 ) );
	}

	/**
	 * A visitor asks to join. Sends the confirmation email unless double opt-in is off.
	 *
	 * @param array $args {
	 *     Signup details.
	 *
	 *     @type string $email        Address.
	 *     @type string $first_name   Optional.
	 *     @type string $last_name    Optional.
	 *     @type int[]  $lists        List ids; empty for the default list.
	 *     @type string $source       Where the signup came from.
	 *     @type string $consent_text The text the visitor agreed to.
	 * }
	 * @return int|\WP_Error Subscriber id.
	 */
	public static function signup( array $args ) {
		$email = self::normalize( (string) ( $args['email'] ?? '' ) );
		if ( ! is_email( $email ) || strlen( $email ) > 190 ) {
			return new \WP_Error( 'freesletter_email', __( 'Please enter a valid email address.', 'freesletter' ) );
		}
		$source = (string) ( $args['source'] ?? 'form' );
		$lists  = empty( $args['lists'] ) ? Lists::default_ids() : Lists::valid_ids( $args['lists'] );
		$found  = self::find_by_email( $email );
		$id     = $found ? (int) $found->id : self::insert( $email, $args, 'pending', $source );
		if ( ! $id ) {
			return new \WP_Error( 'freesletter_db', __( 'Something went wrong. Please try again.', 'freesletter' ) );
		}

		Consent::log( $id, 'signup', (string) ( $args['consent_text'] ?? '' ), $source );
		$active = $found && 'confirmed' === $found->status;
		if ( ! $active ) {
			// Lists from before an unsubscribe must not come back by themselves.
			self::clear_lists( $id );
			self::update( $id, array( 'status' => 'pending' ) );
		}
		$added = self::add_lists( $id, $lists, 'pending' );

		if ( ! Settings::get( 'double_optin' ) ) {
			self::confirm( self::find( $id ) );
			return $id;
		}
		if ( $active && ! $added ) {
			self::send_once( $id, 'already' );
			return $id;
		}
		self::send_confirmation( $id );
		return $id;
	}

	/**
	 * Send the confirmation email, at most once every two minutes.
	 *
	 * @param int $id Subscriber id.
	 */
	public static function send_confirmation( int $id ): bool {
		$subscriber = self::find( $id );
		if ( ! $subscriber ) {
			return false;
		}
		if ( $subscriber->confirm_sent_at && strtotime( $subscriber->confirm_sent_at . ' UTC' ) > time() - self::CONFIRM_COOLDOWN ) {
			return false;
		}
		self::update(
			$id,
			array(
				'confirm_token'   => $subscriber->confirm_token ? $subscriber->confirm_token : self::token(),
				'confirm_sent_at' => current_time( 'mysql', true ),
			)
		);
		return SystemEmails::send( 'confirm', self::find( $id ) );
	}

	/**
	 * Send a system email, limited to one every two minutes per person.
	 *
	 * @param int    $id   Subscriber id.
	 * @param string $type Email type.
	 */
	private static function send_once( int $id, string $type ): void {
		$key = "freesletter_{$type}_{$id}";
		if ( ! get_transient( $key ) ) {
			set_transient( $key, 1, self::CONFIRM_COOLDOWN );
			SystemEmails::send( $type, self::find( $id ) );
		}
	}

	/**
	 * Confirm a subscriber and all lists waiting for confirmation. The link stays valid, so
	 * opening it twice shows "already confirmed"; unsubscribing ends it.
	 *
	 * @param object $subscriber Subscriber row.
	 */
	public static function confirm( object $subscriber ): void {
		global $wpdb;
		$id    = (int) $subscriber->id;
		$first = 'confirmed' !== $subscriber->status;
		self::update(
			$id,
			array(
				'status'          => 'confirmed',
				'confirm_sent_at' => null,
				'confirmed_at'    => $first ? current_time( 'mysql', true ) : $subscriber->confirmed_at,
				'unsubscribed_at' => null,
			)
		);
		$wpdb->update(
			Schema::table( 'memberships' ),
			array( 'status' => 'active' ),
			array(
				'subscriber_id' => $id,
				'status'        => 'pending',
			)
		);
		Consent::log( $id, 'confirm', '', 'email' );
		if ( ! $first ) {
			return;
		}
		$fresh  = self::find( $id );
		$coupon = Coupons::issue( $fresh );
		// With the welcome email switched off, a coupon still has to reach its owner.
		if ( Settings::get( 'welcome_enabled' ) || $coupon ) {
			SystemEmails::send( 'welcome', $fresh, array( 'coupon' => $coupon ) );
		}
		/**
		 * A subscriber confirmed their address.
		 *
		 * @param object $fresh Subscriber row.
		 */
		do_action( 'freesletter_confirmed', $fresh );
	}

	/**
	 * Unsubscribe someone from everything.
	 *
	 * @param object $subscriber  Subscriber row.
	 * @param string $source      Where the request came from.
	 * @param int    $campaign_id Campaign whose link was used, if any.
	 */
	public static function unsubscribe( object $subscriber, string $source, int $campaign_id = 0 ): void {
		if ( 'unsubscribed' === $subscriber->status ) {
			return;
		}
		$id = (int) $subscriber->id;
		self::update(
			$id,
			array(
				'status'          => 'unsubscribed',
				'confirm_token'   => null,
				'unsubscribed_at' => current_time( 'mysql', true ),
			)
		);
		self::clear_lists( $id );
		Consent::log( $id, 'unsubscribe', '', $source );
		if ( 'confirmed' === $subscriber->status ) {
			Events::add( 'unsubscribe', $campaign_id, $id );
			if ( Settings::get( 'goodbye_enabled' ) ) {
				SystemEmails::send( 'goodbye', self::find( $id ) );
			}
		}
		do_action( 'freesletter_unsubscribed', self::find( $id ) );
	}

	/**
	 * Save the choices from the preferences page.
	 *
	 * @param object $subscriber Subscriber row.
	 * @param string $first_name First name.
	 * @param string $last_name  Last name.
	 * @param int[]  $lists      Chosen public lists.
	 */
	public static function save_preferences( object $subscriber, string $first_name, string $last_name, array $lists ): void {
		$id     = (int) $subscriber->id;
		$public = array_map( 'intval', wp_list_pluck( Lists::all( true ), 'id' ) );
		self::update(
			$id,
			array(
				'first_name' => mb_substr( $first_name, 0, 100 ),
				'last_name'  => mb_substr( $last_name, 0, 100 ),
			)
		);
		self::remove_lists( $id, array_diff( $public, $lists ) );
		self::add_lists( $id, array_intersect( $public, $lists ), 'active' );
		Consent::log( $id, 'preferences', '', 'preferences page' );
	}

	/**
	 * Add or change a subscriber as an administrator.
	 *
	 * @param int   $id   0 to create.
	 * @param array $data Email, first_name, last_name, status, lists, consent_source.
	 * @return int|\WP_Error
	 */
	public static function admin_save( int $id, array $data ) {
		$email = self::normalize( (string) $data['email'] );
		if ( ! is_email( $email ) || strlen( $email ) > 190 ) {
			return new \WP_Error( 'freesletter_email', __( 'Please enter a valid email address.', 'freesletter' ) );
		}
		$same = self::find_by_email( $email );
		if ( $same && (int) $same->id !== $id ) {
			return new \WP_Error( 'freesletter_exists', __( 'This email address is already on the list.', 'freesletter' ) );
		}
		$status = in_array( $data['status'], self::STATUSES, true ) ? $data['status'] : 'pending';
		$old    = $id ? self::find( $id ) : null;
		$note   = trim( (string) ( $data['consent_source'] ?? '' ) );
		if ( 'confirmed' === $status && ( ! $old || 'confirmed' !== $old->status ) && '' === $note ) {
			return new \WP_Error( 'freesletter_consent', __( 'To mark someone as confirmed, say how they gave consent. Otherwise choose "Pending" and send them a confirmation email.', 'freesletter' ) );
		}
		if ( ! $id ) {
			$id = self::insert( $email, $data, $status, 'admin' );
		}
		$changes = array(
			'email'      => $email,
			'first_name' => mb_substr( (string) $data['first_name'], 0, 100 ),
			'last_name'  => mb_substr( (string) $data['last_name'], 0, 100 ),
			'status'     => $status,
		);
		if ( ! $old || $old->status !== $status ) {
			$changes['confirmed_at']    = 'confirmed' === $status ? current_time( 'mysql', true ) : ( $old->confirmed_at ?? null );
			$changes['unsubscribed_at'] = 'unsubscribed' === $status ? current_time( 'mysql', true ) : null;
			Consent::log( $id, 'admin: ' . $status, $note, 'admin' );
		}
		self::update( $id, $changes );
		self::clear_lists( $id );
		self::add_lists( $id, Lists::valid_ids( $data['lists'] ?? array() ), 'pending' === $status ? 'pending' : 'active' );
		return $id;
	}

	/**
	 * Mark an address as bounced so it gets no more email.
	 *
	 * @param int $id Subscriber id.
	 */
	public static function mark_bounced( int $id ): void {
		self::update( $id, array( 'status' => 'bounced' ) );
		Consent::log( $id, 'bounced', '', 'admin' );
	}

	/**
	 * Delete a subscriber and everything linked to them.
	 *
	 * @param int $id Subscriber id.
	 */
	public static function delete( int $id ): void {
		global $wpdb;
		foreach ( array( 'memberships', 'consent' ) as $table ) {
			$wpdb->delete( Schema::table( $table ), array( 'subscriber_id' => $id ) );
		}
		$wpdb->delete(
			Schema::table( 'queue' ),
			array(
				'subscriber_id' => $id,
				'status'        => 'pending',
			)
		);
		// Keep campaign totals, but no longer linked to a person.
		$wpdb->update( Schema::table( 'events' ), array( 'subscriber_id' => 0 ), array( 'subscriber_id' => $id ) );
		$wpdb->update( Schema::table( 'coupons' ), array( 'subscriber_id' => 0 ), array( 'subscriber_id' => $id ) );
		$wpdb->delete( Schema::table( 'subscribers' ), array( 'id' => $id ) );
	}

	/**
	 * Insert a row.
	 *
	 * @param string $email  Address.
	 * @param array  $data   Names.
	 * @param string $status Status.
	 * @param string $source Source.
	 */
	public static function insert( string $email, array $data, string $status, string $source ): int {
		global $wpdb;
		$now = current_time( 'mysql', true );
		// INSERT IGNORE: two signups at the same moment must not create an error or a duplicate.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (email, first_name, last_name, status, token, source, created_at) VALUES (%s, %s, %s, %s, %s, %s, %s)',
				Schema::table( 'subscribers' ),
				$email,
				mb_substr( (string) ( $data['first_name'] ?? '' ), 0, 100 ),
				mb_substr( (string) ( $data['last_name'] ?? '' ), 0, 100 ),
				$status,
				self::token(),
				mb_substr( $source, 0, 50 ),
				$now
			)
		);
		$row = self::find_by_email( $email );
		if ( $row && 'confirmed' === $status && ! $row->confirmed_at ) {
			self::update( (int) $row->id, array( 'confirmed_at' => $now ) );
		}
		return $row ? (int) $row->id : 0;
	}

	/**
	 * Update columns.
	 *
	 * @param int   $id   Subscriber id.
	 * @param array $data Columns.
	 */
	private static function update( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'subscribers' ), $data, array( 'id' => $id ) );
	}

	/**
	 * List ids of a subscriber.
	 *
	 * @param int $id Subscriber id.
	 */
	public static function list_ids( int $id ): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT list_id FROM %i WHERE subscriber_id = %d', Schema::table( 'memberships' ), $id ) ) );
	}

	/**
	 * Add lists. Existing memberships keep their state. Returns how many were new.
	 *
	 * @param int    $id     Subscriber id.
	 * @param int[]  $lists  List ids.
	 * @param string $status 'active' or 'pending'.
	 */
	public static function add_lists( int $id, array $lists, string $status ): int {
		global $wpdb;
		$added = 0;
		foreach ( $lists as $list ) {
			$added += (int) $wpdb->query(
				$wpdb->prepare(
					'INSERT IGNORE INTO %i (subscriber_id, list_id, status, created_at) VALUES (%d, %d, %s, %s)',
					Schema::table( 'memberships' ),
					$id,
					$list,
					$status,
					current_time( 'mysql', true )
				)
			);
		}
		return $added;
	}

	/**
	 * Remove some lists.
	 *
	 * @param int   $id    Subscriber id.
	 * @param int[] $lists List ids.
	 */
	public static function remove_lists( int $id, array $lists ): void {
		global $wpdb;
		foreach ( $lists as $list ) {
			$wpdb->delete(
				Schema::table( 'memberships' ),
				array(
					'subscriber_id' => $id,
					'list_id'       => $list,
				)
			);
		}
	}

	/**
	 * Remove all lists.
	 *
	 * @param int $id Subscriber id.
	 */
	private static function clear_lists( int $id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'memberships' ), array( 'subscriber_id' => $id ) );
	}

	/**
	 * Number of subscribers per status.
	 */
	public static function counts(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', Schema::table( 'subscribers' ) ), OBJECT_K );
		$out  = array();
		foreach ( self::STATUSES as $status ) {
			$out[ $status ] = (int) ( $rows[ $status ]->n ?? 0 );
		}
		return $out;
	}

	/**
	 * Search subscribers.
	 *
	 * @param array $args Filters: search, status, list, orderby, order, limit, offset.
	 * @return array{0: object[], 1: int} Rows and total.
	 */
	public static function query( array $args ): array {
		global $wpdb;
		$where  = '1=1';
		$values = array( Schema::table( 'subscribers' ) );
		if ( ! empty( $args['status'] ) ) {
			$where   .= ' AND s.status = %s';
			$values[] = $args['status'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where   .= ' AND (s.email LIKE %s OR s.first_name LIKE %s OR s.last_name LIKE %s)';
			$values[] = $like;
			$values[] = $like;
			$values[] = $like;
		}
		if ( ! empty( $args['list'] ) ) {
			$where   .= ' AND s.id IN (SELECT subscriber_id FROM %i WHERE list_id = %d)';
			$values[] = Schema::table( 'memberships' );
			$values[] = (int) $args['list'];
		}
		$orderby = in_array( $args['orderby'] ?? '', array( 'email', 'status', 'created_at' ), true ) ? $args['orderby'] : 'id';
		$order   = 'asc' === strtolower( $args['order'] ?? '' ) ? 'ASC' : 'DESC';

		// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- $where holds only placeholders; $order is ASC or DESC.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i s WHERE $where", $values ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.* FROM %i s WHERE $where ORDER BY s.%i $order, s.id $order LIMIT %d OFFSET %d",
				array_merge( $values, array( $orderby, (int) ( $args['limit'] ?? 20 ), (int) ( $args['offset'] ?? 0 ) ) )
			)
		);
		// phpcs:enable
		return array( $rows, $total );
	}
}
