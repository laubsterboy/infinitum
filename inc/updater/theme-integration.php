<?php
/**
 * Wires the client updater into the Infinitum theme.
 *
 * @package Infinitum
 * @since   1.10.0
 */

namespace infinitum\inc\updater;

defined( 'ABSPATH' ) || defined( 'INFINITUM_UPDATER_TESTING' ) || exit;

/**
 * Builds the Infinitum theme updater from constants and filters.
 *
 * The updater does nothing until a server URL is configured, so a checkout
 * without store settings never calls the network and never breaks wp-admin.
 *
 * @since 1.10.0
 */
class Theme_Integration {
	/**
	 * Updater instance retained for the request.
	 *
	 * @var Updater|null
	 */
	private static $updater = null;

	/**
	 * Start the theme updater and keep a reference to it.
	 *
	 * @since 1.10.0
	 *
	 * @return Updater
	 */
	public static function boot() {
		if ( self::$updater instanceof Updater ) {
			return self::$updater;
		}

		$theme   = wp_get_theme( get_template() );
		$version = $theme->exists() ? (string) $theme->get( 'Version' ) : '';
		$slug    = (string) $theme->get_stylesheet();
		if ( ! preg_match( '/^[a-z0-9][a-z0-9_-]{0,80}$/', $slug ) ) {
			$slug = 'infinitum';
		}

		self::$updater = new Updater(
			array(
				'type'          => Config::TYPE_THEME,
				'slug'          => $slug,
				'version'       => $version,
				'server_url'    => self::server_url(),
				'license_key'   => self::license_key(),
				'verify_sha256' => true,
			)
		);
		self::$updater->register();

		return self::$updater;
	}

	/**
	 * Forget the booted instance.
	 *
	 * @since 1.10.0
	 *
	 * @return void
	 */
	public static function reset() {
		self::$updater = null;
	}

	/**
	 * Server base URL from the constant and the infinitum_update_server_url filter.
	 *
	 * An empty string disables update checks.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	public static function server_url() {
		$url = '';
		if ( defined( 'INFINITUM_UPDATE_SERVER_URL' ) && is_string( INFINITUM_UPDATE_SERVER_URL ) ) {
			$url = INFINITUM_UPDATE_SERVER_URL;
		}

		if ( ! function_exists( 'apply_filters' ) ) {
			return is_string( $url ) ? trim( $url ) : '';
		}

		/**
		 * Filters the Product Manager server base URL for Infinitum.
		 *
		 * Return a URL such as https://store.example.com/wp-json/product-manager/v1.
		 * Return an empty string to leave update checks disabled. The value must
		 * not include a query string.
		 *
		 * @since 1.10.0
		 *
		 * @param string $url Server base URL from INFINITUM_UPDATE_SERVER_URL, or empty.
		 */
		$url = apply_filters( 'infinitum_update_server_url', $url );

		if ( ! is_string( $url ) ) {
			return '';
		}

		return trim( $url );
	}

	/**
	 * License key from the constant and the infinitum_update_license_key filter.
	 *
	 * The return value may be a string or a callable. Plain strings are sent as
	 * keys and are never invoked, so a key cannot accidentally name a PHP function.
	 *
	 * @since 1.10.0
	 *
	 * @return string|object|array
	 */
	public static function license_key() {
		$license_key = '';
		if ( defined( 'INFINITUM_UPDATE_LICENSE_KEY' ) && is_string( INFINITUM_UPDATE_LICENSE_KEY ) ) {
			$license_key = INFINITUM_UPDATE_LICENSE_KEY;
		}

		if ( ! function_exists( 'apply_filters' ) ) {
			return $license_key;
		}

		/**
		 * Filters the license key sent with Infinitum update checks.
		 *
		 * Return a string, a closure, an invokable object, or an array callback.
		 * The key is included only in the JSON body, never in a query string.
		 *
		 * @since 1.10.0
		 *
		 * @param string|object|array $license_key License key or a callback that returns one.
		 */
		$license_key = apply_filters( 'infinitum_update_license_key', $license_key );

		if ( is_string( $license_key ) || is_object( $license_key ) || is_array( $license_key ) ) {
			return $license_key;
		}

		return '';
	}
}
