<?php
/**
 * Drop-in loading and multi-product isolation.
 *
 * @package Infinitum
 */

namespace ProductManager\ClientUpdater\Tests;

use ProductManager\ClientUpdater\V1\Http_Client;
use ProductManager\ClientUpdater\V1\Updater;
use ProductManager\ClientUpdater\V1\WordPress_Update_Cache;

/**
 * Proves one site can load the updater more than once and run several products.
 */
class Drop_In_Test extends Updater_Test_Case {
	/**
	 * Requiring the bootstrap and class files again does not redeclare them.
	 *
	 * @return void
	 */
	public function test_updater_files_can_be_loaded_twice() {
		$directory = dirname( __DIR__ ) . '/inc/updater';

		require $directory . '/bootstrap.php';
		require $directory . '/bootstrap.php';

		$files = glob( $directory . '/*.php' );
		$this->assertIsArray( $files );
		foreach ( $files as $file ) {
			require $file;
			require $file;
		}

		$this->assertTrue( class_exists( Updater::class ) );
		$this->assertTrue( interface_exists( Http_Client::class ) );
		$this->assertTrue( interface_exists( \ProductManager\ClientUpdater\V1\Update_Cache::class ) );
	}

	/**
	 * A theme and two plugins on one store do not share cache rows or hook results.
	 *
	 * @return void
	 */
	public function test_multiple_products_on_one_store_stay_isolated() {
		$server = 'https://store.example.com/wp-json/product-manager/v1';
		$shared = new WordPress_Update_Cache();
		$env    = $this->environment();

		$theme_http           = new Fake_Http_Client();
		$alpha_http           = new Fake_Http_Client();
		$beta_http            = new Fake_Http_Client();
		$theme_http->response = array(
			'code' => 200,
			'body' => $this->response_json(),
		);
		$alpha_http->response = array(
			'code' => 200,
			'body' => $this->response_json(
				array(
					'slug' => 'alpha-plugin',
					'type' => 'plugin',
					'name' => 'Alpha',
				)
			),
		);
		$beta_http->response  = array(
			'code' => 200,
			'body' => $this->response_json(
				array(
					'slug' => 'beta-plugin',
					'type' => 'plugin',
					'name' => 'Beta',
				)
			),
		);

		$this->seed_valid_license( $this->theme_config( array( 'server_url' => $server ) ) );
		$this->seed_valid_license(
			$this->plugin_config(
				array(
					'slug'       => 'alpha-plugin',
					'basename'   => 'alpha-plugin/alpha-plugin.php',
					'server_url' => $server,
				)
			)
		);
		$this->seed_valid_license(
			$this->plugin_config(
				array(
					'slug'       => 'beta-plugin',
					'basename'   => 'beta-plugin/beta-plugin.php',
					'server_url' => $server,
				)
			)
		);

		$theme = new Updater(
			$this->theme_config(
				array(
					'server_url' => $server,
				)
			),
			$theme_http,
			$shared,
			static function () use ( $env ) {
				return $env;
			}
		);
		$alpha = new Updater(
			$this->plugin_config(
				array(
					'slug'       => 'alpha-plugin',
					'basename'   => 'alpha-plugin/alpha-plugin.php',
					'server_url' => $server,
				)
			),
			$alpha_http,
			$shared,
			static function () use ( $env ) {
				return $env;
			}
		);
		$beta  = new Updater(
			$this->plugin_config(
				array(
					'slug'       => 'beta-plugin',
					'basename'   => 'beta-plugin/beta-plugin.php',
					'server_url' => $server,
				)
			),
			$beta_http,
			$shared,
			static function () use ( $env ) {
				return $env;
			}
		);

		$theme_row = $theme->filter_theme_updates( new \stdClass() );
		$alpha_row = $alpha->filter_plugin_updates( new \stdClass() );
		$beta_row  = $beta->filter_plugin_updates( new \stdClass() );
		$theme->filter_theme_updates( new \stdClass() );
		$alpha->filter_plugin_updates( new \stdClass() );
		$beta->filter_plugin_updates( new \stdClass() );

		$this->assertCount( 1, $theme_http->requests );
		$this->assertCount( 1, $alpha_http->requests );
		$this->assertCount( 1, $beta_http->requests );
		$this->assertSame( 'infinitum', $theme_row->response['infinitum']['theme'] );
		$this->assertSame( 'alpha-plugin', $alpha_row->response['alpha-plugin/alpha-plugin.php']->slug );
		$this->assertSame( 'beta-plugin', $beta_row->response['beta-plugin/beta-plugin.php']->slug );

		$theme_update = $theme->filter_theme_hostname( false, array(), 'infinitum', array() );
		$this->assertSame( 'infinitum', $theme_update['theme'] );
		$this->assertFalse( $alpha->filter_theme_hostname( false, array(), 'infinitum', array() ) );
		$this->assertFalse( $beta->filter_plugin_hostname( false, array(), 'alpha-plugin/alpha-plugin.php', array() ) );

		$alpha_update = $alpha->filter_plugin_hostname( false, array(), 'alpha-plugin/alpha-plugin.php', array() );
		$kept         = $beta->filter_plugin_hostname( $alpha_update, array(), 'alpha-plugin/alpha-plugin.php', array() );
		$this->assertSame( 'alpha-plugin', $alpha_update->slug );
		$this->assertSame( $alpha_update, $kept );

		$theme_body  = array(
			'themes' => wp_json_encode(
				array(
					'active' => 'infinitum',
					'themes' => array(
						'infinitum'        => array( 'Version' => '1.0.0' ),
						'twentytwentyfive' => array( 'Version' => '1.0.0' ),
					),
				)
			),
		);
		$plugin_body = array(
			'plugins' => wp_json_encode(
				array(
					'plugins' => array(
						'alpha-plugin/alpha-plugin.php' => array( 'Version' => '1.0.0' ),
						'beta-plugin/beta-plugin.php'   => array( 'Version' => '1.0.0' ),
						'akismet/akismet.php'           => array( 'Version' => '5.0' ),
					),
					'active'  => array(
						'alpha-plugin/alpha-plugin.php',
						'beta-plugin/beta-plugin.php',
						'akismet/akismet.php',
					),
				)
			),
		);

		$themes = array( 'body' => $theme_body );
		foreach ( array( $theme, $alpha, $beta ) as $product ) {
			$themes = $product->filter_wordpress_org_request( $themes, 'https://api.wordpress.org/themes/update-check/1.1/' );
		}
		$theme_payload = json_decode( $themes['body']['themes'], true );
		$this->assertSame( '', $theme_payload['active'] );
		$this->assertArrayNotHasKey( 'infinitum', $theme_payload['themes'] );
		$this->assertArrayHasKey( 'twentytwentyfive', $theme_payload['themes'] );

		$plugins = array( 'body' => $plugin_body );
		foreach ( array( $theme, $alpha, $beta ) as $product ) {
			$plugins = $product->filter_wordpress_org_request( $plugins, 'https://api.wordpress.org/plugins/update-check/1.1/' );
		}
		$plugin_payload = json_decode( $plugins['body']['plugins'], true );
		$this->assertArrayNotHasKey( 'alpha-plugin/alpha-plugin.php', $plugin_payload['plugins'] );
		$this->assertArrayNotHasKey( 'beta-plugin/beta-plugin.php', $plugin_payload['plugins'] );
		$this->assertArrayHasKey( 'akismet/akismet.php', $plugin_payload['plugins'] );
		$this->assertSame( array( 'akismet/akismet.php' ), $plugin_payload['active'] );

		$theme->register();
		$alpha->register();
		$beta->register();
		$hooks = array_column( $GLOBALS['infinitum_test_hooks'], 1 );
		$this->assertSame( 1, count( array_keys( $hooks, 'update_themes_store.example.com', true ) ) );
		$this->assertSame( 2, count( array_keys( $hooks, 'update_plugins_store.example.com', true ) ) );
		$this->assertSame( 3, count( array_keys( $hooks, 'http_request_args', true ) ) );
	}
}
