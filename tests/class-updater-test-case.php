<?php
/**
 * Shared fixtures for updater tests.
 *
 * @package Infinitum
 */

namespace ProductManager\ClientUpdater\Tests;

use ProductManager\ClientUpdater\V1\Config;
use ProductManager\ClientUpdater\V1\License_Store;
use ProductManager\ClientUpdater\V1\Update_Client;
use ProductManager\ClientUpdater\V1\Updater;
use PHPUnit\Framework\TestCase;

/**
 * Builds clients and sample Product Manager payloads.
 */
abstract class Updater_Test_Case extends TestCase {
	/**
	 * Reset WordPress stand-ins before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['infinitum_test_http_requests']       = array();
		$GLOBALS['infinitum_test_http_handler']        = null;
		$GLOBALS['infinitum_test_filters']             = array();
		$GLOBALS['infinitum_test_kses']                = array();
		$GLOBALS['infinitum_test_site_transients']     = array();
		$GLOBALS['infinitum_test_site_transient_ttls'] = array();
		$GLOBALS['infinitum_test_hooks']               = array();
		$GLOBALS['infinitum_test_downloads']           = array();
		$GLOBALS['infinitum_test_download_result']     = '';
		$GLOBALS['infinitum_test_deleted_files']       = array();
		$GLOBALS['infinitum_test_installing']          = false;
		$GLOBALS['infinitum_test_options']             = array();
		$GLOBALS['infinitum_test_transients']          = array();
		$GLOBALS['infinitum_test_user_meta']           = array();
		$GLOBALS['infinitum_test_hook_callbacks']      = array();
		$GLOBALS['infinitum_test_admin_pages']         = array();
		$GLOBALS['infinitum_test_redirects']           = array();
		$GLOBALS['infinitum_test_caps']                = array();
		$_POST = array();
		$_GET  = array();
		unset( $GLOBALS['pagenow'] );
	}

	/**
	 * Store a valid license for a product configuration.
	 *
	 * A string license_key in the config is the saved key. Otherwise the
	 * placeholder test key is saved. Callbacks are left for request time.
	 *
	 * @param array<string,mixed> $config Product configuration.
	 * @param string|null         $key    Key to store.
	 * @return License_Store
	 */
	protected function seed_valid_license( array $config, $key = null ) {
		$store = new License_Store( Config::from_array( $config ) );
		if ( null === $key ) {
			$key = ( isset( $config['license_key'] ) && is_string( $config['license_key'] ) && '' !== $config['license_key'] )
				? $config['license_key']
				: 'test-license-key';
		}

		$store->save_result(
			$key,
			array(
				'valid'      => true,
				'code'       => 'wppm_license_valid',
				'status'     => 'active',
				'expires_at' => null,
				'message'    => 'License is valid. Updates are enabled.',
				'checked_at' => time(),
			),
			false
		);

		return $store;
	}

	/**
	 * Default runtime environment.
	 *
	 * @param array<string, mixed> $overrides Replacement values.
	 * @return array<string, mixed>
	 */
	protected function environment( array $overrides = array() ) {
		return array_merge(
			array(
				'site_url'       => 'https://customer-site.com',
				'wp_version'     => '6.7',
				'php_version'    => '8.2',
				'allow_insecure' => false,
			),
			$overrides
		);
	}

	/**
	 * Theme updater settings.
	 *
	 * @param array<string, mixed> $overrides Replacement values.
	 * @return array<string, mixed>
	 */
	protected function theme_config( array $overrides = array() ) {
		return array_merge(
			array(
				'type'       => 'theme',
				'slug'       => 'infinitum',
				'version'    => '0.0.0-infinitum',
				'server_url' => 'https://store.example.com/wp-json/product-manager/v1',
			),
			$overrides
		);
	}

	/**
	 * Plugin updater settings.
	 *
	 * @param array<string, mixed> $overrides Replacement values.
	 * @return array<string, mixed>
	 */
	protected function plugin_config( array $overrides = array() ) {
		return array_merge(
			array(
				'type'       => 'plugin',
				'slug'       => 'my-plugin',
				'basename'   => 'my-plugin/my-plugin.php',
				'version'    => '1.0.0',
				'server_url' => 'https://store.example.com/wp-json/product-manager/v1',
			),
			$overrides
		);
	}

	/**
	 * Sample check response.
	 *
	 * @param array<string, mixed> $overrides Replacement values.
	 * @return array<string, mixed>
	 */
	protected function response_data( array $overrides = array() ) {
		return array_replace_recursive(
			array(
				'slug'           => 'infinitum',
				'type'           => 'theme',
				'name'           => 'Infinitum',
				'version'        => '1.2.0',
				'requires'       => '6.4',
				'tested'         => '6.7',
				'requires_php'   => '8.0',
				'last_updated'   => '2026-12-12 00:00:00',
				'homepage'       => 'https://www.wpinfinitum.com/',
				'download_url'   => 'https://store.example.com/wp-json/product-manager/v1/updates/download?slug=infinitum&token=download-token',
				'package_sha256' => hash( 'sha256', 'infinitum-package' ),
				'sections'       => array(
					'description' => 'A fluid block theme.',
					'changelog'   => '<p>Changes</p><script>alert(1)</script>',
				),
				'icons'          => array(
					'1x' => 'https://store.example.com/icon.png',
				),
				'banners'        => array(
					'low' => 'https://store.example.com/banner.jpg',
				),
				'license'        => array(
					'required'   => false,
					'status'     => 'not_required',
					'tier'       => null,
					'expires_at' => null,
				),
			),
			$overrides
		);
	}

	/**
	 * JSON body for a sample response.
	 *
	 * @param array<string, mixed> $overrides Replacement values.
	 * @return string
	 */
	protected function response_json( array $overrides = array() ) {
		return (string) wp_json_encode( $this->response_data( $overrides ) );
	}

	/**
	 * Client wired to the in-memory cache and fake HTTP transport.
	 *
	 * @param array<string, mixed>    $config   Updater settings.
	 * @param array{code:int,body:string}|null $response Scripted response.
	 * @param bool                    $licensed Whether to save a valid license first.
	 * @return array{0:Update_Client,1:Fake_Http_Client,2:Memory_Update_Cache,3:License_Store}
	 */
	protected function client( array $config, $response, $licensed = true ) {
		$http           = new Fake_Http_Client();
		$cache          = new Memory_Update_Cache();
		$http->response = $response;
		$parsed         = Config::from_array( $config );
		$store          = new License_Store( $parsed );
		if ( $licensed ) {
			$key = ( isset( $config['license_key'] ) && is_string( $config['license_key'] ) && '' !== $config['license_key'] )
				? $config['license_key']
				: 'test-license-key';
			$store->save_result(
				$key,
				array(
					'valid'      => true,
					'code'       => 'wppm_license_valid',
					'status'     => 'active',
					'expires_at' => null,
					'message'    => 'License is valid. Updates are enabled.',
					'checked_at' => time(),
				),
				false
			);
		}

		return array( new Update_Client( $parsed, $http, $cache, $store ), $http, $cache, $store );
	}

	/**
	 * Updater wired to the in-memory cache and fake HTTP transport.
	 *
	 * @param array<string, mixed> $config   Updater settings.
	 * @param array{code:int,body:string}|null $response Scripted response.
	 * @param array<string, mixed> $environment Runtime values.
	 * @param bool                 $licensed   Whether to save a valid license first.
	 * @return array{0:Updater,1:Fake_Http_Client,2:Memory_Update_Cache}
	 */
	protected function updater( array $config, $response, array $environment = array(), $licensed = true ) {
		$http           = new Fake_Http_Client();
		$cache          = new Memory_Update_Cache();
		$http->response = $response;
		$environment    = $this->environment( $environment );
		if ( $licensed ) {
			$this->seed_valid_license( $config );
		}

		$updater = new Updater(
			$config,
			$http,
			$cache,
			static function () use ( $environment ) {
				return $environment;
			}
		);

		return array( $updater, $http, $cache );
	}
}
