<?php
/**
 * Runs when the plugin is deleted. Removes data only if the setting says so.
 *
 * @package Freesletter
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$freesletter_settings = (array) get_option( 'freesletter_settings', array() );

foreach ( wp_roles()->role_objects as $freesletter_role ) {
	$freesletter_role->remove_cap( 'freesletter_manage' );
}
delete_transient( 'freesletter_release' );

if ( ! empty( $freesletter_settings['delete_on_uninstall'] ) ) {
	global $wpdb;
	foreach ( array( 'subscribers', 'lists', 'memberships', 'consent', 'campaigns', 'queue', 'events', 'coupons' ) as $freesletter_table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'freesletter_' . $freesletter_table ) );
	}
	delete_option( 'freesletter_settings' );
	delete_option( 'freesletter_db_version' );
	delete_option( 'freesletter_alert' );
	delete_option( 'freesletter_secret' );
	delete_option( 'widget_freesletter' );
}
