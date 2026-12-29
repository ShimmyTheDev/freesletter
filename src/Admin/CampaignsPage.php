<?php
/**
 * Campaigns: list, editor and report.
 *
 * @package Freesletter
 */

namespace Freesletter\Admin;

use Freesletter\Analytics;
use Freesletter\Campaigns;
use Freesletter\Plugin;
use Freesletter\Queue;
use Freesletter\Renderer;
use Freesletter\Segments;
use Freesletter\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Campaign screens and their actions.
 */
final class CampaignsPage {

	/**
	 * Choose the right view.
	 */
	public static function show(): void {
		$edit = Admin::query( 'edit' );
		if ( '' === $edit ) {
			self::overview();
			return;
		}
		$campaign = 'new' === $edit ? self::blank() : Campaigns::find( (int) $edit );
		if ( ! $campaign ) {
			echo '<div class="wrap"><p>' . esc_html__( 'This campaign does not exist.', 'freesletter' ) . '</p></div>';
		} elseif ( 'draft' === $campaign->status ) {
			self::editor( $campaign );
		} else {
			self::report( $campaign );
		}
	}

	/**
	 * An empty campaign.
	 */
	private static function blank(): object {
		return (object) array(
			'id'          => 0,
			'name'        => '',
			'subject'     => '',
			'preheader'   => '',
			'template'    => 'announcement',
			'content'     => Renderer::starters()['announcement'],
			'coupon_code' => '',
			'audience'    => array(),
			'status'      => 'draft',
		);
	}

	/**
	 * All campaigns.
	 */
	private static function overview(): void {
		$campaigns = Campaigns::all();
		?>
<div class="wrap freesletter">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Campaigns', 'freesletter' ); ?></h1>
	<a class="page-title-action" href="<?php echo esc_url( Admin::url( 'campaigns', array( 'edit' => 'new' ) ) ); ?>"><?php esc_html_e( 'New campaign', 'freesletter' ); ?></a>
	<hr class="wp-header-end">
		<?php self::table( $campaigns, Analytics::campaigns( wp_list_pluck( $campaigns, 'id' ) ) ); ?>
</div>
		<?php
	}

	/**
	 * Campaign table.
	 *
	 * @param array $campaigns Campaigns.
	 * @param array $stats     Results from Analytics::campaigns().
	 */
	public static function table( array $campaigns, array $stats ): void {
		if ( ! $campaigns ) {
			echo '<p>' . esc_html__( 'No campaigns yet. Create one to send your first newsletter.', 'freesletter' ) . '</p>';
			return;
		}
		$labels = Campaigns::status_labels();
		?>
<table class="widefat striped freesletter-campaigns"><thead><tr>
	<th><?php esc_html_e( 'Campaign', 'freesletter' ); ?></th><th><?php esc_html_e( 'Status', 'freesletter' ); ?></th><th><?php esc_html_e( 'Sent', 'freesletter' ); ?></th>
	<th><?php esc_html_e( 'Opened (approx.)', 'freesletter' ); ?></th><th><?php esc_html_e( 'Clicked', 'freesletter' ); ?></th><th><?php esc_html_e( 'Revenue', 'freesletter' ); ?></th><th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'freesletter' ); ?></span></th>
</tr></thead><tbody>
		<?php
		foreach ( $campaigns as $c ) :
			$s    = $stats[ $c->id ];
			$when = 'scheduled' === $c->status ? $c->scheduled_at : ( $c->finished_at ?? $c->started_at );
			?>
	<tr>
		<td><a class="row-title" href="<?php echo esc_url( Admin::url( 'campaigns', array( 'edit' => $c->id ) ) ); ?>"><?php echo esc_html( $c->name ); ?></a><br><span class="description"><?php echo esc_html( $c->subject ); ?></span></td>
		<td><span class="freesletter-status is-<?php echo esc_attr( $c->status ); ?>"><?php echo esc_html( $labels[ $c->status ] ); ?></span><br><span class="description"><?php echo esc_html( Admin::time( $when ) ); ?></span></td>
		<td><?php echo esc_html( number_format_i18n( $s['sent'] ) . ( $s['total'] ? ' / ' . number_format_i18n( $s['total'] ) : '' ) ); ?></td>
		<td><?php echo esc_html( Admin::percent( $s['opens'], $s['sent'] ) ); ?></td>
		<td><?php echo esc_html( Admin::percent( $s['clicks'], $s['sent'] ) ); ?></td>
		<td><?php echo esc_html( $s['revenue'] ? Admin::money( $s['revenue'] ) : '-' ); ?></td>
		<td><?php Admin::button( 'campaign_duplicate', (int) $c->id, __( 'Duplicate', 'freesletter' ), 'button button-small' ); ?>
			<?php
			if ( 'sending' !== $c->status ) {
				Admin::button( 'campaign_delete', (int) $c->id, __( 'Delete', 'freesletter' ), 'button button-small button-link-delete', __( 'Delete this campaign and its results? This cannot be undone.', 'freesletter' ) );
			}
			?>
		</td>
	</tr>
		<?php endforeach; ?>
</tbody></table>
		<?php
	}

	/**
	 * Editor for drafts.
	 *
	 * @param object $c Campaign.
	 */
	private static function editor( object $c ): void {
		$templates = Renderer::templates();
		$starters  = Renderer::starters();
		$a         = Segments::sanitize( $c->audience );
		$id        = (int) $c->id;
		?>
<div class="wrap freesletter">
	<h1><?php echo esc_html( $id ? __( 'Edit campaign', 'freesletter' ) : __( 'New campaign', 'freesletter' ) ); ?></h1>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="freesletter-campaign" class="freesletter-editor">
		<?php Admin::fields( 'campaign_save', $id ); ?>
		<div class="freesletter-main">
			<div class="freesletter-card">
				<p><label for="fl-subject"><?php esc_html_e( 'Subject', 'freesletter' ); ?></label>
				<input type="text" id="fl-subject" name="subject" class="large-text" maxlength="255" value="<?php echo esc_attr( $c->subject ); ?>"></p>
				<p><label for="fl-preheader"><?php esc_html_e( 'Preview text', 'freesletter' ); ?></label>
				<input type="text" id="fl-preheader" name="preheader" class="large-text" maxlength="255" value="<?php echo esc_attr( $c->preheader ); ?>">
				<span class="description"><?php esc_html_e( 'Shown after the subject in most inboxes.', 'freesletter' ); ?></span></p>
				<p><label for="fl-name"><?php esc_html_e( 'Internal name', 'freesletter' ); ?></label>
				<input type="text" id="fl-name" name="name" class="large-text" maxlength="190" value="<?php echo esc_attr( $c->name ); ?>">
				<span class="description"><?php esc_html_e( 'Only you see this. Empty: the subject is used.', 'freesletter' ); ?></span></p>
			</div>
			<fieldset class="freesletter-card"><legend class="screen-reader-text"><?php esc_html_e( 'Template', 'freesletter' ); ?></legend>
				<h2><?php esc_html_e( 'Template', 'freesletter' ); ?></h2>
				<div class="freesletter-templates">
				<?php foreach ( $templates as $key => $template ) : ?>
					<label><input type="radio" name="template" value="<?php echo esc_attr( $key ); ?>" data-content="<?php echo esc_attr( $starters[ $key ] ?? '' ); ?>"<?php checked( $c->template, $key ); ?>>
					<span class="freesletter-thumb is-<?php echo esc_attr( $key ); ?>" aria-hidden="true"><i></i><i></i><i></i></span>
					<strong><?php echo esc_html( $template['label'] ); ?></strong><span class="description"><?php echo esc_html( $template['help'] ); ?></span></label>
				<?php endforeach; ?>
				</div>
			</fieldset>
			<div class="freesletter-card">
				<h2><?php esc_html_e( 'Content', 'freesletter' ); ?></h2>
				<div id="fl-rich">
				<?php
				wp_editor(
					'html' === $c->template ? '' : $c->content,
					'freesletter_content',
					array(
						'textarea_name' => 'content',
						'textarea_rows' => 18,
					)
				);
				?>
				</div>
				<div id="fl-html" hidden><label for="fl-html-content"><?php esc_html_e( 'HTML', 'freesletter' ); ?></label>
				<textarea id="fl-html-content" name="html_content" class="large-text code" rows="22"><?php echo esc_textarea( 'html' === $c->template ? $c->content : '' ); ?></textarea></div>
				<details><summary><?php esc_html_e( 'Merge tags you can use', 'freesletter' ); ?></summary>
				<table class="freesletter-tags"><tbody>
				<?php foreach ( Renderer::tags() as $tag => $help ) : ?>
					<tr><td><code><?php echo esc_html( $tag ); ?></code></td><td><?php echo esc_html( $help ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table></details>
			</div>
		</div>
		<div class="freesletter-side">
			<div class="freesletter-card">
				<h2><?php esc_html_e( 'Send', 'freesletter' ); ?></h2>
				<p><button class="button" name="then" value="save"><?php esc_html_e( 'Save draft', 'freesletter' ); ?></button>
				<button class="button" name="then" value="preview" formtarget="_blank"><?php esc_html_e( 'Preview', 'freesletter' ); ?></button></p>
				<p><label for="fl-test"><?php esc_html_e( 'Send a test to', 'freesletter' ); ?></label>
				<input id="fl-test" type="email" name="test_email" class="widefat" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>"></p>
				<p><button class="button" name="then" value="test"><?php esc_html_e( 'Save and send test', 'freesletter' ); ?></button></p>
				<hr>
				<p><label for="fl-when"><?php esc_html_e( 'Send later at', 'freesletter' ); ?></label>
				<input id="fl-when" type="datetime-local" name="when" class="widefat">
				<span class="description"><?php echo esc_html( wp_timezone_string() ); ?></span></p>
				<p><button class="button" name="then" value="schedule"><?php esc_html_e( 'Schedule', 'freesletter' ); ?></button></p>
				<p><button class="button button-primary button-large" name="then" value="send" data-confirm="<?php esc_attr_e( 'Send this campaign now to everyone in the audience?', 'freesletter' ); ?>"><?php esc_html_e( 'Send now', 'freesletter' ); ?></button></p>
				<?php if ( ! Settings::get( 'postal_address' ) ) : ?>
				<p class="freesletter-warning"><?php esc_html_e( 'Your postal address is empty. Many countries require it in marketing email. Add it in the settings.', 'freesletter' ); ?></p>
				<?php endif; ?>
			</div>
			<div class="freesletter-card" id="fl-audience">
				<h2><?php esc_html_e( 'Audience', 'freesletter' ); ?></h2>
				<p class="freesletter-count" role="status"><strong><?php echo esc_html( number_format_i18n( Segments::count( $c->audience ) ) ); ?></strong> <?php esc_html_e( 'confirmed subscribers match', 'freesletter' ); ?></p>
				<fieldset><legend><?php esc_html_e( 'Lists (none ticked: all)', 'freesletter' ); ?></legend><?php Admin::list_boxes( 'audience[lists]', $a['lists'] ); ?></fieldset>
				<p><label for="fl-after"><?php esc_html_e( 'Signed up from', 'freesletter' ); ?></label> <input id="fl-after" type="date" name="audience[signed_after]" value="<?php echo esc_attr( $a['signed_after'] ); ?>"></p>
				<p><label for="fl-before"><?php esc_html_e( 'Signed up until', 'freesletter' ); ?></label> <input id="fl-before" type="date" name="audience[signed_before]" value="<?php echo esc_attr( $a['signed_before'] ); ?>"></p>
				<p><label for="fl-clicks"><?php esc_html_e( 'Clicks', 'freesletter' ); ?></label>
				<?php
				self::select(
					'audience[clicks]',
					'fl-clicks',
					$a['clicks'],
					array(
						''            => __( 'Any', 'freesletter' ),
						'clicked'     => __( 'Clicked a link', 'freesletter' ),
						'not_clicked' => __( 'Did not click a link', 'freesletter' ),
					)
				);
				?>
				</p>
				<p><label for="fl-clicks-days"><?php esc_html_e( 'Look back this many days (0: ever)', 'freesletter' ); ?></label> <input id="fl-clicks-days" type="number" min="0" class="small-text" name="audience[clicks_days]" value="<?php echo (int) $a['clicks_days']; ?>"></p>
				<?php if ( Plugin::has_woo() ) : ?>
				<p><label for="fl-orders"><?php esc_html_e( 'Orders', 'freesletter' ); ?></label>
					<?php
					self::select(
						'audience[orders]',
						'fl-orders',
						$a['orders'],
						array(
							''              => __( 'Any', 'freesletter' ),
							'customers'     => __( 'Has ordered', 'freesletter' ),
							'non_customers' => __( 'Has never ordered', 'freesletter' ),
							'lapsed'        => __( 'Has ordered, but not lately', 'freesletter' ),
						)
					);
					?>
				</p>
				<p><label for="fl-orders-days"><?php esc_html_e( '"Not lately": days without an order', 'freesletter' ); ?></label> <input id="fl-orders-days" type="number" min="0" class="small-text" name="audience[orders_days]" value="<?php echo (int) ( $a['orders_days'] ? $a['orders_days'] : 90 ); ?>"></p>
				<p><label for="fl-products"><?php esc_html_e( 'Bought one of these products (IDs)', 'freesletter' ); ?></label>
				<input type="text" id="fl-products" name="audience[products]" class="widefat" placeholder="12, 34" value="<?php echo esc_attr( implode( ', ', $a['products'] ) ); ?>"></p>
					<?php if ( 'yes' !== get_option( 'woocommerce_analytics_enabled', 'yes' ) ) : ?>
				<p class="freesletter-warning"><?php esc_html_e( 'WooCommerce Analytics is switched off, so order rules may use old data.', 'freesletter' ); ?></p>
					<?php endif; ?>
				<p><label for="fl-coupon"><?php esc_html_e( 'Coupon code for {coupon}', 'freesletter' ); ?></label>
				<input type="text" id="fl-coupon" name="coupon_code" class="widefat" value="<?php echo esc_attr( $c->coupon_code ); ?>">
				<span class="description"><?php esc_html_e( 'A code you created in WooCommerce. Empty: each reader sees their own signup coupon, if they have one.', 'freesletter' ); ?></span></p>
				<?php endif; ?>
			</div>
		</div>
	</form>
</div>
		<?php
	}

	/**
	 * Drop-down field.
	 *
	 * @param string $name    Name.
	 * @param string $id      Element id.
	 * @param string $current Current value.
	 * @param array  $options Options.
	 */
	public static function select( string $name, string $id, string $current, array $options ): void {
		echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '">';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Report for campaigns that were started or planned.
	 *
	 * @param object $c Campaign.
	 */
	private static function report( object $c ): void {
		$id       = (int) $c->id;
		$s        = Analytics::campaigns( array( $id ) )[ $id ];
		$links    = Analytics::links( $id );
		$failures = Analytics::failures( $id );
		$tiles    = array(
			array( __( 'Sent', 'freesletter' ), number_format_i18n( $s['sent'] ), number_format_i18n( $s['total'] ) . ' ' . __( 'in audience', 'freesletter' ) ),
			array( __( 'Waiting', 'freesletter' ), number_format_i18n( $s['pending'] ), '' ),
			array( __( 'Failed', 'freesletter' ), number_format_i18n( $s['failed'] ), '' ),
			array( __( 'Skipped', 'freesletter' ), number_format_i18n( $s['skipped'] ), __( 'left before sending', 'freesletter' ) ),
			array( __( 'Opened (approx.)', 'freesletter' ), Admin::percent( $s['opens'], $s['sent'] ), number_format_i18n( $s['opens'] ) ),
			array( __( 'Clicked', 'freesletter' ), Admin::percent( $s['clicks'], $s['sent'] ), number_format_i18n( $s['clicks'] ) ),
			array( __( 'Unsubscribed', 'freesletter' ), Admin::percent( $s['unsubscribes'], $s['sent'] ), number_format_i18n( $s['unsubscribes'] ) ),
			array( __( 'Orders', 'freesletter' ), number_format_i18n( $s['orders'] ), Admin::money( $s['revenue'] ) ),
		);
		?>
<div class="wrap freesletter">
	<h1><?php echo esc_html( $c->name ); ?> <span class="freesletter-status is-<?php echo esc_attr( $c->status ); ?>"><?php echo esc_html( Campaigns::status_labels()[ $c->status ] ); ?></span></h1>
	<p><?php echo esc_html( $c->subject ); ?><br><span class="description"><?php echo esc_html( Admin::time( 'scheduled' === $c->status ? $c->scheduled_at : $c->started_at ) ); ?></span></p>
		<?php if ( $c->status_note ) : ?>
	<div class="notice notice-error inline"><p><?php echo esc_html( $c->status_note ); ?></p></div>
		<?php endif; ?>
		<?php if ( 'sending' === $c->status && $s['pending'] && ! Queue::room_this_hour() ) : ?>
	<div class="notice notice-info inline"><p><?php esc_html_e( 'Waiting because your limit of emails per hour is reached. Sending continues by itself.', 'freesletter' ); ?></p></div>
		<?php endif; ?>
	<div class="freesletter-actions">
		<a class="button" target="_blank" href="<?php echo esc_url( self::preview_url( $id ) ); ?>"><?php esc_html_e( 'Preview', 'freesletter' ); ?></a>
		<?php
		if ( 'scheduled' === $c->status ) {
			Admin::button( 'campaign_unplan', $id, __( 'Back to draft', 'freesletter' ) );
		}
		if ( 'sending' === $c->status ) {
			Admin::button( 'campaign_pause', $id, __( 'Pause', 'freesletter' ), 'button button-primary' );
		}
		if ( 'paused' === $c->status ) {
			Admin::button( 'campaign_resume', $id, __( 'Resume', 'freesletter' ), 'button button-primary' );
			Admin::button( 'campaign_cancel', $id, __( 'Cancel the rest', 'freesletter' ), 'button', __( 'Stop for good? Everyone still waiting will not receive it.', 'freesletter' ) );
		}
		if ( 'sent' === $c->status && $s['failed'] ) {
			Admin::button( 'campaign_retry', $id, __( 'Try failed again', 'freesletter' ) );
		}
		Admin::button( 'campaign_duplicate', $id, __( 'Duplicate', 'freesletter' ) );
		?>
	</div>
	<div class="freesletter-tiles">
		<?php foreach ( $tiles as $tile ) : ?>
		<div class="freesletter-tile"><span><?php echo esc_html( $tile[0] ); ?></span><strong><?php echo esc_html( $tile[1] ); ?></strong><span><?php echo esc_html( $tile[2] ); ?></span></div>
		<?php endforeach; ?>
	</div>
	<p class="description"><?php esc_html_e( 'Opens are approximate: Apple Mail loads images for everyone, and other apps block them. Clicks are more reliable.', 'freesletter' ); ?></p>
		<?php if ( $links ) : ?>
	<div class="freesletter-card"><h2><?php esc_html_e( 'Links', 'freesletter' ); ?></h2>
	<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Link', 'freesletter' ); ?></th><th><?php esc_html_e( 'People', 'freesletter' ); ?></th><th><?php esc_html_e( 'Clicks', 'freesletter' ); ?></th></tr></thead><tbody>
			<?php foreach ( $links as $link ) : ?>
		<tr><td><?php echo esc_html( $link->url ); ?></td><td><?php echo (int) $link->people; ?></td><td><?php echo (int) $link->clicks; ?></td></tr>
			<?php endforeach; ?>
	</tbody></table></div>
		<?php endif; ?>
		<?php if ( $failures ) : ?>
	<div class="freesletter-card"><h2><?php esc_html_e( 'Problems', 'freesletter' ); ?></h2>
	<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Email', 'freesletter' ); ?></th><th><?php esc_html_e( 'Reason', 'freesletter' ); ?></th></tr></thead><tbody>
			<?php foreach ( $failures as $row ) : ?>
		<tr><td><?php echo esc_html( $row->email ?? __( '(deleted)', 'freesletter' ) ); ?></td><td><?php echo esc_html( $row->error ); ?></td></tr>
			<?php endforeach; ?>
	</tbody></table></div>
		<?php endif; ?>
</div>
		<?php
	}

	/**
	 * Address of the preview.
	 *
	 * @param int $id Campaign id.
	 */
	private static function preview_url( int $id ): string {
		return add_query_arg(
			array(
				'action'   => 'freesletter',
				'task'     => 'campaign_preview',
				'id'       => $id,
				'_wpnonce' => wp_create_nonce( 'freesletter_campaign_preview' . $id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Audience from the sent form.
	 */
	private static function posted_audience(): array {
		return Segments::sanitize( Admin::post_array( 'audience' ) );
	}

	/**
	 * Live count for the editor.
	 */
	public static function ajax_audience(): void {
		check_ajax_referer( 'freesletter_audience', 'nonce' );
		if ( ! current_user_can( Admin::CAP ) ) {
			wp_send_json_error( null, 403 );
		}
		wp_send_json_success( number_format_i18n( Segments::count( self::posted_audience() ) ) );
	}

	/**
	 * Save the editor and do what the pressed button says.
	 *
	 * @param int $id Campaign id.
	 */
	public static function save( int $id ): void {
		$template = Admin::post( 'template' );
		$field    = 'html' === $template ? 'html_content' : 'content';
		// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Nonce checked in dispatch(); Campaigns::save() filters the HTML by the user's rights.
		$content = isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) ? wp_unslash( $_POST[ $field ] ) : '';
		$data    = array(
			'name'        => Admin::post( 'name' ),
			'subject'     => Admin::post( 'subject' ),
			'preheader'   => Admin::post( 'preheader' ),
			'template'    => $template,
			'content'     => $content,
			'coupon_code' => Admin::post( 'coupon_code' ),
			'audience'    => self::posted_audience(),
		);
		$then    = Admin::post( 'then' );
		if ( 'preview' === $then ) {
			// Opens in a new tab and saves nothing, so the editor stays as it is.
			self::output( (object) $data );
		}
		$saved = Campaigns::save( $id, $data );
		if ( ! $saved ) {
			Admin::done( Admin::url( 'campaigns' ), __( 'This campaign can no longer be edited.', 'freesletter' ), 'error' );
		}
		$back     = Admin::url( 'campaigns', array( 'edit' => $saved ) );
		$campaign = Campaigns::find( $saved );

		if ( 'test' === $then ) {
			$email = Admin::post( 'test_email' );
			if ( ! is_email( $email ) ) {
				Admin::done( $back, __( 'Please enter a valid email address.', 'freesletter' ), 'error' );
			}
			if ( Campaigns::send_test( $campaign, $email ) ) {
				Admin::done( $back, __( 'Test sent.', 'freesletter' ) );
			}
			/* translators: %s: error message */
			Admin::done( $back, sprintf( __( 'The test could not be sent: %s', 'freesletter' ), \Freesletter\Mailer::$last_error ), 'error' );
		}
		if ( in_array( $then, array( 'send', 'schedule' ), true ) ) {
			if ( '' === $campaign->subject || '' === trim( $campaign->content ) ) {
				Admin::done( $back, __( 'Please add a subject and content first.', 'freesletter' ), 'error' );
			}
		}
		if ( 'schedule' === $then ) {
			$when = Admin::post( 'when' );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $when ) || strtotime( get_gmt_from_date( str_replace( 'T', ' ', $when ) ) . ' UTC' ) < time() ) {
				Admin::done( $back, __( 'Please choose a time in the future.', 'freesletter' ), 'error' );
			}
			Campaigns::schedule( $saved, $when );
			Admin::done( $back, __( 'Campaign scheduled.', 'freesletter' ) );
		}
		if ( 'send' === $then ) {
			if ( ! Segments::count( $campaign->audience ) ) {
				Admin::done( $back, __( 'Nobody matches this audience.', 'freesletter' ), 'error' );
			}
			$started = Campaigns::start( $saved );
			Admin::done( $back, $started ? __( 'Sending has started.', 'freesletter' ) : __( 'Sending could not start. Please try again.', 'freesletter' ), $started ? 'success' : 'error' );
		}
		Admin::done( $back, __( 'Draft saved.', 'freesletter' ) );
	}

	/**
	 * Preview a stored campaign.
	 *
	 * @param int $id Campaign id.
	 */
	public static function preview( int $id ): void {
		$campaign = Campaigns::find( $id );
		if ( ! $campaign ) {
			wp_die( esc_html__( 'This campaign does not exist.', 'freesletter' ), 404 );
		}
		self::output( $campaign );
	}

	/**
	 * Show the finished email. Scripts are blocked, as the HTML may come from elsewhere.
	 *
	 * @param object $campaign Campaign, stored or not.
	 */
	private static function output( object $campaign ): void {
		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'Content-Security-Policy: sandbox allow-popups; script-src \'none\'' );
		$reader = Campaigns::sample_reader( wp_get_current_user()->user_email );
		// phpcs:ignore WordPress.Security.EscapeOutput -- The email itself; scripts are blocked by the header above.
		echo Renderer::personalize( Campaigns::build( $campaign ), $reader, 0, $campaign->coupon_code ? $campaign->coupon_code : 'TEST-COUPON' );
		exit;
	}

	/**
	 * Pause.
	 *
	 * @param int $id Campaign id.
	 */
	public static function pause( int $id ): void {
		Campaigns::move( $id, array( 'sending' ), 'paused' );
		Admin::done( Admin::url( 'campaigns', array( 'edit' => $id ) ), __( 'Campaign paused.', 'freesletter' ) );
	}

	/**
	 * Resume.
	 *
	 * @param int $id Campaign id.
	 */
	public static function resume( int $id ): void {
		Campaigns::resume( $id );
		Admin::done( Admin::url( 'campaigns', array( 'edit' => $id ) ), __( 'Sending continues.', 'freesletter' ) );
	}

	/**
	 * Cancel a paused campaign.
	 *
	 * @param int $id Campaign id.
	 */
	public static function cancel( int $id ): void {
		Campaigns::move( $id, array( 'paused' ), 'cancelled', array( 'finished_at' => current_time( 'mysql', true ) ) );
		Admin::done( Admin::url( 'campaigns', array( 'edit' => $id ) ), __( 'Campaign cancelled.', 'freesletter' ) );
	}

	/**
	 * Turn a scheduled campaign back into a draft.
	 *
	 * @param int $id Campaign id.
	 */
	public static function unschedule( int $id ): void {
		Campaigns::move( $id, array( 'scheduled' ), 'draft', array( 'scheduled_at' => null ) );
		Admin::done( Admin::url( 'campaigns', array( 'edit' => $id ) ) );
	}

	/**
	 * Retry failed messages.
	 *
	 * @param int $id Campaign id.
	 */
	public static function retry( int $id ): void {
		$done = Campaigns::retry_failed( $id );
		Admin::done(
			Admin::url( 'campaigns', array( 'edit' => $id ) ),
			$done ? __( 'Failed messages will be tried again.', 'freesletter' ) : __( 'Nothing to try again. Interrupted messages are never repeated.', 'freesletter' ),
			$done ? 'success' : 'error'
		);
	}

	/**
	 * Duplicate.
	 *
	 * @param int $id Campaign id.
	 */
	public static function duplicate( int $id ): void {
		Admin::done( Admin::url( 'campaigns', array( 'edit' => Campaigns::duplicate( $id ) ) ), __( 'Campaign copied.', 'freesletter' ) );
	}

	/**
	 * Delete.
	 *
	 * @param int $id Campaign id.
	 */
	public static function delete( int $id ): void {
		$campaign = Campaigns::find( $id );
		if ( $campaign && 'sending' !== $campaign->status ) {
			Campaigns::delete( $id );
		}
		Admin::done( Admin::url( 'campaigns' ), __( 'Campaign deleted.', 'freesletter' ) );
	}
}
