<?php
/**
 * WordPress core update integration.
 *
 * @package Infinitum
 */

namespace ProductManager\ClientUpdater\Tests;

/**
 * Covers native hostname filters, WordPress.org request stripping, and fresh downloads.
 */
class WordPress_Core_Integration_Test extends Updater_Test_Case {
	/**
	 * The hostname filter and the transient filter share one HTTP request.
	 *
	 * @return void
	 */
	public function test_theme_hostname_and_transient_filters_check_once() {
		list( $updater, $http ) = $this->updater(
			$this->theme_config(),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);

		$from_hostname = $updater->filter_theme_hostname( false, array(), 'infinitum', array( 'en_US' ) );
		$transient     = $updater->filter_theme_updates( new \stdClass() );

		$this->assertCount( 1, $http->requests );
		$this->assertSame( '1.2.0', $from_hostname['version'] );
		$this->assertSame( '1.2.0', $from_hostname['new_version'] );
		$this->assertSame( 'infinitum', $from_hostname['theme'] );
		$this->assertSame( $from_hostname['package'], $transient->response['infinitum']['package'] );
		$this->assertFalse( $updater->filter_theme_hostname( false, array(), 'other-theme', array() ) );
	}

	/**
	 * Plugin hostname data includes the fields core copies into both transient buckets.
	 *
	 * @return void
	 */
	public function test_plugin_hostname_and_no_update_fields() {
		list( $updater, $http ) = $this->updater(
			$this->plugin_config(
				array(
					'version' => '1.2.0',
				)
			),
			array(
				'code' => 200,
				'body' => $this->response_json(
					array(
						'slug' => 'my-plugin',
						'type' => 'plugin',
						'name' => 'My Plugin',
					)
				),
			)
		);

		$from_hostname = $updater->filter_plugin_hostname( false, array(), 'my-plugin/my-plugin.php', array() );
		$transient     = $updater->filter_plugin_updates( new \stdClass() );
		$item          = $transient->no_update['my-plugin/my-plugin.php'];

		$this->assertCount( 1, $http->requests );
		$this->assertSame( '1.2.0', $from_hostname->version );
		$this->assertSame( 'my-plugin/my-plugin.php', $from_hostname->plugin );
		$this->assertSame( '1.2.0', $item->new_version );
		$this->assertIsArray( $item->icons );
		$this->assertIsArray( $item->banners );
		$this->assertIsArray( $item->banners_rtl );
		$this->assertInstanceOf( \stdClass::class, $item->compatibility );
		$this->assertObjectHasProperty( 'requires', $item );
		$this->assertObjectHasProperty( 'requires_php', $item );
		$this->assertObjectHasProperty( 'tested', $item );
		$this->assertObjectHasProperty( 'package', $item );
		$this->assertArrayNotHasKey( 'my-plugin/my-plugin.php', $transient->response );

		$updater->register();
		$hooks = array_column( $GLOBALS['infinitum_test_hooks'], 1 );
		$this->assertContains( 'update_plugins_store.example.com', $hooks );
	}

	/**
	 * Theme response and no-update rows both carry the fields core's upgrader reads.
	 *
	 * @return void
	 */
	public function test_theme_transient_rows_include_core_fields() {
		list( $updater ) = $this->updater(
			$this->theme_config(
				array(
					'version' => '1.2.0',
				)
			),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);

		$transient = $updater->filter_theme_updates( new \stdClass() );
		$item      = $transient->no_update['infinitum'];

		foreach ( array( 'theme', 'new_version', 'version', 'url', 'package', 'requires', 'requires_php', 'tested' ) as $field ) {
			$this->assertArrayHasKey( $field, $item );
		}

		$this->assertSame( 'infinitum', $item['theme'] );
		$this->assertSame( '1.2.0', $item['new_version'] );
		$this->assertNotEmpty( $item['package'] );
	}

	/**
	 * Commercial products are removed from api.wordpress.org update checks only.
	 *
	 * @return void
	 */
	public function test_wordpress_org_requests_omit_the_theme() {
		list( $updater ) = $this->updater( $this->theme_config(), null );
		$body            = array(
			'themes'       => wp_json_encode(
				array(
					'active' => 'infinitum',
					'themes' => array(
						'infinitum'        => array(
							'Name'    => 'Infinitum',
							'Version' => '0.0.0-infinitum',
						),
						'twentytwentyfive' => array(
							'Name'    => 'Twenty Twenty-Five',
							'Version' => '1.0.0',
						),
					),
				)
			),
			'translations' => wp_json_encode(
				array(
					'infinitum'        => array( 'en_US' => array( 'Language' => 'en_US' ) ),
					'twentytwentyfive' => array( 'en_US' => array( 'Language' => 'en_US' ) ),
				)
			),
			'locale'       => wp_json_encode( array( 'en_US' ) ),
		);

		$stripped = $updater->filter_wordpress_org_request(
			array( 'body' => $body ),
			'https://api.wordpress.org/themes/update-check/1.1/'
		);
		$themes   = json_decode( $stripped['body']['themes'], true );
		$langs    = json_decode( $stripped['body']['translations'], true );

		$this->assertSame( '', $themes['active'] );
		$this->assertArrayNotHasKey( 'infinitum', $themes['themes'] );
		$this->assertArrayHasKey( 'twentytwentyfive', $themes['themes'] );
		$this->assertArrayNotHasKey( 'infinitum', $langs );
		$this->assertArrayHasKey( 'twentytwentyfive', $langs );
		$this->assertSame( $body['locale'], $stripped['body']['locale'] );

		$plugin_check = $updater->filter_wordpress_org_request(
			array( 'body' => $body ),
			'https://api.wordpress.org/plugins/update-check/1.1/'
		);
		$this->assertSame( $body, $plugin_check['body'] );

		$core_check = $updater->filter_wordpress_org_request(
			array( 'body' => $body ),
			'http://api.wordpress.org/core/version-check/1.7/'
		);
		$this->assertSame( $body, $core_check['body'] );

		$store = $updater->filter_wordpress_org_request(
			array( 'body' => $body ),
			'https://store.example.com/wp-json/product-manager/v1/updates/check'
		);
		$this->assertSame( $body, $store['body'] );
	}

	/**
	 * Plugin update checks drop the plugin file from the plugins list and active list.
	 *
	 * @return void
	 */
	public function test_wordpress_org_requests_omit_the_plugin() {
		list( $updater ) = $this->updater( $this->plugin_config(), null );
		$body            = array(
			'plugins' => wp_json_encode(
				array(
					'plugins' => array(
						'my-plugin/my-plugin.php' => array(
							'Name'    => 'My Plugin',
							'Version' => '1.0.0',
						),
						'akismet/akismet.php'     => array(
							'Name'    => 'Akismet',
							'Version' => '5.0',
						),
					),
					'active'  => array( 'my-plugin/my-plugin.php', 'akismet/akismet.php' ),
				)
			),
		);

		$stripped = $updater->filter_wordpress_org_request(
			array( 'body' => $body ),
			'https://api.wordpress.org/plugins/update-check/1.1/'
		);
		$plugins  = json_decode( $stripped['body']['plugins'], true );

		$this->assertArrayNotHasKey( 'my-plugin/my-plugin.php', $plugins['plugins'] );
		$this->assertArrayHasKey( 'akismet/akismet.php', $plugins['plugins'] );
		$this->assertSame( array( 'akismet/akismet.php' ), $plugins['active'] );
	}

	/**
	 * A download uses a newly signed URL instead of the cached token.
	 *
	 * @return void
	 */
	public function test_pre_download_refreshes_a_short_lived_token() {
		$old_url  = 'https://store.example.com/wp-json/product-manager/v1/updates/download?slug=infinitum&token=expired';
		$new_url  = 'https://store.example.com/wp-json/product-manager/v1/updates/download?slug=infinitum&token=fresh';
		$file     = tempnam( sys_get_temp_dir(), 'inffresh' );
		$contents = 'fresh-package';
		file_put_contents( $file, $contents );
		$GLOBALS['infinitum_test_download_result'] = $file;

		list( $updater, $http ) = $this->updater( $this->theme_config(), null );
		$http->responses        = array(
			array(
				'code' => 200,
				'body' => $this->response_json(
					array(
						'download_url'   => $old_url,
						'package_sha256' => hash( 'sha256', 'old-package' ),
					)
				),
			),
			array(
				'code' => 200,
				'body' => $this->response_json(
					array(
						'download_url'   => $new_url,
						'package_sha256' => hash( 'sha256', $contents ),
					)
				),
			),
		);

		$updater->filter_theme_updates( new \stdClass() );
		$result = $updater->filter_pre_download(
			false,
			$old_url,
			null,
			array(
				'theme' => 'infinitum',
			)
		);

		$this->assertSame( $file, $result );
		$this->assertCount( 2, $http->requests );
		$this->assertSame( $new_url, $GLOBALS['infinitum_test_downloads'][0]['url'] );
		$this->assertNotSame( $old_url, $GLOBALS['infinitum_test_downloads'][0]['url'] );

		unlink( $file );
	}

	/**
	 * A failed refresh does not fall back to a package URL the server did not issue.
	 *
	 * @return void
	 */
	public function test_failed_refresh_does_not_download_a_substituted_url() {
		list( $updater, $http ) = $this->updater( $this->theme_config(), null );
		$http->responses        = array(
			array(
				'code' => 200,
				'body' => $this->response_json(),
			),
			null,
		);

		$updater->filter_theme_updates( new \stdClass() );
		$result = $updater->filter_pre_download(
			false,
			'https://evil.example/infinitum.zip',
			null,
			array(
				'theme' => 'infinitum',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'product_manager_updater_download_unavailable', $result->get_error_code() );
		$this->assertSame( array(), $GLOBALS['infinitum_test_downloads'] );
	}
}
