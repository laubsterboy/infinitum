<?php
/**
 * In-memory update cache for unit tests.
 *
 * @package Infinitum
 */

namespace ProductManager\ClientUpdater\Tests;

use ProductManager\ClientUpdater\V1\Update_Cache;

/**
 * Stores cache values on the instance.
 */
class Memory_Update_Cache implements Update_Cache {
	/**
	 * Stored values.
	 *
	 * @var array<string, mixed>
	 */
	public $values = array();

	/**
	 * Stored lifetimes.
	 *
	 * @var array<string, int>
	 */
	public $ttls = array();

	/**
	 * Read a value.
	 *
	 * @param string $key Cache key.
	 * @return mixed
	 */
	public function get( $key ) {
		return $this->values[ $key ] ?? false;
	}

	/**
	 * Store a value.
	 *
	 * @param string $key   Cache key.
	 * @param mixed  $value Value.
	 * @param int    $ttl   Lifetime.
	 * @return void
	 */
	public function set( $key, $value, $ttl ) {
		$this->values[ $key ] = $value;
		$this->ttls[ $key ]   = (int) $ttl;
	}

	/**
	 * Delete a value.
	 *
	 * @param string $key Cache key.
	 * @return void
	 */
	public function delete( $key ) {
		unset( $this->values[ $key ], $this->ttls[ $key ] );
	}
}
