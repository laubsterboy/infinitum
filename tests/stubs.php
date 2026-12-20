<?php
/**
 * WordPress stand-ins used by Infinitum integration tests.
 *
 * @package Infinitum
 */

$GLOBALS['infinitum_boot_root'] = isset( $infinitum_boot_root ) && is_string( $infinitum_boot_root )
	? $infinitum_boot_root
	: dirname( __DIR__ );

/**
 * Minimal WP_Error.
 */
class WP_Error {
	/**
	 * Error messages keyed by code.
	 *
	 * @var array<string, string[]>
	 */
	public $errors = array();

	/**
	 * Store one error.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param mixed  $data    Unused error data.
	 */
	public function __construct( $code = '', $message = '', $data = '' ) {
		unset( $data );

		if ( '' !== $code ) {
			$this->errors[ $code ][] = $message;
		}
	}

	/**
	 * First error code.
	 *
	 * @return string
	 */
	public function get_error_code() {
		$codes = array_keys( $this->errors );

		return $codes ? (string) $codes[0] : '';
	}
}

/**
 * Theme object returned by the wp_get_theme stub.
 */
class Infinitum_Test_Theme {
	/**
	 * Whether the theme exists.
	 *
	 * @return bool
	 */
	public function exists() {
		return true;
	}

	/**
	 * Theme header value.
	 *
	 * @param string $header Header name.
	 * @return string
	 */
	public function get( $header ) {
		if ( 'Version' === $header ) {
			return '0.0.0-infinitum';
		}

		return '';
	}

	/**
	 * Theme directory slug.
	 *
	 * @return string
	 */
	public function get_stylesheet() {
		return 'infinitum';
	}
}

/**
 * Whether a value is a WP_Error.
 *
 * @param mixed $thing Value to test.
 * @return bool
 */
function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

/**
 * JSON encode helper.
 *
 * @param mixed $data    Value to encode.
 * @param int   $options Bitmask.
 * @param int   $depth   Depth.
 * @return string|false
 */
function wp_json_encode( $data, $options = 0, $depth = 512 ) {
	return json_encode( $data, $options, $depth );
}

/**
 * URL parser.
 *
 * @param string $url       URL.
 * @param int    $component Component to return.
 * @return mixed
 */
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}

/**
 * Record a POST and return the scripted response.
 *
 * @param string $url  URL.
 * @param array  $args Request arguments.
 * @return mixed
 */
function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['infinitum_test_http_requests'][] = array(
		'url'  => $url,
		'args' => $args,
	);

	if ( isset( $GLOBALS['infinitum_test_http_handler'] ) && is_callable( $GLOBALS['infinitum_test_http_handler'] ) ) {
		return call_user_func( $GLOBALS['infinitum_test_http_handler'], $url, $args );
	}

	return array(
		'response' => array( 'code' => 200 ),
		'body'     => '{}',
	);
}

/**
 * Response status code.
 *
 * @param array $response Response.
 * @return int
 */
function wp_remote_retrieve_response_code( $response ) {
	return isset( $response['response']['code'] ) ? (int) $response['response']['code'] : 0;
}

/**
 * Response body.
 *
 * @param array $response Response.
 * @return string
 */
function wp_remote_retrieve_body( $response ) {
	return isset( $response['body'] ) && is_string( $response['body'] ) ? $response['body'] : '';
}

/**
 * Return a scripted filter value, otherwise the current value.
 *
 * @param string $hook  Hook name.
 * @param mixed  $value Current value.
 * @return mixed
 */
function apply_filters( $hook, $value ) {
	if ( isset( $GLOBALS['infinitum_test_filters'] ) && is_array( $GLOBALS['infinitum_test_filters'] ) && array_key_exists( $hook, $GLOBALS['infinitum_test_filters'] ) ) {
		return $GLOBALS['infinitum_test_filters'][ $hook ];
	}

	return $value;
}

/**
 * Translate by returning the source string.
 *
 * @param string $text   Text.
 * @param string $domain Text domain.
 * @return string
 */
function __( $text, $domain = 'default' ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionDoubleUnderscore
	unset( $domain );

	return $text;
}

/**
 * URL sanitizer that keeps the test URL intact.
 *
 * @param string $url URL.
 * @return string
 */
function esc_url_raw( $url ) {
	return $url;
}

/**
 * Record HTML passed to kses and strip script elements.
 *
 * @param string $html HTML.
 * @return string
 */
function wp_kses_post( $html ) {
	$GLOBALS['infinitum_test_kses'][] = $html;

	return preg_replace( '/<script\b[^>]*>.*?<\/script>/is', '', $html );
}

/**
 * Strip tags.
 *
 * @param string $text Text.
 * @return string
 */
function wp_strip_all_tags( $text ) {
	return trim( strip_tags( $text ) );
}

/**
 * Site transient getter.
 *
 * @param string $key Key.
 * @return mixed
 */
function get_site_transient( $key ) {
	return $GLOBALS['infinitum_test_site_transients'][ $key ] ?? false;
}

/**
 * Site transient setter.
 *
 * @param string $key   Key.
 * @param mixed  $value Value.
 * @param int    $ttl   Lifetime.
 * @return bool
 */
function set_site_transient( $key, $value, $ttl = 0 ) {
	$GLOBALS['infinitum_test_site_transients'][ $key ]     = $value;
	$GLOBALS['infinitum_test_site_transient_ttls'][ $key ] = (int) $ttl;

	return true;
}

/**
 * Site transient deleter.
 *
 * @param string $key Key.
 * @return bool
 */
function delete_site_transient( $key ) {
	unset( $GLOBALS['infinitum_test_site_transients'][ $key ], $GLOBALS['infinitum_test_site_transient_ttls'][ $key ] );

	return true;
}

/**
 * Public site URL.
 *
 * @return string
 */
function site_url() {
	return 'https://customer-site.com';
}

/**
 * WordPress version.
 *
 * @param string $show Field.
 * @return string
 */
function get_bloginfo( $show = '' ) {
	unset( $show );

	return '6.7';
}

/**
 * Parent theme directory.
 *
 * @return string
 */
function get_template() {
	return 'infinitum';
}

/**
 * Theme object.
 *
 * @param string|null $stylesheet Stylesheet slug.
 * @return Infinitum_Test_Theme
 */
function wp_get_theme( $stylesheet = null ) {
	unset( $stylesheet );

	return new Infinitum_Test_Theme();
}

/**
 * Whether WordPress is installing.
 *
 * @return bool
 */
function wp_installing() {
	return ! empty( $GLOBALS['infinitum_test_installing'] );
}

/**
 * Record a hook.
 *
 * @param string $hook     Hook name.
 * @param mixed  $callback Callback.
 * @param int    $priority Priority.
 * @param int    $args     Accepted argument count.
 * @return void
 */
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['infinitum_test_hooks'][] = array( 'filter', $hook, $priority, $args );
	unset( $callback );
}

/**
 * Record a hook.
 *
 * @param string $hook     Hook name.
 * @param mixed  $callback Callback.
 * @param int    $priority Priority.
 * @param int    $args     Accepted argument count.
 * @return void
 */
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['infinitum_test_hooks'][]                   = array( 'action', $hook, $priority, $args );
	$GLOBALS['infinitum_test_hook_callbacks'][ $hook ][] = $callback;
}

/**
 * Call callbacks recorded by add_action().
 *
 * @param string $hook Hook name.
 * @param mixed  ...$args Arguments.
 * @return void
 */
function do_action( $hook, ...$args ) {
	$GLOBALS['infinitum_test_did_action'][ $hook ] = ( $GLOBALS['infinitum_test_did_action'][ $hook ] ?? 0 ) + 1;

	if ( empty( $GLOBALS['infinitum_test_hook_callbacks'][ $hook ] ) || ! is_array( $GLOBALS['infinitum_test_hook_callbacks'][ $hook ] ) ) {
		return;
	}

	foreach ( $GLOBALS['infinitum_test_hook_callbacks'][ $hook ] as $callback ) {
		call_user_func_array( $callback, $args );
	}
}

/**
 * How many times a hook has fired.
 *
 * @param string $hook Hook name.
 * @return int
 */
function did_action( $hook ) {
	return isset( $GLOBALS['infinitum_test_did_action'][ $hook ] ) ? (int) $GLOBALS['infinitum_test_did_action'][ $hook ] : 0;
}

/**
 * Parent theme directory.
 *
 * @return string
 */
function get_template_directory() {
	return isset( $GLOBALS['infinitum_boot_root'] ) && is_string( $GLOBALS['infinitum_boot_root'] )
		? $GLOBALS['infinitum_boot_root']
		: dirname( __DIR__ );
}

/**
 * Parent theme directory URI.
 *
 * @return string
 */
function get_template_directory_uri() {
	return 'https://customer-site.com/wp-content/themes/infinitum';
}

/**
 * Path inside the parent theme.
 *
 * @param string $file Relative file.
 * @return string
 */
function get_theme_file_path( $file = '' ) {
	$root = get_template_directory();
	if ( ! is_string( $file ) || '' === $file ) {
		return $root;
	}

	return $root . '/' . ltrim( $file, '/' );
}

/**
 * Trailing slash helper.
 *
 * @param string $value Path or URL.
 * @return string
 */
function trailingslashit( $value ) {
	return rtrim( (string) $value, '/\\' ) . '/';
}

/**
 * Return a scripted download path.
 *
 * @param string $url     Package URL.
 * @param int    $timeout Timeout.
 * @return mixed
 */
function download_url( $url, $timeout = 300 ) {
	$GLOBALS['infinitum_test_downloads'][] = array(
		'url'     => $url,
		'timeout' => $timeout,
	);

	return $GLOBALS['infinitum_test_download_result'] ?? '';
}

/**
 * Delete a downloaded file.
 *
 * @param string $file Path.
 * @return void
 */
function wp_delete_file( $file ) {
	$GLOBALS['infinitum_test_deleted_files'][] = $file;
	if ( is_string( $file ) && file_exists( $file ) ) {
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
	}
}

/**
 * Public home URL. License and update checks send this hostname.
 *
 * @param string $path   Optional path.
 * @param string $scheme Unused scheme.
 * @return string
 */
function home_url( $path = '', $scheme = null ) {
	unset( $scheme );

	$base = 'https://customer-site.com';
	if ( ! is_string( $path ) || '' === $path ) {
		return $base;
	}

	return $base . '/' . ltrim( $path, '/' );
}

/**
 * Admin URL.
 *
 * @param string $path   Admin path.
 * @param string $scheme Unused scheme.
 * @return string
 */
function admin_url( $path = '', $scheme = 'admin' ) {
	unset( $scheme );

	return 'https://customer-site.com/wp-admin/' . ltrim( (string) $path, '/' );
}

/**
 * Escape HTML.
 *
 * @param string $text Text.
 * @return string
 */
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Escape an attribute.
 *
 * @param string $text Text.
 * @return string
 */
function esc_attr( $text ) {
	return esc_html( $text );
}

/**
 * Escape a URL for HTML.
 *
 * @param string $url URL.
 * @return string
 */
function esc_url( $url ) {
	return is_string( $url ) ? $url : '';
}

/**
 * Remove slashes from request input.
 *
 * @param mixed $value Value.
 * @return mixed
 */
function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}

/**
 * Sanitize a single line of text.
 *
 * @param string $str Text.
 * @return string
 */
function sanitize_text_field( $str ) {
	if ( ! is_string( $str ) ) {
		return '';
	}

	$str = wp_strip_all_tags( $str );
	$str = preg_replace( '/[\r\n\t ]+/', ' ', $str );

	return trim( (string) $str );
}

/**
 * Sanitize a key.
 *
 * @param string $key Key.
 * @return string
 */
function sanitize_key( $key ) {
	$key = strtolower( (string) $key );

	return (string) preg_replace( '/[^a-z0-9_\-]/', '', $key );
}

/**
 * Capability check. Tests deny a cap by setting infinitum_test_caps.
 *
 * @param string $cap Capability.
 * @return bool
 */
function current_user_can( $cap ) {
	if ( isset( $GLOBALS['infinitum_test_caps'][ $cap ] ) ) {
		return (bool) $GLOBALS['infinitum_test_caps'][ $cap ];
	}

	return true;
}

/**
 * Predictable nonce for tests.
 *
 * @param string|int $action Action.
 * @return string
 */
function wp_create_nonce( $action = -1 ) {
	return 'nonce-' . (string) $action;
}

/**
 * Verify a test nonce.
 *
 * @param string     $nonce  Nonce.
 * @param string|int $action Action.
 * @return bool
 */
function wp_verify_nonce( $nonce, $action = -1 ) {
	$expected = wp_create_nonce( $action );

	return is_string( $nonce ) && hash_equals( $expected, $nonce );
}

/**
 * Print a nonce field.
 *
 * @param string|int $action  Action.
 * @param string     $name    Field name.
 * @param bool       $referer Unused.
 * @param bool       $display Whether to echo.
 * @return string
 */
function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) {
	unset( $referer );

	$html = '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '" />';
	if ( $display ) {
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	return $html;
}

/**
 * Add a nonce to a URL.
 *
 * @param string     $url    URL.
 * @param string|int $action Action.
 * @return string
 */
function wp_nonce_url( $url, $action = -1 ) {
	$separator = str_contains( (string) $url, '?' ) ? '&' : '?';

	return (string) $url . $separator . '_wpnonce=' . rawurlencode( wp_create_nonce( $action ) );
}

/**
 * Record a redirect instead of sending one.
 *
 * @param string $location Location.
 * @param int    $status   Unused.
 * @param string $by       Unused.
 * @return bool
 */
function wp_safe_redirect( $location, $status = 302, $by = 'WordPress' ) {
	unset( $status, $by );

	$GLOBALS['infinitum_test_redirects'][] = $location;

	return true;
}

/**
 * Accept only admin URLs on the test site.
 *
 * @param string $location Location.
 * @param string $fallback Fallback.
 * @return string
 */
function wp_validate_redirect( $location, $fallback = '' ) {
	if ( ! is_string( $location ) || ! str_starts_with( $location, 'https://customer-site.com/wp-admin/' ) ) {
		return $fallback;
	}

	if ( false !== strpbrk( $location, "\r\n" ) ) {
		return $fallback;
	}

	return $location;
}

/**
 * Append query arguments.
 *
 * @param string|array<string,mixed> $key   Argument name or map.
 * @param mixed                      $value Value, or the URL when $key is an array.
 * @param string|false               $url   URL.
 * @return string
 */
function add_query_arg( $key, $value = false, $url = false ) {
	if ( is_array( $key ) ) {
		$args = $key;
		$url  = is_string( $value ) ? $value : '';
	} else {
		$args = array( (string) $key => $value );
		$url  = is_string( $url ) ? $url : '';
	}

	if ( '' === $url ) {
		$url = 'https://customer-site.com/wp-admin/';
	}

	foreach ( $args as $name => $arg ) {
		$url .= ( str_contains( $url, '?' ) ? '&' : '?' ) . rawurlencode( (string) $name ) . '=' . rawurlencode( (string) $arg );
	}

	return $url;
}

/**
 * Read an option.
 *
 * @param string $option  Option name.
 * @param mixed  $default Default.
 * @return mixed
 */
function get_option( $option, $default = false ) {
	if ( isset( $GLOBALS['infinitum_test_options'][ $option ] ) ) {
		return $GLOBALS['infinitum_test_options'][ $option ]['value'];
	}

	return $default;
}

/**
 * Add an option and record whether it autoloads.
 *
 * @param string $option    Option name.
 * @param mixed  $value     Value.
 * @param string $deprecated Unused.
 * @param mixed  $autoload  Autoload flag.
 * @return bool
 */
function add_option( $option, $value = '', $deprecated = '', $autoload = 'yes' ) {
	unset( $deprecated );

	if ( isset( $GLOBALS['infinitum_test_options'][ $option ] ) ) {
		return false;
	}

	$GLOBALS['infinitum_test_options'][ $option ] = array(
		'value'    => $value,
		'autoload' => $autoload,
	);

	return true;
}

/**
 * Update an option, creating it when missing.
 *
 * @param string $option   Option name.
 * @param mixed  $value    Value.
 * @param mixed  $autoload Autoload flag.
 * @return bool
 */
function update_option( $option, $value, $autoload = null ) {
	if ( ! isset( $GLOBALS['infinitum_test_options'][ $option ] ) ) {
		return add_option( $option, $value, '', null === $autoload ? 'yes' : $autoload );
	}

	$GLOBALS['infinitum_test_options'][ $option ]['value'] = $value;
	if ( null !== $autoload ) {
		$GLOBALS['infinitum_test_options'][ $option ]['autoload'] = $autoload;
	}

	return true;
}

/**
 * Delete an option.
 *
 * @param string $option Option name.
 * @return bool
 */
function delete_option( $option ) {
	unset( $GLOBALS['infinitum_test_options'][ $option ] );

	return true;
}

/**
 * Store a transient.
 *
 * @param string $key   Key.
 * @param mixed  $value Value.
 * @param int    $ttl   Lifetime.
 * @return bool
 */
function set_transient( $key, $value, $ttl = 0 ) {
	unset( $ttl );

	$GLOBALS['infinitum_test_transients'][ $key ] = $value;

	return true;
}

/**
 * Read a transient.
 *
 * @param string $key Key.
 * @return mixed
 */
function get_transient( $key ) {
	return $GLOBALS['infinitum_test_transients'][ $key ] ?? false;
}

/**
 * Delete a transient.
 *
 * @param string $key Key.
 * @return bool
 */
function delete_transient( $key ) {
	unset( $GLOBALS['infinitum_test_transients'][ $key ] );

	return true;
}

/**
 * Current user.
 *
 * @return int
 */
function get_current_user_id() {
	return 1;
}

/**
 * Read user meta.
 *
 * @param int    $user_id User ID.
 * @param string $key     Meta key.
 * @param bool   $single  Unused.
 * @return mixed
 */
function get_user_meta( $user_id, $key, $single = false ) {
	unset( $single );

	return $GLOBALS['infinitum_test_user_meta'][ $user_id ][ $key ] ?? '';
}

/**
 * Write user meta.
 *
 * @param int    $user_id User ID.
 * @param string $key     Meta key.
 * @param mixed  $value   Value.
 * @return bool
 */
function update_user_meta( $user_id, $key, $value ) {
	$GLOBALS['infinitum_test_user_meta'][ $user_id ][ $key ] = $value;

	return true;
}

/**
 * Record an Appearance submenu page.
 *
 * @param string   $page_title Page title.
 * @param string   $menu_title Menu title.
 * @param string   $capability Capability.
 * @param string   $menu_slug  Slug.
 * @param callable $callback   Unused callback.
 * @return string
 */
function add_theme_page( $page_title, $menu_title, $capability, $menu_slug, $callback = '' ) {
	unset( $callback );

	$GLOBALS['infinitum_test_admin_pages'][] = array(
		'parent'     => 'themes.php',
		'page_title' => $page_title,
		'menu_title' => $menu_title,
		'capability' => $capability,
		'menu_slug'  => $menu_slug,
	);

	return $menu_slug;
}

/**
 * Record a Settings submenu page.
 *
 * @param string   $page_title Page title.
 * @param string   $menu_title Menu title.
 * @param string   $capability Capability.
 * @param string   $menu_slug  Slug.
 * @param callable $callback   Unused callback.
 * @return string
 */
function add_options_page( $page_title, $menu_title, $capability, $menu_slug, $callback = '' ) {
	unset( $callback );

	$GLOBALS['infinitum_test_admin_pages'][] = array(
		'parent'     => 'options-general.php',
		'page_title' => $page_title,
		'menu_title' => $menu_title,
		'capability' => $capability,
		'menu_slug'  => $menu_slug,
	);

	return $menu_slug;
}
