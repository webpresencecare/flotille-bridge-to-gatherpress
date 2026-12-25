<?php
/**
 * PHPUnit bootstrap: the WordPress test library (multisite with phpunit.xml.dist, single site with
 * phpunit-single.xml.dist), with GatherPress and this plugin loaded as must-use plugins would be. FluentSMTP is not
 * loaded (it replaces wp_mail()): the tests stand in for it (includes/class-bridge-testcase.php).
 *
 * Environment:
 * - WP_TESTS_DIR: the test library (tests/phpunit of wordpress-develop). Default: /tmp/wp-tests/develop/tests/phpunit,
 *   where `bash bin/install-wp-tests.sh /tmp/wp-tests` installs it.
 * - WP_TESTS_CONFIG_FILE_PATH: its wp-tests-config.php. Default: the one bin/install-wp-tests.sh writes next to its
 *   `develop` folder; without it, the test library looks in its own folders.
 * - WP_TESTS_PHPUNIT_POLYFILLS_PATH: the PHPUnit Polyfills, when the plugin's own vendor folder (composer install) has
 *   none.
 * - GATHERPRESS_DIR: GatherPress's folder. Default: /tmp/plugins/gatherpress, where
 *   `bash bin/get-gatherpress.sh /tmp/plugins` downloads it.
 *
 * The tests use their own WordPress copy and test database, never a site's data. On GitHub (ci.yml),
 * bin/install-wp-tests.sh and bin/get-gatherpress.sh install them.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

$flotille_bridge_to_gatherpress_tests_dir = getenv( 'WP_TESTS_DIR' ) ? rtrim( getenv( 'WP_TESTS_DIR' ), '/' ) : '/tmp/wp-tests/develop/tests/phpunit';
if ( ! is_file( $flotille_bridge_to_gatherpress_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "The WordPress test library was not found in $flotille_bridge_to_gatherpress_tests_dir: run `bash bin/install-wp-tests.sh /tmp/wp-tests`, or set WP_TESTS_DIR (README.md, Development).\n" );
	exit( 1 );
}

// The configuration: the one named, or the one bin/install-wp-tests.sh writes next to its develop folder; otherwise
// the test library finds its own.
$flotille_bridge_to_gatherpress_config = getenv( 'WP_TESTS_CONFIG_FILE_PATH' ) ? getenv( 'WP_TESTS_CONFIG_FILE_PATH' ) : dirname( $flotille_bridge_to_gatherpress_tests_dir, 3 ) . '/wp-tests-config.php';
if ( getenv( 'WP_TESTS_CONFIG_FILE_PATH' ) || ( 'develop' === basename( dirname( $flotille_bridge_to_gatherpress_tests_dir, 2 ) ) && is_file( $flotille_bridge_to_gatherpress_config ) ) ) {
	define( 'WP_TESTS_CONFIG_FILE_PATH', $flotille_bridge_to_gatherpress_config );
}

// The PHPUnit Polyfills: the plugin's own (composer install), or the ones named.
$flotille_bridge_to_gatherpress_polyfills = dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills';
if ( ! is_dir( $flotille_bridge_to_gatherpress_polyfills ) ) {
	$flotille_bridge_to_gatherpress_polyfills = (string) getenv( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' );
}
if ( '' !== $flotille_bridge_to_gatherpress_polyfills ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $flotille_bridge_to_gatherpress_polyfills );
}

// GatherPress: the folder named, or the one `bash bin/get-gatherpress.sh /tmp/plugins` downloads.
$flotille_bridge_to_gatherpress_gp_dir = getenv( 'GATHERPRESS_DIR' ) ? rtrim( getenv( 'GATHERPRESS_DIR' ), '/' ) : '/tmp/plugins/gatherpress';
if ( ! is_file( $flotille_bridge_to_gatherpress_gp_dir . '/gatherpress.php' ) ) {
	fwrite( STDERR, "GatherPress was not found in $flotille_bridge_to_gatherpress_gp_dir: run `bash bin/get-gatherpress.sh /tmp/plugins`, or set GATHERPRESS_DIR (README.md, Development).\n" );
	exit( 1 );
}
define( 'FLOTILLE_BRIDGE_TO_GATHERPRESS_TESTS_GATHERPRESS', $flotille_bridge_to_gatherpress_gp_dir . '/gatherpress.php' );

require_once $flotille_bridge_to_gatherpress_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require FLOTILLE_BRIDGE_TO_GATHERPRESS_TESTS_GATHERPRESS;
		require dirname( __DIR__, 2 ) . '/flotille-bridge-to-gatherpress.php';
	}
);

require $flotille_bridge_to_gatherpress_tests_dir . '/includes/bootstrap.php';

// GatherPress's tables, as its activation makes them.
\GatherPress\Core\Setup::get_instance()->activate_gatherpress_plugin( false );
// Which GatherPress the tests ran with (README: Tested with).
fwrite( STDOUT, sprintf( "GatherPress %s\n", defined( 'GATHERPRESS_VERSION' ) ? GATHERPRESS_VERSION : 'of an unknown version' ) );

require_once __DIR__ . '/includes/fluent-smtp-stand-in.php';
require_once __DIR__ . '/includes/class-bridge-testcase.php';
