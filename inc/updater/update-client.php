<?php
/**
 * Product Manager update-check client.
 *
 * @package ProductManagerClientUpdater
 * @since   1.10.0
 */

namespace ProductManager\ClientUpdater\V1;

defined( 'ABSPATH' ) || defined( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING' ) || exit;

if ( class_exists( __NAMESPACE__ . '\\Update_Client', false ) ) {
	return;
}

/**
 * Calls POST {server}/updates/check and normalizes the JSON response.
 *
 * @since 1.10.0
 */
class Update_Client {
	/**
	 * Largest response body that will be parsed.
	 *
	 * @var int
	 */
	private const MAX_BODY_BYTES = 262144;

	/**
	 * Generic User-Agent. The site URL and license key stay in the JSON body.
	 *
	 * @var string
	 */
	private const USER_AGENT = 'WordPressClientUpdater/1';

	/**
	 * Request fields, in contract order. Nothing else is sent.
	 *
	 * @var string[]
	 */
	private const REQUEST_FIELDS = array(
		'slug',
		'type',
		'version',
		'wp_version',
		'php_version',
		'site_url',
		'license_key',
	);

	/**
	 * Updater settings.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * HTTP transport.
	 *
	 * @var Http_Client
	 */
	private $http;

	/**
	 * Response cache.
	 *
	 * @var Update_Cache
	 */
	private $cache;

	/**
	 * Results already fetched during this request, keyed by cache key.
	 *
	 * Keeps the hostname filter and the transient filter from both calling
	 * the update server during one WordPress update cycle. A forced refresh
	 * does not read or write this map.
	 *
	 * @var array<string, array<string, mixed>|null>
	 */
	private $cycle = array();

	/**
	 * Create a client.
	 *
	 * @since 1.10.0
	 *
	 * @param Config       $config Updater settings.
	 * @param Http_Client  $http   HTTP transport.
	 * @param Update_Cache $cache  Response cache.
	 */
	public function __construct( Config $config, Http_Client $http, Update_Cache $cache ) {
		$this->config = $config;
		$this->http   = $http;
		$this->cache  = $cache;
	}

	/**
	 * Settings used by this client.
	 *
	 * @since 1.10.0
	 *
	 * @return Config
	 */
	public function config() {
		return $this->config;
	}

	/**
	 * Whether the configured server base URL may be contacted.
	 *
	 * HTTP is rejected unless $allow_insecure is true. Query strings, fragments,
	 * credentials, and path traversal are always rejected.
	 *
	 * @since 1.10.0
	 *
	 * @param bool $allow_insecure Whether plain HTTP is allowed for local development.
	 * @return bool
	 */
	public function server_url_allowed( $allow_insecure ) {
		return '' !== $this->check_endpoint( (bool) $allow_insecure );
	}

	/**
	 * Whether a package or asset URL may be used.
	 *
	 * Query strings are allowed because the server issues tokenized download URLs.
	 * License keys and site URLs are never added here.
	 *
	 * @since 1.10.0
	 *
	 * @param string $url            URL to inspect.
	 * @param bool   $allow_insecure Whether plain HTTP is allowed.
	 * @return bool
	 */
	public function remote_url_allowed( $url, $allow_insecure ) {
		$parts = $this->url_parts( $url, true );
		if ( null === $parts ) {
			return false;
		}

		return $this->scheme_allowed( $parts['scheme'], (bool) $allow_insecure );
	}

	/**
	 * Check for an update.
	 *
	 * Returns the normalized package on success, including when the remote
	 * version is not newer. Returns null when the client is disabled, the
	 * server cannot be reached, or the response is unusable. Failures are
	 * cached briefly so wp-admin is not blocked on every request.
	 *
	 * @since 1.10.0
	 *
	 * @param array $environment Runtime values: site_url, wp_version, php_version, allow_insecure.
	 * @param bool  $force       Skip cached and same-request results and contact the server.
	 * @return array<string,mixed>|null
	 */
	public function check( array $environment, $force = false ) {
		if ( ! $this->config->valid() ) {
			return null;
		}

		$allow_insecure = ! empty( $environment['allow_insecure'] );
		if ( ! $this->server_url_allowed( $allow_insecure ) ) {
			return null;
		}

		$license   = $this->resolve_license_key();
		$cache_key = $this->cache_key( $environment, $license );
		if ( ! $force && array_key_exists( $cache_key, $this->cycle ) ) {
			return $this->cycle[ $cache_key ];
		}

		if ( ! $force ) {
			$cached = $this->cache->get( $cache_key );
			if ( is_array( $cached ) && isset( $cached['status'] ) ) {
				if ( 'ok' === $cached['status'] && isset( $cached['package'] ) && is_array( $cached['package'] ) ) {
					$this->cycle[ $cache_key ] = $cached['package'];
					return $cached['package'];
				}

				if ( 'error' === $cached['status'] ) {
					$this->cycle[ $cache_key ] = null;
					return null;
				}
			}
		}

		$package = $this->request_package( $environment, $allow_insecure, $license );
		if ( null === $package ) {
			// A failed refresh must not hide a package that is already cached.
			if ( ! $force ) {
				$this->remember( $cache_key, array( 'status' => 'error' ), $this->config->error_cache_ttl() );
				$this->cycle[ $cache_key ] = null;
			}
			return null;
		}

		$this->remember(
			$cache_key,
			array(
				'status'  => 'ok',
				'package' => $package,
			),
			$this->config->cache_ttl()
		);

		if ( '' !== $package['download_url'] ) {
			$this->remember(
				$this->issued_key(),
				array(
					'download_url'   => $package['download_url'],
					'package_sha256' => $package['package_sha256'],
				),
				$this->config->cache_ttl()
			);
		}

		if ( '' !== $package['download_url'] && '' !== $package['package_sha256'] ) {
			$this->remember(
				$this->package_cache_key( $package['download_url'] ),
				array(
					'sha256' => $package['package_sha256'],
					'slug'   => $this->config->slug(),
					'type'   => $this->config->type(),
				),
				$this->config->cache_ttl()
			);
		}

		if ( ! $force ) {
			$this->cycle[ $cache_key ] = $package;
		}

		return $package;
	}

	/**
	 * Forget cached checks and package hashes for this product.
	 *
	 * @since 1.10.0
	 *
	 * @return void
	 */
	public function clear() {
		$this->cycle = array();
		$pointer     = $this->cache->get( $this->pointer_key() );
		if ( is_array( $pointer ) && isset( $pointer['keys'] ) && is_array( $pointer['keys'] ) ) {
			foreach ( $pointer['keys'] as $key ) {
				if ( is_string( $key ) && '' !== $key ) {
					$this->cache->delete( $key );
				}
			}
		}

		$this->cache->delete( $this->pointer_key() );
	}

	/**
	 * Package URL and digest from the latest successful check.
	 *
	 * Downloads must match this URL when it is still cached, so a substituted
	 * package address is rejected even if the WordPress transient was edited.
	 *
	 * @since 1.10.0
	 *
	 * @return array{download_url:string,package_sha256:string}
	 */
	public function issued_package() {
		$issued = array(
			'download_url'   => '',
			'package_sha256' => '',
		);
		$cached = $this->cache->get( $this->issued_key() );
		if ( ! is_array( $cached ) ) {
			return $issued;
		}

		if ( isset( $cached['download_url'] ) && is_string( $cached['download_url'] ) ) {
			$issued['download_url'] = $cached['download_url'];
		}

		if ( isset( $cached['package_sha256'] ) && is_string( $cached['package_sha256'] ) && $this->is_valid_sha256( $cached['package_sha256'] ) ) {
			$issued['package_sha256'] = strtolower( $cached['package_sha256'] );
		}

		return $issued;
	}

	/**
	 * SHA-256 previously stored for a download URL issued to this product.
	 *
	 * @since 1.10.0
	 *
	 * @param string $url Download URL.
	 * @return string Lowercase hash, or an empty string when none is stored.
	 */
	public function remembered_sha256( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}

		$cached = $this->cache->get( $this->package_cache_key( $url ) );
		if ( ! is_array( $cached ) || ! isset( $cached['sha256'], $cached['slug'], $cached['type'] ) ) {
			return '';
		}

		if ( $cached['slug'] !== $this->config->slug() || $cached['type'] !== $this->config->type() ) {
			return '';
		}

		if ( ! is_string( $cached['sha256'] ) || ! $this->is_valid_sha256( $cached['sha256'] ) ) {
			return '';
		}

		return $cached['sha256'];
	}

	/**
	 * Whether a string is a lowercase or mixed-case SHA-256 hex digest.
	 *
	 * @since 1.10.0
	 *
	 * @param string $hash Hash to test.
	 * @return bool
	 */
	public function is_valid_sha256( $hash ) {
		return is_string( $hash ) && 1 === preg_match( '/^[a-f0-9]{64}$/', strtolower( $hash ) ) && 64 === strlen( $hash );
	}

	/**
	 * Compare a file to an expected SHA-256 digest.
	 *
	 * @since 1.10.0
	 *
	 * @param string $path     Local file path.
	 * @param string $expected Expected hex digest.
	 * @return bool
	 */
	public function verify_sha256_file( $path, $expected ) {
		if ( ! is_string( $path ) || ! is_string( $expected ) || ! is_readable( $path ) ) {
			return false;
		}

		$expected = strtolower( $expected );
		if ( ! $this->is_valid_sha256( $expected ) ) {
			return false;
		}

		$actual = hash_file( 'sha256', $path );
		if ( ! is_string( $actual ) || 64 !== strlen( $actual ) ) {
			return false;
		}

		return hash_equals( $expected, strtolower( $actual ) );
	}

	/**
	 * Perform the update check and normalize a trusted response.
	 *
	 * @since 1.10.0
	 *
	 * @param array  $environment    Runtime values.
	 * @param bool   $allow_insecure Whether plain HTTP package URLs are allowed.
	 * @param string $license        Resolved license key.
	 * @return array<string,mixed>|null
	 */
	private function request_package( array $environment, $allow_insecure, $license ) {
		$endpoint = $this->check_endpoint( $allow_insecure );
		if ( '' === $endpoint ) {
			return null;
		}

		$payload  = $this->request_payload( $environment, $license );
		$response = $this->http->post_json( $endpoint, $payload, $this->config->timeout(), self::USER_AGENT );
		if ( ! is_array( $response ) || ! isset( $response['code'], $response['body'] ) ) {
			return null;
		}

		if ( 200 !== (int) $response['code'] || ! is_string( $response['body'] ) ) {
			return null;
		}

		if ( strlen( $response['body'] ) > self::MAX_BODY_BYTES ) {
			return null;
		}

		$data = json_decode( $response['body'], true, 12 );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) ) {
			return null;
		}

		return $this->normalize_package( $data, $allow_insecure );
	}

	/**
	 * Build the exact v1 request body.
	 *
	 * @since 1.10.0
	 *
	 * @param array  $environment Runtime values.
	 * @param string $license     Resolved license key.
	 * @return array<string,string>
	 */
	private function request_payload( array $environment, $license ) {
		$site_url    = isset( $environment['site_url'] ) && is_string( $environment['site_url'] ) ? $environment['site_url'] : '';
		$wp_version  = isset( $environment['wp_version'] ) && is_string( $environment['wp_version'] ) ? $environment['wp_version'] : '';
		$php_version = isset( $environment['php_version'] ) && is_string( $environment['php_version'] ) ? $environment['php_version'] : '';

		$payload = array(
			'slug'        => $this->config->slug(),
			'type'        => $this->config->type(),
			'version'     => $this->config->version(),
			'wp_version'  => $this->version_token( $wp_version ),
			'php_version' => $this->version_token( $php_version ),
			'site_url'    => $this->site_url_value( $site_url ),
			'license_key' => $license,
		);

		$clean = array();
		foreach ( self::REQUEST_FIELDS as $field ) {
			$clean[ $field ] = $payload[ $field ];
		}

		return $clean;
	}

	/**
	 * Resolve the license key at request time.
	 *
	 * Callback failures become an empty key. They must not take down wp-admin,
	 * and the exception message is discarded because it may contain the key.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function resolve_license_key() {
		$key = $this->config->license_key();

		if ( is_object( $key ) || is_array( $key ) ) {
			try {
				$key = call_user_func( $key );
			} catch ( \Throwable $unused ) {
				unset( $unused );
				return '';
			}
		}

		if ( ! is_string( $key ) ) {
			return '';
		}

		$key = str_replace( array( "\r", "\n", "\0" ), '', $key );
		$key = trim( $key );
		if ( strlen( $key ) > 255 ) {
			return '';
		}

		return $key;
	}

	/**
	 * Turn a server payload into the fields this client will store.
	 *
	 * @since 1.10.0
	 *
	 * @param array $data           Decoded JSON object.
	 * @param bool  $allow_insecure Whether plain HTTP URLs are allowed.
	 * @return array<string,mixed>|null
	 */
	private function normalize_package( array $data, $allow_insecure ) {
		if ( isset( $data['slug'] ) && is_string( $data['slug'] ) && $data['slug'] !== $this->config->slug() ) {
			return null;
		}

		if ( isset( $data['type'] ) && is_string( $data['type'] ) && $data['type'] !== $this->config->type() ) {
			return null;
		}

		if ( ! isset( $data['version'] ) || ! is_string( $data['version'] ) || ! preg_match( '/^[0-9][0-9A-Za-z._+-]{0,63}$/', $data['version'] ) ) {
			return null;
		}

		$download_url = '';
		if ( isset( $data['download_url'] ) && is_string( $data['download_url'] ) && $this->remote_url_allowed( $data['download_url'], $allow_insecure ) ) {
			$download_url = $this->sanitize_url( $data['download_url'] );
			if ( ! $this->remote_url_allowed( $download_url, $allow_insecure ) ) {
				$download_url = '';
			}
		}

		$hash = '';
		if ( isset( $data['package_sha256'] ) && is_string( $data['package_sha256'] ) && $this->is_valid_sha256( $data['package_sha256'] ) ) {
			$hash = strtolower( $data['package_sha256'] );
		} elseif ( $this->config->verify_sha256() && isset( $data['package_sha256'] ) && is_string( $data['package_sha256'] ) && '' !== trim( $data['package_sha256'] ) ) {
			// A hash was provided but it is not a SHA-256 digest. Do not install that package.
			$download_url = '';
		}

		if ( '' === $download_url ) {
			$hash = '';
		}

		$homepage = '';
		if ( isset( $data['homepage'] ) && is_string( $data['homepage'] ) && $this->remote_url_allowed( $data['homepage'], $allow_insecure ) ) {
			$homepage = $this->sanitize_url( $data['homepage'] );
			if ( ! $this->remote_url_allowed( $homepage, $allow_insecure ) ) {
				$homepage = '';
			}
		}

		return array(
			'slug'           => $this->config->slug(),
			'type'           => $this->config->type(),
			'name'           => $this->single_line( $data['name'] ?? '', 200 ),
			'version'        => $data['version'],
			'requires'       => $this->version_token( is_string( $data['requires'] ?? null ) ? $data['requires'] : '' ),
			'tested'         => $this->version_token( is_string( $data['tested'] ?? null ) ? $data['tested'] : '' ),
			'requires_php'   => $this->version_token( is_string( $data['requires_php'] ?? null ) ? $data['requires_php'] : '' ),
			'last_updated'   => $this->timestamp( $data['last_updated'] ?? '' ),
			'homepage'       => $homepage,
			'download_url'   => $download_url,
			'package_sha256' => $hash,
			'sections'       => $this->sections( $data['sections'] ?? array() ),
			'icons'          => $this->url_map( $data['icons'] ?? array(), array( '1x', '2x', 'svg', 'default' ), $allow_insecure ),
			'banners'        => $this->url_map( $data['banners'] ?? array(), array( 'low', 'high' ), $allow_insecure ),
			'license'        => $this->license_state( $data['license'] ?? array() ),
		);
	}

	/**
	 * Absolute check URL, or an empty string when the server URL is not allowed.
	 *
	 * @since 1.10.0
	 *
	 * @param bool $allow_insecure Whether plain HTTP is allowed.
	 * @return string
	 */
	private function check_endpoint( $allow_insecure ) {
		$parts = $this->url_parts( $this->config->server_url(), false );
		if ( null === $parts || ! $this->scheme_allowed( $parts['scheme'], $allow_insecure ) ) {
			return '';
		}

		return $this->untrailing_slash( $this->config->server_url() ) . '/updates/check';
	}

	/**
	 * Parse a URL and reject credentials, fragments, and traversal.
	 *
	 * @since 1.10.0
	 *
	 * @param string $url         URL to parse.
	 * @param bool   $allow_query Whether a query string is allowed.
	 * @return array{scheme:string,host:string}|null
	 */
	private function url_parts( $url, $allow_query ) {
		if ( ! is_string( $url ) ) {
			return null;
		}

		$url = trim( $url );
		if ( '' === $url || strlen( $url ) > 2048 ) {
			return null;
		}

		if ( false !== strpbrk( $url, "\r\n\\" ) || str_contains( $url, '..' ) ) {
			return null;
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return null;
		}

		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) ) {
			return null;
		}

		if ( ! $allow_query && isset( $parts['query'] ) ) {
			return null;
		}

		if ( false !== strpbrk( (string) $parts['host'], ' <>#?' ) ) {
			return null;
		}

		return array(
			'scheme' => strtolower( (string) $parts['scheme'] ),
			'host'   => (string) $parts['host'],
		);
	}

	/**
	 * HTTPS is required unless local development opted in to HTTP.
	 *
	 * @since 1.10.0
	 *
	 * @param string $scheme         URL scheme.
	 * @param bool   $allow_insecure Whether plain HTTP is allowed.
	 * @return bool
	 */
	private function scheme_allowed( $scheme, $allow_insecure ) {
		if ( 'https' === $scheme ) {
			return true;
		}

		return 'http' === $scheme && $allow_insecure;
	}

	/**
	 * Pass a URL through WordPress sanitization when that API exists.
	 *
	 * @since 1.10.0
	 *
	 * @param string $url URL that already passed remote_url_allowed().
	 * @return string
	 */
	private function sanitize_url( $url ) {
		if ( function_exists( 'esc_url_raw' ) ) {
			$clean = esc_url_raw( $url );
			if ( is_string( $clean ) && '' !== $clean ) {
				return $clean;
			}

			return '';
		}

		return $url;
	}

	/**
	 * Reduce a public site URL to a credential-free http(s) URL.
	 *
	 * @since 1.10.0
	 *
	 * @param string $url Raw site URL.
	 * @return string
	 */
	private function site_url_value( $url ) {
		$url = trim( $url );
		if ( ! $this->remote_url_allowed( $url, true ) ) {
			return '';
		}

		$clean = $this->sanitize_url( $url );
		if ( ! $this->remote_url_allowed( $clean, true ) ) {
			return '';
		}

		return $this->untrailing_slash( $clean );
	}

	/**
	 * Keep a version-like token and drop anything else.
	 *
	 * @since 1.10.0
	 *
	 * @param string $value Raw version.
	 * @return string
	 */
	private function version_token( $value ) {
		$value = trim( $value );
		if ( ! preg_match( '/^[0-9][0-9A-Za-z._+-]{0,31}$/', $value ) ) {
			return '';
		}

		return $value;
	}

	/**
	 * Keep a single display line with tags removed.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Maximum length.
	 * @return string
	 */
	private function single_line( $value, $max ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = str_replace( array( "\r", "\n", "\0" ), '', $value );
		if ( function_exists( 'wp_strip_all_tags' ) ) {
			$value = wp_strip_all_tags( $value );
		}

		$value = trim( $value );
		if ( strlen( $value ) > $max ) {
			$value = substr( $value, 0, $max );
		}

		return $value;
	}

	/**
	 * Accept the server's last_updated timestamp format and nothing else.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed $value Raw timestamp.
	 * @return string
	 */
	private function timestamp( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = trim( $value );
		if ( ! preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}(?: [0-9]{2}:[0-9]{2}:[0-9]{2})?$/', $value ) ) {
			return '';
		}

		return $value;
	}

	/**
	 * Keep known HTML sections and sanitize them.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed $value Raw sections object.
	 * @return array<string,string>
	 */
	private function sections( $value ) {
		$sections = array();
		if ( ! is_array( $value ) ) {
			return $sections;
		}

		$allowed = array( 'description', 'changelog', 'installation', 'faq', 'screenshots' );
		foreach ( $allowed as $key ) {
			if ( ! isset( $value[ $key ] ) || ! is_string( $value[ $key ] ) ) {
				continue;
			}

			$html = str_replace( "\0", '', $value[ $key ] );
			if ( strlen( $html ) > 100000 ) {
				$html = substr( $html, 0, 100000 );
			}

			if ( function_exists( 'wp_kses_post' ) ) {
				$html = wp_kses_post( $html );
			}

			$sections[ $key ] = $html;
		}

		return $sections;
	}

	/**
	 * Keep an allow-list of icon or banner URLs.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed    $value          Raw map.
	 * @param string[] $allowed_keys   Accepted keys.
	 * @param bool     $allow_insecure Whether plain HTTP is allowed.
	 * @return array<string,string>
	 */
	private function url_map( $value, array $allowed_keys, $allow_insecure ) {
		$map = array();
		if ( ! is_array( $value ) ) {
			return $map;
		}

		foreach ( $allowed_keys as $key ) {
			if ( ! isset( $value[ $key ] ) || ! is_string( $value[ $key ] ) ) {
				continue;
			}

			if ( ! $this->remote_url_allowed( $value[ $key ], $allow_insecure ) ) {
				continue;
			}

			$clean = $this->sanitize_url( $value[ $key ] );
			if ( $this->remote_url_allowed( $clean, $allow_insecure ) ) {
				$map[ $key ] = $clean;
			}
		}

		return $map;
	}

	/**
	 * Normalize the optional license object. The key itself is never stored.
	 *
	 * @since 1.10.0
	 *
	 * @param mixed $value Raw license object.
	 * @return array{required:bool,status:string,tier:string,expires_at:string}
	 */
	private function license_state( $value ) {
		$license = array(
			'required'   => false,
			'status'     => '',
			'tier'       => '',
			'expires_at' => '',
		);

		if ( ! is_array( $value ) ) {
			return $license;
		}

		$license['required'] = ! empty( $value['required'] );

		if ( isset( $value['status'] ) && is_string( $value['status'] ) && preg_match( '/^[a-z0-9_-]{1,40}$/', $value['status'] ) ) {
			$license['status'] = $value['status'];
		}

		if ( isset( $value['tier'] ) && is_string( $value['tier'] ) && preg_match( '/^[A-Za-z0-9 _.-]{1,40}$/', $value['tier'] ) ) {
			$license['tier'] = trim( $value['tier'] );
		}

		$license['expires_at'] = $this->timestamp( $value['expires_at'] ?? '' );

		return $license;
	}

	/**
	 * Cache key for this product, version, server, and license.
	 *
	 * The license and site URL are hashed so neither appears in the option name.
	 *
	 * @since 1.10.0
	 *
	 * @param array  $environment Runtime values.
	 * @param string $license     Resolved license key.
	 * @return string
	 */
	private function cache_key( array $environment, $license ) {
		$site_url = isset( $environment['site_url'] ) && is_string( $environment['site_url'] ) ? $environment['site_url'] : '';
		$material = implode(
			'|',
			array(
				$this->config->scope(),
				$this->config->version(),
				$this->config->server_url(),
				hash( 'sha256', $license ),
				hash( 'sha256', $site_url ),
				! empty( $environment['allow_insecure'] ) ? '1' : '0',
				$this->config->verify_sha256() ? '1' : '0',
			)
		);

		return 'check_' . hash( 'sha256', $material );
	}

	/**
	 * Cache key for a download URL's integrity hash.
	 *
	 * @since 1.10.0
	 *
	 * @param string $url Download URL.
	 * @return string
	 */
	private function package_cache_key( $url ) {
		return 'pkg_' . hash( 'sha256', $this->config->scope() . '|' . $url );
	}

	/**
	 * Stable cache key for the package most recently issued to this product.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function issued_key() {
		return 'issued_' . hash( 'sha256', $this->config->scope() );
	}

	/**
	 * Stable pointer to every cache key written for this product.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function pointer_key() {
		return 'ptr_' . hash( 'sha256', $this->config->scope() );
	}

	/**
	 * Store a cache entry and remember the key so a force-check can delete it.
	 *
	 * @since 1.10.0
	 *
	 * @param string $key   Cache key.
	 * @param mixed  $value Cached value.
	 * @param int    $ttl   Lifetime in seconds.
	 * @return void
	 */
	private function remember( $key, $value, $ttl ) {
		$this->cache->set( $key, $value, (int) $ttl );
		$this->track_key( $key );
	}

	/**
	 * Add a key to the deletion pointer, keeping only the newest entries.
	 *
	 * @since 1.10.0
	 *
	 * @param string $key Cache key.
	 * @return void
	 */
	private function track_key( $key ) {
		$pointer = $this->cache->get( $this->pointer_key() );
		$keys    = array();

		if ( is_array( $pointer ) && isset( $pointer['keys'] ) && is_array( $pointer['keys'] ) ) {
			foreach ( $pointer['keys'] as $existing ) {
				if ( is_string( $existing ) && '' !== $existing ) {
					$keys[] = $existing;
				}
			}
		}

		$keys[] = $key;
		$keys   = array_values( array_unique( $keys ) );
		if ( count( $keys ) > 10 ) {
			$keys = array_slice( $keys, -10 );
		}

		$this->cache->set(
			$this->pointer_key(),
			array( 'keys' => $keys ),
			$this->config->cache_ttl()
		);
	}

	/**
	 * Remove trailing slashes without a WordPress helper.
	 *
	 * @since 1.10.0
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function untrailing_slash( $url ) {
		return rtrim( $url, '/' );
	}
}
