#!/usr/bin/env bash
# Builds the installable release zip and the update metadata file.
#
#   bin/build-release.sh <semver> [--no-update-json] [--allow-dirty]
#
# Output: dist/augrafi-consent-<version>.zip and dist/update.json (git-ignored).
# The build happens in a temp directory from a clean export of HEAD; the repo is never modified.
# update.json needs AGC_RELEASE_BASE_URL (for example https://example.com/releases).
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SLUG="augrafi-consent"
MAX_BYTES=25600

die() { echo "build-release: $*" >&2; exit 1; }

VERSION=""
UPDATE_JSON=1
ALLOW_DIRTY=0
for arg in "$@"; do
	case "$arg" in
		--no-update-json) UPDATE_JSON=0 ;;
		--allow-dirty) ALLOW_DIRTY=1 ;;
		-*) die "unknown option: $arg" ;;
		*) [ -z "$VERSION" ] || die "more than one version given"; VERSION="$arg" ;;
	esac
done
[ -n "$VERSION" ] || die "usage: bin/build-release.sh <semver> [--no-update-json] [--allow-dirty]"
[[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.-]+)?$ ]] || die "version '$VERSION' is not semver (for example 1.2.3)"
if [ "$UPDATE_JSON" = 1 ] && [ -z "${AGC_RELEASE_BASE_URL:-}" ]; then
	die "AGC_RELEASE_BASE_URL is not set. Set it to where the zip will be hosted (https://example.com/releases) or pass --no-update-json."
fi
for tool in git php node npm composer zip gzip; do
	command -v "$tool" >/dev/null || die "$tool is required"
done

cd "$ROOT"
if [ "$ALLOW_DIRTY" = 0 ] && [ -n "$(git status --porcelain)" ]; then
	die "working tree is dirty. Commit or stash first, or pass --allow-dirty (the build then uses the working-tree contents of tracked files)."
fi

BUILD="$(mktemp -d)"
trap 'rm -rf "$BUILD"' EXIT
SRC="$BUILD/src"
PKG="$BUILD/pkg/$SLUG"
mkdir -p "$SRC" "$PKG"

echo "==> Exporting source"
if [ "$ALLOW_DIRTY" = 1 ]; then
	git ls-files -z | tar --null --ignore-failed-read -T - -cf - 2>/dev/null | tar -x -C "$SRC"
else
	git archive HEAD | tar -x -C "$SRC"
fi

echo "==> Setting version $VERSION (build copy only)"
sed -i -E "s/^( \* Version:[[:space:]]+).*/\1$VERSION/" "$SRC/augrafi-consent.php"
sed -i -E "s/^(define\( 'AGC_VERSION', ')[^']*(' \);)/\1$VERSION\2/" "$SRC/augrafi-consent.php"
sed -i -E "s/^(Stable tag:[[:space:]]*).*/\1$VERSION/" "$SRC/readme.txt"
grep -qE "^ \* Version:[[:space:]]+$VERSION\$" "$SRC/augrafi-consent.php" || die "could not set the plugin header version"
grep -qF "define( 'AGC_VERSION', '$VERSION' );" "$SRC/augrafi-consent.php" || die "could not set AGC_VERSION"
grep -qE "^Stable tag:[[:space:]]*$VERSION\$" "$SRC/readme.txt" || die "could not set Stable tag"

if [ "$VERSION" != "1.0.0" ] && ! grep -qE "^= $(printf '%s' "$VERSION" | sed 's/[.]/\\./g') =[[:space:]]*\$" "$SRC/readme.txt"; then
	die "readme.txt has no '= $VERSION =' entry under Changelog. Add one and commit it."
fi

echo "==> Building assets"
(cd "$SRC" && npm ci --no-audit --no-fund --loglevel=error && npm run --silent build)

echo "==> Installing production PHP dependencies"
(cd "$SRC" && composer install --no-dev -o --no-interaction --quiet)

echo "==> Size budget"
BYTES="$(cat "$SRC/assets/build/frontend.js" "$SRC/assets/build/early-guard.js" "$SRC/assets/build/frontend.css" | gzip -9 | wc -c | tr -d ' ')"
echo "frontend.js + early-guard.js + frontend.css gzipped: $BYTES bytes (budget $MAX_BYTES)"
[ "$BYTES" -le "$MAX_BYTES" ] || die "front-end bundle is over the size budget"

echo "==> Staging package"
for item in augrafi-consent.php uninstall.php readme.txt LICENSE src data languages vendor; do
	[ -e "$SRC/$item" ] && { cp -a "$SRC/$item" "$PKG/$item"; continue; }
	case "$item" in LICENSE) ;; *) die "missing $item" ;; esac
done
mkdir -p "$PKG/assets"
cp -a "$SRC/assets/build" "$PKG/assets/build"
# Composer may leave VCS metadata in vendor packages installed from source.
find "$PKG/vendor" -name .git -prune -exec rm -rf {} +

echo "==> Sanity checks"
while IFS= read -r -d '' f; do
	php -l "$f" >/dev/null || die "PHP syntax error in $f"
done < <(find "$PKG" -name '*.php' -print0)
BAD="$(find "$PKG" \( -name tests -o -name .git -o -name node_modules \) -print -quit)"
[ -z "$BAD" ] || die "package contains tests, .git or node_modules: $BAD"
for dev in phpunit brain wp-cli roots mockery yoast; do
	[ ! -e "$PKG/vendor/$dev" ] || die "dev package vendor/$dev is in the package"
done
if grep -qE '"name": "(phpunit/phpunit|brain/monkey|wp-cli/[^"]+|roots/wordpress-no-content)"' "$PKG/vendor/composer/installed.json"; then
	die "vendor/composer/installed.json lists dev packages"
fi
grep -q '^ \* Plugin Name:' "$PKG/augrafi-consent.php" || die "main file has no plugin header"
[ -f "$PKG/vendor/autoload.php" ] || die "vendor/autoload.php missing"

echo "==> Zipping"
mkdir -p "$ROOT/dist"
ZIP="$ROOT/dist/$SLUG-$VERSION.zip"
rm -f "$ZIP"
(cd "$BUILD/pkg" && zip -qr -X "$ZIP" "$SLUG")
echo "Wrote $ZIP ($(wc -c < "$ZIP" | tr -d ' ') bytes)"

if [ "$UPDATE_JSON" = 1 ]; then
	echo "==> Writing update.json"
	node -e '
const fs = require("fs");
const [readme, out, version, base] = process.argv.slice(1);
const text = fs.readFileSync(readme, "utf8");
const tested = (text.match(/^Tested up to:\s*(.+)$/m) || [])[1];
if (!tested) { console.error("build-release: no Tested up to in readme.txt"); process.exit(1); }
const esc = (s) => s.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
let changelog = "Initial release.";
const sec = text.split(/^== Changelog ==\s*$/m)[1];
if (sec) {
  const part = sec.split(/^== /m)[0];
  const block = part.split(/^= (.+?) =\s*$/m);
  for (let i = 1; i < block.length; i += 2) {
    if (block[i].trim() === version) {
      const items = block[i + 1].split("\n").filter((l) => /^\*\s+/.test(l)).map((l) => "<li>" + esc(l.replace(/^\*\s+/, "").trim()) + "</li>");
      if (items.length) changelog = "<ul>" + items.join("") + "</ul>";
    }
  }
}
const meta = {
  name: "Augrafi Consent",
  version,
  download_url: base.replace(/\/+$/, "") + "/augrafi-consent-" + version + ".zip",
  requires: "6.3",
  requires_php: "7.4",
  tested: tested.trim(),
  last_updated: new Date().toISOString().replace(/\.\d+Z$/, "Z"),
  sections: { changelog },
};
fs.writeFileSync(out, JSON.stringify(meta, null, 2) + "\n");
' "$SRC/readme.txt" "$ROOT/dist/update.json" "$VERSION" "$AGC_RELEASE_BASE_URL"
	echo "Wrote $ROOT/dist/update.json"
fi
echo "Done."
