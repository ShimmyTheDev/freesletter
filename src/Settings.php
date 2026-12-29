<?php
/**
 * Plugin settings.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * One option holds every setting; defaults fill any gap.
 */
final class Settings {

	public const OPTION = 'freesletter_settings';

	/**
	 * Default values. Types here decide how input is cleaned.
	 */
	public static function defaults(): array {
		$texts = self::default_texts();
		return array(
			// Sender.
			'from_name'                 => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
			'from_email'                => get_option( 'admin_email' ),
			'reply_to'                  => '',
			'postal_address'            => '',
			// Look.
			'brand_color'               => '#2b5fd9',
			'background_color'          => '#f3f4f6',
			'logo_url'                  => '',
			// Signup.
			'double_optin'              => true,
			'form_heading'              => $texts['form_heading'],
			'form_button'               => $texts['form_button'],
			'form_ask_name'             => true,
			'consent_text'              => $texts['consent_text'],
			'success_message'           => $texts['success_message'],
			'rate_limit'                => 10,
			'log_ip'                    => true,
			'checkout_optin'            => true,
			'registration_optin'        => true,
			'checkout_label'            => $texts['checkout_label'],
			'shop_list'                 => 0,
			// System emails.
			'confirm_subject'           => $texts['confirm_subject'],
			'confirm_body'              => $texts['confirm_body'],
			'confirm_button'            => $texts['confirm_button'],
			'welcome_enabled'           => true,
			'welcome_subject'           => $texts['welcome_subject'],
			'welcome_body'              => $texts['welcome_body'],
			'goodbye_enabled'           => false,
			'goodbye_subject'           => $texts['goodbye_subject'],
			'goodbye_body'              => $texts['goodbye_body'],
			// Coupon.
			'coupon_enabled'            => false,
			'coupon_type'               => 'percent',
			'coupon_amount'             => 10.0,
			'coupon_prefix'             => 'WELCOME-',
			'coupon_expiry_days'        => 30,
			'coupon_min_spend'          => 0.0,
			'coupon_exclude_sale'       => false,
			'coupon_individual'         => true,
			'coupon_free_shipping'      => false,
			'coupon_exclude_products'   => '',
			'coupon_exclude_categories' => '',
			'coupon_text'               => $texts['coupon_text'],
			// Sending.
			'hourly_limit'              => 200,
			'batch_size'                => 25,
			'max_attempts'              => 3,
			'pause_after_failures'      => 10,
			'alert_email'               => get_option( 'admin_email' ),
			// Tracking and data.
			'track_opens'               => true,
			'track_clicks'              => true,
			'attribution_days'          => 7,
			'pending_retention'         => 30,
			'event_retention'           => 0,
			'ip_retention'              => 0,
			'manager_roles'             => array( 'shop_manager' ),
			'delete_on_uninstall'       => false,
		);
	}

	/**
	 * Default texts for subscribers, in the language of the site.
	 */
	public static function default_texts(): array {
		static $cache = array();
		if ( determine_locale() === get_locale() ) {
			return self::translated_texts();
		}
		$locale = get_locale();
		if ( ! isset( $cache[ $locale ] ) ) {
			$texts = Plugin::in_site_language( array( self::class, 'translated_texts' ) );
			if ( ! did_action( 'wp_loaded' ) ) {
				return $texts; // Translations may not be ready yet.
			}
			$cache[ $locale ] = $texts;
		}
		return $cache[ $locale ];
	}

	/**
	 * Default texts for subscribers, in the current language.
	 */
	public static function translated_texts(): array {
		return array(
			'form_heading'    => __( 'Join our newsletter', 'freesletter' ),
			'form_button'     => __( 'Subscribe', 'freesletter' ),
			'consent_text'    => __( 'I agree to receive the newsletter by email. I can unsubscribe at any time.', 'freesletter' ),
			'success_message' => __( 'Thanks! Please check your inbox and confirm your email address.', 'freesletter' ),
			'checkout_label'  => __( 'Send me news and offers by email. I can unsubscribe at any time.', 'freesletter' ),
			'confirm_subject' => __( 'Please confirm your subscription', 'freesletter' ),
			'confirm_body'    => __( "Hi {first_name|there},\n\nPlease confirm that you want to receive the newsletter from {site_name}.\n\nIf you did not ask for this, you can ignore this email.", 'freesletter' ),
			'confirm_button'  => __( 'Confirm my subscription', 'freesletter' ),
			'welcome_subject' => __( 'Welcome to {site_name}', 'freesletter' ),
			'welcome_body'    => __( "Hi {first_name|there},\n\nThanks for confirming. You are now on our list.", 'freesletter' ),
			'goodbye_subject' => __( 'You have been unsubscribed', 'freesletter' ),
			'goodbye_body'    => __( "Hi {first_name|there},\n\nYou will not receive any more newsletters from {site_name}.", 'freesletter' ),
			'coupon_text'     => __( 'Here is your thank-you coupon:', 'freesletter' ),
		);
	}

	/**
	 * Remove stored texts that are the same as the given defaults, so that they follow the language of the site.
	 *
	 * @param array $stored Stored settings.
	 * @param array $texts  Default texts.
	 */
	public static function without_defaults( array $stored, array $texts ): array {
		foreach ( $texts as $key => $text ) {
			if ( isset( $stored[ $key ] ) && str_replace( "\r\n", "\n", $stored[ $key ] ) === $text ) {
				unset( $stored[ $key ] );
			}
		}
		return $stored;
	}

	/**
	 * Read one setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public static function get( string $key ) {
		return self::all()[ $key ] ?? null;
	}

	/**
	 * Read all settings.
	 */
	public static function all(): array {
		return array_merge( self::defaults(), (array) get_option( self::OPTION, array() ) );
	}

	/**
	 * Random key for this site, used to sign links. Kept apart from the WordPress salts
	 * so that changing those does not break links in emails already sent.
	 */
	public static function secret(): string {
		$secret = (string) get_option( 'freesletter_secret', '' );
		if ( '' === $secret ) {
			add_option( 'freesletter_secret', bin2hex( random_bytes( 32 ) ) );
			$secret = (string) get_option( 'freesletter_secret' );
		}
		return $secret;
	}

	/**
	 * Clean and store new values. Unknown keys are ignored, missing keys keep their value.
	 *
	 * @param array $input Unslashed values.
	 */
	public static function save( array $input ): void {
		$clean = (array) get_option( self::OPTION, array() );
		foreach ( self::defaults() as $key => $default ) {
			if ( array_key_exists( $key, $input ) ) {
				$clean[ $key ] = self::clean( $key, $input[ $key ], $default );
			}
		}
		update_option( self::OPTION, self::without_defaults( $clean, self::default_texts() ) );
		if ( array_key_exists( 'manager_roles', $input ) ) {
			Schema::sync_roles();
		}
	}

	/**
	 * Clean one value according to the type of its default.
	 *
	 * @param string $key     Setting name.
	 * @param mixed  $value   New value.
	 * @param mixed  $default_value Default value.
	 * @return mixed
	 */
	private static function clean( string $key, $value, $default_value ) {
		if ( is_array( $default_value ) ) {
			return array_values( array_intersect( array_map( 'sanitize_key', (array) $value ), array_keys( wp_roles()->roles ) ) );
		}
		if ( is_bool( $default_value ) ) {
			return (bool) $value;
		}
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( is_float( $default_value ) ) {
			return max( 0.0, (float) str_replace( ',', '.', $value ) );
		}
		if ( is_int( $default_value ) ) {
			$minimum = in_array( $key, array( 'batch_size', 'max_attempts', 'pause_after_failures', 'rate_limit' ), true ) ? 1 : 0;
			$maximum = array(
				'batch_size'   => 500,
				'max_attempts' => 10,
			)[ $key ] ?? PHP_INT_MAX;
			return min( $maximum, max( $minimum, (int) $value ) );
		}
		if ( str_ends_with( $key, '_color' ) ) {
			return sanitize_hex_color( $value ) ?? $default_value;
		}
		if ( in_array( $key, array( 'from_email', 'alert_email' ), true ) ) {
			return is_email( $value ) ? sanitize_email( $value ) : $default_value;
		}
		if ( 'reply_to' === $key ) {
			return is_email( $value ) ? sanitize_email( $value ) : '';
		}
		if ( 'logo_url' === $key ) {
			return esc_url_raw( $value );
		}
		if ( 'coupon_type' === $key ) {
			return in_array( $value, array( 'percent', 'fixed_cart', 'fixed_product' ), true ) ? $value : 'percent';
		}
		if ( 'coupon_prefix' === $key ) {
			return strtoupper( preg_replace( '/[^A-Za-z0-9_-]/', '', $value ) );
		}
		if ( in_array( $key, array( 'coupon_exclude_products', 'coupon_exclude_categories' ), true ) ) {
			return implode( ',', array_filter( wp_parse_id_list( $value ) ) );
		}
		if ( 'postal_address' === $key || str_ends_with( $key, '_body' ) ) {
			return sanitize_textarea_field( $value );
		}
		return sanitize_text_field( $value );
	}
}
