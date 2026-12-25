<?php
/**
 * Extra fields on a taxonomy's Add and Edit screens (term meta): used by Organizers (email, phone, website) and Topic
 * colors (a color). WordPress's term screens are server forms with their own nonces; the fields are saved on
 * `created_<taxonomy>` and `edited_<taxonomy>`, only for people who may edit the term.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Term meta fields on term screens.
 *
 * @phpstan-type Field array{key: string, label: string, type: string, sanitize: callable(string): string, help?: string, pattern?: string, placeholder?: string}
 */
final class Term_Fields {

	/**
	 * Adds fields to a taxonomy's screens and saves them.
	 *
	 * @param string            $taxonomy Taxonomy.
	 * @param array<int, Field> $fields   Fields (type: email, tel, url or color).
	 * @return void
	 */
	public static function add( string $taxonomy, array $fields ): void {
		add_action(
			$taxonomy . '_add_form_fields',
			static function () use ( $fields ): void {
				foreach ( $fields as $field ) {
					printf(
						'<div class="form-field"><label for="%1$s">%2$s</label><input type="%3$s" name="%1$s" id="%1$s" value=""%4$s />%5$s</div>',
						esc_attr( $field['key'] ),
						esc_html( $field['label'] ),
						esc_attr( $field['type'] ),
						self::extra( $field ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in extra().
						isset( $field['help'] ) ? '<p>' . esc_html( $field['help'] ) . '</p>' : ''
					);
				}
			}
		);
		add_action(
			$taxonomy . '_edit_form_fields',
			static function ( $term ) use ( $fields ): void {
				foreach ( $fields as $field ) {
					$value = $term instanceof \WP_Term ? (string) get_term_meta( $term->term_id, $field['key'], true ) : '';
					printf(
						'<tr class="form-field"><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="%3$s" name="%1$s" id="%1$s" value="%4$s"%5$s />%6$s</td></tr>',
						esc_attr( $field['key'] ),
						esc_html( $field['label'] ),
						esc_attr( $field['type'] ),
						esc_attr( $value ),
						self::extra( $field ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in extra().
						isset( $field['help'] ) ? '<p class="description">' . esc_html( $field['help'] ) . '</p>' : ''
					);
				}
			}
		);
		$save = static function ( $term_id ) use ( $fields ): void {
			$term_id = (int) $term_id;
			if ( $term_id < 1 || ! current_user_can( 'edit_term', $term_id ) ) {
				return;
			}
			foreach ( $fields as $field ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WordPress checked its own nonce before saving the term.
				if ( ! isset( $_POST[ $field['key'] ] ) || ! is_string( $_POST[ $field['key'] ] ) ) {
					continue;
				}
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Cleaned by the field's own sanitizer below.
				$value = ( $field['sanitize'] )( wp_unslash( $_POST[ $field['key'] ] ) );
				if ( '' === $value ) {
					delete_term_meta( $term_id, $field['key'] );
				} else {
					update_term_meta( $term_id, $field['key'], $value );
				}
			}
		};
		add_action( 'created_' . $taxonomy, $save );
		add_action( 'edited_' . $taxonomy, $save );
	}

	/**
	 * A field's pattern and placeholder attributes, escaped.
	 *
	 * @param array<string, mixed> $field Field.
	 * @return string
	 */
	private static function extra( array $field ): string {
		$html = '';
		foreach ( array( 'pattern', 'placeholder' ) as $attribute ) {
			if ( is_string( $field[ $attribute ] ?? null ) ) {
				$html .= sprintf( ' %1$s="%2$s"', $attribute, esc_attr( $field[ $attribute ] ) );
			}
		}
		return $html;
	}
}
