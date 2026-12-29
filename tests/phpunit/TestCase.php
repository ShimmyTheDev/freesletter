<?php
namespace Freesletter\Tests;

use Freesletter\Campaigns;
use Freesletter\Lists;
use Freesletter\Schema;
use Freesletter\Settings;
use Freesletter\Subscribers;

abstract class TestCase extends \WP_UnitTestCase {

	/** @var array[] Emails sent: to, subject, message, headers. */
	protected array $mail = array();

	/** @var callable|null Decides whether a message is accepted. */
	protected $accept = null;

	public function set_up() {
		parent::set_up();
		global $wpdb;
		foreach ( Schema::tables() as $table ) {
			$wpdb->query( 'DELETE FROM ' . Schema::table( $table ) );
		}
		delete_option( Settings::OPTION );
		delete_option( 'freesletter_alert' );
		Lists::save( 0, 'Newsletter', '', true );
		as_unschedule_all_actions( '', array(), 'freesletter' );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
		add_filter(
			'pre_wp_mail',
			function ( $done, $atts ) {
				$ok = $this->accept ? ( $this->accept )( $atts ) : true;
				if ( $ok ) {
					$this->mail[] = $atts;
				} else {
					do_action( 'wp_mail_failed', new \WP_Error( 'wp_mail_failed', 'SMTP down' ) );
				}
				return $ok;
			},
			10,
			2
		);
	}

	protected function confirmed( string $email, array $lists = array() ): object {
		$id = Subscribers::admin_save(
			0,
			array(
				'email'          => $email,
				'first_name'     => ucfirst( strtok( $email, '@' ) ),
				'last_name'      => '',
				'status'         => 'confirmed',
				'consent_source' => 'test',
				'lists'          => $lists ? $lists : Lists::default_ids(),
			)
		);
		return Subscribers::find( $id );
	}

	protected function campaign( array $data = array() ): int {
		wp_set_current_user( 1 );
		return Campaigns::save(
			0,
			$data + array(
				'subject'  => 'News for {first_name|you}',
				'template' => 'announcement',
				'content'  => '<p>Hello {first_name|there}</p><p><a href="https://example.com/a?x=1&amp;y=2">Go</a></p>',
			)
		);
	}

	protected function queue_counts( int $id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) n FROM %i WHERE campaign_id = %d GROUP BY status', Schema::table( 'queue' ), $id ) );
		return array_map( 'intval', wp_list_pluck( $rows, 'n', 'status' ) );
	}

	protected function need_woo(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
	}
}
