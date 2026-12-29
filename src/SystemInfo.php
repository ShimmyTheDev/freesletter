<?php
/**
 * System information for bug reports.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Collects versions and settings that help with a bug report. Leaves out addresses,
 * names, site URL and keys, as reports are public.
 */
final class SystemInfo {

	/**
	 * Plain text report.
	 */
	public static function text(): string {
		global $wpdb;
		$counts  = Subscribers::counts();
		$plugins = array();
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $file => $plugin ) {
			if ( is_plugin_active( $file ) ) {
				$plugins[] = $plugin['Name'] . ' ' . $plugin['Version'];
			}
		}
		$theme = wp_get_theme();
		$info  = array(
			'Freesletter'     => FREESLETTER_VERSION . ' (database ' . get_option( 'freesletter_db_version' ) . ')',
			'WordPress'       => get_bloginfo( 'version' ) . ( is_multisite() ? ' multisite' : '' ) . ', ' . get_locale(),
			'WooCommerce'     => defined( 'WC_VERSION' ) ? WC_VERSION : 'not active',
			'PHP'             => PHP_VERSION . ', memory ' . ini_get( 'memory_limit' ) . ', time ' . ini_get( 'max_execution_time' ),
			'Database'        => $wpdb->db_server_info(),
			'Theme'           => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'Plugins'         => implode( ', ', $plugins ),
			'WP-Cron'         => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'disabled in wp-config' : 'enabled',
			'wp_mail'         => self::mail_owner(),
			'Subscribers'     => $counts['confirmed'] . ' confirmed, ' . $counts['pending'] . ' pending',
			'Next send check' => self::next_run(),
		);
		foreach ( array( 'double_optin', 'hourly_limit', 'batch_size', 'max_attempts', 'pause_after_failures', 'track_opens', 'track_clicks', 'coupon_enabled', 'checkout_optin' ) as $key ) {
			$info[ $key ] = wp_json_encode( Settings::get( $key ) );
		}
		$out = '';
		foreach ( $info as $name => $value ) {
			$out .= "$name: $value\n";
		}
		return $out;
	}

	/**
	 * Which plugin replaced wp_mail(), if any.
	 */
	private static function mail_owner(): string {
		$file = wp_normalize_path( (string) ( new \ReflectionFunction( 'wp_mail' ) )->getFileName() );
		$dir  = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		return str_starts_with( $file, $dir ) ? 'replaced by ' . strtok( substr( $file, strlen( $dir ) ), '/' ) : 'WordPress default';
	}

	/**
	 * When the five-minute check runs next.
	 */
	private static function next_run(): string {
		$next = function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( 'freesletter_tick', null, Queue::GROUP ) : false;
		return is_int( $next ) ? gmdate( 'Y-m-d H:i:s', $next ) . ' UTC (now ' . gmdate( 'H:i:s' ) . ')' : ( $next ? 'running' : 'NOT SCHEDULED' );
	}
}
