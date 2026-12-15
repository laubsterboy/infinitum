<?php
/**
 * WordPress theme and plugin update hooks.
 *
 * @package ProductManagerClientUpdater
 * @since   1.10.0
 */

namespace ProductManager\ClientUpdater\V1;

defined( 'ABSPATH' ) || defined( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING' ) || exit;

if ( class_exists( __NAMESPACE__ . '\\Updater', false ) ) {
	return;
}

/**
 * Connects an Update_Client to WordPress update transients.
 *
 * Themes use pre_set_site_transient_update_themes and the WordPress 5.8
 * update_themes_{hostname} filter. Plugins use the matching plugin hooks
 * and plugins_api. Package downloads refresh a short-lived download URL
 * and verify SHA-256 in upgrader_pre_download.
 *
 * @since 1.10.0
 */
class Updater {
	/**
	 * Updater settings.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Update-check client.
	 *
	 * @var Update_Client
	 */
	private $client;

	/**
	 * Optional source of site URL and WordPress version.
	 *
	 * @var callable|null
	 */
	private $environment_provider;

	/**
	 * License screen. Remote calls happen only when the form is submitted.
	 *
	 * @var License_Admin
	 */
	private $admin;

	/**
	 * Whether hooks have been added.
	 *
	 * @var bool
	 */
	private $registered = false;

	/**
	 * Create an updater.
	 *
	 * The WordPress HTTP client and site-transient cache are used unless
	 * replacements are passed in, which the test suite does.
	 *
	 * @since 1.10.0
	 *
	 * @param array             $config                 Updater settings.
	 * @param Http_Client|null  $http                   HTTP transport override.
	 * @param Update_Cache|null $cache                  Cache override.
	 * @param callable|null     $environment_provider   Callback returning environment values.
	 */
	public function __construct( array $config, ?Http_Client $http = null, ?Update_Cache $cache = null, $environment_provider = null ) {
		$this->config = Config::from_array( $config );
		$licenses     = new License_Store( $this->config );
		$this->client = new Update_Client(
			$this->config,
			$http ? $http : new WordPress_Http_Client(),
			$cache ? $cache : new WordPress_Update_Cache(),
			$licenses
		);

		if ( is_callable( $environment_provider ) && ! is_string( $environment_provider ) ) {
			$this->environment_provider = $environment_provider;
		}

		$this->admin = new License_Admin(
			$this->config,
			$this->client,
			$licenses,
			function () {
				return $this->environment();
			}
		);
	}

	/**
	 * Client used by this updater.
	 *
	 * @since 1.10.0
	 *
	 * @return Update_Client
	 */
	public function client() {
		return $this->client;
	}

	/**
	 * Whether update checks will run.
	 *
	 * Empty, malformed, and non-HTTPS server URLs leave the updater disabled.
	 * Plain HTTP is enabled only by the local-development opt-in.
	 *
	 * @since 1.10.0
	 *
	 * @return bool
	 */
	public function enabled() {
		return $this->config->valid() && $this->client->server_url_allowed( $this->insecure_urls_allowed() );
	}

	/**
	 * Register WordPress hooks, or do nothing when the updater is disabled.
	 *
	 * @since 1.10.0
	 *
	 * @return void
	 */
	public function register() {
		if ( $this->registered ) {
			return;
		}

		$this->registered = true;

		if ( $this->config->valid() ) {
			add_filter( 'http_request_args', array( $this, 'filter_wordpress_org_request' ), 10, 2 );
			$this->admin->register();
		}

		if ( ! $this->enabled() ) {
			return;
		}

		$hook     = Config::TYPE_THEME === $this->config->type() ? 'update_themes_' : 'update_plugins_';
		$callback = Config::TYPE_THEME === $this->config->type() ? 'filter_theme_hostname' : 'filter_plugin_hostname';

		if ( Config::TYPE_THEME === $this->config->type() ) {
			add_filter( 'pre_set_site_transient_update_themes', array( $this, 'filter_theme_updates' ) );
			add_action( 'delete_site_transient_update_themes', array( $this, 'clear_cache' ) );
		} else {
			add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'filter_plugin_updates' ) );
			add_filter( 'plugins_api', array( $this, 'filter_plugins_api' ), 10, 3 );
			add_action( 'delete_site_transient_update_plugins', array( $this, 'clear_cache' ) );
		}

		foreach ( $this->server_hostnames() as $hostname ) {
			add_filter( $hook . $hostname, array( $this, $callback ), 10, 4 );
		}

		add_filter( 'upgrader_pre_download', array( $this, 'filter_pre_download' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( $this, 'on_upgrader_complete' ), 9, 2 );

		foreach ( array( 'load-update-core.php', 'load-themes.php', 'load-plugins.php', 'load-update.php' ) as $screen ) {
			add_action( $screen, array( $this, 'maybe_clear_for_force_check' ), 1 );
		}
	}

	/**
	 * Add this theme to the update transient.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed $value Update transient value.
	 * @return mixed
	 */
	public function filter_theme_updates( $value ) {
		try {
			return $this->inject_theme_update( $value );
		} catch ( \Throwable $unused ) {
			unset( $unused );
			return $value;
		}
	}

	/**
	 * Add this plugin to the update transient.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed $value Update transient value.
	 * @return mixed
	 */
	public function filter_plugin_updates( $value ) {
		try {
			return $this->inject_plugin_update( $value );
		} catch ( \Throwable $unused ) {
			unset( $unused );
			return $value;
		}
	}

	/**
	 * Answer WordPress 5.8's update_themes_{hostname} filter.
	 *
	 * Core calls this only when the theme header Update URI uses the same
	 * hostname as the configured server URL. Returning the package here and
	 * from the transient filter shares one check per request.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed       $update     Existing update data. False asks core to skip the theme.
	 * @param mixed       $theme_data Theme header data. Unused.
	 * @param string|null $stylesheet Theme directory slug.
	 * @param mixed       $locales    Installed locales. Unused.
	 * @return mixed
	 */
	public function filter_theme_hostname( $update, $theme_data = null, $stylesheet = null, $locales = null ) {
		unset( $theme_data, $locales );

		try {
			if ( Config::TYPE_THEME !== $this->config->type() || ! is_string( $stylesheet ) || $stylesheet !== $this->config->slug() ) {
				return $update;
			}

			$package = $this->current_package();
			if ( ! is_array( $package ) ) {
				return $update;
			}

			return $this->theme_update_item( $package );
		} catch ( \Throwable $unused ) {
			unset( $unused );
			return $update;
		}
	}

	/**
	 * Answer WordPress 5.8's update_plugins_{hostname} filter.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed       $update      Existing update data. False asks core to skip the plugin.
	 * @param mixed       $plugin_data Plugin header data. Unused.
	 * @param string|null $plugin_file Plugin basename.
	 * @param mixed       $locales     Installed locales. Unused.
	 * @return mixed
	 */
	public function filter_plugin_hostname( $update, $plugin_data = null, $plugin_file = null, $locales = null ) {
		unset( $plugin_data, $locales );

		try {
			if ( Config::TYPE_PLUGIN !== $this->config->type() || ! is_string( $plugin_file ) || $plugin_file !== $this->config->basename() ) {
				return $update;
			}

			$package = $this->current_package();
			if ( ! is_array( $package ) ) {
				return $update;
			}

			return $this->plugin_update_item( $package );
		} catch ( \Throwable $unused ) {
			unset( $unused );
			return $update;
		}
	}

	/**
	 * Remove this product from WordPress.org update-check payloads.
	 *
	 * Update URI stops core from trusting an api.wordpress.org result, but
	 * core still includes the product in the request. Stripping it avoids
	 * slug collisions and keeps a commercial theme or plugin off that server.
	 * Requests to any other host, including the Product Manager, are unchanged.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed  $args HTTP request arguments.
	 * @param string $url  Request URL.
	 * @return mixed
	 */
	public function filter_wordpress_org_request( $args, $url ) {
		try {
			return $this->strip_wordpress_org_request( $args, $url );
		} catch ( \Throwable $unused ) {
			unset( $unused );
			return $args;
		}
	}

	/**
	 * Supply the plugin details modal from the cached update check.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed       $result Existing plugins_api result.
	 * @param string|null $action Requested API action.
	 * @param mixed       $args   Request arguments.
	 * @return mixed
	 */
	public function filter_plugins_api( $result, $action = null, $args = null ) {
		try {
			return $this->plugin_api_result( $result, $action, $args );
		} catch ( \Throwable $unused ) {
			unset( $unused );
			return $result;
		}
	}

	/**
	 * Reject insecure package URLs and verify SHA-256 when one was provided.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed  $reply      False to let WordPress download, a path, or a WP_Error.
	 * @param string $package    Package URL.
	 * @param mixed  $upgrader   Upgrader instance. Unused.
	 * @param mixed  $hook_extra Upgrader context.
	 * @return mixed
	 */
	public function filter_pre_download( $reply, $package = '', $upgrader = null, $hook_extra = null ) {
		unset( $upgrader );

		try {
			return $this->verify_download( $reply, $package, $hook_extra );
		} catch ( \Throwable $unused ) {
			unset( $unused );
			return $reply;
		}
	}

	/**
	 * Clear cached update data after this product is updated.
	 *
	 * Runs before WordPress rebuilds update transients.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed $upgrader Upgrader instance. Unused.
	 * @param mixed $extra    Upgrader result context.
	 * @return void
	 */
	public function on_upgrader_complete( $upgrader = null, $extra = null ) {
		unset( $upgrader );

		if ( ! is_array( $extra ) || ! isset( $extra['action'], $extra['type'] ) ) {
			return;
		}

		if ( 'update' !== $extra['action'] || $extra['type'] !== $this->config->type() ) {
			return;
		}

		if ( Config::TYPE_THEME === $this->config->type() ) {
			$updated = isset( $extra['themes'] ) && is_array( $extra['themes'] ) ? $extra['themes'] : array();
			$match   = $this->config->slug();
		} else {
			$updated = isset( $extra['plugins'] ) && is_array( $extra['plugins'] ) ? $extra['plugins'] : array();
			$match   = $this->config->basename();
		}

		if ( in_array( $match, $updated, true ) ) {
			$this->clear_cache();
		}
	}

	/**
	 * Clear the cache when WordPress is asked to check again.
	 *
	 * Core treats a non-empty force-check query argument as a manual check
	 * and does not require a separate nonce for it. This only deletes the
	 * updater's own cache.
	 *
	 * @since 1.10.0
	 *
	 * @return void
	 */
	public function maybe_clear_for_force_check() {
		$force_check = filter_input( INPUT_GET, 'force-check', FILTER_UNSAFE_RAW );
		if ( ! is_string( $force_check ) || '' === $force_check ) {
			return;
		}

		$this->clear_cache();
	}

	/**
	 * Delete cached update data for this product.
	 *
	 * @since 1.10.0
	 *
	 * @return void
	 */
	public function clear_cache() {
		$this->client->clear();
	}

	/**
	 * Inject a theme update into the transient without touching other themes.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed $value Update transient value.
	 * @return mixed
	 */
	private function inject_theme_update( $value ) {
		if ( Config::TYPE_THEME !== $this->config->type() || $this->installing() ) {
			return $value;
		}

		$package = $this->client->check( $this->environment() );
		if ( ! is_array( $package ) ) {
			return $value;
		}

		if ( ! is_object( $value ) ) {
			$value = new \stdClass();
		}

		if ( ! isset( $value->response ) || ! is_array( $value->response ) ) {
			$value->response = array();
		}

		if ( ! isset( $value->no_update ) || ! is_array( $value->no_update ) ) {
			$value->no_update = array();
		}

		$slug = $this->config->slug();
		$item = $this->theme_update_item( $package );
		unset( $value->response[ $slug ], $value->no_update[ $slug ] );

		if ( version_compare( $package['version'], $this->config->version(), '>' ) ) {
			$value->response[ $slug ] = $item;
		} else {
			$value->no_update[ $slug ] = $item;
		}

		return $value;
	}

	/**
	 * Inject a plugin update into the transient without touching other plugins.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed $value Update transient value.
	 * @return mixed
	 */
	private function inject_plugin_update( $value ) {
		if ( Config::TYPE_PLUGIN !== $this->config->type() || $this->installing() ) {
			return $value;
		}

		$package = $this->client->check( $this->environment() );
		if ( ! is_array( $package ) ) {
			return $value;
		}

		if ( ! is_object( $value ) ) {
			$value = new \stdClass();
		}

		if ( ! isset( $value->response ) || ! is_array( $value->response ) ) {
			$value->response = array();
		}

		if ( ! isset( $value->no_update ) || ! is_array( $value->no_update ) ) {
			$value->no_update = array();
		}

		$basename = $this->config->basename();
		$item     = $this->plugin_update_item( $package );
		unset( $value->response[ $basename ], $value->no_update[ $basename ] );

		if ( version_compare( $package['version'], $this->config->version(), '>' ) ) {
			$value->response[ $basename ] = $item;
		} else {
			$value->no_update[ $basename ] = $item;
		}

		return $value;
	}

	/**
	 * Build the plugins_api response for this plugin only.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed  $result Existing result.
	 * @param mixed  $action Requested action.
	 * @param mixed  $args   Request arguments.
	 * @return mixed
	 */
	private function plugin_api_result( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || Config::TYPE_PLUGIN !== $this->config->type() || $this->installing() ) {
			return $result;
		}

		$slug = '';
		if ( is_object( $args ) && isset( $args->slug ) ) {
			$slug = (string) $args->slug;
		} elseif ( is_array( $args ) && isset( $args['slug'] ) ) {
			$slug = (string) $args['slug'];
		}

		if ( $slug !== $this->config->slug() ) {
			return $result;
		}

		$package = $this->client->check( $this->environment() );
		if ( ! is_array( $package ) ) {
			return new \WP_Error(
				'product_manager_updater_unavailable',
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				__( 'Update information is temporarily unavailable. Please try again shortly.', $this->config->text_domain() )
			);
		}

		$info                = new \stdClass();
		$info->name          = $package['name'];
		$info->slug          = $package['slug'];
		$info->version       = $package['version'];
		$info->homepage      = $package['homepage'];
		$info->requires      = $package['requires'];
		$info->tested        = $package['tested'];
		$info->requires_php  = $package['requires_php'];
		$info->last_updated  = $package['last_updated'];
		$info->download_link = $package['download_url'];
		$info->sections      = $package['sections'];
		$info->icons         = $package['icons'];
		$info->banners       = $package['banners'];

		return $info;
	}

	/**
	 * Theme update row consumed by WordPress.
	 *
	 * @since 1.10.0
	 *
	 * @param array $package Normalized package.
	 * @return array<string,mixed>
	 */
	private function theme_update_item( array $package ) {
		return array(
			'theme'          => $this->config->slug(),
			'new_version'    => $package['version'],
			'version'        => $package['version'],
			'url'            => $package['homepage'],
			'package'        => $package['download_url'],
			'requires'       => $package['requires'],
			'requires_php'   => $package['requires_php'],
			'tested'         => $package['tested'],
			'package_sha256' => $package['package_sha256'],
		);
	}

	/**
	 * Plugin update row consumed by WordPress.
	 *
	 * @since 1.10.0
	 *
	 * @param array $package Normalized package.
	 * @return \stdClass
	 */
	private function plugin_update_item( array $package ) {
		$item                 = new \stdClass();
		$item->id             = $this->config->basename();
		$item->slug           = $this->config->slug();
		$item->plugin         = $this->config->basename();
		$item->new_version    = $package['version'];
		$item->version        = $package['version'];
		$item->url            = $package['homepage'];
		$item->package        = $package['download_url'];
		$item->icons          = $package['icons'];
		$item->banners        = $package['banners'];
		$item->banners_rtl    = array();
		$item->tested         = $package['tested'];
		$item->requires_php   = $package['requires_php'];
		$item->requires       = $package['requires'];
		$item->compatibility  = new \stdClass();
		$item->package_sha256 = $package['package_sha256'];

		return $item;
	}

	/**
	 * Validate a package before WordPress installs it.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed  $reply      Existing pre-download result.
	 * @param mixed  $package    Package URL.
	 * @param mixed  $hook_extra Upgrader context.
	 * @return mixed
	 */
	private function verify_download( $reply, $package, $hook_extra ) {
		if ( false !== $reply || ! is_string( $package ) || '' === $package ) {
			return $reply;
		}

		if ( ! $this->is_our_download( $package, $hook_extra ) ) {
			return $reply;
		}

		$download_url = '';
		$hash         = '';
		$fresh        = $this->client->check( $this->environment(), true );
		if ( is_array( $fresh ) && isset( $fresh['download_url'] ) && is_string( $fresh['download_url'] ) ) {
			$download_url = $fresh['download_url'];
			$hash         = isset( $fresh['package_sha256'] ) && is_string( $fresh['package_sha256'] ) ? $fresh['package_sha256'] : '';
		}

		if ( '' === $download_url ) {
			$issued = $this->client->issued_package();
			if ( '' !== $issued['download_url'] && ! $this->url_mismatch( $issued['download_url'], $package ) ) {
				$download_url = $package;
				$hash         = $issued['package_sha256'];
			}
		}

		if ( '' === $download_url || ! $this->client->remote_url_allowed( $download_url, $this->insecure_urls_allowed() ) ) {
			if ( ! $this->client->remote_url_allowed( $package, $this->insecure_urls_allowed() ) ) {
				return new \WP_Error(
					'product_manager_updater_insecure_download',
					// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
					__( 'The update package URL must use HTTPS.', $this->config->text_domain() )
				);
			}

			return new \WP_Error(
				'product_manager_updater_download_unavailable',
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				__( 'The update package could not be downloaded.', $this->config->text_domain() )
			);
		}

		$refresh_changed_url = $this->url_mismatch( $download_url, $package );
		if ( $this->config->verify_sha256() && '' !== $hash ) {
			return $this->download_and_verify( $download_url, $hash );
		}

		if ( $refresh_changed_url ) {
			return $this->fetch_package( $download_url );
		}

		return $reply;
	}

	/**
	 * Download a package and discard it when the digest does not match.
	 *
	 * @since 1.10.0
	 *
	 * @param string $package  Package URL.
	 * @param string $expected Expected SHA-256 digest.
	 * @return string|\WP_Error Local file path or an error.
	 */
	private function download_and_verify( $package, $expected ) {
		$file = $this->fetch_package( $package );
		if ( is_wp_error( $file ) ) {
			return $file;
		}

		if ( ! is_string( $file ) || ! $this->client->verify_sha256_file( $file, $expected ) ) {
			$this->delete_file( $file );
			return new \WP_Error(
				'product_manager_updater_checksum_mismatch',
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				__( 'The downloaded update package failed an integrity check and was discarded.', $this->config->text_domain() )
			);
		}

		return $file;
	}

	/**
	 * Download a package to a local file.
	 *
	 * @since 1.10.0
	 *
	 * @param string $package Package URL.
	 * @return string|\WP_Error Local file path or an error.
	 */
	private function fetch_package( $package ) {
		if ( ! function_exists( 'download_url' ) && defined( 'ABSPATH' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! function_exists( 'download_url' ) ) {
			return new \WP_Error(
				'product_manager_updater_download_unavailable',
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				__( 'The update package could not be downloaded.', $this->config->text_domain() )
			);
		}

		$file = download_url( $package, $this->config->download_timeout() );
		if ( is_wp_error( $file ) || ! is_string( $file ) || '' === $file ) {
			if ( is_wp_error( $file ) ) {
				return $file;
			}

			return new \WP_Error(
				'product_manager_updater_download_unavailable',
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				__( 'The update package could not be downloaded.', $this->config->text_domain() )
			);
		}

		return $file;
	}

	/**
	 * Whether a known package URL differs from the URL about to be downloaded.
	 *
	 * Empty known URLs are not a mismatch. Both values are hashed so the
	 * comparison does not depend on their length.
	 *
	 * @since 1.10.0
	 *
	 * @param string $known    URL previously issued or advertised.
	 * @param string $package  URL WordPress is about to download.
	 * @return bool
	 */
	private function url_mismatch( $known, $package ) {
		if ( '' === $known ) {
			return false;
		}

		return ! hash_equals( hash( 'sha256', $known ), hash( 'sha256', $package ) );
	}

	/**
	 * Whether this download belongs to the product this updater serves.
	 *
	 * @since 1.10.0
	 *
	 * @param string $package    Package URL.
	 * @param mixed  $hook_extra Upgrader context.
	 * @return bool
	 */
	private function is_our_download( $package, $hook_extra ) {
		if ( '' !== $this->client->remembered_sha256( $package ) || '' !== $this->hash_from_transient( $package ) ) {
			return true;
		}

		if ( ! is_array( $hook_extra ) ) {
			return false;
		}

		if ( Config::TYPE_THEME === $this->config->type() ) {
			return isset( $hook_extra['theme'] ) && $this->config->slug() === $hook_extra['theme'];
		}

		return isset( $hook_extra['plugin'] ) && $this->config->basename() === $hook_extra['plugin'];
	}

	/**
	 * Expected digest for a package URL.
	 *
	 * @since 1.10.0
	 *
	 * @param string $package Package URL.
	 * @return string
	 */
	private function expected_sha256( $package ) {
		$remembered = $this->client->remembered_sha256( $package );
		if ( '' !== $remembered ) {
			return $remembered;
		}

		return $this->hash_from_transient( $package );
	}

	/**
	 * Read package_sha256 from the current WordPress update transient.
	 *
	 * @since 1.10.0
	 *
	 * @param string $package Package URL that must match the advertised package.
	 * @return string
	 */
	private function hash_from_transient( $package ) {
		$item = $this->transient_item();
		if ( null === $item ) {
			return '';
		}

		$advertised = $this->item_string( $item, 'package' );
		$hash       = strtolower( $this->item_string( $item, 'package_sha256' ) );
		if ( '' === $advertised || '' === $hash || ! $this->client->is_valid_sha256( $hash ) ) {
			return '';
		}

		if ( ! hash_equals( hash( 'sha256', $advertised ), hash( 'sha256', $package ) ) ) {
			return '';
		}

		return $hash;
	}

	/**
	 * Package URL currently advertised for this product.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function advertised_package_url() {
		$item = $this->transient_item();
		if ( null === $item ) {
			return '';
		}

		return $this->item_string( $item, 'package' );
	}

	/**
	 * Update row for this product from the WordPress update transient.
	 *
	 * @since 1.10.0
	 *
	 * @return array|\stdClass|null
	 */
	private function transient_item() {
		if ( ! function_exists( 'get_site_transient' ) ) {
			return null;
		}

		$name      = Config::TYPE_THEME === $this->config->type() ? 'update_themes' : 'update_plugins';
		$transient = get_site_transient( $name );
		if ( ! is_object( $transient ) ) {
			return null;
		}

		$key = Config::TYPE_THEME === $this->config->type() ? $this->config->slug() : $this->config->basename();
		foreach ( array( 'response', 'no_update' ) as $bucket ) {
			if ( ! isset( $transient->$bucket ) || ! is_array( $transient->$bucket ) || ! isset( $transient->$bucket[ $key ] ) ) {
				continue;
			}

			$item = $transient->$bucket[ $key ];
			if ( is_array( $item ) || is_object( $item ) ) {
				return $item;
			}
		}

		return null;
	}

	/**
	 * Read a string field from an update row.
	 *
	 * @since 1.10.0
	 *
	 * @param array|\stdClass $item  Update row.
	 * @param string          $field Field name.
	 * @return string
	 */
	private function item_string( $item, $field ) {
		if ( is_array( $item ) && isset( $item[ $field ] ) && is_string( $item[ $field ] ) ) {
			return $item[ $field ];
		}

		if ( is_object( $item ) && isset( $item->$field ) && is_string( $item->$field ) ) {
			return $item->$field;
		}

		return '';
	}

	/**
	 * Delete a temporary download.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed $file File path.
	 * @return void
	 */
	private function delete_file( $file ) {
		if ( ! is_string( $file ) || '' === $file ) {
			return;
		}

		if ( function_exists( 'wp_delete_file' ) ) {
			wp_delete_file( $file );
			return;
		}

		if ( file_exists( $file ) ) {
			unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
	}

	/**
	 * Whether WordPress is installing and remote checks should be skipped.
	 *
	 * @since 1.10.0
	 *
	 * @return bool
	 */
	private function installing() {
		return function_exists( 'wp_installing' ) && wp_installing();
	}

	/**
	 * Runtime values sent with an update check.
	 *
	 * @since 1.10.0
	 *
	 * @return array<string,mixed>
	 */
	private function environment() {
		if ( null !== $this->environment_provider ) {
			$provided = call_user_func( $this->environment_provider );
			if ( is_array( $provided ) ) {
				$provided['allow_insecure'] = $this->insecure_urls_allowed();
				return $provided;
			}
		}

		$site_url = '';
		if ( function_exists( 'home_url' ) ) {
			$site_url = (string) home_url();
		} elseif ( function_exists( 'site_url' ) ) {
			$site_url = (string) site_url();
		}
		$wp_version = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '';

		return array(
			'site_url'       => $site_url,
			'wp_version'     => $wp_version,
			'php_version'    => PHP_VERSION,
			'allow_insecure' => $this->insecure_urls_allowed(),
		);
	}

	/**
	 * Normalized package for the current update cycle.
	 *
	 * @since 1.10.0
	 *
	 * @return array<string,mixed>|null
	 */
	private function current_package() {
		if ( $this->installing() ) {
			return null;
		}

		return $this->client->check( $this->environment() );
	}

	/**
	 * Hostnames used for update_themes_{hostname} and update_plugins_{hostname}.
	 *
	 * WordPress derives the hook from the product's Update URI header and does
	 * not normalize case. The header host has to match the server URL host.
	 *
	 * @since 1.10.0
	 *
	 * @return string[]
	 */
	private function server_hostnames() {
		$parts = wp_parse_url( $this->config->server_url() );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! is_string( $parts['host'] ) ) {
			return array();
		}

		$hosts = array();
		foreach ( array( $parts['host'], strtolower( $parts['host'] ) ) as $host ) {
			if ( preg_match( '/^[A-Za-z0-9.-]+$/', $host ) ) {
				$hosts[ $host ] = $host;
			}
		}

		return array_values( $hosts );
	}

	/**
	 * Strip this product from an api.wordpress.org update check.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed  $args Request arguments.
	 * @param string $url  Request URL.
	 * @return mixed
	 */
	private function strip_wordpress_org_request( $args, $url ) {
		if ( ! is_array( $args ) || ! is_string( $url ) || ! $this->is_wordpress_org_update_check( $url ) ) {
			return $args;
		}

		if ( ! isset( $args['body'] ) || ! is_array( $args['body'] ) ) {
			return $args;
		}

		$path = wp_parse_url( $url, PHP_URL_PATH );
		$path = is_string( $path ) ? $path : '';

		if ( Config::TYPE_THEME === $this->config->type() && str_contains( $path, '/themes/update-check' ) ) {
			$args['body'] = $this->strip_theme_from_wordpress_org( $args['body'] );
		}

		if ( Config::TYPE_PLUGIN === $this->config->type() && str_contains( $path, '/plugins/update-check' ) ) {
			$args['body'] = $this->strip_plugin_from_wordpress_org( $args['body'] );
		}

		return $args;
	}

	/**
	 * Whether a URL is a WordPress.org theme or plugin update check.
	 *
	 * @since 1.10.0
	 *
	 * @param string $url Request URL.
	 * @return bool
	 */
	private function is_wordpress_org_update_check( $url ) {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! is_string( $parts['host'] ) ) {
			return false;
		}

		if ( 'api.wordpress.org' !== strtolower( $parts['host'] ) ) {
			return false;
		}

		$path = isset( $parts['path'] ) && is_string( $parts['path'] ) ? $parts['path'] : '';

		return str_contains( $path, '/themes/update-check' ) || str_contains( $path, '/plugins/update-check' );
	}

	/**
	 * Remove this theme from the themes update-check body.
	 *
	 * @since 1.10.0
	 *
	 * @param array $body Request body.
	 * @return array
	 */
	private function strip_theme_from_wordpress_org( array $body ) {
		$data = $this->decode_request_field( isset( $body['themes'] ) ? $body['themes'] : null );
		if ( null === $data ) {
			return $body;
		}

		$slug = $this->config->slug();
		if ( isset( $data['themes'] ) && is_array( $data['themes'] ) ) {
			unset( $data['themes'][ $slug ] );
			if ( array() === $data['themes'] ) {
				$data['themes'] = new \stdClass();
			}
		}

		if ( isset( $data['active'] ) && $slug === $data['active'] ) {
			$data['active'] = '';
		}

		$body['themes'] = $this->encode_request_field( isset( $body['themes'] ) ? $body['themes'] : null, $data );
		if ( isset( $body['translations'] ) ) {
			$body['translations'] = $this->strip_translation_key( $body['translations'], $slug );
		}

		return $body;
	}

	/**
	 * Remove this plugin from the plugins update-check body.
	 *
	 * @since 1.10.0
	 *
	 * @param array $body Request body.
	 * @return array
	 */
	private function strip_plugin_from_wordpress_org( array $body ) {
		$data = $this->decode_request_field( isset( $body['plugins'] ) ? $body['plugins'] : null );
		if ( null === $data ) {
			return $body;
		}

		$basename = $this->config->basename();
		$slug     = $this->config->slug();
		if ( isset( $data['plugins'] ) && is_array( $data['plugins'] ) ) {
			unset( $data['plugins'][ $basename ] );
			if ( array() === $data['plugins'] ) {
				$data['plugins'] = new \stdClass();
			}
		}

		foreach ( array( 'active', 'network_active' ) as $list ) {
			if ( ! isset( $data[ $list ] ) || ! is_array( $data[ $list ] ) ) {
				continue;
			}

			$remaining = array();
			foreach ( $data[ $list ] as $file ) {
				if ( is_string( $file ) && $basename !== $file ) {
					$remaining[] = $file;
				}
			}
			$data[ $list ] = $remaining;
		}

		$body['plugins'] = $this->encode_request_field( isset( $body['plugins'] ) ? $body['plugins'] : null, $data );
		if ( isset( $body['translations'] ) ) {
			$body['translations'] = $this->strip_translation_key( $body['translations'], $slug );
		}

		return $body;
	}

	/**
	 * Remove one product key from a translations JSON field.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed  $field Existing field value.
	 * @param string $key   Theme stylesheet or plugin slug.
	 * @return mixed
	 */
	private function strip_translation_key( $field, $key ) {
		$data = $this->decode_request_field( $field );
		if ( null === $data || ! isset( $data[ $key ] ) ) {
			return $field;
		}

		unset( $data[ $key ] );

		if ( ! is_string( $field ) ) {
			return array() === $data ? new \stdClass() : $data;
		}

		$encoded = wp_json_encode( array() === $data ? new \stdClass() : $data );
		if ( ! is_string( $encoded ) ) {
			return $field;
		}

		return $encoded;
	}

	/**
	 * Decode a JSON request field.
	 *
	 * Core sends these fields as JSON strings. An array is accepted too.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed $field Field value.
	 * @return array<string,mixed>|null
	 */
	private function decode_request_field( $field ) {
		if ( is_array( $field ) ) {
			return $field;
		}

		if ( ! is_string( $field ) || '' === $field ) {
			return null;
		}

		$decoded = json_decode( $field, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			return null;
		}

		return $decoded;
	}

	/**
	 * Encode a request field in the same shape it arrived in.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed                $original Original field value.
	 * @param array<string,mixed>  $data     Replacement data.
	 * @return mixed
	 */
	private function encode_request_field( $original, $data ) {
		if ( ! is_string( $original ) ) {
			return $data;
		}

		$encoded = wp_json_encode( $data );
		if ( ! is_string( $encoded ) ) {
			return $original;
		}

		return $encoded;
	}

	/**
	 * Whether plain HTTP update and download URLs are explicitly allowed.
	 *
	 * @since 1.10.0
	 *
	 * @return bool
	 */
	private function insecure_urls_allowed() {
		$allowed = $this->config->allow_insecure_urls();
		$prefix  = $this->config->hook_prefix();
		if ( '' === $prefix || ! function_exists( 'apply_filters' ) ) {
			return $allowed;
		}

		/**
		 * Opts in to non-HTTPS update server and package URLs for one product.
		 *
		 * The hook name is `{hook_prefix}_allow_insecure_urls` from that
		 * product's config.php. Intended for local development only.
		 * Certificate verification stays enabled either way.
		 *
		 * @since 1.10.0
		 *
		 * @param bool   $allowed Whether insecure URLs are allowed.
		 * @param string $slug    Product slug.
		 * @param string $type    Product type, `theme` or `plugin`.
		 */
		return (bool) apply_filters( $prefix . '_allow_insecure_urls', $allowed, $this->config->slug(), $this->config->type() );
	}

}
