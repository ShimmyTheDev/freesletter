<?php
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );
$dir = dirname( __DIR__ ) . '/vendor/wp-phpunit/wp-phpunit';
require_once $dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	function () {
		if ( getenv( 'FREESLETTER_TEST_WOO' ) ) {
			require WP_PLUGIN_DIR . '/woocommerce/woocommerce.php';
			tests_add_filter(
				'setup_theme',
				function () {
					WC_Install::install();
					wp_roles()->for_site();
				}
			);
		}
		require dirname( __DIR__ ) . '/freesletter.php';
	}
);
require $dir . '/includes/bootstrap.php';
require __DIR__ . '/phpunit/TestCase.php';
