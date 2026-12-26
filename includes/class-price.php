<?php
/**
 * Price (feature `price`): a price per event, as free text ("CHF 25, members 15"), in the post meta META. It is
 * edited in the event editor's sidebar (Price panel, src/admin/editor) and shown by the Event Price block
 * (`flotille-bridge-to-gatherpress/event-price`), which shows nothing for an event without a price. The meta is in
 * the REST API, so core's block bindings (a Paragraph bound to it) work too.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The event price.
 */
final class Price {

	/** Post meta of events. */
	public const META = 'flotille_bridge_to_gatherpress_price';

	/** Longest price, in characters. */
	public const MAX = 200;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor' ) );
	}

	/**
	 * Registers the meta and the block.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_post_meta(
			Gatherpress::EVENT_TYPE,
			self::META,
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'clean' ),
				'auth_callback'     => static fn( $allowed, $key, $post_id ): bool => current_user_can( 'edit_post', (int) $post_id ),
				'revisions_enabled' => true,
			)
		);
		Blocks::register( 'event-price' );
	}

	/**
	 * Loads the Price panel (src/admin/editor) when an event is edited (enqueue_block_editor_assets).
	 *
	 * @return void
	 */
	public static function enqueue_editor(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || Gatherpress::EVENT_TYPE !== $screen->post_type ) {
			return;
		}
		$asset = Admin::asset( 'editor' );
		wp_enqueue_script( 'flotille-bridge-to-gatherpress-editor', plugins_url( 'build/admin/editor.js', FLOTILLE_BRIDGE_TO_GATHERPRESS_FILE ), $asset['dependencies'], $asset['version'], array( 'in_footer' => true ) );
		wp_set_script_translations( 'flotille-bridge-to-gatherpress-editor', 'flotille-bridge-to-gatherpress', FLOTILLE_BRIDGE_TO_GATHERPRESS_DIR . '/languages' );
	}

	/**
	 * A price as stored: plain text on one line, at most MAX characters.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function clean( $value ): string {
		return is_scalar( $value ) ? mb_substr( sanitize_text_field( (string) $value ), 0, self::MAX ) : '';
	}

	/**
	 * An event's price, or empty.
	 *
	 * @param int $event_id Event.
	 * @return string
	 */
	public static function get( int $event_id ): string {
		return self::clean( get_post_meta( $event_id, self::META, true ) );
	}

	/**
	 * The Event Price block's HTML (its render.php): the text before it and the price, nothing without a price.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param mixed                $context    Block context.
	 * @return string
	 */
	public static function render( array $attributes, $context ): string {
		$price = self::get( Blocks::event_id( $context ) );
		if ( '' === $price ) {
			return '';
		}
		$before = is_string( $attributes['textBefore'] ?? null ) ? trim( $attributes['textBefore'] ) : '';
		return sprintf(
			'<p %1$s>%2$s<span class="wp-block-flotille-bridge-to-gatherpress-event-price__value">%3$s</span></p>',
			get_block_wrapper_attributes(),
			'' !== $before ? '<span class="wp-block-flotille-bridge-to-gatherpress-event-price__before">' . esc_html( $before ) . '</span> ' : '',
			esc_html( $price )
		);
	}
}
