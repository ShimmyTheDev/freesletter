<?php
/**
 * Sends email through the site's own mail setup.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Thin layer over wp_mail().
 */
final class Mailer {

	/**
	 * Why the last message failed.
	 *
	 * @var string
	 */
	public static string $last_error = '';

	/**
	 * Send one HTML message with a plain-text version.
	 *
	 * @param string $to      Address.
	 * @param string $subject Subject.
	 * @param string $html    Full HTML document.
	 * @param array  $headers Extra headers.
	 */
	public static function send( string $to, string $subject, string $html, array $headers = array() ): bool {
		$name    = trim( str_replace( array( '<', '>', '"', "\r", "\n" ), '', (string) Settings::get( 'from_name' ) ) );
		$headers = array_merge(
			array(
				'Content-Type: text/html; charset=UTF-8',
				sprintf( 'From: %s <%s>', $name, Settings::get( 'from_email' ) ),
			),
			$headers
		);
		if ( Settings::get( 'reply_to' ) ) {
			$headers[] = 'Reply-To: ' . Settings::get( 'reply_to' );
		}

		$text     = self::to_text( $html );
		$alt_body = static function ( $mailer ) use ( $text ) {
			$mailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- PHPMailer's name.
		};
		$on_error = static function ( $error ) {
			self::$last_error = $error->get_error_message();
		};

		self::$last_error = '';
		add_action( 'phpmailer_init', $alt_body );
		add_action( 'wp_mail_failed', $on_error );
		try {
			return (bool) wp_mail( $to, trim( preg_replace( '/\s+/', ' ', $subject ) ), $html, $headers );
		} finally {
			remove_action( 'phpmailer_init', $alt_body );
			remove_action( 'wp_mail_failed', $on_error );
		}
	}

	/**
	 * Plain-text version of an HTML email.
	 *
	 * @param string $html HTML.
	 */
	public static function to_text( string $html ): string {
		$html = preg_replace( '#<(head|style|script)\b.*?</\1>#is', '', $html );
		$html = preg_replace( '#<div[^>]*data-preheader.*?</div>#is', '', $html );
		$html = preg_replace_callback(
			'#<a\b[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is',
			static function ( $m ) {
				$label = trim( wp_strip_all_tags( $m[3] ) );
				return '' === $label ? '' : ( $label === $m[2] ? $label : "$label ({$m[2]})" );
			},
			$html
		);
		$html = preg_replace( '#<br\s*/?>#i', "\n", $html );
		$html = preg_replace( '#</(p|h[1-6]|li|tr|div|table|ul|ol)>#i', "\n\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( "/[ \t]+/", ' ', $text );
		return trim( preg_replace( "/ ?\n ?(\s*\n)+/", "\n\n", $text ) );
	}
}
