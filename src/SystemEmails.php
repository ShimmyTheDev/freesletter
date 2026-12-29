<?php
/**
 * Confirmation, welcome and goodbye emails.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Emails sent one at a time in reply to something a person did.
 */
final class SystemEmails {

	/**
	 * Send one.
	 *
	 * @param string $type       'confirm', 'already', 'welcome' or 'goodbye'.
	 * @param object $subscriber Subscriber row.
	 * @param array  $extra      Optional coupon code.
	 */
	public static function send( string $type, object $subscriber, array $extra = array() ): bool {
		list( $subject, $html, $coupon ) = self::render( $type, $subscriber, $extra );
		return Mailer::send( $subscriber->email, Renderer::subject( $subject, $subscriber, $coupon ), $html );
	}

	/**
	 * Build subject and HTML.
	 *
	 * @param string $type       Email type.
	 * @param object $subscriber Subscriber row.
	 * @param array  $extra      Optional coupon code.
	 * @return array{0: string, 1: string, 2: string}
	 */
	public static function render( string $type, object $subscriber, array $extra = array() ): array {
		return Plugin::in_site_language( static fn() => self::render_now( $type, $subscriber, $extra ) );
	}

	/**
	 * Build it in the current language.
	 *
	 * @param string $type       Email type.
	 * @param object $subscriber Subscriber row.
	 * @param array  $extra      Optional coupon code.
	 * @return array{0: string, 1: string, 2: string}
	 */
	private static function render_now( string $type, object $subscriber, array $extra ): array {
		$coupon = (string) ( $extra['coupon'] ?? '' );
		if ( 'already' === $type ) {
			$subject = __( 'You are already subscribed', 'freesletter' );
			$body    = __( "Hi {first_name|there},\n\nThis address already receives the newsletter from {site_name}, so there is nothing to do. You can change what you receive at any time.", 'freesletter' );
			$after   = Renderer::button( __( 'Change my preferences', 'freesletter' ), Frontend\Pages::url( 'preferences', array( 't' => $subscriber->token ) ) );
		} else {
			$subject = (string) Settings::get( $type . '_subject' );
			$body    = (string) Settings::get( $type . '_body' );
			$after   = '';
			if ( 'confirm' === $type ) {
				$after = Renderer::button( (string) Settings::get( 'confirm_button' ), Frontend\Pages::url( 'confirm', array( 't' => $subscriber->confirm_token ) ) );
			}
			if ( 'welcome' === $type && $coupon ) {
				$after = str_contains( $body, '{coupon' ) ? '' : '<p>' . esc_html( Settings::get( 'coupon_text' ) ) . '</p>{coupon}';
			}
		}
		$html = Renderer::build( 'system', wpautop( esc_html( $body ) ) . $after, Renderer::subject( $subject, $subscriber, $coupon ) );
		return array( $subject, Renderer::personalize( $html, $subscriber, 0, $coupon ), $coupon );
	}
}
