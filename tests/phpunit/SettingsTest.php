<?php
/**
 * Settings: defaults, checks, saving.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

use Flotille\Bridge_To_GatherPress\Settings;

/**
 * @covers \Flotille\Bridge_To_GatherPress\Settings
 */
class SettingsTest extends Bridge_TestCase {

	public function test_defaults_every_feature_off(): void {
		$this->assertSame(
			array(
				'rsvp_emails'       => false,
				'recipients'        => '',
				'notify_new'        => true,
				'notify_change'     => true,
				'notify_cancel'     => true,
				'senders'           => false,
				'rsvp_sender'       => '',
				'other_sender'      => '',
				'price'             => false,
				'past_label'        => false,
				'organizers'        => false,
				'topic_colors'      => false,
				'topic_color_style' => 'bar',
				'calendar_filter'   => false,
				'mec_import'        => false,
				'delete_data'       => false,
			),
			Settings::get()
		);
		$this->assertSame( array( 'admin@example.org' ), Settings::recipients() );
	}

	public function test_recipients_are_checked(): void {
		$this->assertSame( 'a@example.org, b@example.org', Settings::clean_recipients( " A@Example.org;\nb@example.org, not-an-address a@example.org " ) );
		$many = implode( ',', array_map( static fn( int $i ): string => "p$i@example.org", range( 1, 15 ) ) );
		$this->assertCount( Settings::RECIPIENTS_MAX, explode( ', ', Settings::clean_recipients( $many ) ) );
		$this->assertSame( '', Settings::clean_recipients( array( 'a@example.org' ) ) );
		Settings::update( array( 'recipients' => 'x@example.org  y@example.org' ) );
		$this->assertSame( array( 'x@example.org', 'y@example.org' ), Settings::recipients() );
	}

	public function test_update_checks_values_and_keeps_the_others(): void {
		Settings::update(
			array(
				'rsvp_emails' => 'yes',
				'rsvp_sender' => 'Rsvp@Example.org',
				'unknown'     => 'x',
			)
		);
		$saved = Settings::update( array( 'other_sender' => 'nonsense' ) );
		$this->assertTrue( $saved['rsvp_emails'] );
		$this->assertSame( 'rsvp@example.org', $saved['rsvp_sender'] );
		$this->assertSame( '', $saved['other_sender'] );
		$this->assertArrayNotHasKey( 'unknown', (array) get_option( Settings::OPTION ) );
		$this->assertSame( $saved, Settings::get() );
	}

	public function test_broken_option_reads_as_defaults(): void {
		update_option( Settings::OPTION, 'broken' );
		$this->assertFalse( Settings::get()['rsvp_emails'] );
	}
}
