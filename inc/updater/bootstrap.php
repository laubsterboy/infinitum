<?php
/**
 * Loads the reusable Product Manager client updater.
 *
 * Copy this directory into another theme or plugin and require this file.
 * If two copies are active, the first one to define the classes is used.
 *
 * @package Infinitum
 * @since   1.10.0
 */

defined( 'ABSPATH' ) || defined( 'INFINITUM_UPDATER_TESTING' ) || exit;

if ( ! class_exists( '\infinitum\inc\updater\Updater', false ) ) {
	require_once __DIR__ . '/config.php';
	require_once __DIR__ . '/http-client.php';
	require_once __DIR__ . '/wordpress-http-client.php';
	require_once __DIR__ . '/update-cache.php';
	require_once __DIR__ . '/wordpress-update-cache.php';
	require_once __DIR__ . '/update-client.php';
	require_once __DIR__ . '/updater.php';
	require_once __DIR__ . '/theme-integration.php';
}
