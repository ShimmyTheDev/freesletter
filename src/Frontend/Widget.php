<?php
/**
 * Classic widget.
 *
 * @package Freesletter
 */

namespace Freesletter\Frontend;

use Freesletter\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Signup form for themes with widget areas.
 */
final class Widget extends \WP_Widget {

	/**
	 * Set up.
	 */
	public function __construct() {
		parent::__construct( 'freesletter', __( 'Newsletter signup (Freesletter)', 'freesletter' ) );
	}

	/**
	 * Show the widget.
	 *
	 * @param array $args     Theme markup.
	 * @param array $instance Settings.
	 */
	public function widget( $args, $instance ) {
		$title = $instance['title'] ?? Settings::get( 'form_heading' );
		// phpcs:disable WordPress.Security.EscapeOutput -- Theme markup, and a form that escapes itself.
		echo $args['before_widget'];
		if ( $title ) {
			echo $args['before_title'] . esc_html( $title ) . $args['after_title'];
		}
		echo SignupForm::html(
			array(
				'heading' => '',
				'source'  => 'widget',
			)
		);
		echo $args['after_widget'];
		// phpcs:enable
	}

	/**
	 * Settings form.
	 *
	 * @param array $instance Settings.
	 */
	public function form( $instance ) {
		printf(
			'<p><label for="%1$s">%2$s</label> <input class="widefat" id="%1$s" name="%3$s" value="%4$s"></p>',
			esc_attr( $this->get_field_id( 'title' ) ),
			esc_html__( 'Title', 'freesletter' ),
			esc_attr( $this->get_field_name( 'title' ) ),
			esc_attr( $instance['title'] ?? Settings::get( 'form_heading' ) )
		);
	}

	/**
	 * Clean settings.
	 *
	 * @param array $new_instance New values.
	 * @param array $old_instance Old values.
	 */
	public function update( $new_instance, $old_instance ) {
		return array( 'title' => sanitize_text_field( $new_instance['title'] ?? '' ) );
	}
}
