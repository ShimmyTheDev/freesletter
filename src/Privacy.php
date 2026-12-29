<?php
/**
 * Personal-data export, erasure and retention.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Connects to the WordPress privacy tools.
 */
final class Privacy {

	/**
	 * Register hooks.
	 */
	public static function register(): void {
		add_filter(
			'wp_privacy_personal_data_exporters',
			static function ( $exporters ) {
				$exporters['freesletter'] = array(
					'exporter_friendly_name' => __( 'Freesletter', 'freesletter' ),
					'callback'               => array( self::class, 'export' ),
				);
				return $exporters;
			}
		);
		add_filter(
			'wp_privacy_personal_data_erasers',
			static function ( $erasers ) {
				$erasers['freesletter'] = array(
					'eraser_friendly_name' => __( 'Freesletter', 'freesletter' ),
					'callback'             => array( self::class, 'erase' ),
				);
				return $erasers;
			}
		);
		add_action( 'admin_init', array( self::class, 'policy_text' ) );
		add_action( 'freesletter_daily', array( self::class, 'clean_up' ) );
	}

	/**
	 * Suggested text for the privacy policy page.
	 */
	public static function policy_text(): void {
		wp_add_privacy_policy_content(
			'Freesletter',
			'<p>' . esc_html__( 'If you join our newsletter, we store your email address, your name if you give it, your choice of lists, and a record of your consent (the text you agreed to, the time and, if enabled, your IP address). We may record whether you open our emails and which links you follow. You can unsubscribe through the link in every email.', 'freesletter' ) . '</p><p>'
			. esc_html__( 'If you received a signup coupon, we keep a coded fingerprint of your address after erasure, only to prevent a second coupon.', 'freesletter' ) . '</p>'
		);
	}

	/**
	 * Export everything stored about an address.
	 *
	 * @param string $email Address.
	 */
	public static function export( string $email ): array {
		global $wpdb;
		$out        = array();
		$subscriber = Subscribers::find_by_email( $email );
		if ( $subscriber ) {
			$lists  = wp_list_pluck( Lists::all(), 'name', 'id' );
			$groups = array(
				array(
					'item' => 'subscriber',
					'data' => array(
						__( 'Email', 'freesletter' )      => $subscriber->email,
						__( 'First name', 'freesletter' ) => $subscriber->first_name,
						__( 'Last name', 'freesletter' )  => $subscriber->last_name,
						__( 'Status', 'freesletter' )     => Subscribers::status_labels()[ $subscriber->status ],
						__( 'Lists', 'freesletter' )      => implode( ', ', array_intersect_key( $lists, array_flip( Subscribers::list_ids( (int) $subscriber->id ) ) ) ),
						__( 'Signed up', 'freesletter' )  => $subscriber->created_at . ' UTC',
						__( 'Coupon', 'freesletter' )     => Coupons::code_for( (int) $subscriber->id ),
					),
				),
			);
			foreach ( Consent::for_subscriber( (int) $subscriber->id ) as $entry ) {
				$groups[] = array(
					'item' => 'consent-' . $entry->id,
					'data' => array(
						__( 'Action', 'freesletter' )     => $entry->action,
						__( 'Text', 'freesletter' )       => $entry->consent_text,
						__( 'Source', 'freesletter' )     => $entry->source,
						__( 'IP address', 'freesletter' ) => $entry->ip,
						__( 'Time', 'freesletter' )       => $entry->created_at . ' UTC',
					),
				);
			}
			$events = $wpdb->get_results( $wpdb->prepare( 'SELECT id, type, url, created_at FROM %i WHERE subscriber_id = %d', Schema::table( 'events' ), $subscriber->id ) );
			foreach ( $events as $event ) {
				$groups[] = array(
					'item' => 'event-' . $event->id,
					'data' => array(
						__( 'Action', 'freesletter' ) => $event->type,
						__( 'Link', 'freesletter' )   => $event->url,
						__( 'Time', 'freesletter' )   => $event->created_at . ' UTC',
					),
				);
			}
			foreach ( $groups as $group ) {
				$data = array();
				foreach ( array_filter( $group['data'], 'strlen' ) as $name => $value ) {
					$data[] = compact( 'name', 'value' );
				}
				$out[] = array(
					'group_id'    => 'freesletter',
					'group_label' => __( 'Newsletter', 'freesletter' ),
					'item_id'     => 'freesletter-' . $group['item'],
					'data'        => $data,
				);
			}
		}
		return array(
			'data' => $out,
			'done' => true,
		);
	}

	/**
	 * Erase an address.
	 *
	 * @param string $email Address.
	 */
	public static function erase( string $email ): array {
		$subscriber = Subscribers::find_by_email( $email );
		if ( $subscriber ) {
			Subscribers::delete( (int) $subscriber->id );
		}
		return array(
			'items_removed'  => (bool) $subscriber,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Daily: delete what is older than the chosen limits. 0 keeps forever.
	 */
	public static function clean_up(): void {
		global $wpdb;
		$before = static fn( string $key ) => gmdate( 'Y-m-d H:i:s', time() - (int) Settings::get( $key ) * DAY_IN_SECONDS );
		if ( Settings::get( 'pending_retention' ) ) {
			// People who were once confirmed are left alone; only signups never confirmed are removed.
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT id FROM %i WHERE status = 'pending' AND confirmed_at IS NULL AND created_at < %s AND (confirm_sent_at IS NULL OR confirm_sent_at < %s) LIMIT 1000",
					Schema::table( 'subscribers' ),
					$before( 'pending_retention' ),
					$before( 'pending_retention' )
				)
			);
			foreach ( $ids as $id ) {
				Subscribers::delete( (int) $id );
			}
		}
		if ( Settings::get( 'event_retention' ) ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE type IN ('open', 'click') AND created_at < %s", Schema::table( 'events' ), $before( 'event_retention' ) ) );
		}
		if ( Settings::get( 'ip_retention' ) ) {
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET ip = '' WHERE ip <> '' AND created_at < %s", Schema::table( 'consent' ), $before( 'ip_retention' ) ) );
		}
	}
}
