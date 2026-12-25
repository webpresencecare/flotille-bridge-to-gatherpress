<?php
/**
 * Calendar features: topic colors (field, classes, CSS) and the filter and search (block, query).
 *
 * @package Flotille\Bridge_To_GatherPress
 */

use Flotille\Bridge_To_GatherPress\Calendar_Filter;
use Flotille\Bridge_To_GatherPress\Settings;
use Flotille\Bridge_To_GatherPress\Topic_Colors;

/**
 * @covers \Flotille\Bridge_To_GatherPress\Topic_Colors
 * @covers \Flotille\Bridge_To_GatherPress\Calendar_Filter
 */
class CalendarTest extends Bridge_TestCase {

	public function tear_down(): void {
		unset( $_GET[ Calendar_Filter::TOPIC_PARAM ], $_GET[ Calendar_Filter::SEARCH_PARAM ] );
		parent::tear_down();
	}

	public function test_colors_are_checked(): void {
		$this->assertSame( '#2e7d32', Topic_Colors::clean( '2E7D32' ), 'MEC stores colors without #.' );
		$this->assertSame( '#aabbcc', Topic_Colors::clean( '#abc' ) );
		$this->assertSame( '', Topic_Colors::clean( 'red; background:url(x)' ) );
		$this->assertSame( '#000000', Topic_Colors::text_color( '#ffd400' ) );
		$this->assertSame( '#ffffff', Topic_Colors::text_color( '#2e7d32' ) );
	}

	public function test_events_get_their_topic_classes_and_css_follows_the_style(): void {
		Topic_Colors::init();
		Topic_Colors::register();
		$green = wp_insert_term( 'Cinema', 'gatherpress_topic' );
		$plain = wp_insert_term( 'Talks', 'gatherpress_topic' );
		update_term_meta( $green['term_id'], Topic_Colors::META, '#2e7d32' );
		$event = $this->event();
		wp_set_object_terms( $event, array( $green['term_id'], $plain['term_id'] ), 'gatherpress_topic' );
		$classes = get_post_class( '', $event );
		$this->assertContains( 'flotille-topic-' . $green['term_id'], $classes );
		$this->assertContains( 'flotille-topic-' . $plain['term_id'], $classes );

		$css = Topic_Colors::css();
		$this->assertStringContainsString( '.wp-block-gatherpress-calendar-entries > .flotille-topic-' . $green['term_id'] . '{border-inline-start:0.25rem solid #2e7d32', $css );
		$this->assertStringNotContainsString( 'flotille-topic-' . $plain['term_id'], $css, 'No color, no rule.' );
		Settings::update( array( 'topic_color_style' => 'fill' ) );
		$this->assertStringContainsString( '{background-color:#2e7d32;color:#ffffff}', Topic_Colors::css() );
		Settings::update( array( 'topic_color_style' => 'rainbow' ) );
		$this->assertSame( 'bar', Settings::get()['topic_color_style'] );
	}

	public function test_topic_color_saved_from_the_topic_screen(): void {
		Topic_Colors::fields();
		$term = wp_insert_term( 'Music', 'gatherpress_topic' );
		wp_set_current_user( $this->user( 'administrator', true ) );
		$_POST[ Topic_Colors::META ] = '#DD823B';
		do_action( 'edited_gatherpress_topic', $term['term_id'] );
		$this->assertSame( '#dd823b', get_term_meta( $term['term_id'], Topic_Colors::META, true ) );
		$_POST[ Topic_Colors::META ] = '';
		do_action( 'edited_gatherpress_topic', $term['term_id'] );
		$this->assertSame( '', get_term_meta( $term['term_id'], Topic_Colors::META, true ), 'Emptied: removed.' );
		unset( $_POST[ Topic_Colors::META ] );
	}

	public function test_filter_narrows_event_queries_only(): void {
		$cinema = wp_insert_term( 'Cinema', 'gatherpress_topic', array( 'slug' => 'cinema' ) );
		$events = array( 'post_type' => 'gatherpress_event' );
		$this->assertSame( $events, Calendar_Filter::query_vars( $events ), 'Nothing chosen: unchanged.' );

		$_GET[ Calendar_Filter::TOPIC_PARAM ]  = 'cinema';
		$_GET[ Calendar_Filter::SEARCH_PARAM ] = '  film <b>night</b> ';
		$query                                 = Calendar_Filter::query_vars(
			$events + array(
				'tax_query' => array(
					array(
						'taxonomy' => 'gatherpress_topic',
						'terms'    => array( 99 ),
					),
				),
			)
		);
		$this->assertSame( 'film night', $query['s'] );
		$this->assertSame( 'AND', $query['tax_query']['relation'], 'A topic set on the block still applies.' );
		$this->assertSame( array( $cinema['term_id'] ), $query['tax_query'][1]['terms'] );
		$this->assertSame( array( 'post_type' => 'post' ), Calendar_Filter::query_vars( array( 'post_type' => 'post' ) ), 'Not events: unchanged.' );

		$_GET[ Calendar_Filter::TOPIC_PARAM ] = 'no-such-topic';
		unset( $_GET[ Calendar_Filter::SEARCH_PARAM ] );
		$this->assertArrayNotHasKey( 'tax_query', Calendar_Filter::query_vars( $events ), 'An unknown topic is ignored.' );
	}

	public function test_filter_finds_the_right_events_in_a_query(): void {
		Calendar_Filter::init();
		$cinema = wp_insert_term( 'Cinema', 'gatherpress_topic', array( 'slug' => 'cinema' ) );
		$film   = $this->event( 'Film night' );
		$talk   = $this->event( 'Talk about films' );
		$sail   = $this->event( 'Sailing' );
		wp_set_object_terms( $film, array( $cinema['term_id'] ), 'gatherpress_topic' );
		$_GET[ Calendar_Filter::TOPIC_PARAM ] = 'cinema';
		$ids                                  = ( new WP_Query(
			Calendar_Filter::query_vars(
				array(
					'post_type' => 'gatherpress_event',
					'fields'    => 'ids',
				)
			)
		) )->posts;
		$this->assertSame( array( $film ), array_map( 'intval', $ids ) );
		unset( $_GET[ Calendar_Filter::TOPIC_PARAM ] );
		$_GET[ Calendar_Filter::SEARCH_PARAM ] = 'film';
		$ids                                   = ( new WP_Query(
			Calendar_Filter::query_vars(
				array(
					'post_type' => 'gatherpress_event',
					'fields'    => 'ids',
					'orderby'   => 'ID',
					'order'     => 'ASC',
				)
			)
		) )->posts;
		$this->assertSame( array( $film, $talk ), array_map( 'intval', $ids ) );
		$this->assertNotContains( $sail, $ids );
	}

	public function test_topic_color_field_can_be_empty(): void {
		Topic_Colors::fields();
		ob_start();
		do_action( 'gatherpress_topic_add_form_fields', 'gatherpress_topic' );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'type="text"', $html, 'A browser’s color field is never empty, so a color could not be removed.' );
		$this->assertStringNotContainsString( 'type="color"', $html );
		$this->assertStringContainsString( 'pattern="#?[0-9a-fA-F]{3}([0-9a-fA-F]{3})?"', $html );
	}

	public function test_filter_keeps_the_page_on_plain_permalinks(): void {
		Calendar_Filter::register();
		$_GET['page_id'] = '12';
		$html            = render_block( parse_blocks( '<!-- wp:flotille-bridge-to-gatherpress/calendar-filter /-->' )[0] );
		unset( $_GET['page_id'] );
		$this->assertStringContainsString( '<input type="hidden" name="page_id" value="12" />', $html );
		$this->assertStringNotContainsString( 'name="p"', render_block( parse_blocks( '<!-- wp:flotille-bridge-to-gatherpress/calendar-filter /-->' )[0] ) );
	}

	public function test_filter_block_form(): void {
		Calendar_Filter::register();
		$cinema = wp_insert_term( 'Cinema & Film', 'gatherpress_topic', array( 'slug' => 'cinema' ) );
		wp_set_object_terms( $this->event(), array( $cinema['term_id'] ), 'gatherpress_topic' );
		wp_insert_term( 'Unused', 'gatherpress_topic' );
		$_GET[ Calendar_Filter::TOPIC_PARAM ]  = 'cinema';
		$_GET[ Calendar_Filter::SEARCH_PARAM ] = '"><script>';
		$html                                  = render_block( parse_blocks( '<!-- wp:flotille-bridge-to-gatherpress/calendar-filter /-->' )[0] );
		$this->assertStringContainsString( 'method="get"', $html );
		$this->assertStringContainsString( 'name="event_topic"', $html );
		$this->assertStringContainsString( '<option value="cinema" selected=\'selected\'>Cinema &amp; Film</option>', $html );
		$this->assertStringNotContainsString( 'Unused', $html, 'Topics without events are left out.' );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( 'Show all events', $html );
		$this->assertSame( 1, preg_match( '/<label for="([^"]+)-topic">/', $html, $match ) );
		$this->assertStringContainsString( 'id="' . $match[1] . '-topic"', $html );
		$this->assertSame( '', render_block( parse_blocks( '<!-- wp:flotille-bridge-to-gatherpress/calendar-filter {"showTopics":false,"showSearch":false} /-->' )[0] ) );
	}
}
