<?php
/**
 * Settings: each site's own, kept in the site option OPTION, whether the plugin is active on one site, on some sites
 * or for the whole network (recipients and sender addresses belong to a site, so there are no network settings).
 *
 * - `rsvp_emails`: the RSVP emails feature (Rsvp_Emails) is on; `recipients` (empty: the site's administration email
 *   address), and which changes send an email (`notify_new`, `notify_change`, `notify_cancel`).
 * - `senders`: the sender addresses feature (Senders) is on; it only works while FluentSMTP is active. `rsvp_sender`
 *   and `other_sender`: an address of FluentSMTP, or empty for the site's default sender.
 * - `price`, `past_label`, `organizers`, `topic_colors` (with `topic_color_style`: bar or fill), `calendar_filter`,
 *   `mec_import`: the other features (Price, Past_Label, Organizers, Topic_Colors, Calendar_Filter, Mec_Import).
 * - `delete_data`: uninstalling deletes this site's settings and the plugin's data (Uninstall).
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, checks and saves the settings.
 *
 * @phpstan-type Values array{rsvp_emails: bool, recipients: string, notify_new: bool, notify_change: bool, notify_cancel: bool, senders: bool, rsvp_sender: string, other_sender: string, price: bool, past_label: bool, organizers: bool, topic_colors: bool, topic_color_style: string, calendar_filter: bool, mec_import: bool, delete_data: bool}
 */
final class Settings {

	/** Each site's option. */
	public const OPTION = 'flotille_bridge_to_gatherpress_settings';

	/** Most recipients for the RSVP emails. */
	public const RECIPIENTS_MAX = 10;

	/** Yes or no settings, with their defaults. */
	private const FLAGS = array(
		'rsvp_emails'     => false,
		'notify_new'      => true,
		'notify_change'   => true,
		'notify_cancel'   => true,
		'senders'         => false,
		'price'           => false,
		'past_label'      => false,
		'organizers'      => false,
		'topic_colors'    => false,
		'calendar_filter' => false,
		'mec_import'      => false,
		'delete_data'     => false,
	);

	/** How topic colors show in the calendar: a bar at the start of each event, or the event's background. */
	public const COLOR_STYLES = array( 'bar', 'fill' );

	/** Address settings. */
	private const ADDRESSES = array( 'rsvp_sender', 'other_sender' );

	/**
	 * Every setting's name.
	 *
	 * @return array<int, string>
	 */
	public static function keys(): array {
		return array_merge( array_keys( self::FLAGS ), array( 'recipients', 'topic_color_style' ), self::ADDRESSES );
	}

	/**
	 * The current site's settings.
	 *
	 * @return Values
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		return self::clean( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Settings checked: every key, each value valid or its default.
	 *
	 * @param array<mixed> $stored Values.
	 * @return Values
	 */
	private static function clean( array $stored ): array {
		return array(
			'rsvp_emails'       => self::flag( $stored, 'rsvp_emails' ),
			'recipients'        => self::clean_recipients( $stored['recipients'] ?? '' ),
			'notify_new'        => self::flag( $stored, 'notify_new' ),
			'notify_change'     => self::flag( $stored, 'notify_change' ),
			'notify_cancel'     => self::flag( $stored, 'notify_cancel' ),
			'senders'           => self::flag( $stored, 'senders' ),
			'rsvp_sender'       => self::clean_address( $stored['rsvp_sender'] ?? '' ),
			'other_sender'      => self::clean_address( $stored['other_sender'] ?? '' ),
			'price'             => self::flag( $stored, 'price' ),
			'past_label'        => self::flag( $stored, 'past_label' ),
			'organizers'        => self::flag( $stored, 'organizers' ),
			'topic_colors'      => self::flag( $stored, 'topic_colors' ),
			'topic_color_style' => in_array( $stored['topic_color_style'] ?? '', self::COLOR_STYLES, true ) ? (string) $stored['topic_color_style'] : 'bar',
			'calendar_filter'   => self::flag( $stored, 'calendar_filter' ),
			'mec_import'        => self::flag( $stored, 'mec_import' ),
			'delete_data'       => self::flag( $stored, 'delete_data' ),
		);
	}

	/**
	 * Saves the current site's settings (unknown keys are ignored, missing ones kept).
	 *
	 * @param array<string, mixed> $changes New values.
	 * @return Values The saved values.
	 */
	public static function update( array $changes ): array {
		$values = self::clean( array_merge( self::get(), array_intersect_key( $changes, array_flip( self::keys() ) ) ) );
		// Read on every request (which features start), so loaded with the site's other options.
		update_option( self::OPTION, $values, true );
		return $values;
	}

	/**
	 * Who gets the RSVP emails: the saved addresses, or the site's administration email address.
	 *
	 * @return array<int, string>
	 */
	public static function recipients(): array {
		$saved = self::get()['recipients'];
		if ( '' === $saved ) {
			$admin = (string) get_option( 'admin_email' );
			return is_email( $admin ) ? array( $admin ) : array();
		}
		return explode( ', ', $saved );
	}

	/**
	 * Recipients as stored: valid addresses only, without repeats, at most RECIPIENTS_MAX, separated by ", ".
	 * Commas, semicolons, spaces and new lines all separate addresses.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function clean_recipients( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$addresses = array();
		foreach ( (array) preg_split( '/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY ) as $part ) {
			$address = self::clean_address( $part );
			if ( '' !== $address && ! in_array( $address, $addresses, true ) ) {
				$addresses[] = $address;
			}
		}
		return implode( ', ', array_slice( $addresses, 0, self::RECIPIENTS_MAX ) );
	}

	/**
	 * One address as stored: valid and lower case, or empty.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function clean_address( $value ): string {
		$address = is_string( $value ) ? strtolower( sanitize_email( $value ) ) : '';
		return is_email( $address ) ? $address : '';
	}

	/**
	 * A yes or no setting from an array, its default when missing.
	 *
	 * @param array<mixed> $values Values.
	 * @param string       $key    Key (one of FLAGS).
	 * @return bool
	 */
	private static function flag( array $values, string $key ): bool {
		return array_key_exists( $key, $values ) ? (bool) filter_var( $values[ $key ], FILTER_VALIDATE_BOOLEAN ) : self::FLAGS[ $key ];
	}
}
