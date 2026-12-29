<?php
/**
 * Admin menu, assets, notices and form handling.
 *
 * @package Freesletter
 */

namespace Freesletter\Admin;

use Freesletter\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Entry point of the admin screens.
 */
final class Admin {

	public const CAP = 'freesletter_manage';

	/**
	 * Register hooks.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
		add_action( 'admin_post_freesletter', array( self::class, 'dispatch' ) );
		add_action( 'wp_ajax_freesletter_audience', array( CampaignsPage::class, 'ajax_audience' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FREESLETTER_FILE ), array( self::class, 'plugin_links' ) );
	}

	/**
	 * Add menu pages.
	 */
	public static function menu(): void {
		add_menu_page( 'Freesletter', 'Freesletter', self::CAP, 'freesletter', array( DashboardPage::class, 'show' ), 'dashicons-email-alt', 56 );
		add_submenu_page( 'freesletter', __( 'Overview', 'freesletter' ), __( 'Overview', 'freesletter' ), self::CAP, 'freesletter', array( DashboardPage::class, 'show' ) );
		add_submenu_page( 'freesletter', __( 'Campaigns', 'freesletter' ), __( 'Campaigns', 'freesletter' ), self::CAP, 'freesletter-campaigns', array( CampaignsPage::class, 'show' ) );
		$hook = add_submenu_page( 'freesletter', __( 'Subscribers', 'freesletter' ), __( 'Subscribers', 'freesletter' ), self::CAP, 'freesletter-subscribers', array( SubscribersPage::class, 'show' ) );
		add_action( 'load-' . $hook, array( SubscribersPage::class, 'load' ) );
		add_submenu_page( 'freesletter', __( 'Lists', 'freesletter' ), __( 'Lists', 'freesletter' ), self::CAP, 'freesletter-lists', array( ListsPage::class, 'show' ) );
		add_submenu_page( 'freesletter', __( 'Import and export', 'freesletter' ), __( 'Import and export', 'freesletter' ), self::CAP, 'freesletter-import', array( ImportPage::class, 'show' ) );
		add_submenu_page( 'freesletter', __( 'Settings', 'freesletter' ), __( 'Settings', 'freesletter' ), 'manage_options', 'freesletter-settings', array( SettingsPage::class, 'show' ) );
	}

	/**
	 * Load styles and scripts on our own pages only.
	 *
	 * @param string $hook Page hook.
	 */
	public static function assets( $hook ): void {
		if ( ! str_contains( $hook, 'freesletter' ) ) {
			return;
		}
		wp_enqueue_style( 'freesletter-admin', FREESLETTER_URL . 'assets/admin.css', array(), FREESLETTER_VERSION );
		wp_enqueue_script( 'freesletter-admin', FREESLETTER_URL . 'assets/admin.js', array( 'jquery' ), FREESLETTER_VERSION, true );
		wp_localize_script(
			'freesletter-admin',
			'freesletterAdmin',
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'freesletter_audience' ),
				'copied'  => __( 'Copied', 'freesletter' ),
				'replace' => __( 'Replace the current content with the starting text of this template?', 'freesletter' ),
			)
		);
		if ( str_contains( $hook, 'settings' ) ) {
			wp_enqueue_media();
		}
	}

	/**
	 * Address of one of our pages.
	 *
	 * @param string $page Page without prefix; '' for the overview.
	 * @param array  $args Query arguments.
	 */
	public static function url( string $page = '', array $args = array() ): string {
		return add_query_arg( array( 'page' => 'freesletter' . ( $page ? '-' . $page : '' ) ) + array_map( 'rawurlencode', array_map( 'strval', $args ) ), admin_url( 'admin.php' ) );
	}

	/**
	 * Hidden fields that send a form to dispatch().
	 *
	 * @param string $task Task name.
	 * @param int    $id   Object id.
	 */
	public static function fields( string $task, int $id = 0 ): void {
		echo '<input type="hidden" name="action" value="freesletter"><input type="hidden" name="task" value="' . esc_attr( $task ) . '"><input type="hidden" name="id" value="' . (int) $id . '">';
		wp_nonce_field( 'freesletter_' . $task . $id );
	}

	/**
	 * Small form with one button.
	 *
	 * @param string $task    Task name.
	 * @param int    $id      Object id.
	 * @param string $label   Button text.
	 * @param string $css     Button class.
	 * @param string $confirm Question to ask first.
	 */
	public static function button( string $task, int $id, string $label, string $css = 'button', string $confirm = '' ): void {
		echo '<form class="freesletter-inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>';
		self::fields( $task, $id );
		echo '<button class="' . esc_attr( $css ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Handle every form of the plugin: check rights and nonce, then run the task.
	 */
	public static function dispatch(): void {
		$tasks = array(
			'campaign_save'      => array( CampaignsPage::class, 'save' ),
			'campaign_pause'     => array( CampaignsPage::class, 'pause' ),
			'campaign_resume'    => array( CampaignsPage::class, 'resume' ),
			'campaign_cancel'    => array( CampaignsPage::class, 'cancel' ),
			'campaign_unplan'    => array( CampaignsPage::class, 'unschedule' ),
			'campaign_retry'     => array( CampaignsPage::class, 'retry' ),
			'campaign_duplicate' => array( CampaignsPage::class, 'duplicate' ),
			'campaign_delete'    => array( CampaignsPage::class, 'delete' ),
			'campaign_preview'   => array( CampaignsPage::class, 'preview' ),
			'subscriber_save'    => array( SubscribersPage::class, 'save' ),
			'subscriber_delete'  => array( SubscribersPage::class, 'delete' ),
			'subscriber_resend'  => array( SubscribersPage::class, 'resend' ),
			'list_save'          => array( ListsPage::class, 'save' ),
			'list_delete'        => array( ListsPage::class, 'delete' ),
			'import'             => array( ImportPage::class, 'import' ),
			'export'             => array( ImportPage::class, 'export' ),
			'settings_save'      => array( SettingsPage::class, 'save' ),
			'settings_test'      => array( SettingsPage::class, 'test_email' ),
			'alert_dismiss'      => array( self::class, 'dismiss_alert' ),
		);
		$task  = isset( $_REQUEST['task'] ) ? sanitize_key( $_REQUEST['task'] ) : '';
		$id    = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;
		$cap   = str_starts_with( $task, 'settings_' ) ? 'manage_options' : self::CAP;
		if ( ! isset( $tasks[ $task ] ) || ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'freesletter' ), 403 );
		}
		check_admin_referer( 'freesletter_' . $task . $id );
		call_user_func( $tasks[ $task ], $id );
		exit;
	}

	/**
	 * Go back to a page with a message.
	 *
	 * @param string $url     Address.
	 * @param string $message Message.
	 * @param string $type    'success' or 'error'.
	 */
	public static function done( string $url, string $message = '', string $type = 'success' ): void {
		if ( $message ) {
			set_transient( 'freesletter_notice_' . get_current_user_id(), array( $type, $message ), MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Show messages and warnings.
	 */
	public static function notices(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$alert = get_option( 'freesletter_alert' );
		if ( $alert ) {
			echo '<div class="notice notice-error"><p><strong>Freesletter:</strong> ' . esc_html( $alert ) . '</p><div style="margin-bottom:10px"><a class="button" href="' . esc_url( self::url( 'campaigns' ) ) . '">' . esc_html__( 'Open campaigns', 'freesletter' ) . '</a> ';
			self::button( 'alert_dismiss', 0, __( 'Dismiss', 'freesletter' ) );
			echo '</div></div>';
		}
		if ( ! str_contains( (string) get_current_screen()->id, 'freesletter' ) ) {
			return;
		}
		$key    = 'freesletter_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( $notice ) {
			delete_transient( $key );
			echo '<div class="notice is-dismissible notice-' . esc_attr( $notice[0] ) . '"><p>' . esc_html( $notice[1] ) . '</p></div>';
		}
	}

	/**
	 * Hide the paused-campaign warning.
	 */
	public static function dismiss_alert(): void {
		delete_option( 'freesletter_alert' );
		self::done( self::url( 'campaigns' ) );
	}

	/**
	 * Links on the Plugins screen.
	 *
	 * @param array $links Links.
	 */
	public static function plugin_links( $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'freesletter' ) . '</a>' );
		return $links;
	}

	/**
	 * A UTC database time in the site's own format.
	 *
	 * @param string|null $gmt Time.
	 */
	public static function time( ?string $gmt ): string {
		return $gmt ? get_date_from_gmt( $gmt, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '';
	}

	/**
	 * Money in the shop's format.
	 *
	 * @param float $amount Amount.
	 */
	public static function money( float $amount ): string {
		return Plugin::has_woo() ? html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' ) : number_format_i18n( $amount, 2 );
	}

	/**
	 * Share as a percentage.
	 *
	 * @param int $part  Part.
	 * @param int $whole Whole.
	 */
	public static function percent( int $part, int $whole ): string {
		return $whole ? number_format_i18n( 100 * $part / $whole, 1 ) . '%' : '-';
	}

	/**
	 * List checkboxes.
	 *
	 * @param string $name    Field name.
	 * @param array  $checked Checked ids.
	 */
	public static function list_boxes( string $name, array $checked ): void {
		foreach ( \Freesletter\Lists::all() as $list ) {
			printf(
				'<label class="freesletter-box"><input type="checkbox" name="%s[]" value="%d"%s> %s <span class="description">(%s)</span></label>',
				esc_attr( $name ),
				(int) $list->id,
				checked( in_array( (int) $list->id, $checked, true ), true, false ),
				esc_html( $list->name ),
				esc_html( number_format_i18n( $list->subscribers ) )
			);
		}
	}

	/**
	 * One text value from the sent form. dispatch() has checked the nonce.
	 *
	 * @param string $key       Field name.
	 * @param bool   $multiline Keep line breaks.
	 */
	public static function post( string $key, bool $multiline = false ): string {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Checked in dispatch(); cleaned below.
		$value = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';
		// phpcs:enable
		return $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}

	/**
	 * One list of values from the sent form.
	 *
	 * @param string $key Field name.
	 */
	public static function post_array( string $key ): array {
		// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Checked in dispatch(); cleaned by map_deep().
		return isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ? map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_text_field' ) : array();
	}

	/**
	 * One value from the address of an admin page. Only used to choose what to show.
	 *
	 * @param string $key Name.
	 */
	public static function query( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification -- Read-only.
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
	}
}
