<?php
namespace Freesletter\Tests;

use Freesletter\Campaigns;
use Freesletter\Queue;
use Freesletter\Renderer;
use Freesletter\Schema;
use Freesletter\Settings;
use Freesletter\Subscribers;

/**
 * A Polish site whose administrator uses the dashboard in English.
 */
class LanguageTest extends TestCase {

	private $switcher;

	public function set_up() {
		parent::set_up();
		// Works without the Polish WordPress files on the test machine.
		add_filter( 'get_available_languages', static fn( $all ) => array_merge( $all, array( 'pl_PL' ) ) );
		$this->switcher                = $GLOBALS['wp_locale_switcher'];
		$GLOBALS['wp_locale_switcher'] = new \WP_Locale_Switcher();
		$GLOBALS['wp_locale_switcher']->init();
		add_filter( 'locale', array( $this, 'polish' ), 5 );

		$admin = self::factory()->user->create( array( 'role' => 'administrator', 'locale' => 'en_US' ) );
		wp_set_current_user( $admin );
		set_current_screen( 'dashboard' );
		$this->assertSame( 'en_US', determine_locale() );
	}

	public function tear_down() {
		remove_filter( 'locale', array( $this, 'polish' ), 5 );
		remove_filter( 'locale', array( $GLOBALS['wp_locale_switcher'], 'filter_locale' ) );
		remove_filter( 'determine_locale', array( $GLOBALS['wp_locale_switcher'], 'filter_locale' ) );
		$GLOBALS['wp_locale_switcher'] = $this->switcher;
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function polish() {
		return 'pl_PL';
	}

	public function test_emails_use_the_language_of_the_site() {
		$reader = $this->confirmed( 'ola@example.com' );
		$admin  = get_current_user_id();
		$id     = $this->campaign(); // Changes the user.
		wp_set_current_user( $admin );
		$this->assertTrue( Campaigns::start( $id ) );
		Queue::run();
		$last = end( $this->mail );
		$this->assertStringContainsString( 'Wypisz się', $last['message'] );
		$this->assertStringContainsString( 'lang="pl-PL"', $last['message'] );
		$this->assertStringNotContainsString( 'Unsubscribe<', $last['message'] );

		$id = Subscribers::insert( 'new@example.com', array(), 'pending', 'x' );
		Subscribers::send_confirmation( is_object( $id ) ? (int) $id->id : (int) $id );
		$last = end( $this->mail );
		$this->assertSame( 'Potwierdź zapis do newslettera', $last['subject'] );
		$this->assertStringContainsString( 'Wypisz się', $last['message'] );

		$this->assertStringNotContainsString( 'Write your news', Renderer::starters()['announcement'] );
		$this->assertSame( 'en_US', determine_locale(), 'The dashboard stays in English.' );
		$this->assertSame( 'Unsubscribe', __( 'Unsubscribe', 'freesletter' ) );
	}

	public function test_unchanged_texts_are_not_stored() {
		Settings::save( array( 'confirm_subject' => Settings::get( 'confirm_subject' ), 'confirm_body' => str_replace( "\n", "\r\n", Settings::get( 'confirm_body' ) ), 'form_button' => 'Dołącz' ) );
		$this->assertSame( array( 'form_button' => 'Dołącz' ), get_option( Settings::OPTION ) );
	}

	public function test_update_forgets_english_defaults_but_keeps_own_texts() {
		update_option( Settings::OPTION, array( 'confirm_subject' => 'Please confirm your subscription', 'welcome_subject' => 'Cześć!', 'hourly_limit' => 50 ) );
		update_option( 'freesletter_db_version', 1 );
		Schema::maybe_upgrade();
		$this->assertSame( array( 'welcome_subject' => 'Cześć!', 'hourly_limit' => 50 ), get_option( Settings::OPTION ) );
		$this->assertSame( 'Potwierdź zapis do newslettera', Settings::get( 'confirm_subject' ) );
	}
}
