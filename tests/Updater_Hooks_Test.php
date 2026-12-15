<?php
/**
 * WordPress update hook behavior.
 *
 * @package Infinitum
 */

namespace ProductManager\ClientUpdater\Tests;

/**
 * Covers theme updates, plugin details, and package verification.
 */
class Updater_Hooks_Test extends Updater_Test_Case {
	/**
	 * A newer theme build is added without disturbing other themes.
	 *
	 * @return void
	 */
	public function test_theme_update_is_injected() {
		list( $updater ) = $this->updater(
			$this->theme_config(),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);

		$transient           = new \stdClass();
		$transient->response = array(
			'other-theme' => array( 'new_version' => '9.0.0' ),
		);

		$result = $updater->filter_theme_updates( $transient );

		$this->assertSame( '9.0.0', $result->response['other-theme']['new_version'] );
		$this->assertSame( '1.2.0', $result->response['infinitum']['new_version'] );
		$this->assertSame( 'infinitum', $result->response['infinitum']['theme'] );
		$this->assertStringContainsString( 'token=download-token', $result->response['infinitum']['package'] );
		$this->assertArrayNotHasKey( 'infinitum', $result->no_update );
	}

	/**
	 * The current version is recorded as no update.
	 *
	 * @return void
	 */
	public function test_current_theme_version_is_not_an_update() {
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

		$result = $updater->filter_theme_updates( new \stdClass() );

		$this->assertArrayNotHasKey( 'infinitum', $result->response );
		$this->assertSame( '1.2.0', $result->no_update['infinitum']['new_version'] );
	}

	/**
	 * A dead server leaves the transient alone.
	 *
	 * @return void
	 */
	public function test_theme_check_failure_does_not_change_the_transient() {
		list( $updater )     = $this->updater( $this->theme_config(), null );
		$transient           = new \stdClass();
		$transient->response = array( 'other-theme' => array( 'new_version' => '9.0.0' ) );

		$result = $updater->filter_theme_updates( $transient );

		$this->assertSame( $transient, $result );
		$this->assertArrayNotHasKey( 'infinitum', $result->response );
	}

	/**
	 * Unexpected client exceptions do not escape the transient filter.
	 *
	 * @return void
	 */
	public function test_http_exception_does_not_break_the_transient() {
		list( $updater, $http ) = $this->updater( $this->theme_config(), null );
		$http->throw            = true;
		$transient              = new \stdClass();

		$this->assertSame( $transient, $updater->filter_theme_updates( $transient ) );
	}

	/**
	 * No server URL skips update checks and still hides the product from WordPress.org.
	 *
	 * The license screen stays available so a key can be entered once a server
	 * URL is configured. Update transients are not hooked.
	 *
	 * @return void
	 */
	public function test_register_is_a_noop_without_a_server() {
		list( $updater ) = $this->updater(
			$this->theme_config(
				array(
					'server_url' => '',
				)
			),
			null
		);

		$updater->register();

		$this->assertFalse( $updater->enabled() );
		$hooks = array_column( $GLOBALS['infinitum_test_hooks'], 1 );
		$this->assertContains( 'http_request_args', $hooks );
		$this->assertContains( 'admin_menu', $hooks );
		$this->assertContains( 'infinitum_updater_license_form', $hooks );
		$this->assertNotContains( 'pre_set_site_transient_update_themes', $hooks );
		$this->assertNotContains( 'update_themes_', $hooks );
	}

	/**
	 * A configured theme updater hooks the theme transient and the upgrader.
	 *
	 * @return void
	 */
	public function test_register_hooks_theme_updates() {
		list( $updater ) = $this->updater( $this->theme_config(), null );

		$updater->register();
		$updater->register();

		$hooks = array_column( $GLOBALS['infinitum_test_hooks'], 1 );
		$this->assertContains( 'pre_set_site_transient_update_themes', $hooks );
		$this->assertContains( 'update_themes_store.example.com', $hooks );
		$this->assertContains( 'http_request_args', $hooks );
		$this->assertContains( 'upgrader_pre_download', $hooks );
		$this->assertContains( 'upgrader_process_complete', $hooks );
		$this->assertContains( 'load-update-core.php', $hooks );
		$this->assertSame( 1, count( array_keys( $hooks, 'pre_set_site_transient_update_themes', true ) ) );
	}

	/**
	 * Plugin updates and the details modal use the same response.
	 *
	 * @return void
	 */
	public function test_plugin_update_and_details_modal() {
		list( $updater ) = $this->updater(
			$this->plugin_config(),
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

		$transient  = $updater->filter_plugin_updates( new \stdClass() );
		$args       = new \stdClass();
		$args->slug = 'my-plugin';
		$info       = $updater->filter_plugins_api( false, 'plugin_information', $args );

		$this->assertSame( '1.2.0', $transient->response['my-plugin/my-plugin.php']->new_version );
		$this->assertSame( 'my-plugin/my-plugin.php', $transient->response['my-plugin/my-plugin.php']->plugin );
		$this->assertSame( 'My Plugin', $info->name );
		$this->assertSame( 'my-plugin', $info->slug );
		$this->assertArrayHasKey( 'changelog', $info->sections );
		$this->assertFalse( $updater->filter_plugins_api( false, 'plugin_information', (object) array( 'slug' => 'other' ) ) );
	}

	/**
	 * The details modal reports a temporary error instead of throwing.
	 *
	 * @return void
	 */
	public function test_plugin_details_failure_is_a_wp_error() {
		list( $updater ) = $this->updater( $this->plugin_config(), null );
		$info            = $updater->filter_plugins_api( false, 'plugin_information', (object) array( 'slug' => 'my-plugin' ) );

		$this->assertInstanceOf( \WP_Error::class, $info );
		$this->assertSame( 'product_manager_updater_unavailable', $info->get_error_code() );
	}

	/**
	 * A matching digest is required before the upgrader keeps the package.
	 *
	 * @return void
	 */
	public function test_pre_download_verifies_sha256() {
		$contents = 'infinitum-package';
		$file     = tempnam( sys_get_temp_dir(), 'infupd' );
		file_put_contents( $file, $contents );
		$GLOBALS['infinitum_test_download_result'] = $file;

		list( $updater ) = $this->updater(
			$this->theme_config(),
			array(
				'code' => 200,
				'body' => $this->response_json(
					array(
						'package_sha256' => hash( 'sha256', $contents ),
					)
				),
			)
		);

		$updater->filter_theme_updates( new \stdClass() );
		$package = 'https://store.example.com/wp-json/product-manager/v1/updates/download?slug=infinitum&token=download-token';
		$result  = $updater->filter_pre_download(
			false,
			$package,
			null,
			array(
				'theme' => 'infinitum',
			)
		);

		$this->assertSame( $file, $result );
		$this->assertSame( $package, $GLOBALS['infinitum_test_downloads'][0]['url'] );
		$this->assertSame( 60, $GLOBALS['infinitum_test_downloads'][0]['timeout'] );

		$tampered = tempnam( sys_get_temp_dir(), 'infbad' );
		file_put_contents( $tampered, 'tampered' );
		$GLOBALS['infinitum_test_download_result'] = $tampered;

		$error = $updater->filter_pre_download(
			false,
			$package,
			null,
			array(
				'theme' => 'infinitum',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $error );
		$this->assertSame( 'product_manager_updater_checksum_mismatch', $error->get_error_code() );
		$this->assertContains( $tampered, $GLOBALS['infinitum_test_deleted_files'] );
		$this->assertFileDoesNotExist( $tampered );

		if ( file_exists( $file ) ) {
			unlink( $file );
		}
	}

	/**
	 * A substituted package URL is ignored in favor of a fresh server URL.
	 *
	 * @return void
	 */
	public function test_pre_download_ignores_a_substituted_package_url() {
		$file = tempnam( sys_get_temp_dir(), 'infupd' );
		file_put_contents( $file, 'infinitum-package' );
		$GLOBALS['infinitum_test_download_result'] = $file;

		list( $updater ) = $this->updater(
			$this->theme_config(),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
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

		$this->assertSame( $file, $result );
		$this->assertSame(
			'https://store.example.com/wp-json/product-manager/v1/updates/download?slug=infinitum&token=download-token',
			$GLOBALS['infinitum_test_downloads'][0]['url']
		);
		$this->assertStringNotContainsString( 'evil.example', $GLOBALS['infinitum_test_downloads'][0]['url'] );

		unlink( $file );
	}

	/**
	 * Another plugin's package is left alone.
	 *
	 * @return void
	 */
	public function test_pre_download_ignores_other_packages() {
		list( $updater ) = $this->updater( $this->theme_config(), null );

		$result = $updater->filter_pre_download(
			false,
			'https://downloads.wordpress.org/theme/other.zip',
			null,
			array(
				'theme' => 'other-theme',
			)
		);

		$this->assertFalse( $result );
		$this->assertSame( array(), $GLOBALS['infinitum_test_downloads'] );
	}

	/**
	 * An insecure package URL for this theme is refused.
	 *
	 * @return void
	 */
	public function test_pre_download_rejects_http_packages() {
		list( $updater ) = $this->updater( $this->theme_config(), null );

		$result = $updater->filter_pre_download(
			false,
			'http://store.example.com/infinitum.zip',
			null,
			array(
				'theme' => 'infinitum',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'product_manager_updater_insecure_download', $result->get_error_code() );
		$this->assertSame( array(), $GLOBALS['infinitum_test_downloads'] );
	}

	/**
	 * Finishing an update drops the cached check.
	 *
	 * @return void
	 */
	public function test_completed_update_clears_the_cache() {
		list( $updater, $http ) = $this->updater(
			$this->theme_config(),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);

		$updater->filter_theme_updates( new \stdClass() );
		$updater->on_upgrader_complete(
			null,
			array(
				'action' => 'update',
				'type'   => 'theme',
				'themes' => array( 'infinitum' ),
			)
		);
		$updater->filter_theme_updates( new \stdClass() );

		$this->assertCount( 2, $http->requests );
	}

	/**
	 * Plain HTTP can be opted in for local development.
	 *
	 * @return void
	 */
	public function test_insecure_opt_in_filter_enables_http() {
		$GLOBALS['infinitum_test_filters']['infinitum_updater_allow_insecure_urls'] = true;

		list( $updater, $http ) = $this->updater(
			$this->theme_config(
				array(
					'server_url'  => 'http://localhost:8080/wp-json/product-manager/v1',
					'hook_prefix' => 'infinitum_updater',
				)
			),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);

		$this->assertTrue( $updater->enabled() );
		$updater->filter_theme_updates( new \stdClass() );

		$this->assertSame( 'http://localhost:8080/wp-json/product-manager/v1/updates/check', $http->requests[0]['url'] );
	}
}
