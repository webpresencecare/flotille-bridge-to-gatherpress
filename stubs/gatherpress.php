<?php
/**
 * The parts of GatherPress the plugin uses, for PHPStan (GatherPress is not a Composer package).
 *
 * @package Flotille\Bridge_To_GatherPress
 */

namespace GatherPress\Core\Rsvp {

	/**
	 * GatherPress's RSVPs of an event.
	 */
	final class Rsvp {

		public const COMMENT_TYPE = 'gatherpress_rsvp';

		/**
		 * @param int $post_id Event.
		 */
		public function __construct( int $post_id ) {}

		/**
		 * Responses by status: each with its records and its count (guests included).
		 *
		 * @return array<string, array{records: array<int, array<string, mixed>>, count: int}>
		 */
		public function responses(): array {
			return array();
		}
	}
}

namespace GatherPress\Core\Event {

	/**
	 * A GatherPress event.
	 */
	class Event {

		/**
		 * @param int $post_id Event.
		 */
		public function __construct( int $post_id ) {}

		/**
		 * Whether the event has ended.
		 *
		 * @param int $offset Minutes.
		 * @return bool
		 */
		public function has_event_past( int $offset = 0 ): bool {
			return false;
		}

		/**
		 * Saves the event's start, end and time zone.
		 *
		 * @param array<string, mixed> $params datetime_start, datetime_end (Y-m-d H:i:s), timezone.
		 * @return bool
		 */
		public function save_datetimes( array $params ): bool {
			return true;
		}

		/**
		 * The event's date and time for display.
		 *
		 * @param string $type          Display type.
		 * @param string $start_format  Start format.
		 * @param string $end_format    End format.
		 * @param string $separator     Separator.
		 * @param string $show_timezone Show timezone.
		 * @return string
		 * @throws \Exception When formatting fails.
		 */
		public function get_display_datetime( string $type = '', string $start_format = '', string $end_format = '', string $separator = '', string $show_timezone = '' ): string {
			return '';
		}
	}
}

namespace GatherPress\Core\Venue {

	/**
	 * A GatherPress venue.
	 */
	class Venue {

		/**
		 * @param int $post_id Venue.
		 */
		public function __construct( int $post_id ) {}

		/**
		 * The venue's hidden term, which links events to it.
		 *
		 * @return \WP_Term|null
		 */
		public function get_term(): ?\WP_Term {
			return null;
		}
	}
}
