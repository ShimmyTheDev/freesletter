<?php
/**
 * Lists screen.
 *
 * @package Freesletter
 */

namespace Freesletter\Admin;

use Freesletter\Lists;

defined( 'ABSPATH' ) || exit;

/**
 * Create, change and delete lists.
 */
final class ListsPage {

	/**
	 * Show the page.
	 */
	public static function show(): void {
		$lists   = Lists::all();
		$editing = null;
		foreach ( $lists as $list ) {
			if ( (int) Admin::query( 'edit' ) === (int) $list->id ) {
				$editing = $list;
			}
		}
		?>
<div class="wrap freesletter">
	<h1><?php esc_html_e( 'Lists', 'freesletter' ); ?></h1>
	<table class="widefat striped"><thead><tr><th>ID</th><th><?php esc_html_e( 'Name', 'freesletter' ); ?></th><th><?php esc_html_e( 'Confirmed subscribers', 'freesletter' ); ?></th><th><?php esc_html_e( 'Visible to visitors', 'freesletter' ); ?></th><th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'freesletter' ); ?></span></th></tr></thead><tbody>
		<?php foreach ( $lists as $list ) : ?>
		<tr><td><?php echo (int) $list->id; ?></td><td><a class="row-title" href="<?php echo esc_url( Admin::url( 'lists', array( 'edit' => $list->id ) ) ); ?>"><?php echo esc_html( $list->name ); ?></a><br><span class="description"><?php echo esc_html( $list->description ); ?></span></td>
		<td><a href="<?php echo esc_url( Admin::url( 'subscribers', array( 'list' => $list->id ) ) ); ?>"><?php echo esc_html( number_format_i18n( $list->subscribers ) ); ?></a></td>
		<td><?php echo esc_html( $list->is_public ? __( 'Yes', 'freesletter' ) : __( 'No', 'freesletter' ) ); ?></td>
		<td><?php Admin::button( 'list_delete', (int) $list->id, __( 'Delete', 'freesletter' ), 'button button-small button-link-delete', __( 'Delete this list? Its subscribers are kept.', 'freesletter' ) ); ?></td></tr>
		<?php endforeach; ?>
	</tbody></table>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="freesletter-card">
		<h2><?php echo esc_html( $editing ? __( 'Edit list', 'freesletter' ) : __( 'Add a list', 'freesletter' ) ); ?></h2>
		<?php Admin::fields( 'list_save', $editing ? (int) $editing->id : 0 ); ?>
		<p><label for="fl-list-name"><?php esc_html_e( 'Name', 'freesletter' ); ?></label><br><input type="text" id="fl-list-name" class="regular-text" name="name" maxlength="190" required value="<?php echo esc_attr( $editing->name ?? '' ); ?>"></p>
		<p><label for="fl-list-text"><?php esc_html_e( 'Description', 'freesletter' ); ?></label><br><input type="text" id="fl-list-text" class="large-text" name="description" value="<?php echo esc_attr( $editing->description ?? '' ); ?>"></p>
		<p><label><input type="checkbox" name="is_public" value="1"<?php checked( (bool) ( $editing->is_public ?? true ) ); ?>> <?php esc_html_e( 'Visitors can see and choose this list', 'freesletter' ); ?></label></p>
		<p><button class="button button-primary"><?php esc_html_e( 'Save', 'freesletter' ); ?></button></p>
	</form>
</div>
		<?php
	}

	/**
	 * Save.
	 *
	 * @param int $id List id, 0 for new.
	 */
	public static function save( int $id ): void {
		$name = Admin::post( 'name' );
		if ( '' === $name ) {
			Admin::done( Admin::url( 'lists' ), __( 'Please enter a name.', 'freesletter' ), 'error' );
		}
		Lists::save( $id, $name, Admin::post( 'description' ), '1' === Admin::post( 'is_public' ) );
		Admin::done( Admin::url( 'lists' ), __( 'List saved.', 'freesletter' ) );
	}

	/**
	 * Delete.
	 *
	 * @param int $id List id.
	 */
	public static function delete( int $id ): void {
		if ( count( Lists::all() ) < 2 ) {
			Admin::done( Admin::url( 'lists' ), __( 'Keep at least one list.', 'freesletter' ), 'error' );
		}
		Lists::delete( $id );
		Admin::done( Admin::url( 'lists' ), __( 'List deleted.', 'freesletter' ) );
	}
}
