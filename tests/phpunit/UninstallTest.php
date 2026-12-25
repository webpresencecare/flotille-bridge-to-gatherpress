<?php
/**
 * Uninstall: keeps the data unless the site opted in.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

use Flotille\Bridge_To_GatherPress\Organizers;
use Flotille\Bridge_To_GatherPress\Price;
use Flotille\Bridge_To_GatherPress\Rsvp_Emails;
use Flotille\Bridge_To_GatherPress\Topic_Colors;
use Flotille\Bridge_To_GatherPress\Settings;
use Flotille\Bridge_To_GatherPress\Uninstall;

/**
 * @covers \Flotille\Bridge_To_GatherPress\Uninstall
 */
class UninstallTest extends Bridge_TestCase {

	public function test_keeps_data_by_default(): void {
		$this->emails_on();
		$id = $this->answer( $this->event(), 'kept@example.org' );
		$this->run_cron();
		Uninstall::run();
		$this->assertTrue( Settings::get()['rsvp_emails'] );
		$this->assertNotSame( '', get_comment_meta( $id, Rsvp_Emails::NOTIFIED, true ) );
	}

	public function test_deletes_settings_notes_and_waiting_emails_when_asked(): void {
		$this->emails_on( array( 'delete_data' => true ) );
		$event = $this->event();
		$id    = $this->answer( $event, 'gone@example.org' );
		$this->run_cron();
		$other = $this->answer( $event, 'waiting@example.org' );
		$this->assertNotFalse( wp_next_scheduled( Rsvp_Emails::HOOK, array( $other ) ) );
		Uninstall::run();
		$this->assertFalse( get_option( Settings::OPTION ) );
		$this->assertSame( '', get_comment_meta( $id, Rsvp_Emails::NOTIFIED, true ) );
		$this->assertFalse( wp_next_scheduled( Rsvp_Emails::HOOK, array( $other ) ) );
		$this->assertNotSame( 0, $this->rsvp_id( $event, 'gone@example.org' ), 'GatherPress’s RSVPs stay.' );
	}

	public function test_deletes_prices_organizers_and_topic_colors_but_not_gatherpress_data(): void {
		Organizers::register();
		Settings::update( array( 'delete_data' => true ) );
		$event = $this->event();
		update_post_meta( $event, Price::META, 'CHF 5' );
		$organizer = wp_insert_term( 'Club', Organizers::TAXONOMY );
		update_term_meta( $organizer['term_id'], Organizers::EMAIL, 'club@example.org' );
		wp_set_object_terms( $event, array( $organizer['term_id'] ), Organizers::TAXONOMY );
		$topic = wp_insert_term( 'Cinema', 'gatherpress_topic' );
		update_term_meta( $topic['term_id'], Topic_Colors::META, '#2e7d32' );
		Uninstall::run();
		$this->assertSame( '', get_post_meta( $event, Price::META, true ) );
		$this->assertNull( get_term( $organizer['term_id'], Organizers::TAXONOMY ) );
		$this->assertSame( '', get_term_meta( $topic['term_id'], Topic_Colors::META, true ) );
		$this->assertNotNull( get_post( $event ), 'The event stays.' );
		$this->assertInstanceOf( WP_Term::class, get_term( $topic['term_id'], 'gatherpress_topic' ), 'The topic stays.' );
	}

	public function test_on_a_network_each_site_decides(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		Settings::update( array( 'delete_data' => true ) );
		$other = self::factory()->blog->create();
		switch_to_blog( $other );
		Settings::update( array( 'rsvp_emails' => true ) );
		restore_current_blog();
		Uninstall::run();
		$this->assertFalse( get_option( Settings::OPTION ) );
		switch_to_blog( $other );
		$this->assertTrue( Settings::get()['rsvp_emails'], 'That site kept its data.' );
		restore_current_blog();
	}
}
