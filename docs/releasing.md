# Releasing

Tagged builds replace the old Phing packaging (`build.xml`, `build.php`, and `phing-base.php`). The new flow is generic: copy `.distignore`, `bin/`, and `.github/workflows/release.yml` into another theme or plugin, then change the config blocks named below.

The working tree stays on the dev placeholder `0.0.0-infinitum`. The release version is written only into `build/<slug>/` and the files under `dist/`.

The hyphen is required. `0.0.0-infinitum` is a SemVer pre-release, so the Product Manager update server accepts a dev install and PHP `version_compare` treats it as older than a release. `0.0.0infinitum` is not a valid version and the server rejects it.

## What a build does

1. Reads the version from a SemVer tag (`1.10.0` or `v1.10.0`) or from the workflow dispatch input.
2. Copies the project into `build/<slug>/`, applying `.distignore`.
3. Replaces `0.0.0-<slug>` in staged `.php`, `.css`, `.js`, and `readme.txt` files.
4. Writes `dist/<slug>-<version>.zip` so the archive extracts to `<slug>/...`.
5. Writes `dist/<slug>-<version>.zip.sha256` in `sha256sum` format and checks it.
6. Copies `build/<slug>/readme.txt` to `dist/<slug>-<version>-readme.txt` when that file exists.
7. In GitHub Actions, also writes `dist/<slug>-<version>.bundle`, a full-history `git bundle --all`, and runs `git bundle verify`.

`readme.txt` in this theme keeps a real Stable tag in source, so the copied readme is unchanged unless you put the `0.0.0-infinitum` placeholder in it. WordPress reads the theme version from `style.css`, which is stamped.

## Config to change when copying

| Location | What to edit |
| --- | --- |
| `.github/workflows/release.yml` `env:` | `SLUG`, `DEV_VERSION_PLACEHOLDER`, `PUBLISH_GITHUB_RELEASE` |
| `bin/build-release.sh` | `DEFAULT_SLUG` |
| `bin/sync-release-to-backup.sh` | `DEFAULT_SLUG` |
| `.distignore` | Delete `/vendor/` only if Composer packages must ship |

Leave the steps and scripts otherwise unchanged. CI passes `--slug` and `--dev-version` from the workflow `env:` block. A local run with no flags uses `DEFAULT_SLUG` and the placeholder `0.0.0-<slug>`.

`.distignore` is an rsync exclude list: a leading `/` anchors to the project root, and `#` starts a comment. It includes the old Phing exclusions (`.vscode/`, `vendor/`, `.dev.txt`, `.editorconfig`, `.gitattributes`, `.gitignore`, `.phpcs.xml.dist`, `composer.json`, `composer.lock`) plus `.git/`, `.github/`, `bin/`, `tests/`, `phpunit.xml*`, `node_modules/`, `package*.json`, `readme.md`, logs, `.DS_Store`, `Thumbs.db`, `build/`, `dist/`, and `docs/`.

`/vendor/` is excluded because this theme has no runtime Composer packages. `composer.json` requires only PHP. `composer.lock` lists development packages and an empty `packages` array.

## Local tools

Bash 3.2 or newer, `rsync`, `zip`, `unzip`, `perl`, and `sha256sum` (or `shasum`). The sync helper also needs the GitHub CLI, `gh`.

GitHub-hosted Ubuntu runners already have these. The syntax check uses the runner's PHP and requires PHP 8.1 or newer, matching `Requires PHP` in `style.css`.

## Test a build locally

```bash
bin/build-release.sh --version 1.10.0
unzip -Z1 dist/infinitum-1.10.0.zip
(cd dist && sha256sum -c infinitum-1.10.0.zip.sha256)
git bundle create dist/infinitum-1.10.0.bundle --all
git bundle verify dist/infinitum-1.10.0.bundle
```

`style.css` in the repository must still say `Version: 0.0.0-infinitum`. The copy inside the zip must say `Version: 1.10.0`. `build/` and `dist/` are gitignored.

Pass `--root` to try the same script against another checkout without copying it first.

## Tag and let Actions build

```bash
git tag 1.10.0
git push origin 1.10.0
```

The workflow also accepts `v1.10.0`. Pushing the tag checks out the full history, runs `php -l`, builds `dist/`, creates the bundle, and uploads every file in `dist/` as one Actions artifact kept for 90 days.

`workflow_dispatch` takes a `version` input and builds the same artifacts without creating a release. Use that for a dry run. Download that run with `--run-id` (it is not tied to a tag).

### Quality gate

`composer test` runs the PHPUnit suite, and `composer phpcs` runs PHPCS. The release workflow runs `php -l` but does not run the test suite or PHPCS. PHPCS with `.phpcs.xml.dist` has pre-existing WordPress-Core errors; fixing that baseline is separate from cutting a release.

### Public repository

This repository is public and the zip is the store package. `PUBLISH_GITHUB_RELEASE` stays `"false"`, so Actions does not create a GitHub Release and does not attach the zip there.

The publish job is skipped in that mode. It only runs when the toggle is `"true"` on a tag push. It then checks the repository visibility and exits without creating a release when the repository is public. On a private repository, set the toggle to `"true"`. That job's token is `contents: write` and `actions: read`. The build job stays `contents: read`, plus `actions: write` so it can upload the artifact. It cannot create a Release.

The git bundle is not attached to a Release even when publishing is on. It is a backup of the git history, downloaded with the other `dist/` files.

Actions artifacts on a public repository can be downloaded by anyone who can open the workflow run, for as long as the 90-day retention lasts. The artifact is the handoff to the local backup script. Shorten `retention-days` in the workflow if that window should be smaller. The durable private copy is the Proton Drive folder below.

## Proton Drive backup

Mount Proton Drive on your machine. Do not put Proton credentials, mount passwords, or tokens in Git or in GitHub Actions. The script only reads a local directory path.

```bash
PRODUCT_BACKUP_DIR="$HOME/ProtonDrive/products" \
  bin/sync-release-to-backup.sh --version 1.10.0
```

`--backup-root` overrides `PRODUCT_BACKUP_DIR`. The directory must already exist. The script will not create the mount point for you.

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
bin/sync-release-to-backup.sh \
  --version 1.10.0 \
  --from-dir /path/to/downloaded-artifact \
  --backup-root "$PRODUCT_BACKUP_DIR"
```

`--from-dir` still checks the checksum and still requires the bundle, the zip, and the `.sha256` file.
