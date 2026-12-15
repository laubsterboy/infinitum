<?php
/**
 * Configuration for the Product Manager client updater.
 *
 * @package ProductManagerClientUpdater
 * @since   1.10.0
 */

namespace ProductManager\ClientUpdater\V1;

defined( 'ABSPATH' ) || defined( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING' ) || exit;

if ( class_exists( __NAMESPACE__ . '\\Config', false ) ) {
	return;
}

/**
 * Validated settings for one theme or plugin update client.
 *
 * @since 1.10.0
 */
class Config {
	public const TYPE_THEME = 'theme';

	public const TYPE_PLUGIN = 'plugin';

	public const DEFAULT_CACHE_TTL = 43200;

	public const DEFAULT_ERROR_CACHE_TTL = 1800;

	public const DEFAULT_TIMEOUT = 5;

	public const DEFAULT_DOWNLOAD_TIMEOUT = 60;

	/**
	 * Product type, theme or plugin.
	 *
	 * @var string
	 */
	private $type = '';

	/**
	 * Theme stylesheet or plugin slug.
	 *
	 * @var string
	 */
	private $slug = '';

	/**
	 * Plugin basename, relative to the plugins directory.
	 *
	 * @var string
	 */
	private $basename = '';

	/**
	 * Installed version.
	 *
	 * @var string
	 */
	private $version = '';

	/**
	 * Update server base URL, without a query string.
	 *
	 * @var string
	 */
	private $server_url = '';

	/**
	 * License key or a callback that returns one.
	 *
	 * Strings that name PHP functions are never treated as callbacks.
	 *
	 * @var string|object|array
	 */
	private $license_key = '';

	/**
	 * Seconds to cache a successful check.
	 *
	 * @var int
	 */
	private $cache_ttl = self::DEFAULT_CACHE_TTL;

	/**
	 * Seconds to wait before retrying after an error.
	 *
	 * @var int
	 */
	private $error_cache_ttl = self::DEFAULT_ERROR_CACHE_TTL;

	/**
	 * Seconds to wait for the update check request.
	 *
	 * @var int
	 */
	private $timeout = self::DEFAULT_TIMEOUT;

	/**
	 * Seconds to wait for a package download.
	 *
	 * @var int
	 */
	private $download_timeout = self::DEFAULT_DOWNLOAD_TIMEOUT;

	/**
	 * Whether to verify package_sha256 when the server sends one.
	 *
	 * @var bool
	 */
	private $verify_sha256 = true;

	/**
	 * Plain HTTP opt-in, or a callback that returns a boolean.
	 *
	 * @var bool|object|array
	 */
	private $allow_insecure_urls = false;

	/**
	 * Translation domain supplied by the host product.
	 *
	 * @var string
	 */
	private $text_domain = 'default';

	/**
	 * Optional prefix for this product's allow-insecure filter.
	 *
	 * @var string
	 */
	private $hook_prefix = '';

	/**
	 * Product name shown on the Updates screen.
	 *
	 * @var string
	 */
	private $name = '';

	/**
	 * Whether to register the Updates admin screen.
	 *
	 * @var bool
	 */
	private $license_page = true;

	/**
	 * Whether type, slug, version, and plugin basename are usable.
	 *
	 * @var bool
	 */
	private $valid = false;

	/**
	 * Build a config from an array.
	 *
	 * Unknown values fall back to defaults. An invalid identity marks the
	 * config as not valid so the updater can no-op.
	 *
	 * @since 1.10.0
	 *
	 * @param array $config Raw configuration.
	 * @return self
	 */
	public static function from_array( array $config ) {
		$parsed = new self();

		$type = isset( $config['type'] ) && is_string( $config['type'] ) ? $config['type'] : '';
		if ( self::TYPE_THEME === $type || self::TYPE_PLUGIN === $type ) {
			$parsed->type = $type;
		}

		if ( isset( $config['slug'] ) && is_string( $config['slug'] ) && preg_match( '/^[a-z0-9][a-z0-9_-]{0,80}$/', $config['slug'] ) ) {
			$parsed->slug = $config['slug'];
		}

		if ( isset( $config['basename'] ) && is_string( $config['basename'] ) && self::is_safe_basename( $config['basename'] ) ) {
			$parsed->basename = $config['basename'];
		}

		if ( isset( $config['version'] ) && is_string( $config['version'] ) && preg_match( '/^[0-9A-Za-z._+-]{1,64}$/', $config['version'] ) ) {
			$parsed->version = $config['version'];
		}

		if ( isset( $config['server_url'] ) && is_string( $config['server_url'] ) ) {
			$server_url = trim( $config['server_url'] );
			if ( strlen( $server_url ) <= 2048 ) {
				$parsed->server_url = $server_url;
			}
		}

		if ( array_key_exists( 'license_key', $config ) ) {
			$parsed->license_key = self::normalize_license_key( $config['license_key'] );
		}

		$parsed->cache_ttl        = self::bounded_int( $config['cache_ttl'] ?? null, self::DEFAULT_CACHE_TTL, 60, 604800 );
		$parsed->error_cache_ttl  = self::bounded_int( $config['error_cache_ttl'] ?? null, self::DEFAULT_ERROR_CACHE_TTL, 60, 3600 );
		$parsed->timeout          = self::bounded_int( $config['timeout'] ?? null, self::DEFAULT_TIMEOUT, 1, 15 );
		$parsed->download_timeout = self::bounded_int( $config['download_timeout'] ?? null, self::DEFAULT_DOWNLOAD_TIMEOUT, 15, 300 );

		if ( array_key_exists( 'verify_sha256', $config ) && is_bool( $config['verify_sha256'] ) ) {
			$parsed->verify_sha256 = $config['verify_sha256'];
		}

		if ( array_key_exists( 'allow_insecure_urls', $config ) ) {
			$parsed->allow_insecure_urls = self::normalize_allow_insecure( $config['allow_insecure_urls'] );
		}

		if ( isset( $config['text_domain'] ) && is_string( $config['text_domain'] ) && preg_match( '/^[a-z0-9][a-z0-9-]{0,40}$/', $config['text_domain'] ) ) {
			$parsed->text_domain = $config['text_domain'];
		}

		if ( isset( $config['hook_prefix'] ) && is_string( $config['hook_prefix'] ) && preg_match( '/^[a-z][a-z0-9_]{0,40}$/', $config['hook_prefix'] ) ) {
			$parsed->hook_prefix = $config['hook_prefix'];
		}

		if ( isset( $config['name'] ) && is_string( $config['name'] ) ) {
			$name = trim( $config['name'] );
			if ( preg_match( '/^[A-Za-z0-9][A-Za-z0-9 ._\'-]{0,80}$/', $name ) ) {
				$parsed->name = $name;
			}
		}

		if ( array_key_exists( 'license_page', $config ) && is_bool( $config['license_page'] ) ) {
			$parsed->license_page = $config['license_page'];
		}

		$identity_ok = '' !== $parsed->type && '' !== $parsed->slug && '' !== $parsed->version;
		if ( self::TYPE_PLUGIN === $parsed->type && '' === $parsed->basename ) {
			$identity_ok = false;
		}

		$parsed->valid = $identity_ok;

		return $parsed;
	}

	/**
	 * Whether this config identifies a real theme or plugin.
	 *
	 * @since 1.10.0
	 *
	 * @return bool
	 */
	public function valid() {
		return $this->valid;
	}

	/**
	 * Product type.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	public function type() {
		return $this->type;
	}

	/**
	 * Product slug.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	public function slug() {
		return $this->slug;
	}

	/**
	 * Plugin basename.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	public function basename() {
		return $this->basename;
	}

	/**
	 * Installed version.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	public function version() {
		return $this->version;
	}

	/**
	 * Configured server base URL.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	public function server_url() {
		return $this->server_url;
	}

	/**
	 * License key or the callback that produces it.
	 *
	 * @since 1.10.0
	 *
	 * @return string|object|array
	 */
	public function license_key() {
		return $this->license_key;
	}

	/**
	 * Successful-check cache lifetime in seconds.
	 *
	 * @since 1.10.0
	 *
	 * @return int
	 */
	public function cache_ttl() {
		return $this->cache_ttl;
	}

	/**
	 * Error backoff lifetime in seconds.
	 *
	 * @since 1.10.0
	 *
	 * @return int
	 */
	public function error_cache_ttl() {
		return $this->error_cache_ttl;
	}

	/**
	 * Update-check timeout in seconds.
	 *
	 * @since 1.10.0
	 *
	 * @return int
	 */
	public function timeout() {
		return $this->timeout;
	}

	/**
	 * Package download timeout in seconds.
	 *
	 * @since 1.10.0
	 *
	 * @return int
	 */
	public function download_timeout() {
		return $this->download_timeout;
	}

	/**
	 * Whether SHA-256 verification is enabled.
	 *
	 * @since 1.10.0
	 *
	 * @return bool
	 */
	public function verify_sha256() {
		return $this->verify_sha256;
	}

	/**
	 * Whether plain HTTP URLs are allowed for this product.
	 *
	 * Callables are invoked now. A throwing callback is treated as disallowed.
	 *
	 * @since 1.10.0
	 *
	 * @return bool
	 */
	public function allow_insecure_urls() {
		$value = $this->allow_insecure_urls;
		if ( is_object( $value ) || is_array( $value ) ) {
			try {
				$value = call_user_func( $value );
			} catch ( \Throwable $unused ) {
				unset( $unused );
				return false;
			}
		}

		return true === $value;
	}

	/**
	 * Host text domain for updater messages.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	public function text_domain() {
		return $this->text_domain;
	}

	/**
	 * Optional hook prefix, or an empty string when the host did not set one.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	public function hook_prefix() {
		return $this->hook_prefix;
	}

	/**
	 * Product name for the Updates screen.
	 *
	 * A missing name is the slug with separators turned into spaces.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	public function name() {
		if ( '' !== $this->name ) {
			return $this->name;
		}

		return ucwords( str_replace( array( '-', '_' ), ' ', $this->slug ) );
	}

	/**
	 * Whether the Updates admin screen should be registered.
	 *
	 * When this is false the product renders the form itself with
	 * do_action( $config->license_form_hook() ).
	 *
	 * @since 1.10.0
	 *
	 * @return bool
	 */
	public function license_page() {
		return $this->license_page;
	}

	/**
	 * Action that prints the license form.
	 *
	 * With hook_prefix `infinitum_updater` the action is
	 * `infinitum_updater_license_form`. Without a prefix the slug is used,
	 * so `my-plugin` becomes `my_plugin_updater_license_form`.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	public function license_form_hook() {
		if ( '' !== $this->hook_prefix ) {
			return $this->hook_prefix . '_license_form';
		}

		$slug = str_replace( '-', '_', $this->slug );
		if ( '' === $slug ) {
			return '';
		}

		return $slug . '_updater_license_form';
	}

	/**
	 * Stable identity used to keep one product's cache away from another's.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	public function scope() {
		return $this->type . '|' . $this->slug . '|' . $this->basename;
	}

	/**
	 * Accept a plugin basename and reject path traversal.
	 *
	 * @since 1.10.0
	 *
	 * @param string $basename Plugin basename.
	 * @return bool
	 */
	private static function is_safe_basename( $basename ) {
		if ( '' === $basename || strlen( $basename ) > 200 || str_contains( $basename, '..' ) || str_contains( $basename, '\\' ) || str_contains( $basename, "\0" ) ) {
			return false;
		}

		$single = preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]*\.php$/', $basename );
		$nested = preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]*\/[A-Za-z0-9][A-Za-z0-9._-]*\.php$/', $basename );

		return 1 === $single || 1 === $nested;
	}

	/**
	 * Accept a boolean or a real callback, never a function-name string.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed $value Raw allow-insecure value.
	 * @return bool|object|array
	 */
	private static function normalize_allow_insecure( $value ) {
		if ( true === $value ) {
			return true;
		}

		if ( is_object( $value ) && is_callable( $value ) ) {
			return $value;
		}

		if ( is_array( $value ) && is_callable( $value ) ) {
			return $value;
		}

		return false;
	}

	/**
	 * Keep license callbacks, and treat every string as a literal key.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed $license_key Raw license key value.
	 * @return string|object|array
	 */
	private static function normalize_license_key( $license_key ) {
		if ( is_string( $license_key ) ) {
			return $license_key;
		}

		if ( is_object( $license_key ) && is_callable( $license_key ) ) {
			return $license_key;
		}

		if ( is_array( $license_key ) && is_callable( $license_key ) ) {
			return $license_key;
		}

		return '';
	}

	/**
	 * Clamp an integer setting, or return the default when it is unusable.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed $value   Raw value.
	 * @param int   $default Value used when the raw value is not numeric.
	 * @param int   $min     Minimum accepted value.
	 * @param int   $max     Maximum accepted value.
	 * @return int
	 */
	private static function bounded_int( $value, $default, $min, $max ) {
		if ( is_int( $value ) ) {
			$number = $value;
		} elseif ( is_string( $value ) && preg_match( '/^[0-9]+$/', $value ) ) {
			$number = (int) $value;
		} else {
			return $default;
		}

		if ( $number < $min ) {
			return $min;
		}

		if ( $number > $max ) {
			return $max;
		}

		return $number;
	}
}
