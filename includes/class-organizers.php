<?php
/**
 * Organizers (feature `organizers`): a taxonomy of organizers on events (TAXONOMY, a tags-like panel in the event
 * editor, no public archive), each with an email address, a phone number and a website (term meta, also in the REST
 * API, whose organizer routes are kept to people who may edit posts), and the Event Organizers block (`flotille-bridge-to-gatherpress/event-organizers`): the event's organizers,
 * each name linked to its website, with their email and phone when chosen.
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
 * Event organizers.
 */
final class Organizers {

	/** Taxonomy. */
	public const TAXONOMY = 'flotille_btg_organizer';

	/** Term meta: email address, phone, website. */
	public const EMAIL = 'flotille_bridge_to_gatherpress_email';

	public const PHONE = 'flotille_bridge_to_gatherpress_phone';

	public const WEBSITE = 'flotille_bridge_to_gatherpress_website';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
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
			self::TAXONOMY,
			array(
				array(
					'key'      => self::EMAIL,
					'label'    => __( 'Email', 'flotille-bridge-to-gatherpress' ),
					'type'     => 'email',
					'sanitize' => array( Settings::class, 'clean_address' ),
				),
				array(
					'key'      => self::PHONE,
					'label'    => __( 'Phone', 'flotille-bridge-to-gatherpress' ),
					'type'     => 'tel',
					'sanitize' => array( __CLASS__, 'clean_phone' ),
				),
				array(
					'key'      => self::WEBSITE,
					'label'    => __( 'Website', 'flotille-bridge-to-gatherpress' ),
					'type'     => 'url',
					'sanitize' => array( __CLASS__, 'clean_url' ),
				),
			)
		);
	}

	/**
	 * Registers the taxonomy, its term meta and the block.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_taxonomy(
			self::TAXONOMY,
			Gatherpress::EVENT_TYPE,
			array(
				'labels'             => array(
					'name'          => __( 'Organizers', 'flotille-bridge-to-gatherpress' ),
					'singular_name' => __( 'Organizer', 'flotille-bridge-to-gatherpress' ),
					'menu_name'     => __( 'Organizers', 'flotille-bridge-to-gatherpress' ),
					'all_items'     => __( 'All Organizers', 'flotille-bridge-to-gatherpress' ),
					'edit_item'     => __( 'Edit Organizer', 'flotille-bridge-to-gatherpress' ),
					'view_item'     => __( 'View Organizer', 'flotille-bridge-to-gatherpress' ),
					'update_item'   => __( 'Update Organizer', 'flotille-bridge-to-gatherpress' ),
					'add_new_item'  => __( 'Add Organizer', 'flotille-bridge-to-gatherpress' ),
					'new_item_name' => __( 'New Organizer Name', 'flotille-bridge-to-gatherpress' ),
					'search_items'  => __( 'Search Organizers', 'flotille-bridge-to-gatherpress' ),
					'not_found'     => __( 'No organizers found.', 'flotille-bridge-to-gatherpress' ),
					'back_to_items' => __( '&larr; Go to Organizers', 'flotille-bridge-to-gatherpress' ),
				),
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => true,
				'show_in_menu'       => true,
				'show_in_rest'       => true,
				'show_admin_column'  => true,
				'hierarchical'       => false,
				'rewrite'            => false,
				'query_var'          => false,
			)
		);
		$auth = static fn( $allowed, $key, $term_id ): bool => current_user_can( 'edit_term', (int) $term_id );
		foreach ( array(
			self::EMAIL   => array( Settings::class, 'clean_address' ),
			self::PHONE   => array( __CLASS__, 'clean_phone' ),
			self::WEBSITE => array( __CLASS__, 'clean_url' ),
		) as $key => $sanitize ) {
			register_term_meta(
				self::TAXONOMY,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'show_in_rest'      => true,
					'sanitize_callback' => $sanitize,
					'auth_callback'     => $auth,
				)
			);
		}
		// Core lists the terms of any taxonomy in the REST API to visitors: organizers' email and phone are for editors.
		Routes::guard_taxonomy( self::TAXONOMY, 'edit_posts' );
		Blocks::register( 'event-organizers' );
	}

	/**
	 * A phone number as stored: digits, spaces and + - ( ) . / only, at most 40 characters.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function clean_phone( $value ): string {
		return is_string( $value ) ? mb_substr( trim( (string) preg_replace( '/[^0-9+\-() .\/]/', '', $value ) ), 0, 40 ) : '';
	}

	/**
	 * A website as stored: an http or https address, or empty.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function clean_url( $value ): string {
		return is_string( $value ) ? sanitize_url( trim( $value ), array( 'http', 'https' ) ) : '';
	}

	/**
	 * The Event Organizers block's HTML (its render.php): a list of the event's organizers, nothing without any.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param mixed                $context    Block context.
	 * @return string
	 */
	public static function render( array $attributes, $context ): string {
		$event = Blocks::event_id( $context );
		$terms = 0 === $event ? array() : get_the_terms( $event, self::TAXONOMY );
		if ( ! is_array( $terms ) || array() === $terms ) {
			return '';
		}
		$items = '';
		foreach ( $terms as $term ) {
			if ( $term instanceof WP_Term ) {
				$items .= '<li>' . self::item( $term, ! empty( $attributes['showEmail'] ), ! empty( $attributes['showPhone'] ) ) . '</li>';
			}
		}
		return sprintf( '<ul %1$s>%2$s</ul>', get_block_wrapper_attributes(), $items );
	}

	/**
	 * One organizer: the name (linked to the website), and the email address and phone when asked.
	 *
	 * @param WP_Term $term       Organizer.
	 * @param bool    $show_email Show the email address.
	 * @param bool    $show_phone Show the phone number.
	 * @return string
	 */
	private static function item( WP_Term $term, bool $show_email, bool $show_phone ): string {
		$website = self::clean_url( get_term_meta( $term->term_id, self::WEBSITE, true ) );
		$html    = '' !== $website
			? sprintf( '<a href="%1$s">%2$s</a>', esc_url( $website ), esc_html( $term->name ) )
			: esc_html( $term->name );
		$email   = $show_email ? Settings::clean_address( get_term_meta( $term->term_id, self::EMAIL, true ) ) : '';
		if ( '' !== $email ) {
			$html .= sprintf( ' <a class="wp-block-flotille-bridge-to-gatherpress-event-organizers__email" href="mailto:%1$s">%2$s</a>', esc_attr( antispambot( $email ) ), esc_html( antispambot( $email ) ) );
		}
		$phone = $show_phone ? self::clean_phone( get_term_meta( $term->term_id, self::PHONE, true ) ) : '';
		if ( '' !== $phone ) {
			$html .= sprintf( ' <a class="wp-block-flotille-bridge-to-gatherpress-event-organizers__phone" href="tel:%1$s">%2$s</a>', esc_attr( (string) preg_replace( '/[^0-9+]/', '', $phone ) ), esc_html( $phone ) );
		}
		return $html;
	}
}
