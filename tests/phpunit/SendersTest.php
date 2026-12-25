<?php
/**
 * Sender addresses from FluentSMTP: which addresses are offered, which emails get them, and when nothing changes.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

use Flotille\Bridge_To_GatherPress\Fluent_Smtp;
use Flotille\Bridge_To_GatherPress\Plugin;
use Flotille\Bridge_To_GatherPress\Rsvp_Emails;
use Flotille\Bridge_To_GatherPress\Senders;
use Flotille\Bridge_To_GatherPress\Settings;
use GatherPress\Core\Mailer;

/**
 * @covers \Flotille\Bridge_To_GatherPress\Senders
 * @covers \Flotille\Bridge_To_GatherPress\Fluent_Smtp
 */
class SendersTest extends Bridge_TestCase {

	public function set_up(): void {
		parent::set_up();
		$this->fluent_smtp(
			true,
			array(
				'rsvp@example.org' => array( 'Harbour Club bookings', 'Brevo' ),
				'Info@Example.org' => array( '', 'Amazon SES' ),
			)
		);
		Settings::update(
			array(
				'senders'      => true,
				'rsvp_sender'  => 'rsvp@example.org',
				'other_sender' => 'info@example.org',
			)
		);
		Senders::init();
	}

	/**
	 * Sends an email the way GatherPress does: its Mailer, to one recipient, in a context.
	 *
	 * @param string $context rsvp, event, reminder or site_message.
	 * @param string $to      Address.
	 * @return object The email sent.
	 */
	private function gatherpress_sends( string $context, string $to = 'guest@example.org' ): object {
		reset_phpmailer_instance();
		Mailer::get_instance()->send(
			array(
				'is_user'    => false,
				'user_id'    => 0,
				'comment_id' => 0,
				'email'      => $to,
				'name'       => 'Guest',
			),
			static fn(): array => array(
				'subject' => 'Hello',
				'body'    => 'Text',
			),
			$context
		);
		$sent = $this->sent();
		$this->assertCount( 1, $sent, "GatherPress sent the $context email." );
		return $sent[0];
	}

	public function test_lists_fluent_smtp_addresses_only_while_it_is_active(): void {
		$this->assertTrue( Fluent_Smtp::active() );
		$this->assertSame(
			array(
				array(
					'address'    => 'info@example.org',
					'name'       => '',
					'connection' => 'Amazon SES',
				),
				array(
					'address'    => 'rsvp@example.org',
					'name'       => 'Harbour Club bookings',
					'connection' => 'Brevo',
				),
			),
			Fluent_Smtp::senders()
		);
		$this->fluent_smtp( false );
		$this->assertFalse( Fluent_Smtp::active() );
		$this->assertSame( array(), Fluent_Smtp::senders() );
	}

	public function test_rsvp_emails_and_other_emails_get_their_own_sender(): void {
		$rsvp = $this->gatherpress_sends( 'rsvp' );
		$this->assertStringContainsString( 'From: Harbour Club bookings <rsvp@example.org>', $rsvp->header );
		foreach ( array( 'event', 'reminder', 'site_message' ) as $context ) {
			$other = $this->gatherpress_sends( $context );
			$this->assertStringContainsString( 'From: Harbour Club <info@example.org>', $other->header, "$context: the site's name when the connection has none." );
		}
	}

	public function test_other_emails_of_the_site_keep_their_sender(): void {
		reset_phpmailer_instance();
		wp_mail( 'someone@example.org', 'Password reset', 'Text' );
		$this->assertStringContainsString( 'From: WordPress <wordpress@example.org>', $this->sent()[0]->header );
	}

	public function test_a_note_is_used_once_and_only_for_its_recipient(): void {
		Senders::note( true, array( 'email' => 'Guest@Example.org' ), 'rsvp' );
		reset_phpmailer_instance();
		wp_mail( 'other@example.org', 'Not GatherPress', 'Text' );
		$this->assertStringNotContainsString( 'rsvp@', $this->sent()[0]->header, 'Another recipient: unchanged.' );
		reset_phpmailer_instance();
		wp_mail( 'guest@example.org', 'Later', 'Text' );
		$this->assertStringNotContainsString( 'rsvp@', $this->sent()[0]->header, 'The note was used up.' );
		Senders::note( false, array( 'email' => 'guest@example.org' ), 'rsvp' );
		reset_phpmailer_instance();
		wp_mail( 'guest@example.org', 'Refused', 'Text' );
		$this->assertStringNotContainsString( 'rsvp@', $this->sent()[0]->header, 'GatherPress did not send it.' );
	}

	public function test_an_address_fluent_smtp_no_longer_knows_is_not_used(): void {
		Settings::update( array( 'rsvp_sender' => 'gone@example.org' ) );
		$this->assertSame( '', Senders::address( Senders::RSVP ) );
		$this->assertStringNotContainsString( 'gone@example.org', $this->gatherpress_sends( 'rsvp' )->header );
		$this->assertSame( 'info@example.org', Senders::address( Senders::OTHER ) );
		Settings::update( array( 'other_sender' => '' ) );
		$this->assertSame( '', Senders::address( Senders::OTHER ), 'Empty: the site default.' );
	}

	public function test_from_replaces_any_other_from_and_keeps_other_headers(): void {
		$this->assertSame(
			array( 'Content-Type: text/plain', 'From: Harbour Club bookings <rsvp@example.org>' ),
			Senders::with_from( "From: Old <old@example.org>\r\nContent-Type: text/plain", Senders::RSVP )
		);
		Settings::update( array( 'senders' => false ) );
		$this->assertSame( 'from: x@example.org', Senders::with_from( 'from: x@example.org', Senders::RSVP ), 'Feature off: unchanged.' );
		Settings::update( array( 'senders' => true ) );
		update_option( 'blogname', 'Club "A", <b>Sail</b> &amp; Row' );
		$this->assertSame( array( 'From: Club A Sail & Row <info@example.org>' ), Senders::with_from( array(), Senders::OTHER ), 'Plain text, without what would break the header.' );
	}

	public function test_rsvp_emails_to_organizers_come_from_the_rsvp_address(): void {
		$this->emails_on();
		$event = $this->event();
		$this->answer( $event, 'pat@example.org' );
		$this->run_cron();
		$this->assertCount( 1, $this->sent() );
		$this->assertStringContainsString( 'From: Harbour Club bookings <rsvp@example.org>', $this->sent()[0]->header );
		$this->assertStringContainsString( 'Reply-To: pat@example.org', $this->sent()[0]->header );
	}

	public function test_feature_starts_only_with_fluent_smtp_and_its_switch(): void {
		$this->assertContains( Senders::class, Plugin::features() );
		$this->assertNotContains( Rsvp_Emails::class, Plugin::features() );
		$this->fluent_smtp( false );
		$this->assertNotContains( Senders::class, Plugin::features(), 'FluentSMTP not active.' );
		$this->assertSame( '', Senders::address( Senders::RSVP ) );
		$this->fluent_smtp( true, array( 'rsvp@example.org' => array( '', 'Brevo' ) ) );
		Settings::update(
			array(
				'senders'     => false,
				'rsvp_emails' => true,
			)
		);
		$this->assertSame( array( Rsvp_Emails::class ), Plugin::features() );
		$this->assertSame( '', Senders::address( Senders::RSVP ), 'Switched off.' );
	}
}
