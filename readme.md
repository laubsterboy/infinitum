# Infinitum
A clean and elegant starter theme, or framework, for WordPress used to build beautiful websites. The theme is built from the gound up based around fluid dimensions, spacing, and font sizes to make websites look their best on any screen size.

## Releasing
Tagged releases are built with `wp-build-release` from [laubsterboy/wp-release-tools](https://github.com/laubsterboy/wp-release-tools) (`@v1`) and the thin caller in `.github/workflows/release.yml`. Project settings live in `.release.env`. The dev tree stays on `0.0.0-infinitum`; the version is stamped only in the build output. See [docs/releasing.md](docs/releasing.md) for a local build, the Actions artifact, and the Proton Drive backup with `wp-sync-release-to-backup`.

## Updates
Infinitum checks for theme updates through [laubsterboy/wordpress-product-updater](https://github.com/laubsterboy/wordpress-product-updater) (`v1.0.0`). The drop-in is not committed. `wp-build-release` injects the pinned tag into `inc/updater/` when it builds the store zip. Infinitum's constants and filters live in `inc/updater-config.php`, outside that directory, so `wp-sync-updater` can replace `inc/updater/` without touching theme settings.

The default server is `https://store.johnrussell.dev/wp-json/product-manager/v1`. Override it in `wp-config.php`:

```php
define( 'INFINITUM_UPDATE_SERVER_URL', 'https://store.example.com/wp-json/product-manager/v1' );
```

The same filter is `infinitum_update_server_url`. Return an empty string from the constant or the filter to disable checks. The server host must match the `Update URI` in `style.css` (`https://store.johnrussell.dev/`) so WordPress routes the theme through that store and Infinitum is left out of requests to WordPress.org. Updates stay off until a license is saved under Appearance → Infinitum Updates. The key is sent only in the JSON body of the license and update requests. `INFINITUM_UPDATE_LICENSE_KEY` or the `infinitum_update_license_key` filter can replace that saved key.

`functions.php` loads `inc/updater/bootstrap.php` with `require` when that file exists, then registers the array returned by `inc/updater-config.php`. A checkout without the drop-in still boots; updates stay off until the updater is synced or installed from a release zip.

### Local wp-env testing
Install `wp-sync-updater` from `laubsterboy/wp-release-tools` at tag `v1`, then from the theme root:

```bash
wp-sync-updater
```

That copies `wordpress-product-updater` `v1.0.0` into `inc/updater/` and stamps the bundled version. `inc/updater/` is gitignored. Run `composer test` after syncing to cover boot with the drop-in present. See the updater README for license, local HTTP, and Update URI details.

## License
This project is licensed under the GPL 3.0 or later

## Copyright
© 2026 John Russell. All rights reserved.
