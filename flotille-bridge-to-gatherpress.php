<?php
/**
 * Plugin Name:       Flotille Bridge to GatherPress - Integrations for GatherPress
 * Plugin URI:        https://www.webpresencecare.com/plugins
 * Description:       Additions for GatherPress, each one switched on or off: RSVP emails, sender addresses, price, organizers, past label, calendar filter and colors, MEC import.
 * Version:           0.2.6
 * Requires at least: 7.2
 * Requires PHP:      8.4
 * Author:            Patricia BT
 * Author URI:        https://patriciabt.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       flotille-bridge-to-gatherpress
 * Domain Path:       /languages
 * Requires Plugins:  gatherpress
 * Update URI:        https://github.com/webpresencecare/flotille-bridge-to-gatherpress
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FLOTILLE_BRIDGE_TO_GATHERPRESS_VERSION', '0.2.6' );
define( 'FLOTILLE_BRIDGE_TO_GATHERPRESS_FILE', __FILE__ );
define( 'FLOTILLE_BRIDGE_TO_GATHERPRESS_DIR', __DIR__ );

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = __NAMESPACE__ . '\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$name = substr( $class_name, strlen( $prefix ) );
		$file = __DIR__ . '/includes/class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';
		if ( ! str_contains( $name, '\\' ) && is_readable( $file ) ) {
			require_once $file;
		}
	}
);

add_action( 'plugins_loaded', array( Plugin::class, 'boot' ) );
