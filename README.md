# Augrafi Consent

A cookie consent plugin for WordPress, built for agency use. It shows a banner, blocks trackers until a visitor agrees, and keeps a consent log in the site's own database. It makes no external requests from the front end and uses no outside service.

- Requires WordPress 6.3+ and PHP 7.4+.
- First layer: Accept all, Reject all, Preferences. Categories: necessary, preferences, analytics, marketing.
- Banner and modal built for WCAG 2.2 AA. Front-end JS and CSS stay under 25 KB gzipped.
- Divi integration targets Divi 5 only.

## Install on a client site

1. Build or download `augrafi-consent-<version>.zip` (see "Release" below).
2. In WordPress: Plugins > Add New > Upload Plugin, choose the zip, activate.
3. Finish the setup wizard. The banner stays off until the wizard is done or an admin switches it on.

## Updates

The plugin uses Plugin Update Checker with a plain JSON file, no token and no third-party service.

1. Host two files at a URL you control: `update.json` and the zip it points to.
2. Tell the plugin where `update.json` lives, in one of these ways:
   - Define it in the client's `wp-config.php`:
     `define( 'AGC_UPDATE_URL', 'https://example.com/releases/update.json' );`
   - Or set the `AGC_UPDATE_URL` default in `augrafi-consent.php` before building, so every client gets it.
   - Or use the filter: `add_filter( 'agc_update_url', fn() => 'https://example.com/releases/update.json' );`
3. With no URL set, updates are off.

## Release

```bash
export AGC_RELEASE_BASE_URL=https://example.com/releases   # where you will host the zip
bin/build-release.sh 1.1.0
```

Add a `= 1.1.0 =` entry to the Changelog in `readme.txt` first, and commit. The script refuses to run on a dirty tree (`--allow-dirty` overrides). It then:

- exports HEAD to a temp directory and sets the version in the plugin header, `AGC_VERSION` and `Stable tag` there only (the repo is not touched);
- runs `npm ci && npm run build` and `composer install --no-dev -o`;
- fails if `frontend.js` + `frontend.css` gzip to more than 25600 bytes (it prints the number);
- checks PHP syntax, that no tests, `.git` or dev packages are in the package, and that the plugin header exists;
- writes `dist/augrafi-consent-<version>.zip` and `dist/update.json`.

The zip is an allowlist: `augrafi-consent.php`, `uninstall.php`, `readme.txt`, `LICENSE`, `src/`, `data/`, `languages/`, `assets/build/` and production `vendor/`. Pass `--no-update-json` to skip `update.json` (then `AGC_RELEASE_BASE_URL` is not needed).

To publish: upload both files from `dist/` to the URL above. Sites see the new version on their next update check. `dist/` is git-ignored.

## Development

Needs PHP 7.4+ (with `pdo_sqlite` for E2E), Composer, Node 22.

```bash
composer install
npm ci
npm run build          # assets/build/
```

Unit tests:

```bash
vendor/bin/phpunit     # PHP
npm run test:js        # Vitest
```

End-to-end tests (Playwright) run against a throw-away WordPress in `tests/e2e/.wp`:

```bash
tests/e2e/setup.sh     # builds WordPress with SQLite and installs the plugin
npm run test:e2e
```

- The first run clones the SQLite integration from GitHub into `tests/e2e/.cache`. After that it works offline. If your WordPress core or browser cannot be fetched, the setup falls back to the core in `vendor/roots/wordpress-no-content` and `PW_CHROMIUM=/path/to/chromium` points Playwright at a local browser.
- `AGC_E2E_PLUGIN_ZIP=dist/augrafi-consent-<version>.zip tests/e2e/setup.sh` installs a release zip instead of the source tree, so you can test exactly what clients get.
- Set `DIVI5_ZIP=/path/to/Divi.zip` before `setup.sh` to install a licensed Divi 5 theme and enable the Divi specs. Without it they are skipped.
- `E2E_PORT` changes the port (default 8889).

## Agency mode

Agency mode limits who can change consent settings to named agency accounts and records changes in an audit trail. It is a deterrent with a record, not a lock: an administrator on the client site can remove the agency account and take control. The audit trail shows when that happened.

## Known limitations

- The Divi 5 integration points are not verified on a real Divi 5 site. The Divi specs run only with `DIVI5_ZIP`.
- Multisite is not specially supported.
- Geolocation-based banners are not in v1. Region rules use the visitor's choices in settings, not their location.

## License

GPL-2.0-or-later. See `LICENSE`.
