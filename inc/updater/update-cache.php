<?php
/**
 * Cache contract for update-check results.
 *
 * @package Infinitum
 * @since   1.10.0
 */

namespace infinitum\inc\updater;

defined( 'ABSPATH' ) || defined( 'INFINITUM_UPDATER_TESTING' ) || exit;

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
