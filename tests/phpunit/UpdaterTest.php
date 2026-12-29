<?php
namespace Freesletter\Tests;

use Freesletter\Settings;
use Freesletter\SystemInfo;

class UpdaterTest extends TestCase {

	private function github( $code, array $body ): void {
		delete_transient( 'freesletter_release' );
		add_filter(
			'pre_http_request',
			fn( $pre, $args, $url ) => str_contains( $url, 'api.github.com' ) ? array( 'response' => array( 'code' => $code ), 'body' => wp_json_encode( $body ), 'headers' => array(), 'cookies' => array() ) : $pre,
			10,
			3
		);
	}

	private function check() {
		return apply_filters( 'update_plugins_github.com', false, array( 'RequiresPHP' => '8.1' ), plugin_basename( FREESLETTER_FILE ), array() );
	}

	private function release( string $url ): array {
		return array( 'tag_name' => 'v9.1.0', 'body' => 'Notes', 'assets' => array( array( 'name' => 'freesletter.zip', 'browser_download_url' => $url ) ) );
	}

	public function test_offers_the_packaged_zip() {
		$url = 'https://github.com/' . FREESLETTER_REPO . '/releases/download/v9.1.0/freesletter.zip';
		$this->github( 200, $this->release( $url ) );
		$update = $this->check();
		$this->assertSame( array( '9.1.0', $url ), array( $update['version'], $update['package'] ) );
		$this->assertFalse( apply_filters( 'update_plugins_github.com', false, array(), 'other/other.php', array() ) );
		$info = apply_filters( 'plugins_api', false, 'plugin_information', (object) array( 'slug' => 'freesletter' ) );
		$this->assertSame( '9.1.0', $info->version );
	}

	public function test_ignores_foreign_packages_and_errors() {
		$this->github( 200, $this->release( 'https://evil.example/freesletter.zip' ) );
		$this->assertFalse( $this->check() );
		$this->github( 403, array() );
		$this->assertFalse( $this->check() );
	}

	public function test_settings_are_cleaned() {
		Settings::save( array( 'brand_color' => 'red;}', 'from_email' => 'nope', 'batch_size' => '-4', 'coupon_amount' => '7,5', 'unknown' => 'x', 'manager_roles' => array( 'editor', 'hacker' ) ) );
		$this->assertSame( '#2b5fd9', Settings::get( 'brand_color' ) );
		$this->assertSame( get_option( 'admin_email' ), Settings::get( 'from_email' ) );
		$this->assertSame( 1, Settings::get( 'batch_size' ) );
		$this->assertSame( 7.5, Settings::get( 'coupon_amount' ) );
		$this->assertNull( Settings::get( 'unknown' ) );
		$this->assertSame( array( 'editor' ), Settings::get( 'manager_roles' ) );
		$this->assertTrue( get_role( 'editor' )->has_cap( 'freesletter_manage' ) );
		$this->assertTrue( get_role( 'administrator' )->has_cap( 'freesletter_manage' ) );
	}

	public function test_system_info_has_no_private_data() {
		$this->confirmed( 'secret@person.example' );
		$text = SystemInfo::text();
		$this->assertStringContainsString( 'PHP: ' . PHP_VERSION, $text );
		foreach ( array( '@', 'example.org', Settings::secret(), DB_PASSWORD . ':' ) as $private ) {
			$this->assertStringNotContainsString( $private, $text );
		}
	}
}
