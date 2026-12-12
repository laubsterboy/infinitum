<?php
/**
 * HTTP transport for the Product Manager update check.
 *
 * @package ProductManagerClientUpdater
 * @since   1.10.0
 */

namespace ProductManager\ClientUpdater\V1;

defined( 'ABSPATH' ) || defined( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING' ) || exit;

if ( interface_exists( __NAMESPACE__ . '\\Http_Client', false ) ) {
	return;
}

/**
 * POSTs a JSON body and returns the status code plus the raw body.
 *
 * @since 1.10.0
 */
interface Http_Client {
	/**
	 * Send a JSON POST.
	 *
	 * Implementations must not place the payload in the query string.
	 *
	 * @since 1.10.0
	 *
	 * @param string               $url        Absolute URL.
	 * @param array<string,mixed>  $payload    JSON-serializable body.
	 * @param int                  $timeout    Timeout in seconds.
	 * @param string               $user_agent User-Agent header value.
	 * @return array{code:int,body:string}|null Null when the request cannot be completed.
	 */
	public function post_json( $url, array $payload, $timeout, $user_agent );
}
