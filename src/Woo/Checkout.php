<?php
/**
 * Newsletter checkbox at the WooCommerce checkout.
 *
 * @package Freesletter
 */

namespace Freesletter\Woo;

use Freesletter\Frontend\SignupForm;
use Freesletter\Settings;
use Freesletter\Subscribers;

defined( 'ABSPATH' ) || exit;

/**
 * Supports the classic and the block checkout.
 */
final class Checkout {

	private const FIELD = 'freesletter/optin';

	/**
	 * Register hooks.
	 */
	public static function register(): void {
		if ( ! Settings::get( 'checkout_optin' ) ) {
			return;
		}
		add_action( 'woocommerce_review_order_before_submit', array( self::class, 'field' ) );
		add_action( 'woocommerce_checkout_order_processed', array( self::class, 'classic' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'blocks' ) );
		add_action( 'init', array( self::class, 'block_field' ), 20 );
	}

	/**
	 * Add the checkbox to the block checkout. "order" fields are not remembered for the
	 * customer, so the box is never ticked in advance on the next order.
	 */
	public static function block_field(): void {
		if ( function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			woocommerce_register_additional_checkout_field(
				array(
					'id'       => self::FIELD,
					'label'    => Settings::get( 'checkout_label' ),
					'location' => 'order',
					'type'     => 'checkbox',
				)
			);
		}
	}

	/**
	 * Checkbox in the classic checkout.
	 */
	public static function field(): void {
		echo '<p class="form-row"><label class="woocommerce-form__label checkbox"><input type="checkbox" class="woocommerce-form__input-checkbox" name="freesletter_optin" value="1"> <span>'
			. esc_html( Settings::get( 'checkout_label' ) ) . '</span></label></p>';
	}

	/**
	 * Classic checkout finished.
	 *
	 * @param int       $order_id Order id.
	 * @param array     $data     Checkout data.
	 * @param \WC_Order $order    Order.
	 */
	public static function classic( $order_id, $data, $order ): void {
		// phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce checked the checkout nonce.
		if ( ! empty( $_POST['freesletter_optin'] ) ) {
			self::signup( $order );
		}
	}

	/**
	 * Block checkout finished.
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function blocks( $order ): void {
		if ( $order->get_meta( '_wc_other/' . self::FIELD ) ) {
			self::signup( $order );
		}
	}

	/**
	 * Sign up the buyer. An order must never fail because of the newsletter.
	 *
	 * @param \WC_Order $order Order.
	 */
	private static function signup( $order ): void {
		try {
			Subscribers::signup(
				array(
					'email'        => $order->get_billing_email(),
					'first_name'   => $order->get_billing_first_name(),
					'last_name'    => $order->get_billing_last_name(),
					'lists'        => SignupForm::shop_lists(),
					'source'       => 'checkout',
					'consent_text' => (string) Settings::get( 'checkout_label' ),
				)
			);
		} catch ( \Throwable $e ) {
			wc_get_logger()->error( $e->getMessage(), array( 'source' => 'freesletter' ) );
		}
	}
}
