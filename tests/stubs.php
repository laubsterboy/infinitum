<?php
/**
 * WordPress stand-ins used by updater unit tests.
 *
 * @package Infinitum
 */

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
	$GLOBALS['infinitum_test_hooks'][] = array( 'action', $hook, $priority, $args );
	unset( $callback );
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
