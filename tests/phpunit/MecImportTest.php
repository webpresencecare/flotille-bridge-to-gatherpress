<?php
/**
 * Import from Modern Events Calendar: MEC's data is made here as MEC stores it (MEC itself is not loaded, as on a
 * site where it is switched off), then imported, imported again, and checked in GatherPress.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

use Flotille\Bridge_To_GatherPress\Mec_Import;
use Flotille\Bridge_To_GatherPress\Organizers;
use Flotille\Bridge_To_GatherPress\Price;
use Flotille\Bridge_To_GatherPress\Routes;
use Flotille\Bridge_To_GatherPress\Settings;
use Flotille\Bridge_To_GatherPress\Topic_Colors;

/**
 * @covers \Flotille\Bridge_To_GatherPress\Mec_Import
 */
class MecImportTest extends Bridge_TestCase {

	public function set_up(): void {
		parent::set_up();
		Mec_Import::mec_taxonomies();
		Organizers::register();
	}

	/**
	 * A MEC term with its term meta.
	 *
	 * @param string                $taxonomy Taxonomy.
	 * @param string                $name     Name.
	 * @param array<string, string> $meta     Term meta.
	 * @return int
	 */
	private function mec_term( string $taxonomy, string $name, array $meta = array() ): int {
		$term = wp_insert_term( $name, $taxonomy );
		foreach ( $meta as $key => $value ) {
			update_term_meta( $term['term_id'], $key, $value );
		}
		return (int) $term['term_id'];
	}

	/**
	 * A MEC event, as MEC stores it.
	 *
	 * @param array<string, mixed> $meta  Post meta (mec_*).
	 * @param array<string, mixed> $post  Post fields.
	 * @param array<int, int>      $terms MEC categories.
	 * @return int
	 */
	private function mec_event( array $meta, array $post = array(), array $terms = array() ): int {
		$id = self::factory()->post->create(
			array_merge(
				array(
					'post_type'    => Mec_Import::POST_TYPE,
					'post_status'  => 'publish',
					'post_title'   => 'Film night',
					'post_content' => '<p>A film.</p>',
				),
				$post
			)
		);
		foreach ( array_merge(
			array(
				'mec_start_date'         => '2027-03-05',
				'mec_start_time_hour'    => '7',
				'mec_start_time_minutes' => '30',
				'mec_start_time_ampm'    => 'PM',
				'mec_end_date'           => '2027-03-05',
				'mec_end_time_hour'      => '9',
				'mec_end_time_minutes'   => '45',
				'mec_end_time_ampm'      => 'PM',
				'mec_timezone'           => 'global',
			),
			$meta
		) as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		wp_set_object_terms( $id, $terms, Mec_Import::CATEGORY );
		return $id;
	}

	/**
	 * The GatherPress events the import made.
	 *
	 * @return array<int, WP_Post>
	 */
	private function imported(): array {
		return get_posts(
			array(
				'post_type'   => 'gatherpress_event',
				'post_status' => array( 'any', 'trash' ),
				'numberposts' => -1,
				'meta_key'    => Mec_Import::MARKER,
			)
		);
	}

	public function test_imports_an_event_with_its_topic_venue_organizers_and_price(): void {
		$category  = $this->mec_term( Mec_Import::CATEGORY, 'Cinema' );
		$location  = $this->mec_term(
			Mec_Import::LOCATION,
			'Town Cinema',
			array(
				'address'   => '1 Lake Road, Old Town',
				'latitude'  => '12.34',
				'longitude' => '56.78',
				'tel'       => '+00 00 000 00 00',
				'url'       => 'https://cinema.example.org',
			)
		);
		$organizer = $this->mec_term(
			Mec_Import::ORGANIZER,
			'Film Club',
			array(
				'email' => 'films@example.org',
				'tel'   => '000 111 11 11',
				'url'   => 'https://films.example.org',
			)
		);
		$second    = $this->mec_term( Mec_Import::ORGANIZER, 'Town Hall' );
		$image     = self::factory()->attachment->create();
		$mec       = $this->mec_event(
			array(
				'mec_cost'                     => 'CHF 15',
				'mec_location_id'              => (string) $location,
				'mec_organizer_id'             => (string) $organizer,
				'mec_additional_organizer_ids' => array( (string) $second, '1' ),
				'mec_more_info'                => 'https://tickets.example.org',
				'mec_more_info_title'          => 'Tickets',
				'mec_color'                    => 'dd823b',
				'_thumbnail_id'                => (string) $image,
			),
			array( 'post_excerpt' => 'Short' ),
			array( $category )
		);
		// Another event of the category with a less common color, one white.
		$this->mec_event( array( 'mec_color' => '2e7d32' ), array( 'post_title' => 'Second film' ), array( $category ) );
		$this->mec_event( array( 'mec_color' => 'dd823b' ), array( 'post_title' => 'Third film' ), array( $category ) );
		$this->mec_event( array( 'mec_color' => 'ffffff' ), array( 'post_title' => 'Fourth film' ), array( $category ) );

		$summary = Mec_Import::summary();
		$this->assertSame( 4, $summary['events'] );
		$this->assertSame( 0, $summary['imported'] );
		$this->assertSame( 1, $summary['topics'] );
		$this->assertSame( 1, $summary['venues'] );
		$this->assertSame( 2, $summary['organizers'] );

		$batch = Mec_Import::batch( 0 );
		$this->assertSame( 4, $batch['created'] );
		$this->assertTrue( $batch['done'] );
		$this->assertSame( array(), $batch['errors'] );

		$event = get_posts(
			array(
				'post_type'  => 'gatherpress_event',
				'meta_key'   => Mec_Import::MARKER,
				'meta_value' => (string) $mec,
			)
		)[0];
		$this->assertSame( 'Film night', $event->post_title );
		$this->assertSame( 'Short', $event->post_excerpt );
		$this->assertStringContainsString( '<p>A film.</p>', $event->post_content );
		$this->assertStringContainsString( '<a href="https://tickets.example.org">Tickets</a>', $event->post_content );
		$this->assertSame( 'CHF 15', Price::get( $event->ID ) );
		$this->assertSame( $image, (int) get_post_thumbnail_id( $event->ID ) );

		$dates = ( new \GatherPress\Core\Event\Event( $event->ID ) )->get_datetime();
		$this->assertSame( '2027-03-05 19:30:00', $dates['datetime_start'] );
		$this->assertSame( '2027-03-05 21:45:00', $dates['datetime_end'] );

		$topics = wp_get_object_terms( $event->ID, 'gatherpress_topic' );
		$this->assertSame( array( 'Cinema' ), wp_list_pluck( $topics, 'name' ) );
		$this->assertSame( '#dd823b', get_term_meta( $topics[0]->term_id, Topic_Colors::META, true ), 'The most common color of its events.' );

		$venue_terms = wp_get_object_terms( $event->ID, '_gatherpress_venue' );
		$this->assertCount( 1, $venue_terms );
		$venue = get_posts(
			array(
				'post_type'  => 'gatherpress_venue',
				'meta_key'   => Mec_Import::MARKER,
				'meta_value' => (string) $location,
			)
		)[0];
		$this->assertSame( 'Town Cinema', $venue->post_title );
		$this->assertSame( '1 Lake Road, Old Town', get_post_meta( $venue->ID, 'gatherpress_address', true ) );
		$this->assertSame( '12.34', get_post_meta( $venue->ID, 'gatherpress_latitude', true ) );
		$this->assertSame( ( new \GatherPress\Core\Venue\Venue( $venue->ID ) )->get_term()->term_id, $venue_terms[0]->term_id );

		$organizers = wp_get_object_terms( $event->ID, Organizers::TAXONOMY, array( 'orderby' => 'name' ) );
		$this->assertSame( array( 'Film Club', 'Town Hall' ), wp_list_pluck( $organizers, 'name' ), 'MEC’s 1 means none.' );
		$this->assertSame( 'films@example.org', get_term_meta( $organizers[0]->term_id, Organizers::EMAIL, true ) );
		$this->assertSame( 'https://films.example.org', get_term_meta( $organizers[0]->term_id, Organizers::WEBSITE, true ) );

		$this->assertSame( 'Film night', get_post( $mec )->post_title, 'MEC’s event is untouched.' );
		$this->assertSame( 'mec-events', get_post_type( $mec ) );
	}

	public function test_running_again_updates_and_keeps_events_changed_in_wordpress(): void {
		$first  = $this->mec_event( array(), array( 'post_title' => 'First' ) );
		$second = $this->mec_event( array(), array( 'post_title' => 'Second' ) );
		Mec_Import::batch( 0 );
		$this->assertCount( 2, $this->imported() );

		wp_update_post(
			array(
				'ID'         => $first,
				'post_title' => 'First, renamed in MEC',
			)
		);
		$changed = get_posts(
			array(
				'post_type'  => 'gatherpress_event',
				'meta_key'   => Mec_Import::MARKER,
				'meta_value' => (string) $second,
			)
		)[0];
		// Changed in WordPress after the import (a later modification time).
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => '2030-01-01 00:00:00' ), array( 'ID' => $changed->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Tests only.
		clean_post_cache( $changed->ID );

		$batch = Mec_Import::batch( 0 );
		$this->assertSame( 0, $batch['created'] );
		$this->assertSame( 1, $batch['updated'] );
		$this->assertSame( 1, $batch['kept'] );
		$this->assertCount( 2, $this->imported(), 'No copies.' );
		$titles = wp_list_pluck( $this->imported(), 'post_title' );
		$this->assertContains( 'First, renamed in MEC', $titles );
		$this->assertContains( 'Second', $titles );
		$this->assertSame( 2, Mec_Import::summary()['imported'] );
	}

	public function test_an_imported_event_moved_to_the_trash_stays_there(): void {
		$this->mec_event( array(), array( 'post_title' => 'Binned' ) );
		Mec_Import::batch( 0 );
		$event = $this->imported()[0];
		wp_trash_post( $event->ID );
		$batch = Mec_Import::batch( 0 );
		$this->assertSame( 0, $batch['created'], 'No copy comes back.' );
		$this->assertSame( 1, $batch['kept'] );
		$this->assertCount( 1, $this->imported() );
		$this->assertSame( 'trash', get_post_status( $event->ID ) );
	}

	public function test_times_all_day_and_time_zones(): void {
		$noon  = $this->mec_event(
			array(
				'mec_start_time_hour'    => '12',
				'mec_start_time_minutes' => '0',
				'mec_start_time_ampm'    => 'AM',
				'mec_end_time_hour'      => '12',
				'mec_end_time_ampm'      => 'PM',
				'mec_end_date'           => '2027-03-04',
				'mec_timezone'           => 'Europe/Zurich',
			)
		);
		$dates = Mec_Import::dates( $noon );
		$this->assertSame( '2027-03-05 00:00:00', $dates['datetime_start'] );
		$this->assertSame( '2027-03-05 12:45:00', $dates['datetime_end'], 'An end before the start: the start date.' );
		$this->assertSame( 'Europe/Zurich', $dates['timezone'] );

		$all_day = $this->mec_event(
			array(
				'mec_allday'   => '1',
				'mec_end_date' => '2027-03-07',
				'mec_timezone' => 'Nowhere/Land',
			)
		);
		$dates   = Mec_Import::dates( $all_day );
		$this->assertSame( '2027-03-05 00:00:00', $dates['datetime_start'] );
		$this->assertSame( '2027-03-07 23:59:00', $dates['datetime_end'] );
		$this->assertSame( wp_timezone_string(), $dates['timezone'], 'Not a time zone: the site’s.' );
	}

	public function test_existing_topic_is_used_and_repeating_events_are_counted(): void {
		$existing = wp_insert_term( 'Concerts', 'gatherpress_topic', array( 'slug' => 'concerts' ) );
		$category = wp_insert_term( 'Concerts', Mec_Import::CATEGORY, array( 'slug' => 'concerts' ) );
		$this->mec_event( array( 'mec_repeat_status' => '1' ), array(), array( (int) $category['term_id'] ) );
		$this->mec_event( array(), array( 'post_status' => 'trash' ) );
		$summary = Mec_Import::summary();
		$this->assertSame( 1, $summary['events'], 'The trash is left out.' );
		$this->assertSame( 1, $summary['repeating'] );
		Mec_Import::batch( 0 );
		$this->assertSame( array( (int) $existing['term_id'] ), wp_get_object_terms( $this->imported()[0]->ID, 'gatherpress_topic', array( 'fields' => 'ids' ) ) );
		$this->assertCount(
			1,
			get_terms(
				array(
					'taxonomy'   => 'gatherpress_topic',
					'hide_empty' => false,
					'slug'       => 'concerts',
				)
			)
		);
	}

	public function test_batches_of_ten(): void {
		for ( $i = 0; $i < 12; $i++ ) {
			$this->mec_event( array(), array( 'post_title' => "Event $i" ) );
		}
		$first = Mec_Import::batch( 0 );
		$this->assertSame( 10, $first['created'] );
		$this->assertSame( 10, $first['offset'] );
		$this->assertFalse( $first['done'] );
		$second = Mec_Import::batch( $first['offset'] );
		$this->assertSame( 2, $second['created'] );
		$this->assertTrue( $second['done'] );
	}

	public function test_routes_for_site_administrators_while_the_feature_is_on(): void {
		$this->mec_event( array() );
		$call = static function ( string $method, array $body = array() ): WP_REST_Response {
			$request = new WP_REST_Request( $method, '/' . Routes::REST_NAMESPACE . '/mec-import' );
			foreach ( $body as $key => $value ) {
				$request->set_param( $key, $value );
			}
			return rest_do_request( $request );
		};
		wp_set_current_user( $this->user( 'editor' ) );
		$this->assertSame( 403, $call( 'GET' )->get_status() );
		wp_set_current_user( $this->user( 'administrator' ) );
		$this->assertSame( 404, $call( 'GET' )->get_status(), 'Feature off.' );
		Settings::update( array( 'mec_import' => true ) );
		$this->assertSame( 1, $call( 'GET' )->get_data()['events'] );
		$this->assertSame( 400, $call( 'POST' )->get_status(), 'The offset is needed.' );
		$done = $call( 'POST', array( 'offset' => 0 ) );
		$this->assertSame( 1, $done->get_data()['created'] );
	}
}
