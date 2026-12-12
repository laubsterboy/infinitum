#!/usr/bin/env bash
# Download a verified release artifact and copy it into a local backup folder.
#
# Point PRODUCT_BACKUP_DIR at a mounted Proton Drive (or any other local
# folder). This script never reads Proton credentials and never stores them
# in Git or GitHub.
#
# Usage:
#   PRODUCT_BACKUP_DIR="$HOME/ProtonDrive/products" \
#     bin/sync-release-to-backup.sh --version 1.10.0
#
#   bin/sync-release-to-backup.sh --version v1.10.0 --backup-root /path/to/drive
#
# After a tagged push, the script finds the release.yml run, watches it,
# downloads the artifact, checks sha256sum, and copies:
#
#   $BACKUP_ROOT/<slug>/backups/releases/<slug>-<version>.zip
#   $BACKUP_ROOT/<slug>/backups/releases/<slug>-<version>.zip.sha256
#   $BACKUP_ROOT/<slug>/backups/releases/<slug>-<version>-readme.txt
#   $BACKUP_ROOT/<slug>/backups/repo-bundles/<slug>-<version>.bundle

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=SCRIPTDIR/release-lib.sh
source "${SCRIPT_DIR}/release-lib.sh"

# ---------------------------------------------------------------------------
# Config. Change DEFAULT_SLUG when copying this script to another project.
# ---------------------------------------------------------------------------
DEFAULT_SLUG="infinitum"
DEFAULT_WORKFLOW="release.yml"

usage() {
  cat <<'EOF'
Usage: bin/sync-release-to-backup.sh --version VERSION [options]

Options:
  --slug SLUG              WordPress slug (default: infinitum)
  --version VERSION        Release version. A leading v is stripped.
  --backup-root DIR        Backup folder. Overrides PRODUCT_BACKUP_DIR.
  --run-id ID              GitHub Actions run to download. Required for
                           workflow_dispatch builds, which are not tied to a tag.
  --repo OWNER/NAME        GitHub repository. Default: the current gh repo.
  --workflow FILE          Workflow file name (default: release.yml)
  --from-dir DIR           Verify and copy an already downloaded artifact
                           directory instead of calling gh.
  -h, --help               Show this help

The backup root must already exist (mount Proton Drive first). The script
creates only <slug>/backups/releases and <slug>/backups/repo-bundles inside it.
EOF
}

SLUG="${SLUG:-$DEFAULT_SLUG}"
VERSION="${VERSION:-}"
BACKUP_ROOT="${PRODUCT_BACKUP_DIR:-}"
RUN_ID=""
REPO=""
WORKFLOW="$DEFAULT_WORKFLOW"
FROM_DIR=""

while [[ $# -gt 0 ]]; do
  case "$1" in
    --slug)
      SLUG="${2:-}"
      shift 2
      ;;
    --version)
      VERSION="${2:-}"
      shift 2
      ;;
    --backup-root)
      BACKUP_ROOT="${2:-}"
      shift 2
      ;;
    --run-id)
      RUN_ID="${2:-}"
      shift 2
      ;;
    --repo)
      REPO="${2:-}"
      shift 2
      ;;
    --workflow)
      WORKFLOW="${2:-}"
      shift 2
      ;;
    --from-dir)
      FROM_DIR="${2:-}"
      shift 2
      ;;
    -h|--help)
      usage
      exit 0
      ;;
    *)
      echo "Unknown argument: $1" >&2
      usage >&2
      exit 2
      ;;
  esac
done

release_assert_slug "$SLUG"

if [[ -z "$VERSION" ]]; then
  echo "Missing version. Pass --version." >&2
  usage >&2
  exit 2
fi
VERSION="$(release_normalize_version "$VERSION")"
release_assert_semver "$VERSION"

if [[ -z "$BACKUP_ROOT" ]]; then
  echo "Set PRODUCT_BACKUP_DIR or pass --backup-root. The backup folder is local; do not put Proton credentials in Git or GitHub." >&2
  exit 2
fi

if [[ ! -d "$BACKUP_ROOT" ]]; then
  echo "Backup root does not exist: ${BACKUP_ROOT}" >&2
  echo "Mount Proton Drive (or create the local folder) before syncing. This script will not create the root." >&2
  exit 1
fi

for cmd in find cp mkdir; do
  release_require_cmd "$cmd"
done
if command -v sha256sum >/dev/null 2>&1; then
  :
elif command -v shasum >/dev/null 2>&1; then
  :
else
  echo "sha256sum or shasum is required." >&2
  exit 1
fi

archive_base="${SLUG}-${VERSION}"
download_dir=""
cleanup() {
  if [[ -n "${download_dir:-}" && -d "$download_dir" ]]; then
    rm -rf "$download_dir"
  fi
}

if [[ -n "$FROM_DIR" ]]; then
  if [[ ! -d "$FROM_DIR" ]]; then
    echo "Artifact directory does not exist: ${FROM_DIR}" >&2
    exit 1
  fi
  download_dir="$(cd "$FROM_DIR" && pwd)"
else
  release_require_cmd gh
  if ! gh auth status >/dev/null 2>&1; then
    echo "gh is not authenticated. Run 'gh auth login'. This script does not read Proton or GitHub tokens from the repository." >&2
    exit 1
  fi
  if [[ -z "$REPO" ]]; then
    REPO="$(gh repo view --json nameWithOwner --jq .nameWithOwner)"
  fi

  if [[ -z "$RUN_ID" ]]; then
    pick_line=""
    for branch in "$VERSION" "v${VERSION}"; do
      pick_line="$(
        gh run list \
          --repo "$REPO" \
          --workflow "$WORKFLOW" \
          --branch "$branch" \
          --limit 20 \
          --json databaseId,url,status,conclusion,headBranch \
          --jq 'if length == 0 then empty else .[0] | [.databaseId, .url, .status, (.conclusion // "")] | @tsv end'
      )"
      if [[ -n "$pick_line" ]]; then
        break
      fi
    done
    if [[ -z "$pick_line" ]]; then
      echo "No ${WORKFLOW} run found for tag ${VERSION} or v${VERSION} in ${REPO}." >&2
      echo "For a workflow_dispatch build, pass --run-id." >&2
      exit 1
    fi
    IFS="$(printf '\t')" read -r RUN_ID run_url run_status run_conclusion <<EOF
$pick_line
EOF
    echo "Selected run ${RUN_ID} (${run_status:-unknown}${run_conclusion:+ / ${run_conclusion}}): ${run_url:-}"
  fi

  if [[ -z "$RUN_ID" ]]; then
    echo "Missing GitHub Actions run id." >&2
    exit 1
  fi

  echo "Watching run ${RUN_ID}"
  gh run watch "$RUN_ID" --repo "$REPO" --exit-status

  download_dir="$(mktemp -d)"
  trap cleanup EXIT
  gh run download "$RUN_ID" --repo "$REPO" --dir "$download_dir"
fi

# Sets FOUND_PATH. Returns 0 when exactly one match exists, 1 when the file
# is optional and missing, and 2 when the artifact is ambiguous or incomplete.
find_named() {
  local root="$1"
  local name="$2"
  local required="$3"
  local found=""
  local count=0
  local path
  FOUND_PATH=""
  while IFS= read -r path; do
    count=$((count + 1))
    found="$path"
  done < <(find "$root" -type f -name "$name" | sort)
  if [[ "$count" -eq 1 ]]; then
    FOUND_PATH="$found"
    return 0
  fi
  if [[ "$count" -eq 0 && "$required" != "yes" ]]; then
    return 1
  fi
  if [[ "$count" -eq 0 ]]; then
    echo "Missing ${name} under ${root}" >&2
  else
    echo "Found ${count} files named ${name} under ${root}" >&2
  fi
  return 2
}

FOUND_PATH=""
if ! find_named "$download_dir" "${archive_base}.zip" yes; then
  exit 1
fi
zip_path="$FOUND_PATH"
if ! find_named "$download_dir" "${archive_base}.zip.sha256" yes; then
  exit 1
fi
sha_path="$FOUND_PATH"
if ! find_named "$download_dir" "${archive_base}.bundle" yes; then
  exit 1
fi
bundle_path="$FOUND_PATH"
readme_path=""
if find_named "$download_dir" "${archive_base}-readme.txt" no; then
  readme_path="$FOUND_PATH"
else
  find_rc=$?
  if [[ "$find_rc" -ne 1 ]]; then
    exit "$find_rc"
  fi
  echo "No ${archive_base}-readme.txt in the artifact. Continuing without it." >&2
fi

if [[ "$(dirname "$zip_path")" != "$(dirname "$sha_path")" ]]; then
  echo "The zip and checksum are not in the same directory, so sha256sum -c cannot run." >&2
  exit 1
fi

recorded="$(awk 'NR == 1 { print $2; exit }' "$sha_path")"
if [[ "$recorded" != "$(basename "$zip_path")" && "$recorded" != "*$(basename "$zip_path")" ]]; then
  echo "Checksum names '${recorded}', expected '$(basename "$zip_path")'." >&2
  exit 1
fi

echo "Verifying checksum"
release_sha256_check "$sha_path"

releases_dir="${BACKUP_ROOT}/${SLUG}/backups/releases"
bundles_dir="${BACKUP_ROOT}/${SLUG}/backups/repo-bundles"
mkdir -p "$releases_dir" "$bundles_dir"

cp -f "$zip_path" "$sha_path" "$releases_dir/"
if [[ -n "$readme_path" ]]; then
  cp -f "$readme_path" "$releases_dir/"
fi
cp -f "$bundle_path" "$bundles_dir/"

echo "Verifying copied checksum"
release_sha256_check "${releases_dir}/$(basename "$sha_path")"

echo "Copied release files to ${releases_dir}"
echo "Copied repo bundle to ${bundles_dir}"
