<?php
/**
 * Past event label (feature `past_label`): the Past Event Label block (`flotille-bridge-to-gatherpress/past-event`)
 * shows its text ("Past event" unless changed) once GatherPress says the event has ended, and nothing before; past
 * events also get the post class CLASS_NAME everywhere their post classes are printed (Query Loops, GatherPress's
 * calendar), for themes and styles.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The past event label.
 */
final class Past_Label {

	/** Post class of past events. */
	public const CLASS_NAME = 'flotille-past-event';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'post_class', array( __CLASS__, 'post_class' ), 10, 3 );
	}

	/**
	 * Registers the block.
	 *
	 * @return void
	 */
	public static function register(): void {
		Blocks::register( 'past-event' );
	}

	/**
	 * Adds CLASS_NAME to past events.
	 *
	 * @param mixed $classes  Classes.
	 * @param mixed $css      Classes asked for.
	 * @param mixed $post_id  Post ID.
	 * @return array<int, string>
	 */
	public static function post_class( $classes, $css = array(), $post_id = 0 ): array {
		$classes = array_values( array_filter( (array) $classes, 'is_string' ) );
		// Only events: post classes are printed for every post of every list.
		if ( is_numeric( $post_id ) && Gatherpress::EVENT_TYPE === get_post_type( (int) $post_id ) && Gatherpress::is_past( (int) $post_id ) ) {
			$classes[] = self::CLASS_NAME;
		}
		return $classes;
	}

	/**
	 * The default text.
	 *
	 * @return string
	 */
	public static function default_label(): string {
		return __( 'Past event', 'flotille-bridge-to-gatherpress' );
	}

	/**
	 * The block's HTML (its render.php): the text for a past event, nothing otherwise.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param mixed                $context    Block context.
	 * @return string
	 */
	public static function render( array $attributes, $context ): string {
		$event = Blocks::event_id( $context );
		if ( 0 === $event || ! Gatherpress::is_past( $event ) ) {
			return '';
		}
		$label = is_string( $attributes['label'] ?? null ) ? trim( wp_strip_all_tags( $attributes['label'] ) ) : '';
		return sprintf( '<p %1$s>%2$s</p>', get_block_wrapper_attributes(), esc_html( '' !== $label ? $label : self::default_label() ) );
	}
}
