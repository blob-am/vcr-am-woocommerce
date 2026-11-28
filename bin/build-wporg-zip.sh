#!/usr/bin/env bash
#
# Build a WP.org-ready plugin ZIP from the current working tree.
#
# What this does, step by step:
#
#   1. Computes the plugin slug from the entry-file basename (sans .php).
#   2. rsyncs the working tree into build/<slug>/ excluding everything
#      listed in .distignore. This is the same exclusion list `wp dist-archive`
#      consumes — keeping a single source of truth.
#   3. Runs `composer install --no-dev --optimize-autoloader --classmap-authoritative`
#      inside the staging directory. The post-install hook re-runs Strauss so
#      vendor-prefixed/ is regenerated against the prod-only dependency tree.
#   4. Compiles languages/*.po into the .mo and .l10n.php files WordPress
#      loads.
#   5. Strips the dev-only Strauss tooling (composer-bin, vendor-bin) from
#      the staged copy — they're needed *during* install but not at runtime.
#   6. Zips build/<slug>/ into dist/<slug>.zip.
#
# Why a shell script and not a composer script: composer scripts run inside
# the repo's vendor environment, so `composer install --no-dev` would mutate
# the developer's own working tree. Doing the work in a copied staging dir
# isolates the build from the dev environment.
#
# Usage:
#
#   bin/build-wporg-zip.sh
#
# Requires: bash 4+, rsync, composer, zip. Optional: wp-cli (only if you
# want to validate the resulting ZIP with `wp plugin check`).

set -euo pipefail

# ---------------------------------------------------------------------------
# Locate repo root from the script's own path so the script works regardless
# of the caller's PWD.
# ---------------------------------------------------------------------------
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"
cd "$REPO_ROOT"

# Plugin slug = entry file basename without .php. We grep for the canonical
# header so a renamed entry file is detected automatically rather than
# silently producing a wrong-named ZIP.
ENTRY_FILE="$(grep -lE '^\s*\*\s*Plugin Name:' ./*.php | head -n1 || true)"
if [[ -z "$ENTRY_FILE" ]]; then
    echo "error: no PHP file in repo root contains a 'Plugin Name:' header" >&2
    exit 1
fi
SLUG="$(basename "$ENTRY_FILE" .php)"

BUILD_DIR="build"
STAGING_DIR="$BUILD_DIR/$SLUG"
DIST_DIR="dist"
ZIP_PATH="$DIST_DIR/$SLUG.zip"

echo "==> Plugin slug: $SLUG"
echo "==> Entry file:  $ENTRY_FILE"

# ---------------------------------------------------------------------------
# Clean previous build artefacts so a stale leftover can never make it into
# a release.
# ---------------------------------------------------------------------------
echo "==> Cleaning $BUILD_DIR/ and $DIST_DIR/"
rm -rf "$BUILD_DIR" "$DIST_DIR"
mkdir -p "$STAGING_DIR" "$DIST_DIR"

# ---------------------------------------------------------------------------
# Build rsync exclude list from .distignore. Lines starting with '#' or
# blank are skipped. Each remaining entry is passed as --exclude.
# ---------------------------------------------------------------------------
if [[ ! -f .distignore ]]; then
    echo "error: .distignore is missing — refusing to build a ZIP without an exclusion list" >&2
    exit 1
fi

RSYNC_EXCLUDES=()
while IFS= read -r line; do
    # Strip leading/trailing whitespace + skip comments / blanks.
    trimmed="$(echo "$line" | sed -e 's/^[[:space:]]*//' -e 's/[[:space:]]*$//')"
    [[ -z "$trimmed" || "$trimmed" =~ ^# ]] && continue
    RSYNC_EXCLUDES+=("--exclude=$trimmed")
done < .distignore

# Always exclude the build/dist directories themselves, otherwise rsync
# would copy our in-progress staging into the staging dir.
RSYNC_EXCLUDES+=("--exclude=$BUILD_DIR" "--exclude=$DIST_DIR")

# Exclude the two dependency trees as well. They are NOT listed in
# .distignore on purpose: that file answers "what must never reach an end
# user", and both trees must reach the end user. What we want here is a
# different thing — the staged tree is built from source rather than
# inheriting the developer's tree, so a dev machine carrying dev
# dependencies, a half-finished Strauss run or a locally patched package
# cannot leak into a release.
RSYNC_EXCLUDES+=("--exclude=/vendor/" "--exclude=/vendor-prefixed/")

echo "==> Staging source into $STAGING_DIR/ ($(echo "${#RSYNC_EXCLUDES[@]} / 2" | bc) excludes)"
rsync -a "${RSYNC_EXCLUDES[@]}" ./ "$STAGING_DIR/"

# WooCommerce.com wants a changelog.txt in its own format. It is written from
# readme.txt's changelog, the only one anybody edits, and the build stops if
# that changelog cannot be read as dated releases of entries.
echo "==> Writing changelog.txt from readme.txt"
php "$REPO_ROOT/bin/changelog-txt.php" readme.txt > "$STAGING_DIR/changelog.txt"

# ---------------------------------------------------------------------------
# Install production dependencies inside the staging dir.
#
# The lock file is excluded from the staged tree by .distignore (it must not
# ship), but `composer install` without one silently resolves dependencies
# afresh — so the artefact would carry whatever versions happened to be
# newest at build time rather than the versions CI tested. Copy it in for
# the install and remove it again below, so the build is reproducible.
# ---------------------------------------------------------------------------
if [[ ! -f composer.lock ]]; then
    echo "error: composer.lock is missing — refusing to build from an unlocked dependency set" >&2
    exit 1
fi
cp composer.lock "$STAGING_DIR/composer.lock"

echo "==> Installing production dependencies from the lock file"
(
    cd "$STAGING_DIR"
    composer install \
        --no-dev \
        --no-interaction \
        --no-progress \
        --no-scripts \
        --quiet
)

# Scope the production dependencies inside the staging tree.
#
# This must happen HERE and not be copied in from the source tree. Strauss is
# configured with delete_vendor_packages: true, so running it is what removes
# the unscoped originals from vendor/. Copying a pre-built vendor-prefixed/
# instead leaves the staging vendor/ fully populated, and since the plugin
# require_once's vendor/autoload.php at runtime, the ZIP would register an
# unscoped GuzzleHttp\Client in the global namespace — exactly the
# plugin-vs-plugin collision Strauss exists to prevent.
#
# bin/ is excluded from the staging tree by .distignore, so we invoke the
# wrapper from the repo: __DIR__ inside it resolves against the repo, while
# the CWD (staging) is what Strauss reads composer.json and vendor/ from.
echo "==> Scoping dependencies with Strauss (in the staging tree)"
if [[ ! -f "$REPO_ROOT/vendor-bin/strauss/vendor/autoload.php" ]]; then
    echo "error: Strauss bin context missing — run: composer bin strauss install" >&2
    exit 1
fi
(
    cd "$STAGING_DIR"
    php "$REPO_ROOT/bin/strauss"
)

# Strauss deleted the original packages out of vendor/, which invalidates the
# classmap composer wrote a moment ago. Regenerate it against what remains.
echo "==> Regenerating the production autoloader"
(
    cd "$STAGING_DIR"
    composer dump-autoload \
        --no-dev \
        --optimize \
        --classmap-authoritative \
        --no-interaction \
        --no-scripts \
        --quiet
)

# Compile the translations into the staged tree. The .po files are the source
# and travel with the plugin; the .mo and .l10n.php WordPress actually loads
# are built here, from them, so a catalogue can never ship out of step with
# its source. A locale whose compiled file is missing would fall back to
# English without a word, hence the assertion.
echo "==> Compiling translations"
if [[ ! -f "$REPO_ROOT/vendor-bin/i18n/vendor/autoload.php" ]]; then
    echo "error: i18n bin context missing — run: composer bin i18n install" >&2
    exit 1
fi
"$REPO_ROOT/bin/i18n" compile "$STAGING_DIR/languages"
for catalogue in "$STAGING_DIR"/languages/*.po; do
    for compiled in "${catalogue%.po}.mo" "${catalogue%.po}.l10n.php"; do
        if [[ ! -s "$compiled" ]]; then
            echo "error: $(basename "$compiled") was not produced" >&2
            exit 1
        fi
    done
done

# Strauss leaves its bootstrap (bin/strauss) and the bin-installed tooling
# (vendor-bin/) in place because composer-bin-plugin is a dev dependency and
# was just removed. But the bin/ directory and any leftover dev artefact
# should not ship — strip them defensively even though .distignore already
# excluded them from the initial rsync (a hostile composer plugin could
# recreate them during install).
echo "==> Stripping dev-only tooling that may have been recreated post-install"
rm -rf "${STAGING_DIR:?}/bin" "${STAGING_DIR:?}/vendor-bin" "${STAGING_DIR:?}/composer.lock"

# Strauss writes autoload_aliases.php so a developer can still reference the
# pre-scoping class names locally. Its own documentation says the file must
# not be included in production code, and nothing in the ZIP loads it.
rm -f "$STAGING_DIR/vendor/composer/autoload_aliases.php"

# ---------------------------------------------------------------------------
# What the ZIP may hold, as an allowlist. .distignore subtracts what it names
# from the whole working tree, so anything it does not name ships: the E2E
# workflow once wrote .wp-env.override.json before building, and only Plugin
# Check, on one matrix row, noticed. Here a new top-level entry fails every
# build until it is added below on purpose, and a hidden file inside our own
# trees fails it too. Third-party packages under vendor*/ are left to the
# checks further down.
# ---------------------------------------------------------------------------
echo "==> Checking the staged tree against the allowlist"
allowed_top_level=(
    assets
    changelog.txt
    composer.json
    languages
    LICENSE
    readme.txt
    src
    uninstall.php
    "$SLUG.php"
    vendor
    vendor-prefixed
)
violations=0
while IFS= read -r -d '' entry; do
    name="$(basename "$entry")"
    allowed=false
    for candidate in "${allowed_top_level[@]}"; do
        if [[ "$name" == "$candidate" ]]; then
            allowed=true
            break
        fi
    done
    if [[ "$allowed" == false ]]; then
        echo "  FAIL: $name is not on the allowlist" >&2
        violations=$((violations + 1))
    fi
done < <(find "$STAGING_DIR" -mindepth 1 -maxdepth 1 -print0)
while IFS= read -r -d '' hidden; do
    echo "  FAIL: hidden file ${hidden#"$STAGING_DIR"/}" >&2
    violations=$((violations + 1))
done < <(find "$STAGING_DIR/src" "$STAGING_DIR/assets" "$STAGING_DIR/languages" -name '.*' -print0)
if (( violations > 0 )); then
    echo "error: $violations entr(ies) in the staged tree are not meant to ship" >&2
    exit 1
fi

# The plugin's entry file refuses to boot unless BOTH autoloaders are present
# and shows "missing composer dependencies" instead. Assert them here, so a
# build can never produce a ZIP that fails on activation.
for autoload in vendor/autoload.php vendor-prefixed/autoload.php; do
    if [[ ! -f "$STAGING_DIR/$autoload" ]]; then
        echo "error: $autoload missing — the plugin would refuse to activate" >&2
        exit 1
    fi
done

# Every production package must exist in exactly one of the two trees. A
# package present in both means Strauss did not delete the unscoped original,
# so the ZIP would load an unprefixed copy into the global namespace and
# collide with any other plugin bundling the same library.
echo "==> Verifying no dependency ships both scoped and unscoped"
duplicates=0
while IFS= read -r pkg; do
    if [[ -d "$STAGING_DIR/vendor/$pkg" ]]; then
        echo "  FAIL: $pkg exists in vendor/ and vendor-prefixed/" >&2
        duplicates=$((duplicates + 1))
    fi
done < <(cd "$STAGING_DIR/vendor-prefixed" && find . -mindepth 2 -maxdepth 2 -type d | sed 's|^\./||')
if (( duplicates > 0 )); then
    echo "error: $duplicates dependency(ies) ship unscoped as well as scoped" >&2
    exit 1
fi

# Our own SDK must not ship its development tree into a merchant's
# wp-content. It did until blob-solutions/vcr-am-sdk v0.9.0, which added
# `.gitattributes` export-ignore: 55 files, 53 KB of the ZIP. Scoped to the one
# package we control, so a third party shipping its own tests fails nothing
# here — that would be a finding to raise upstream, not a reason to block a
# release.
echo "==> Verifying our SDK ships no development scaffolding"
sdk_dir="$STAGING_DIR/vendor-prefixed/blob-solutions/vcr-am-sdk"
scaffolding=0
for path in tests phpunit.xml.dist phpstan.neon.dist pint.json; do
    if [[ -e "$sdk_dir/$path" ]]; then
        echo "  FAIL: vcr-am-sdk ships $path" >&2
        scaffolding=$((scaffolding + 1))
    fi
done
if (( scaffolding > 0 )); then
    echo "error: the vendored SDK carries $scaffolding development path(s) — check its .gitattributes" >&2
    exit 1
fi

# ---------------------------------------------------------------------------
# Build the ZIP. zip's `-r` is recursive, `-q` is quiet, `-X` strips file
# attributes (we want a deterministic-ish ZIP; macOS's xattr noise breaks
# zip-content equality across platforms).
# ---------------------------------------------------------------------------
echo "==> Zipping into $ZIP_PATH"
(
    cd "$BUILD_DIR"
    zip -rqX "../$ZIP_PATH" "$SLUG"
)

# ---------------------------------------------------------------------------
# Smoke-test the artefact by running it.
#
# Every check above this line is structural: it asks whether files are in the
# right places. None of them loads a class, and a ZIP can pass all of them
# and still fatal on the merchant's first order — that is exactly what
# happened in v0.1.0, where the autoloader silently omitted the PSR contracts
# the scoped Guzzle implements. The files were all present; nothing could
# find them.
#
# Unzip and test the ZIP rather than the staging tree, so the thing under
# test is the thing that gets published.
# ---------------------------------------------------------------------------
echo "==> Smoke-testing the built ZIP"
SMOKE_DIR="$(mktemp -d)"
trap 'rm -rf "$SMOKE_DIR"' EXIT
unzip -qq "$ZIP_PATH" -d "$SMOKE_DIR"
# Require the marker, not just a zero exit: a plugin file that hits its own
# `if (! defined('ABSPATH')) exit;` guard terminates PHP with status 0, so
# exit code alone cannot distinguish "passed" from "died on line one".
smoke_output="$(php -d error_reporting=E_ALL "$REPO_ROOT/bin/smoke-test-artifact.php" "$SMOKE_DIR/$SLUG" 2>&1)" || true
echo "$smoke_output" | sed 's/^/    /'
if ! grep -q '^SMOKE TEST PASSED$' <<< "$smoke_output"; then
    echo "error: the built artefact failed its smoke test — refusing to publish it" >&2
    exit 1
fi

# ---------------------------------------------------------------------------
# Report the final size and a checksum so a release-engineer can verify the
# uploaded ZIP matches what was built locally.
# ---------------------------------------------------------------------------
SIZE_HUMAN="$(du -h "$ZIP_PATH" | cut -f1)"
SHA256="$(shasum -a 256 "$ZIP_PATH" | cut -d' ' -f1)"
echo "==> Built $ZIP_PATH  (size: $SIZE_HUMAN, sha256: $SHA256)"
echo
echo "Next steps:"
echo "  - Test-install in a clean WP: cp $ZIP_PATH ~/Desktop && unzip -d ~/Desktop $ZIP_PATH"
echo "  - Optional: wp plugin check $ZIP_PATH  (requires wp-cli + Plugin Check plugin)"
