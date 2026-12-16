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
	 * config.php points at the production Product Manager server.
	 *
	 * @return void
	 */
	public function test_config_defaults_to_the_production_server() {
		$config  = $this->infinitum_config();
		$updater = new Updater( $config );
		$updater->register();

		$this->assertSame( 'https://store.johnrussell.dev/wp-json/product-manager/v1', $config['server_url'] );
		$this->assertSame( 'infinitum', $config['text_domain'] );
		$this->assertSame( 'infinitum_updater', $config['hook_prefix'] );
		$this->assertSame( 'Infinitum', $config['name'] );
		$this->assertTrue( $config['license_page'] );
		$this->assertTrue( $updater->enabled() );
		$hooks = array_column( $GLOBALS['infinitum_test_hooks'], 1 );
		$this->assertContains( 'http_request_args', $hooks );
		$this->assertContains( 'pre_set_site_transient_update_themes', $hooks );
		$this->assertContains( 'update_themes_store.johnrussell.dev', $hooks );
	}

	/**
	 * An empty server filter turns update checks off.
	 *
	 * WordPress.org stripping stays registered so the slug is still omitted
	 * from api.wordpress.org requests.
	 *
	 * @return void
	 */
	public function test_empty_server_filter_disables_checks() {
		$GLOBALS['infinitum_test_filters']['infinitum_update_server_url'] = '';
		$config  = $this->infinitum_config();
		$updater = new Updater( $config );
		$updater->register();

		$this->assertSame( '', $config['server_url'] );
		$this->assertFalse( $updater->enabled() );
		$hooks = array_column( $GLOBALS['infinitum_test_hooks'], 1 );
		$this->assertContains( 'http_request_args', $hooks );
		$this->assertContains( 'infinitum_updater_license_form', $hooks );
		$this->assertNotContains( 'pre_set_site_transient_update_themes', $hooks );
		$this->assertNotContains( 'update_themes_store.johnrussell.dev', $hooks );
	}

	/**
	 * The dev placeholder is a pre-release the update server can accept.
	 *
	 * Product Manager rejects 0.0.0infinitum. 0.0.0-infinitum matches its
	 * version pattern, and version_compare treats it as older than a release,
	 * including 0.0.0. Asset URLs keep using this string until a build stamps it.
	 *
	 * @return void
	 */
	public function test_dev_placeholder_is_an_accepted_prerelease() {
		$version = '0.0.0-infinitum';
		$pattern = '/^(?:0|[1-9]\d{0,4})(?:\.(?:0|[1-9]\d{0,4})){1,3}(?:[-+][0-9A-Za-z.-]+)?$/';

		$this->assertSame( 1, preg_match( $pattern, $version ) );
		$this->assertSame( 0, preg_match( $pattern, '0.0.0infinitum' ) );
		$this->assertLessThan( 0, version_compare( $version, '0.0.0' ) );
		$this->assertLessThan( 0, version_compare( $version, '1.10.0' ) );
		$this->assertLessThan( 0, version_compare( $version, '1.10.0-beta.1' ) );

		$style = file_get_contents( dirname( __DIR__ ) . '/style.css' );
		$theme = file_get_contents( dirname( __DIR__ ) . '/inc/theme.php' );
		$asset = require dirname( __DIR__ ) . '/inc/theme/drawers/blocks/drawer/view.asset.php';

		$this->assertIsString( $style );
		$this->assertIsString( $theme );
		$this->assertIsArray( $asset );
		$this->assertStringContainsString( 'Version: ' . $version, $style );
		$this->assertStringNotContainsString( '0.0.0infinitum', $style );
		$this->assertStringContainsString( "'" . $version . "'", $theme );
		$this->assertSame( $version, $asset['version'] );
		$this->assertSame( $version, $this->infinitum_config()['version'] );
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

		$config = $this->infinitum_config();
		$this->seed_valid_license( $config );
		$updater = new Updater( $config );
		$result  = $updater->filter_theme_updates( new \stdClass() );

		$this->assertTrue( $updater->enabled() );
		$this->assertSame( '1.2.0', $result->response['infinitum']['new_version'] );
		$this->assertSame( '0.0.0-infinitum', $updater->client()->config()->version() );
		$this->assertSame( 'infinitum', $updater->client()->config()->text_domain() );

		$sent = $GLOBALS['infinitum_test_http_requests'][0];
		$this->assertSame( 'https://store.example.com/wp-json/product-manager/v1/updates/check', $sent['url'] );
		$this->assertStringNotContainsString( '?', $sent['url'] );
		$body = json_decode( $sent['args']['body'], true );
		$this->assertSame( 'infinitum', $body['slug'] );
		$this->assertSame( 'theme', $body['type'] );
		$this->assertSame( '0.0.0-infinitum', $body['version'] );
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
