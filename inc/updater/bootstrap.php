<?php
/**
 * Loads the Product Manager client updater classes once.
 *
 * Copy this directory into another theme or plugin without editing the class
 * files. Require this file, then read that copy's config.php and construct
 * Updater with the returned array. A second copy on the same site skips these
 * class definitions and uses its own config.php.
 *
 * @package ProductManagerClientUpdater
 * @since   1.10.0
 */

defined( 'ABSPATH' ) || defined( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING' ) || exit;

if ( ! class_exists( '\ProductManager\ClientUpdater\V1\Updater', false ) ) {
	require_once __DIR__ . '/configuration.php';
	require_once __DIR__ . '/http-client.php';
	require_once __DIR__ . '/wordpress-http-client.php';
	require_once __DIR__ . '/update-cache.php';
	require_once __DIR__ . '/wordpress-update-cache.php';
	require_once __DIR__ . '/license-store.php';
	require_once __DIR__ . '/update-client.php';
	require_once __DIR__ . '/license-admin.php';
	require_once __DIR__ . '/updater.php';
}
