<?php
/**
 * Infinitum updater-config.php, Update URI, and functions.php wiring.
 *
 * @package Infinitum
 */

use PHPUnit\Framework\TestCase;

/**
 * Covers Infinitum's product config and theme boot, with and without the synced updater.
 */
class Theme_Integration_Test extends TestCase {
	/**
	 * Temporary directories created by a test.
	 *
	 * @var string[]
	 */
	private $temps = array();

	/**
	 * Reset WordPress stand-ins before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['infinitum_test_filters']        = array();
		$GLOBALS['infinitum_test_hooks']          = array();
		$GLOBALS['infinitum_test_hook_callbacks'] = array();
		$GLOBALS['infinitum_test_did_action']     = array();
		unset( $GLOBALS['product_manager_client_updater_v1'], $GLOBALS['infinitum'] );
	}

	/**
	 * Remove temporary boot trees.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ( $this->temps as $dir ) {
			$this->remove_directory( $dir );
		}

		$this->temps = array();

		parent::tearDown();
	}

	/**
	 * Load Infinitum's updater config.
	 *
	 * @return array<string, mixed>
	 */
	private function infinitum_config() {
		$config = require dirname( __DIR__ ) . '/inc/updater-config.php';
		$this->assertIsArray( $config );

		return $config;
	}

	/**
	 * Theme root.
	 *
	 * @return string
	 */
	private function theme_root() {
		return dirname( __DIR__ );
	}

	/**
	 * updater-config.php points at the production Product Manager server.
	 *
	 * @return void
	 */
	public function test_config_defaults_to_the_production_server() {
		$config = $this->infinitum_config();

		$this->assertSame( 'theme', $config['type'] );
		$this->assertSame( 'infinitum', $config['slug'] );
		$this->assertSame( 'https://store.johnrussell.dev/wp-json/product-manager/v1', $config['server_url'] );
		$this->assertSame( 'infinitum', $config['text_domain'] );
		$this->assertSame( 'infinitum_updater', $config['hook_prefix'] );
		$this->assertSame( 'Infinitum', $config['name'] );
		$this->assertTrue( $config['license_page'] );
		$this->assertSame( '0.0.0-infinitum', $config['version'] );
		$this->assertFileDoesNotExist( $this->theme_root() . '/inc/updater/config.php' );
		$this->assertFileExists( $this->theme_root() . '/inc/updater-config.php' );
	}

	/**
	 * An empty server filter turns update checks off.
	 *
	 * @return void
	 */
	public function test_empty_server_filter_disables_checks() {
		$GLOBALS['infinitum_test_filters']['infinitum_update_server_url'] = '';
		$config = $this->infinitum_config();

		$this->assertSame( '', $config['server_url'] );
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

		$config = $this->infinitum_config();

		$this->assertSame( 'https://store.example.com/wp-json/product-manager/v1/', $config['server_url'] );
		$this->assertSame( '0.0.0-infinitum', $config['version'] );
		$this->assertSame( 'infinitum', $config['slug'] );
		$this->assertIsCallable( $config['license_key'] );
		$this->assertSame( 'from-filter', call_user_func( $config['license_key'] ) );
	}

	/**
	 * The theme Update URI host matches the production server host.
	 *
	 * @return void
	 */
	public function test_style_css_update_uri_matches_the_store_host() {
		$style = file_get_contents( $this->theme_root() . '/style.css' );
		$this->assertIsString( $style );
		$this->assertMatchesRegularExpression( '/^Update URI:\s*https:\/\/store\.johnrussell\.dev\/\s*$/m', $style );

		$config = $this->infinitum_config();
		$this->assertSame( 'store.johnrussell.dev', wp_parse_url( $config['server_url'], PHP_URL_HOST ) );
		$this->assertSame( 'store.johnrussell.dev', wp_parse_url( 'https://store.johnrussell.dev/', PHP_URL_HOST ) );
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

		$style = file_get_contents( $this->theme_root() . '/style.css' );
		$theme = file_get_contents( $this->theme_root() . '/inc/theme.php' );
		$asset = require $this->theme_root() . '/inc/theme/drawers/blocks/drawer/view.asset.php';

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
	 * functions.php boots the callable updater with require, behind file_exists().
	 *
	 * @return void
	 */
	public function test_functions_php_requires_the_callable_bootstrap() {
		$functions = file_get_contents( $this->theme_root() . '/functions.php' );
		$theme     = file_get_contents( $this->theme_root() . '/inc/theme.php' );

		$this->assertIsString( $functions );
		$this->assertIsString( $theme );
		$this->assertStringContainsString( "get_template_directory() . '/inc/updater/bootstrap.php'", $functions );
		$this->assertStringContainsString( 'file_exists( $infinitum_updater_bootstrap )', $functions );
		$this->assertStringContainsString( 'require $infinitum_updater_bootstrap', $functions );
		$this->assertStringNotContainsString( 'require_once $infinitum_updater_bootstrap', $functions );
		$this->assertStringContainsString( "require get_template_directory() . '/inc/updater-config.php'", $functions );
		$this->assertStringContainsString( 'is_callable( $infinitum_updater_register )', $functions );
		$this->assertStringNotContainsString( 'inc/updater/bootstrap.php', $theme );
		$this->assertStringNotContainsString( 'inc/updater/config.php', $theme );
	}

	/**
	 * Infinitum boots when the injected updater is absent.
	 *
	 * @return void
	 */
	public function test_theme_boots_when_updater_bootstrap_is_absent() {
		$root = $this->copy_theme_for_boot( false );
		$this->assertFileDoesNotExist( $root . '/inc/updater/bootstrap.php' );

		$result = $this->boot_theme( $root );

		$this->assertSame( 0, $result['code'], $result['output'] );
		$this->assertSame( 'booted-without-updater', $result['output'] );
	}

	/**
	 * Infinitum boots and registers when the synced updater is present.
	 *
	 * @return void
	 */
	public function test_theme_boots_when_updater_bootstrap_is_synced() {
		$source = $this->theme_root() . '/inc/updater';
		if ( ! is_readable( $source . '/bootstrap.php' ) ) {
			$this->markTestSkipped( 'Sync inc/updater/ with wp-sync-updater to cover the injected bootstrap.' );
		}

		$root = $this->copy_theme_for_boot( true );
		$this->assertFileExists( $root . '/inc/updater/bootstrap.php' );

		$result = $this->boot_theme( $root );

		$this->assertSame( 0, $result['code'], $result['output'] );
		$this->assertSame( 'booted-with-updater', $result['output'] );
	}

	/**
	 * Copy the theme PHP needed to include functions.php.
	 *
	 * @param bool $with_updater Whether to copy a synced inc/updater/ tree.
	 * @return string Absolute boot root.
	 */
	private function copy_theme_for_boot( $with_updater ) {
		$root = sys_get_temp_dir() . '/infinitum-boot-' . uniqid( '', true );
		mkdir( $root, 0777, true );
		$this->temps[] = $root;

		$this->copy_directory( $this->theme_root() . '/inc', $root . '/inc' );
		copy( $this->theme_root() . '/functions.php', $root . '/functions.php' );
		copy( $this->theme_root() . '/style.css', $root . '/style.css' );

		if ( ! $with_updater ) {
			$this->remove_directory( $root . '/inc/updater' );
		}

		return $root;
	}

	/**
	 * Include functions.php in a subprocess against a boot root.
	 *
	 * @param string $root Theme root for the subprocess.
	 * @return array{code:int,output:string}
	 */
	private function boot_theme( $root ) {
		$script        = sys_get_temp_dir() . '/infinitum-boot-script-' . uniqid( '', true ) . '.php';
		$this->temps[] = $script;

		$stubs       = var_export( __DIR__ . '/stubs.php', true );
		$root_export = var_export( $root, true );
		$code        = <<<PHP
<?php
define( 'ABSPATH', '/tmp/wordpress/' );
define( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING', true );
\$infinitum_boot_root = {$root_export};
require {$stubs};
require \$infinitum_boot_root . '/functions.php';
if ( ! isset( \$infinitum ) || ! is_object( \$infinitum ) ) {
	fwrite( STDERR, "theme instance missing\\n" );
	exit( 1 );
}
\$bootstrap = \$infinitum_boot_root . '/inc/updater/bootstrap.php';
if ( ! file_exists( \$bootstrap ) ) {
	if ( isset( \$GLOBALS['product_manager_client_updater_v1'] ) ) {
		fwrite( STDERR, "updater registered without bootstrap\\n" );
		exit( 1 );
	}
	echo 'booted-without-updater';
	exit( 0 );
}
if ( ! function_exists( 'product_manager_client_updater_v1_boot' ) ) {
	fwrite( STDERR, "updater loader missing\\n" );
	exit( 1 );
}
product_manager_client_updater_v1_boot();
\$state = isset( \$GLOBALS['product_manager_client_updater_v1'] ) && is_array( \$GLOBALS['product_manager_client_updater_v1'] )
	? \$GLOBALS['product_manager_client_updater_v1']
	: array();
if ( empty( \$state['products'] ) || empty( \$state['updaters'] ) ) {
	fwrite( STDERR, "synced updater did not register Infinitum\\n" );
	exit( 1 );
}
\$hooks = array_column( \$GLOBALS['infinitum_test_hooks'], 1 );
if ( ! in_array( 'update_themes_store.johnrussell.dev', \$hooks, true ) ) {
	fwrite( STDERR, "store update hook missing\\n" );
	exit( 1 );
}
echo 'booted-with-updater';
PHP;
		file_put_contents( $script, $code );

		$output = array();
		$status = 0;
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script ) . ' 2>&1', $output, $status );

		return array(
			'code'   => $status,
			'output' => implode( "\n", $output ),
		);
	}

	/**
	 * Recursively copy a directory.
	 *
	 * @param string $source Source directory.
	 * @param string $dest   Destination directory.
	 * @return void
	 */
	private function copy_directory( $source, $dest ) {
		mkdir( $dest, 0777, true );
		$items = scandir( $source );
		$this->assertIsArray( $items );

		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}

			$from = $source . '/' . $item;
			$to   = $dest . '/' . $item;
			if ( is_dir( $from ) ) {
				$this->copy_directory( $from, $to );
			} else {
				copy( $from, $to );
			}
		}
	}

	/**
	 * Delete a file or directory created by a test.
	 *
	 * @param string $path Path.
	 * @return void
	 */
	private function remove_directory( $path ) {
		if ( is_file( $path ) ) {
			unlink( $path );
			return;
		}

		if ( ! is_dir( $path ) ) {
			return;
		}

		$files = glob( $path . '/*' );
		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				$this->remove_directory( $file );
			}
		}

		rmdir( $path );
	}
}
