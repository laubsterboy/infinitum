# Product Manager client updater

Reusable WordPress update client for themes and plugins. It talks to a WooCommerce-backed Product Manager server and is the updater used by the Infinitum theme. Copy the `inc/updater` directory into another project when you are not ready to extract it into its own Composer package.

The client is idle until a server URL is configured. It does not call the network, and it does not change wp-admin behavior, when that URL is missing or not allowed.

## Configure Infinitum

Set the server base URL in `wp-config.php`:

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

Leave both the constant and the filter unset to disable update checks.

### License key

The key is optional. Phase 2 licensing can supply it without changing the updater. A string is sent as-is. A closure, invokable object, or array callback is called at check time. Strings are never treated as function names.

```php
define( 'INFINITUM_UPDATE_LICENSE_KEY', 'your-license-key' );

add_filter( 'infinitum_update_license_key', function () {
	return (string) get_option( 'infinitum_license_key', '' );
} );
```

The key and the site URL are sent only in the JSON body of `POST {server}/updates/check`. They are not added to query strings, the User-Agent, or cache keys. The check does not follow redirects, so the body is not forwarded to another host. The User-Agent is the fixed string `WordPressClientUpdater/1`.

### Local HTTP

Public sites must use HTTPS for the server URL and for package URLs. Certificate verification stays on. For local development only, opt in to plain HTTP:

```php
define( 'INFINITUM_UPDATER_ALLOW_INSECURE_URLS', true );

add_filter( 'infinitum_updater_allow_insecure_urls', '__return_true' );
```

Either one is enough. This does not disable TLS verification.

## What the client does

On a normal WordPress update check it sends:

```json
{
  "slug": "infinitum",
  "type": "theme",
  "version": "1.0.0",
  "wp_version": "6.7",
  "php_version": "8.2.12",
  "site_url": "https://customer-site.com",
  "license_key": ""
}
```

Those are the only fields. A successful response is turned into the theme or plugin update WordPress already knows how to install. A newer `version` is offered. The same or older version is recorded as "no update".

If `package_sha256` is a SHA-256 hex digest, the download is verified in `upgrader_pre_download` before install. A mismatch deletes the file and stops the upgrade. Set `verify_sha256` to `false` only when you intentionally want to skip that check. An invalid digest is treated as "do not install" while verification is enabled.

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
| `license_key` | no | empty | String or callable. |
| `cache_ttl` | no | `43200` | Seconds to cache a successful check. |
| `error_cache_ttl` | no | `1800` | Seconds to wait after a failed check. |
| `timeout` | no | `5` | Seconds for the check request. Capped at 15. |
| `download_timeout` | no | `60` | Seconds for a package download. |
| `verify_sha256` | no | `true` | Verify `package_sha256` when the server sends one. |

## Use it in another plugin

Keep a reference to the object. WordPress stores the hook callbacks on it.

```php
add_action( 'init', function () {
	if ( ! class_exists( \infinitum\inc\updater\Updater::class, false ) ) {
		require_once __DIR__ . '/inc/updater/bootstrap.php';
	}

	$updater = new \infinitum\inc\updater\Updater(
		array(
			'type'        => 'plugin',
			'slug'        => 'my-plugin',
			'basename'    => 'my-plugin/my-plugin.php',
			'version'     => '1.0.0',
			'server_url'  => defined( 'MY_PLUGIN_UPDATE_SERVER_URL' ) ? MY_PLUGIN_UPDATE_SERVER_URL : '',
			'license_key' => function () {
				return (string) get_option( 'my_plugin_license_key', '' );
			},
		)
	);
	$updater->register();

	// The instance has to live for the rest of the request.
	$GLOBALS['my_plugin_updater'] = $updater;
} );
```

Themes use the same array with `'type' => 'theme'` and no `basename`. Plugin details in the WordPress "View details" modal come from the `plugins_api` hook.

When you copy this folder into a project that can be active beside Infinitum, search-and-replace before shipping a second copy:

- namespace `infinitum\inc\updater`
- text domain `infinitum` on the few updater error strings
- constants `INFINITUM_UPDATE_SERVER_URL`, `INFINITUM_UPDATE_LICENSE_KEY`, and `INFINITUM_UPDATER_ALLOW_INSECURE_URLS`
- filters `infinitum_update_server_url`, `infinitum_update_license_key`, and `infinitum_updater_allow_insecure_urls`

`bootstrap.php` loads the classes only if `Updater` is not already defined. Two identical copies can share one class. Two edited copies cannot. A later Composer package should be the single copy.

## Develop

From the theme root, with dev dependencies installed:

```bash
composer install
composer test
composer phpcs -- inc/updater
```

`composer phpcs` without a path still reports existing issues in older theme files. The updater directory is held to zero `phpcs` errors and warnings.
