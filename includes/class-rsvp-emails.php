<?php
/**
 * RSVP emails (feature `rsvp_emails`): an email to the site's chosen recipients when someone answers an event's RSVP,
 * changes the answer or the number of guests, or cancels. GatherPress itself sends none to organizers.
 *
 * - When: once the RSVP is approved (GatherPress approves an RSVP made with an email address when its link is opened),
 *   on its response, guest count and approval, and when an approved RSVP is trashed or deleted (GatherPress trashes
 *   an RSVP whose answer is taken back). Changes made by organizers send nothing (on the dashboard's screens, or to
 *   another person's RSVP from the event editor): whoever makes them knows.
 * - How: at the end of the request that made the change (send_now(), on `shutdown`), the RSVP's response and guests
 *   are compared with what the last email said (comment meta NOTIFIED), so several changes in a row send one email,
 *   and a change back to the same answer sends none. A WP-Cron event per RSVP is the backup, for a request that does
 *   not get that far. (WP-Cron alone waited for hours behind a page cache.)
 * - Once: the request and its WP-Cron backup can report the same thing at the same moment. For a change, whoever
 *   sends first writes the new note over the note it read, in one database query that names the old note (run()); the
 *   other one's query changes nothing, so it reads again and finds nothing left to say. For an RSVP that went, a
 *   token made when it went is taken away in one query, and only who took it sends (run_removed()).
 * - Not too many: at most BURST emails within WINDOW seconds about one person's answers for one event, whatever the
 *   kind of email, and also when the person takes the answer back and answers again (each time a new RSVP for
 *   GatherPress). What comes after is not sent; when the time is over, one email says where things stand (summary(),
 *   through WP-Cron): the person's RSVP as it is then, or a cancellation when there is none and the last email said
 *   the person comes.
 * - What: plain text in the site's language (switched to, whatever the request's language): the event, its date, the person (Reply-To is their address), the
 *   answer and guests now and before, the event's totals, links to the event and its RSVPs screen. From: the RSVP
 *   address of Senders when that feature is on.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

use WP_Comment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Emails about RSVPs.
 *
 * @phpstan-import-type State from Gatherpress
 * @phpstan-type Removed array{id: int, event: int, name: string, email: string, status: string, guests: int}
 */
final class Rsvp_Emails {

	/** WP-Cron hook: an RSVP to compare and maybe report (argument: its ID). */
	public const HOOK = 'flotille_bridge_to_gatherpress_rsvp_email';

	/** WP-Cron hook: a deleted RSVP to report (argument: what it was). */
	public const REMOVED_HOOK = 'flotille_bridge_to_gatherpress_rsvp_removed';

	/** WP-Cron hook: where things stand for a person and an event after too many emails (arguments: event, address). */
	public const SUMMARY_HOOK = 'flotille_bridge_to_gatherpress_rsvp_summary';

	/** Comment meta: the response and guests the last email reported, "status|guests". */
	public const NOTIFIED = '_flotille_bridge_to_gatherpress_notified';

	/** Most emails about one person's answers for one event within WINDOW. */
	public const BURST = 3;

	/** Seconds in which at most BURST emails are sent about one person's answers for one event. */
	public const WINDOW = 600;

	/**
	 * Transient (name and a hash of event and email address): the emails sent lately about one person's answers for
	 * one event: when those now counted began, how many they are, the person's name and what the last one said.
	 */
	public const TALLY = 'flotille_bridge_to_gatherpress_rsvp_';

	/** Transient (name and an RSVP's ID): an RSVP that went, until its cancellation is sent. */
	public const REMOVED = 'flotille_bridge_to_gatherpress_removed_';

	/** Priority of send_now() on `shutdown`. */
	public const PRIORITY = 100;

	/** Kinds of email. */
	public const NEW = 'new';

	public const CHANGE = 'change';

	public const CANCEL = 'cancel';

	/**
	 * RSVPs already scheduled in this request.
	 *
	 * @var array<int, true>
	 */
	private static array $scheduled = array();

	/**
	 * Deleted RSVPs to report at the end of this request.
	 *
	 * @var array<int, Removed>
	 */
	private static array $removed = array();

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'set_object_terms', array( __CLASS__, 'on_terms' ), 10, 4 );
		add_action( 'transition_comment_status', array( __CLASS__, 'on_status' ), 10, 3 );
		foreach ( array( 'added_comment_meta', 'updated_comment_meta', 'deleted_comment_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_meta' ), 10, 3 );
		}
		add_action( 'delete_comment', array( __CLASS__, 'on_delete' ), 10, 2 );
		add_action( self::HOOK, array( __CLASS__, 'on_cron' ) );
		add_action( self::REMOVED_HOOK, array( __CLASS__, 'on_cron_removed' ) );
		add_action( self::SUMMARY_HOOK, array( __CLASS__, 'on_cron_summary' ), 10, 2 );
	}

	/**
	 * WP-Cron: an RSVP to compare (run()).
	 *
	 * @param mixed $comment_id Comment ID.
	 * @return void
	 */
	public static function on_cron( $comment_id ): void {
		self::run( $comment_id );
	}

	/**
	 * WP-Cron: a deleted RSVP to report (run_removed()).
	 *
	 * @param mixed $removed What it was.
	 * @return void
	 */
	public static function on_cron_removed( $removed ): void {
		self::run_removed( $removed );
	}

	/**
	 * WP-Cron: the time of too many emails about a person and an event is over (summary()).
	 *
	 * @param mixed $event Event ID.
	 * @param mixed $email The person's email address.
	 * @return void
	 */
	public static function on_cron_summary( $event, $email = '' ): void {
		self::summary( $event, $email );
	}

	/**
	 * A response was set.
	 *
	 * @param mixed $object_id Object (an RSVP's ID for the response taxonomy).
	 * @param mixed $terms     Terms.
	 * @param mixed $tt_ids    Term taxonomy IDs.
	 * @param mixed $taxonomy  Taxonomy.
	 * @return void
	 */
	public static function on_terms( $object_id, $terms = null, $tt_ids = null, $taxonomy = '' ): void {
		if ( Gatherpress::STATUS_TAXONOMY === $taxonomy && is_numeric( $object_id ) ) {
			self::schedule( (int) $object_id );
		}
	}

	/**
	 * An RSVP was approved, or moved to the trash (GatherPress trashes an RSVP whose answer is taken back, unless the
	 * site empties its trash at once).
	 *
	 * @param mixed $new_status New status.
	 * @param mixed $old_status Old status.
	 * @param mixed $comment    Comment.
	 * @return void
	 */
	public static function on_status( $new_status, $old_status = '', $comment = null ): void {
		if ( ! $comment instanceof WP_Comment ) {
			return;
		}
		if ( 'approved' === $new_status ) {
			self::schedule( (int) $comment->comment_ID );
		} elseif ( 'trash' === $new_status && 'approved' === $old_status ) {
			self::removed( $comment );
		}
	}

	/**
	 * A guest count was set or removed.
	 *
	 * @param mixed $meta_id   Meta ID.
	 * @param mixed $object_id Comment ID.
	 * @param mixed $meta_key  Meta key.
	 * @return void
	 */
	public static function on_meta( $meta_id, $object_id = 0, $meta_key = '' ): void {
		if ( Gatherpress::GUESTS_META === $meta_key && is_numeric( $object_id ) ) {
			self::schedule( (int) $object_id );
		}
	}

	/**
	 * An RSVP is about to be deleted.
	 *
	 * @param mixed $comment_id Comment ID.
	 * @param mixed $comment    Comment.
	 * @return void
	 */
	public static function on_delete( $comment_id, $comment = null ): void {
		if ( $comment instanceof WP_Comment && '1' === (string) $comment->comment_approved ) {
			self::removed( $comment );
		}
	}

	/**
	 * An approved RSVP is going (trashed or deleted): when it had an answer, its last state is scheduled for an email.
	 *
	 * @param WP_Comment $comment Comment.
	 * @return void
	 */
	private static function removed( WP_Comment $comment ): void {
		$rsvp = Gatherpress::rsvp( $comment );
		if ( null === $rsvp || self::by_organizer( $rsvp ) ) {
			return;
		}
		$state = Gatherpress::state( $rsvp );
		if ( Gatherpress::NO_STATUS === $state['status'] ) {
			return;
		}
		$person   = Gatherpress::person( $rsvp );
		$snapshot = array(
			'id'     => (int) $rsvp->comment_ID,
			'event'  => (int) $rsvp->comment_post_ID,
			'name'   => $person['name'],
			'email'  => $person['email'],
			'status' => $state['status'],
			'guests' => $state['guests'],
		);
		// The token only one sender can take (run_removed()): made before anything can send.
		set_transient( self::REMOVED . $snapshot['id'], 1, DAY_IN_SECONDS );
		wp_schedule_single_event( time(), self::REMOVED_HOOK, array( $snapshot ) );
		self::$removed[] = $snapshot;
		self::defer();
	}

	/**
	 * Schedules an RSVP's comparison (once per request; WP-Cron also refuses a second one while the first waits).
	 *
	 * @param int $comment_id Comment ID.
	 * @return void
	 */
	public static function schedule( int $comment_id ): void {
		if ( isset( self::$scheduled[ $comment_id ] ) ) {
			return;
		}
		$rsvp = Gatherpress::rsvp( $comment_id );
		if ( null === $rsvp || self::by_organizer( $rsvp ) ) {
			return;
		}
		self::$scheduled[ $comment_id ] = true;
		if ( false === wp_next_scheduled( self::HOOK, array( $comment_id ) ) ) {
			wp_schedule_single_event( time(), self::HOOK, array( $comment_id ) );
		}
		self::defer();
	}

	/**
	 * Hooks send_now() to the end of this request, once.
	 *
	 * @return void
	 */
	private static function defer(): void {
		if ( ! wp_doing_cron() && false === has_action( 'shutdown', array( __CLASS__, 'send_now' ) ) ) {
			// Late, so whatever else prints at the end of the request does so before the response is finished.
			add_action( 'shutdown', array( __CLASS__, 'send_now' ), self::PRIORITY );
		}
	}

	/**
	 * At the end of the request that changed RSVPs (`shutdown`): sends their emails now, and takes their WP-Cron
	 * events away. WP-Cron alone is not enough: with a page cache, the next pages a visitor sees can all come from the
	 * cache and never start WP-Cron, so an email could wait for hours. The WP-Cron events stay only when this does not
	 * run (a fatal error first, for example); an RSVP already reported is never reported twice (run()).
	 *
	 * @return void
	 */
	public static function send_now(): void {
		// The visitor's answer is complete: finish the response first, as core's wp-cron.php does, so a slow mail
		// server never keeps the visitor waiting.
		if ( 'cli' !== PHP_SAPI ) {
			if ( function_exists( 'fastcgi_finish_request' ) ) {
				fastcgi_finish_request();
			} elseif ( function_exists( 'litespeed_finish_request' ) ) {
				litespeed_finish_request();
			}
		}
		foreach ( array_keys( self::$scheduled ) as $comment_id ) {
			self::run( $comment_id );
			wp_clear_scheduled_hook( self::HOOK, array( $comment_id ) );
		}
		foreach ( self::$removed as $snapshot ) {
			self::run_removed( $snapshot );
			wp_clear_scheduled_hook( self::REMOVED_HOOK, array( $snapshot ) );
		}
		self::reset();
	}

	/**
	 * Forgets the RSVPs of this request (after send_now(), and for the tests, which make many changes in one request).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$scheduled = array();
		self::$removed   = array();
		remove_action( 'shutdown', array( __CLASS__, 'send_now' ), self::PRIORITY );
	}

	/**
	 * Compares an RSVP with what the last email said, and sends an email when it changed.
	 *
	 * Two requests can do this for the same change at the same moment (the request that made the change and its
	 * WP-Cron backup, or two requests of the same person), each with its own copy of the note in memory. The new note
	 * is therefore written over the note that was read, in one query that names it: when another request wrote first,
	 * nothing is changed here, the note is read again from the database, and usually nothing is left to say.
	 *
	 * @param mixed $comment_id Comment ID.
	 * @return bool Whether an email was sent.
	 */
	public static function run( $comment_id ): bool {
		$rsvp = is_numeric( $comment_id ) ? Gatherpress::rsvp( (int) $comment_id ) : null;
		if ( null === $rsvp || '1' !== (string) $rsvp->comment_approved ) {
			return false;
		}
		$id     = (int) $rsvp->comment_ID;
		$event  = (int) $rsvp->comment_post_ID;
		$person = Gatherpress::person( $rsvp );
		for ( $try = 0; $try < 3; ++$try ) {
			$now    = Gatherpress::state( $rsvp );
			$raw    = get_comment_meta( $id, self::NOTIFIED, true );
			$raw    = is_string( $raw ) ? $raw : '';
			$before = self::note( $raw );
			if ( $before === $now || ( null === $before && Gatherpress::NO_STATUS === $now['status'] ) ) {
				return false;
			}
			$kind = self::NEW;
			if ( null !== $before ) {
				$kind = 'not_attending' === $now['status'] || Gatherpress::NO_STATUS === $now['status'] ? self::CANCEL : self::CHANGE;
			}
			// Too many emails about this person and event: the note stays as it is, so the email that says where things
			// stand, when the time is over, still has this change to report (summary()).
			$until = self::wanted( $kind ) ? self::limited( $event, $person['name'], $person['email'] ) : 0;
			if ( 0 !== $until ) {
				self::hold( $event, $person['email'], $until );
				return false;
			}
			$next = $now['status'] . '|' . $now['guests'];
			// Known limit: an RSVP's very first note is added "unique", which WordPress checks with one query and writes
			// with another: two requests in the same instant could both add it and both send. The change of a note
			// (update with the note it replaces) is one query and has no such gap.
			$won = '' === $raw ? add_comment_meta( $id, self::NOTIFIED, $next, true ) : update_comment_meta( $id, self::NOTIFIED, $next, $raw );
			if ( $won ) {
				return self::send( $kind, $event, $person['name'], $person['email'], $now, $before );
			}
			// Another request wrote its note first: forget the copy in memory and compare again.
			wp_cache_delete( $id, 'comment_meta' );
		}
		return false;
	}

	/**
	 * The emails sent lately about one person's answers for one event (TALLY).
	 *
	 * @param int    $event Event ID.
	 * @param string $name  Person's name (the key only when there is no address).
	 * @param string $email Person's email address.
	 * @return array{key: string, since: int, sent: int, name: string, last: string} `since` and `sent` of the WINDOW that
	 *                      runs now (0 when none does); `last`: what the last email said, "status|guests".
	 */
	private static function tally( int $event, string $name, string $email ): array {
		$key   = self::TALLY . md5( $event . '|' . strtolower( '' !== $email ? $email : $name ) );
		$saved = get_transient( $key );
		$saved = is_array( $saved ) ? $saved : array();
		$since = is_numeric( $saved['since'] ?? null ) ? (int) $saved['since'] : 0;
		$runs  = time() - $since < self::WINDOW;
		return array(
			'key'   => $key,
			'since' => $runs ? $since : 0,
			'sent'  => $runs && is_numeric( $saved['sent'] ?? null ) ? (int) $saved['sent'] : 0,
			'name'  => is_string( $saved['name'] ?? null ) ? $saved['name'] : '',
			'last'  => is_string( $saved['last'] ?? null ) ? $saved['last'] : '',
		);
	}

	/**
	 * Until when no more email goes out about a person's answers for an event: 0 while one may.
	 *
	 * @param int    $event Event ID.
	 * @param string $name  Person's name.
	 * @param string $email Person's email address.
	 * @return int Unix time, or 0.
	 */
	private static function limited( int $event, string $name, string $email ): int {
		$tally = self::tally( $event, $name, $email );
		return $tally['sent'] >= self::BURST ? $tally['since'] + self::WINDOW : 0;
	}

	/**
	 * An email is not sent (too many): one WP-Cron event per person and event says where things stand when the time
	 * is over (WP-Cron refuses a second one for the same person, event and time). Without an email address the
	 * person's RSVP could not be found again then: nothing is planned.
	 *
	 * @param int    $event Event ID.
	 * @param string $email Person's email address.
	 * @param int    $time  When the time is over (Unix time).
	 * @return void
	 */
	private static function hold( int $event, string $email, int $time ): void {
		if ( '' !== $email ) {
			wp_schedule_single_event( $time, self::SUMMARY_HOOK, array( $event, $email ) );
		}
	}

	/**
	 * The time of too many emails about one person and one event is over: one email about where things stand. With an
	 * RSVP of that person for the event, it is compared with what its last email said, as always (run()); a new RSVP
	 * that says what the last email about the person said is only noted. Without one, a cancellation goes out when the
	 * last email sent said the person comes.
	 *
	 * @param mixed $event Event ID.
	 * @param mixed $email The person's email address.
	 * @return bool Whether an email was sent.
	 */
	public static function summary( $event, $email ): bool {
		if ( ! is_numeric( $event ) || ! is_string( $email ) || ! is_email( $email ) ) {
			return false;
		}
		$event = (int) $event;
		$rsvp  = Gatherpress::rsvp_of( $event, $email );
		$tally = self::tally( $event, '', $email );
		$last  = self::note( $tally['last'] );
		if ( null !== $rsvp ) {
			$id = (int) $rsvp->comment_ID;
			// Answered again exactly as the last email said (a new RSVP for GatherPress, without a note): noted only.
			if ( '' === get_comment_meta( $id, self::NOTIFIED, true ) && Gatherpress::state( $rsvp ) === $last && add_comment_meta( $id, self::NOTIFIED, $tally['last'], true ) ) {
				return false;
			}
			return self::run( $id );
		}
		if ( null === $last || ! in_array( $last['status'], array( 'attending', 'waiting_list' ), true ) ) {
			return false;
		}
		return self::send(
			self::CANCEL,
			$event,
			$tally['name'],
			$email,
			array(
				'status' => Gatherpress::NO_STATUS,
				'guests' => 0,
			),
			$last
		);
	}

	/**
	 * Whether emails of a kind are sent at all.
	 *
	 * @param string $kind NEW, CHANGE or CANCEL.
	 * @return bool
	 */
	private static function wanted( string $kind ): bool {
		$settings = Settings::get();
		return $settings['rsvp_emails'] && match ( $kind ) {
			self::NEW    => $settings['notify_new'],
			self::CHANGE => $settings['notify_change'],
			default      => $settings['notify_cancel'],
		};
	}

	/**
	 * Reports a deleted RSVP.
	 *
	 * @param mixed $removed What it was (Removed).
	 * @return bool Whether an email was sent.
	 */
	public static function run_removed( $removed ): bool {
		if ( ! is_array( $removed ) || ! is_numeric( $removed['event'] ?? null ) ) {
			return false;
		}
		// The request and its WP-Cron backup can both get here: the token made when the RSVP went is deleted in one
		// query, and only who deleted it sends. A report planned by an earlier version has no ID: it is sent.
		if ( is_numeric( $removed['id'] ?? null ) && ! delete_transient( self::REMOVED . (int) $removed['id'] ) ) {
			return false;
		}
		return self::send(
			self::CANCEL,
			(int) $removed['event'],
			is_string( $removed['name'] ?? null ) ? $removed['name'] : '',
			is_string( $removed['email'] ?? null ) ? $removed['email'] : '',
			array(
				'status' => Gatherpress::NO_STATUS,
				'guests' => 0,
			),
			array(
				'status' => is_string( $removed['status'] ?? null ) ? $removed['status'] : Gatherpress::NO_STATUS,
				'guests' => is_numeric( $removed['guests'] ?? null ) ? (int) $removed['guests'] : 0,
			)
		);
	}

	/**
	 * Sends an email of a kind to the recipients, when that kind is on.
	 *
	 * @param string     $kind   NEW, CHANGE or CANCEL.
	 * @param int        $event  Event ID.
	 * @param string     $name   Person's name.
	 * @param string     $email  Person's email address.
	 * @param array      $now    Response and guests now.
	 * @param array|null $before What the last email said (null for a new RSVP).
	 * @phpstan-param State      $now
	 * @phpstan-param State|null $before
	 * @return bool Whether it was sent.
	 */
	public static function send( string $kind, int $event, string $name, string $email, array $now, ?array $before ): bool {
		$recipients = Settings::recipients();
		if ( ! self::wanted( $kind ) || array() === $recipients || ! get_post( $event ) ) {
			return false;
		}
		// Every email goes through here, so every kind counts, and a new RSVP of the same person for the same event too.
		$tally = self::tally( $event, $name, $email );
		if ( $tally['sent'] >= self::BURST ) {
			self::hold( $event, $email, $tally['since'] + self::WINDOW );
			return false;
		}
		// Kept longer than the time counted: summary() still reads what the last email said.
		set_transient(
			$tally['key'],
			array(
				'since' => 0 !== $tally['since'] ? $tally['since'] : time(),
				'sent'  => $tally['sent'] + 1,
				'name'  => $name,
				'last'  => $now['status'] . '|' . $now['guests'],
			),
			2 * self::WINDOW
		);
		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( is_email( $email ) ) {
			$headers[] = '' !== $name ? sprintf( 'Reply-To: %1$s <%2$s>', str_replace( array( '"', '<', '>', ',', ';' ), '', $name ), $email ) : 'Reply-To: ' . $email;
		}
		$headers = Senders::with_from( $headers, Senders::RSVP );
		// In the site's language, also when a visitor's request in another language sends it (Polylang and the like).
		$switched = switch_to_locale( self::site_locale() );
		$mail     = self::compose( $kind, $event, $name, $email, $now, $before );
		if ( $switched ) {
			restore_previous_locale();
		}
		return wp_mail( $recipients, $mail['subject'], $mail['body'], is_array( $headers ) ? $headers : array() );
	}

	/**
	 * Subject and text of an email.
	 *
	 * @param string     $kind   NEW, CHANGE or CANCEL.
	 * @param int        $event  Event ID.
	 * @param string     $name   Person's name.
	 * @param string     $email  Person's email address.
	 * @param array      $now    Response and guests now.
	 * @param array|null $before What the last email said.
	 * @phpstan-param State      $now
	 * @phpstan-param State|null $before
	 * @return array{subject: string, body: string}
	 */
	public static function compose( string $kind, int $event, string $name, string $email, array $now, ?array $before ): array {
		$site  = Gatherpress::plain( get_bloginfo( 'name' ) );
		$title = Gatherpress::plain( get_the_title( $event ) );
		$who   = '' !== $name ? $name : $email;
		switch ( $kind ) {
			case self::CANCEL:
				/* translators: 1: site name, 2: person's name, 3: event title. */
				$subject = __( '[%1$s] %2$s canceled for %3$s', 'flotille-bridge-to-gatherpress' );
				break;
			case self::CHANGE:
				/* translators: 1: site name, 2: person's name, 3: event title. */
				$subject = __( '[%1$s] %2$s changed their RSVP for %3$s', 'flotille-bridge-to-gatherpress' );
				break;
			default:
				/* translators: 1: site name, 2: person's name, 3: event title. */
				$subject = __( '[%1$s] New RSVP from %2$s for %3$s', 'flotille-bridge-to-gatherpress' );
		}
		$lines = array(
			/* translators: %s: event title. */
			sprintf( __( 'Event: %s', 'flotille-bridge-to-gatherpress' ), $title ),
		);
		$date  = Gatherpress::date( $event );
		if ( '' !== $date ) {
			/* translators: %s: the event's date and time. */
			$lines[] = sprintf( __( 'Date: %s', 'flotille-bridge-to-gatherpress' ), $date );
		}
		$lines[] = '';
		if ( '' !== $name ) {
			/* translators: %s: person's name. */
			$lines[] = sprintf( __( 'Name: %s', 'flotille-bridge-to-gatherpress' ), $name );
		}
		if ( '' !== $email ) {
			/* translators: %s: person's email address. */
			$lines[] = sprintf( __( 'Email: %s', 'flotille-bridge-to-gatherpress' ), $email );
		}
		$response = self::status_label( $now['status'] );
		$guests   = number_format_i18n( $now['guests'] );
		if ( null !== $before && $before['status'] !== $now['status'] ) {
			/* translators: 1: the answer now, 2: the answer before. */
			$response = sprintf( _x( '%1$s (before: %2$s)', 'answer now and before', 'flotille-bridge-to-gatherpress' ), $response, self::status_label( $before['status'] ) );
		}
		if ( null !== $before && $before['guests'] !== $now['guests'] ) {
			/* translators: 1: number of guests now, 2: number of guests before. */
			$guests = sprintf( _x( '%1$s (before: %2$s)', 'number of guests now and before', 'flotille-bridge-to-gatherpress' ), $guests, number_format_i18n( $before['guests'] ) );
		}
		/* translators: %s: the person's answer, for example Attending. */
		$lines[] = sprintf( __( 'Answer: %s', 'flotille-bridge-to-gatherpress' ), $response );
		/* translators: %s: number of guests the person brings. */
		$lines[] = sprintf( __( 'Guests: %s', 'flotille-bridge-to-gatherpress' ), $guests );
		$lines[] = '';
		$totals  = Gatherpress::totals( $event );
		// Without totals from GatherPress, the email says nothing about them (never a wrong zero).
		if ( null !== $totals ) {
			/* translators: %s: number of people attending, guests included. */
			$lines[] = sprintf( __( 'Attending now, guests included: %s', 'flotille-bridge-to-gatherpress' ), number_format_i18n( $totals['attending'] ) );
			if ( $totals['waiting_list'] > 0 ) {
				/* translators: %s: number of people on the waiting list, guests included. */
				$lines[] = sprintf( __( 'On the waiting list: %s', 'flotille-bridge-to-gatherpress' ), number_format_i18n( $totals['waiting_list'] ) );
			}
			$lines[] = '';
		}
		/* translators: %s: address of the event's page. */
		$lines[] = sprintf( __( 'Event page: %s', 'flotille-bridge-to-gatherpress' ), (string) get_permalink( $event ) );
		/* translators: %s: address of the event's RSVPs screen in the dashboard. */
		$lines[] = sprintf( __( 'All RSVPs: %s', 'flotille-bridge-to-gatherpress' ), Gatherpress::rsvps_url( $event ) );
		return array(
			'subject' => sprintf( $subject, $site, $who, $title ),
			'body'    => implode( "\n", $lines ) . "\n",
		);
	}

	/**
	 * The site's language (its General setting), whatever the current request's language is.
	 *
	 * @return string
	 */
	public static function site_locale(): string {
		// As core's get_locale() decides, without its `locale` filter (language plugins set the visitor's language
		// there): empty is English (United States); only a site without the setting uses the network's.
		$locale = get_option( 'WPLANG' );
		if ( false === $locale && is_multisite() ) {
			$locale = get_site_option( 'WPLANG' );
		}
		return is_string( $locale ) && '' !== $locale ? $locale : 'en_US';
	}

	/**
	 * An answer in words.
	 *
	 * @param string $status GatherPress's response.
	 * @return string
	 */
	public static function status_label( string $status ): string {
		return match ( $status ) {
			'attending'     => __( 'Attending', 'flotille-bridge-to-gatherpress' ),
			'not_attending' => __( 'Not attending', 'flotille-bridge-to-gatherpress' ),
			'waiting_list'  => __( 'Waiting list', 'flotille-bridge-to-gatherpress' ),
			default         => __( 'No answer', 'flotille-bridge-to-gatherpress' ),
		};
	}

	/**
	 * Reads a note ("status|guests": NOTIFIED, and what a TALLY says the last email said); null when there is none.
	 *
	 * @param string $raw The note, or empty.
	 * @return State|null
	 */
	private static function note( string $raw ): ?array {
		if ( ! str_contains( $raw, '|' ) ) {
			return null;
		}
		[ $status, $guests ] = explode( '|', $raw, 2 );
		return array(
			'status' => $status,
			'guests' => (int) $guests,
		);
	}

	/**
	 * Whether the change is made by an organizer, who already knows: on a dashboard screen, or by someone logged in
	 * who changes another person's RSVP on an event they can edit (GatherPress's REST route allows that from the
	 * event editor). Never for WP-Cron, nor for people changing their own answer.
	 *
	 * @param WP_Comment $rsvp RSVP.
	 * @return bool
	 */
	private static function by_organizer( WP_Comment $rsvp ): bool {
		if ( wp_doing_cron() ) {
			return false;
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			return true;
		}
		$user = get_current_user_id();
		return 0 !== $user && (int) $rsvp->user_id !== $user && current_user_can( 'edit_post', (int) $rsvp->comment_post_ID );
	}
}
