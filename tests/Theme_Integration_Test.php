<?php
/**
 * Infinitum config.php wiring.
 *
 * @package Infinitum
 */

namespace ProductManager\ClientUpdater\Tests;

use ProductManager\ClientUpdater\V1\Updater;

/**
 * Covers the theme config file. Product names stay in that file, not the core classes.
 */
class Theme_Integration_Test extends Updater_Test_Case {
	/**
	 * Load Infinitum's updater config.
	 *
	 * @return array<string, mixed>
	 */
	private function infinitum_config() {
		$config = require dirname( __DIR__ ) . '/inc/updater/config.php';
		$this->assertIsArray( $config );

		return $config;
	}

	/**
	 * No server URL means update checks stay off.
	 *
	 * @return void
	 */
	public function test_config_without_a_server_is_disabled() {
		$config  = $this->infinitum_config();
		$updater = new Updater( $config );
		$updater->register();

		$this->assertSame( '', $config['server_url'] );
		$this->assertSame( 'infinitum', $config['text_domain'] );
		$this->assertSame( 'infinitum_updater', $config['hook_prefix'] );
		$this->assertFalse( $updater->enabled() );
		$hooks = array_column( $GLOBALS['infinitum_test_hooks'], 1 );
		$this->assertSame( array( 'http_request_args' ), $hooks );
	}

	/**
	 * The filter supplies the server, and the theme version comes from the stylesheet.
	 *
	 * @return void
	 */
	public function test_config_uses_the_theme_version_and_server_filter() {
		$GLOBALS['infinitum_test_filters']['infinitum_update_server_url']  = 'https://store.example.com/wp-json/product-manager/v1/';
		$GLOBALS['infinitum_test_filters']['infinitum_update_license_key'] = static function () {
			return 'from-filter';
		};
		$GLOBALS['infinitum_test_http_handler']                            = function () {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => $this->response_json(),
			);
		};

		$updater = new Updater( $this->infinitum_config() );
		$result  = $updater->filter_theme_updates( new \stdClass() );

		$this->assertTrue( $updater->enabled() );
		$this->assertSame( '1.2.0', $result->response['infinitum']['new_version'] );
		$this->assertSame( '0.0.0infinitum', $updater->client()->config()->version() );
		$this->assertSame( 'infinitum', $updater->client()->config()->text_domain() );

		$sent = $GLOBALS['infinitum_test_http_requests'][0];
		$this->assertSame( 'https://store.example.com/wp-json/product-manager/v1/updates/check', $sent['url'] );
		$this->assertStringNotContainsString( '?', $sent['url'] );
		$body = json_decode( $sent['args']['body'], true );
		$this->assertSame( 'infinitum', $body['slug'] );
		$this->assertSame( 'theme', $body['type'] );
		$this->assertSame( '0.0.0infinitum', $body['version'] );
		$this->assertSame( '6.7', $body['wp_version'] );
		$this->assertSame( 'https://customer-site.com', $body['site_url'] );
		$this->assertSame( 'from-filter', $body['license_key'] );
		$this->assertStringNotContainsString( 'from-filter', $sent['url'] );
		$this->assertStringNotContainsString( 'customer-site.com', $sent['url'] );
		$this->assertSame( 'WordPressClientUpdater/1', $sent['args']['user-agent'] );
	}

	/**
	 * A non-string filter value does not enable the updater.
	 *
	 * @return void
	 */
	public function test_non_string_server_filter_disables_checks() {
		$GLOBALS['infinitum_test_filters']['infinitum_update_server_url'] = array( 'https://store.example.com' );
		$config = $this->infinitum_config();

		$this->assertSame( '', $config['server_url'] );
		$this->assertFalse( ( new Updater( $config ) )->enabled() );
	}
}
