<?php
// Test site only: products, a signup page, checkout and payment. Run with: wp eval-file
wp_set_current_user( 1 );
update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );
update_option( 'woocommerce_default_country', 'PL' );
update_option( 'woocommerce_currency', 'PLN' );
update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes', 'title' => 'Cash on delivery' ) );
foreach ( array( 'Blue mug' => 49, 'Linen bag' => 79, 'Notebook' => 29, 'Poster' => 59 ) as $name => $price ) {
	if ( ! wc_get_product_id_by_sku( sanitize_title( $name ) ) ) {
		$p = new WC_Product_Simple();
		$p->set_name( $name );
		$p->set_sku( sanitize_title( $name ) );
		$p->set_regular_price( $price );
		$p->set_virtual( true );
		$p->save();
	}
}
foreach ( array( 'join' => '<!-- wp:freesletter/signup /-->', 'classic-checkout' => '[woocommerce_checkout]' ) as $slug => $content ) {
	if ( ! get_page_by_path( $slug ) ) {
		wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => ucfirst( $slug ), 'post_content' => $content ) );
	}
}
Freesletter\Settings::save( array( 'coupon_enabled' => '1', 'postal_address' => "Example Shop\n1 Main Street, Warsaw", 'from_email' => 'shop@example.com', 'rate_limit' => 1000 ) );
