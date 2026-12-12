<?php
/**
 * Cache contract for update-check results.
 *
 * @package ProductManagerClientUpdater
 * @since   1.10.0
 */

namespace ProductManager\ClientUpdater\V1;

defined( 'ABSPATH' ) || defined( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING' ) || exit;

if ( interface_exists( __NAMESPACE__ . '\\Update_Cache', false ) ) {
	return;
}

/**
 * Small key-value cache used for update responses and error backoff.
 *
 * @since 1.10.0
 */
interface Update_Cache {
	/**
	 * Read a cached value.
	 *
	 * @since 1.10.0
	 *
	 * @param string $key Cache key.
	 * @return mixed False when the key is missing.
	 */
	public function get( $key );

	/**
	 * Store a value.
	 *
	 * @since 1.10.0
	 *
	 * @param string $key   Cache key.
	 * @param mixed  $value Value to store. Must not include a license key.
	 * @param int    $ttl   Lifetime in seconds.
	 * @return void
	 */
	public function set( $key, $value, $ttl );

	/**
	 * Remove a value.
	 *
	 * @since 1.10.0
	 *
	 * @param string $key Cache key.
	 * @return void
	 */
	public function delete( $key );
}
