<?php
/**
 * Import from Modern Events Calendar (feature `mec_import`): turns MEC's events of the same site into GatherPress
 * events. MEC may be active or not: its post type POST_TYPE is read directly, and its taxonomies are registered
 * privately when MEC is off. MEC's data is never changed.
 *
 * - Events: title, text (with MEC's "more info" link as a last paragraph), excerpt, slug, status, author, date,
 *   featured image; start and end (MEC's date, hour, minutes and am/pm; all-day events from 00:00 to 23:59) in MEC's
 *   time zone, or the site's; the price into Price::META. A repeating MEC event gets its first date only (counted).
 * - Categories become topics (an existing topic with the same slug is used); each new topic gets, as its color, the
 *   most common color of its MEC events (MEC colors events, not categories).
 * - Locations become GatherPress venues (address, coordinates, phone, website), linked to their events.
 * - Organizers become organizers (Organizers) with email, phone and website, when that feature is on.
 *
 * Runs again safely: everything made carries MARKER (post or term meta: the MEC ID), so a second run updates instead
 * of making copies. An event changed in WordPress since its import (SYNCED) is left as it is. In batches of BATCH
 * events (REST, from the settings screen) or all at once (WP-CLI: `wp flotille-bridge-to-gatherpress mec-import`).
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

use DateTimeZone;
use Exception;
use GatherPress\Core\Event\Event;
use GatherPress\Core\Venue\Venue;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The MEC importer.
 *
 * @phpstan-type Summary array{events: int, imported: int, repeating: int, topics: int, venues: int, organizers: int, organizers_on: bool}
 * @phpstan-type Batch array{offset: int, total: int, created: int, updated: int, kept: int, errors: array<int, string>, done: bool}
 */
final class Mec_Import {

	/** MEC's post type of events. */
	public const POST_TYPE = 'mec-events';

	/** MEC's taxonomies. */
	public const CATEGORY = 'mec_category';

	public const LOCATION = 'mec_location';

	public const ORGANIZER = 'mec_organizer';

	/** Post and term meta on what the import made: the MEC ID it came from. */
	public const MARKER = '_flotille_bridge_to_gatherpress_mec_id';

	/** Post meta on imported events: their modification time right after the import. */
	public const SYNCED = '_flotille_bridge_to_gatherpress_mec_synced';

	/** Events per batch. */
	public const BATCH = 10;

	/** MEC's statuses imported. */
	private const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'flotille-bridge-to-gatherpress mec-import', array( __CLASS__, 'cli' ) );
		}
	}

	/**
	 * REST: GET the summary, POST one batch (`offset`). Registered by Rest whether the feature is on or not (so the
	 * security test always calls them); refused while it is off.
	 *
	 * @return void
	 */
	public static function routes(): void {
		Routes::rest(
			'/mec-import',
			array(
				array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => static fn(): WP_REST_Response => new WP_REST_Response( self::summary() ),
					'policy'   => 'manage_site',
					'refine'   => array( __CLASS__, 'enabled' ),
				),
				array(
					'methods'  => WP_REST_Server::CREATABLE,
					'callback' => static fn( WP_REST_Request $request ): WP_REST_Response => new WP_REST_Response( self::batch( (int) $request->get_param( 'offset' ) ) ),
					'policy'   => 'manage_site',
					'refine'   => array( __CLASS__, 'enabled' ),
					'args'     => array(
						'offset' => array(
							'type'     => 'integer',
							'minimum'  => 0,
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Refinement of the routes: the feature is on.
	 *
	 * @return true|WP_Error
	 */
	public static function enabled() {
		if ( ! Settings::get()['mec_import'] ) {
			return new WP_Error( 'flotille_bridge_to_gatherpress_mec_import_off', __( 'The import from Modern Events Calendar is off.', 'flotille-bridge-to-gatherpress' ), array( 'status' => 404 ) );
		}
		return true;
	}

	/**
	 * Registers MEC's post type and taxonomies privately when MEC is not active, so its events and terms can be read
	 * (and WordPress's capability checks know the post type).
	 *
	 * @return void
	 */
	public static function mec_taxonomies(): void {
		if ( ! post_type_exists( self::POST_TYPE ) ) {
			register_post_type(
				self::POST_TYPE,
				array(
					'public'       => false,
					'rewrite'      => false,
					'query_var'    => false,
					'show_in_rest' => false,
				)
			);
		}
		foreach ( array( self::CATEGORY, self::LOCATION, self::ORGANIZER ) as $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				register_taxonomy(
					$taxonomy,
					self::POST_TYPE,
					array(
						'public'       => false,
						'rewrite'      => false,
						'query_var'    => false,
						'show_in_rest' => false,
					)
				);
			}
		}
	}

	/**
	 * MEC's events to import, oldest first.
	 *
	 * @return array<int, int>
	 */
	public static function event_ids(): array {
		$ids = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => self::STATUSES,
				'numberposts' => -1,
				'fields'      => 'ids',
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * What an import would do: MEC's events, those already imported, the repeating ones, and the categories,
	 * locations and organizers they use.
	 *
	 * @return Summary
	 */
	public static function summary(): array {
		self::mec_taxonomies();
		$ids      = self::event_ids();
		$imported = 0;
		$repeat   = 0;
		$terms    = array(
			self::CATEGORY  => array(),
			self::LOCATION  => array(),
			self::ORGANIZER => array(),
		);
		foreach ( $ids as $id ) {
			$imported += null !== self::find_post( Gatherpress::EVENT_TYPE, $id ) ? 1 : 0;
			$repeat   += '1' === (string) get_post_meta( $id, 'mec_repeat_status', true ) ? 1 : 0;
			foreach ( self::category_ids( $id ) as $term ) {
				$terms[ self::CATEGORY ][ $term ] = true;
			}
			$location = self::location_id( $id );
			if ( $location > 0 ) {
				$terms[ self::LOCATION ][ $location ] = true;
			}
			foreach ( self::organizer_ids( $id ) as $term ) {
				$terms[ self::ORGANIZER ][ $term ] = true;
			}
		}
		return array(
			'events'        => count( $ids ),
			'imported'      => $imported,
			'repeating'     => $repeat,
			'topics'        => count( $terms[ self::CATEGORY ] ),
			'venues'        => count( $terms[ self::LOCATION ] ),
			'organizers'    => count( $terms[ self::ORGANIZER ] ),
			'organizers_on' => taxonomy_exists( Organizers::TAXONOMY ),
		);
	}

	/**
	 * Imports one batch of events, from an offset in event_ids().
	 *
	 * @param int $offset Offset.
	 * @return Batch
	 */
	public static function batch( int $offset ): array {
		self::mec_taxonomies();
		$ids    = self::event_ids();
		$result = array(
			'offset'  => $offset,
			'total'   => count( $ids ),
			'created' => 0,
			'updated' => 0,
			'kept'    => 0,
			'errors'  => array(),
			'done'    => false,
		);
		foreach ( array_slice( $ids, max( 0, $offset ), self::BATCH ) as $id ) {
			$outcome = self::event( $id );
			if ( $outcome instanceof WP_Error ) {
				/* translators: 1: MEC event ID, 2: the error. */
				$result['errors'][] = sprintf( __( 'MEC event %1$d: %2$s', 'flotille-bridge-to-gatherpress' ), $id, $outcome->get_error_message() );
			} else {
				++$result[ $outcome ];
			}
			++$result['offset'];
		}
		$result['done'] = $result['offset'] >= $result['total'];
		return $result;
	}

	/**
	 * Imports one MEC event.
	 *
	 * @param int $mec_id MEC event.
	 * @return 'created'|'updated'|'kept'|WP_Error
	 */
	public static function event( int $mec_id ) {
		$mec = get_post( $mec_id );
		if ( ! $mec instanceof WP_Post || self::POST_TYPE !== $mec->post_type ) {
			return new WP_Error( 'flotille_bridge_to_gatherpress_mec_missing', __( 'Not a MEC event.', 'flotille-bridge-to-gatherpress' ) );
		}
		$existing = self::find_post( Gatherpress::EVENT_TYPE, $mec_id );
		// Changed in WordPress since its import, or moved to the trash: left as it is.
		if ( null !== $existing && ( 'trash' === $existing->post_status || (string) get_post_meta( $existing->ID, self::SYNCED, true ) !== $existing->post_modified_gmt ) ) {
			return 'kept';
		}
		$args = array(
			'post_type'    => Gatherpress::EVENT_TYPE,
			'post_status'  => $mec->post_status,
			'post_title'   => $mec->post_title,
			'post_name'    => $mec->post_name,
			'post_author'  => (int) $mec->post_author,
			'post_date'    => $mec->post_date,
			'post_excerpt' => $mec->post_excerpt,
			'post_content' => $mec->post_content . self::more_info( $mec_id ),
		);
		if ( null !== $existing ) {
			$args['ID'] = $existing->ID;
		}
		$id = null !== $existing ? wp_update_post( wp_slash( $args ), true ) : wp_insert_post( wp_slash( $args ), true );
		if ( $id instanceof WP_Error ) {
			return $id;
		}
		$id = (int) $id;
		update_post_meta( $id, self::MARKER, $mec_id );
		$price = Price::clean( get_post_meta( $mec_id, 'mec_cost', true ) );
		if ( '' !== $price ) {
			update_post_meta( $id, Price::META, $price );
		} else {
			delete_post_meta( $id, Price::META );
		}
		// The same image (set_post_thumbnail() would also want its file on this server).
		$thumbnail = (int) get_post_meta( $mec_id, '_thumbnail_id', true );
		if ( $thumbnail > 0 && 'attachment' === get_post_type( $thumbnail ) ) {
			update_post_meta( $id, '_thumbnail_id', $thumbnail );
		} else {
			delete_post_meta( $id, '_thumbnail_id' );
		}
		$dates = self::dates( $mec_id );
		try {
			( new Event( $id ) )->save_datetimes( $dates );
		} catch ( Exception $error ) {
			return new WP_Error( 'flotille_bridge_to_gatherpress_mec_dates', $error->getMessage() );
		}
		wp_set_object_terms( $id, array_values( array_filter( array_map( array( __CLASS__, 'topic' ), self::category_ids( $mec_id ) ) ) ), Gatherpress::TOPIC_TAXONOMY );
		$venue = self::venue( self::location_id( $mec_id ) );
		wp_set_object_terms( $id, null !== $venue ? array( $venue ) : array(), '_gatherpress_venue' );
		if ( taxonomy_exists( Organizers::TAXONOMY ) ) {
			wp_set_object_terms( $id, array_values( array_filter( array_map( array( __CLASS__, 'organizer' ), self::organizer_ids( $mec_id ) ) ) ), Organizers::TAXONOMY );
		}
		clean_post_cache( $id );
		$saved = get_post( $id );
		update_post_meta( $id, self::SYNCED, $saved instanceof WP_Post ? $saved->post_modified_gmt : '' );
		return null !== $existing ? 'updated' : 'created';
	}

	/**
	 * Start, end and time zone of a MEC event, as GatherPress saves them.
	 *
	 * @param int $mec_id MEC event.
	 * @return array{datetime_start: string, datetime_end: string, timezone: string}
	 */
	public static function dates( int $mec_id ): array {
		$start_date = self::date( get_post_meta( $mec_id, 'mec_start_date', true ) );
		$end_date   = self::date( get_post_meta( $mec_id, 'mec_end_date', true ) );
		$end_date   = '' !== $end_date && $end_date >= $start_date ? $end_date : $start_date;
		$all_day    = '1' === (string) get_post_meta( $mec_id, 'mec_allday', true );
		return array(
			'datetime_start' => $start_date . ' ' . ( $all_day ? '00:00:00' : self::time( $mec_id, 'start' ) ),
			'datetime_end'   => $end_date . ' ' . ( $all_day ? '23:59:00' : self::time( $mec_id, 'end' ) ),
			'timezone'       => self::timezone( (string) get_post_meta( $mec_id, 'mec_timezone', true ) ),
		);
	}

	/**
	 * A MEC date (Y-m-d), or empty.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function date( $value ): string {
		return is_string( $value ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
	}

	/**
	 * A MEC time (hour 1 to 12 with am or pm, or 0 to 23, and minutes) as H:i:s.
	 *
	 * @param int    $mec_id MEC event.
	 * @param string $which  start or end.
	 * @return string
	 */
	private static function time( int $mec_id, string $which ): string {
		$hour   = max( 0, min( 23, (int) get_post_meta( $mec_id, "mec_{$which}_time_hour", true ) ) );
		$minute = max( 0, min( 59, (int) get_post_meta( $mec_id, "mec_{$which}_time_minutes", true ) ) );
		$ampm   = strtoupper( (string) get_post_meta( $mec_id, "mec_{$which}_time_ampm", true ) );
		if ( 'PM' === $ampm && $hour < 12 ) {
			$hour += 12;
		} elseif ( 'AM' === $ampm && 12 === $hour ) {
			$hour = 0;
		}
		return sprintf( '%02d:%02d:00', $hour, $minute );
	}

	/**
	 * MEC's time zone of an event: a valid one, otherwise the site's ("global" in MEC).
	 *
	 * @param string $value MEC's value.
	 * @return string
	 */
	private static function timezone( string $value ): string {
		if ( '' !== $value && 'global' !== $value ) {
			try {
				return ( new DateTimeZone( $value ) )->getName();
			} catch ( Exception ) {
				// Not a time zone MEC could have meant: the site's below.
				unset( $value );
			}
		}
		return wp_timezone_string();
	}

	/**
	 * MEC's "more info" link as a last paragraph, or empty.
	 *
	 * @param int $mec_id MEC event.
	 * @return string
	 */
	private static function more_info( int $mec_id ): string {
		$url = sanitize_url( (string) get_post_meta( $mec_id, 'mec_more_info', true ), array( 'http', 'https' ) );
		if ( '' === $url ) {
			return '';
		}
		$title = trim( wp_strip_all_tags( (string) get_post_meta( $mec_id, 'mec_more_info_title', true ) ) );
		return sprintf( "\n\n<p><a href=\"%1\$s\">%2\$s</a></p>", esc_url( $url ), esc_html( '' !== $title ? $title : __( 'More information', 'flotille-bridge-to-gatherpress' ) ) );
	}

	/**
	 * MEC categories of an event.
	 *
	 * @param int $mec_id MEC event.
	 * @return array<int, int>
	 */
	private static function category_ids( int $mec_id ): array {
		$terms = wp_get_object_terms( $mec_id, self::CATEGORY, array( 'fields' => 'ids' ) );
		return is_array( $terms ) ? array_map( 'intval', $terms ) : array();
	}

	/**
	 * MEC location of an event (MEC's 0 and 1 mean none), or 0.
	 *
	 * @param int $mec_id MEC event.
	 * @return int
	 */
	private static function location_id( int $mec_id ): int {
		$id = (int) get_post_meta( $mec_id, 'mec_location_id', true );
		return $id > 1 && get_term( $id, self::LOCATION ) instanceof WP_Term ? $id : 0;
	}

	/**
	 * MEC organizers of an event: the main one and the others (MEC's 0 and 1 mean none).
	 *
	 * @param int $mec_id MEC event.
	 * @return array<int, int>
	 */
	private static function organizer_ids( int $mec_id ): array {
		$more = get_post_meta( $mec_id, 'mec_additional_organizer_ids', true );
		$ids  = array_merge( array( get_post_meta( $mec_id, 'mec_organizer_id', true ) ), is_array( $more ) ? $more : array() );
		$ids  = array_unique( array_map( 'intval', array_filter( $ids, 'is_numeric' ) ) );
		return array_values( array_filter( $ids, static fn( int $id ): bool => $id > 1 && get_term( $id, self::ORGANIZER ) instanceof WP_Term ) );
	}

	/**
	 * The topic for a MEC category: the one made from it before, one with the same slug, or a new one.
	 *
	 * @param int $category MEC category.
	 * @return int Topic ID, 0 when it cannot be made.
	 */
	public static function topic( int $category ): int {
		$found = self::find_term( Gatherpress::TOPIC_TAXONOMY, $category );
		if ( null !== $found ) {
			return $found;
		}
		$source = get_term( $category, self::CATEGORY );
		if ( ! $source instanceof WP_Term ) {
			return 0;
		}
		$same = get_term_by( 'slug', $source->slug, Gatherpress::TOPIC_TAXONOMY );
		$id   = $same instanceof WP_Term ? $same->term_id : 0;
		if ( 0 === $id ) {
			$made = wp_insert_term( $source->name, Gatherpress::TOPIC_TAXONOMY, array( 'slug' => $source->slug ) );
			if ( $made instanceof WP_Error ) {
				return 0;
			}
			$id = (int) $made['term_id'];
		}
		update_term_meta( $id, self::MARKER, $category );
		$color = self::category_color( $category );
		if ( '' !== $color && '' === (string) get_term_meta( $id, Topic_Colors::META, true ) ) {
			update_term_meta( $id, Topic_Colors::META, $color );
		}
		return $id;
	}

	/**
	 * The most common color of a MEC category's events (white and none left out), or empty.
	 *
	 * @param int $category MEC category.
	 * @return string #rrggbb
	 */
	public static function category_color( int $category ): string {
		$events = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => self::STATUSES,
				'numberposts' => -1,
				'fields'      => 'ids',
				'tax_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Once per category, during an import.
					array(
						'taxonomy' => self::CATEGORY,
						'terms'    => array( $category ),
					),
				),
			)
		);
		$count  = array();
		foreach ( $events as $event ) {
			$color = Topic_Colors::clean( get_post_meta( (int) $event, 'mec_color', true ) );
			if ( '' !== $color && '#ffffff' !== $color ) {
				$count[ $color ] = ( $count[ $color ] ?? 0 ) + 1;
			}
		}
		arsort( $count );
		return (string) array_key_first( $count );
	}

	/**
	 * The venue's term for a MEC location: from the venue made before, or a new venue.
	 *
	 * @param int $location MEC location (0: none).
	 * @return int|null GatherPress venue term ID, null for none.
	 */
	public static function venue( int $location ): ?int {
		$source = $location > 0 ? get_term( $location, self::LOCATION ) : null;
		if ( ! $source instanceof WP_Term ) {
			return null;
		}
		$venue = self::find_post( Gatherpress::VENUE_TYPE, $location );
		$meta  = array(
			'gatherpress_address'   => sanitize_text_field( (string) get_term_meta( $location, 'address', true ) ),
			'gatherpress_phone'     => sanitize_text_field( (string) get_term_meta( $location, 'tel', true ) ),
			'gatherpress_website'   => sanitize_url( (string) get_term_meta( $location, 'url', true ), array( 'http', 'https' ) ),
			'gatherpress_latitude'  => self::coordinate( get_term_meta( $location, 'latitude', true ) ),
			'gatherpress_longitude' => self::coordinate( get_term_meta( $location, 'longitude', true ) ),
		);
		if ( '' !== $meta['gatherpress_latitude'] && '' !== $meta['gatherpress_longitude'] ) {
			$meta['gatherpress_manual_coordinates'] = true;
		}
		if ( null === $venue ) {
			$id = wp_insert_post(
				wp_slash(
					array(
						'post_type'   => Gatherpress::VENUE_TYPE,
						'post_status' => 'publish',
						'post_title'  => $source->name,
						'post_name'   => $source->slug,
					)
				),
				true
			);
			if ( $id instanceof WP_Error ) {
				return null;
			}
			$venue = get_post( (int) $id );
		}
		if ( ! $venue instanceof WP_Post ) {
			return null;
		}
		update_post_meta( $venue->ID, self::MARKER, $location );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $venue->ID, $key, $value );
		}
		$term = ( new Venue( $venue->ID ) )->get_term();
		return $term instanceof WP_Term ? $term->term_id : null;
	}

	/**
	 * A coordinate as GatherPress stores it, or empty.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function coordinate( $value ): string {
		return is_numeric( $value ) && abs( (float) $value ) <= 180 ? (string) $value : '';
	}

	/**
	 * The organizer for a MEC organizer: the one made before, or a new one, with email, phone and website.
	 *
	 * @param int $source_id MEC organizer.
	 * @return int Organizer ID, 0 when it cannot be made.
	 */
	public static function organizer( int $source_id ): int {
		$source = get_term( $source_id, self::ORGANIZER );
		if ( ! $source instanceof WP_Term ) {
			return 0;
		}
		$id = self::find_term( Organizers::TAXONOMY, $source_id ) ?? 0;
		if ( 0 === $id ) {
			$same = get_term_by( 'slug', $source->slug, Organizers::TAXONOMY );
			$made = $same instanceof WP_Term ? array( 'term_id' => $same->term_id ) : wp_insert_term( $source->name, Organizers::TAXONOMY, array( 'slug' => $source->slug ) );
			if ( $made instanceof WP_Error ) {
				return 0;
			}
			$id = (int) $made['term_id'];
			update_term_meta( $id, self::MARKER, $source_id );
		}
		foreach ( array(
			Organizers::EMAIL   => Settings::clean_address( get_term_meta( $source_id, 'email', true ) ),
			Organizers::PHONE   => Organizers::clean_phone( get_term_meta( $source_id, 'tel', true ) ),
			Organizers::WEBSITE => Organizers::clean_url( get_term_meta( $source_id, 'url', true ) ),
		) as $key => $value ) {
			if ( '' !== $value ) {
				update_term_meta( $id, $key, $value );
			}
		}
		return $id;
	}

	/**
	 * A post made from a MEC item, by its MEC ID.
	 *
	 * @param string $post_type Post type.
	 * @param int    $mec_id    MEC ID.
	 * @return WP_Post|null
	 */
	private static function find_post( string $post_type, int $mec_id ): ?WP_Post {
		$found = get_posts(
			array(
				'post_type'   => $post_type,
				// The trash too: an imported event moved there stays there (it counts as changed since its import).
				'post_status' => array( 'any', 'trash' ),
				'numberposts' => 1,
				'meta_key'    => self::MARKER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- During an import only.
				'meta_value'  => (string) $mec_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- During an import only.
			)
		);
		return $found && $found[0] instanceof WP_Post ? $found[0] : null;
	}

	/**
	 * A term made from a MEC item, by its MEC ID.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int    $mec_id   MEC ID.
	 * @return int|null
	 */
	private static function find_term( string $taxonomy, int $mec_id ): ?int {
		$found = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => 1,
				'fields'     => 'ids',
				'meta_key'   => self::MARKER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- During an import only.
				'meta_value' => (string) $mec_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- During an import only.
			)
		);
		return is_array( $found ) && $found ? (int) $found[0] : null;
	}

	/**
	 * Imports MEC's events into GatherPress: shows what would be done, and does it with --run.
	 *
	 * ## OPTIONS
	 *
	 * [--run]
	 * : Import. Without it, only the counts.
	 *
	 * ## EXAMPLES
	 *
	 *     wp flotille-bridge-to-gatherpress mec-import
	 *     wp flotille-bridge-to-gatherpress mec-import --run
	 *
	 * @param array<int, string>   $args       Arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 * @return void
	 */
	public static function cli( array $args, array $assoc_args ): void {
		unset( $args );
		$summary = self::summary();
		\WP_CLI::log( (string) wp_json_encode( $summary ) );
		if ( empty( $assoc_args['run'] ) ) {
			\WP_CLI::success( 'Dry run: add --run to import.' );
			return;
		}
		$offset = 0;
		$total  = array(
			'created' => 0,
			'updated' => 0,
			'kept'    => 0,
			'errors'  => 0,
		);
		do {
			$batch  = self::batch( $offset );
			$offset = $batch['offset'];
			foreach ( array( 'created', 'updated', 'kept' ) as $key ) {
				$total[ $key ] += $batch[ $key ];
			}
			foreach ( $batch['errors'] as $error ) {
				\WP_CLI::warning( $error );
				++$total['errors'];
			}
			\WP_CLI::log( sprintf( '%1$d/%2$d', $offset, $batch['total'] ) );
		} while ( ! $batch['done'] );
		\WP_CLI::success( (string) wp_json_encode( $total ) );
	}
}
