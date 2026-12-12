<?php
/**
 * Infinitum theme wiring.
 *
 * @package Infinitum
 */

namespace infinitum\inc\updater\tests;

use infinitum\inc\updater\Theme_Integration;

/**
 * Covers the theme's server URL and license filters.
 */
class Theme_Integration_Test extends Updater_Test_Case {
	/**
	 * Drop the booted updater after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Theme_Integration::reset();
		parent::tearDown();
	}

	/**
	 * No server URL means the theme updater does not register hooks.
	 *
	 * @return void
	 */
	public function test_boot_without_a_server_is_disabled() {
		$updater = Theme_Integration::boot();

		$this->assertFalse( $updater->enabled() );
		$hooks = array_column( $GLOBALS['infinitum_test_hooks'], 1 );
		$this->assertSame( array( 'http_request_args' ), $hooks );
		$this->assertSame( '', Theme_Integration::server_url() );
	}

	/**
	 * The filter supplies the server, and the theme version comes from the stylesheet.
	 *
	 * @return void
	 */
	public function test_boot_uses_the_theme_version_and_server_filter() {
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

		$updater = Theme_Integration::boot();
		$result  = $updater->filter_theme_updates( new \stdClass() );

		$this->assertTrue( $updater->enabled() );
		$this->assertSame( '1.2.0', $result->response['infinitum']['new_version'] );
		$this->assertSame( '0.0.0infinitum', $updater->client()->config()->version() );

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

		$this->assertSame( '', Theme_Integration::server_url() );
		$this->assertFalse( Theme_Integration::boot()->enabled() );
	}
}
