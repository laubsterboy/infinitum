<?php
/**
 * PHPUnit bootstrap for the Product Manager client updater.
 *
 * @package Infinitum
 */

define( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING', true );

require_once __DIR__ . '/stubs.php';
require_once dirname( __DIR__ ) . '/inc/updater/bootstrap.php';
require_once __DIR__ . '/class-memory-update-cache.php';
require_once __DIR__ . '/class-fake-http-client.php';
require_once __DIR__ . '/class-updater-test-case.php';
