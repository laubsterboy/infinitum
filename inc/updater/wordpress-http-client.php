<?php
/**
 * WordPress HTTP API transport.
 *
 * @package ProductManagerClientUpdater
 * @since   1.10.0
 */

namespace ProductManager\ClientUpdater\V1;

defined( 'ABSPATH' ) || defined( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING' ) || exit;

if ( class_exists( __NAMESPACE__ . '\\WordPress_Http_Client', false ) ) {
	return;
}

/**
 * Sends update checks with wp_remote_post().
 *
 * @since 1.10.0
 */
class WordPress_Http_Client implements Http_Client {
	/**
	 * User-Agent sent on update checks.
	 *
	 * Kept generic so site URLs and license keys cannot land in access logs.
	 *
	 * @var string
	 */
	public const USER_AGENT = 'WordPressClientUpdater/1';

	/**
	 * POST JSON without following redirects.
	 *
	 * Redirects are disabled so a license key in the body cannot be forwarded
	 * to another host. The configured server URL must already be the final URL.
	 *
	 * @since 1.10.0
	 *
	 * @param string              $url        Absolute URL.
	 * @param array<string,mixed> $payload    Request body.
	 * @param int                 $timeout    Timeout in seconds.
	 * @param string              $user_agent User-Agent header value.
	 * @return array{code:int,body:string}|null
	 */
	public function post_json( $url, array $payload, $timeout, $user_agent ) {
		if ( ! is_string( $url ) || '' === $url || false !== strpbrk( $url, "?#\r\n" ) ) {
			return null;
		}

		if ( ! is_string( $user_agent ) || '' === $user_agent || strlen( $user_agent ) > 200 || false !== strpbrk( $user_agent, "\r\n" ) ) {
			$user_agent = self::USER_AGENT;
		}

		$encoded = wp_json_encode( $payload );
		if ( ! is_string( $encoded ) ) {
			return null;
		}

		$response = wp_remote_post(
			$url,
			array(
				'timeout'     => (int) $timeout,
				'redirection' => 0,
				'sslverify'   => true,
				'user-agent'  => $user_agent,
				'headers'     => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json; charset=utf-8',
				),
				'body'        => $encoded,
			)
		);

		if ( is_wp_error( $response ) || ! is_array( $response ) ) {
			return null;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		return array(
			'code' => (int) $code,
			'body' => is_string( $body ) ? $body : '',
		);
	}
}
