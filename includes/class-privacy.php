<?php
/**
 * Privacy: a paragraph for the site's privacy policy guide. The plugin keeps no personal data of its own: its note on
 * an RSVP holds the answer and the guest count only, and a deleted RSVP's name and email address wait in WP-Cron
 * only until its email is sent (usually the next page view).
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The privacy policy text.
 */
final class Privacy {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'policy' ) );
	}

	/**
	 * Adds the paragraph to Settings, Privacy, Policy Guide.
	 *
	 * @return void
	 */
	public static function policy(): void {
		wp_add_privacy_policy_content(
			'Flotille Bridge to GatherPress',
			'<p>' . esc_html__( 'When RSVP emails are on: when you answer an event’s RSVP, change your answer or cancel, your name, email address, answer and number of guests are emailed to the event’s organizers, so they can plan the event and reply to you.', 'flotille-bridge-to-gatherpress' ) . '</p>'
		);
	}
}
