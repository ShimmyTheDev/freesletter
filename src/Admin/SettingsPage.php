<?php
/**
 * Settings screen.
 *
 * @package Freesletter
 */

namespace Freesletter\Admin;

use Freesletter\Lists;
use Freesletter\Mailer;
use Freesletter\Plugin;
use Freesletter\Renderer;
use Freesletter\Settings;
use Freesletter\SystemInfo;

defined( 'ABSPATH' ) || exit;

/**
 * One form per tab, described by tabs().
 */
final class SettingsPage {

	/**
	 * Tabs with their fields: key => [ label, type, help, options ].
	 */
	private static function tabs(): array {
		$lists = array( 0 => __( 'Default list', 'freesletter' ) ) + wp_list_pluck( Lists::all(), 'name', 'id' );
		$roles = array_diff_key( wp_roles()->get_names(), array( 'administrator' => 1 ) );
		$tags  = __( 'You can use {first_name|there}, {site_name} and {email}.', 'freesletter' );
		$tabs  = array(
			'sender'  => array(
				__( 'Sender and look', 'freesletter' ),
				array(
					'from_name'        => array( __( 'From name', 'freesletter' ), 'text' ),
					'from_email'       => array( __( 'From address', 'freesletter' ), 'email', __( 'Use an address at your own domain, or many inboxes will treat your email as spam.', 'freesletter' ) ),
					'reply_to'         => array( __( 'Reply-to address', 'freesletter' ), 'email', __( 'Optional. Empty: replies go to the from address.', 'freesletter' ) ),
					'postal_address'   => array( __( 'Postal address', 'freesletter' ), 'textarea', __( 'Shown in the footer. Many countries require it in marketing email.', 'freesletter' ) ),
					'logo_url'         => array( __( 'Logo', 'freesletter' ), 'image', __( 'Empty: the site name is shown.', 'freesletter' ) ),
					'brand_color'      => array( __( 'Brand colour', 'freesletter' ), 'color' ),
					'background_color' => array( __( 'Background colour', 'freesletter' ), 'color' ),
				),
			),
			'signup'  => array(
				__( 'Signup', 'freesletter' ),
				array(
					'double_optin'       => array( __( 'Confirm by email', 'freesletter' ), 'check', __( 'New subscribers must confirm their address. Strongly recommended: it proves consent and keeps out wrong addresses.', 'freesletter' ) ),
					'form_heading'       => array( __( 'Form heading', 'freesletter' ), 'text' ),
					'form_button'        => array( __( 'Form button', 'freesletter' ), 'text' ),
					'form_ask_name'      => array( __( 'Ask for a name', 'freesletter' ), 'check' ),
					'consent_text'       => array( __( 'Consent text', 'freesletter' ), 'text', __( 'Shown next to the checkbox. The exact text is stored with each signup.', 'freesletter' ) ),
					'success_message'    => array( __( 'Message after signup', 'freesletter' ), 'text' ),
					'rate_limit'         => array( __( 'Signups per visitor per hour', 'freesletter' ), 'number' ),
					'registration_optin' => array( __( 'Checkbox at registration', 'freesletter' ), 'check' ),
					'checkout_optin'     => array( __( 'Checkbox at WooCommerce checkout', 'freesletter' ), 'check' ),
					'checkout_label'     => array( __( 'Text of those checkboxes', 'freesletter' ), 'text' ),
					'shop_list'          => array( __( 'List for those signups', 'freesletter' ), 'select', '', $lists ),
				),
			),
			'emails'  => array(
				__( 'Automatic emails', 'freesletter' ),
				array(
					'confirm_subject' => array( __( 'Confirmation: subject', 'freesletter' ), 'text' ),
					'confirm_body'    => array( __( 'Confirmation: text', 'freesletter' ), 'textarea', $tags ),
					'confirm_button'  => array( __( 'Confirmation: button', 'freesletter' ), 'text' ),
					'welcome_enabled' => array( __( 'Send a welcome email', 'freesletter' ), 'check', __( 'If signup coupons are on, this email is always sent to people who receive one.', 'freesletter' ) ),
					'welcome_subject' => array( __( 'Welcome: subject', 'freesletter' ), 'text' ),
					'welcome_body'    => array( __( 'Welcome: text', 'freesletter' ), 'textarea', $tags . ' ' . __( '{coupon} puts the coupon in the text; otherwise it follows below.', 'freesletter' ) ),
					'goodbye_enabled' => array( __( 'Send a goodbye email', 'freesletter' ), 'check' ),
					'goodbye_subject' => array( __( 'Goodbye: subject', 'freesletter' ), 'text' ),
					'goodbye_body'    => array( __( 'Goodbye: text', 'freesletter' ), 'textarea', $tags ),
				),
			),
			'coupon'  => array(
				__( 'Signup coupon', 'freesletter' ),
				array(
					'coupon_enabled'            => array( __( 'Give a coupon', 'freesletter' ), 'check', __( 'Everyone who confirms gets their own code. It works once, only with their address, and each address gets one coupon ever.', 'freesletter' ) ),
					'coupon_type'               => array(
						__( 'Discount type', 'freesletter' ),
						'select',
						'',
						array(
							'percent'       => __( 'Percentage', 'freesletter' ),
							'fixed_cart'    => __( 'Fixed amount off the cart', 'freesletter' ),
							'fixed_product' => __( 'Fixed amount off each product', 'freesletter' ),
						),
					),
					'coupon_amount'             => array( __( 'Amount', 'freesletter' ), 'decimal' ),
					'coupon_free_shipping'      => array( __( 'Also free shipping', 'freesletter' ), 'check', __( 'Needs a free shipping method in WooCommerce that asks for a coupon.', 'freesletter' ) ),
					'coupon_expiry_days'        => array( __( 'Valid for days', 'freesletter' ), 'number', __( '0: no end date.', 'freesletter' ) ),
					'coupon_min_spend'          => array( __( 'Minimum spend', 'freesletter' ), 'decimal', __( '0: none.', 'freesletter' ) ),
					'coupon_individual'         => array( __( 'Not with other coupons', 'freesletter' ), 'check' ),
					'coupon_exclude_sale'       => array( __( 'Not for sale items', 'freesletter' ), 'check' ),
					'coupon_exclude_products'   => array( __( 'Excluded product IDs', 'freesletter' ), 'text', __( 'Separated by commas.', 'freesletter' ) ),
					'coupon_exclude_categories' => array( __( 'Excluded category IDs', 'freesletter' ), 'text', __( 'Separated by commas.', 'freesletter' ) ),
					'coupon_prefix'             => array( __( 'Code starts with', 'freesletter' ), 'text' ),
					'coupon_text'               => array( __( 'Text above the coupon', 'freesletter' ), 'text' ),
				),
			),
			'sending' => array(
				__( 'Sending', 'freesletter' ),
				array(
					'hourly_limit'         => array( __( 'Emails per hour', 'freesletter' ), 'number', __( 'Ask your host for their limit and stay below it, as your site sends other email too. 0: no limit.', 'freesletter' ) ),
					'batch_size'           => array( __( 'Emails per batch', 'freesletter' ), 'number' ),
					'max_attempts'         => array( __( 'Tries per email', 'freesletter' ), 'number' ),
					'pause_after_failures' => array( __( 'Pause after failures in a row', 'freesletter' ), 'number', __( 'Protects your list when the mail server has a problem.', 'freesletter' ) ),
					'alert_email'          => array( __( 'Send alerts to', 'freesletter' ), 'email' ),
				),
			),
			'privacy' => array(
				__( 'Tracking and data', 'freesletter' ),
				array(
					'track_opens'         => array( __( 'Track opens', 'freesletter' ), 'check' ),
					'track_clicks'        => array( __( 'Track clicks', 'freesletter' ), 'check', __( 'Needed for click rules in audiences and for revenue.', 'freesletter' ) ),
					'attribution_days'    => array( __( 'Count orders for days after a click', 'freesletter' ), 'number' ),
					'log_ip'              => array( __( 'Store IP addresses in the consent record', 'freesletter' ), 'check' ),
					'ip_retention'        => array( __( 'Remove IP addresses after days', 'freesletter' ), 'number', __( '0: keep.', 'freesletter' ) ),
					'pending_retention'   => array( __( 'Delete unconfirmed signups after days', 'freesletter' ), 'number', __( '0: keep.', 'freesletter' ) ),
					'event_retention'     => array( __( 'Delete opens and clicks after days', 'freesletter' ), 'number', __( '0: keep. Older campaign reports lose these numbers.', 'freesletter' ) ),
					'manager_roles'       => array( __( 'Who may manage the newsletter', 'freesletter' ), 'checks', __( 'Administrators always can. Only they can change settings.', 'freesletter' ), $roles ),
					'delete_on_uninstall' => array( __( 'Delete all data when the plugin is deleted', 'freesletter' ), 'check' ),
				),
			),
			'help'    => array( __( 'Help', 'freesletter' ), array() ),
		);
		return $tabs;
	}

	/**
	 * Show the page.
	 */
	public static function show(): void {
		$tabs    = self::tabs();
		$current = Admin::query( 'tab' );
		$current = isset( $tabs[ $current ] ) ? $current : 'sender';
		?>
<div class="wrap freesletter">
	<h1><?php esc_html_e( 'Newsletter settings', 'freesletter' ); ?></h1>
	<nav class="nav-tab-wrapper">
		<?php foreach ( $tabs as $key => $tab ) : ?>
		<a class="nav-tab<?php echo $key === $current ? ' nav-tab-active' : ''; ?>"<?php echo $key === $current ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( Admin::url( 'settings', array( 'tab' => $key ) ) ); ?>"><?php echo esc_html( $tab[0] ); ?></a>
		<?php endforeach; ?>
	</nav>
		<?php
		if ( 'help' === $current ) {
			self::help();
			echo '</div>';
			return;
		}
		if ( 'coupon' === $current && ! Plugin::has_woo() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Coupons need WooCommerce, which is not active.', 'freesletter' ) . '</p></div>';
		}
		?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php Admin::fields( 'settings_save' ); ?>
		<input type="hidden" name="tab" value="<?php echo esc_attr( $current ); ?>">
		<table class="form-table"><tbody>
		<?php
		foreach ( $tabs[ $current ][1] as $key => $field ) {
			self::row( $key, $field );
		}
		?>
		</tbody></table>
		<p><button class="button button-primary"><?php esc_html_e( 'Save settings', 'freesletter' ); ?></button></p>
	</form>
		<?php if ( in_array( $current, array( 'sender', 'sending' ), true ) ) : ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="freesletter-card">
		<h2><?php esc_html_e( 'Test your setup', 'freesletter' ); ?></h2>
			<?php Admin::fields( 'settings_test' ); ?>
		<p><label for="fl-test"><?php esc_html_e( 'Send a test email to', 'freesletter' ); ?></label> <input id="fl-test" type="email" name="email" required class="regular-text" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>"> <button class="button"><?php esc_html_e( 'Send test', 'freesletter' ); ?></button></p>
	</form>
		<?php endif; ?>
</div>
		<?php
	}

	/**
	 * One settings row.
	 *
	 * @param string $key   Setting.
	 * @param array  $field Label, type, help, options.
	 */
	private static function row( string $key, array $field ): void {
		list( $label, $type ) = $field;

		$value = Settings::get( $key );
		$id    = 'fl-' . $key;
		$attr  = sprintf( 'id="%s" name="%s"', esc_attr( $id ), esc_attr( $key ) );
		echo '<tr><th scope="row">' . ( 'checks' === $type ? esc_html( $label ) : '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>' ) . '</th><td>';
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $attr is escaped above.
		switch ( $type ) {
			case 'check':
				echo '<input type="hidden" name="' . esc_attr( $key ) . '" value=""><input type="checkbox" value="1" ' . $attr . checked( $value, true, false ) . '>';
				break;
			case 'checks':
				echo '<input type="hidden" name="' . esc_attr( $key ) . '[]" value="">';
				foreach ( $field[3] as $option => $name ) {
					echo '<label class="freesletter-box"><input type="checkbox" name="' . esc_attr( $key ) . '[]" value="' . esc_attr( $option ) . '"' . checked( in_array( $option, $value, true ), true, false ) . '> ' . esc_html( translate_user_role( $name ) ) . '</label>';
				}
				break;
			case 'select':
				CampaignsPage::select( $key, $id, (string) $value, $field[3] );
				break;
			case 'textarea':
				echo '<textarea class="large-text" rows="5" ' . $attr . '>' . esc_textarea( $value ) . '</textarea>';
				break;
			case 'color':
				echo '<input type="color" ' . $attr . ' value="' . esc_attr( $value ) . '">';
				break;
			case 'image':
				echo '<input type="url" class="regular-text" ' . $attr . ' value="' . esc_attr( $value ) . '"> <button type="button" class="button" data-media="' . esc_attr( $id ) . '">' . esc_html__( 'Choose image', 'freesletter' ) . '</button>';
				break;
			case 'number':
				echo '<input type="number" min="0" class="small-text" ' . $attr . ' value="' . esc_attr( $value ) . '">';
				break;
			case 'decimal':
				echo '<input type="number" min="0" step="0.01" class="small-text" ' . $attr . ' value="' . esc_attr( $value ) . '">';
				break;
			default:
				echo '<input type="' . esc_attr( $type ) . '" class="' . ( 'email' === $type ? 'regular-text' : 'large-text' ) . '" ' . $attr . ' value="' . esc_attr( $value ) . '">';
		}
		// phpcs:enable
		if ( ! empty( $field[2] ) ) {
			echo '<p class="description">' . esc_html( $field[2] ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Help tab.
	 */
	private static function help(): void {
		$repo = 'https://github.com/' . FREESLETTER_REPO;
		?>
<div class="freesletter-card">
	<h2><?php esc_html_e( 'Getting into the inbox', 'freesletter' ); ?></h2>
	<ol>
		<li><?php esc_html_e( 'Send from an address at your own domain.', 'freesletter' ); ?></li>
		<li><?php esc_html_e( 'Ask your host or domain provider to set up SPF, DKIM and DMARC records. Gmail and Yahoo expect them.', 'freesletter' ); ?></li>
		<li><?php esc_html_e( 'If email still goes missing, connect a mail service with an SMTP plugin. Freesletter uses it automatically.', 'freesletter' ); ?></li>
		<li><?php esc_html_e( 'Keep "Emails per hour" below the limit of your host.', 'freesletter' ); ?></li>
		<li><?php esc_html_e( 'Your site cannot see bounces. Mark addresses that come back as "Bounced" in the subscriber list.', 'freesletter' ); ?></li>
	</ol>
	<h2><?php esc_html_e( 'Sending is slow or stops?', 'freesletter' ); ?></h2>
	<p><?php esc_html_e( 'WordPress runs background work when someone visits your site. On quiet sites, ask your host for a real cron job that opens this address every five minutes:', 'freesletter' ); ?> <code><?php echo esc_html( site_url( 'wp-cron.php' ) ); ?></code></p>
</div>
<div class="freesletter-card">
	<h2><?php esc_html_e( 'Report a problem', 'freesletter' ); ?></h2>
	<p><?php esc_html_e( 'Copy this information and paste it into a new issue on GitHub. It holds no email addresses, names or passwords, but please read it first, as issues are public.', 'freesletter' ); ?></p>
	<textarea id="fl-info" class="large-text code" rows="16" readonly aria-label="<?php esc_attr_e( 'System information', 'freesletter' ); ?>"><?php echo esc_textarea( SystemInfo::text() ); ?></textarea>
	<p><button type="button" class="button button-primary" data-copy="fl-info"><?php esc_html_e( 'Copy system info', 'freesletter' ); ?></button>
	<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( $repo . '/issues/new/choose' ); ?>"><?php esc_html_e( 'Open a new issue', 'freesletter' ); ?></a></p>
</div>
		<?php
	}

	/**
	 * Save one tab.
	 */
	public static function save(): void {
		$tabs  = self::tabs();
		$tab   = Admin::post( 'tab' );
		$input = array();
		foreach ( $tabs[ $tab ][1] ?? array() as $key => $field ) {
			$input[ $key ] = 'checks' === $field[1] ? Admin::post_array( $key ) : Admin::post( $key, 'textarea' === $field[1] );
		}
		Settings::save( $input );
		Admin::done( Admin::url( 'settings', array( 'tab' => $tab ) ), __( 'Settings saved.', 'freesletter' ) );
	}

	/**
	 * Send a test email.
	 */
	public static function test_email(): void {
		$email = Admin::post( 'email' );
		$ok    = is_email( $email ) && Plugin::in_site_language(
			static function () use ( $email ) {
				$text = __( 'If you can read this, your site can send email. Check that it did not land in the spam folder.', 'freesletter' );
				$html = Renderer::build( 'system', '<p>' . esc_html( $text ) . '</p>', __( 'Test email', 'freesletter' ) );
				return Mailer::send( $email, __( 'Freesletter test email', 'freesletter' ), Renderer::personalize( $html, \Freesletter\Campaigns::sample_reader( $email ) ) );
			}
		);
		Admin::done(
			Admin::url( 'settings', array( 'tab' => 'sending' ) ),
			/* translators: %s: error message */
			$ok ? __( 'Test email handed to your mail server. Please check the inbox.', 'freesletter' ) : sprintf( __( 'The test could not be sent: %s', 'freesletter' ), Mailer::$last_error ),
			$ok ? 'success' : 'error'
		);
	}
}
