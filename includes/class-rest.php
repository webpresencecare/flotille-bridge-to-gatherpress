<?php
/**
 * REST routes of the settings screen: `flotille-bridge-to-gatherpress/v1/settings` (GET, POST), the current site's
 * settings, for its administrators (`manage_options`, policy manage_site of Routes). The answer also says what the
 * screen needs to know: whether FluentSMTP is active and its sender addresses, the site's administration email
 * address (the recipient when none is saved) and the most recipients allowed. Input is checked by the route's schema
 * and again by Settings. Also `flotille-bridge-to-gatherpress/v1/mec-import` (Mec_Import::routes()).
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's REST route.
 */
final class Rest {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Registers the route.
	 *
	 * @return void
	 */
	public static function routes(): void {
		$flag    = array( 'type' => 'boolean' );
		$address = array(
			'type'      => 'string',
			'maxLength' => 254,
		);
		Routes::rest(
			'/settings',
			array(
				array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => array( __CLASS__, 'get' ),
					'policy'   => 'manage_site',
				),
				array(
					'methods'  => WP_REST_Server::EDITABLE,
					'callback' => array( __CLASS__, 'save' ),
					'policy'   => 'manage_site',
					'args'     => array(
						'rsvp_emails'   => $flag,
						'recipients'    => array(
							'type'      => 'string',
							'maxLength' => 2000,
						),
						'notify_new'    => $flag,
						'notify_change' => $flag,
						'notify_cancel' => $flag,
						'senders'       => $flag,
						'rsvp_sender'   => $address,
						'other_sender'  => $address,
						'delete_data'   => $flag,
					),
				),
			)
		);
		Mec_Import::routes();
	}

	/**
	 * GET: the settings and what the screen needs.
	 *
	 * @return WP_REST_Response
	 */
	public static function get(): WP_REST_Response {
		return new WP_REST_Response( self::answer( Settings::get() ) );
	}

	/**
	 * POST: saves the settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function save( WP_REST_Request $request ): WP_REST_Response {
		$changes = array();
		foreach ( Settings::keys() as $key ) {
			if ( $request->has_param( $key ) ) {
				$changes[ $key ] = $request->get_param( $key );
			}
		}
		return new WP_REST_Response( self::answer( Settings::update( $changes ) ) );
	}

	/**
	 * Settings, with what the screen needs under `context`.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function answer( array $settings ): array {
		$settings['context'] = array(
			'fluent_smtp'    => Fluent_Smtp::active(),
			'senders'        => Fluent_Smtp::senders(),
			'admin_email'    => (string) get_option( 'admin_email' ),
			'recipients_max' => Settings::RECIPIENTS_MAX,
		);
		return $settings;
	}
}
