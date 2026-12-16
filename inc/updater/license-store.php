<?php
/**
 * Stored license for one Product Manager client.
 *
 * The license key is a credential. It is kept in a non-autoloaded option and
 * is never written into cache keys, query strings, or log messages.
 *
 * @package ProductManagerClientUpdater
 * @since   1.10.0
 */

namespace ProductManager\ClientUpdater\V1;

defined( 'ABSPATH' ) || defined( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING' ) || exit;

if ( class_exists( __NAMESPACE__ . '\\License_Store', false ) ) {
	return;
}

/**
 * Reads and writes the license record for one theme or plugin.
 *
 * @since 1.10.0
 */
class License_Store {
	/**
	 * Updater settings. The option name is derived from the product scope.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Create a store for one product.
	 *
	 * @since 1.10.0
	 *
	 * @param Config $config Updater settings.
	 */
	public function __construct( Config $config ) {
		$this->config = $config;
	}

	/**
	 * Option name for this product.
	 *
	 * The name is a hash of the product scope so the license key itself never
	 * appears in the options table key, and two products cannot share a row.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	public function option_name() {
		return 'pmcu_license_' . hash( 'sha256', $this->config->scope() );
	}

	/**
	 * Current record, or null when nothing valid is stored.
	 *
	 * @since 1.10.0
	 *
	 * @return array<string,mixed>|null
	 */
	public function read() {
		if ( ! function_exists( 'get_option' ) ) {
			return null;
		}

		$value = get_option( $this->option_name(), false );
		if ( ! is_array( $value ) ) {
			return null;
		}

		return $this->normalize( $value );
	}

	/**
	 * Whether this record may request updates.
	 *
	 * @since 1.10.0
	 *
	 * @param array<string,mixed>|null $record License record.
	 * @return bool
	 */
	public function grants_updates( $record ) {
		return is_array( $record )
			&& ! empty( $record['valid'] )
			&& isset( $record['key'] )
			&& is_string( $record['key'] )
			&& '' !== $record['key'];
	}

	/**
	 * Whether a valid record should be checked with the server again.
	 *
	 * The interval is at least 12 hours. A passed expiry is due immediately
	 * so a lifetime flag is not required to notice an ended license, and the
	 * check still happens only from an update check rather than on admin load.
	 *
	 * @since 1.10.0
	 *
	 * @param array<string,mixed>|null $record       License record.
	 * @param int                      $minimum_age  Requested interval in seconds.
	 * @return bool
	 */
	public function recheck_due( $record, $minimum_age ) {
		if ( ! $this->grants_updates( $record ) ) {
			return false;
		}

		$minimum_age = max( 43200, (int) $minimum_age );
		$checked     = isset( $record['checked_at'] ) ? (int) $record['checked_at'] : 0;
		if ( ( time() - $checked ) >= $minimum_age ) {
			return true;
		}

		if ( empty( $record['expires_at'] ) || ! is_string( $record['expires_at'] ) ) {
			return false;
		}

		try {
			$when = new \DateTimeImmutable( $record['expires_at'] );
		} catch ( \Exception $unused ) {
			unset( $unused );
			return false;
		}

		$now = new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) );

		return $when <= $now;
	}

	/**
	 * Persist a validation result.
	 *
	 * The option is created with autoload disabled and kept that way.
	 *
	 * @since 1.10.0
	 *
	 * @param string               $key          License key.
	 * @param array<string,mixed>  $result       Validation result.
	 * @param bool                 $update_error Whether an update check reported the failure.
	 * @return void
	 */
	public function save_result( $key, array $result, $update_error = false ) {
		$checked = isset( $result['checked_at'] ) ? (int) $result['checked_at'] : time();

		$this->write(
			array(
				'key'          => $key,
				'valid'        => ! empty( $result['valid'] ),
				'code'         => isset( $result['code'] ) ? $result['code'] : '',
				'status'       => isset( $result['status'] ) ? $result['status'] : '',
				'expires_at'   => array_key_exists( 'expires_at', $result ) ? $result['expires_at'] : null,
				'checked_at'   => $checked,
				'message'      => isset( $result['message'] ) ? $result['message'] : '',
				'update_error' => $update_error,
			)
		);
	}

	/**
	 * Mark the saved license failed because an update check said so.
	 *
	 * The key already in the option is kept so the screen can mask it.
	 *
	 * @since 1.10.0
	 *
	 * @param array<string,mixed> $result License error result.
	 * @return void
	 */
	public function record_update_error( array $result ) {
		$current = $this->read();
		$key     = is_array( $current ) && isset( $current['key'] ) && is_string( $current['key'] ) ? $current['key'] : '';
		if ( '' === $key ) {
			return;
		}

		$this->save_result( $key, $result, true );
	}

	/**
	 * Delete the stored license.
	 *
	 * @since 1.10.0
	 *
	 * @return void
	 */
	public function delete() {
		if ( function_exists( 'delete_option' ) ) {
			delete_option( $this->option_name() );
		}
	}

	/**
	 * Saved key, or an empty string.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	public function key() {
		$record = $this->read();
		if ( ! is_array( $record ) || ! isset( $record['key'] ) || ! is_string( $record['key'] ) ) {
			return '';
		}

		return $record['key'];
	}

	/**
	 * Mask a key, leaving the last four characters when it is long enough.
	 *
	 * Shorter keys are masked completely so a short secret is not revealed.
	 *
	 * @since 1.10.0
	 *
	 * @param string $key License key.
	 * @return string
	 */
	public static function mask( $key ) {
		if ( ! is_string( $key ) || strlen( $key ) <= 4 ) {
			return '********';
		}

		return '********' . substr( $key, -4 );
	}

	/**
	 * Write a normalized record without autoloading it.
	 *
	 * @since 1.10.0
	 *
	 * @param array<string,mixed> $record Raw record.
	 * @return void
	 */
	private function write( array $record ) {
		$clean = $this->normalize( $record );
		if ( null === $clean || ! function_exists( 'get_option' ) || ! function_exists( 'add_option' ) || ! function_exists( 'update_option' ) ) {
			return;
		}

		$name = $this->option_name();
		if ( false === get_option( $name, false ) ) {
			add_option( $name, $clean, '', false );
			return;
		}

		update_option( $name, $clean, false );
	}

	/**
	 * Keep a predictable record shape and drop a key that cannot be stored.
	 *
	 * @since 1.10.0
	 *
	 * @param array<string,mixed> $record Raw record.
	 * @return array<string,mixed>|null
	 */
	private function normalize( array $record ) {
		$key = isset( $record['key'] ) && is_string( $record['key'] ) ? $record['key'] : '';
		$key = str_replace( array( "\r", "\n", "\0" ), '', $key );
		$key = trim( $key );
		if ( '' === $key || strlen( $key ) > 255 ) {
			return null;
		}

		$code = '';
		if ( isset( $record['code'] ) && is_string( $record['code'] ) && preg_match( '/^[a-z0-9_]{1,80}$/', $record['code'] ) ) {
			$code = $record['code'];
		}

		$status = '';
		if ( isset( $record['status'] ) && is_string( $record['status'] ) && preg_match( '/^[a-z0-9_-]{1,40}$/', $record['status'] ) ) {
			$status = $record['status'];
		}

		$expires = null;
		if ( isset( $record['expires_at'] ) && is_string( $record['expires_at'] ) && preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$/', $record['expires_at'] ) ) {
			$expires = $record['expires_at'];
		}

		$message = isset( $record['message'] ) && is_string( $record['message'] ) ? $record['message'] : '';
		if ( function_exists( 'wp_strip_all_tags' ) ) {
			$message = wp_strip_all_tags( $message );
		}
		$message = str_replace( array( "\r", "\n", "\0", $key ), array( '', '', '', '********' ), $message );
		$message = trim( $message );
		if ( strlen( $message ) > 300 ) {
			$message = substr( $message, 0, 300 );
		}

		$checked = isset( $record['checked_at'] ) ? (int) $record['checked_at'] : 0;
		if ( $checked < 0 ) {
			$checked = 0;
		}

		return array(
			'key'          => $key,
			'valid'        => ! empty( $record['valid'] ),
			'code'         => $code,
			'status'       => $status,
			'expires_at'   => $expires,
			'checked_at'   => $checked,
			'message'      => $message,
			'update_error' => ! empty( $record['update_error'] ) && empty( $record['valid'] ),
		);
	}
}
