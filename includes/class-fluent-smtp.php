<?php
/**
 * What the plugin reads from FluentSMTP (read only): whether it is active on the site, and the sender addresses it
 * knows. FluentSMTP sends each email through the connection whose sender address (or one of its other addresses) is
 * the email's From address, so choosing the From address chooses the connection.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FluentSMTP's connections.
 *
 * @phpstan-type Sender array{address: string, name: string, connection: string}
 */
final class Fluent_Smtp {

	/** FluentSMTP's main file. */
	public const PLUGIN = 'fluent-smtp/fluent-smtp.php';

	/**
	 * Whether FluentSMTP is installed and active on the current site (on its own or for the whole network).
	 *
	 * @return bool
	 */
	public static function active(): bool {
		if ( ! function_exists( 'fluentMailGetSettings' ) ) {
			return false;
		}
		// As is_plugin_active() reads them, without loading its admin file on every request.
		if ( in_array( self::PLUGIN, (array) get_option( 'active_plugins', array() ), true ) ) {
			return true;
		}
		$network = is_multisite() ? get_site_option( 'active_sitewide_plugins', array() ) : array();
		return is_array( $network ) && isset( $network[ self::PLUGIN ] );
	}

	/**
	 * Every address FluentSMTP sends from, in alphabetical order, with the sender name and title of its connection.
	 * Empty when FluentSMTP is not active.
	 *
	 * @return array<int, Sender>
	 */
	public static function senders(): array {
		if ( ! self::active() ) {
			return array();
		}
		$settings    = fluentMailGetSettings( array() );
		$settings    = is_array( $settings ) ? $settings : array();
		$mappings    = is_array( $settings['mappings'] ?? null ) ? $settings['mappings'] : array();
		$connections = is_array( $settings['connections'] ?? null ) ? $settings['connections'] : array();
		$senders     = array();
		foreach ( $mappings as $address => $key ) {
			$address    = Settings::clean_address( (string) $address );
			$connection = ( is_int( $key ) || is_string( $key ) ) && is_array( $connections[ $key ] ?? null ) ? $connections[ $key ] : array();
			if ( '' === $address || array() === $connection ) {
				continue;
			}
			$provider            = is_array( $connection['provider_settings'] ?? null ) ? $connection['provider_settings'] : array();
			$senders[ $address ] = array(
				'address'    => $address,
				'name'       => is_string( $provider['sender_name'] ?? null ) ? Gatherpress::plain( $provider['sender_name'] ) : '',
				'connection' => is_string( $connection['title'] ?? null ) ? Gatherpress::plain( $connection['title'] ) : '',
			);
		}
		ksort( $senders );
		return array_values( $senders );
	}

	/**
	 * One of FluentSMTP's addresses, or null when FluentSMTP does not know it (or is not active).
	 *
	 * @param string $address Address.
	 * @return Sender|null
	 */
	public static function sender( string $address ): ?array {
		foreach ( self::senders() as $sender ) {
			if ( $sender['address'] === $address ) {
				return $sender;
			}
		}
		return null;
	}
}
