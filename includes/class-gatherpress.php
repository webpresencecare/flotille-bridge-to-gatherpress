<?php
/**
 * What the plugin reads from GatherPress: RSVPs are comments of type COMMENT_TYPE on an event, their response is a
 * term of STATUS_TAXONOMY (attending, not_attending, waiting_list), their guest count the comment meta GUESTS_META.
 * Only approved RSVPs count: GatherPress keeps an RSVP made with an email address pending until its link is opened.
 * The names are GatherPress's (a test checks them against GatherPress's own constants).
 *
 * Calls into GatherPress's classes (totals(), is_past(), date()) go through ask(): if GatherPress answers with an
 * error (a method renamed or removed by an update, for example), the caller gets a neutral answer instead of a fatal
 * error at the end of a request or in the middle of a page, GatherPress is not asked again in that request, and one
 * line in PHP's error log says so.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

use Exception;
use GatherPress\Core\Event\Event;
use GatherPress\Core\Rsvp\Rsvp;
use Throwable;
use WP_Comment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GatherPress's RSVPs and events.
 *
 * @phpstan-type State array{status: string, guests: int}
 */
final class Gatherpress {

	/** Post type of events. */
	public const EVENT_TYPE = 'gatherpress_event';

	/** Post type of venues. */
	public const VENUE_TYPE = 'gatherpress_venue';

	/** Taxonomy of topics. */
	public const TOPIC_TAXONOMY = 'gatherpress_topic';

	/** Comment type of RSVPs. */
	public const COMMENT_TYPE = 'gatherpress_rsvp';

	/** Taxonomy of an RSVP's response. */
	public const STATUS_TAXONOMY = '_gatherpress_rsvp_status';

	/** Comment meta: the number of guests an attendee brings. */
	public const GUESTS_META = 'gatherpress_rsvp_guests';

	/** An RSVP without a response (GatherPress deletes those). */
	public const NO_STATUS = 'no_status';

	/**
	 * True once GatherPress answered a call with an error in this request: it is not asked again until the next one.
	 *
	 * @var bool
	 */
	private static bool $failed = false;

	/**
	 * Answers instead of GatherPress (tests): gets the name of GatherPress's method and the event's ID.
	 *
	 * @var (callable(string, int): mixed)|null
	 */
	private static $stand_in = null;

	/**
	 * Whether GatherPress is loaded.
	 *
	 * @return bool
	 */
	public static function active(): bool {
		return class_exists( Rsvp::class );
	}

	/**
	 * The RSVP, or null when the comment is not one.
	 *
	 * @param int|WP_Comment $comment Comment or its ID.
	 * @return WP_Comment|null
	 */
	public static function rsvp( $comment ): ?WP_Comment {
		$comment = get_comment( $comment );
		return $comment instanceof WP_Comment && self::COMMENT_TYPE === $comment->comment_type ? $comment : null;
	}

	/**
	 * A person's approved RSVP for an event, by email address (the RSVP's own, or its account's), or null. GatherPress
	 * keeps RSVPs out of comment queries unless asked through its `gatherpress_rsvp_comment_query_exclusion` filter.
	 *
	 * @param int    $event_id Event.
	 * @param string $email    Email address.
	 * @return WP_Comment|null The newest one.
	 */
	public static function rsvp_of( int $event_id, string $email ): ?WP_Comment {
		$user = get_user_by( 'email', $email );
		$who  = array( array( 'author_email' => $email ) );
		if ( $user ) {
			$who[] = array( 'user_id' => (int) $user->ID );
		}
		$found   = null;
		$include = static fn (): bool => false;
		add_filter( 'gatherpress_rsvp_comment_query_exclusion', $include );
		foreach ( $who as $person ) {
			$rsvps = get_comments(
				$person + array(
					'post_id' => $event_id,
					'type'    => self::COMMENT_TYPE,
					'status'  => 'approve',
					'orderby' => 'comment_ID',
					'order'   => 'DESC',
					'number'  => 1,
				)
			);
			$first = is_array( $rsvps ) ? reset( $rsvps ) : null;
			if ( $first instanceof WP_Comment && ( null === $found || (int) $first->comment_ID > (int) $found->comment_ID ) ) {
				$found = $first;
			}
		}
		remove_filter( 'gatherpress_rsvp_comment_query_exclusion', $include );
		return $found;
	}

	/**
	 * An RSVP's response and guest count.
	 *
	 * @param WP_Comment $rsvp RSVP.
	 * @return State
	 */
	public static function state( WP_Comment $rsvp ): array {
		$terms = wp_get_object_terms( (int) $rsvp->comment_ID, self::STATUS_TAXONOMY, array( 'fields' => 'slugs' ) );
		$slugs = is_array( $terms ) ? array_values( array_filter( $terms, 'is_string' ) ) : array();
		return array(
			'status' => $slugs[0] ?? self::NO_STATUS,
			'guests' => max( 0, (int) get_comment_meta( (int) $rsvp->comment_ID, self::GUESTS_META, true ) ),
		);
	}

	/**
	 * The person who answered: name and email address (an account's own when the RSVP has none).
	 *
	 * @param WP_Comment $rsvp RSVP.
	 * @return array{name: string, email: string}
	 */
	public static function person( WP_Comment $rsvp ): array {
		$user  = $rsvp->user_id ? get_userdata( (int) $rsvp->user_id ) : false;
		$name  = '' !== $rsvp->comment_author ? $rsvp->comment_author : ( $user ? $user->display_name : '' );
		$email = '' !== $rsvp->comment_author_email ? $rsvp->comment_author_email : ( $user ? $user->user_email : '' );
		return array(
			'name'  => self::plain( $name ),
			'email' => is_email( $email ) ? $email : '',
		);
	}

	/**
	 * Lets a stand-in answer instead of GatherPress (tests), and forgets an earlier failure; null puts GatherPress
	 * back.
	 *
	 * @param (callable(string, int): mixed)|null $stand_in Gets the name of GatherPress's method and the event's ID.
	 * @return void
	 */
	public static function use_stand_in( ?callable $stand_in ): void {
		self::$stand_in = $stand_in;
		self::$failed   = false;
	}

	/**
	 * Whether GatherPress answered a call with an error in this request.
	 *
	 * @return bool
	 */
	public static function failed(): bool {
		return self::$failed;
	}

	/**
	 * Asks GatherPress something about an event. Any error it answers with (an exception, or a PHP error such as a
	 * missing method after an update) gives the neutral answer, now and for the rest of the request, so what needs
	 * GatherPress's answer stays off instead of breaking the page or the end of the request.
	 *
	 * @param string   $method   GatherPress's method, by name.
	 * @param int      $event_id Event.
	 * @param callable $question Asks GatherPress and returns its answer.
	 * @param mixed    $neutral  The answer when GatherPress cannot give one.
	 * @return mixed
	 */
	private static function ask( string $method, int $event_id, callable $question, $neutral ) {
		if ( self::$failed ) {
			return $neutral;
		}
		try {
			return null !== self::$stand_in ? ( self::$stand_in )( $method, $event_id ) : $question();
		} catch ( Throwable $error ) {
			self::$failed = true;
			// Said once per request, in PHP's error log (WordPress's debug.log when it is on), so the owner of a live
			// site has a line to find when a label or an email's totals have gone after an update.
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- A failure report for the site's owner, not debugging output.
			error_log( sprintf( 'Flotille Bridge to GatherPress: GatherPress answered %1$s() with an error (%2$s). What needs its answer is off for this request.', $method, $error->getMessage() ) );
			return $neutral;
		}
	}

	/**
	 * How many people come to an event (guests included) and how many wait for a place, from GatherPress; null when
	 * GatherPress cannot say.
	 *
	 * @param int $event_id Event.
	 * @return array{attending: int, waiting_list: int}|null
	 */
	public static function totals( int $event_id ): ?array {
		$responses = self::ask( 'responses', $event_id, static fn () => ( new Rsvp( $event_id ) )->responses(), null );
		if ( ! is_array( $responses ) ) {
			return null;
		}
		return array(
			'attending'    => (int) ( $responses['attending']['count'] ?? 0 ),
			'waiting_list' => (int) ( $responses['waiting_list']['count'] ?? 0 ),
		);
	}

	/**
	 * Whether the event has ended (GatherPress's own test), false for anything else, and when GatherPress cannot say.
	 *
	 * @param int $event_id Event.
	 * @return bool
	 */
	public static function is_past( int $event_id ): bool {
		// For a post that is not an event, GatherPress answers false.
		return true === self::ask( 'has_event_past', $event_id, static fn () => ( new Event( $event_id ) )->has_event_past(), false );
	}

	/**
	 * The event's date and time as GatherPress shows them, or empty when it has none (or GatherPress cannot say).
	 *
	 * @param int $event_id Event.
	 * @return string
	 */
	public static function date( int $event_id ): string {
		$date = self::ask(
			'get_display_datetime',
			$event_id,
			static function () use ( $event_id ) {
				try {
					return ( new Event( $event_id ) )->get_display_datetime();
				} catch ( Exception ) {
					// A date GatherPress cannot show (its own exception) is no date; only this event is concerned.
					return '';
				}
			},
			''
		);
		// GatherPress shows a dash when the event has no date.
		$date = self::plain( is_string( $date ) ? $date : '' );
		return '' === trim( $date, " \u{2014}-" ) ? '' : $date;
	}

	/**
	 * The event's RSVPs screen.
	 *
	 * @param int $event_id Event.
	 * @return string
	 */
	public static function rsvps_url( int $event_id ): string {
		return add_query_arg(
			array(
				'post_type' => get_post_type( $event_id ),
				'page'      => self::COMMENT_TYPE,
				'post_id'   => $event_id,
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * A title or name as plain text on one line (for an email's subject and body).
	 *
	 * @param string $text Text, maybe with tags and entities.
	 * @return string
	 */
	public static function plain( string $text ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) );
	}
}
