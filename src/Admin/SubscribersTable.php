<?php
/**
 * Table of subscribers.
 *
 * @package Freesletter
 */

namespace Freesletter\Admin;

use Freesletter\Lists;
use Freesletter\Subscribers;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Uses the standard WordPress table.
 */
final class SubscribersTable extends \WP_List_Table {

	/**
	 * Set up.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'subscriber',
				'plural'   => 'subscribers',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox">',
			'email'      => __( 'Email', 'freesletter' ),
			'name'       => __( 'Name', 'freesletter' ),
			'status'     => __( 'Status', 'freesletter' ),
			'lists'      => __( 'Lists', 'freesletter' ),
			'source'     => __( 'Source', 'freesletter' ),
			'created_at' => __( 'Signed up', 'freesletter' ),
		);
	}

	/**
	 * Sortable columns.
	 */
	protected function get_sortable_columns() {
		return array(
			'email'      => array( 'email', false ),
			'status'     => array( 'status', false ),
			'created_at' => array( 'created_at', true ),
		);
	}

	/**
	 * Bulk actions.
	 */
	protected function get_bulk_actions() {
		$actions = array(
			'resend'      => __( 'Send confirmation email', 'freesletter' ),
			'unsubscribe' => __( 'Unsubscribe', 'freesletter' ),
			'bounced'     => __( 'Mark as bounced', 'freesletter' ),
			'delete'      => __( 'Delete', 'freesletter' ),
		);
		foreach ( Lists::all() as $list ) {
			/* translators: %s: list name */
			$actions[ 'add_' . $list->id ] = sprintf( __( 'Add to list: %s', 'freesletter' ), $list->name );
			/* translators: %s: list name */
			$actions[ 'remove_' . $list->id ] = sprintf( __( 'Remove from list: %s', 'freesletter' ), $list->name );
		}
		return $actions;
	}

	/**
	 * Status links above the table.
	 */
	protected function get_views() {
		$counts  = Subscribers::counts();
		$current = Admin::query( 'status' );
		$views   = array( '' => array( __( 'All', 'freesletter' ), array_sum( $counts ) ) );
		foreach ( Subscribers::status_labels() as $status => $label ) {
			$views[ $status ] = array( $label, $counts[ $status ] );
		}
		$out = array();
		foreach ( $views as $status => $view ) {
			$out[ $status ? $status : 'all' ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( Admin::url( 'subscribers', $status ? array( 'status' => $status ) : array() ) ),
				$current === $status ? ' class="current" aria-current="page"' : '',
				esc_html( $view[0] ),
				esc_html( number_format_i18n( $view[1] ) )
			);
		}
		return $out;
	}

	/**
	 * List filter.
	 *
	 * @param string $which 'top' or 'bottom'.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$options = array( '' => __( 'All lists', 'freesletter' ) ) + wp_list_pluck( Lists::all(), 'name', 'id' );
		echo '<div class="alignleft actions"><label class="screen-reader-text" for="fl-filter-list">' . esc_html__( 'Filter by list', 'freesletter' ) . '</label>';
		CampaignsPage::select( 'list', 'fl-filter-list', Admin::query( 'list' ), $options );
		submit_button( __( 'Filter', 'freesletter' ), '', '', false );
		echo '</div>';
	}

	/**
	 * Load rows.
	 */
	public function prepare_items() {
		$per_page = $this->get_items_per_page( 'freesletter_subscribers_per_page', 20 );

		list( $this->items, $total ) = Subscribers::query(
			array(
				'search'  => Admin::query( 's' ),
				'status'  => Admin::query( 'status' ),
				'list'    => (int) Admin::query( 'list' ),
				'orderby' => Admin::query( 'orderby' ),
				'order'   => Admin::query( 'order' ),
				'limit'   => $per_page,
				'offset'  => ( $this->get_pagenum() - 1 ) * $per_page,
			)
		);
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Checkbox.
	 *
	 * @param object $item Row.
	 */
	protected function column_cb( $item ) {
		/* translators: %s: email address */
		return sprintf( '<input type="checkbox" name="subscribers[]" value="%d" aria-label="%s">', (int) $item->id, esc_attr( sprintf( __( 'Select %s', 'freesletter' ), $item->email ) ) );
	}

	/**
	 * Email with an edit link.
	 *
	 * @param object $item Row.
	 */
	protected function column_email( $item ) {
		$url = esc_url( Admin::url( 'subscribers', array( 'edit' => $item->id ) ) );
		return sprintf( '<a class="row-title" href="%s">%s</a>', $url, esc_html( $item->email ) ) . $this->row_actions( array( 'edit' => sprintf( '<a href="%s">%s</a>', $url, esc_html__( 'Edit', 'freesletter' ) ) ) );
	}

	/**
	 * Other columns.
	 *
	 * @param object $item   Row.
	 * @param string $column Column.
	 */
	protected function column_default( $item, $column ) {
		static $names = null;
		switch ( $column ) {
			case 'name':
				return esc_html( trim( $item->first_name . ' ' . $item->last_name ) );
			case 'status':
				return '<span class="freesletter-status is-' . esc_attr( $item->status ) . '">' . esc_html( Subscribers::status_labels()[ $item->status ] ) . '</span>';
			case 'lists':
				$names = $names ?? wp_list_pluck( Lists::all(), 'name', 'id' );
				return esc_html( implode( ', ', array_intersect_key( $names, array_flip( Subscribers::list_ids( (int) $item->id ) ) ) ) );
			case 'created_at':
				return esc_html( Admin::time( $item->created_at ) );
			default:
				return esc_html( $item->$column );
		}
	}

	/**
	 * Empty table.
	 */
	public function no_items() {
		esc_html_e( 'No subscribers found.', 'freesletter' );
	}
}
