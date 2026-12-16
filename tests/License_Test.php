<?php
/**
 * License validation, update gating, and the license form.
 *
 * @package Infinitum
 */

namespace ProductManager\ClientUpdater\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use ProductManager\ClientUpdater\V1\Config;
use ProductManager\ClientUpdater\V1\License_Admin;
use ProductManager\ClientUpdater\V1\Update_Client;

/**
 * Covers the license contract for the Product Manager client.
 */
class License_Test extends Updater_Test_Case {
	/**
	 * License error codes the store can return.
	 *
	 * @return array<string, array{0:string,1:int,2:string}>
	 */
	public static function license_error_provider(): array {
		return array(
			'missing'                 => array( 'wppm_license_missing', 400, 'License key is invalid' ),
			'invalid'                 => array( 'wppm_license_invalid', 403, 'License key is invalid' ),
			'expired'                 => array( 'wppm_license_expired', 403, 'This license has expired' ),
			'disabled'                => array( 'wppm_license_disabled', 403, 'This license is disabled' ),
			'hostname disabled'       => array( 'wppm_license_hostname_disabled', 403, 'This site is disabled for the license' ),
			'product mismatch'        => array( 'wppm_license_product_mismatch', 403, 'This license is for a different product' ),
			'site limit'              => array( 'wppm_license_site_limit_reached', 403, 'The license site limit has been reached' ),
			'hostname not registered' => array( 'wppm_license_hostname_not_registered', 403, 'This site is not registered for the license' ),
		);
	}

	/**
	 * No valid license means the update server is not contacted.
	 *
	 * A configured key is not enough. An invalid saved license is not enough.
	 *
	 * @return void
	 */
	public function test_check_does_not_call_the_store_without_a_valid_license() {
		list( $client, $http, $cache, $store ) = $this->client(
			$this->theme_config(
				array(
					'license_key' => 'secret-license-key',
				)
			),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			),
			false
		);

		$this->assertNull( $client->check( $this->environment() ) );
		$this->assertSame( array(), $http->requests );

		$store->save_result(
			'secret-license-key',
			array(
				'valid'   => false,
				'code'    => 'wppm_license_invalid',
				'status'  => 'invalid',
				'message' => 'License key is invalid',
			),
			false
		);

		$this->assertNull( $client->check( $this->environment() ) );
		$this->assertSame( array(), $http->requests );
		$this->assertStringNotContainsString( 'secret-license-key', (string) wp_json_encode( $cache->values ) );
	}

	/**
	 * A valid saved license is sent with the site URL and nothing else new.
	 *
	 * @return void
	 */
	public function test_check_sends_saved_license_key_and_site_url() {
		list( $client, $http ) = $this->client(
			$this->theme_config(),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);

		$package = $client->check( $this->environment() );

		$this->assertIsArray( $package );
		$this->assertCount( 1, $http->requests );
		$this->assertSame( 'https://store.example.com/wp-json/product-manager/v1/updates/check', $http->requests[0]['url'] );
		$this->assertStringNotContainsString( 'test-license-key', $http->requests[0]['url'] );
		$this->assertStringNotContainsString( 'customer-site.com', $http->requests[0]['url'] );
		$this->assertSame( 'test-license-key', $http->requests[0]['payload']['license_key'] );
		$this->assertSame( 'https://customer-site.com', $http->requests[0]['payload']['site_url'] );
		$this->assertSame( '0.0.0-infinitum', $http->requests[0]['payload']['version'] );
	}

	/**
	 * Validation posts the contract body and keeps the dev placeholder version.
	 *
	 * @return void
	 */
	public function test_validate_posts_the_contract_body() {
		list( $client, $http ) = $this->client( $this->theme_config(), null, false );
		$http->response        = array(
			'code' => 200,
			'body' => (string) wp_json_encode( $this->valid_license_body( null ) ),
		);

		$result = $client->validate_license( 'secret-license-key', $this->environment() );

		$this->assertTrue( $result['valid'] );
		$this->assertSame( 'wppm_license_valid', $result['code'] );
		$this->assertSame( 'active', $result['status'] );
		$this->assertNull( $result['expires_at'] );
		$this->assertCount( 1, $http->requests );
		$request = $http->requests[0];
		$this->assertSame( 'https://store.example.com/wp-json/product-manager/v1/licenses/validate', $request['url'] );
		$this->assertStringNotContainsString( '?', $request['url'] );
		$this->assertStringNotContainsString( 'secret-license-key', $request['url'] );
		$this->assertSame( 'WordPressClientUpdater/1', $request['user_agent'] );
		$this->assertSame(
			array(
				'license_key' => 'secret-license-key',
				'slug'        => 'infinitum',
				'type'        => 'theme',
				'site_url'    => 'https://customer-site.com',
				'version'     => '0.0.0-infinitum',
			),
			$request['payload']
		);
	}

	/**
	 * Each license error from validation is stored as a failed result.
	 *
	 * @param string $code    Error code.
	 * @param int    $status  HTTP status.
	 * @param string $message Server message.
	 * @return void
	 */
	#[DataProvider( 'license_error_provider' )]
	public function test_validate_handles_each_license_error( $code, $status, $message ) {
		list( $client, $http ) = $this->client( $this->theme_config(), null, false );
		$http->response        = array(
			'code' => $status,
			'body' => $this->license_error_json( $code, $status, $message . ' secret-license-key' ),
		);

		$result = $client->validate_license( 'secret-license-key', $this->environment() );

		$this->assertTrue( $result['answered'] );
		$this->assertFalse( $result['valid'] );
		$this->assertSame( $code, $result['code'] );
		$this->assertStringNotContainsString( 'secret-license-key', $result['message'] );
		$this->assertStringContainsString( $message, $result['message'] );
		$this->assertSame( 'https://store.example.com/wp-json/product-manager/v1/licenses/validate', $http->requests[0]['url'] );
	}

	/**
	 * An update check that returns a license error records it and stops calling.
	 *
	 * @param string $code    Error code.
	 * @param int    $status  HTTP status.
	 * @param string $message Server message.
	 * @return void
	 */
	#[DataProvider( 'license_error_provider' )]
	public function test_update_check_handles_each_license_error( $code, $status, $message ) {
		list( $client, $http, $cache, $store ) = $this->client(
			$this->theme_config(
				array(
					'license_key' => 'secret-license-key',
				)
			),
			array(
				'code' => $status,
				'body' => $this->license_error_json( $code, $status, $message ),
			)
		);

		$this->assertNull( $client->check( $this->environment() ) );
		$this->assertNull( $client->check( $this->environment() ) );
		$this->assertCount( 1, $http->requests );
		$this->assertStringEndsWith( '/updates/check', $http->requests[0]['url'] );

		$record = $store->read();
		$this->assertIsArray( $record );
		$this->assertFalse( $record['valid'] );
		$this->assertSame( $code, $record['code'] );
		$this->assertTrue( $record['update_error'] );
		$this->assertSame( $message, $record['message'] );
		$this->assertStringNotContainsString( 'secret-license-key', (string) wp_json_encode( $cache->values ) );
		$this->assertStringNotContainsString( 'secret-license-key', (string) wp_json_encode( $record['message'] ) );
	}

	/**
	 * An unrelated HTTP error does not revoke a valid license.
	 *
	 * @return void
	 */
	public function test_unknown_http_error_keeps_the_license() {
		list( $client, $http, $cache, $store ) = $this->client(
			$this->theme_config(),
			array(
				'code' => 403,
				'body' => (string) wp_json_encode(
					array(
						'code'    => 'rest_forbidden',
						'message' => 'Forbidden',
					)
				),
			)
		);

		$this->assertNull( $client->check( $this->environment() ) );

		$record = $store->read();
		$this->assertTrue( $record['valid'] );
		$this->assertFalse( $record['update_error'] );
		$this->assertCount( 1, $http->requests );
		unset( $cache );
	}

	/**
	 * Plain HTTP is not used for a license key unless the opt-in is on.
	 *
	 * @return void
	 */
	public function test_license_requests_require_https_unless_opted_in() {
		$config                = $this->theme_config(
			array(
				'server_url' => 'http://localhost:8080/wp-json/product-manager/v1',
			)
		);
		list( $client, $http ) = $this->client( $config, null, false );

		$blocked = $client->validate_license( 'secret-license-key', $this->environment() );

		$this->assertSame( 'insecure_url', $blocked['code'] );
		$this->assertFalse( $blocked['answered'] );
		$this->assertSame( array(), $http->requests );

		$http->response = array(
			'code' => 200,
			'body' => (string) wp_json_encode( array( 'deactivated' => true ) ),
		);
		$deactivated    = $client->deactivate_license( 'secret-license-key', $this->environment() );
		$this->assertSame( 'insecure_url', $deactivated['code'] );
		$this->assertSame( array(), $http->requests );

		$http->response = array(
			'code' => 200,
			'body' => (string) wp_json_encode( $this->valid_license_body( '2027-06-01T00:00:00Z' ) ),
		);
		$allowed        = $client->validate_license(
			'secret-license-key',
			$this->environment(
				array(
					'allow_insecure' => true,
				)
			)
		);

		$this->assertTrue( $allowed['valid'] );
		$this->assertSame( '2027-06-01T00:00:00Z', $allowed['expires_at'] );
		$this->assertSame( 'http://localhost:8080/wp-json/product-manager/v1/licenses/validate', $http->requests[0]['url'] );
		$this->assertStringNotContainsString( 'secret-license-key', $http->requests[0]['url'] );
	}

	/**
	 * A fresh license is not revalidated before the twelve hour mark.
	 *
	 * @return void
	 */
	public function test_revalidation_waits_at_least_twelve_hours() {
		list( $client, $http, $cache, $store ) = $this->client(
			$this->theme_config(),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);
		$store->save_result(
			'test-license-key',
			array(
				'valid'      => true,
				'code'       => 'wppm_license_valid',
				'status'     => 'active',
				'expires_at' => null,
				'checked_at' => time() - 3600,
			),
			false
		);

		$this->assertIsArray( $client->check( $this->environment() ) );
		$this->assertCount( 1, $http->requests );
		$this->assertStringEndsWith( '/updates/check', $http->requests[0]['url'] );
		$this->assertSame( Update_Client::LICENSE_RECHECK_TTL, 43200 );
		unset( $cache );
	}

	/**
	 * A stale license is validated again, then the update check runs.
	 *
	 * @return void
	 */
	public function test_stale_license_is_revalidated_with_the_update_check() {
		list( $client, $http, $cache, $store ) = $this->client( $this->theme_config(), null );
		$store->save_result(
			'test-license-key',
			array(
				'valid'      => true,
				'code'       => 'wppm_license_valid',
				'status'     => 'active',
				'expires_at' => null,
				'checked_at' => time() - 50000,
			),
			false
		);
		$http->responses = array(
			array(
				'code' => 200,
				'body' => (string) wp_json_encode( $this->valid_license_body( '2027-06-01T00:00:00Z' ) ),
			),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			),
		);

		$package = $client->check( $this->environment() );

		$this->assertIsArray( $package );
		$this->assertCount( 2, $http->requests );
		$this->assertStringEndsWith( '/licenses/validate', $http->requests[0]['url'] );
		$this->assertStringEndsWith( '/updates/check', $http->requests[1]['url'] );
		$this->assertSame( 'test-license-key', $http->requests[0]['payload']['license_key'] );
		$this->assertSame( 'https://customer-site.com', $http->requests[0]['payload']['site_url'] );
		$this->assertSame( '0.0.0-infinitum', $http->requests[0]['payload']['version'] );
		$this->assertSame( 'test-license-key', $http->requests[1]['payload']['license_key'] );
		$this->assertSame( 'https://customer-site.com', $http->requests[1]['payload']['site_url'] );
		$this->assertSame( '2027-06-01T00:00:00Z', $store->read()['expires_at'] );
		unset( $cache );
	}

	/**
	 * A failed revalidation does not continue on to the update check.
	 *
	 * @return void
	 */
	public function test_failed_revalidation_skips_the_update_check() {
		list( $client, $http, $cache, $store ) = $this->client( $this->theme_config(), null );
		$store->save_result(
			'test-license-key',
			array(
				'valid'      => true,
				'code'       => 'wppm_license_valid',
				'status'     => 'active',
				'checked_at' => time() - 50000,
			),
			false
		);
		$http->response = array(
			'code' => 403,
			'body' => $this->license_error_json( 'wppm_license_expired', 403, 'This license has expired' ),
		);

		$this->assertNull( $client->check( $this->environment() ) );
		$this->assertNull( $client->check( $this->environment() ) );
		$this->assertCount( 1, $http->requests );
		$this->assertStringEndsWith( '/licenses/validate', $http->requests[0]['url'] );
		$this->assertSame( 'wppm_license_expired', $store->read()['code'] );
		$this->assertTrue( $store->read()['update_error'] );
		unset( $cache );
	}

	/**
	 * Saving shows the server success, masks the key, and does not autoload it.
	 *
	 * @return void
	 */
	public function test_save_shows_success_and_masks_the_key() {
		$key                          = 'infinitum-license-W9QZ';
		list( $admin, $http, $store ) = $this->screen(
			$this->theme_config(
				array(
					'name' => 'Infinitum',
				)
			),
			array(
				'code' => 200,
				'body' => (string) wp_json_encode( $this->valid_license_body( '2027-06-01T00:00:00Z' ) ),
			)
		);

		$this->post_license_form( 'save', $key );
		$admin->handle_post();
		$html = $this->capture( array( $admin, 'render_form' ) );

		$this->assertStringContainsString( 'Saved. Updates are enabled.', $html );
		$this->assertStringContainsString( 'Expires June 1, 2027.', $html );
		$this->assertStringContainsString( '********W9QZ', $html );
		$this->assertStringContainsString( 'aria-live="polite"', $html );
		$this->assertStringContainsString( '>Change<', $html );
		$this->assertStringContainsString( '>Remove<', $html );
		$this->assertStringNotContainsString( $key, $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( $key, (string) wp_json_encode( $GLOBALS['infinitum_test_redirects'] ) );

		$record = $store->read();
		$this->assertTrue( $record['valid'] );
		$this->assertSame( 'wppm_license_valid', $record['code'] );
		$this->assertSame( 'active', $record['status'] );
		$this->assertSame( '2027-06-01T00:00:00Z', $record['expires_at'] );
		$this->assertGreaterThan( 0, $record['checked_at'] );
		$this->assertSame( $key, $record['key'] );
		$this->assertFalse( $GLOBALS['infinitum_test_options'][ $store->option_name() ]['autoload'] );
		$this->assertSame( $key, $http->requests[0]['payload']['license_key'] );
		$this->assertSame( 'https://customer-site.com', $http->requests[0]['payload']['site_url'] );
		$this->assertStringNotContainsString( $key, $http->requests[0]['url'] );
	}

	/**
	 * A license error from the server is escaped and shown on the form.
	 *
	 * @return void
	 */
	public function test_save_shows_the_server_error() {
		$key                          = 'infinitum-license-W9QZ';
		list( $admin, $http, $store ) = $this->screen(
			$this->theme_config(),
			array(
				'code' => 403,
				'body' => $this->license_error_json( 'wppm_license_site_limit_reached', 403, 'The license site limit has been reached <script>alert(1)</script>' ),
			)
		);

		$this->post_license_form( 'save', $key );
		$admin->handle_post();
		$html = $this->capture( array( $admin, 'render_form' ) );

		$this->assertStringContainsString( 'The license site limit has been reached', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( $key, $html );
		$this->assertStringContainsString( '********W9QZ', $html );
		$this->assertFalse( $store->read()['valid'] );
		$this->assertSame( 'wppm_license_site_limit_reached', $store->read()['code'] );
		$this->assertStringNotContainsString( $key, $http->requests[0]['url'] );
	}

	/**
	 * A timeout leaves the previous license alone and the page still renders.
	 *
	 * @return void
	 */
	public function test_validation_timeout_does_not_break_the_page() {
		list( $admin, $http, $store ) = $this->screen( $this->theme_config(), null, true );
		$before                       = $store->read();

		$this->post_license_form( 'save', 'infinitum-license-W9QZ' );
		$admin->handle_post();
		$html = $this->capture( array( $admin, 'render_form' ) );

		$this->assertStringContainsString( 'The license server could not be reached. Please try again.', $html );
		$this->assertStringContainsString( 'aria-live="polite"', $html );
		$this->assertSame( $before['key'], $store->read()['key'] );
		$this->assertTrue( $store->read()['valid'] );
		$this->assertCount( 1, $http->requests );
	}

	/**
	 * Remove asks the server to free the site, then deletes the local record.
	 *
	 * The local record is deleted even when the server responds with an error.
	 *
	 * @return void
	 */
	public function test_remove_deactivates_and_clears_even_if_the_call_fails() {
		list( $admin, $http, $store ) = $this->screen(
			$this->theme_config(),
			array(
				'code' => 500,
				'body' => '{"code":"internal_error","message":"down"}',
			),
			true
		);

		$this->post_license_form( 'remove' );
		$admin->handle_post();
		$html = $this->capture( array( $admin, 'render_form' ) );

		$this->assertNull( $store->read() );
		$this->assertStringContainsString( 'License removed from this site.', $html );
		$this->assertStringContainsString( 'name="pmcu_license_key"', $html );
		$this->assertCount( 1, $http->requests );
		$this->assertStringEndsWith( '/licenses/deactivate', $http->requests[0]['url'] );
		$this->assertSame(
			array(
				'license_key' => 'test-license-key',
				'slug'        => 'infinitum',
				'type'        => 'theme',
				'site_url'    => 'https://customer-site.com',
			),
			$http->requests[0]['payload']
		);
		$this->assertStringNotContainsString( 'test-license-key', $http->requests[0]['url'] );
		$this->assertStringNotContainsString( 'test-license-key', $html );
	}

	/**
	 * A confirmed deactivation uses the server's success and clears storage.
	 *
	 * @return void
	 */
	public function test_remove_clears_after_the_server_deactivates() {
		list( $admin, $http, $store ) = $this->screen(
			$this->theme_config(),
			array(
				'code' => 200,
				'body' => (string) wp_json_encode( array( 'deactivated' => true ) ),
			),
			true
		);

		$this->post_license_form( 'remove' );
		$admin->handle_post();
		$html = $this->capture( array( $admin, 'render_form' ) );

		$this->assertNull( $store->read() );
		$this->assertStringContainsString( 'License removed.', $html );
		$this->assertStringNotContainsString( 'license slot', $html );
		$this->assertCount( 1, $http->requests );
	}

	/**
	 * Missing permission and a bad nonce never call the store.
	 *
	 * @return void
	 */
	public function test_save_requires_capability_and_nonce() {
		list( $admin, $http )                             = $this->screen( $this->theme_config(), null, false );
		$GLOBALS['infinitum_test_caps']['manage_options'] = false;
		$this->post_license_form( 'save', 'infinitum-license-W9QZ' );
		$admin->handle_post();
		$this->assertSame( array(), $http->requests );

		$GLOBALS['infinitum_test_caps']['manage_options'] = true;
		$_POST['_wpnonce']                                = 'wrong';
		$admin->handle_post();
		$html = $this->capture( array( $admin, 'render_form' ) );

		$this->assertSame( array(), $http->requests );
		$this->assertStringContainsString( 'The link you followed has expired. Please try again.', $html );
	}

	/**
	 * license_page false prints the form from the derived action and skips the menu.
	 *
	 * @return void
	 */
	public function test_hook_mode_prints_the_form_without_an_admin_page() {
		list( $updater ) = $this->updater(
			$this->theme_config(
				array(
					'license_page' => false,
					'hook_prefix'  => 'demo_updater',
					'name'         => 'Demo',
				)
			),
			null,
			array(),
			false
		);

		$updater->register();
		$hooks = array_column( $GLOBALS['infinitum_test_hooks'], 1 );
		$this->assertContains( 'demo_updater_license_form', $hooks );
		$this->assertNotContains( 'admin_menu', $hooks );
		$this->assertSame( 'demo_updater_license_form', $updater->client()->config()->license_form_hook() );

		$html = $this->capture(
			static function () {
				do_action( 'demo_updater_license_form' );
			}
		);

		$this->assertStringContainsString( '<label for="pmcu-license-key-pmcu-theme-infinitum">License key</label>', $html );
		$this->assertStringContainsString( 'aria-live="polite"', $html );
		$this->assertStringContainsString( 'method="post"', $html );
		$this->assertStringContainsString( 'admin-post.php', $html );
		$this->assertStringContainsString( '>Save<', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertSame( array(), $GLOBALS['infinitum_test_admin_pages'] );

		$plugin = Config::from_array(
			$this->plugin_config(
				array(
					'license_page' => false,
				)
			)
		);
		$this->assertSame( 'my_plugin_updater_license_form', $plugin->license_form_hook() );
	}

	/**
	 * Themes get an Appearance screen and plugins get a Settings screen.
	 *
	 * @return void
	 */
	public function test_admin_page_is_registered_for_themes_and_plugins() {
		list( $theme ) = $this->updater(
			$this->theme_config(
				array(
					'name' => 'Infinitum',
				)
			),
			null,
			array(),
			false
		);
		$theme->register();
		do_action( 'admin_menu' );

		$this->assertSame( 'themes.php', $GLOBALS['infinitum_test_admin_pages'][0]['parent'] );
		$this->assertSame( 'Infinitum Updates', $GLOBALS['infinitum_test_admin_pages'][0]['page_title'] );
		$this->assertSame( 'manage_options', $GLOBALS['infinitum_test_admin_pages'][0]['capability'] );
		$this->assertSame( 'pmcu-theme-infinitum', $GLOBALS['infinitum_test_admin_pages'][0]['menu_slug'] );

		$GLOBALS['infinitum_test_admin_pages'] = array();
		list( $plugin )                        = $this->updater(
			$this->plugin_config(
				array(
					'name' => 'My Plugin',
				)
			),
			null,
			array(),
			false
		);
		$plugin->register();
		do_action( 'admin_menu' );

		$plugin_page = null;
		foreach ( $GLOBALS['infinitum_test_admin_pages'] as $page ) {
			if ( 'options-general.php' === $page['parent'] ) {
				$plugin_page = $page;
			}
		}

		$this->assertIsArray( $plugin_page );
		$this->assertSame( 'My Plugin Updates', $plugin_page['page_title'] );
		$this->assertSame( 'manage_options', $plugin_page['capability'] );
	}

	/**
	 * An update-check license error becomes a notice that links to the Updates screen.
	 *
	 * @return void
	 */
	public function test_update_error_notice_links_to_the_updates_page() {
		list( $admin, $http, $store ) = $this->screen( $this->theme_config( array( 'name' => 'Infinitum' ) ), null, true );
		$store->save_result(
			'test-license-key',
			array(
				'valid'      => false,
				'code'       => 'wppm_license_expired',
				'status'     => 'expired',
				'message'    => 'This license has expired',
				'checked_at' => time(),
			),
			true
		);

		$html = $this->capture( array( $admin, 'render_notice' ) );

		$this->assertStringContainsString( 'This license has expired', $html );
		$this->assertStringContainsString( 'themes.php?page=pmcu-theme-infinitum', $html );
		$this->assertStringContainsString( 'Update license', $html );
		$this->assertStringContainsString( 'Dismiss', $html );
		$this->assertStringContainsString( 'is-dismissible', $html );
		$this->assertStringNotContainsString( 'test-license-key', $html );
		$this->assertSame( array(), $http->requests );

		$_GET['_wpnonce'] = wp_create_nonce( 'pmcu_dismiss_license_theme_infinitum_nonce' );
		$admin->handle_dismiss();
		$after = $this->capture( array( $admin, 'render_notice' ) );
		$this->assertSame( '', $after );
		$this->assertSame( array(), $http->requests );
	}

	/**
	 * Hook mode still explains the license error, without a link to a page that was not registered.
	 *
	 * @return void
	 */
	public function test_notice_in_hook_mode_has_no_updates_link() {
		list( $updater, $http ) = $this->updater(
			$this->theme_config(
				array(
					'license_page' => false,
					'hook_prefix'  => 'demo_updater',
				)
			),
			null,
			array(),
			true
		);
		$updater->register();
		$store = $this->seed_valid_license(
			$this->theme_config(
				array(
					'license_page' => false,
					'hook_prefix'  => 'demo_updater',
				)
			)
		);
		$store->save_result(
			'test-license-key',
			array(
				'valid'   => false,
				'code'    => 'wppm_license_disabled',
				'status'  => 'disabled',
				'message' => 'This license is disabled',
			),
			true
		);

		$html = $this->capture(
			static function () {
				do_action( 'admin_notices' );
			}
		);

		$this->assertStringContainsString( 'This license is disabled', $html );
		$this->assertStringNotContainsString( 'themes.php?page=', $html );
		$this->assertStringContainsString( 'Dismiss', $html );
		$this->assertSame( array(), $http->requests );
	}

	/**
	 * Build a license screen around the fake HTTP client.
	 *
	 * @param array<string,mixed>          $config   Configuration.
	 * @param array{code:int,body:string}|null $response Scripted response.
	 * @param bool                         $licensed Whether a valid license is already saved.
	 * @return array{0:License_Admin,1:Fake_Http_Client,2:\ProductManager\ClientUpdater\V1\License_Store}
	 */
	private function screen( array $config, $response, $licensed = false ) {
		list( $client, $http, $cache, $store ) = $this->client( $config, $response, $licensed );
		unset( $cache );

		$admin = new License_Admin( Config::from_array( $config ), $client, $store );

		return array( $admin, $http, $store );
	}

	/**
	 * Populate the license form POST.
	 *
	 * @param string $action `save` or `remove`.
	 * @param string $key    License key.
	 * @return void
	 */
	private function post_license_form( $action, $key = '' ) {
		$_POST = array(
			'_wpnonce'              => wp_create_nonce( 'pmcu_license_theme_infinitum_nonce' ),
			'pmcu_license_action'   => $action,
			'pmcu_license_redirect' => 'https://customer-site.com/wp-admin/themes.php?page=pmcu-theme-infinitum',
			'pmcu_license_key'      => $key,
		);
	}

	/**
	 * Capture echoed markup.
	 *
	 * @param callable $callback Callback.
	 * @return string
	 */
	private function capture( $callback ) {
		ob_start();
		call_user_func( $callback );

		return (string) ob_get_clean();
	}

	/**
	 * Successful validation body.
	 *
	 * @param string|null $expires Expiry timestamp, or null for a lifetime license.
	 * @return array<string,mixed>
	 */
	private function valid_license_body( $expires ) {
		return array(
			'valid'   => true,
			'code'    => 'wppm_license_valid',
			'message' => 'License is valid. Updates are enabled.',
			'license' => array(
				'status'     => 'active',
				'expires_at' => $expires,
				'product'    => 'infinitum',
				'site_limit' => 0,
				'sites_used' => 1,
			),
		);
	}

	/**
	 * WP_Error JSON for a license failure.
	 *
	 * @param string $code    Error code.
	 * @param int    $status  HTTP status.
	 * @param string $message Human message.
	 * @return string
	 */
	private function license_error_json( $code, $status, $message ) {
		return (string) wp_json_encode(
			array(
				'code'    => $code,
				'message' => $message,
				'data'    => array(
					'status' => $status,
					'valid'  => false,
				),
			)
		);
	}
}
