<?php
/**
 * Consent log.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Records who agreed to what, when and where.
 */
final class Consent {

	/**
	 * Add an entry.
	 *
	 * @param int    $subscriber_id Subscriber id.
	 * @param string $action        What happened.
	 * @param string $text          The text agreed to, or a note.
	 * @param string $source        Where it happened.
	 */
	public static function log( int $subscriber_id, string $action, string $text, string $source ): void {
		global $wpdb;
		$by_admin = is_admin() && current_user_can( 'freesletter_manage' );
		$wpdb->insert(
			Schema::table( 'consent' ),
			array(
				'subscriber_id' => $subscriber_id,
				'action'        => mb_substr( $action, 0, 20 ),
				'consent_text'  => $text,
				'source'        => mb_substr( $source, 0, 190 ),
				'ip'            => Settings::get( 'log_ip' ) && ! $by_admin ? self::ip() : '',
				'created_at'    => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Entries for one subscriber, newest first.
	 *
	 * @param int $subscriber_id Subscriber id.
	 */
	public static function for_subscriber( int $subscriber_id ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE subscriber_id = %d ORDER BY id DESC', Schema::table( 'consent' ), $subscriber_id ) );
	}

	/**
	 * Visitor's IP address. Forwarded headers are not trusted, as anyone can send them;
	 * sites behind a proxy can use the filter.
	 */
	public static function ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = (string) apply_filters( 'freesletter_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}
}
