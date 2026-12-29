<?php
/**
 * Subscribers screen.
 *
 * @package Freesletter
 */

namespace Freesletter\Admin;

use Freesletter\Consent;
use Freesletter\Subscribers;

defined( 'ABSPATH' ) || exit;

/**
 * Table, bulk actions and the edit form.
 */
final class SubscribersPage {

	/**
	 * Before output: run bulk actions and add screen options.
	 */
	public static function load(): void {
		add_screen_option(
			'per_page',
			array(
				'default' => 20,
				'option'  => 'freesletter_subscribers_per_page',
			)
		);
		$table  = new SubscribersTable();
		$action = (string) $table->current_action();
		if ( ! $action || empty( $_GET['subscribers'] ) || ! current_user_can( Admin::CAP ) ) {
			return;
		}
		check_admin_referer( 'bulk-subscribers' );
		$ids  = array_map( 'absint', (array) $_GET['subscribers'] );
		$done = 0;
		foreach ( $ids as $id ) {
			$subscriber = Subscribers::find( $id );
			$done      += $subscriber && self::bulk( $action, $subscriber ) ? 1 : 0;
		}
		/* translators: %s: number of subscribers */
		Admin::done( Admin::url( 'subscribers' ), sprintf( _n( '%s subscriber changed.', '%s subscribers changed.', $done, 'freesletter' ), number_format_i18n( $done ) ) );
	}

	/**
	 * Apply one bulk action to one subscriber.
	 *
	 * @param string $action     Action.
	 * @param object $subscriber Subscriber.
	 */
	private static function bulk( string $action, object $subscriber ): bool {
		$id = (int) $subscriber->id;
		if ( preg_match( '/^(add|remove)_(\d+)$/', $action, $m ) ) {
			$lists = \Freesletter\Lists::valid_ids( array( (int) $m[2] ) );
			if ( 'add' === $m[1] ) {
				return in_array( $subscriber->status, array( 'pending', 'confirmed' ), true ) && Subscribers::add_lists( $id, $lists, 'confirmed' === $subscriber->status ? 'active' : 'pending' ) > 0;
			}
			Subscribers::remove_lists( $id, $lists );
			return true;
		}
		switch ( $action ) {
			case 'resend':
				return 'pending' === $subscriber->status && Subscribers::send_confirmation( $id );
			case 'unsubscribe':
				Subscribers::unsubscribe( $subscriber, 'admin' );
				return true;
			case 'bounced':
				Subscribers::mark_bounced( $id );
				return true;
			case 'delete':
				Subscribers::delete( $id );
				return true;
		}
		return false;
	}

	/**
	 * Show the table or the edit form.
	 */
	public static function show(): void {
		$edit = Admin::query( 'edit' );
		if ( '' !== $edit ) {
			self::form( 'new' === $edit ? null : Subscribers::find( (int) $edit ) );
			return;
		}
		$table = new SubscribersTable();
		$table->prepare_items();
		?>
<div class="wrap freesletter">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Subscribers', 'freesletter' ); ?></h1>
	<a class="page-title-action" href="<?php echo esc_url( Admin::url( 'subscribers', array( 'edit' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add subscriber', 'freesletter' ); ?></a>
	<a class="page-title-action" href="<?php echo esc_url( Admin::url( 'import' ) ); ?>"><?php esc_html_e( 'Import and export', 'freesletter' ); ?></a>
	<hr class="wp-header-end">
		<?php $table->views(); ?>
	<form method="get">
		<input type="hidden" name="page" value="freesletter-subscribers">
		<input type="hidden" name="status" value="<?php echo esc_attr( Admin::query( 'status' ) ); ?>">
		<?php
		$table->search_box( __( 'Search', 'freesletter' ), 'freesletter' );
		$table->display();
		?>
	</form>
</div>
		<?php
	}

	/**
	 * Edit form.
	 *
	 * @param object|null $s Subscriber, or null for a new one.
	 */
	private static function form( ?object $s ): void {
		$id = $s ? (int) $s->id : 0;
		?>
<div class="wrap freesletter">
	<h1><?php echo esc_html( $s ? $s->email : __( 'Add subscriber', 'freesletter' ) ); ?></h1>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="freesletter-card">
		<?php Admin::fields( 'subscriber_save', $id ); ?>
		<table class="form-table"><tbody>
			<tr><th><label for="fl-email"><?php esc_html_e( 'Email', 'freesletter' ); ?></label></th><td><input id="fl-email" class="regular-text" type="email" name="email" required value="<?php echo esc_attr( $s->email ?? '' ); ?>"></td></tr>
			<tr><th><label for="fl-first"><?php esc_html_e( 'First name', 'freesletter' ); ?></label></th><td><input type="text" id="fl-first" class="regular-text" name="first_name" value="<?php echo esc_attr( $s->first_name ?? '' ); ?>"></td></tr>
			<tr><th><label for="fl-last"><?php esc_html_e( 'Last name', 'freesletter' ); ?></label></th><td><input type="text" id="fl-last" class="regular-text" name="last_name" value="<?php echo esc_attr( $s->last_name ?? '' ); ?>"></td></tr>
			<tr><th><label for="fl-status"><?php esc_html_e( 'Status', 'freesletter' ); ?></label></th><td><?php CampaignsPage::select( 'status', 'fl-status', $s->status ?? 'pending', Subscribers::status_labels() ); ?>
				<p class="description"><?php esc_html_e( 'New subscribers added as "Pending" receive the confirmation email.', 'freesletter' ); ?></p></td></tr>
			<tr><th><label for="fl-consent"><?php esc_html_e( 'How they gave consent', 'freesletter' ); ?></label></th><td><input type="text" id="fl-consent" class="regular-text" name="consent_source" placeholder="<?php esc_attr_e( 'e.g. paper form at the shop, 3 May', 'freesletter' ); ?>">
				<p class="description"><?php esc_html_e( 'Required to mark someone as confirmed yourself.', 'freesletter' ); ?></p></td></tr>
			<tr><th><?php esc_html_e( 'Lists', 'freesletter' ); ?></th><td><?php Admin::list_boxes( 'lists', $s ? Subscribers::list_ids( $id ) : \Freesletter\Lists::default_ids() ); ?></td></tr>
		</tbody></table>
		<p><button class="button button-primary"><?php esc_html_e( 'Save', 'freesletter' ); ?></button></p>
	</form>
		<?php if ( $s ) : ?>
	<div>
			<?php
			if ( 'pending' === $s->status ) {
				Admin::button( 'subscriber_resend', $id, __( 'Send confirmation email', 'freesletter' ) );
			}
			Admin::button( 'subscriber_delete', $id, __( 'Delete', 'freesletter' ), 'button button-link-delete', __( 'Delete this subscriber and their consent record?', 'freesletter' ) );
			?>
	</div>
	<div class="freesletter-card"><h2><?php esc_html_e( 'Consent record', 'freesletter' ); ?></h2>
	<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Time', 'freesletter' ); ?></th><th><?php esc_html_e( 'Action', 'freesletter' ); ?></th><th><?php esc_html_e( 'Text', 'freesletter' ); ?></th><th><?php esc_html_e( 'Source', 'freesletter' ); ?></th><th><?php esc_html_e( 'IP address', 'freesletter' ); ?></th></tr></thead><tbody>
			<?php foreach ( Consent::for_subscriber( $id ) as $entry ) : ?>
		<tr><td><?php echo esc_html( Admin::time( $entry->created_at ) ); ?></td><td><?php echo esc_html( $entry->action ); ?></td><td><?php echo esc_html( $entry->consent_text ); ?></td><td><?php echo esc_html( $entry->source ); ?></td><td><?php echo esc_html( $entry->ip ); ?></td></tr>
			<?php endforeach; ?>
	</tbody></table></div>
		<?php endif; ?>
</div>
		<?php
	}

	/**
	 * Save the edit form.
	 *
	 * @param int $id Subscriber id, 0 for new.
	 */
	public static function save( int $id ): void {
		$status = Admin::post( 'status' );
		$saved  = Subscribers::admin_save(
			$id,
			array(
				'email'          => Admin::post( 'email' ),
				'first_name'     => Admin::post( 'first_name' ),
				'last_name'      => Admin::post( 'last_name' ),
				'status'         => $status,
				'consent_source' => Admin::post( 'consent_source' ),
				'lists'          => Admin::post_array( 'lists' ),
			)
		);
		if ( is_wp_error( $saved ) ) {
			Admin::done( Admin::url( 'subscribers', array( 'edit' => $id ? $id : 'new' ) ), $saved->get_error_message(), 'error' );
		}
		if ( ! $id && 'pending' === $status ) {
			Subscribers::send_confirmation( $saved );
		}
		Admin::done( Admin::url( 'subscribers', array( 'edit' => $saved ) ), __( 'Subscriber saved.', 'freesletter' ) );
	}

	/**
	 * Delete.
	 *
	 * @param int $id Subscriber id.
	 */
	public static function delete( int $id ): void {
		Subscribers::delete( $id );
		Admin::done( Admin::url( 'subscribers' ), __( 'Subscriber deleted.', 'freesletter' ) );
	}

	/**
	 * Send the confirmation email again.
	 *
	 * @param int $id Subscriber id.
	 */
	public static function resend( int $id ): void {
		$ok = Subscribers::send_confirmation( $id );
		Admin::done(
			Admin::url( 'subscribers', array( 'edit' => $id ) ),
			$ok ? __( 'Confirmation email sent.', 'freesletter' ) : __( 'Not sent. Wait two minutes between tries, and check the mail settings.', 'freesletter' ),
			$ok ? 'success' : 'error'
		);
	}
}
