<?php
/**
 * Pages behind the links in emails: confirm, unsubscribe, preferences and tracking.
 *
 * @package Freesletter
 */

namespace Freesletter\Frontend;

use Freesletter\Events;
use Freesletter\Lists;
use Freesletter\Renderer;
use Freesletter\Schema;
use Freesletter\Settings;
use Freesletter\Subscribers;

defined( 'ABSPATH' ) || exit;

/**
 * Handles requests to /?freesletter=...
 *
 * The secret token in the link proves who is asking, so these forms need no nonce. Opening a
 * link only shows a page; changes need a button press, as mail scanners open every link.
 */
final class Pages {

	/**
	 * Register hooks.
	 */
	public static function register(): void {
		add_action( 'wp_loaded', array( self::class, 'route' ) );
	}

	/**
	 * Address of a page.
	 *
	 * @param string $action Page name.
	 * @param array  $args   Query arguments.
	 */
	public static function url( string $action, array $args = array() ): string {
		return home_url( '/?' . http_build_query( array( 'freesletter' => $action ) + $args, '', '&' ) );
	}

	/**
	 * Send the request to its page.
	 */
	public static function route(): void {
		$action = self::input( 'freesletter' );
		if ( '' === $action ) {
			return;
		}
		$is_post = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) );
		switch ( $action ) {
			case 'open':
				self::open();
				break;
			case 'click':
				self::click();
				break;
			case 'subscribe':
				self::subscribe( $is_post );
				break;
			case 'confirm':
				self::confirm( $is_post );
				break;
			case 'unsubscribe':
				self::unsubscribe( $is_post );
				break;
			case 'preferences':
				self::preferences( $is_post );
				break;
		}
	}

	/**
	 * Read one text value from the address.
	 *
	 * @param string $key Name.
	 */
	private static function input( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification -- See the class description.
		$value = isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		return is_string( $value ) ? $value : '';
	}

	/**
	 * Record an open and return a transparent image.
	 */
	private static function open(): void {
		$campaign   = (int) self::input( 'c' );
		$subscriber = (int) self::input( 's' );
		if ( Settings::get( 'track_opens' ) && hash_equals( Events::sign( $campaign, $subscriber ), self::input( 'k' ) ) && Subscribers::find( $subscriber ) ) {
			Events::add( 'open', $campaign, $subscriber );
		}
		nocache_headers();
		header( 'Content-Type: image/gif' );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions, WordPress.Security.EscapeOutput -- One-pixel image.
		echo base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' );
		exit;
	}

	/**
	 * Record a click and go to the target. Only signed targets are followed.
	 */
	private static function click(): void {
		$campaign   = (int) self::input( 'c' );
		$subscriber = (int) self::input( 's' );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- URL encoding, not obfuscation.
		$url = (string) base64_decode( strtr( self::input( 'u' ), '-_', '+/' ) );
		nocache_headers();
		if ( ! hash_equals( Events::sign( $campaign, $subscriber, $url ), self::input( 'k' ) ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		if ( Settings::get( 'track_clicks' ) && Subscribers::find( $subscriber ) ) {
			Events::add( 'click', $campaign, $subscriber, array( 'url' => $url ) );
		}
		header( 'Referrer-Policy: no-referrer' );
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect -- The signature proves this site wrote the address.
		exit;
	}

	/**
	 * Signup form sent without JavaScript.
	 *
	 * @param bool $is_post Whether the form was sent.
	 */
	private static function subscribe( bool $is_post ): void {
		if ( ! $is_post ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		$result = SignupForm::handle( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification -- Public form; double opt-in protects the address.
		if ( is_wp_error( $result ) ) {
			self::show( __( 'Please try again', 'freesletter' ), '<p>' . esc_html( $result->get_error_message() ) . '</p>', 400 );
		}
		self::show( __( 'Almost there', 'freesletter' ), '<p>' . esc_html( $result ) . '</p>' );
	}

	/**
	 * Confirm page.
	 *
	 * @param bool $is_post Whether the button was pressed.
	 */
	private static function confirm( bool $is_post ): void {
		$subscriber = Subscribers::find_by_confirm_token( self::input( 't' ) );
		if ( ! $subscriber ) {
			self::invalid();
		}
		if ( $is_post ) {
			Subscribers::confirm( $subscriber );
			self::show( __( 'Subscription confirmed', 'freesletter' ), '<p>' . esc_html__( 'Thank you! You are on the list.', 'freesletter' ) . '</p>' );
		}
		self::show(
			__( 'Confirm your subscription', 'freesletter' ),
			/* translators: %s: email address */
			'<p>' . esc_html( sprintf( __( 'Press the button to receive our newsletter at %s.', 'freesletter' ), $subscriber->email ) ) . '</p>'
			. '<form method="post"><button>' . esc_html( Settings::get( 'confirm_button' ) ) . '</button></form>'
		);
	}

	/**
	 * Unsubscribe page. Mail apps send a POST here for their own unsubscribe button.
	 *
	 * @param bool $is_post Whether the button was pressed.
	 */
	private static function unsubscribe( bool $is_post ): void {
		$subscriber = Subscribers::find_by_token( self::input( 't' ) );
		if ( ! $subscriber ) {
			self::invalid();
		}
		if ( $is_post ) {
			$campaign = self::known_campaign( (int) self::input( 'c' ), (int) $subscriber->id );
			// phpcs:ignore WordPress.Security.NonceVerification -- See the class description.
			Subscribers::unsubscribe( $subscriber, isset( $_POST['List-Unsubscribe'] ) ? 'mail app' : 'email link', $campaign );
		}
		if ( $is_post || 'unsubscribed' === $subscriber->status ) {
			self::show( __( 'You are unsubscribed', 'freesletter' ), '<p>' . esc_html__( 'You will not receive any more newsletters from us.', 'freesletter' ) . '</p>' );
		}
		self::show(
			__( 'Unsubscribe', 'freesletter' ),
			/* translators: %s: email address */
			'<p>' . esc_html( sprintf( __( 'Stop sending newsletters to %s?', 'freesletter' ), $subscriber->email ) ) . '</p>'
			. '<form method="post"><button>' . esc_html__( 'Unsubscribe', 'freesletter' ) . '</button></form>'
			. '<p><a href="' . esc_url( self::url( 'preferences', array( 't' => $subscriber->token ) ) ) . '">' . esc_html__( 'Change my preferences instead', 'freesletter' ) . '</a></p>'
		);
	}

	/**
	 * Preferences page.
	 *
	 * @param bool $is_post Whether the form was sent.
	 */
	private static function preferences( bool $is_post ): void {
		$subscriber = Subscribers::find_by_token( self::input( 't' ) );
		if ( ! $subscriber ) {
			self::invalid();
		}
		if ( 'confirmed' !== $subscriber->status ) {
			self::show( __( 'Not subscribed', 'freesletter' ), '<p>' . esc_html__( 'This address does not receive our newsletter at the moment.', 'freesletter' ) . '</p>' );
		}
		$notice = '';
		if ( $is_post ) {
			// phpcs:disable WordPress.Security.NonceVerification -- See the class description.
			$name  = static fn( $key ) => isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
			$lists = Lists::valid_ids( isset( $_POST['lists'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['lists'] ) ) : array(), true );
			// phpcs:enable
			Subscribers::save_preferences( $subscriber, $name( 'first_name' ), $name( 'last_name' ), $lists );
			$subscriber = Subscribers::find( (int) $subscriber->id );
			$notice     = '<p class="ok" role="status">' . esc_html__( 'Your preferences are saved.', 'freesletter' ) . '</p>';
		}
		$mine = Subscribers::list_ids( (int) $subscriber->id );
		$html = $notice . '<p>' . esc_html( $subscriber->email ) . '</p><form method="post">'
			. '<label>' . esc_html__( 'First name', 'freesletter' ) . '<input name="first_name" maxlength="100" value="' . esc_attr( $subscriber->first_name ) . '"></label>'
			. '<label>' . esc_html__( 'Last name', 'freesletter' ) . '<input name="last_name" maxlength="100" value="' . esc_attr( $subscriber->last_name ) . '"></label>';
		foreach ( Lists::all( true ) as $list ) {
			$html .= '<label class="check"><input type="checkbox" name="lists[]" value="' . (int) $list->id . '"' . checked( in_array( (int) $list->id, $mine, true ), true, false ) . '> <span>'
				. esc_html( $list->name ) . ( $list->description ? '<small>' . esc_html( $list->description ) . '</small>' : '' ) . '</span></label>';
		}
		$html .= '<button>' . esc_html__( 'Save', 'freesletter' ) . '</button></form><p><a href="' . esc_url( self::url( 'unsubscribe', array( 't' => $subscriber->token ) ) ) . '">'
			. esc_html__( 'Unsubscribe from everything', 'freesletter' ) . '</a></p>';
		self::show( __( 'Newsletter preferences', 'freesletter' ), $html );
	}

	/**
	 * Accept a campaign id from a link only if it was sent to this person.
	 *
	 * @param int $campaign   Campaign id.
	 * @param int $subscriber Subscriber id.
	 */
	private static function known_campaign( int $campaign, int $subscriber ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT campaign_id FROM %i WHERE campaign_id = %d AND subscriber_id = %d', Schema::table( 'queue' ), $campaign, $subscriber ) );
	}

	/**
	 * Page for links that do not work.
	 */
	private static function invalid(): void {
		self::show( __( 'This link no longer works', 'freesletter' ), '<p>' . esc_html__( 'It may be old or incomplete. Please use the link from the newest email.', 'freesletter' ) . '</p>', 404 );
	}

	/**
	 * Print a small page of our own, so it looks the same with every theme, and stop.
	 *
	 * @param string $title  Title.
	 * @param string $html   Escaped content.
	 * @param int    $status HTTP status.
	 */
	private static function show( string $title, string $html, int $status = 200 ): void {
		$brand = Settings::get( 'brand_color' );
		$logo  = Settings::get( 'logo_url' );
		status_header( $status );
		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Frame-Options: DENY' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $title . ' - ' . get_bloginfo( 'name' ) ); ?></title>
<style>
body{margin:0;padding:48px 16px;background:<?php echo esc_attr( Settings::get( 'background_color' ) ); ?>;color:#1f2937;font:16px/1.6 system-ui,-apple-system,"Segoe UI",sans-serif}
main{max-width:460px;margin:0 auto;padding:32px;background:#fff;border-radius:12px;box-sizing:border-box}
.site{display:block;margin-bottom:24px;color:#4b5563;text-decoration:none;font-weight:600}
.site img{max-width:180px;max-height:70px}
h1{margin:0 0 12px;font-size:26px;line-height:1.25}
p{overflow-wrap:anywhere}
label{display:block;margin:0 0 16px;font-weight:600}
input:not([type=checkbox]){display:block;width:100%;box-sizing:border-box;margin-top:4px;padding:10px 12px;border:1px solid #6b7280;border-radius:6px;font:inherit}
.check{display:flex;gap:10px;align-items:baseline}
small{display:block;font-weight:400;color:#4b5563}
button{padding:12px 24px;border:0;border-radius:6px;background:<?php echo esc_attr( $brand ); ?>;color:<?php echo esc_attr( Renderer::text_on( $brand ) ); ?>;font:inherit;font-weight:600;cursor:pointer}
:focus-visible{outline:3px solid #111827;outline-offset:2px}
a{color:#1f2937}
.ok{padding:10px 14px;border-radius:6px;background:#dcfce7}
</style>
</head>
<body><main>
<a class="site" href="<?php echo esc_url( home_url( '/' ) ); ?>">
		<?php if ( $logo ) : ?>
<img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
		<?php else : ?>
			<?php echo esc_html( get_bloginfo( 'name' ) ); ?>
		<?php endif; ?>
</a>
<h1><?php echo esc_html( $title ); ?></h1>
		<?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped by the callers above. ?>
</main></body></html>
		<?php
		exit;
	}
}
