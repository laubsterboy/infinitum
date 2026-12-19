# Infinitum
A clean and elegant starter theme, or framework, for WordPress used to build beautiful websites. The theme is built from the gound up based around fluid dimensions, spacing, and font sizes to make websites look their best on any screen size.

## Releasing
Tagged releases are built with `wp-build-release` from [laubsterboy/wp-release-tools](https://github.com/laubsterboy/wp-release-tools) (`@v1`) and the thin caller in `.github/workflows/release.yml`. Project settings live in `.release.env`. The dev tree stays on `0.0.0-infinitum`; the version is stamped only in the build output. See [docs/releasing.md](docs/releasing.md) for a local build, the Actions artifact, and the Proton Drive backup with `wp-sync-release-to-backup`.

## Updates
Infinitum checks for theme updates through the Product Manager client in `inc/updater`. The default server is `https://store.johnrussell.dev/wp-json/product-manager/v1`. Override it in `wp-config.php`:

```php
define( 'INFINITUM_UPDATE_SERVER_URL', 'https://store.example.com/wp-json/product-manager/v1' );
```

The same filter is `infinitum_update_server_url`. Return an empty string from the constant or the filter to disable checks. The server host must match the `Update URI` in `style.css` (`https://store.johnrussell.dev/`) so WordPress routes the theme through that store and Infinitum is left out of requests to WordPress.org. Updates stay off until a license is saved under Appearance → Infinitum Updates. The key is sent only in the JSON body of the license and update requests. `INFINITUM_UPDATE_LICENSE_KEY` or the `infinitum_update_license_key` filter can replace that saved key. See `inc/updater/README.md`. Infinitum's constants and filters live only in `inc/updater/config.php`; the rest of that directory is a generic drop-in.

## License
This project is licensed under the GPL 3.0 or later

## Copyright
© 2026 John Russell. All rights reserved.