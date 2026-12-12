<?php
/**
 * Scripted HTTP client for unit tests.
 *
 * @package Infinitum
 */

namespace ProductManager\ClientUpdater\Tests;

use ProductManager\ClientUpdater\V1\Http_Client;

/**
 * Records JSON posts and returns a scripted response.
 */
class Fake_Http_Client implements Http_Client {
	/**
	 * Recorded requests.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $requests = array();

	/**
	 * Response returned by post_json(), or null for a transport failure.
	 *
	 * @var array{code:int,body:string}|null
	 */
	public $response = null;

	/**
	 * Throw from post_json() when true.
	 *
	 * @var bool
	 */
	public $throw = false;

	/**
	 * Responses returned in order before $response is used.
	 *
	 * @var array<int, array{code:int,body:string}|null>
	 */
	public $responses = array();

	/**
	 * Record the POST.
	 *
	 * @param string              $url        URL.
	 * @param array<string,mixed> $payload    Body.
	 * @param int                 $timeout    Timeout.
	 * @param string              $user_agent User-Agent.
	 * @return array{code:int,body:string}|null
	 */
	public function post_json( $url, array $payload, $timeout, $user_agent ) {
		$this->requests[] = array(
			'url'        => $url,
			'payload'    => $payload,
			'timeout'    => $timeout,
			'user_agent' => $user_agent,
		);

		if ( $this->throw ) {
			throw new \RuntimeException( 'network down' );
		}

		if ( array() !== $this->responses ) {
			return array_shift( $this->responses );
		}

		return $this->response;
	}
}
