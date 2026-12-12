<?php
/**
 * Site-transient cache for update checks.
 *
 * @package ProductManagerClientUpdater
 * @since   1.10.0
 */

namespace ProductManager\ClientUpdater\V1;

defined( 'ABSPATH' ) || defined( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING' ) || exit;

if ( class_exists( __NAMESPACE__ . '\\WordPress_Update_Cache', false ) ) {
	return;
}

/**
 * Stores updater cache entries as WordPress site transients.
 *
 * Site transients match the scope of core's update_themes and update_plugins
 * data, including network admin on multisite.
 *
 * @since 1.10.0
 */
class WordPress_Update_Cache implements Update_Cache {
	/**
	 * Read a site transient.
	 *
	 * @since 1.10.0
	 *
	 * @param string $key Cache key.
	 * @return mixed
	 */
	public function get( $key ) {
		return get_site_transient( $this->transient_key( $key ) );
	}

	/**
	 * Write a site transient.
	 *
	 * @since 1.10.0
	 *
	 * @param string $key   Cache key.
	 * @param mixed  $value Cached value.
	 * @param int    $ttl   Lifetime in seconds.
	 * @return void
	 */
	public function set( $key, $value, $ttl ) {
		set_site_transient( $this->transient_key( $key ), $value, (int) $ttl );
	}

	/**
	 * Delete a site transient.
	 *
	 * @since 1.10.0
	 *
	 * @param string $key Cache key.
	 * @return void
	 */
	public function delete( $key ) {
		delete_site_transient( $this->transient_key( $key ) );
	}

	/**
	 * Keep transient names short and free of raw URLs or license material.
	 *
	 * @since 1.10.0
	 *
	 * @param string $key Cache key.
	 * @return string
	 */
	private function transient_key( $key ) {
		$key = is_string( $key ) ? $key : '';

		return 'pm_cu_v1_' . md5( $key );
	}
}
