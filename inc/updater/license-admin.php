<?php
/**
 * License screen for the Product Manager client updater.
 *
 * The same form is used on the product's Updates screen and, when
 * license_page is false, from the {hook_prefix}_license_form action.
 *
 * @package ProductManagerClientUpdater
 * @since   1.10.0
 */

namespace ProductManager\ClientUpdater\V1;

defined( 'ABSPATH' ) || defined( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING' ) || exit;

if ( class_exists( __NAMESPACE__ . '\\License_Admin', false ) ) {
	return;
}

/**
 * Saves, removes, and explains a license without loading it on every screen.
 *
 * Remote calls run only when an administrator submits the form. Rendering and
 * the admin notice read the stored record.
 *
 * @since 1.10.0
 */
class License_Admin {
	/**
	 * Updater settings.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Update and license HTTP client.
	 *
	 * @var Update_Client
	 */
	private $client;

	/**
	 * Stored license.
	 *
	 * @var License_Store
	 */
	private $licenses;

	/**
	 * Optional source of site URL and the insecure-URL flag.
	 *
	 * @var callable|null
	 */
	private $environment_provider;

	/**
	 * Whether admin hooks have been added.
	 *
	 * @var bool
	 */
	private $registered = false;

	/**
	 * Result message for the current request, before it is stored.
	 *
	 * @var string
	 */
	private $flash = '';

	/**
	 * Create the license screen.
	 *
	 * @since 1.10.0
	 *
	 * @param Config        $config                 Updater settings.
	 * @param Update_Client $client                 HTTP client.
	 * @param License_Store $licenses               License storage.
	 * @param callable|null $environment_provider   Callback returning environment values.
	 */
	public function __construct( Config $config, Update_Client $client, License_Store $licenses, $environment_provider = null ) {
		$this->config   = $config;
		$this->client   = $client;
		$this->licenses = $licenses;

		if ( is_callable( $environment_provider ) && ! is_string( $environment_provider ) ) {
			$this->environment_provider = $environment_provider;
		}
	}

	/**
	 * Register the form action, the save handler, and the optional admin page.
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

		$hook = $this->config->license_form_hook();
		if ( '' !== $hook ) {
			add_action( $hook, array( $this, 'render_form' ) );
		}

		add_action( 'admin_post_' . $this->post_action(), array( $this, 'handle_post' ) );
		add_action( 'admin_post_' . $this->dismiss_action(), array( $this, 'handle_dismiss' ) );
		add_action( 'admin_notices', array( $this, 'render_notice' ) );

		if ( $this->config->license_page() ) {
			add_action( 'admin_menu', array( $this, 'register_menu' ) );
		}
	}

	/**
	 * Add the Updates submenu.
	 *
	 * Themes use Appearance. Plugins use Settings. Both require manage_options
	 * because the license key is a site credential.
	 *
	 * @since 1.10.0
	 *
	 * @return void
	 */
	public function register_menu() {
		$title = $this->page_title();
		$slug  = $this->page_slug();

		if ( Config::TYPE_PLUGIN === $this->config->type() && function_exists( 'add_options_page' ) ) {
			add_options_page( $title, $title, 'manage_options', $slug, array( $this, 'render_page' ) );
			return;
		}

		if ( function_exists( 'add_theme_page' ) ) {
			add_theme_page( $title, $title, 'manage_options', $slug, array( $this, 'render_page' ) );
		}
	}

	/**
	 * Render the Updates admin page.
	 *
	 * @since 1.10.0
	 *
	 * @return void
	 */
	public function render_page() {
		echo '<div class="wrap">';
		echo '<h1>' . esc_html( $this->page_title() ) . '</h1>';
		$this->render_form();
		echo '</div>';
	}

	/**
	 * Render the license form.
	 *
	 * Hooked to `{hook_prefix}_license_form` (or `{slug}_updater_license_form`
	 * when no prefix is set) so a product can place the form on its own screen.
	 *
	 * @since 1.10.0
	 *
	 * @return void
	 */
	public function render_form() {
		try {
			$this->output_form();
		} catch ( \Throwable $unused ) {
			unset( $unused );
			echo '<div role="alert"><p>';
			echo esc_html( $this->t( 'The license form could not be displayed. Please try again.' ) );
			echo '</p></div>';
		}
	}

	/**
	 * Show a dismissible notice after an update check rejects the license.
	 *
	 * The notice only reads the stored record. It does not call the store.
	 *
	 * @since 1.10.0
	 *
	 * @return void
	 */
	public function render_notice() {
		try {
			$this->output_notice();
		} catch ( \Throwable $unused ) {
			unset( $unused );
		}
	}

	/**
	 * Save or remove the license.
	 *
	 * Runs from admin-post.php, so a normal admin page load does not reach it.
	 *
	 * @since 1.10.0
	 *
	 * @return void
	 */
	public function handle_post() {
		try {
			$this->process_post();
		} catch ( \Throwable $unused ) {
			unset( $unused );
			$this->finish( '', $this->t( 'The license server could not be reached. Please try again.' ) );
		}
	}

	/**
	 * Remember that this user dismissed the current license notice.
	 *
	 * @since 1.10.0
	 *
	 * @return void
	 */
	public function handle_dismiss() {
		if ( ! $this->user_can() ) {
			$this->finish( $this->admin_home(), '' );
			return;
		}

		$nonce = $this->query_text( '_wpnonce' );
		if ( ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( $nonce, $this->dismiss_nonce() ) ) {
			$this->finish( $this->admin_home(), $this->t( 'The link you followed has expired. Please try again.' ) );
			return;
		}

		$record  = $this->licenses->read();
		$checked = is_array( $record ) && isset( $record['checked_at'] ) ? (int) $record['checked_at'] : time();
		if ( function_exists( 'update_user_meta' ) && function_exists( 'get_current_user_id' ) ) {
			update_user_meta( get_current_user_id(), $this->dismiss_meta_key(), (string) $checked );
		}

		$this->finish( $this->admin_home(), '' );
	}

	/**
	 * Print the form, the masked key, and the latest result.
	 *
	 * @since 1.10.0
	 *
	 * @return void
	 */
	private function output_form() {
		if ( ! $this->user_can() ) {
			echo '<p>' . esc_html( $this->t( 'You do not have permission to manage this license.' ) ) . '</p>';
			return;
		}

		$record  = $this->licenses->read();
		$flash   = $this->pull_flash();
		$view    = $this->query_text( 'pmcu_license_view' );
		$has_key = is_array( $record ) && isset( $record['key'] ) && is_string( $record['key'] ) && '' !== $record['key'];
		$editing = ! $has_key || 'edit' === $view;

		echo '<div id="pmcu-license-status" role="status" aria-live="polite" aria-atomic="true">';
		if ( '' !== $flash ) {
			echo '<p>' . esc_html( $flash ) . '</p>';
		} elseif ( is_array( $record ) && ! empty( $record['valid'] ) ) {
			echo '<p>' . esc_html( $this->t( 'Updates are enabled.' ) ) . '</p>';
		} elseif ( is_array( $record ) && isset( $record['message'] ) && is_string( $record['message'] ) && '' !== $record['message'] ) {
			echo '<p>' . esc_html( $record['message'] ) . '</p>';
		}

		$expiry = $this->expiry_text( $record );
		if ( '' !== $expiry ) {
			echo '<p>' . esc_html( $expiry ) . '</p>';
		}
		echo '</div>';

		if ( $has_key && ! $editing ) {
			$this->output_saved_key( $record );
			return;
		}

		$this->output_key_field( $has_key ? $record : null );
	}

	/**
	 * Show the masked key with Change and Remove actions.
	 *
	 * @since 1.10.0
	 *
	 * @param array<string,mixed> $record License record.
	 * @return void
	 */
	private function output_saved_key( array $record ) {
		$masked = License_Store::mask( isset( $record['key'] ) && is_string( $record['key'] ) ? $record['key'] : '' );
		$label  = 'pmcu-license-mask-' . $this->page_slug();

		echo '<p><span id="' . esc_attr( $label ) . '">' . esc_html( $this->t( 'License key' ) ) . '</span> ';
		echo '<span aria-labelledby="' . esc_attr( $label ) . '">' . esc_html( $masked ) . '</span></p>';
		echo '<p>';
		echo '<a href="' . esc_url( $this->view_url( 'edit' ) ) . '">' . esc_html( $this->t( 'Change' ) ) . '</a> ';
		echo '</p>';

		echo '<form method="post" action="' . esc_url( $this->post_url() ) . '">';
		$this->hidden_controls( 'remove' );
		echo '<p><button type="submit" class="button button-secondary">' . esc_html( $this->t( 'Remove' ) ) . '</button></p>';
		echo '</form>';
	}

	/**
	 * Show the license key field.
	 *
	 * The current key is not placed in the value attribute.
	 *
	 * @since 1.10.0
	 *
	 * @param array<string,mixed>|null $record License record when one is already saved.
	 * @return void
	 */
	private function output_key_field( $record ) {
		$field = 'pmcu-license-key-' . $this->page_slug();
		$hint  = $field . '-hint';

		if ( is_array( $record ) ) {
			$masked = License_Store::mask( isset( $record['key'] ) && is_string( $record['key'] ) ? $record['key'] : '' );
			echo '<p>' . esc_html( $this->t( 'Current key' ) ) . ' ' . esc_html( $masked ) . '</p>';
		}

		echo '<form method="post" action="' . esc_url( $this->post_url() ) . '">';
		$this->hidden_controls( 'save' );
		echo '<p><label for="' . esc_attr( $field ) . '">' . esc_html( $this->t( 'License key' ) ) . '</label><br />';
		echo '<input type="text" class="regular-text" name="pmcu_license_key" id="' . esc_attr( $field ) . '"';
		echo ' autocomplete="off" spellcheck="false" autocapitalize="off" maxlength="255" required="required"';
		echo ' aria-describedby="' . esc_attr( $hint ) . '" /></p>';
		echo '<p id="' . esc_attr( $hint ) . '" class="description">';
		echo esc_html( $this->t( 'The key is stored on this site and is only sent to the update server with license and update checks.' ) );
		echo '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html( $this->t( 'Save' ) ) . '</button>';
		if ( is_array( $record ) ) {
			echo ' <a href="' . esc_url( $this->form_url() ) . '">' . esc_html( $this->t( 'Cancel' ) ) . '</a>';
		}
		echo '</p></form>';
	}

	/**
	 * Hidden fields shared by the save and remove forms.
	 *
	 * @since 1.10.0
	 *
	 * @param string $action `save` or `remove`.
	 * @return void
	 */
	private function hidden_controls( $action ) {
		echo '<input type="hidden" name="action" value="' . esc_attr( $this->post_action() ) . '" />';
		echo '<input type="hidden" name="pmcu_license_action" value="' . esc_attr( $action ) . '" />';
		echo '<input type="hidden" name="pmcu_license_redirect" value="' . esc_url( $this->form_url() ) . '" />';
		if ( function_exists( 'wp_nonce_field' ) ) {
			wp_nonce_field( $this->nonce_action() );
		}
	}

	/**
	 * Print the update-check license notice.
	 *
	 * @since 1.10.0
	 *
	 * @return void
	 */
	private function output_notice() {
		if ( ! $this->user_can() ) {
			return;
		}

		$record = $this->licenses->read();
		if ( ! is_array( $record ) || empty( $record['update_error'] ) ) {
			return;
		}

		$page = $this->query_text( 'page' );
		if ( $this->config->license_page() && $page === $this->page_slug() ) {
			return;
		}

		$checked = isset( $record['checked_at'] ) ? (int) $record['checked_at'] : 0;
		if ( $this->notice_dismissed( $checked ) ) {
			return;
		}

		$message = isset( $record['message'] ) && is_string( $record['message'] ) && '' !== $record['message']
			? $record['message']
			: $this->t( 'Updates are paused until the license is valid.' );

		echo '<div class="notice notice-error is-dismissible" role="alert" aria-live="polite">';
		echo '<p>' . esc_html( $message );
		if ( $this->config->license_page() ) {
			echo ' <a href="' . esc_url( $this->page_url() ) . '">' . esc_html( $this->t( 'Update license' ) ) . '</a>';
		}
		echo ' <a href="' . esc_url( $this->dismiss_url() ) . '">' . esc_html( $this->t( 'Dismiss' ) ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Validate a posted key, or deactivate and delete the saved one.
	 *
	 * @since 1.10.0
	 *
	 * @return void
	 */
	private function process_post() {
		if ( ! $this->user_can() ) {
			$this->finish( '', $this->t( 'You do not have permission to manage this license.' ) );
			return;
		}

		$nonce = $this->post_text( '_wpnonce' );
		if ( ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( $nonce, $this->nonce_action() ) ) {
			$this->finish( '', $this->t( 'The link you followed has expired. Please try again.' ) );
			return;
		}

		$action   = $this->post_text( 'pmcu_license_action' );
		$redirect = $this->post_url_value( 'pmcu_license_redirect' );

		if ( 'remove' === $action ) {
			$this->remove_license( $redirect );
			return;
		}

		if ( 'save' !== $action ) {
			$this->finish( $redirect, '' );
			return;
		}

		$this->save_license( $this->post_key(), $redirect );
	}

	/**
	 * Validate the submitted key and store the server's answer.
	 *
	 * A timeout leaves the previous record in place.
	 *
	 * @since 1.10.0
	 *
	 * @param string $key      Sanitized license key.
	 * @param string $redirect Posted return URL.
	 * @return void
	 */
	private function save_license( $key, $redirect ) {
		if ( '' === $key ) {
			$this->finish( $redirect, $this->t( 'Enter a license key.' ) );
			return;
		}

		$result = $this->client->validate_license( $key, $this->environment() );
		if ( isset( $result['code'] ) && 'insecure_url' === $result['code'] ) {
			$this->finish( $redirect, $this->t( 'The license server must use HTTPS.' ) );
			return;
		}

		if ( empty( $result['answered'] ) ) {
			$this->finish( $redirect, $this->t( 'The license server could not be reached. Please try again.' ) );
			return;
		}

		$this->licenses->save_result( $key, $result, false );
		$this->client->clear();

		if ( ! empty( $result['valid'] ) ) {
			$this->finish( $redirect, $this->t( 'Saved. Updates are enabled.' ) );
			return;
		}

		$message = isset( $result['message'] ) && is_string( $result['message'] ) && '' !== $result['message']
			? $result['message']
			: $this->t( 'The license could not be verified.' );
		$this->finish( $redirect, $message );
	}

	/**
	 * Ask the server to free this site, then delete the local record.
	 *
	 * The local record is removed even when the server cannot be reached.
	 *
	 * @since 1.10.0
	 *
	 * @param string $redirect Posted return URL.
	 * @return void
	 */
	private function remove_license( $redirect ) {
		$key    = $this->licenses->key();
		$result = array(
			'answered'    => false,
			'deactivated' => false,
		);

		try {
			if ( '' !== $key ) {
				$result = $this->client->deactivate_license( $key, $this->environment() );
			} else {
				$result['deactivated'] = true;
			}
		} catch ( \Throwable $unused ) {
			unset( $unused );
		}

		$this->licenses->delete();
		$this->client->clear();

		if ( ! empty( $result['deactivated'] ) ) {
			$this->finish( $redirect, $this->t( 'License removed.' ) );
			return;
		}

		if ( isset( $result['code'] ) && 'insecure_url' === $result['code'] ) {
			$this->finish( $redirect, $this->t( 'License removed from this site. The license server must use HTTPS, so this site may still be using a license slot.' ) );
			return;
		}

		if ( empty( $result['answered'] ) ) {
			$this->finish( $redirect, $this->t( 'License removed from this site. The store could not be reached, so this site may still be using a license slot.' ) );
			return;
		}

		$this->finish( $redirect, $this->t( 'License removed from this site. The store did not confirm that this site was deactivated, so a license slot may still be in use.' ) );
	}

	/**
	 * Store a message and return to the form.
	 *
	 * Tests skip the exit so they can inspect the message on this object.
	 *
	 * @since 1.10.0
	 *
	 * @param string $redirect Return URL.
	 * @param string $message  Result message. May be empty.
	 * @return void
	 */
	private function finish( $redirect, $message ) {
		if ( '' !== $message ) {
			$this->set_flash( $message );
		}

		if ( function_exists( 'wp_safe_redirect' ) ) {
			wp_safe_redirect( $this->safe_redirect_target( $redirect ) );
		}

		if ( ! defined( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING' ) ) {
			exit;
		}
	}

	/**
	 * Runtime values for a license request.
	 *
	 * site_url is home_url() unless the host already supplied one. The license
	 * key is not added here.
	 *
	 * @since 1.10.0
	 *
	 * @return array<string,mixed>
	 */
	private function environment() {
		$provided = null;
		if ( null !== $this->environment_provider ) {
			try {
				$provided = call_user_func( $this->environment_provider );
			} catch ( \Throwable $unused ) {
				unset( $unused );
			}
		}

		if ( ! is_array( $provided ) ) {
			$provided = array();
		}

		if ( ! isset( $provided['site_url'] ) || ! is_string( $provided['site_url'] ) || '' === $provided['site_url'] ) {
			$provided['site_url'] = $this->home_url_value();
		}

		if ( ! array_key_exists( 'allow_insecure', $provided ) ) {
			$provided['allow_insecure'] = $this->config->allow_insecure_urls();
		}

		return $provided;
	}

	/**
	 * Public home URL, without a path.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function home_url_value() {
		if ( function_exists( 'home_url' ) ) {
			return (string) home_url();
		}

		if ( function_exists( 'site_url' ) ) {
			return (string) site_url();
		}

		return '';
	}

	/**
	 * Page title, "{Product name} Updates".
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function page_title() {
		return sprintf(
			/* translators: %s: product name. */
			$this->t( '%s Updates' ),
			$this->config->name()
		);
	}

	/**
	 * Admin screen slug for this product.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function page_slug() {
		return 'pmcu-' . $this->config->type() . '-' . $this->config->slug();
	}

	/**
	 * admin-post.php action for save and remove.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function post_action() {
		return 'pmcu_license_' . $this->config->type() . '_' . str_replace( '-', '_', $this->config->slug() );
	}

	/**
	 * admin-post.php action for dismissing the notice.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function dismiss_action() {
		return 'pmcu_dismiss_license_' . $this->config->type() . '_' . str_replace( '-', '_', $this->config->slug() );
	}

	/**
	 * Nonce action for the license form.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function nonce_action() {
		return $this->post_action() . '_nonce';
	}

	/**
	 * Nonce action for the dismiss link.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function dismiss_nonce() {
		return $this->dismiss_action() . '_nonce';
	}

	/**
	 * User meta key remembering a dismissed notice.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function dismiss_meta_key() {
		return 'pmcu_license_dismissed_' . substr( hash( 'sha256', $this->config->scope() ), 0, 16 );
	}

	/**
	 * URL of the Updates screen.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function page_url() {
		$parent = Config::TYPE_PLUGIN === $this->config->type() ? 'options-general.php' : 'themes.php';
		$base   = function_exists( 'admin_url' ) ? admin_url( $parent ) : $parent;
		if ( function_exists( 'add_query_arg' ) ) {
			return add_query_arg( 'page', $this->page_slug(), $base );
		}

		return $base;
	}

	/**
	 * URL the form returns to, without the edit query argument.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function form_url() {
		if ( $this->config->license_page() ) {
			return $this->page_url();
		}

		if ( function_exists( 'admin_url' ) && isset( $GLOBALS['pagenow'] ) && is_string( $GLOBALS['pagenow'] ) ) {
			$url  = admin_url( $GLOBALS['pagenow'] );
			$page = $this->query_text( 'page' );
			if ( '' !== $page && function_exists( 'add_query_arg' ) && function_exists( 'sanitize_key' ) ) {
				$url = add_query_arg( 'page', sanitize_key( $page ), $url );
			}
			return $url;
		}

		return $this->admin_home();
	}

	/**
	 * Link that reveals the key field without JavaScript.
	 *
	 * @since 1.10.0
	 *
	 * @param string $view View name.
	 * @return string
	 */
	private function view_url( $view ) {
		$base = $this->form_url();
		if ( function_exists( 'add_query_arg' ) ) {
			return add_query_arg( 'pmcu_license_view', $view, $base );
		}

		return $base;
	}

	/**
	 * admin-post.php URL.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function post_url() {
		if ( function_exists( 'admin_url' ) ) {
			return admin_url( 'admin-post.php' );
		}

		return '';
	}

	/**
	 * Dismiss link that works without JavaScript.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function dismiss_url() {
		$url = $this->post_url();
		if ( function_exists( 'add_query_arg' ) ) {
			$url = add_query_arg( 'action', $this->dismiss_action(), $url );
		}
		if ( function_exists( 'wp_nonce_url' ) ) {
			return wp_nonce_url( $url, $this->dismiss_nonce() );
		}

		return $url;
	}

	/**
	 * Dashboard URL used when no form URL is available.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function admin_home() {
		return function_exists( 'admin_url' ) ? admin_url() : '';
	}

	/**
	 * Keep a return URL on this site's admin, or fall back to the form.
	 *
	 * @since 1.10.0
	 *
	 * @param string $redirect Posted URL.
	 * @return string
	 */
	private function safe_redirect_target( $redirect ) {
		$fallback = $this->form_url();
		if ( '' === $fallback ) {
			$fallback = $this->admin_home();
		}

		if ( ! is_string( $redirect ) || '' === $redirect || ! function_exists( 'wp_validate_redirect' ) ) {
			return $fallback;
		}

		$target = wp_validate_redirect( $redirect, $fallback );

		return is_string( $target ) && '' !== $target ? $target : $fallback;
	}

	/**
	 * Remember the result for the next render.
	 *
	 * The transient expires and is not autoloaded. It does not contain the key.
	 *
	 * @since 1.10.0
	 *
	 * @param string $message Result message.
	 * @return void
	 */
	private function set_flash( $message ) {
		$this->flash = $message;
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $this->flash_key(), $message, 60 );
		}
	}

	/**
	 * Read and clear the result message.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function pull_flash() {
		if ( '' !== $this->flash ) {
			$message     = $this->flash;
			$this->flash = '';
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( $this->flash_key() );
			}
			return $message;
		}

		if ( ! function_exists( 'get_transient' ) ) {
			return '';
		}

		$message = get_transient( $this->flash_key() );
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( $this->flash_key() );
		}

		return is_string( $message ) ? $message : '';
	}

	/**
	 * Transient name for this user and product.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function flash_key() {
		$user = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;

		return 'pmcu_lic_flash_' . $user . '_' . substr( hash( 'sha256', $this->config->scope() ), 0, 16 );
	}

	/**
	 * Whether this user already dismissed the notice for this check.
	 *
	 * @since 1.10.0
	 *
	 * @param int $checked_at Stored check time.
	 * @return bool
	 */
	private function notice_dismissed( $checked_at ) {
		if ( $checked_at <= 0 || ! function_exists( 'get_user_meta' ) || ! function_exists( 'get_current_user_id' ) ) {
			return false;
		}

		$stored = get_user_meta( get_current_user_id(), $this->dismiss_meta_key(), true );

		return is_numeric( $stored ) && (int) $stored >= (int) $checked_at;
	}

	/**
	 * Human expiry line, or an empty string for a lifetime license.
	 *
	 * @since 1.10.0
	 *
	 * @param array<string,mixed>|null $record License record.
	 * @return string
	 */
	private function expiry_text( $record ) {
		if ( ! is_array( $record ) || empty( $record['expires_at'] ) || ! is_string( $record['expires_at'] ) ) {
			return '';
		}

		try {
			$date = new \DateTimeImmutable( $record['expires_at'] );
		} catch ( \Exception $unused ) {
			unset( $unused );
			return '';
		}

		$formatted = $date->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'F j, Y' );

		return sprintf(
			/* translators: %s: expiration date in UTC. */
			$this->t( 'Expires %s.' ),
			$formatted
		);
	}

	/**
	 * Whether the current user may manage the license.
	 *
	 * @since 1.10.0
	 *
	 * @return bool
	 */
	private function user_can() {
		return function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
	}

	/**
	 * Read a sanitized POST string.
	 *
	 * The caller has to verify the nonce before using the value.
	 *
	 * @since 1.10.0
	 *
	 * @param string $field Field name.
	 * @return string
	 */
	private function post_text( $field ) {
		if ( ! isset( $_POST[ $field ] ) || ! is_string( $_POST[ $field ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return '';
		}

		$value = wp_unslash( $_POST[ $field ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$value = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $value ) : trim( wp_strip_all_tags( (string) $value ) );

		return is_string( $value ) ? $value : '';
	}

	/**
	 * Read a posted URL after sanitizing it.
	 *
	 * @since 1.10.0
	 *
	 * @param string $field Field name.
	 * @return string
	 */
	private function post_url_value( $field ) {
		if ( ! isset( $_POST[ $field ] ) || ! is_string( $_POST[ $field ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return '';
		}

		$value = wp_unslash( $_POST[ $field ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( function_exists( 'esc_url_raw' ) ) {
			$value = esc_url_raw( $value );
		}

		return is_string( $value ) ? $value : '';
	}

	/**
	 * Read and normalize the posted license key.
	 *
	 * Spaces and control characters are removed. The key is not logged.
	 *
	 * @since 1.10.0
	 *
	 * @return string
	 */
	private function post_key() {
		$key = $this->post_text( 'pmcu_license_key' );
		$key = str_replace( array( "\r", "\n", "\t", "\0", ' ' ), '', $key );
		if ( strlen( $key ) > 255 ) {
			return '';
		}

		return $key;
	}

	/**
	 * Read a sanitized query argument.
	 *
	 * Changing the view does not change stored data, so it does not use a nonce.
	 * filter_input() is preferred, with $_GET as a fallback for tests.
	 *
	 * @since 1.10.0
	 *
	 * @param string $key Query argument.
	 * @return string
	 */
	private function query_text( $key ) {
		$value = filter_input( INPUT_GET, $key, FILTER_UNSAFE_RAW );
		if ( ! is_string( $value ) && isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$value = wp_unslash( $_GET[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		if ( ! is_string( $value ) ) {
			return '';
		}

		if ( function_exists( 'sanitize_text_field' ) ) {
			$value = sanitize_text_field( $value );
		}

		return is_string( $value ) ? $value : '';
	}

	/**
	 * Translate a string with the host product's text domain.
	 *
	 * @since 1.10.0
	 *
	 * @param string $text Untranslated text.
	 * @return string
	 */
	private function t( $text ) {
		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText, WordPress.WP.I18n.NonSingularStringLiteralDomain
		return __( $text, $this->config->text_domain() );
	}
}
