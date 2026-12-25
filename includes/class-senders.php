<?php
/**
 * Sender addresses (feature `senders`, only while FluentSMTP is active): GatherPress's RSVP emails (its confirmation
 * links, and this plugin's RSVP emails) go out from one address of FluentSMTP, its other emails (event updates,
 * reminders, messages to members) from another, so FluentSMTP sends each through its own connection. Other emails of
 * the site keep its default sender.
 *
 * GatherPress has no sender setting: every email it sends passes its `gatherpress_email_recipient_consent` filter
 * (with the email's context and recipient) just before `wp_mail()`. The filter notes them; the next `wp_mail()` to
 * that same recipient gets the From address. An address FluentSMTP no longer knows is not used (the site's default
 * sender applies).
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sets the From address of GatherPress's emails.
 */
final class Senders {

	/** RSVP emails. */
	public const RSVP = 'rsvp';

	/** GatherPress's other emails. */
	public const OTHER = 'other';

	/**
	 * The GatherPress email about to be sent: its recipient and kind (RSVP or OTHER).
	 *
	 * @var array{to: string, kind: string}|null
	 */
	private static ?array $next = null;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		// Last, so the note matches GatherPress's final decision.
		add_filter( 'gatherpress_email_recipient_consent', array( __CLASS__, 'note' ), PHP_INT_MAX, 3 );
		add_filter( 'wp_mail', array( __CLASS__, 'apply' ), 20 );
	}

	/**
	 * Notes the GatherPress email about to be sent (the value passes unchanged).
	 *
	 * @param mixed $allowed   Whether GatherPress sends it.
	 * @param mixed $recipient Recipient (its `email`).
	 * @param mixed $context   GatherPress's context: rsvp, event, reminder or site_message.
	 * @return mixed
	 */
	public static function note( $allowed, $recipient = null, $context = '' ) {
		self::$next = null;
		$to         = is_array( $recipient ) && is_string( $recipient['email'] ?? null ) ? strtolower( trim( $recipient['email'] ) ) : '';
		if ( $allowed && '' !== $to ) {
			self::$next = array(
				'to'   => $to,
				'kind' => 'rsvp' === $context ? self::RSVP : self::OTHER,
			);
		}
		return $allowed;
	}

	/**
	 * Gives the noted GatherPress email its From address (any other email passes unchanged).
	 *
	 * @param mixed $atts wp_mail() arguments.
	 * @return mixed
	 */
	public static function apply( $atts ) {
		$next       = self::$next;
		self::$next = null;
		if ( null === $next || ! is_array( $atts ) ) {
			return $atts;
		}
		$to = is_array( $atts['to'] ?? null ) ? $atts['to'] : explode( ',', is_string( $atts['to'] ?? null ) ? $atts['to'] : '' );
		if ( 1 !== count( $to ) || ! is_string( $to[0] ) || strtolower( trim( $to[0] ) ) !== $next['to'] ) {
			return $atts;
		}
		$atts['headers'] = self::with_from( $atts['headers'] ?? array(), $next['kind'] );
		return $atts;
	}

	/**
	 * The address chosen for a kind of email, when the feature is on and FluentSMTP knows it; otherwise empty.
	 *
	 * @param string $kind RSVP or OTHER.
	 * @return string
	 */
	public static function address( string $kind ): string {
		return self::sender( $kind )['address'] ?? '';
	}

	/**
	 * FluentSMTP's sender chosen for a kind of email, when the feature is on and FluentSMTP knows it; otherwise null.
	 *
	 * @param string $kind RSVP or OTHER.
	 * @return array{address: string, name: string, connection: string}|null
	 */
	private static function sender( string $kind ): ?array {
		$settings = Settings::get();
		$address  = self::RSVP === $kind ? $settings['rsvp_sender'] : $settings['other_sender'];
		return $settings['senders'] && '' !== $address ? Fluent_Smtp::sender( $address ) : null;
	}

	/**
	 * Email headers with the From address chosen for a kind of email (in place of any other From); unchanged when
	 * none is chosen.
	 *
	 * @param mixed  $headers wp_mail() headers: a string or a list of lines.
	 * @param string $kind    RSVP or OTHER.
	 * @return mixed
	 */
	public static function with_from( $headers, string $kind ) {
		$sender = self::sender( $kind );
		if ( null === $sender ) {
			return $headers;
		}
		$lines = is_array( $headers ) ? $headers : explode( "\n", str_replace( "\r\n", "\n", is_string( $headers ) ? $headers : '' ) );
		$lines = array_values(
			array_filter(
				$lines,
				static fn( $line ): bool => is_string( $line ) && '' !== trim( $line ) && ! str_starts_with( strtolower( ltrim( $line ) ), 'from:' )
			)
		);
		$name  = '' !== $sender['name'] ? $sender['name'] : Gatherpress::plain( get_bloginfo( 'name' ) );
		// Characters that would end the name early in a From header.
		$name    = trim( str_replace( array( '"', '<', '>', ',', ';', "\r", "\n" ), '', $name ) );
		$lines[] = '' !== $name ? sprintf( 'From: %1$s <%2$s>', $name, $sender['address'] ) : 'From: ' . $sender['address'];
		return $lines;
	}
}
