#!/usr/bin/env bash
# Regenerates languages/augrafi-consent.pot (PHP and the admin app's JS strings).
# WP-CLI only reads .js/.jsx, so assets/src's TypeScript is transpiled to a temporary tree first
# (string locations in the POT therefore point at .js files). Needs a WordPress path for WP-CLI:
# run tests/e2e/setup.sh once, or set WP_PATH.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WP_PATH="${WP_PATH:-$ROOT/tests/e2e/.wp}"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

mkdir -p "$TMP/augrafi-consent"
T="$TMP/augrafi-consent"
cp -a "$ROOT/augrafi-consent.php" "$ROOT/uninstall.php" "$ROOT/src" "$T/"
(cd "$ROOT" && find assets/src -name '*.ts' -o -name '*.tsx' | grep -v '\.d\.ts$') | while read -r f; do
	out="$T/${f%.*}.js"
	mkdir -p "$(dirname "$out")"
	"$ROOT/node_modules/.bin/esbuild" "$ROOT/$f" --loader:.ts=ts --loader:.tsx=tsx --jsx=transform --jsx-factory=createElement --jsx-fragment=Fragment --log-level=error > "$out"
done
mkdir -p "$ROOT/languages"
php -d memory_limit=1G "$ROOT/vendor/wp-cli/wp-cli/php/boot-fs.php" --path="$WP_PATH" --allow-root i18n make-pot "$T" "$ROOT/languages/augrafi-consent.pot" --slug=augrafi-consent --domain=augrafi-consent
