# Releasing

Tagged builds use the shared tooling in [laubsterboy/wp-release-tools](https://github.com/laubsterboy/wp-release-tools) (`@v1`). This repository keeps only project config (`.release.env`), the rsync exclude list (`.distignore`), and a thin caller workflow (`.github/workflows/release.yml`).

The working tree stays on the dev placeholder `0.0.0-infinitum`. The release version is written only into `build/<slug>/` and the files under `dist/`.

The hyphen is required. `0.0.0-infinitum` is a SemVer pre-release, so the Product Manager update server accepts a dev install and PHP `version_compare` treats it as older than a release. `0.0.0infinitum` is not a valid version and the server rejects it.

The release workflow depends on `laubsterboy/wp-release-tools` being published and tagged `v1`. Until that tag exists, tag pushes and `workflow_dispatch` runs cannot resolve the reusable workflow.

## What a build does

1. Reads the version from a SemVer tag (`1.10.0` or `v1.10.0`) or from the workflow dispatch input.
2. Loads `SLUG`, `DEV_VERSION_PLACEHOLDER`, `PUBLISH_GITHUB_RELEASE`, `UPDATER_VERSION`, and `UPDATER_DEST` from `.release.env`.
3. Copies the project into `build/<slug>/`, applying `.distignore`.
4. Replaces `0.0.0-infinitum` in staged `.php`, `.css`, `.js`, and `readme.txt` files.
5. Injects `wordpress-product-updater` `v1.0.0` into `inc/updater/` and stamps the bundled updater version.
6. Writes `dist/<slug>-<version>.zip` so the archive extracts to `<slug>/...`.
7. Writes `dist/<slug>-<version>.zip.sha256` in `sha256sum` format and checks it.
8. Copies `build/<slug>/readme.txt` to `dist/<slug>-<version>-readme.txt` when that file exists.
9. In GitHub Actions, also writes `dist/<slug>-<version>.bundle`, a full-history `git bundle --all`, and runs `git bundle verify`.

`readme.txt` in this theme keeps a real Stable tag in source, so the copied readme is unchanged unless you put the `0.0.0-infinitum` placeholder in it. WordPress reads the theme version from `style.css`, which is stamped.

## Config

| Location | What to edit |
| --- | --- |
| `.release.env` | `SLUG`, `DEV_VERSION_PLACEHOLDER`, `PUBLISH_GITHUB_RELEASE`, `UPDATER_VERSION`, `UPDATER_DEST` |
| `.distignore` | Delete `/vendor/` only if Composer packages must ship. Leave `inc/updater/` out of this list so the injected drop-in ships |
| `.github/workflows/release.yml` | Leave as the thin caller of `laubsterboy/wp-release-tools/.github/workflows/release.yml@v1` |

`.release.env` for this theme:

```dotenv
SLUG=infinitum
DEV_VERSION_PLACEHOLDER=0.0.0-infinitum
PUBLISH_GITHUB_RELEASE=false
UPDATER_VERSION=v1.0.0
UPDATER_DEST=inc/updater
```

Keep `PUBLISH_GITHUB_RELEASE=false`. This repository is public and the zip is the store package.

`.distignore` is an rsync exclude list: a leading `/` anchors to the project root, and `#` starts a comment. It includes the old Phing exclusions (`.vscode/`, `vendor/`, `.dev.txt`, `.editorconfig`, `.gitattributes`, `.gitignore`, `.phpcs.xml.dist`, `composer.json`, `composer.lock`) plus `.git/`, `.github/`, `.release.env`, `bin/`, `tests/`, `phpunit.xml*`, `node_modules/`, `package*.json`, `readme.md`, logs, `.DS_Store`, `Thumbs.db`, `build/`, `dist/`, and `docs/`. `inc/updater/` stays out of `.distignore` so a local sync can be packed, and `wp-build-release` still injects the pinned updater tag after the exclude list is applied.

`/vendor/` is excluded because this theme has no runtime Composer packages. `composer.json` requires only PHP. `composer.lock` lists development packages and an empty `packages` array.

`.release.env` is excluded from the zip so the store package does not ship release config.

## Local tools

Install `wp-build-release`, `wp-sync-updater`, and `wp-sync-release-to-backup` from `laubsterboy/wp-release-tools` at tag `v1`, and put those commands on your `PATH`. Follow that repository's install notes.

The shared commands need Bash 3.2 or newer, `rsync`, `zip`, `unzip`, `perl`, and `sha256sum` (or `shasum`). The sync helper also needs the GitHub CLI, `gh`.

GitHub-hosted Ubuntu runners already have these. The shared workflow's syntax check uses the runner's PHP and requires PHP 8.1 or newer, matching `Requires PHP` in `style.css`.

Run the commands from this repository root so they can read `.release.env`.

## Local updater for wp-env

`inc/updater/` is gitignored. Sync the pinned drop-in before local WordPress or PHPUnit runs that need update checks:

```bash
wp-sync-updater
```

`wp-sync-updater` reads `UPDATER_VERSION` and `UPDATER_DEST` from `.release.env`, replaces `inc/updater/`, and leaves `inc/updater-config.php` untouched.

## Test a build locally

```bash
wp-build-release --version 1.10.0
unzip -Z1 dist/infinitum-1.10.0.zip
(cd dist && sha256sum -c infinitum-1.10.0.zip.sha256)
git bundle create dist/infinitum-1.10.0.bundle --all
git bundle verify dist/infinitum-1.10.0.bundle
```

`style.css` in the repository must still say `Version: 0.0.0-infinitum`. The copy inside the zip must say `Version: 1.10.0`. The zip must contain `infinitum/inc/updater/bootstrap.php` and `infinitum/inc/updater-config.php`. `build/` and `dist/` are gitignored. Confirm the zip does not contain `.release.env`.

Use `wp-build-release --help` for the full option list, including how to point the command at another checkout.

## Tag and let Actions build

```bash
git tag 1.10.0
git push origin 1.10.0
```

The workflow also accepts `v1.10.0`. Pushing the tag calls the shared release workflow, which checks out the full history, runs `php -l`, builds `dist/`, creates the bundle, and uploads every file in `dist/` as one Actions artifact kept for 90 days.

`workflow_dispatch` takes a `version` input and builds the same artifacts without creating a release. Use that for a dry run. Download that run with `--run-id` (it is not tied to a tag).

The caller workflow stays `contents: read`. The reusable job also gets `actions: write` so it can upload the artifact. It cannot create a GitHub Release.

### Quality gate

`composer test` runs the PHPUnit suite with or without a local `inc/updater/` sync. `composer phpcs` runs PHPCS. `.github/workflows/ci.yml` runs syntax checks and PHPUnit twice: once on the git checkout, then again after `wp-sync-updater`. The release workflow runs `php -l` but does not run the test suite or PHPCS. PHPCS with `.phpcs.xml.dist` has pre-existing WordPress-Core errors; fixing that baseline is separate from cutting a release.

### Public repository

This repository is public and the zip is the store package. `PUBLISH_GITHUB_RELEASE` stays `false` in `.release.env`, so Actions does not create a GitHub Release and does not attach the zip there.

The publish job is skipped in that mode. It only runs when the toggle is `true` on a tag push. It then checks the repository visibility and exits without creating a release when the repository is public. On a private repository, set the toggle to `true`. That job's token is `contents: write` and `actions: read`. The build job stays `contents: read`, plus `actions: write` so it can upload the artifact. It cannot create a Release.

The git bundle is not attached to a Release even when publishing is on. It is a backup of the git history, downloaded with the other `dist/` files.

Actions artifacts on a public repository can be downloaded by anyone who can open the workflow run, for as long as the 90-day retention lasts. The artifact is the handoff to the local backup command. The durable private copy is the Proton Drive folder below.

## Proton Drive backup

Mount Proton Drive on your machine. Do not put Proton credentials, mount passwords, or tokens in Git or in GitHub Actions. The command only reads a local directory path.

```bash
PRODUCT_BACKUP_DIR="$HOME/ProtonDrive/products" \
  wp-sync-release-to-backup --version 1.10.0
```

`--backup-root` overrides `PRODUCT_BACKUP_DIR`. The directory must already exist. The command will not create the mount point for you.

It looks up the `release.yml` run for that tag (or `v` plus the tag), runs `gh run watch` until the run finishes, downloads the artifact with `gh run download`, and runs `sha256sum -c` before copying anything. A bad checksum stops the sync.

Files land here:

```text
$PRODUCT_BACKUP_DIR/infinitum/backups/releases/infinitum-1.10.0.zip
$PRODUCT_BACKUP_DIR/infinitum/backups/releases/infinitum-1.10.0.zip.sha256
$PRODUCT_BACKUP_DIR/infinitum/backups/releases/infinitum-1.10.0-readme.txt
$PRODUCT_BACKUP_DIR/infinitum/backups/repo-bundles/infinitum-1.10.0.bundle
```

`gh` must already be authenticated (`gh auth login`) for the GitHub user who can read the Actions artifact. For a `workflow_dispatch` build, pass `--run-id` because that run is not labeled with the version tag.

To verify a directory you already downloaded, without calling `gh`:

```bash
wp-sync-release-to-backup \
  --version 1.10.0 \
  --from-dir /path/to/downloaded-artifact \
  --backup-root "$PRODUCT_BACKUP_DIR"
```

`--from-dir` still checks the checksum and still requires the bundle, the zip, and the `.sha256` file. Use `wp-sync-release-to-backup --help` for the full option list.
