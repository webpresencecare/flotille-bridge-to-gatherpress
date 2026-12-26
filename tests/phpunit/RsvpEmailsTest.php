<?php
/**
 * RSVP emails: when they are sent, to whom, what they say, and when nothing is sent. RSVPs are made through
 * GatherPress's own API.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

use Flotille\Bridge_To_GatherPress\Rsvp_Emails;

/**
 * @covers \Flotille\Bridge_To_GatherPress\Rsvp_Emails
 * @covers \Flotille\Bridge_To_GatherPress\Gatherpress
 */
class RsvpEmailsTest extends Bridge_TestCase {

	public function test_new_answer_sends_one_email_with_the_details(): void {
		$this->emails_on( array( 'recipients' => 'info@example.org' ) );
		$event = $this->event( 'Boat trip & lunch' );
		$this->answer( $event, 'early@example.org', 'attending', 2 );
		$this->run_cron();
		$user = $this->user( 'subscriber' );
		wp_update_user(
			array(
				'ID'           => $user,
				'display_name' => 'Ada Lovelace',
				'user_email'   => 'ada@example.org',
			)
		);
		reset_phpmailer_instance();
		$id = $this->answer( $event, $user, 'attending', 1 );
		$this->assertNotSame( 0, $id );
		$this->assertNotFalse( wp_next_scheduled( Rsvp_Emails::HOOK, array( $id ) ), 'Scheduled: sent at the end of the request (send_now) or by WP-Cron.' );
		$this->assertSame( array(), $this->sent() );

		$this->run_cron();
		$sent = $this->sent();
		$this->assertCount( 1, $sent );
		$this->assertSame( 'info@example.org', $sent[0]->to[0][0] );
		$this->assertSame( '[Harbour Club] New RSVP from Ada Lovelace for Boat trip & lunch', $sent[0]->subject );
		$this->assertStringContainsString( 'Reply-To: Ada Lovelace <ada@example.org>', $sent[0]->header );
		$body = $sent[0]->body;
		foreach ( array( 'Event: Boat trip & lunch', 'Name: Ada Lovelace', 'Email: ada@example.org', 'Answer: Attending', 'Guests: 1', 'Attending now, guests included: 5', 'Event page: ' . get_permalink( $event ), 'page=gatherpress_rsvp&post_id=' . $event ) as $line ) {
			$this->assertStringContainsString( $line, $body );
		}
		$this->assertStringNotContainsString( 'before', $body );
		$this->assertStringNotContainsString( 'waiting list', $body );

		reset_phpmailer_instance();
		do_action( Rsvp_Emails::HOOK, $id );
		$this->assertSame( array(), $this->sent(), 'Nothing changed: no second email.' );
	}

	public function test_sent_at_the_end_of_the_request_without_waiting_for_wp_cron(): void {
		$this->emails_on();
		$event = $this->event();
		$id    = $this->answer( $event, 'quick@example.org' );
		$this->assertNotFalse( wp_next_scheduled( Rsvp_Emails::HOOK, array( $id ) ), 'WP-Cron as the backup.' );
		$this->assertSame( array(), $this->sent() );
		$this->assertSame( Rsvp_Emails::PRIORITY, has_action( 'shutdown', array( Rsvp_Emails::class, 'send_now' ) ), 'Hooked to the end of the request.' );
		// Core's own shutdown actions also close output buffers: only this one is run here.
		Rsvp_Emails::send_now();
		$this->assertCount( 1, $this->sent(), 'Sent when the request ends: a page cache can keep WP-Cron from running for hours.' );
		$this->assertFalse( wp_next_scheduled( Rsvp_Emails::HOOK, array( $id ) ), 'The backup is taken away.' );
		do_action( Rsvp_Emails::HOOK, $id );
		$this->assertCount( 1, $this->sent(), 'Never twice.' );

		reset_phpmailer_instance();
		wp_trash_comment( $id );
		Rsvp_Emails::send_now();
		$this->assertCount( 1, $this->sent() );
		$this->assertStringContainsString( 'canceled for', $this->sent()[0]->subject );
		$this->assertSame( array(), array_filter( _get_cron_array(), static fn( $hooks ) => isset( $hooks[ Rsvp_Emails::REMOVED_HOOK ] ) ) );
		reset_phpmailer_instance();
		$this->assertFalse( has_action( 'shutdown', array( Rsvp_Emails::class, 'send_now' ) ), 'Nothing left for the end of the request.' );
	}

	public function test_site_language_whatever_the_request_language(): void {
		// WordPress only saves an installed language: the setting is given through its filter here.
		$french = static fn(): string => 'fr_FR';
		add_filter( 'pre_option_WPLANG', $french );
		$this->assertSame( 'fr_FR', Rsvp_Emails::site_locale() );
		remove_filter( 'pre_option_WPLANG', $french );
		$none = static fn(): string => '';
		add_filter( 'pre_option_WPLANG', $none );
		add_filter( 'pre_site_option_WPLANG', $none );
		$this->assertSame( 'en_US', Rsvp_Emails::site_locale(), 'No language anywhere: English.' );
		remove_filter( 'pre_option_WPLANG', $none );
		remove_filter( 'pre_site_option_WPLANG', $none );
		if ( is_multisite() ) {
			$english = static fn(): string => '';
			add_filter( 'pre_option_WPLANG', $english );
			add_filter( 'pre_site_option_WPLANG', $french );
			$this->assertSame( 'en_US', Rsvp_Emails::site_locale(), 'A site set to English on a French network: English.' );
			remove_filter( 'pre_option_WPLANG', $english );
			$unset = static fn(): bool => false;
			add_filter( 'pre_option_WPLANG', $unset );
			$this->assertSame( 'fr_FR', Rsvp_Emails::site_locale(), 'A site without the setting: the network’s.' );
		}
	}

	public function test_changes_and_cancellations_say_what_was_before(): void {
		$this->emails_on();
		$event = $this->event();
		$id    = $this->answer( $event, 'sam@example.org', 'attending', 1 );
		$this->run_cron();
		reset_phpmailer_instance();

		$this->answer( $event, 'sam@example.org', 'attending', 3 );
		$this->run_cron();
		$sent = $this->sent();
		$this->assertCount( 1, $sent );
		$this->assertSame( 'admin@example.org', $sent[0]->to[0][0], 'No recipients saved: the administration email address.' );
		$this->assertStringContainsString( 'changed their RSVP', $sent[0]->subject );
		$this->assertStringContainsString( 'Guests: 3 (before: 1)', $sent[0]->body );
		$this->assertStringContainsString( 'Answer: Attending', $sent[0]->body );

		reset_phpmailer_instance();
		$this->answer( $event, 'sam@example.org', 'not_attending' );
		$this->run_cron();
		$sent = $this->sent();
		$this->assertCount( 1, $sent );
		$this->assertStringContainsString( 'canceled for', $sent[0]->subject );
		$this->assertStringContainsString( 'Answer: Not attending (before: Attending)', $sent[0]->body );
		$this->assertSame( 'not_attending|0', get_comment_meta( $id, Rsvp_Emails::NOTIFIED, true ) );
	}

	public function test_the_answer_before_and_the_guests_before_are_two_entries_for_translators(): void {
		$event = $this->event();
		$now   = array(
			'status' => 'not_attending',
			'guests' => 3,
		);
		$then  = array(
			'status' => 'attending',
			'guests' => 1,
		);
		$body  = Rsvp_Emails::compose( Rsvp_Emails::CHANGE, $event, 'Sam', 'sam@example.org', $now, $then )['body'];
		$this->assertStringContainsString( 'Answer: Not attending (before: Attending)', $body );
		$this->assertStringContainsString( 'Guests: 3 (before: 1)', $body );

		add_filter(
			'gettext_with_context_flotille-bridge-to-gatherpress',
			static function ( $translation, $text, $context ) {
				if ( '%1$s (before: %2$s)' !== $text ) {
					return $translation;
				}
				$by_context = array(
					'answer now and before'           => '%1$s [answer before: %2$s]',
					'number of guests now and before' => '%1$s [guests before: %2$s]',
				);
				return $by_context[ $context ] ?? $translation;
			},
			10,
			3
		);
		$body = Rsvp_Emails::compose( Rsvp_Emails::CHANGE, $event, 'Sam', 'sam@example.org', $now, $then )['body'];
		$this->assertStringContainsString( 'Answer: Not attending [answer before: Attending]', $body );
		$this->assertStringContainsString( 'Guests: 3 [guests before: 1]', $body );
	}

	public function test_several_changes_before_the_email_send_one_and_back_and_forth_sends_none(): void {
		$this->emails_on();
		$event = $this->event();
		$this->answer( $event, 'kim@example.org', 'attending' );
		$this->answer( $event, 'kim@example.org', 'attending', 1 );
		$this->answer( $event, 'kim@example.org', 'attending', 2 );
		$this->run_cron();
		$this->assertCount( 1, $this->sent() );
		$this->assertStringContainsString( 'Guests: 2', $this->sent()[0]->body );

		reset_phpmailer_instance();
		$this->answer( $event, 'kim@example.org', 'not_attending' );
		Rsvp_Emails::reset();
		$this->answer( $event, 'kim@example.org', 'attending', 2 );
		$this->run_cron();
		$this->assertSame( array(), $this->sent(), 'Back to what the last email said.' );
	}

	public function test_taking_the_answer_back_reports_a_cancellation(): void {
		$this->emails_on();
		$event = $this->event();
		$this->answer( $event, 'lou@example.org', 'attending', 1 );
		$this->run_cron();
		reset_phpmailer_instance();

		// GatherPress removes the answer (no_status): the RSVP goes to the trash.
		$this->answer( $event, 'lou@example.org', 'no_status' );
		$this->run_cron();
		$sent = $this->sent();
		$this->assertCount( 1, $sent );
		$this->assertStringContainsString( 'canceled for', $sent[0]->subject );
		$this->assertStringContainsString( 'Answer: No answer (before: Attending)', $sent[0]->body );
		$this->assertStringContainsString( 'Guests: 0 (before: 1)', $sent[0]->body );
		$this->assertStringContainsString( 'Email: lou@example.org', $sent[0]->body );
	}

	public function test_deleted_rsvp_is_reported_once(): void {
		$this->emails_on();
		$event = $this->event();
		$id    = $this->answer( $event, 'max@example.org' );
		$this->run_cron();
		reset_phpmailer_instance();
		wp_delete_comment( $id, true );
		$this->run_cron();
		$this->assertCount( 1, $this->sent() );
		$this->assertStringContainsString( 'Answer: No answer (before: Attending)', $this->sent()[0]->body );
	}

	public function test_pending_rsvp_waits_for_its_confirmation(): void {
		$this->emails_on();
		$event = $this->event();
		$id    = $this->answer( $event, 'new@example.org' );
		wp_set_comment_status( $id, 'hold' );
		$this->run_cron();
		$this->assertSame( array(), $this->sent(), 'Not confirmed yet.' );
		$this->assertSame( '', get_comment_meta( $id, Rsvp_Emails::NOTIFIED, true ) );

		// GatherPress approves it when its link is opened.
		wp_set_comment_status( $id, 'approve' );
		$this->run_cron();
		$this->assertCount( 1, $this->sent() );
		$this->assertStringContainsString( 'New RSVP from new@example.org', $this->sent()[0]->subject );
	}

	public function test_changes_on_the_dashboard_send_nothing(): void {
		$this->emails_on();
		$event = $this->event();
		$id    = $this->answer( $event, 'ann@example.org' );
		$this->run_cron();
		reset_phpmailer_instance();
		set_current_screen( 'gatherpress_event_page_gatherpress_rsvp' );
		$this->assertTrue( is_admin() );
		update_comment_meta( $id, 'gatherpress_rsvp_guests', 4 );
		wp_trash_comment( $id );
		set_current_screen( 'front' );
		$this->run_cron();
		$this->assertSame( array(), $this->sent() );
	}

	public function test_an_editor_changing_someone_elses_answer_sends_nothing(): void {
		$this->emails_on();
		$event  = $this->event();
		$member = $this->user( 'subscriber' );
		wp_set_current_user( $member );
		$this->answer( $event, $member, 'attending' );
		$this->run_cron();
		$this->assertCount( 1, $this->sent(), 'The member’s own answer.' );
		reset_phpmailer_instance();

		// GatherPress's REST route lets whoever can edit the event change another person's RSVP.
		wp_set_current_user( $this->user( 'editor' ) );
		$this->answer( $event, $member, 'attending', 2 );
		$this->answer( $event, 'added-by-editor@example.org', 'attending' );
		wp_set_current_user( 0 );
		$this->answer( $event, 'guest@example.org', 'attending' );
		$this->run_cron();
		$this->assertCount( 1, $this->sent(), 'Only the visitor’s RSVP: what the editor did sends nothing.' );
		$this->assertStringContainsString( 'guest@example.org', $this->sent()[0]->subject );

		reset_phpmailer_instance();
		wp_set_current_user( $member );
		$this->answer( $event, $member, 'not_attending' );
		$this->run_cron();
		$this->assertCount( 1, $this->sent(), 'The member’s own change again.' );
	}

	public function test_kinds_switched_off_send_nothing_but_are_remembered(): void {
		$this->emails_on(
			array(
				'notify_new'    => false,
				'notify_change' => false,
			)
		);
		$event = $this->event();
		$id    = $this->answer( $event, 'joe@example.org' );
		$this->run_cron();
		$this->answer( $event, 'joe@example.org', 'attending', 1 );
		$this->run_cron();
		$this->assertSame( array(), $this->sent() );
		$this->assertSame( 'attending|1', get_comment_meta( $id, Rsvp_Emails::NOTIFIED, true ) );
		$this->assertFalse( get_transient( Rsvp_Emails::TALLY . md5( $event . '|joe@example.org' ) ), 'Emails that are switched off are not counted.' );
		$this->answer( $event, 'joe@example.org', 'not_attending' );
		$this->run_cron();
		$this->assertCount( 1, $this->sent(), 'Cancellations are still on.' );
		$this->assertStringContainsString( '(before: Attending)', $this->sent()[0]->body );
	}

	public function test_feature_off_sends_nothing_even_for_a_scheduled_email(): void {
		$this->emails_on();
		$event = $this->event();
		$this->answer( $event, 'zoe@example.org' );
		\Flotille\Bridge_To_GatherPress\Settings::update( array( 'rsvp_emails' => false ) );
		$this->run_cron();
		$this->assertSame( array(), $this->sent() );
	}

	public function test_several_recipients_and_names_on_one_line(): void {
		$this->emails_on( array( 'recipients' => "info@example.org\nboard@example.org" ) );
		$event = $this->event( "Sail\nday" );
		$user  = $this->user( 'subscriber' );
		wp_update_user(
			array(
				'ID'           => $user,
				'display_name' => 'Eve <b>"Captain"</b>',
			)
		);
		$this->answer( $event, $user );
		$this->run_cron();
		$sent = $this->sent();
		$this->assertCount( 1, $sent );
		$this->assertSame( array( 'info@example.org', 'board@example.org' ), array_map( static fn( array $to ): string => $to[0], $sent[0]->to ) );
		$this->assertStringNotContainsString( "\n", $sent[0]->subject );
		$this->assertStringNotContainsString( '<b>', $sent[0]->body );
	}

	public function test_waiting_list_total_shows_when_there_is_one(): void {
		$this->emails_on();
		$event = $this->event();
		update_post_meta( $event, 'gatherpress_capacity', 2 );
		$this->answer( $event, 'one@example.org', 'attending', 1 );
		$this->run_cron();
		reset_phpmailer_instance();
		// Full: GatherPress puts the next answer on the waiting list.
		$this->answer( $event, 'two@example.org', 'attending' );
		$this->run_cron();
		$body = $this->sent()[0]->body;
		$this->assertStringContainsString( 'Answer: Waiting list', $body );
		$this->assertStringContainsString( 'On the waiting list: 1', $body );
		$this->assertStringContainsString( 'Attending now, guests included: 2', $body );
	}

	public function test_other_comments_and_terms_are_ignored(): void {
		$this->emails_on();
		$post    = self::factory()->post->create();
		$comment = self::factory()->comment->create( array( 'comment_post_ID' => $post ) );
		update_comment_meta( $comment, 'gatherpress_rsvp_guests', 2 );
		wp_set_comment_status( $comment, 'approve' );
		wp_trash_comment( $comment );
		$this->assertSame( array(), _get_cron_array() ? array_filter( _get_cron_array(), static fn( $hooks ) => isset( $hooks[ Rsvp_Emails::HOOK ] ) || isset( $hooks[ Rsvp_Emails::REMOVED_HOOK ] ) ) : array() );
		$this->assertFalse( Rsvp_Emails::run( $comment ) );
	}

	/**
	 * Another request (the WP-Cron backup, for example) writes its note at the worst moment: after this request read
	 * the note, right before it writes its own. The copy this request has in memory stays as it was.
	 *
	 * @param int    $id   RSVP.
	 * @param string $note The other request's note.
	 * @return void
	 */
	private function another_request_writes_first( int $id, string $note ): void {
		$write = static function ( $check, $object_id, $meta_key ) use ( $id, $note, &$write ) {
			global $wpdb;
			if ( $id !== (int) $object_id || Rsvp_Emails::NOTIFIED !== $meta_key ) {
				return $check;
			}
			remove_filter( 'add_comment_metadata', $write );
			remove_filter( 'update_comment_metadata', $write );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Straight to the database, as another PHP process would have done: this request's cache does not see it.
			$row = $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->commentmeta} WHERE comment_id = %d AND meta_key = %s", $id, Rsvp_Emails::NOTIFIED ) );
			if ( null === $row ) {
				$wpdb->insert(
					$wpdb->commentmeta,
					array(
						'comment_id' => $id,
						'meta_key'   => Rsvp_Emails::NOTIFIED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A test row.
						'meta_value' => $note, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- A test row.
					)
				);
			} else {
				$wpdb->update( $wpdb->commentmeta, array( 'meta_value' => $note ), array( 'meta_id' => (int) $row ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- A test row.
			}
			// phpcs:enable
			return $check;
		};
		add_filter( 'add_comment_metadata', $write, 10, 3 );
		add_filter( 'update_comment_metadata', $write, 10, 3 );
	}

	/**
	 * How many notes an RSVP has in the database.
	 *
	 * @param int $id RSVP.
	 * @return int
	 */
	private function notes( int $id ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Counts the rows themselves.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->commentmeta} WHERE comment_id = %d AND meta_key = %s", $id, Rsvp_Emails::NOTIFIED ) );
	}

	public function test_a_new_answer_two_requests_report_at_once_sends_one_email(): void {
		$this->emails_on();
		$event = $this->event();
		$id    = $this->answer( $event, 'twice@example.org', 'attending', 1 );
		// The other request sent its email and wrote its note first.
		$this->another_request_writes_first( $id, 'attending|1' );
		Rsvp_Emails::send_now();
		$this->assertSame( array(), $this->sent(), 'The other request reported it: nothing from this one.' );
		$this->assertSame( 1, $this->notes( $id ), 'One note: the one of the other request.' );
		$this->assertSame( 'attending|1', get_comment_meta( $id, Rsvp_Emails::NOTIFIED, true ) );
		$this->assertFalse( Rsvp_Emails::run( $id ), 'And nothing later.' );
		$this->assertSame( array(), $this->sent() );
	}

	public function test_a_change_two_requests_report_at_once_sends_one_email(): void {
		$this->emails_on();
		$event = $this->event();
		$id    = $this->answer( $event, 'pat@example.org', 'attending' );
		Rsvp_Emails::send_now();
		$this->assertCount( 1, $this->sent() );
		reset_phpmailer_instance();

		$this->answer( $event, 'pat@example.org', 'attending', 2 );
		$this->another_request_writes_first( $id, 'attending|2' );
		Rsvp_Emails::send_now();
		$this->assertSame( array(), $this->sent(), 'The other request reported the change.' );
		$this->assertSame( 1, $this->notes( $id ) );
		$this->assertSame( 'attending|2', get_comment_meta( $id, Rsvp_Emails::NOTIFIED, true ) );
	}

	public function test_a_newer_change_is_still_reported_after_another_request_reported_an_older_one(): void {
		$this->emails_on();
		$event = $this->event();
		$id    = $this->answer( $event, 'rae@example.org', 'attending' );
		Rsvp_Emails::send_now();
		reset_phpmailer_instance();

		// The other request reported one guest; this request already sees two.
		$this->answer( $event, 'rae@example.org', 'attending', 2 );
		$this->another_request_writes_first( $id, 'attending|1' );
		Rsvp_Emails::send_now();
		$sent = $this->sent();
		$this->assertCount( 1, $sent );
		$this->assertStringContainsString( 'Guests: 2 (before: 1)', $sent[0]->body, 'Compared with what the other request said.' );
		$this->assertSame( 'attending|2', get_comment_meta( $id, Rsvp_Emails::NOTIFIED, true ) );
	}

	public function test_a_note_written_by_an_earlier_version_is_read(): void {
		$this->emails_on();
		$event = $this->event();
		$id    = $this->answer( $event, 'old@example.org', 'attending' );
		// As version 0.2.1 left it after its email, long ago: the note, and nothing counted.
		$this->run_cron();
		delete_transient( Rsvp_Emails::TALLY . md5( $event . '|old@example.org' ) );
		update_comment_meta( $id, Rsvp_Emails::NOTIFIED, 'attending|0' );
		reset_phpmailer_instance();

		$this->answer( $event, 'old@example.org', 'attending', 2 );
		Rsvp_Emails::send_now();
		$sent = $this->sent();
		$this->assertCount( 1, $sent );
		$this->assertStringContainsString( 'changed their RSVP', $sent[0]->subject, 'Not a new RSVP.' );
		$this->assertStringContainsString( 'Guests: 2 (before: 0)', $sent[0]->body );
		$this->assertSame( 'attending|2', get_comment_meta( $id, Rsvp_Emails::NOTIFIED, true ) );
	}

	public function test_a_cancellation_two_requests_report_at_once_sends_one_email(): void {
		$this->emails_on();
		$event = $this->event();
		$id    = $this->answer( $event, 'gone@example.org', 'attending' );
		$this->run_cron();
		reset_phpmailer_instance();

		// GatherPress removes the answer: the RSVP goes to the trash. WP-Cron, the backup, starts before the request ends.
		$this->answer( $event, 'gone@example.org', 'no_status' );
		$waiting = array();
		foreach ( _get_cron_array() as $hooks ) {
			foreach ( $hooks[ Rsvp_Emails::REMOVED_HOOK ] ?? array() as $planned ) {
				$waiting[] = $planned['args'][0];
			}
		}
		$this->assertCount( 1, $waiting );
		$this->assertSame( $id, $waiting[0]['id'], 'The report names its RSVP.' );
		do_action( Rsvp_Emails::REMOVED_HOOK, $waiting[0] );
		$this->assertCount( 1, $this->sent(), 'Sent by WP-Cron.' );
		Rsvp_Emails::send_now();
		$this->assertCount( 1, $this->sent(), 'Not again at the end of the request.' );
		$this->assertFalse( Rsvp_Emails::run_removed( $waiting[0] ), 'Nor ever.' );
		$this->assertStringContainsString( 'canceled for', $this->sent()[0]->subject );

		// A report planned by an earlier version has no ID: still sent.
		unset( $waiting[0]['id'] );
		$this->assertTrue( Rsvp_Emails::run_removed( $waiting[0] ) );
	}

	public function test_many_changes_in_a_short_time_send_a_few_emails_then_one_about_where_things_stand(): void {
		$this->emails_on();
		$event = $this->event();
		$id    = $this->answer( $event, 'flip@example.org', 'attending' );
		Rsvp_Emails::send_now();
		$this->answer( $event, 'flip@example.org', 'not_attending' );
		Rsvp_Emails::send_now();
		$this->answer( $event, 'flip@example.org', 'attending', 1 );
		Rsvp_Emails::send_now();
		$this->assertCount( Rsvp_Emails::BURST, $this->sent(), 'An answer and two corrections: all sent at once.' );
		reset_phpmailer_instance();

		// On and on: nothing more for now, one WP-Cron event for when the time is over.
		foreach ( array( 'not_attending', 'attending', 'not_attending' ) as $status ) {
			$this->answer( $event, 'flip@example.org', $status );
			Rsvp_Emails::send_now();
		}
		$this->assertSame( array(), $this->sent() );
		$this->assertSame( 'attending|1', get_comment_meta( $id, Rsvp_Emails::NOTIFIED, true ), 'The note still says what the last email said.' );
		$this->assertFalse( wp_next_scheduled( Rsvp_Emails::HOOK, array( $id ) ) );
		$when = wp_next_scheduled( Rsvp_Emails::SUMMARY_HOOK, array( $event, 'flip@example.org' ) );
		$this->assertEqualsWithDelta( time() + Rsvp_Emails::WINDOW, $when, 5, 'When the time is over.' );
		$this->assertFalse( Rsvp_Emails::summary( $event, 'flip@example.org' ), 'Too soon: still nothing.' );
		$this->assertSame( array(), $this->sent() );

		// Someone else's answer for the same event, and this person's for another event, are not held back.
		$this->answer( $event, 'calm@example.org', 'attending' );
		$this->answer( $this->event( 'Another day' ), 'flip@example.org', 'attending' );
		Rsvp_Emails::send_now();
		$this->assertCount( 2, $this->sent() );
		reset_phpmailer_instance();

		// The time is over: one email, about the RSVP as it is now.
		$this->time_is_over( $event, 'flip@example.org' );
		$this->run_cron();
		$sent = $this->sent();
		$this->assertCount( 1, $sent );
		$this->assertStringContainsString( 'canceled for', $sent[0]->subject );
		$this->assertStringContainsString( 'Answer: Not attending (before: Attending)', $sent[0]->body );
		$this->assertSame( 'not_attending|0', get_comment_meta( $id, Rsvp_Emails::NOTIFIED, true ) );
		$this->assertFalse( wp_next_scheduled( Rsvp_Emails::SUMMARY_HOOK, array( $event, 'flip@example.org' ) ) );
	}

	public function test_taking_the_answer_back_and_answering_again_does_not_get_around_the_limit(): void {
		$this->emails_on();
		$event = $this->event();
		$ids   = array();
		// Each round: GatherPress trashes the RSVP (a cancellation), and the next answer is a new RSVP.
		for ( $round = 0; $round < 5; $round++ ) {
			$ids[] = $this->answer( $event, 'loop@example.org', 'attending' );
			Rsvp_Emails::send_now();
			$this->answer( $event, 'loop@example.org', 'no_status' );
			Rsvp_Emails::send_now();
		}
		$this->assertCount( 5, array_unique( $ids ), 'A new RSVP each time.' );
		$sent = $this->sent();
		$this->assertCount( Rsvp_Emails::BURST, $sent, 'Ten changes, three emails: new RSVPs and cancellations count together.' );
		$this->assertStringContainsString( 'New RSVP from', $sent[0]->subject );
		$this->assertStringContainsString( 'canceled for', $sent[1]->subject );
		$this->assertStringContainsString( 'New RSVP from', $sent[2]->subject );
		$planned = 0;
		foreach ( _get_cron_array() as $hooks ) {
			$planned += count( $hooks[ Rsvp_Emails::SUMMARY_HOOK ] ?? array() );
		}
		$this->assertSame( 1, $planned, 'One email planned for when the time is over, not one per change.' );
		reset_phpmailer_instance();

		// The time is over, and the person does not come: the last email said they do, so one cancellation.
		$this->time_is_over( $event, 'loop@example.org' );
		$this->run_cron();
		$sent = $this->sent();
		$this->assertCount( 1, $sent );
		$this->assertStringContainsString( 'canceled for', $sent[0]->subject );
		$this->assertStringContainsString( 'Email: loop@example.org', $sent[0]->body );
		$this->assertStringContainsString( 'Answer: No answer (before: Attending)', $sent[0]->body );
		$this->assertFalse( Rsvp_Emails::summary( $event, 'loop@example.org' ), 'Said: nothing more.' );
	}

	public function test_after_the_limit_a_last_answer_is_reported_when_the_time_is_over(): void {
		$this->emails_on();
		$event  = $this->event();
		$member = $this->user( 'subscriber' );
		$email  = get_userdata( $member )->user_email;
		wp_set_current_user( $member );
		for ( $round = 0; $round < 2; $round++ ) {
			$this->answer( $event, $member, 'attending' );
			Rsvp_Emails::send_now();
			$this->answer( $event, $member, 'no_status' );
			Rsvp_Emails::send_now();
		}
		$this->assertCount( Rsvp_Emails::BURST, $this->sent(), 'New, canceled, new; the second cancellation is held back.' );
		reset_phpmailer_instance();
		$last = $this->answer( $event, $member, 'attending', 2 );
		Rsvp_Emails::send_now();
		$this->assertSame( array(), $this->sent() );
		$this->assertSame( '', get_comment_meta( $last, Rsvp_Emails::NOTIFIED, true ), 'Not reported yet.' );
		$this->assertSame( $last, (int) \Flotille\Bridge_To_GatherPress\Gatherpress::rsvp_of( $event, $email )->comment_ID, 'Found by the account\'s address.' );
		$this->assertNull( \Flotille\Bridge_To_GatherPress\Gatherpress::rsvp_of( $this->event( 'Another day' ), $email ) );

		$this->time_is_over( $event, $email );
		$this->run_cron();
		$sent = $this->sent();
		$this->assertCount( 1, $sent, 'One email about the RSVP as it is.' );
		$this->assertStringContainsString( 'New RSVP from', $sent[0]->subject );
		$this->assertStringContainsString( 'Guests: 2', $sent[0]->body );
		$this->assertSame( 'attending|2', get_comment_meta( $last, Rsvp_Emails::NOTIFIED, true ) );
	}

	public function test_after_the_limit_an_answer_made_again_as_the_last_email_said_sends_nothing(): void {
		$this->emails_on();
		$event = $this->event();
		$this->answer( $event, 'same@example.org', 'attending' );
		Rsvp_Emails::send_now();
		$this->answer( $event, 'same@example.org', 'no_status' );
		Rsvp_Emails::send_now();
		$this->answer( $event, 'same@example.org', 'attending' );
		Rsvp_Emails::send_now();
		$this->assertCount( Rsvp_Emails::BURST, $this->sent(), 'The last email says: attending.' );
		reset_phpmailer_instance();
		$this->answer( $event, 'same@example.org', 'no_status' );
		Rsvp_Emails::send_now();
		$again = $this->answer( $event, 'same@example.org', 'attending' );
		Rsvp_Emails::send_now();

		$this->time_is_over( $event, 'same@example.org' );
		$this->run_cron();
		$this->assertSame( array(), $this->sent(), 'Attending, as the last email said: nothing to report.' );
		$this->assertSame( 'attending|0', get_comment_meta( $again, Rsvp_Emails::NOTIFIED, true ), 'Noted on the new RSVP.' );

		// A later change of that RSVP is a change, not a new RSVP.
		$this->answer( $event, 'same@example.org', 'attending', 1 );
		Rsvp_Emails::send_now();
		$this->assertCount( 1, $this->sent() );
		$this->assertStringContainsString( 'changed their RSVP', $this->sent()[0]->subject );
	}

	public function test_back_to_what_the_last_email_said_sends_nothing_when_the_time_is_over(): void {
		$this->emails_on();
		$event = $this->event();
		$this->answer( $event, 'yoyo@example.org', 'attending' );
		Rsvp_Emails::send_now();
		$this->answer( $event, 'yoyo@example.org', 'attending', 1 );
		Rsvp_Emails::send_now();
		$this->answer( $event, 'yoyo@example.org', 'attending' );
		Rsvp_Emails::send_now();
		$this->assertCount( Rsvp_Emails::BURST, $this->sent() );
		reset_phpmailer_instance();

		$this->answer( $event, 'yoyo@example.org', 'not_attending' );
		Rsvp_Emails::send_now();
		$this->assertNotFalse( wp_next_scheduled( Rsvp_Emails::SUMMARY_HOOK, array( $event, 'yoyo@example.org' ) ), 'Held back.' );
		$this->answer( $event, 'yoyo@example.org', 'attending' );
		Rsvp_Emails::send_now();
		$this->time_is_over( $event, 'yoyo@example.org' );
		$this->run_cron();
		$this->assertSame( array(), $this->sent(), 'As the last email said: nothing to report.' );
	}

	public function test_without_totals_from_gatherpress_the_email_still_goes_without_them(): void {
		$this->emails_on();
		$event = $this->event();
		$this->answer( $event, 'safe@example.org', 'attending', 1 );
		\Flotille\Bridge_To_GatherPress\Gatherpress::use_stand_in(
			static function () {
				throw new Error( 'Call to undefined method GatherPress\\Core\\Event\\Event::get_display_datetime()' );
			}
		);
		$lines = $this->logged( array( Rsvp_Emails::class, 'send_now' ) );
		$sent  = $this->sent();
		$this->assertCount( 1, $sent, 'No fatal error at the end of the request: the email is sent.' );
		$this->assertStringContainsString( 'Answer: Attending', $sent[0]->body );
		$this->assertStringContainsString( 'Guests: 1', $sent[0]->body );
		$this->assertStringNotContainsString( 'Attending now', $sent[0]->body, 'No totals rather than wrong ones.' );
		$this->assertStringNotContainsString( 'Date:', $sent[0]->body );
		$this->assertCount( 1, $lines, 'Said once, in PHP\'s error log.' );
		$this->assertStringContainsString( 'GatherPress answered', $lines[0] );
	}
}
