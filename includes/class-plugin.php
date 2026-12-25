<?php
/**
 * Start-up: hooks every part. Each feature starts only where its switch is on (Settings), and the sender addresses
 * only while FluentSMTP is active.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Boots the plugin.
 */
final class Plugin {

	/**
	 * Hooks everything (on plugins_loaded). Works on a single site and on a network.
	 *
	 * @return void
	 */
	public static function boot(): void {
		Routes::init();
		Rest::init();
		Blocks::init();
		if ( is_admin() ) {
			Admin::init();
			Privacy::init();
		}
		Updater::init();
		foreach ( self::features() as $feature ) {
			$feature::init();
		}
	}

	/**
	 * The features that run on the current site: those switched on, the sender addresses only while FluentSMTP is
	 * active, none without GatherPress.
	 *
	 * @return array<int, class-string<Rsvp_Emails>|class-string<Senders>|class-string<Price>|class-string<Past_Label>|class-string<Organizers>|class-string<Topic_Colors>|class-string<Calendar_Filter>|class-string<Mec_Import>>
	 */
	public static function features(): array {
		if ( ! Gatherpress::active() ) {
			return array();
		}
		$settings = Settings::get();
		$features = array();
		foreach ( array(
			'rsvp_emails'     => Rsvp_Emails::class,
			'price'           => Price::class,
			'past_label'      => Past_Label::class,
			'organizers'      => Organizers::class,
			'topic_colors'    => Topic_Colors::class,
			'calendar_filter' => Calendar_Filter::class,
			'mec_import'      => Mec_Import::class,
		) as $key => $feature ) {
			if ( $settings[ $key ] ) {
				$features[] = $feature;
			}
		}
		if ( $settings['senders'] && Fluent_Smtp::active() ) {
			$features[] = Senders::class;
		}
		return $features;
	}
}
