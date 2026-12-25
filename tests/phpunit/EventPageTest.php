<?php
/**
 * Event page features: Price (meta, editor panel's meta, block), Past event label (block, post class), Organizers
 * (taxonomy, fields, block).
 *
 * @package Flotille\Bridge_To_GatherPress
 */

use Flotille\Bridge_To_GatherPress\Gatherpress;
use Flotille\Bridge_To_GatherPress\Organizers;
use Flotille\Bridge_To_GatherPress\Past_Label;
use Flotille\Bridge_To_GatherPress\Price;

/**
 * @covers \Flotille\Bridge_To_GatherPress\Price
 * @covers \Flotille\Bridge_To_GatherPress\Past_Label
 * @covers \Flotille\Bridge_To_GatherPress\Gatherpress
 * @covers \Flotille\Bridge_To_GatherPress\Organizers
 * @covers \Flotille\Bridge_To_GatherPress\Term_Fields
 * @covers \Flotille\Bridge_To_GatherPress\Blocks
 */
class EventPageTest extends Bridge_TestCase {

	public function test_price_block_shows_the_price_or_nothing(): void {
		Price::init();
		Price::register();
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'flotille-bridge-to-gatherpress/event-price' ) );
		$this->assertTrue( registered_meta_key_exists( 'post', Price::META, 'gatherpress_event' ) );
		$event = $this->event();
		$block = '<!-- wp:flotille-bridge-to-gatherpress/event-price {"textBefore":"Price:"} /-->';
		$this->assertSame( '', $this->render_in( $block, $event ), 'No price: nothing.' );

		update_post_meta( $event, Price::META, Price::clean( "CHF 25 <b>members</b>\n15" ) );
		$html = $this->render_in( $block, $event );
		$this->assertStringContainsString( '>Price:</span> <span class="wp-block-flotille-bridge-to-gatherpress-event-price__value">CHF 25 members 15</span>', $html );
		$this->assertSame( Price::MAX, mb_strlen( Price::clean( str_repeat( 'é', 300 ) ) ) );
		$this->assertSame( '', $this->render_in( $block, self::factory()->post->create() ), 'Not an event: nothing.' );
	}

	public function test_price_is_saved_through_the_rest_api_by_editors_only(): void {
		Price::register();
		$event = $this->event();
		$save  = function ( string $price ) use ( $event ): int {
			$base    = get_post_type_object( 'gatherpress_event' )->rest_base;
			$request = new WP_REST_Request( 'POST', '/wp/v2/' . ( is_string( $base ) ? $base : 'gatherpress_event' ) . '/' . $event );
			$request->set_param( 'meta', array( Price::META => $price ) );
			return rest_do_request( $request )->get_status();
		};
		wp_set_current_user( $this->user( 'editor' ) );
		$this->assertSame( 200, $save( 'CHF 30' ) );
		$this->assertSame( 'CHF 30', Price::get( $event ) );
		wp_set_current_user( $this->user( 'subscriber' ) );
		$this->assertContains( $save( 'Free' ), array( 401, 403 ) );
		$this->assertSame( 'CHF 30', Price::get( $event ) );
	}

	public function test_past_label_and_post_class_only_after_the_event(): void {
		Past_Label::init();
		Past_Label::register();
		$past   = $this->event( 'Last year' );
		$future = $this->event( 'Next year' );
		$this->dates( $past, gmdate( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS + HOUR_IN_SECONDS ) );
		$this->dates( $future, gmdate( 'Y-m-d H:i:s', time() + YEAR_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() + YEAR_IN_SECONDS + HOUR_IN_SECONDS ) );

		$default = '<!-- wp:flotille-bridge-to-gatherpress/past-event /-->';
		$this->assertStringContainsString( '>Past event</p>', $this->render_in( $default, $past ) );
		$this->assertSame( '', $this->render_in( $default, $future ) );
		$own = '<!-- wp:flotille-bridge-to-gatherpress/past-event {"label":"Expiré <em>!</em>"} /-->';
		$this->assertStringContainsString( '>Expiré !</p>', $this->render_in( $own, $past ) );

		$this->assertContains( Past_Label::CLASS_NAME, get_post_class( '', $past ) );
		$this->assertNotContains( Past_Label::CLASS_NAME, get_post_class( '', $future ) );
		$this->assertNotContains( Past_Label::CLASS_NAME, get_post_class( '', self::factory()->post->create() ) );
	}

	public function test_an_error_from_gatherpress_leaves_the_past_label_off_for_the_request(): void {
		Past_Label::init();
		Past_Label::register();
		$past = $this->event( 'Last year' );
		$this->dates( $past, gmdate( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS + HOUR_IN_SECONDS ) );
		$block = '<!-- wp:flotille-bridge-to-gatherpress/past-event /-->';
		$this->assertStringContainsString( '>Past event</p>', $this->render_in( $block, $past ) );
		$this->assertFalse( Gatherpress::failed() );

		// GatherPress as after an update that took the method away.
		$asked = 0;
		Gatherpress::use_stand_in(
			static function () use ( &$asked ) {
				++$asked;
				throw new Error( 'Call to undefined method GatherPress\\Core\\Event\\Event::has_event_past()' );
			}
		);
		$html    = '';
		$classes = array();
		$totals  = array();
		$date    = 'unknown';
		$lines   = $this->logged(
			function () use ( $block, $past, &$html, &$classes, &$totals, &$date ): void {
				$html    = $this->render_in( $block, $past );
				$classes = get_post_class( '', $past );
				$totals  = Gatherpress::totals( $past );
				$date    = Gatherpress::date( $past );
			}
		);

		$this->assertSame( '', $html, 'No fatal error in the page: the block shows nothing.' );
		$this->assertNotContains( Past_Label::CLASS_NAME, $classes );
		$this->assertNull( $totals );
		$this->assertSame( '', $date );
		$this->assertTrue( Gatherpress::failed() );
		$this->assertSame( 1, $asked, 'GatherPress is not asked again in this request.' );
		$this->assertCount( 1, $lines, 'One line in PHP\'s error log, also on a live site.' );
		$this->assertStringContainsString( 'Flotille Bridge to GatherPress: GatherPress answered has_event_past() with an error', $lines[0] );

		// The next request asks again.
		Gatherpress::use_stand_in( null );
		$this->assertFalse( Gatherpress::failed() );
		$this->assertTrue( Gatherpress::is_past( $past ) );
		$this->assertSame( 0, Gatherpress::totals( $past )['attending'] ?? null );
		$this->assertContains( Past_Label::CLASS_NAME, get_post_class( '', $past ) );
	}

	public function test_organizers_block_with_links_email_and_phone(): void {
		Organizers::register();
		$this->assertTrue( taxonomy_exists( Organizers::TAXONOMY ) );
		$this->assertFalse( is_taxonomy_viewable( Organizers::TAXONOMY ), 'No public archive.' );
		$event = $this->event();
		$block = '<!-- wp:flotille-bridge-to-gatherpress/event-organizers {"showEmail":true,"showPhone":true} /-->';
		$this->assertSame( '', $this->render_in( $block, $event ), 'No organizer: nothing.' );

		$club = wp_insert_term( 'Sailing Club', Organizers::TAXONOMY );
		$solo = wp_insert_term( 'Ann <b>Solo</b>', Organizers::TAXONOMY );
		update_term_meta( $club['term_id'], Organizers::WEBSITE, Organizers::clean_url( 'https://club.example.org' ) );
		update_term_meta( $club['term_id'], Organizers::EMAIL, 'boats@example.org' );
		update_term_meta( $club['term_id'], Organizers::PHONE, Organizers::clean_phone( '+00 (0)00 123 45 67 <script>' ) );
		wp_set_object_terms( $event, array( $club['term_id'], $solo['term_id'] ), Organizers::TAXONOMY );

		$html = $this->render_in( $block, $event );
		$this->assertStringContainsString( '<a href="https://club.example.org">Sailing Club</a>', $html );
		$this->assertStringContainsString( 'href="tel:+00000123456', $html );
		$this->assertStringContainsString( '>+00 (0)00 123 45 67</a>', $html );
		$this->assertStringContainsString( 'mailto:', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertSame( 2, substr_count( $html, '<li>' ) );
		$plain = $this->render_in( '<!-- wp:flotille-bridge-to-gatherpress/event-organizers /-->', $event );
		$this->assertStringNotContainsString( 'tel:', $plain, 'Phone and email only when chosen.' );
		$this->assertStringNotContainsString( 'mailto:', $plain );
		$this->assertSame( '', Organizers::clean_url( 'javascript:alert(1)' ) );
	}

	public function test_organizer_routes_are_for_editors_only(): void {
		Organizers::register();
		// The REST server of an earlier test does not know the taxonomy yet.
		$GLOBALS['wp_rest_server'] = null;
		$term                      = wp_insert_term( 'Private Club', Organizers::TAXONOMY );
		update_term_meta( $term['term_id'], Organizers::EMAIL, 'secret@example.org' );
		$get = static fn( string $route ): WP_REST_Response => rest_do_request( new WP_REST_Request( 'GET', $route ) );
		wp_set_current_user( 0 );
		foreach ( array( '/wp/v2/' . Organizers::TAXONOMY, '/wp/v2/' . Organizers::TAXONOMY . '/' . $term['term_id'], '/wp/v2/' . strtoupper( Organizers::TAXONOMY ) ) as $route ) {
			$response = $get( $route );
			$this->assertContains( $response->get_status(), array( 401, 403 ), $route );
			$this->assertStringNotContainsString( 'secret@example.org', (string) wp_json_encode( $response->get_data() ) );
		}
		wp_set_current_user( $this->user( 'subscriber' ) );
		$this->assertSame( 403, $get( '/wp/v2/' . Organizers::TAXONOMY )->get_status() );
		wp_set_current_user( $this->user( 'editor' ) );
		$list = $get( '/wp/v2/' . Organizers::TAXONOMY );
		$this->assertSame( 200, $list->get_status() );
		$this->assertStringContainsString( 'secret@example.org', (string) wp_json_encode( $list->get_data() ), 'Editors choose organizers in the editor.' );
	}

	public function test_organizer_fields_are_saved_from_the_term_screen_by_who_may_edit(): void {
		Organizers::register();
		Organizers::fields();
		$term                         = wp_insert_term( 'Harbour Office', Organizers::TAXONOMY );
		$_POST[ Organizers::EMAIL ]   = 'Office@Example.org';
		$_POST[ Organizers::WEBSITE ] = 'club.example.org';
		wp_set_current_user( $this->user( 'subscriber' ) );
		do_action( 'edited_' . Organizers::TAXONOMY, $term['term_id'] );
		$this->assertSame( '', get_term_meta( $term['term_id'], Organizers::EMAIL, true ), 'A subscriber may not edit it.' );
		wp_set_current_user( $this->user( 'administrator', true ) );
		do_action( 'edited_' . Organizers::TAXONOMY, $term['term_id'] );
		$this->assertSame( 'office@example.org', get_term_meta( $term['term_id'], Organizers::EMAIL, true ) );
		$this->assertSame( 'http://club.example.org', get_term_meta( $term['term_id'], Organizers::WEBSITE, true ), 'An address without its scheme gets one.' );
		unset( $_POST[ Organizers::EMAIL ], $_POST[ Organizers::WEBSITE ] );
	}
}
