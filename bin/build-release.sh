#!/usr/bin/env bash
# Build a WordPress theme or plugin zip without touching the working tree.
#
# Copy bin/ and .distignore into another project and edit DEFAULT_SLUG below.
# GitHub Actions should pass --slug and --dev-version from the workflow env
# block instead of hard-coding the project inside the steps.
#
# Usage:
#   bin/build-release.sh --version 1.10.0
#   bin/build-release.sh --slug infinitum --version v1.10.0 --dev-version 0.0.0-infinitum
#
# Overrides, highest priority first: flags, then environment
# (SLUG, VERSION, DEV_VERSION_PLACEHOLDER), then the defaults below.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=SCRIPTDIR/release-lib.sh
source "${SCRIPT_DIR}/release-lib.sh"

# ---------------------------------------------------------------------------
# Config. Change DEFAULT_SLUG when copying this script to another project.
# The dev placeholder defaults to 0.0.0-<slug> when it is not set explicitly.
# The hyphen makes a SemVer pre-release such as 0.0.0-infinitum. Product
# Manager accepts that version, and version_compare treats it as older
# than a real release.
# ---------------------------------------------------------------------------
DEFAULT_SLUG="infinitum"

usage() {
  cat <<'EOF'
Usage: bin/build-release.sh --version VERSION [options]

Options:
  --slug SLUG            WordPress theme or plugin slug (default: infinitum)
  --version VERSION      Release version. A leading v is stripped. Must be SemVer.
  --dev-version TEXT     Placeholder to replace. Default: 0.0.0-<slug>
  --root DIR             Project root. Default: the parent of bin/
  -h, --help             Show this help

Environment overrides (flags win): SLUG, VERSION, DEV_VERSION_PLACEHOLDER.

Stages into build/<slug>/ using rsync and .distignore, stamps the version into
copies of .php, .css, .js, and readme.txt, and writes:

  dist/<slug>-<version>.zip
  dist/<slug>-<version>.zip.sha256
  dist/<slug>-<version>-readme.txt   (when readme.txt exists)
EOF
}

ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
SLUG="${SLUG:-$DEFAULT_SLUG}"
VERSION="${VERSION:-}"
DEV_VERSION="${DEV_VERSION_PLACEHOLDER:-}"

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
    --dev-version)
      DEV_VERSION="${2:-}"
      shift 2
      ;;
    --root)
      ROOT="${2:-}"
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

ROOT="$(cd "$ROOT" && pwd)"
release_assert_slug "$SLUG"

if [[ -z "$VERSION" ]]; then
  echo "Missing version. Pass --version or set VERSION." >&2
  usage >&2
  exit 2
fi

VERSION="$(release_normalize_version "$VERSION")"
release_assert_semver "$VERSION"

if [[ -z "$DEV_VERSION" ]]; then
  DEV_VERSION="0.0.0-${SLUG}"
fi

if [[ -z "$DEV_VERSION" ]]; then
  echo "Dev version placeholder is empty." >&2
  exit 2
fi

case "$VERSION" in
  *"$DEV_VERSION"*)
    echo "Refusing to stamp: the release version contains the dev placeholder (${DEV_VERSION})." >&2
    exit 1
    ;;
esac

for cmd in rsync zip unzip find grep perl; do
  release_require_cmd "$cmd"
done

if [[ ! -f "${ROOT}/.distignore" ]]; then
  echo "Missing ${ROOT}/.distignore. The archive list is the exclusion source." >&2
  exit 1
fi

archive_base="${SLUG}-${VERSION}"
dist_dir="${ROOT}/dist"
build_dir="${ROOT}/build/${SLUG}"
archive="${dist_dir}/${archive_base}.zip"
checksum="${archive}.sha256"
readme_copy="${dist_dir}/${archive_base}-readme.txt"

rm -rf "$build_dir"
rm -f "$archive" "$checksum" "$readme_copy"
mkdir -p "$dist_dir"

stage_root="$(mktemp -d)"
cleanup() {
  if [[ -n "${stage_root:-}" && -d "$stage_root" ]]; then
    rm -rf "$stage_root"
  fi
}
trap cleanup EXIT

stage="${stage_root}/${SLUG}"
mkdir -p "$stage"

echo "Staging ${SLUG} ${VERSION} from ${ROOT}"
rsync -a --exclude-from="${ROOT}/.distignore" "${ROOT}/" "${stage}/"

# Do not pipe find into grep -q. Under pipefail, grep -q closes the pipe on
# the first match, find dies with SIGPIPE (141), and a non-empty tree looks
# empty. -print -quit stops after one hit and does not use a pipe.
if [[ -n "$(find "$stage" -name .git -print -quit)" ]]; then
  echo "Refusing to package: a .git directory was staged. Keep /.git/ in .distignore." >&2
  exit 1
fi

if [[ -z "$(find "$stage" -type f -print -quit)" ]]; then
  echo "Staging directory is empty. Check .distignore." >&2
  exit 1
fi

stamp_output="$(
  STAMP_ROOT="$stage" \
  STAMP_OLD="$DEV_VERSION" \
  STAMP_NEW="$VERSION" \
  perl <<'PERL'
use strict;
use warnings;

my $root = $ENV{STAMP_ROOT};
my $old  = $ENV{STAMP_OLD};
my $new  = $ENV{STAMP_NEW};
die "Missing stamp inputs\n" unless defined $root && defined $old && defined $new && length $old;

my $total = 0;
my @dirs = ($root);
while (@dirs) {
  my $dir = pop @dirs;
  opendir my $dh, $dir or die "opendir $dir: $!";
  while (my $name = readdir $dh) {
    next if $name eq '.' || $name eq '..';
    my $path = "$dir/$name";
    next if -l $path;
    if (-d $path) {
      push @dirs, $path;
      next;
    }
    next unless -f $path;
    next unless $name eq 'readme.txt' || $name =~ /\.(?:php|css|js)\z/;

    open my $in, '<:raw', $path or die "read $path: $!";
    local $/;
    my $data = <$in>;
    close $in;
    next unless defined $data;

    my $count = 0;
    my $out = '';
    my $start = 0;
    while (1) {
      my $at = index($data, $old, $start);
      last if $at < 0;
      $out .= substr($data, $start, $at - $start);
      $out .= $new;
      $start = $at + length($old);
      $count++;
    }
    next if $count == 0;
    $out .= substr($data, $start);

    open my $fh, '>:raw', $path or die "write $path: $!";
    print {$fh} $out;
    close $fh or die "close $path: $!";
    $total += $count;
    print "$count\t$path\n";
  }
  closedir $dh;
}
print "TOTAL\t$total\n";
PERL
)"

tab="$(printf '\t')"
while IFS="$tab" read -r count path; do
  if [[ "$count" != "TOTAL" && -n "${count:-}" ]]; then
    echo "Stamped ${count} in ${path#"$stage"/}"
  fi
done <<EOF
${stamp_output}
EOF

total="$(printf '%s\n' "$stamp_output" | awk -F '\t' '$1 == "TOTAL" { print $2 }')"
if [[ -z "${total:-}" || "$total" -lt 1 ]]; then
  echo "No dev version placeholder (${DEV_VERSION}) was found under the staged tree." >&2
  exit 1
fi

version_found=0
while IFS= read -r -d '' file; do
  if grep -F -q -e "$DEV_VERSION" "$file"; then
    echo "Dev placeholder still present after stamping: ${file#"$stage"/}" >&2
    exit 1
  fi
  if grep -F -q -e "$VERSION" "$file"; then
    version_found=1
  fi
done < <(find "$stage" -type f \( -name '*.php' -o -name '*.css' -o -name '*.js' -o -name 'readme.txt' \) -print0)

if [[ "$version_found" -ne 1 ]]; then
  echo "Stamped version ${VERSION} was not found in the staged tree." >&2
  exit 1
fi

if [[ -f "${ROOT}/style.css" ]] && grep -F -q -e "$DEV_VERSION" "${ROOT}/style.css"; then
  if ! grep -F -x -q -e "Version: ${VERSION}" "${stage}/style.css"; then
    echo "style.css Version header was not stamped with ${VERSION}." >&2
    exit 1
  fi
fi

mkdir -p "${ROOT}/build"
mv "$stage" "$build_dir"

(
  cd "${ROOT}/build"
  zip -r -X -q "$archive" "$SLUG"
)

zip_list="$(mktemp)"
unzip -Z1 "$archive" >"$zip_list"
if [[ ! -s "$zip_list" ]]; then
  echo "Archive is empty: ${archive}" >&2
  rm -f "$zip_list"
  exit 1
fi

file_entries=0
archive_error=0
while IFS= read -r entry; do
  case "$entry" in
    "${SLUG}/"*) ;;
    *)
      echo "Archive entry is outside ${SLUG}/: ${entry}" >&2
      archive_error=1
      ;;
  esac
  case "$entry" in
    *\\*)
      echo "Archive entry contains a backslash: ${entry}" >&2
      archive_error=1
      ;;
  esac
  case "$entry" in
    */) ;;
    *) file_entries=$((file_entries + 1)) ;;
  esac
done <"$zip_list"
rm -f "$zip_list"

if [[ "$archive_error" -ne 0 ]]; then
  exit 1
fi

if [[ "$file_entries" -lt 1 ]]; then
  echo "Archive contains no files: ${archive}" >&2
  exit 1
fi

release_sha256_write "$archive" "$checksum"
release_sha256_check "$checksum"

if [[ -f "${build_dir}/readme.txt" ]]; then
  cp "${build_dir}/readme.txt" "$readme_copy"
fi

echo "Replaced ${DEV_VERSION} -> ${VERSION} in ${total} place(s)."
echo "Archive: ${archive}"
echo "Checksum: ${checksum}"
if [[ -f "$readme_copy" ]]; then
  echo "Readme: ${readme_copy}"
fi

if [[ -n "${GITHUB_OUTPUT:-}" ]]; then
  {
    printf 'version=%s\n' "$VERSION"
    printf 'artifact=%s\n' "${SLUG}-${VERSION}"
  } >>"$GITHUB_OUTPUT"
fi
