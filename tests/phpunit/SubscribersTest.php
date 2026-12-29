<?php
namespace Freesletter\Tests;

use Freesletter\Consent;
use Freesletter\Frontend\SignupForm;
use Freesletter\Importer;
use Freesletter\Lists;
use Freesletter\Privacy;
use Freesletter\Settings;
use Freesletter\Subscribers;

class SubscribersTest extends TestCase {

	private function form( array $input = array() ) {
		return SignupForm::handle( $input + array( 'email' => 'Anna@Example.com', 'consent' => '1', 'first_name' => 'Anna' ) );
	}

	public function test_signup_waits_for_confirmation_and_logs_consent() {
		$this->assertSame( Settings::get( 'success_message' ), $this->form() );
		$s = Subscribers::find_by_email( 'anna@example.com' );
		$this->assertSame( 'pending', $s->status );
		$this->assertCount( 1, $this->mail );
		$this->assertStringContainsString( $s->confirm_token, $this->mail[0]['message'] );
		$entry = Consent::for_subscriber( (int) $s->id )[0];
		$this->assertSame( Settings::get( 'consent_text' ), $entry->consent_text );
		$this->assertSame( '203.0.113.7', $entry->ip );

		Subscribers::confirm( $s );
		$this->assertSame( 'confirmed', Subscribers::find( (int) $s->id )->status );
		$this->assertSame( 'Welcome to Test Site', $this->mail[1]['subject'] );
		$this->assertSame( 1, (int) Lists::all()[0]->subscribers );
	}

	public function test_consent_is_required_and_ip_can_be_left_out() {
		$this->assertWPError( $this->form( array( 'consent' => '' ) ) );
		$this->assertNull( Subscribers::find_by_email( 'anna@example.com' ) );
		Settings::save( array( 'log_ip' => '' ) );
		$this->form();
		$this->assertSame( '', Consent::for_subscriber( (int) Subscribers::find_by_email( 'anna@example.com' )->id )[0]->ip );
	}

	public function test_bots_and_floods_are_stopped() {
		$this->form( array( 'website' => 'x' ) );
		$this->assertNull( Subscribers::find_by_email( 'anna@example.com' ) );
		Settings::save( array( 'rate_limit' => 2 ) );
		$this->form();
		$this->form( array( 'email' => 'b@example.com' ) );
		$this->assertSame( 'freesletter_rate', $this->form( array( 'email' => 'c@example.com' ) )->get_error_code() );
	}

	public function test_repeated_signup_does_not_flood_the_inbox_or_reveal_subscribers() {
		$first = $this->form();
		$this->assertSame( $first, $this->form() );
		$this->assertCount( 1, $this->mail );
		Subscribers::confirm( Subscribers::find_by_email( 'anna@example.com' ) );
		$this->mail = array();
		$this->assertSame( $first, $this->form() );
		$this->form();
		$this->assertCount( 1, $this->mail );
		$this->assertSame( 'You are already subscribed', $this->mail[0]['subject'] );
	}

	public function test_strangers_cannot_add_a_confirmed_person_to_another_list() {
		$s    = $this->confirmed( 'anna@example.com' );
		$list = Lists::save( 0, 'Offers', '', true );
		$this->form( array( 'lists' => array( (string) $list ) ) );
		$this->assertSame( 0, \Freesletter\Segments::count( array( 'lists' => array( $list ) ) ) );
		Subscribers::confirm( Subscribers::find( (int) $s->id ) );
		$this->assertSame( 1, \Freesletter\Segments::count( array( 'lists' => array( $list ) ) ) );
	}

	public function test_private_lists_need_the_signature_of_the_site() {
		$private = Lists::save( 0, 'VIP', '', false );
		$this->form( array( 'fixed_lists' => (string) $private, 'fixed_key' => 'wrong' ) );
		$this->assertNotContains( $private, Subscribers::list_ids( (int) Subscribers::find_by_email( 'anna@example.com' )->id ) );
		preg_match( '/name="fixed_key" value="(\w+)"/', SignupForm::html( array( 'lists' => array( $private ) ) ), $m );
		$this->form( array( 'email' => 'b@example.com', 'fixed_lists' => (string) $private, 'fixed_key' => $m[1] ) );
		$this->assertSame( array( $private ), Subscribers::list_ids( (int) Subscribers::find_by_email( 'b@example.com' )->id ) );
	}

	public function test_unsubscribe_ends_old_confirmation_links_and_lists() {
		$this->form();
		$s = Subscribers::find_by_email( 'anna@example.com' );
		Subscribers::confirm( $s );
		Subscribers::unsubscribe( Subscribers::find( (int) $s->id ), 'email link' );
		$this->assertNull( Subscribers::find_by_confirm_token( $s->confirm_token ) );
		$this->assertSame( array(), Subscribers::list_ids( (int) $s->id ) );
		$this->assertSame( 'unsubscribed', Subscribers::find( (int) $s->id )->status );
	}

	public function test_admin_must_say_how_consent_was_given() {
		$data = array( 'email' => 'a@example.com', 'first_name' => '', 'last_name' => '', 'status' => 'confirmed' );
		$this->assertWPError( Subscribers::admin_save( 0, $data ) );
		$this->assertIsInt( Subscribers::admin_save( 0, $data + array( 'consent_source' => 'paper form' ) ) );
	}

	private function csv( string $text ): string {
		$file = wp_tempnam();
		file_put_contents( $file, $text );
		return $file;
	}

	public function test_import_never_brings_back_unsubscribed_people() {
		$gone = $this->confirmed( 'gone@example.com' );
		Subscribers::unsubscribe( $gone, 'test' );
		$lists = Lists::default_ids();
		$out   = Importer::import( $this->csv( "\xEF\xBB\xBFE-mail;First name\ngone@example.com;G\nnew@example.com;Łucja\nnot-an-address;X\n" ), $lists, 'old tool' );
		$this->assertSame( array( 'added' => 1, 'updated' => 0, 'skipped' => 1, 'invalid' => 1 ), $out );
		$this->assertSame( 'unsubscribed', Subscribers::find( (int) $gone->id )->status );
		$new = Subscribers::find_by_email( 'new@example.com' );
		$this->assertSame( array( 'confirmed', 'Łucja' ), array( $new->status, $new->first_name ) );
		$this->assertSame( 'old tool', Consent::for_subscriber( (int) $new->id )[0]->consent_text );
	}

	public function test_import_without_consent_asks_first() {
		Importer::import( $this->csv( "email\na@example.com\nb@example.com\n" ), Lists::default_ids(), '' );
		$this->assertSame( 0, \Freesletter\Segments::count( array() ) );
		$this->assertTrue( as_has_scheduled_action( 'freesletter_ask' ) );
		do_action( 'freesletter_ask' );
		$this->assertCount( 2, $this->mail );
	}

	public function test_export_disarms_formulas() {
		$id = Subscribers::insert( 'x@example.com', array( 'first_name' => '=HYPERLINK("x")' ), 'pending', 'test' );
		$this->assertGreaterThan( 0, $id );
		$out = fopen( 'php://memory', 'w+' );
		Importer::export( $out );
		rewind( $out );
		$this->assertStringContainsString( "'=HYPERLINK", stream_get_contents( $out ) );
	}

	public function test_privacy_export_erase_and_clean_up() {
		global $wpdb;
		$s    = $this->confirmed( 'anna@example.com' );
		$data = Privacy::export( 'Anna@example.com' );
		$this->assertStringContainsString( 'anna@example.com', wp_json_encode( $data ) );
		Privacy::erase( 'anna@example.com' );
		$this->assertNull( Subscribers::find( (int) $s->id ) );
		$this->assertSame( array(), Consent::for_subscriber( (int) $s->id ) );

		$old = Subscribers::insert( 'old@example.com', array(), 'pending', 'form' );
		$new = Subscribers::insert( 'new@example.com', array(), 'pending', 'form' );
		$wpdb->update( \Freesletter\Schema::table( 'subscribers' ), array( 'created_at' => '2020-01-01 00:00:00' ), array( 'id' => $old ) );
		Privacy::clean_up();
		$this->assertNull( Subscribers::find( $old ) );
		$this->assertNotNull( Subscribers::find( $new ) );
	}

	public function test_registration_checkbox() {
		self::factory()->user->create( array( 'user_email' => 'no@example.com' ) );
		$_POST['freesletter_register_optin'] = '1';
		self::factory()->user->create( array( 'user_email' => 'yes@example.com' ) );
		unset( $_POST['freesletter_register_optin'] );
		$this->assertNull( Subscribers::find_by_email( 'no@example.com' ) );
		$this->assertSame( 'pending', Subscribers::find_by_email( 'yes@example.com' )->status );
	}
}
