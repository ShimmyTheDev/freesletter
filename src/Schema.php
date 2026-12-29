<?php
/**
 * Database tables, versioned migrations, permissions.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades everything the plugin stores.
 */
final class Schema {

	private const VERSION = 2;

	/**
	 * Full name of a plugin table.
	 *
	 * @param string $name Short name.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'freesletter_' . $name;
	}

	/**
	 * Short names of all tables.
	 */
	public static function tables(): array {
		return array( 'subscribers', 'lists', 'memberships', 'consent', 'campaigns', 'queue', 'events', 'coupons' );
	}

	/**
	 * Runs on plugin activation.
	 */
	public static function activate(): void {
		self::maybe_upgrade();
		self::sync_roles();
	}

	/**
	 * Runs on plugin deactivation. Data is kept; scheduled work stops.
	 */
	public static function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) && did_action( 'action_scheduler_init' ) ) {
			as_unschedule_all_actions( '', array(), Queue::GROUP );
		}
	}

	/**
	 * Run any migrations this site has not had yet.
	 */
	public static function maybe_upgrade(): void {
		$installed = (int) get_option( 'freesletter_db_version', 0 );
		if ( $installed >= self::VERSION ) {
			return;
		}
		for ( $v = $installed + 1; $v <= self::VERSION; $v++ ) {
			self::{'migrate_' . $v}();
			update_option( 'freesletter_db_version', $v );
		}
	}

	/**
	 * Give the chosen roles access. Administrators always have it.
	 */
	public static function sync_roles(): void {
		$allowed = array_merge( array( 'administrator' ), (array) Settings::get( 'manager_roles' ) );
		foreach ( wp_roles()->role_objects as $name => $role ) {
			if ( in_array( $name, $allowed, true ) ) {
				$role->add_cap( 'freesletter_manage' );
			} else {
				$role->remove_cap( 'freesletter_manage' );
			}
		}
	}

	/**
	 * Version 0.1.0 stored the default texts in the language of the user who saved the settings.
	 * Forget the unchanged English ones, so that the site's own language is used.
	 */
	private static function migrate_2(): void {
		$stored = get_option( Settings::OPTION );
		if ( ! is_array( $stored ) ) {
			return;
		}
		$switched = switch_to_locale( 'en_US' );
		$english  = Settings::translated_texts();
		if ( $switched ) {
			restore_previous_locale();
		}
		update_option( Settings::OPTION, Settings::without_defaults( $stored, $english ) );
	}

	/**
	 * First version of the tables.
	 */
	private static function migrate_1(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$t = array( self::class, 'table' );

		dbDelta(
			"CREATE TABLE {$t( 'subscribers' )} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			email varchar(190) NOT NULL,
			first_name varchar(100) NOT NULL DEFAULT '',
			last_name varchar(100) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'pending',
			token char(40) NOT NULL,
			confirm_token char(40) DEFAULT NULL,
			confirm_sent_at datetime DEFAULT NULL,
			source varchar(50) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			confirmed_at datetime DEFAULT NULL,
			unsubscribed_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY email (email),
			UNIQUE KEY token (token),
			UNIQUE KEY confirm_token (confirm_token),
			KEY status_created (status,created_at)
			) $c;
			CREATE TABLE {$t( 'lists' )} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL,
			description text NOT NULL,
			is_public tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id)
			) $c;
			CREATE TABLE {$t( 'memberships' )} (
			subscriber_id bigint(20) unsigned NOT NULL,
			list_id bigint(20) unsigned NOT NULL,
			status varchar(10) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL,
			PRIMARY KEY  (subscriber_id,list_id),
			KEY list_status (list_id,status)
			) $c;
			CREATE TABLE {$t( 'consent' )} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			subscriber_id bigint(20) unsigned NOT NULL,
			action varchar(20) NOT NULL,
			consent_text text NOT NULL,
			source varchar(190) NOT NULL DEFAULT '',
			ip varchar(45) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY subscriber_id (subscriber_id)
			) $c;
			CREATE TABLE {$t( 'campaigns' )} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL,
			subject varchar(255) NOT NULL DEFAULT '',
			preheader varchar(255) NOT NULL DEFAULT '',
			template varchar(30) NOT NULL DEFAULT 'announcement',
			content longtext NOT NULL,
			coupon_code varchar(100) NOT NULL DEFAULT '',
			audience longtext NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'draft',
			status_note varchar(255) NOT NULL DEFAULT '',
			fail_streak int(10) unsigned NOT NULL DEFAULT 0,
			scheduled_at datetime DEFAULT NULL,
			started_at datetime DEFAULT NULL,
			finished_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status_scheduled (status,scheduled_at)
			) $c;
			CREATE TABLE {$t( 'queue' )} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			campaign_id bigint(20) unsigned NOT NULL,
			subscriber_id bigint(20) unsigned NOT NULL,
			status varchar(10) NOT NULL DEFAULT 'pending',
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			next_attempt_at datetime DEFAULT NULL,
			claimed_at datetime DEFAULT NULL,
			sent_at datetime DEFAULT NULL,
			error varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY campaign_subscriber (campaign_id,subscriber_id),
			KEY campaign_status (campaign_id,status,next_attempt_at),
			KEY sent_at (sent_at),
			KEY subscriber_id (subscriber_id)
			) $c;
			CREATE TABLE {$t( 'events' )} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			type varchar(15) NOT NULL,
			campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
			subscriber_id bigint(20) unsigned NOT NULL DEFAULT 0,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			amount decimal(19,4) NOT NULL DEFAULT 0,
			url text NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY campaign_type (campaign_id,type,subscriber_id),
			KEY subscriber_type (subscriber_id,type,created_at),
			KEY order_id (order_id),
			KEY type_created (type,created_at)
			) $c;
			CREATE TABLE {$t( 'coupons' )} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			email_hash char(64) NOT NULL,
			subscriber_id bigint(20) unsigned NOT NULL DEFAULT 0,
			code varchar(100) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY email_hash (email_hash),
			KEY subscriber_id (subscriber_id)
			) $c;"
		);

		if ( ! Lists::all() ) {
			Lists::save( 0, __( 'Newsletter', 'freesletter' ), '', true );
		}
	}
}
