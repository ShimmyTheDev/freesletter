<?php
/**
 * Signup coupons.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Creates one personal WooCommerce coupon per address, ever.
 */
final class Coupons {

	/**
	 * Fingerprint of an address. It stays after the address is erased, so deleting and
	 * joining again does not earn a second coupon. "name+tag@" counts as "name@".
	 *
	 * @param string $email Address.
	 */
	public static function email_hash( string $email ): string {
		$email = preg_replace( '/\+[^@]*(?=@)/', '', Subscribers::normalize( $email ) );
		return hash_hmac( 'sha256', $email, Settings::secret() );
	}

	/**
	 * Create the coupon for a newly confirmed subscriber.
	 *
	 * @param object $subscriber Subscriber row.
	 * @return string Code, or '' when none was issued.
	 * @throws \RuntimeException Caught here; it only marks a coupon that was not saved.
	 */
	public static function issue( object $subscriber ): string {
		global $wpdb;
		if ( ! Settings::get( 'coupon_enabled' ) || ! Plugin::has_woo() || ! class_exists( 'WC_Coupon' ) ) {
			return '';
		}
		// The unique key makes this a one-time claim, even for two requests at once.
		$hash    = self::email_hash( $subscriber->email );
		$claimed = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (email_hash, subscriber_id, created_at) VALUES (%s, %d, %s)',
				Schema::table( 'coupons' ),
				$hash,
				$subscriber->id,
				current_time( 'mysql', true )
			)
		);
		if ( ! $claimed ) {
			return '';
		}

		$code = Settings::get( 'coupon_prefix' ) . self::random_code();
		try {
			$coupon = new \WC_Coupon();
			$coupon->set_code( $code );
			$coupon->set_description( __( 'Freesletter signup coupon', 'freesletter' ) );
			$coupon->set_discount_type( Settings::get( 'coupon_type' ) );
			$coupon->set_amount( Settings::get( 'coupon_amount' ) );
			$coupon->set_email_restrictions( array( $subscriber->email ) );
			$coupon->set_usage_limit( 1 );
			$coupon->set_usage_limit_per_user( 1 );
			$coupon->set_individual_use( Settings::get( 'coupon_individual' ) );
			$coupon->set_exclude_sale_items( Settings::get( 'coupon_exclude_sale' ) );
			$coupon->set_free_shipping( Settings::get( 'coupon_free_shipping' ) );
			$coupon->set_excluded_product_ids( wp_parse_id_list( Settings::get( 'coupon_exclude_products' ) ) );
			$coupon->set_excluded_product_categories( wp_parse_id_list( Settings::get( 'coupon_exclude_categories' ) ) );
			if ( Settings::get( 'coupon_min_spend' ) > 0 ) {
				$coupon->set_minimum_amount( Settings::get( 'coupon_min_spend' ) );
			}
			if ( Settings::get( 'coupon_expiry_days' ) > 0 ) {
				$coupon->set_date_expires( time() + Settings::get( 'coupon_expiry_days' ) * DAY_IN_SECONDS );
			}
			/**
			 * Change the coupon before it is saved.
			 *
			 * @param \WC_Coupon $coupon     Coupon.
			 * @param object     $subscriber Subscriber row.
			 */
			do_action( 'freesletter_before_coupon_save', $coupon, $subscriber );
			if ( ! $coupon->save() ) {
				throw new \RuntimeException( 'Coupon was not saved.' );
			}
		} catch ( \Throwable $e ) {
			// Free the claim so that the person can still get a coupon later.
			wc_get_logger()->error( $e->getMessage(), array( 'source' => 'freesletter' ) );
			$wpdb->delete( Schema::table( 'coupons' ), array( 'email_hash' => $hash ) );
			return '';
		}
		$wpdb->update( Schema::table( 'coupons' ), array( 'code' => $code ), array( 'email_hash' => $hash ) );
		return $code;
	}

	/**
	 * Code issued to a subscriber, or ''.
	 *
	 * @param int $subscriber_id Subscriber id.
	 */
	public static function code_for( int $subscriber_id ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT code FROM %i WHERE subscriber_id = %d', Schema::table( 'coupons' ), $subscriber_id ) );
	}

	/**
	 * Eight characters that are hard to mix up.
	 */
	private static function random_code(): string {
		$letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$code    = '';
		for ( $i = 0; $i < 8; $i++ ) {
			$code .= $letters[ random_int( 0, 31 ) ];
		}
		return $code;
	}
}
