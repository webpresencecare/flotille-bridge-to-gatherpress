<?php
/**
 * Uninstall (called by uninstall.php): on each site where "Delete data on uninstall" is on, deletes the plugin's own
 * data: its settings, its notes on RSVPs, prices, organizers (with their fields), topic colors and the import's
 * markers, and its waiting WP-Cron events. GatherPress's events, topics, venues and RSVPs stay, imported ones too.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Removes the plugin's data where its owner opted in.
 */
final class Uninstall {

	/**
	 * Runs on every site.
	 *
	 * @return void
	 */
	public static function run(): void {
		$sites = is_multisite() ? array_map(
			'intval',
			get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			)
		) : array( get_current_blog_id() );
		foreach ( $sites as $site_id ) {
			if ( is_multisite() ) {
				switch_to_blog( $site_id );
			}
			if ( Settings::get()['delete_data'] ) {
				self::site();
			}
			if ( is_multisite() ) {
				restore_current_blog();
			}
		}
	}

	/**
	 * Deletes the current site's settings and notes.
	 *
	 * @return void
	 */
	public static function site(): void {
		delete_metadata( 'comment', 0, Rsvp_Emails::NOTIFIED, '', true );
		foreach ( array( Price::META, Mec_Import::MARKER, Mec_Import::SYNCED ) as $key ) {
			delete_metadata( 'post', 0, $key, '', true );
		}
		if ( ! taxonomy_exists( Organizers::TAXONOMY ) ) {
			register_taxonomy( Organizers::TAXONOMY, 'gatherpress_event', array( 'public' => false ) );
		}
		$organizers = get_terms(
			array(
				'taxonomy'   => Organizers::TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		foreach ( is_array( $organizers ) ? $organizers : array() as $term ) {
			wp_delete_term( (int) $term, Organizers::TAXONOMY );
		}
		foreach ( array( Topic_Colors::META, Mec_Import::MARKER, Organizers::EMAIL, Organizers::PHONE, Organizers::WEBSITE ) as $key ) {
			delete_metadata( 'term', 0, $key, '', true );
		}
		wp_unschedule_hook( Rsvp_Emails::HOOK );
		wp_unschedule_hook( Rsvp_Emails::REMOVED_HOOK );
		wp_unschedule_hook( Rsvp_Emails::SUMMARY_HOOK );
		delete_option( Settings::OPTION );
	}
}
