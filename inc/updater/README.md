# Product Manager client updater

Reusable WordPress update client for themes and plugins. It talks to a WooCommerce-backed Product Manager server and is the updater used by the Infinitum theme. Copy the `inc/updater` directory into another project when you are not ready to extract it into its own Composer package.

Update checks use the server URL from `config.php`. An empty or disallowed URL does not call the Product Manager and does not change the update screen. Loading the module still removes the product from requests WordPress sends to `api.wordpress.org`.

## Configure Infinitum

The default server base URL is `https://store.johnrussell.dev/wp-json/product-manager/v1`. Override it in `wp-config.php`:

```php
define( 'INFINITUM_UPDATE_SERVER_URL', 'https://store.example.com/wp-json/product-manager/v1' );
```

Or from a small custom plugin:

```php
add_filter( 'infinitum_update_server_url', function () {
	return 'https://store.example.com/wp-json/product-manager/v1';
} );
```

The value is the REST base (`/wp-json/product-manager/v1`), not the check URL. Do not put a query string on it. The theme reads its installed version from `wp_get_theme()`, so `style.css` stays the source of truth.

`style.css` also has `Update URI: https://store.johnrussell.dev/`. That host has to be the host of the server URL above. WordPress 5.8+ then calls `update_themes_store.johnrussell.dev` instead of trusting an `api.wordpress.org` result for this slug. For a store on another host, change both the header and the server URL together.

Return an empty string from the constant or the filter to disable update checks.

### License key

Update checks do not contact the store until a license has been validated and saved. The key is a credential. It is stored in an option that does not autoload, it is never written to logs, query strings, the User-Agent, or cache keys, and it is never sent over plain HTTP unless the insecure-URL opt-in below is on. Strings passed as a key are never treated as function names. A closure, invokable object, or array callback is called at check time.

By default the updater adds an **{Product name} Updates** screen. Themes register it under Appearance. Plugins register it under Settings. Both require `manage_options`. The screen has a license key field and a Save button. Saving sends `POST {server}/licenses/validate` with `license_key`, `slug`, `type`, `site_url` (`home_url()`, so the store can derive the hostname), and `version`.

A valid key shows "Saved. Updates are enabled." When the server includes an expiry, the screen shows that date. A lifetime license has no expiry. The saved key is then masked (the last four characters, or fully masked when it is shorter) with Change and Remove links. Change is a normal link, so the field can be replaced without JavaScript. Server errors are shown as returned, for example "License key is invalid", expired, disabled, or the site limit. The result sits in an `aria-live="polite"` region. A timeout shows a short message and leaves the previous license in place. The page still renders.

Remove sends `POST {server}/licenses/deactivate` so the store can free this site's slot, then deletes the saved license even if that call fails or the server cannot be reached.

While the saved license is valid, `POST {server}/updates/check` includes `license_key` and `site_url` with the existing fields. If that response is a license error (`wppm_license_missing`, `wppm_license_invalid`, `wppm_license_expired`, `wppm_license_disabled`, `wppm_license_hostname_disabled`, `wppm_license_product_mismatch`, `wppm_license_site_limit_reached`, or `wppm_license_hostname_not_registered`), the new status is saved and a dismissible admin notice links to the Updates screen. Dismiss works from a normal link as well as from WordPress's notice script. A valid license is rechecked at most every 12 hours, and only together with an update check. Opening wp-admin does not call the store.

Set `license_page` to `false` when the product already has a settings screen. The submenu is not registered. The updater still hooks an action the product calls where the form should appear:

```php
do_action( 'infinitum_updater_license_form' );
```

The hook name is `{hook_prefix}_license_form`. Infinitum's prefix is `infinitum_updater`, which is why the action above is `infinitum_updater_license_form`. When `hook_prefix` is empty the hook is `{slug}_updater_license_form`, and hyphens in the slug become underscores (`my-plugin` becomes `my_plugin_updater_license_form`). That action prints the same form, result messages, and save/remove handling as the Updates screen.

`INFINITUM_UPDATE_LICENSE_KEY` and the `infinitum_update_license_key` filter can replace the saved key in the request body. Return an empty string to send the key from the Updates screen. A constant or filter by itself does not turn update checks on. The license still has to be validated and saved first.

```php
define( 'INFINITUM_UPDATE_LICENSE_KEY', 'your-license-key' );

add_filter( 'infinitum_update_license_key', function () {
	return '';
} );
```

The key and the site URL are sent only in the JSON body. The check does not follow redirects, so the body is not forwarded to another host. The User-Agent is the fixed string `WordPressClientUpdater/1`.

### Local HTTP

Public sites must use HTTPS for the server URL and for package URLs. Certificate verification stays on. For local development only, opt in to plain HTTP:

```php
define( 'INFINITUM_UPDATER_ALLOW_INSECURE_URLS', true );

add_filter( 'infinitum_updater_allow_insecure_urls', '__return_true' );
```

Either one is enough. This does not disable TLS verification.

## What the client does

On a normal WordPress update check, and only when a valid license is saved, it sends:

```json
{
  "slug": "infinitum",
  "type": "theme",
  "version": "0.0.0-infinitum",
  "wp_version": "6.7",
  "php_version": "8.2.12",
  "site_url": "https://customer-site.com",
  "license_key": "the-saved-key"
}
```

`version` in a dev checkout is the `0.0.0-infinitum` placeholder from `style.css`. `site_url` is `home_url()`. Those are the only fields. Without a valid saved license this request is not made. A successful response is turned into the theme or plugin update WordPress already knows how to install. A newer `version` is offered. The same or older version is recorded as "no update".

If `package_sha256` is a SHA-256 hex digest, the download is verified in `upgrader_pre_download` before install. A mismatch deletes the file and stops the upgrade. Set `verify_sha256` to `false` only when you intentionally want to skip that check. An invalid digest is treated as "do not install" while verification is enabled.

## WordPress.org, one-click updates, and auto-updates

WordPress asks `api.wordpress.org` for updates even when a theme or plugin has an `Update URI`. That request can collide with a public slug of the same name and it tells WordPress.org which commercial product is installed. This client does two things about that:

1. It answers `update_themes_{hostname}` or `update_plugins_{hostname}`, where `{hostname}` is the host of `server_url`. Core only calls that filter when the product header `Update URI` uses the same host, and only when WordPress.org did not already return an update for the slug.
2. It filters `http_request_args` and removes this theme or plugin from `https://api.wordpress.org/themes/update-check/` and `https://api.wordpress.org/plugins/update-check/` payloads, including the active list and translation list. Other products in the same request stay. The Product Manager request is not modified. A theme updater does not edit plugin checks, and the reverse.

Add this header to every theme that uses the module. Put it next to `Theme URI`, with the store host rather than `Update URI: false`:

```css
Theme URI: https://store.example.com/downloads/my-theme/
Update URI: https://store.example.com/
```

Plugins use the same header in the main plugin file:

```php
 * Update URI: https://store.example.com/
```

The host must match `server_url`. `https://store.example.com/wp-json/product-manager/v1` hooks `update_themes_store.example.com` and `update_plugins_store.example.com`.

During one WordPress update cycle, core can run both the hostname filter and `pre_set_site_transient_update_themes` or `pre_set_site_transient_update_plugins`. Those calls share the check already made in that request, so the server is contacted once. A newer version is stored on `response`. The current version is stored on `no_update`. Both rows include the fields core's upgrader and auto-update UI read: version, package URL, homepage, tested version, and the WordPress and PHP requirements. The "Enable auto-updates" toggle and WP-Cron background updates then use WordPress's own bookkeeping. This client does not force auto-updates on.

Download URLs are signed and can expire before someone clicks Update, or before WP-Cron reaches an update found hours earlier. The successful check is cached for up to 12 hours, which is longer than a short-lived token. `upgrader_pre_download` therefore requests a fresh `download_url` and `package_sha256` immediately before the file is saved, for both one-click and automatic updates. The new URL is what gets downloaded and verified. If that refresh fails, the previous URL is used only when it is still the URL the server issued. A substituted URL is not downloaded.

Network errors, non-200 responses, and unusable JSON do not change the WordPress update transient and do not raise errors in wp-admin. The failure is cached for 30 minutes (`error_cache_ttl`) so admin screens are not waiting on a dead server. A successful check is cached for 12 hours (`cache_ttl`).

The cache is cleared when:

- that theme or plugin finishes updating (`upgrader_process_complete`)
- WordPress deletes the `update_themes` or `update_plugins` transient
- someone opens Dashboard → Updates with `?force-check=1` (the "Check again" link)

## Settings

| Key | Required | Default | Purpose |
| --- | --- | --- | --- |
| `type` | yes |  | `theme` or `plugin` |
| `slug` | yes |  | Theme directory or plugin slug. Lowercase, numbers, hyphens, underscores. |
| `basename` | plugins |  | Plugin basename, for example `my-plugin/my-plugin.php`. |
| `version` | yes |  | Installed version. |
| `server_url` | yes to enable | empty | REST base URL. Empty or disallowed URLs disable the updater. |
| `license_key` | no | empty | Optional override of the saved key. String or callable. Empty sends the key saved on the Updates screen. Checks still require a valid saved license. |
| `name` | no | humanized slug | Product name used in "{Name} Updates". |
| `license_page` | no | `true` | Register the Updates screen. `false` leaves the form to `{hook_prefix}_license_form`. |
| `cache_ttl` | no | `43200` | Seconds to cache a successful check. |
| `error_cache_ttl` | no | `1800` | Seconds to wait after a failed check. |
| `timeout` | no | `5` | Seconds for the check request. Capped at 15. |
| `download_timeout` | no | `60` | Seconds for a package download. |
| `verify_sha256` | no | `true` | Verify `package_sha256` when the server sends one. |
| `allow_insecure_urls` | no | `false` | Boolean or callable. Plain HTTP for local development only. |
| `text_domain` | no | `default` | Text domain for the few updater error strings. |
| `hook_prefix` | no | empty | When set, core calls `{hook_prefix}_allow_insecure_urls`. |

## Drop the updater into another plugin or theme

Copy `inc/updater` unchanged, except `config.php`. That file is the only one that names the product, its constants, and its filters. The class files use `ProductManager\ClientUpdater\V1` and do not mention Infinitum.

`bootstrap.php` loads each class and interface once. Every file also returns immediately when its type is already defined, so a second theme or plugin requiring its own copy cannot raise `Cannot redeclare`. Each copy still reads its own `config.php` and keeps its own `Updater` instance.

```php
add_action( 'init', function () {
	require_once __DIR__ . '/inc/updater/bootstrap.php';

	$config = require __DIR__ . '/inc/updater/config.php';
	$updater = new \ProductManager\ClientUpdater\V1\Updater( $config );
	$updater->register();

	// WordPress stores the hook callbacks on this object.
	$GLOBALS['my_plugin_updater'] = $updater;
} );
```

A plugin `config.php` returns the same shape of array. Put the plugin's own constant and filter names here, not in the class files:

```php
<?php
$server_url = defined( 'MY_PLUGIN_UPDATE_SERVER_URL' ) ? MY_PLUGIN_UPDATE_SERVER_URL : '';
if ( function_exists( 'apply_filters' ) ) {
	$server_url = apply_filters( 'my_plugin_update_server_url', $server_url );
}

return array(
	'type'                => 'plugin',
	'slug'                => 'my-plugin',
	'basename'            => 'my-plugin/my-plugin.php',
	'version'             => '1.0.0',
	'server_url'          => is_string( $server_url ) ? trim( $server_url ) : '',
	'license_key'         => '',
	'name'                => 'My Plugin',
	'license_page'        => true,
	'allow_insecure_urls' => false,
	'text_domain'         => 'my-plugin',
	'hook_prefix'         => 'my_plugin_updater',
	'verify_sha256'       => true,
);
```

Leave `license_key` empty so the Updates screen is the source of the key. To place that form on an existing settings page instead of Settings → My Plugin Updates, set `license_page` to `false` and call the action while rendering that page:

```php
do_action( 'my_plugin_updater_license_form' );
```

Add `Update URI: https://store.example.com/` to the plugin header, using the same host as `server_url`.

Several copies may be active together. They share the class definitions and nothing else:

- Cache keys include type, slug, and plugin basename, so one product cannot read another's transients even when they use the same store.
- `update_themes_{hostname}` and `update_plugins_{hostname}` can have one callback per product. Each callback returns data only for its own stylesheet or basename, including when every product uses the same store host.
- `http_request_args`, `upgrader_pre_download`, and `plugins_api` are registered per instance and ignore every other product.
- There is no shared mutable static or global updater state. The instance has to stay in memory for the request, which is why the example keeps `$GLOBALS['my_plugin_updater']`.

## Develop

From the theme root, with dev dependencies installed:

```bash
composer install
composer test
composer phpcs -- inc/updater
```

`composer phpcs` without a path still reports existing issues in older theme files. The updater directory is held to zero `phpcs` errors and warnings.

### Local store

A Product Manager store running in wp-env on port 8890 and this theme on port 8888 can talk over plain HTTP when the client opts in. In the client's `wp-config.php`:

```php
define( 'INFINITUM_UPDATE_SERVER_URL', 'http://host.docker.internal:8890/wp-json/product-manager/v1' );
define( 'INFINITUM_UPDATER_ALLOW_INSECURE_URLS', true );
```

Open `http://localhost:8888/wp-admin/`, then Appearance → Infinitum Updates. Save a license created on the store. "Saved. Updates are enabled." means validation succeeded. Dashboard → Updates should offer a newer build only after that. With the license removed, or before one is saved, the client does not request `/updates/check`. Remove frees the site on the store and clears the key on this site.

A second, empty WordPress environment ("Updater Client") is the drop-in check. Copy `inc/updater`, point that copy's `config.php` at the same store URL, and either leave `license_page` true or set it false and call `do_action( '{hook_prefix}_license_form' )` from that product's own settings page. Use a different slug than `infinitum` so the two licenses are stored separately.
