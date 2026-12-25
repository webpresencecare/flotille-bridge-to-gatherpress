<?php
/**
 * Calendar filter and search (feature `calendar_filter`): the Calendar Filter block
 * (`flotille-bridge-to-gatherpress/calendar-filter`) puts a topic dropdown and a search field above GatherPress's
 * calendar or event lists. It is a plain form (GET, no script): its choice goes in the address (TOPIC_PARAM,
 * SEARCH_PARAM), and every Query Loop of GatherPress events on the page then shows only the events of that topic,
 * or with those words (`query_loop_block_query_vars`, after GatherPress's own filter). A topic set in a block's
 * own settings still applies: both must match.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The calendar filter.
 */
final class Calendar_Filter {

	/** Address parameter: a topic's slug. */
	public const TOPIC_PARAM = 'event_topic';

	/** Address parameter: words to look for. */
	public const SEARCH_PARAM = 'event_search';

	/** Longest search, in characters. */
	public const SEARCH_MAX = 100;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'query_loop_block_query_vars', array( __CLASS__, 'query_vars' ), 20 );
	}

	/**
	 * Registers the block.
	 *
	 * @return void
	 */
	public static function register(): void {
		Blocks::register( 'calendar-filter' );
	}

	/**
	 * The visitor's choice from the address: a topic that exists (or null) and the words (or empty).
	 *
	 * @return array{topic: WP_Term|null, search: string}
	 */
	public static function choice(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- A public filter of what is shown: nothing is changed.
		$slug   = isset( $_GET[ self::TOPIC_PARAM ] ) && is_string( $_GET[ self::TOPIC_PARAM ] ) ? sanitize_title( wp_unslash( $_GET[ self::TOPIC_PARAM ] ) ) : '';
		$search = isset( $_GET[ self::SEARCH_PARAM ] ) && is_string( $_GET[ self::SEARCH_PARAM ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::SEARCH_PARAM ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$term = '' !== $slug ? get_term_by( 'slug', $slug, Gatherpress::TOPIC_TAXONOMY ) : false;
		return array(
			'topic'  => $term instanceof WP_Term ? $term : null,
			'search' => trim( mb_substr( $search, 0, self::SEARCH_MAX ) ),
		);
	}

	/**
	 * Narrows a Query Loop of GatherPress events to the visitor's choice.
	 *
	 * @param mixed $query Query arguments.
	 * @return mixed
	 */
	public static function query_vars( $query ) {
		if ( ! is_array( $query ) || ! in_array( Gatherpress::EVENT_TYPE, (array) ( $query['post_type'] ?? array() ), true ) ) {
			return $query;
		}
		$choice = self::choice();
		if ( null !== $choice['topic'] ) {
			$tax_query             = is_array( $query['tax_query'] ?? null ) ? $query['tax_query'] : array();
			$tax_query[]           = array(
				'taxonomy' => Gatherpress::TOPIC_TAXONOMY,
				'field'    => 'term_id',
				'terms'    => array( $choice['topic']->term_id ),
			);
			$tax_query['relation'] = 'AND';
			$query['tax_query']    = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The visitor's chosen topic.
		}
		if ( '' !== $choice['search'] ) {
			$query['s'] = $choice['search'];
		}
		return $query;
	}

	/**
	 * The block's HTML (its render.php): the form, with the visitor's choice filled in.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string
	 */
	public static function render( array $attributes ): string {
		$show_topics = ! isset( $attributes['showTopics'] ) || ! empty( $attributes['showTopics'] );
		$show_search = ! isset( $attributes['showSearch'] ) || ! empty( $attributes['showSearch'] );
		if ( ! $show_topics && ! $show_search ) {
			return '';
		}
		$choice = self::choice();
		$id     = wp_unique_id( 'flotille-calendar-filter-' );
		$fields = '';
		if ( $show_topics ) {
			$options = sprintf( '<option value="">%s</option>', esc_html__( 'All topics', 'flotille-bridge-to-gatherpress' ) );
			$terms   = get_terms(
				array(
					'taxonomy'   => Gatherpress::TOPIC_TAXONOMY,
					'hide_empty' => true,
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$options .= sprintf(
					'<option value="%1$s"%2$s>%3$s</option>',
					esc_attr( $term->slug ),
					selected( null !== $choice['topic'] && $choice['topic']->term_id === $term->term_id, true, false ),
					esc_html( $term->name )
				);
			}
			$fields .= sprintf(
				'<p class="wp-block-flotille-bridge-to-gatherpress-calendar-filter__field"><label for="%1$s-topic">%2$s</label><select id="%1$s-topic" name="%3$s">%4$s</select></p>',
				esc_attr( $id ),
				esc_html__( 'Topic', 'flotille-bridge-to-gatherpress' ),
				esc_attr( self::TOPIC_PARAM ),
				$options
			);
		}
		if ( $show_search ) {
			$fields .= sprintf(
				'<p class="wp-block-flotille-bridge-to-gatherpress-calendar-filter__field"><label for="%1$s-search">%2$s</label><input type="search" id="%1$s-search" name="%3$s" value="%4$s" maxlength="%5$d" /></p>',
				esc_attr( $id ),
				esc_html__( 'Search events', 'flotille-bridge-to-gatherpress' ),
				esc_attr( self::SEARCH_PARAM ),
				esc_attr( $choice['search'] ),
				self::SEARCH_MAX
			);
		}
		// A GET form replaces the address's query: keep what finds this page on sites with plain permalinks.
		foreach ( array( 'page_id', 'p' ) as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read to rebuild the address only.
			$value = isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? absint( $_GET[ $key ] ) : 0;
			if ( $value > 0 ) {
				$fields .= sprintf( '<input type="hidden" name="%1$s" value="%2$d" />', esc_attr( $key ), $value );
			}
		}
		$clear = '';
		if ( null !== $choice['topic'] || '' !== $choice['search'] ) {
			$clear = sprintf(
				' <a class="wp-block-flotille-bridge-to-gatherpress-calendar-filter__clear" href="%1$s">%2$s</a>',
				esc_url( remove_query_arg( array( self::TOPIC_PARAM, self::SEARCH_PARAM ) ) ),
				esc_html__( 'Show all events', 'flotille-bridge-to-gatherpress' )
			);
		}
		return sprintf(
			'<form %1$s method="get" role="search" aria-label="%2$s">%3$s<p class="wp-block-flotille-bridge-to-gatherpress-calendar-filter__actions"><button type="submit" class="wp-element-button">%4$s</button>%5$s</p></form>',
			get_block_wrapper_attributes(),
			esc_attr__( 'Filter events', 'flotille-bridge-to-gatherpress' ),
			$fields,
			esc_html__( 'Show events', 'flotille-bridge-to-gatherpress' ),
			$clear
		);
	}
}
