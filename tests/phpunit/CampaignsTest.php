<?php
namespace Freesletter\Tests;

use Freesletter\Analytics;
use Freesletter\Campaigns;
use Freesletter\Events;
use Freesletter\Lists;
use Freesletter\Mailer;
use Freesletter\Queue;
use Freesletter\Renderer;
use Freesletter\Schema;
use Freesletter\Segments;
use Freesletter\Settings;
use Freesletter\Subscribers;

class CampaignsTest extends TestCase {

	private function people( int $n ): array {
		$out = array();
		for ( $i = 1; $i <= $n; $i++ ) {
			$out[] = $this->confirmed( "p$i@example.com" );
		}
		return $out;
	}

	public function test_sends_once_to_each_with_personal_text_and_unsubscribe_headers() {
		list( $a ) = $this->people( 3 );
		Subscribers::insert( 'pending@example.com', array(), 'pending', 'x' );
		$id = $this->campaign();
		$this->assertTrue( Campaigns::start( $id ) );
		$this->assertFalse( Campaigns::start( $id ), 'A campaign starts only once.' );
		Queue::run();
		Queue::run();
		$this->assertCount( 3, $this->mail );
		$this->assertSame( 'sent', Campaigns::find( $id )->status );
		$m = $this->mail[0];
		$this->assertSame( 'News for P1', $m['subject'] );
		$this->assertStringContainsString( 'Hello P1', $m['message'] );
		$headers = implode( "\n", $m['headers'] );
		$this->assertStringContainsString( 't=' . $a->token, $headers );
		$this->assertStringContainsString( 'List-Unsubscribe-Post: List-Unsubscribe=One-Click', $headers );
		$this->assertStringContainsString( 't=' . $a->token, html_entity_decode( $m['message'] ) );
		$this->assertStringNotContainsString( '"https://example.com/a', $m['message'], 'Links are tracked.' );
		$this->assertStringContainsString( rawurlencode( Events::sign( $id, (int) $a->id, 'https://example.com/a?x=1&y=2' ) ), $m['message'] );
	}

	public function test_interrupted_message_is_never_repeated() {
		global $wpdb;
		$this->people( 4 );
		$id           = $this->campaign();
		$this->accept = function () {
			static $n = 0;
			if ( 2 === ++$n ) {
				throw new \Error( 'killed' );
			}
			return true;
		};
		Campaigns::start( $id );
		// A batch that died right after claiming a message.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'sending', claimed_at = '2020-01-01' WHERE campaign_id = %d ORDER BY id LIMIT 1", Schema::table( 'queue' ), $id ) );
		Queue::run();
		Queue::run();
		$this->assertEquals( array( 'unknown' => 2, 'sent' => 2 ), $this->queue_counts( $id ) );
		$this->assertSame( array( 'p2@example.com', 'p4@example.com' ), wp_list_pluck( $this->mail, 'to' ) );
		$this->assertFalse( Campaigns::retry_failed( $id ) );
	}

	public function test_hourly_limit() {
		$this->people( 5 );
		Settings::save( array( 'hourly_limit' => 3 ) );
		$id = $this->campaign();
		Campaigns::start( $id );
		as_unschedule_all_actions( 'freesletter_send' ); // Run by hand below.
		$this->assertSame( 3, Queue::run() );
		$this->assertSame( 0, Queue::run() );
		$this->assertSame( 'sending', Campaigns::find( $id )->status );
		$this->assertGreaterThan( time() + 3000, as_next_scheduled_action( 'freesletter_send', null, 'freesletter' ) );
	}

	public function test_pauses_after_failures_and_resumes_without_duplicates() {
		$this->people( 6 );
		Settings::save( array( 'pause_after_failures' => 3 ) );
		$id           = $this->campaign();
		$this->accept = fn( $m ) => 'p1@example.com' === $m['to'];
		Campaigns::start( $id );
		Queue::run();
		$c = Campaigns::find( $id );
		$this->assertSame( 'paused', $c->status );
		$this->assertStringContainsString( 'SMTP down', $c->status_note );
		$this->assertNotEmpty( get_option( 'freesletter_alert' ) );
		$this->assertCount( 1, $this->mail );

		$this->accept = null;
		$this->mail   = array();
		$this->assertTrue( Campaigns::resume( $id ) );
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET next_attempt_at = NULL', Schema::table( 'queue' ) ) );
		Queue::run();
		$this->assertCount( 5, $this->mail );
		$this->assertNotContains( 'p1@example.com', wp_list_pluck( $this->mail, 'to' ) );
	}

	public function test_gives_up_after_the_chosen_number_of_tries() {
		$this->people( 1 );
		Settings::save( array( 'max_attempts' => 2 ) );
		$this->accept = '__return_false';
		$id           = $this->campaign();
		Campaigns::start( $id );
		Queue::run();
		$this->assertEquals( array( 'pending' => 1 ), $this->queue_counts( $id ) );
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET next_attempt_at = NULL', Schema::table( 'queue' ) ) );
		Queue::run();
		$this->assertEquals( array( 'failed' => 1 ), $this->queue_counts( $id ) );
		$this->assertTrue( Campaigns::retry_failed( $id ) );
		$this->assertSame( 'sending', Campaigns::find( $id )->status );
	}

	public function test_unsubscribed_after_start_gets_nothing_and_pause_works() {
		$people = $this->people( 2 );
		$id     = $this->campaign();
		Campaigns::start( $id );
		Subscribers::unsubscribe( $people[0], 'test' );
		Campaigns::move( $id, array( 'sending' ), 'paused' );
		$this->assertSame( 0, Queue::run() );
		Campaigns::resume( $id );
		Queue::run();
		$this->assertSame( array( 'p2@example.com' ), wp_list_pluck( $this->mail, 'to' ) );
		$this->assertEquals( array( 'skipped' => 1, 'sent' => 1 ), $this->queue_counts( $id ) );
	}

	public function test_scheduled_campaign_starts_when_due() {
		global $wpdb;
		$this->people( 1 );
		$id = $this->campaign();
		$this->assertTrue( Campaigns::schedule( $id, wp_date( 'Y-m-d\TH:i', time() + 7200 ) ) );
		Queue::tick();
		$this->assertSame( 'scheduled', Campaigns::find( $id )->status );
		$this->assertSame( 0, Campaigns::save( $id, array( 'subject' => 'changed' ) ), 'Only drafts can be edited.' );
		$wpdb->update( Schema::table( 'campaigns' ), array( 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 5 ) ), array( 'id' => $id ) );
		Queue::tick();
		$this->assertSame( 'sending', Campaigns::find( $id )->status );
	}

	public function test_segments() {
		global $wpdb;
		$list = Lists::save( 0, 'B', '', true );
		$a    = $this->confirmed( 'a@example.com' );
		$b    = $this->confirmed( 'b@example.com', array( $list ) );
		$this->assertSame( 2, Segments::count( array() ) );
		$this->assertSame( 1, Segments::count( array( 'lists' => array( $list ) ) ) );
		Events::add( 'click', 1, (int) $a->id );
		$this->assertSame( array( $a->id ), $wpdb->get_col( Segments::sql( array( 'clicks' => 'clicked' ) ) ) );
		$this->assertSame( array( $b->id ), $wpdb->get_col( Segments::sql( array( 'clicks' => 'not_clicked', 'clicks_days' => 30 ) ) ) );
		$wpdb->update( Schema::table( 'subscribers' ), array( 'created_at' => '2024-05-05 12:00:00' ), array( 'id' => $a->id ) );
		$this->assertSame( array( $a->id ), $wpdb->get_col( Segments::sql( array( 'signed_before' => '2024-05-05' ) ) ) );
		$this->assertSame( array( $b->id ), $wpdb->get_col( Segments::sql( array( 'signed_after' => '2024-05-06' ) ) ) );
		Lists::delete( $list );
		$this->assertSame( 0, Segments::count( array( 'lists' => array( $list ) ) ), 'A deleted list must not mean everybody.' );
	}

	public function test_names_cannot_inject_html_or_tags() {
		$reader = (object) array( 'id' => 1, 'email' => 'x@example.com', 'first_name' => '<b>{email}</b>', 'last_name' => '', 'token' => 't' );
		$html   = Renderer::personalize( Renderer::build( 'plain', '<p>{first_name|x} {last_name|friend}</p>' ), $reader );
		$this->assertStringContainsString( '&lt;b&gt;{email}&lt;/b&gt; friend', $html );
	}

	public function test_every_template_has_an_unsubscribe_link() {
		$reader = Campaigns::sample_reader( 'x@example.com' );
		foreach ( Renderer::templates() as $name => $template ) {
			$html = Renderer::personalize( Renderer::build( $name, $template['content'], 'Subject' ), $reader, 0, 'CODE1' );
			$this->assertStringContainsString( 'freesletter=unsubscribe', $html, $name );
			$this->assertDoesNotMatchRegularExpression( '/\{[a-z_]+[^{}\s]*\}/', preg_replace( '#<style.*?</style>#s', '', $html ), $name );
		}
		$own = Renderer::build( 'html', '<html><body><a href="{unsubscribe_url}">bye</a></body></html>' );
		$this->assertSame( 1, substr_count( $own, '{unsubscribe_url}' ) );
	}

	public function test_latest_posts_and_plain_text() {
		self::factory()->post->create( array( 'post_title' => 'My {email} post', 'post_content' => 'Body text' ) );
		$html = Renderer::build( 'digest', '<p>{latest_posts:2}</p>' );
		$this->assertStringContainsString( 'My &#123;email&#125; post', $html );
		$this->assertStringContainsString( 'My {email} post', Mailer::to_text( $html ) );
		$this->assertStringNotContainsString( '@media', Mailer::to_text( $html ) );
	}

	public function test_analytics_count_people_not_repeats() {
		list( $a, $b ) = $this->people( 2 );
		$id = $this->campaign();
		Campaigns::start( $id );
		Queue::run();
		foreach ( array( $a, $a, $b ) as $s ) {
			Events::add( 'open', $id, (int) $s->id );
		}
		Events::add( 'click', $id, (int) $a->id, array( 'url' => 'https://example.com/' ) );
		Subscribers::unsubscribe( $b, 'email link', $id );
		$s = Analytics::campaigns( array( $id ) )[ $id ];
		$this->assertSame( array( 2, 2, 1, 1 ), array( $s['sent'], $s['opens'], $s['clicks'], $s['unsubscribes'] ) );
		$this->assertSame( 2, array_sum( array_column( Analytics::growth( 7 ), 'joined' ) ) );
	}

	public function test_scripts_are_removed_for_users_without_the_right() {
		$user = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $user );
		$id = Campaigns::save( 0, array( 'subject' => 'x', 'content' => '<p>ok</p><script>alert(1)</script>' ) );
		$this->assertStringNotContainsString( '<script', Campaigns::find( $id )->content );
	}
}
