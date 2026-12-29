<?php
/**
 * Wires the plugin into WordPress.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Boots every part of the plugin.
 */
final class Plugin {

	/**
	 * Register all hooks.
	 */
	public static function boot(): void {
		add_action( 'init', array( Schema::class, 'maybe_upgrade' ), 5 );
		add_action( 'init', array( self::class, 'load_translations' ), 1 );

		Updater::register();
		Queue::register();
		Privacy::register();
		Frontend\SignupForm::register();
		Frontend\Pages::register();

		// WooCommerce may load after this plugin, so check once everything is loaded.
		add_action(
			'before_woocommerce_init',
			static function () {
				if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
					\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FREESLETTER_FILE, true );
					\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', FREESLETTER_FILE, true );
				}
			}
		);
		add_action( 'woocommerce_init', array( Woo\Checkout::class, 'register' ) );
		add_action( 'woocommerce_init', array( Woo\Attribution::class, 'register' ) );

		if ( is_admin() ) {
			Admin\Admin::register();
		}
	}

	/**
	 * Load translations shipped with the plugin.
	 */
	public static function load_translations(): void {
		load_plugin_textdomain( 'freesletter', false, dirname( plugin_basename( FREESLETTER_FILE ) ) . '/languages' );
	}

	/**
	 * Run something in the language of the site. In the dashboard, and in background work
	 * started from it, WordPress uses the language of the user's own profile instead.
	 *
	 * @param callable $callback What to run.
	 * @return mixed Result of the callback.
	 */
	public static function in_site_language( callable $callback ) {
		$switched = did_action( 'init' ) && determine_locale() !== get_locale() && switch_to_locale( get_locale() );
		try {
			return $callback();
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * Whether WooCommerce is active.
	 */
	public static function has_woo(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_order' );
	}
}
