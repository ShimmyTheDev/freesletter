<?php
/**
 * Plugin Name:       Freesletter
 * Plugin URI:        https://github.com/ShimmyTheDev/freesletter
 * Description:       A free WordPress and WooCommerce newsletter: lists, double opt-in, campaigns, coupons and analytics, sent from your own site.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            ShimmyTheDev
 * Author URI:        https://github.com/ShimmyTheDev
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       freesletter
 * Domain Path:       /languages
 * Update URI:        https://github.com/ShimmyTheDev/freesletter
 *
 * @package Freesletter
 */

defined( 'ABSPATH' ) || exit;

define( 'FREESLETTER_VERSION', '0.1.0' );
define( 'FREESLETTER_REPO', 'ShimmyTheDev/freesletter' );
define( 'FREESLETTER_FILE', __FILE__ );
define( 'FREESLETTER_DIR', plugin_dir_path( __FILE__ ) );
define( 'FREESLETTER_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class_name ) {
		if ( str_starts_with( $class_name, 'Freesletter\\' ) ) {
			$file = FREESLETTER_DIR . 'src/' . str_replace( '\\', '/', substr( $class_name, 12 ) ) . '.php';
			if ( is_file( $file ) ) {
				require $file;
			}
		}
	}
);

// Action Scheduler picks the newest copy by itself when WooCommerce also ships one.
if ( is_file( FREESLETTER_DIR . 'vendor/woocommerce/action-scheduler/action-scheduler.php' ) ) {
	require_once FREESLETTER_DIR . 'vendor/woocommerce/action-scheduler/action-scheduler.php';
}

register_activation_hook( __FILE__, array( Freesletter\Schema::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Freesletter\Schema::class, 'deactivate' ) );
add_action( 'plugins_loaded', array( Freesletter\Plugin::class, 'boot' ) );
