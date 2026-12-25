<?php
/**
 * The settings screen (React, DataForm) in each site's Settings, reading and saving through the plugin's REST route
 * (Rest), wherever the plugin is active (also when it is active for the whole network: the settings belong to each
 * site).
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Menu entry, page and script.
 */
final class Admin {

	/** Page slug. */
	public const PAGE = 'flotille-bridge-to-gatherpress';

	/**
	 * Hook suffix of the page.
	 *
	 * @var string
	 */
	private static string $hook = '';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FLOTILLE_BRIDGE_TO_GATHERPRESS_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * The screen's address.
	 *
	 * @return string
	 */
	public static function url(): string {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	/**
	 * Settings, Flotille Bridge to GatherPress.
	 *
	 * @return void
	 */
	public static function menu(): void {
		// The plugin's name is not translated (only the words after " - " in its Plugin Name header are).
		$hook       = add_options_page( 'Flotille Bridge to GatherPress', 'Flotille Bridge to GatherPress', 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
		self::$hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * A Settings link on the site's Plugins screen.
	 *
	 * @param array<int|string, string> $links Links.
	 * @return array<int|string, string>
	 */
	public static function action_links( $links ): array {
		$links = (array) $links;
		if ( current_user_can( 'manage_options' ) ) {
			array_unshift( $links, sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::url() ), esc_html__( 'Settings', 'flotille-bridge-to-gatherpress' ) ) );
		}
		return $links;
	}

	/**
	 * The page: a heading and the root the React screen fills.
	 *
	 * @return void
	 */
	public static function render(): void {
		echo '<div class="wrap"><h1>' . esc_html( get_admin_page_title() ) . '</h1>';
		echo '<div id="flotille-bridge-to-gatherpress-settings"><noscript><p>' . esc_html__( 'This screen needs JavaScript.', 'flotille-bridge-to-gatherpress' ) . '</p></noscript></div></div>';
	}

	/**
	 * Loads the screen's script and styles on its page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public static function enqueue( $hook_suffix ): void {
		if ( '' === self::$hook || self::$hook !== $hook_suffix ) {
			return;
		}
		$asset = self::asset( 'settings' );
		wp_enqueue_script( 'flotille-bridge-to-gatherpress-settings', plugins_url( 'build/admin/settings.js', FLOTILLE_BRIDGE_TO_GATHERPRESS_FILE ), $asset['dependencies'], $asset['version'], array( 'in_footer' => true ) );
		wp_set_script_translations( 'flotille-bridge-to-gatherpress-settings', 'flotille-bridge-to-gatherpress', FLOTILLE_BRIDGE_TO_GATHERPRESS_DIR . '/languages' );
		if ( is_readable( FLOTILLE_BRIDGE_TO_GATHERPRESS_DIR . '/build/admin/settings.css' ) ) {
			wp_enqueue_style( 'flotille-bridge-to-gatherpress-settings', plugins_url( 'build/admin/settings.css', FLOTILLE_BRIDGE_TO_GATHERPRESS_FILE ), array( 'wp-components' ), $asset['version'] );
		}
	}

	/**
	 * Dependencies and version of a built admin script (build/admin/<name>.asset.php).
	 *
	 * @param string $name Entry name.
	 * @return array{dependencies: array<int, non-falsy-string>, version: string}
	 */
	public static function asset( string $name ): array {
		$file  = FLOTILLE_BRIDGE_TO_GATHERPRESS_DIR . '/build/admin/' . $name . '.asset.php';
		$asset = is_readable( $file ) ? require $file : array();
		return array(
			'dependencies' => is_array( $asset ) && isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? array_values( array_filter( array_map( 'strval', $asset['dependencies'] ) ) ) : array(),
			'version'      => is_array( $asset ) && isset( $asset['version'] ) ? (string) $asset['version'] : FLOTILLE_BRIDGE_TO_GATHERPRESS_VERSION,
		);
	}
}
