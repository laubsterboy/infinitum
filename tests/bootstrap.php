<?php
/**
 * PHPUnit bootstrap for Infinitum theme integration tests.
 *
 * @package Infinitum
 */

define( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING', true );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/wordpress/' );
}

require_once __DIR__ . '/stubs.php';
