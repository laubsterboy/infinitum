<?php
/**
 * Update client behavior.
 *
 * @package Infinitum
 */

namespace ProductManager\ClientUpdater\Tests;

use ProductManager\ClientUpdater\V1\Config;
use ProductManager\ClientUpdater\V1\WordPress_Http_Client;
use ProductManager\ClientUpdater\V1\WordPress_Update_Cache;

/**
 * Covers the Product Manager request, cache, and URL rules.
 */
class Update_Client_Test extends Updater_Test_Case {
	/**
	 * The check is a JSON POST with only the contract fields.
	 *
	 * @return void
	 */
	public function test_check_posts_json_body_without_query_string() {
		list( $client, $http ) = $this->client(
			$this->theme_config(
				array(
					'license_key' => 'super-secret-license',
				)
			),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);

		$package = $client->check( $this->environment() );

		$this->assertIsArray( $package );
		$this->assertCount( 1, $http->requests );

		$request = $http->requests[0];
		$this->assertSame( 'https://store.example.com/wp-json/product-manager/v1/updates/check', $request['url'] );
		$this->assertStringNotContainsString( '?', $request['url'] );
		$this->assertStringNotContainsString( 'super-secret-license', $request['url'] );
		$this->assertStringNotContainsString( 'customer-site.com', $request['url'] );
		$this->assertSame( 'WordPressClientUpdater/1', $request['user_agent'] );
		$this->assertStringNotContainsString( 'super-secret-license', $request['user_agent'] );
		$this->assertStringNotContainsString( 'customer-site.com', $request['user_agent'] );
		$this->assertSame(
			array(
				'slug'        => 'infinitum',
				'type'        => 'theme',
				'version'     => '0.0.0-infinitum',
				'wp_version'  => '6.7',
				'php_version' => '8.2',
				'site_url'    => 'https://customer-site.com',
				'license_key' => 'super-secret-license',
			),
			$request['payload']
		);
		$this->assertSame( 5, $request['timeout'] );
		$this->assertSame( '1.2.0', $package['version'] );
		$this->assertSame( hash( 'sha256', 'infinitum-package' ), $package['package_sha256'] );
		$this->assertStringNotContainsString( '<script', $package['sections']['changelog'] );
	}

	/**
	 * A string license is never executed, even when it names a function.
	 *
	 * @return void
	 */
	public function test_string_license_key_is_not_called() {
		$calls = 0;
		$key   = static function () use ( &$calls ) {
			$calls++;
			return 'called';
		};
		unset( $key );

		list( $client, $http ) = $this->client(
			$this->theme_config(
				array(
					'license_key' => 'product_manager_updater_test_must_not_run',
				)
			),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);

		$client->check( $this->environment() );

		$this->assertSame( 'product_manager_updater_test_must_not_run', $http->requests[0]['payload']['license_key'] );
	}

	/**
	 * A throwing license callback does not contact the store or escape.
	 *
	 * The callback is the configured key source. When it fails there is no
	 * key to send, so the update check is skipped.
	 *
	 * @return void
	 */
	public function test_throwing_license_callback_does_not_escape() {
		list( $client, $http ) = $this->client(
			$this->theme_config(
				array(
					'license_key' => static function () {
						throw new \RuntimeException( 'license store unavailable' );
					},
				)
			),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);

		$package = $client->check( $this->environment() );

		$this->assertNull( $package );
		$this->assertSame( array(), $http->requests );
	}

	/**
	 * Array callbacks are invoked at check time.
	 *
	 * @return void
	 */
	public function test_array_license_callback_is_invoked() {
		$provider = new class() {
			/**
			 * License key.
			 *
			 * @return string
			 */
			public function key() {
				return 'from-object';
			}
		};

		list( $client, $http ) = $this->client(
			$this->theme_config(
				array(
					'license_key' => array( $provider, 'key' ),
				)
			),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);

		$client->check( $this->environment() );

		$this->assertSame( 'from-object', $http->requests[0]['payload']['license_key'] );
	}

	/**
	 * Credentials in the site URL are not sent.
	 *
	 * @return void
	 */
	public function test_site_url_credentials_are_removed() {
		list( $client, $http ) = $this->client(
			$this->theme_config(),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);

		$client->check(
			$this->environment(
				array(
					'site_url' => 'https://user:secret-password@customer-site.com',
				)
			)
		);

		$this->assertSame( '', $http->requests[0]['payload']['site_url'] );
		$this->assertStringNotContainsString( 'secret-password', wp_json_encode( $http->requests[0] ) );
	}

	/**
	 * HTTP server URLs are refused unless the local opt-in is set.
	 *
	 * @return void
	 */
	public function test_http_server_requires_explicit_opt_in() {
		$config = $this->theme_config(
			array(
				'server_url' => 'http://localhost:8080/wp-json/product-manager/v1',
			)
		);

		list( $blocked, $blocked_http ) = $this->client(
			$config,
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);
		$this->assertNull( $blocked->check( $this->environment() ) );
		$this->assertSame( array(), $blocked_http->requests );

		list( $allowed, $allowed_http ) = $this->client(
			$config,
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);
		$package                        = $allowed->check(
			$this->environment(
				array(
					'allow_insecure' => true,
				)
			)
		);

		$this->assertIsArray( $package );
		$this->assertSame( 'http://localhost:8080/wp-json/product-manager/v1/updates/check', $allowed_http->requests[0]['url'] );
	}

	/**
	 * A query string on the server URL disables checks.
	 *
	 * @return void
	 */
	public function test_server_url_with_query_is_rejected() {
		list( $client, $http ) = $this->client(
			$this->theme_config(
				array(
					'server_url' => 'https://store.example.com/wp-json/product-manager/v1?license_key=secret',
				)
			),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);

		$this->assertNull( $client->check( $this->environment() ) );
		$this->assertSame( array(), $http->requests );
	}

	/**
	 * An empty server URL does not touch the network.
	 *
	 * @return void
	 */
	public function test_empty_server_url_is_a_noop() {
		list( $client, $http ) = $this->client(
			$this->theme_config(
				array(
					'server_url' => '',
				)
			),
			null
		);

		$this->assertNull( $client->check( $this->environment() ) );
		$this->assertSame( array(), $http->requests );
	}

	/**
	 * Plain HTTP package URLs are dropped unless the opt-in is on.
	 *
	 * @return void
	 */
	public function test_insecure_download_url_is_removed() {
		list( $client ) = $this->client(
			$this->theme_config(),
			array(
				'code' => 200,
				'body' => $this->response_json(
					array(
						'download_url' => 'http://store.example.com/infinitum.zip',
					)
				),
			)
		);

		$package = $client->check( $this->environment() );

		$this->assertIsArray( $package );
		$this->assertSame( '', $package['download_url'] );
		$this->assertSame( '', $package['package_sha256'] );
	}

	/**
	 * A digest that is not SHA-256 prevents the package from being offered.
	 *
	 * @return void
	 */
	public function test_invalid_sha256_drops_the_package() {
		list( $client ) = $this->client(
			$this->theme_config(),
			array(
				'code' => 200,
				'body' => $this->response_json(
					array(
						'package_sha256' => 'not-a-hash',
					)
				),
			)
		);

		$package = $client->check( $this->environment() );

		$this->assertSame( '', $package['download_url'] );
		$this->assertSame( '', $package['package_sha256'] );
	}

	/**
	 * Failures are cached briefly and do not include the response body.
	 *
	 * @return void
	 */
	public function test_errors_use_short_backoff_and_hide_the_body() {
		list( $client, $http, $cache ) = $this->client(
			$this->theme_config(
				array(
					'license_key' => 'super-secret-license',
				)
			),
			array(
				'code' => 503,
				'body' => '{"license_key":"super-secret-license","error":"down"}',
			)
		);

		$this->assertNull( $client->check( $this->environment() ) );
		$this->assertNull( $client->check( $this->environment() ) );
		$this->assertCount( 1, $http->requests );

		$encoded = (string) wp_json_encode( $cache->values );
		$this->assertStringNotContainsString( 'super-secret-license', $encoded );
		$this->assertStringNotContainsString( 'down', $encoded );
		$this->assertContains( Config::DEFAULT_ERROR_CACHE_TTL, $cache->ttls );
	}

	/**
	 * A successful check is reused until the cache is cleared.
	 *
	 * @return void
	 */
	public function test_success_is_cached_until_cleared() {
		list( $client, $http, $cache ) = $this->client(
			$this->theme_config(),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);

		$this->assertIsArray( $client->check( $this->environment() ) );
		$this->assertIsArray( $client->check( $this->environment() ) );
		$this->assertCount( 1, $http->requests );
		$this->assertContains( Config::DEFAULT_CACHE_TTL, $cache->ttls );

		$client->clear();
		$this->assertIsArray( $client->check( $this->environment() ) );
		$this->assertCount( 2, $http->requests );
	}

	/**
	 * A response for a different product is ignored.
	 *
	 * @return void
	 */
	public function test_slug_mismatch_is_rejected() {
		list( $client, $http ) = $this->client(
			$this->theme_config(),
			array(
				'code' => 200,
				'body' => $this->response_json(
					array(
						'slug' => 'other-theme',
					)
				),
			)
		);

		$this->assertNull( $client->check( $this->environment() ) );
		$this->assertNull( $client->check( $this->environment() ) );
		$this->assertCount( 1, $http->requests );
	}

	/**
	 * File digests are compared in constant time after normalization.
	 *
	 * @return void
	 */
	public function test_sha256_file_verification() {
		list( $client ) = $this->client( $this->theme_config(), null );
		$file           = tempnam( sys_get_temp_dir(), 'infupd' );
		$contents       = 'infinitum-package';
		file_put_contents( $file, $contents );
		$expected = hash( 'sha256', $contents );

		$this->assertTrue( $client->verify_sha256_file( $file, strtoupper( $expected ) ) );

		file_put_contents( $file, 'tampered' );
		$this->assertFalse( $client->verify_sha256_file( $file, $expected ) );

		unlink( $file );
	}

	/**
	 * Plugin identity rejects path traversal.
	 *
	 * @return void
	 */
	public function test_unsafe_plugin_basename_disables_the_client() {
		$config = Config::from_array(
			$this->plugin_config(
				array(
					'basename' => '../my-plugin.php',
				)
			)
		);

		$this->assertFalse( $config->valid() );
	}

	/**
	 * The WordPress transport keeps the body out of the URL and disables redirects.
	 *
	 * @return void
	 */
	public function test_wordpress_http_client_posts_raw_json() {
		$client   = new WordPress_Http_Client();
		$payload  = array(
			'slug'        => 'infinitum',
			'license_key' => 'super-secret-license',
			'site_url'    => 'https://customer-site.com',
		);
		$response = $client->post_json(
			'https://store.example.com/wp-json/product-manager/v1/updates/check',
			$payload,
			5,
			WordPress_Http_Client::USER_AGENT
		);

		$this->assertSame( 200, $response['code'] );
		$this->assertNotEmpty( $GLOBALS['infinitum_test_http_requests'] );

		$sent = $GLOBALS['infinitum_test_http_requests'][0];
		$this->assertStringNotContainsString( '?', $sent['url'] );
		$this->assertStringNotContainsString( 'super-secret-license', $sent['url'] );
		$this->assertIsString( $sent['args']['body'] );
		$this->assertSame( $payload, json_decode( $sent['args']['body'], true ) );
		$this->assertSame( 0, $sent['args']['redirection'] );
		$this->assertTrue( $sent['args']['sslverify'] );
		$this->assertSame( 'WordPressClientUpdater/1', $sent['args']['user-agent'] );
		$this->assertSame( 'application/json; charset=utf-8', $sent['args']['headers']['Content-Type'] );
	}

	/**
	 * A URL that already has a query is not requested.
	 *
	 * @return void
	 */
	public function test_wordpress_http_client_rejects_query_urls() {
		$client = new WordPress_Http_Client();

		$this->assertNull(
			$client->post_json(
				'https://store.example.com/check?license_key=secret',
				array( 'slug' => 'infinitum' ),
				5,
				WordPress_Http_Client::USER_AGENT
			)
		);
		$this->assertSame( array(), $GLOBALS['infinitum_test_http_requests'] );
	}

	/**
	 * Site transients round-trip through the WordPress cache adapter.
	 *
	 * @return void
	 */
	public function test_wordpress_cache_uses_site_transients() {
		$cache = new WordPress_Update_Cache();
		$cache->set( 'check_example', array( 'status' => 'ok' ), 50 );

		$this->assertSame( array( 'status' => 'ok' ), $cache->get( 'check_example' ) );

		$cache->delete( 'check_example' );

		$this->assertFalse( $cache->get( 'check_example' ) );
	}
}
