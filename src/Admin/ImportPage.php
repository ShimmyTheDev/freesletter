<?php
/**
 * Import and export screen.
 *
 * @package Freesletter
 */

namespace Freesletter\Admin;

use Freesletter\Importer;
use Freesletter\Lists;
use Freesletter\Subscribers;

defined( 'ABSPATH' ) || exit;

/**
 * CSV files in and out.
 */
final class ImportPage {

	/**
	 * Show the page.
	 */
	public static function show(): void {
		$post = admin_url( 'admin-post.php' );
		?>
<div class="wrap freesletter">
	<h1><?php esc_html_e( 'Import and export', 'freesletter' ); ?></h1>
	<form method="post" action="<?php echo esc_url( $post ); ?>" enctype="multipart/form-data" class="freesletter-card">
		<h2><?php esc_html_e( 'Import subscribers', 'freesletter' ); ?></h2>
		<?php Admin::fields( 'import' ); ?>
		<p><label for="fl-file"><?php esc_html_e( 'CSV file', 'freesletter' ); ?></label><br><input id="fl-file" type="file" name="file" accept=".csv,.txt" required><br>
		<span class="description"><?php esc_html_e( 'The first row needs a column named "email". "first_name" and "last_name" are optional.', 'freesletter' ); ?></span></p>
		<fieldset><legend><?php esc_html_e( 'Add to lists', 'freesletter' ); ?></legend><?php Admin::list_boxes( 'lists', Lists::default_ids() ); ?></fieldset>
		<fieldset><legend><?php esc_html_e( 'Did these people agree to receive your newsletter?', 'freesletter' ); ?></legend>
			<label class="freesletter-box"><input type="radio" name="consent" value="ask" checked> <?php esc_html_e( 'Not sure: ask each of them to confirm by email first', 'freesletter' ); ?></label>
			<label class="freesletter-box"><input type="radio" name="consent" value="have"> <?php esc_html_e( 'Yes, and I can say how:', 'freesletter' ); ?></label>
			<label class="screen-reader-text" for="fl-consent"><?php esc_html_e( 'How they gave consent', 'freesletter' ); ?></label>
			<input type="text" id="fl-consent" class="regular-text" name="consent_source" placeholder="<?php esc_attr_e( 'e.g. signed up in our previous newsletter tool', 'freesletter' ); ?>">
		</fieldset>
		<p class="description"><?php esc_html_e( 'People who unsubscribed or bounced are never brought back by an import.', 'freesletter' ); ?></p>
		<p><button class="button button-primary"><?php esc_html_e( 'Import', 'freesletter' ); ?></button></p>
	</form>
	<form method="post" action="<?php echo esc_url( $post ); ?>" class="freesletter-card">
		<h2><?php esc_html_e( 'Export subscribers', 'freesletter' ); ?></h2>
		<?php Admin::fields( 'export' ); ?>
		<p><label for="fl-export-status"><?php esc_html_e( 'Status', 'freesletter' ); ?></label> <?php CampaignsPage::select( 'status', 'fl-export-status', '', array( '' => __( 'All', 'freesletter' ) ) + Subscribers::status_labels() ); ?>
		<label for="fl-export-list"><?php esc_html_e( 'List', 'freesletter' ); ?></label> <?php CampaignsPage::select( 'list', 'fl-export-list', '', array( '' => __( 'All lists', 'freesletter' ) ) + wp_list_pluck( Lists::all(), 'name', 'id' ) ); ?></p>
		<p><button class="button"><?php esc_html_e( 'Download CSV', 'freesletter' ); ?></button></p>
	</form>
</div>
		<?php
	}

	/**
	 * Run an import.
	 */
	public static function import(): void {
		$back    = Admin::url( 'import' );
		$consent = 'have' === Admin::post( 'consent' ) ? Admin::post( 'consent_source' ) : '';
		if ( 'have' === Admin::post( 'consent' ) && '' === $consent ) {
			Admin::done( $back, __( 'Please say how these people gave consent.', 'freesletter' ), 'error' );
		}
		// phpcs:ignore WordPress.Security -- Nonce checked in dispatch(); the path is made by PHP and verified here.
		$file = $_FILES['file']['tmp_name'] ?? '';
		if ( ! is_string( $file ) || ! is_uploaded_file( $file ) ) {
			Admin::done( $back, __( 'Please choose a file.', 'freesletter' ), 'error' );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions -- Large files.
		}
		$result = Importer::import( $file, Lists::valid_ids( Admin::post_array( 'lists' ) ), $consent );
		if ( is_wp_error( $result ) ) {
			Admin::done( $back, $result->get_error_message(), 'error' );
		}
		Admin::done(
			$back,
			sprintf(
				/* translators: 1: added, 2: updated, 3: skipped, 4: invalid */
				__( 'Import finished. Added: %1$d. Added to more lists: %2$d. Skipped: %3$d. Invalid: %4$d.', 'freesletter' ),
				$result['added'],
				$result['updated'],
				$result['skipped'],
				$result['invalid']
			)
		);
	}

	/**
	 * Download the export.
	 */
	public static function export(): void {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="subscribers-' . wp_date( 'Y-m-d' ) . '.csv"' );
		$status = Admin::post( 'status' );
		Importer::export(
			fopen( 'php://output', 'w' ), // phpcs:ignore WordPress.WP.AlternativeFunctions -- Streams the download.
			array(
				'status' => in_array( $status, Subscribers::STATUSES, true ) ? $status : '',
				'list'   => (int) Admin::post( 'list' ),
			)
		);
		exit;
	}
}
