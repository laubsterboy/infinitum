# shellcheck shell=bash
# Shared helpers for bin/build-release.sh and bin/sync-release-to-backup.sh.
# Source this file. Do not execute it.

release_require_cmd() {
  local cmd="$1"
  if ! command -v "$cmd" >/dev/null 2>&1; then
    echo "Required command not found: ${cmd}" >&2
    return 1
  fi
}

release_normalize_version() {
  local raw="$1"
  if [[ "$raw" == v* ]]; then
    raw="${raw#v}"
  fi
  printf '%s\n' "$raw"
}

release_assert_semver() {
  local version="$1"
  # SemVer 2.0.0: MAJOR.MINOR.PATCH, optional pre-release and build metadata.
  local re='^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(-[0-9A-Za-z-]+(\.[0-9A-Za-z-]+)*)?(\+[0-9A-Za-z-]+(\.[0-9A-Za-z-]+)*)?$'
  if [[ ! "$version" =~ $re ]]; then
    echo "Not a valid SemVer version: ${version}" >&2
    echo "Use MAJOR.MINOR.PATCH, optional leading v, for example 1.10.0 or v1.10.0." >&2
    return 1
  fi
}

release_assert_slug() {
  local slug="$1"
  local re='^[a-z0-9][a-z0-9_-]*$'
  if [[ ! "$slug" =~ $re ]]; then
    echo "Invalid slug: ${slug}" >&2
    echo "Use a lowercase WordPress slug (letters, numbers, hyphens, underscores)." >&2
    return 1
  fi
}

# Write a GNU sha256sum checksum (two spaces, basename only) next to the file
# when possible. Fall back to shasum -a 256, which emits the same format.
release_sha256_write() {
  local file="$1"
  local checksum="$2"
  local dir base
  release_require_cmd dirname
  dir="$(cd "$(dirname "$file")" && pwd)"
  base="$(basename "$file")"
  if command -v sha256sum >/dev/null 2>&1; then
    (cd "$dir" && sha256sum "$base") >"$checksum"
  elif command -v shasum >/dev/null 2>&1; then
    (cd "$dir" && shasum -a 256 "$base") >"$checksum"
  else
    echo "sha256sum or shasum is required to write the checksum." >&2
    return 1
  fi
}

release_sha256_check() {
  local checksum="$1"
  local dir base
  dir="$(cd "$(dirname "$checksum")" && pwd)"
  base="$(basename "$checksum")"
  if command -v sha256sum >/dev/null 2>&1; then
    (cd "$dir" && sha256sum -c "$base")
  elif command -v shasum >/dev/null 2>&1; then
    (cd "$dir" && shasum -a 256 -c "$base")
  else
    echo "sha256sum or shasum is required to verify the checksum." >&2
    return 1
  fi
}
