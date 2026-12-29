<?php
namespace Freesletter\Tests;

use Freesletter\Analytics;
use Freesletter\Coupons;
use Freesletter\Events;
use Freesletter\Schema;
use Freesletter\Segments;
use Freesletter\Settings;
use Freesletter\Subscribers;
use Freesletter\Woo\Checkout;

class ShopTest extends TestCase {

	private function join( string $email ): object {
		$id = Subscribers::signup( array( 'email' => $email ) );
		Subscribers::confirm( Subscribers::find( $id ) );
		return Subscribers::find( $id );
	}

	private function order( string $email, float $price = 100, string $status = 'processing' ): \WC_Order {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Mug' );
		$product->set_regular_price( (string) $price );
		$product->save();
		$order = wc_create_order();
		$order->add_product( $product );
		$order->set_billing_email( $email );
		$order->calculate_totals();
		$order->save();
		$order->update_status( $status );
		return $order;
	}

	public function test_without_shop_nothing_breaks() {
		if ( class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Only without WooCommerce.' );
		}
		Settings::save( array( 'coupon_enabled' => '1' ) );
		$this->join( 'a@example.com' );
		$this->assertStringNotContainsString( 'WELCOME-', $this->mail[1]['message'] );
		$this->assertSame( 0, Segments::count( array( 'orders' => 'customers' ) ) );
	}

	public function test_coupon_follows_the_settings_and_is_given_once() {
		$this->need_woo();
		Settings::save( array( 'coupon_enabled' => '1', 'coupon_amount' => '15', 'coupon_min_spend' => '50', 'coupon_expiry_days' => '7', 'coupon_prefix' => 'hey-', 'coupon_exclude_products' => '5, 6' ) );
		$s    = $this->join( 'anna@example.com' );
		$code = Coupons::code_for( (int) $s->id );
		$this->assertStringStartsWith( 'HEY-', $code );
		$this->assertStringContainsString( $code, $this->mail[1]['message'] );
		$coupon = new \WC_Coupon( $code );
		$this->assertEquals( 15, $coupon->get_amount() );
		$this->assertEquals( 50, $coupon->get_minimum_amount() );
		$this->assertSame( array( 'anna@example.com' ), $coupon->get_email_restrictions() );
		$this->assertSame( 1, $coupon->get_usage_limit() );
		$this->assertSame( array( 5, 6 ), $coupon->get_excluded_product_ids() );
		$this->assertEqualsWithDelta( time() + 7 * DAY_IN_SECONDS, $coupon->get_date_expires()->getTimestamp(), 5 );

		// Not after unsubscribing, erasing, or with an address variation.
		Subscribers::unsubscribe( $s, 'test' );
		$this->join( 'anna@example.com' );
		Subscribers::delete( (int) $s->id );
		$this->join( 'anna@example.com' );
		$this->join( 'Anna+again@example.com' );
		$this->assertSame( 1, Analytics::coupons()['issued'] );
	}

	public function test_revenue_follows_the_last_click_and_refunds() {
		$this->need_woo();
		global $wpdb;
		$s = $this->confirmed( 'buyer@example.com' );
		Events::add( 'click', 7, (int) $s->id );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET created_at = %s', Schema::table( 'events' ), gmdate( 'Y-m-d H:i:s', time() - 60 ) ) );
		$order = $this->order( 'Buyer@example.com' );
		$this->order( 'stranger@example.com' );
		$order->update_status( 'completed' );
		$this->assertSame( array( 1, 100.0 ), array( Analytics::campaigns( array( 7 ) )[7]['orders'], Analytics::campaigns( array( 7 ) )[7]['revenue'] ) );
		wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => 30 ) );
		$this->assertSame( 70.0, Analytics::campaigns( array( 7 ) )[7]['revenue'] );
		$order = wc_get_order( $order->get_id() );
		$order->update_status( 'cancelled' );
		$this->assertSame( 0, Analytics::campaigns( array( 7 ) )[7]['orders'] );
	}

	public function test_coupon_use_is_counted() {
		$this->need_woo();
		Settings::save( array( 'coupon_enabled' => '1' ) );
		$s     = $this->join( 'anna@example.com' );
		$order = $this->order( 'anna@example.com', 100, 'pending' );
		$this->assertTrue( $order->apply_coupon( Coupons::code_for( (int) $s->id ) ) );
		$order->update_status( 'processing' );
		$this->assertSame( array( 'issued' => 1, 'used' => 1, 'revenue' => 90.0 ), Analytics::coupons() );
	}

	public function test_order_segments() {
		$this->need_woo();
		global $wpdb;
		$this->confirmed( 'buyer@example.com' );
		$this->confirmed( 'looker@example.com' );
		$order   = $this->order( 'buyer@example.com' );
		$product = current( $order->get_items() )->get_product_id();
		\Automattic\WooCommerce\Admin\API\Reports\Orders\Stats\DataStore::sync_order( $order->get_id() );
		\Automattic\WooCommerce\Admin\API\Reports\Products\DataStore::sync_order_products( $order->get_id() );
		\Automattic\WooCommerce\Admin\API\Reports\Customers\DataStore::sync_order_customer( $order->get_id() );
		$emails = fn( $a ) => array_map( fn( $id ) => Subscribers::find( (int) $id )->email, $wpdb->get_col( Segments::sql( $a ) ) );
		$this->assertSame( array( 'buyer@example.com' ), $emails( array( 'orders' => 'customers' ) ) );
		$this->assertSame( array( 'looker@example.com' ), $emails( array( 'orders' => 'non_customers' ) ) );
		$this->assertSame( array( 'buyer@example.com' ), $emails( array( 'products' => array( $product ) ) ) );
		$this->assertSame( array(), $emails( array( 'products' => array( 999999 ) ) ) );
		$this->assertSame( array(), $emails( array( 'orders' => 'lapsed', 'orders_days' => 30 ) ) );
		$wpdb->query( "UPDATE {$wpdb->prefix}wc_order_stats SET date_created_gmt = '2020-01-01 00:00:00'" );
		$this->assertSame( array( 'buyer@example.com' ), $emails( array( 'orders' => 'lapsed', 'orders_days' => 30 ) ) );
	}

	public function test_checkout_checkbox() {
		$this->need_woo();
		$order = $this->order( 'shop@example.com' );
		Checkout::classic( $order->get_id(), array(), $order );
		Checkout::blocks( $order );
		$this->assertNull( Subscribers::find_by_email( 'shop@example.com' ) );
		$_POST['freesletter_optin'] = '1';
		Checkout::classic( $order->get_id(), array(), $order );
		unset( $_POST['freesletter_optin'] );
		$this->assertSame( 'pending', Subscribers::find_by_email( 'shop@example.com' )->status );
		ob_start();
		Checkout::field();
		$this->assertStringNotContainsString( 'checked', str_replace( 'checkbox', '', ob_get_clean() ) );
	}
}
