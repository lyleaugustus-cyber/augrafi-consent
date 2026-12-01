#!/usr/bin/env bash
# Builds a throw-away WordPress for the E2E suite in tests/e2e/.wp (git-ignored).
#
# - core:    copied once from the roots/wordpress-no-content dev dependency
# - database: SQLite (WordPress/sqlite-database-integration, pinned tag), so no MySQL server is needed
# - plugin:  a --no-dev copy of this repo, as a customer would install it
#            (or the release zip, when AGC_E2E_PLUGIN_ZIP points at one)
# - state:   the database is rebuilt on every run so specs start from the same site
#
# Idempotent. Needs: php with pdo_sqlite, composer, node, git, and network access to github.com
# (only the first time: the SQLite integration is cached in tests/e2e/.cache).
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "$HERE/../.." && pwd)"
WP="$HERE/.wp"
CACHE="$HERE/.cache"
PORT="${E2E_PORT:-8889}"
URL="http://127.0.0.1:${PORT}"
SQLITE_TAG="v3.1.3"

wp() { php -d memory_limit=512M "$ROOT/vendor/wp-cli/wp-cli/php/boot-fs.php" --path="$WP" --allow-root --quiet "$@"; }

# 1. Core, once.
if [ ! -f "$WP/wp-settings.php" ]; then
	mkdir -p "$WP"
	SRC="$ROOT/vendor/roots/wordpress-no-content"
	cp -a "$SRC/wp-admin" "$SRC/wp-includes" "$WP/"
	find "$SRC" -maxdepth 1 -type f -name '*.php' -exec cp -a {} "$WP/" \;
	mkdir -p "$WP/wp-content/plugins" "$WP/wp-content/themes" "$WP/wp-content/mu-plugins"
	cp -a "$SRC/wp-content/index.php" "$WP/wp-content/"
fi

# 2. SQLite database drop-in, cached.
if [ ! -d "$CACHE/sqlite-database-integration" ]; then
	mkdir -p "$CACHE"
	git clone -q --depth 1 --branch "$SQLITE_TAG" https://github.com/WordPress/sqlite-database-integration.git "$CACHE/sqlite-database-integration"
fi
SQLITE_PLUGIN="$WP/wp-content/plugins/sqlite-database-integration"
if [ ! -f "$SQLITE_PLUGIN/load.php" ]; then
	# cp -L: the plugin links wp-includes/database to the sibling package.
	cp -aL "$CACHE/sqlite-database-integration/packages/plugin-sqlite-database-integration" "$SQLITE_PLUGIN"
fi
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$SQLITE_PLUGIN#" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
	"$SQLITE_PLUGIN/db.copy" > "$WP/wp-content/db.php"

# 3. Fresh database and config on every run.
rm -rf "$WP/wp-content/database" "$WP/wp-content/e2e-cache" "$WP/wp-content/e2e-cache-on" "$WP/wp-config.php" "$WP/wp-content/debug.log"
rm -f "$WP/wp-content/plugins/augrafi-consent/.installed"
wp config create --dbname=wp --dbuser=wp --dbpass=wp --dbhost=localhost --skip-check --force --extra-php <<PHP
define( 'WP_HOME', '$URL' );
define( 'WP_SITEURL', '$URL' );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'DISABLE_WP_CRON', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
PHP

# 4. Theme, mu-plugins and the plugin under test.
rm -rf "$WP/wp-content/themes/agc-e2e" "$WP/wp-content/mu-plugins" "$WP/wp-content/plugins/augrafi-consent.new"
mkdir -p "$WP/wp-content/mu-plugins"
cp -a "$HERE/theme" "$WP/wp-content/themes/agc-e2e"
cp -a "$HERE"/mu-plugins/*.php "$WP/wp-content/mu-plugins/"

PLUGIN="$WP/wp-content/plugins/augrafi-consent"
if [ -n "${AGC_E2E_PLUGIN_ZIP:-}" ]; then
	# Install the release zip exactly as a customer would: no rebuild, no composer.
	[ -f "$AGC_E2E_PLUGIN_ZIP" ] || { echo "AGC_E2E_PLUGIN_ZIP not found: $AGC_E2E_PLUGIN_ZIP" >&2; exit 1; }
	rm -rf "$PLUGIN"
	unzip -q -o "$AGC_E2E_PLUGIN_ZIP" -d "$WP/wp-content/plugins/"
	echo "Plugin installed from $AGC_E2E_PLUGIN_ZIP"
else
	(cd "$ROOT" && npm run --silent build)
	mkdir -p "$PLUGIN"
	for item in augrafi-consent.php uninstall.php composer.json composer.lock src data assets/build; do
		mkdir -p "$PLUGIN/$(dirname "$item")"
		rm -rf "$PLUGIN/$item"
		cp -a "$ROOT/$item" "$PLUGIN/$item"
	done
	# src/ is re-copied every run, so the autoloader is rebuilt every run too (a new class must be found).
	if [ ! -f "$PLUGIN/vendor/autoload.php" ] || [ "$ROOT/composer.lock" -nt "$PLUGIN/vendor/autoload.php" ]; then
		(cd "$PLUGIN" && composer install --no-dev --no-interaction --quiet)
	fi
	(cd "$PLUGIN" && composer dump-autoload --no-dev --optimize --no-interaction --quiet)
fi

# Optional: a licensed Divi 5 theme, for divi5.spec.ts.
DIVI_ACTIVE=""
if [ -n "${DIVI5_ZIP:-}" ] && [ -f "$DIVI5_ZIP" ]; then
	DIVI_ACTIVE=1
	rm -rf "$WP/wp-content/themes/Divi"
	unzip -q -o "$DIVI5_ZIP" -d "$WP/wp-content/themes/"
fi

# 5. Install WordPress, users, content.
wp core install --url="$URL" --title="AGC E2E" --admin_user=admin --admin_password=admin --admin_email=admin@example.test --skip-email
wp user create admin2 admin2@example.test --role=administrator --user_pass=admin2 >/dev/null
if [ -n "$DIVI_ACTIVE" ]; then wp theme activate Divi; else wp theme activate agc-e2e; fi
wp rewrite structure '/%postname%/' --hard >/dev/null 2>&1 || wp option update permalink_structure '/%postname%/'

BLOCK="$(mktemp)"
{ echo '<!-- wp:html -->'; cat "$HERE/fixtures/trackers-page.html"; echo '<!-- /wp:html -->'; } > "$BLOCK"
PAGE_ID="$(wp post create "$BLOCK" --post_type=page --post_status=publish --post_title='Trackers' --post_name=trackers --user=admin --porcelain)"
rm -f "$BLOCK"
wp option update show_on_front page
wp option update page_on_front "$PAGE_ID"

if [ -n "$DIVI_ACTIVE" ]; then
	# Divi's own "Use Google Fonts" setting off (Divi 5.19.1, et_core_use_google_fonts): otherwise the theme asks fonts.googleapis.com
	# on every page, and the specs that assert "no third-party request before consent" would be testing Divi, not this plugin.
	wp option update et_google_api_settings --format=json '{"use_google_fonts":"off"}'
	# Our own minimal Divi 5 content (blocks shaped like Divi 5's, not Divi code) with the builder switched on for the page,
	# and a plain page using the plugin's Divi module as a shortcode (how Divi 5 renders a Divi 4 style module).
	DIVI_FIXTURE="$HERE/fixtures/divi-page.html" wp eval '
		$make = static function ( $slug, $title, $content, $meta ) {
			return wp_insert_post( wp_slash( [ "post_type" => "page", "post_status" => "publish", "post_title" => $title, "post_name" => $slug, "post_author" => 1, "post_content" => $content, "meta_input" => $meta ] ) );
		};
		$make( "divi-page", "Divi page", file_get_contents( getenv( "DIVI_FIXTURE" ) ), [ "_et_pb_use_builder" => "on", "_et_pb_built_for_post_type" => "page" ] );
		$make( "divi-module", "Divi module", "<p>[agc_preferences_link_module text=\"Module link\"]</p>", [] );
	' --user=admin
fi

# Activate as `admin` so that account becomes the agency user (admin2 stays a plain administrator).
# AGC_E2E_DISABLE=1 leaves the plugin inactive: used to prove the specs fail without it (mutation check).
if [ -n "${AGC_E2E_DISABLE:-}" ]; then
	echo "AGC_E2E_DISABLE set: Augrafi Consent NOT activated"
	echo "E2E WordPress ready at $URL (plugin disabled)"
	exit 0
fi
wp plugin activate augrafi-consent --user=admin
wp option update agc_settings --format=json '{"enabled":true,"wizard_done":true,"regions":["eu"],"consent_mode":"basic","agency_mode":true,"floating_button":true}' --user=admin
wp eval 'update_option( "agc_settings", array_merge( get_option( "agc_settings" ), [ "agency_users" => [ get_user_by( "login", "admin" )->ID ] ] ) );'
wp cache flush >/dev/null 2>&1 || true
echo "E2E WordPress ready at $URL (page id $PAGE_ID)"
