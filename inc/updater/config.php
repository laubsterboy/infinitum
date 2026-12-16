<?php
/**
 * Infinitum settings for the Product Manager client updater.
 *
 * This is the only updater file that knows about Infinitum. Copying the
 * updater into another theme or plugin means editing that copy's config.php
 * and leaving every other file in the directory unchanged.
 *
 * @package Infinitum
 * @since   1.10.0
 */

defined( 'ABSPATH' ) || defined( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING' ) || exit;

$infinitum_server_url = 'https://store.johnrussell.dev/wp-json/product-manager/v1';
if ( defined( 'INFINITUM_UPDATE_SERVER_URL' ) && is_string( INFINITUM_UPDATE_SERVER_URL ) ) {
	$infinitum_server_url = INFINITUM_UPDATE_SERVER_URL;
}

if ( function_exists( 'apply_filters' ) ) {
	/**
	 * Filters the Product Manager server base URL for Infinitum.
	 *
	 * Return a URL such as https://store.example.com/wp-json/product-manager/v1.
	 * Return an empty string to leave update checks disabled. The value must
	 * not include a query string. Its host must match the theme's Update URI.
	 *
	 * @since 1.10.0
	 *
	 * @param string $url Production server URL, or INFINITUM_UPDATE_SERVER_URL when set.
	 */
	$infinitum_server_url = apply_filters( 'infinitum_update_server_url', $infinitum_server_url );
}

if ( ! is_string( $infinitum_server_url ) ) {
	$infinitum_server_url = '';
}

$infinitum_license_key = '';
if ( defined( 'INFINITUM_UPDATE_LICENSE_KEY' ) && is_string( INFINITUM_UPDATE_LICENSE_KEY ) ) {
	$infinitum_license_key = INFINITUM_UPDATE_LICENSE_KEY;
}

if ( function_exists( 'apply_filters' ) ) {
	/**
	 * Filters the license key sent with Infinitum update checks.
	 *
	 * The Updates screen is what validates and stores the key. Return a
	 * non-empty string, a closure, an invokable object, or an array callback
	 * only to replace that saved key in the request body. An empty string
	 * sends the saved key. The key is included only in the JSON body, never
	 * in a query string. Update checks stay disabled until a license is valid.
	 *
	 * @since 1.10.0
	 *
	 * @param string|object|array $license_key License key or a callback that returns one.
	 */
	$infinitum_license_key = apply_filters( 'infinitum_update_license_key', $infinitum_license_key );
	if ( ! is_string( $infinitum_license_key ) && ! is_object( $infinitum_license_key ) && ! is_array( $infinitum_license_key ) ) {
		$infinitum_license_key = '';
	}
}

$infinitum_slug    = 'infinitum';
$infinitum_version = '';
if ( function_exists( 'wp_get_theme' ) && function_exists( 'get_template' ) ) {
	$infinitum_theme = wp_get_theme( get_template() );
	if ( is_object( $infinitum_theme ) && method_exists( $infinitum_theme, 'get_stylesheet' ) && method_exists( $infinitum_theme, 'get' ) ) {
		$infinitum_stylesheet = (string) $infinitum_theme->get_stylesheet();
		if ( preg_match( '/^[a-z0-9][a-z0-9_-]{0,80}$/', $infinitum_stylesheet ) ) {
			$infinitum_slug = $infinitum_stylesheet;
		}
		$infinitum_version = (string) $infinitum_theme->get( 'Version' );
	}
}

$infinitum_allow_insecure = defined( 'INFINITUM_UPDATER_ALLOW_INSECURE_URLS' ) && true === INFINITUM_UPDATER_ALLOW_INSECURE_URLS;

return array(
	'type'                => 'theme',
	'slug'                => $infinitum_slug,
	'basename'            => '',
	'version'             => $infinitum_version,
	'server_url'          => trim( $infinitum_server_url ),
	'license_key'         => $infinitum_license_key,
	'name'                => 'Infinitum',
	'license_page'        => true,
	'allow_insecure_urls' => $infinitum_allow_insecure,
	'cache_ttl'           => 43200,
	'error_cache_ttl'     => 1800,
	'timeout'             => 5,
	'download_timeout'    => 60,
	'verify_sha256'       => true,
	'text_domain'         => 'infinitum',
	'hook_prefix'         => 'infinitum_updater',
);
