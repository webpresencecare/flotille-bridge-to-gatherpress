<?php
/**
 * Uninstall: keeps the data unless the owner opted in (Settings, "Delete data on uninstall"; see
 * includes/class-uninstall.php).
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-rsvp-emails.php';
require_once __DIR__ . '/includes/class-price.php';
require_once __DIR__ . '/includes/class-organizers.php';
require_once __DIR__ . '/includes/class-topic-colors.php';
require_once __DIR__ . '/includes/class-mec-import.php';
require_once __DIR__ . '/includes/class-uninstall.php';

Flotille\Bridge_To_GatherPress\Uninstall::run();
