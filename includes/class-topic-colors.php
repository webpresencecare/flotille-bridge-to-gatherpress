<?php
/**
 * Topic colors (feature `topic_colors`): a color per GatherPress topic (term meta META, a color field on the
 * topic screens, also in the REST API), shown on the events of GatherPress's calendar: a bar at the start of each
 * event (`bar`) or its background (`fill`, with black or white text, whichever reads better). Each event gets the
 * post class `flotille-topic-<term ID>` for its topics; with several colored topics, the first one counts.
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
 * Topic colors.
 */
final class Topic_Colors {

	/** Term meta of topics: a color, #rrggbb. */
	public const META = 'flotille_bridge_to_gatherpress_color';

	/** Style handle (inline styles only). */
	public const HANDLE = 'flotille-bridge-to-gatherpress-topic-colors';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'post_class', array( __CLASS__, 'post_class' ), 10, 3 );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'enqueue' ) );
		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'fields' ) );
		}
	}


	/**
	 * The fields on the term screens (admin_init).
	 *
	 * @return void
	 */
	public static function fields(): void {
		Term_Fields::add(
			Gatherpress::TOPIC_TAXONOMY,
			array(
				array(
					'key'         => self::META,
					'label'       => __( 'Calendar color', 'flotille-bridge-to-gatherpress' ),
					'type'        => 'text',
					'pattern'     => '#?[0-9a-fA-F]{3}([0-9a-fA-F]{3})?',
					'placeholder' => '#2e7d32',
					'sanitize'    => array( __CLASS__, 'clean' ),
					'help'        => __( 'The color of this topic’s events in the calendar, as #rrggbb. Empty: none.', 'flotille-bridge-to-gatherpress' ),
				),
			)
		);
	}

	/**
	 * Registers the term meta.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_term_meta(
			Gatherpress::TOPIC_TAXONOMY,
			self::META,
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'clean' ),
				'auth_callback'     => static fn( $allowed, $key, $term_id ): bool => current_user_can( 'edit_term', (int) $term_id ),
			)
		);
	}

	/**
	 * A color as stored: #rrggbb in lower case, or empty. A color without # (as MEC stores them) is accepted.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function clean( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = strtolower( trim( $value ) );
		$value = '' !== $value && '#' !== $value[0] ? '#' . $value : $value;
		$color = (string) sanitize_hex_color( $value );
		if ( 4 === strlen( $color ) ) {
			$color = '#' . $color[1] . $color[1] . $color[2] . $color[2] . $color[3] . $color[3];
		}
		return $color;
	}

	/**
	 * Adds `flotille-topic-<term ID>` for each topic of an event.
	 *
	 * @param mixed $classes Classes.
	 * @param mixed $css     Classes asked for.
	 * @param mixed $post_id Post ID.
	 * @return array<int, string>
	 */
	public static function post_class( $classes, $css = array(), $post_id = 0 ): array {
		$classes = array_values( array_filter( (array) $classes, 'is_string' ) );
		if ( ! is_numeric( $post_id ) || Gatherpress::EVENT_TYPE !== get_post_type( (int) $post_id ) ) {
			return $classes;
		}
		$terms = get_the_terms( (int) $post_id, Gatherpress::TOPIC_TAXONOMY );
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$classes[] = 'flotille-topic-' . $term->term_id;
		}
		return $classes;
	}

	/**
	 * The CSS for every colored topic (empty when none has a color).
	 *
	 * @return string
	 */
	public static function css(): string {
		$terms = get_terms(
			array(
				'taxonomy'   => Gatherpress::TOPIC_TAXONOMY,
				'hide_empty' => false,
				'meta_key'   => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Topics are few.
			)
		);
		$fill  = 'fill' === Settings::get()['topic_color_style'];
		$rules = array();
		// Reversed, so the first topic of an event wins (a later rule of the same weight overrides an earlier one).
		foreach ( array_reverse( is_array( $terms ) ? $terms : array() ) as $term ) {
			$color = $term instanceof WP_Term ? self::clean( get_term_meta( $term->term_id, self::META, true ) ) : '';
			if ( '' === $color ) {
				continue;
			}
			$selector = '.wp-block-gatherpress-calendar-entries > .flotille-topic-' . $term->term_id;
			$rules[]  = $fill
				? sprintf( '%1$s{background-color:%2$s;color:%3$s}%1$s a{color:inherit}', $selector, $color, self::text_color( $color ) )
				: sprintf( '%1$s{border-inline-start:0.25rem solid %2$s;padding-inline-start:0.25rem}', $selector, $color );
		}
		return implode( '', $rules );
	}

	/**
	 * Loads the CSS (on the site and in the editor).
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		$css = self::css();
		if ( '' === $css ) {
			return;
		}
		wp_register_style( self::HANDLE, false, array(), FLOTILLE_BRIDGE_TO_GATHERPRESS_VERSION );
		wp_enqueue_style( self::HANDLE );
		wp_add_inline_style( self::HANDLE, $css );
	}

	/**
	 * Black or white, whichever has the better contrast on a color (WCAG relative luminance).
	 *
	 * @param string $color #rrggbb.
	 * @return string
	 */
	public static function text_color( string $color ): string {
		$channels  = array_map(
			static function ( string $hex ): float {
				$c = hexdec( $hex ) / 255;
				return $c <= 0.04045 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
			},
			str_split( substr( $color, 1, 6 ), 2 )
		);
		$luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
		// Contrast with black (L + 0.05) / 0.05 against with white 1.05 / (L + 0.05): black wins above about 0.179.
		return $luminance > 0.179 ? '#000000' : '#ffffff';
	}
}
