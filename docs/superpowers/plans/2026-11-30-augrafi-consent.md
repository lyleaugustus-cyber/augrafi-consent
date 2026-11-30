# Augrafi Consent Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A WordPress cookie-consent plugin, branded Augrafi Consent, that blocks trackers before consent (GDPR/POPIA/CCPA), lets non-technical clients set it up through a wizard and style it in a live-preview panel, and keeps a consent log.

**Architecture:** PHP plugin (namespaced, Composer autoload) rewrites front-end HTML in an output buffer so known trackers and embeds arrive "paused"; a small TypeScript bundle in the browser holds consent state in a first-party cookie, re-activates paused tags, sends Google Consent Mode v2 signals and posts each decision to a REST log endpoint. Admin screens are a React app (WordPress bundled React) talking to plugin REST endpoints, with Agency mode enforced server-side.

**Tech Stack:** PHP 7.4–8.3, WordPress 6.3+, Composer, PHPUnit 9 + Brain Monkey (unit), TypeScript + esbuild (front-end bundle), `@wordpress/scripts` (admin React), Vitest + jsdom (JS unit), Playwright + `@wp-playground/cli` (E2E on WordPress/SQLite, no Docker), `@axe-core/playwright`, Plugin Update Checker (yahnis-elsts/plugin-update-checker v5).

**Spec:** `docs/superpowers/specs/2026-11-30-consent-plugin-design.md` (read it alongside this plan; section numbers below refer to it).

## Global Constraints

- Name "Augrafi Consent"; plugin slug and text domain `augrafi-consent`; PHP namespace `Augrafi\Consent`; option/table/hook/cookie prefix `agc_`; REST namespace `agc/v1`; JS globals `window.agcConfig`, `window.agcConsent`; DOM event `agc:consent`.
- WordPress 6.3+, PHP 7.4+ (no PHP 8-only syntax: no union types, no `match`, no named args, no constructor promotion).
- Front-end banner JS + CSS ≤ 25 KB gzipped combined; no jQuery; no external network requests from the front end.
- No external services; consent logs stay in the site DB.
- WCAG 2.2 AA for banner, modal, placeholder, floating button.
- Categories fixed: `necessary` (always on), `preferences`, `analytics`, `marketing`.
- First-layer buttons: Accept all, Reject all, Preferences. Accept and Reject share one style; Reject cannot be hidden.
- Default consent lifetime 12 months (allowed 1–12). Log retention default 36 months.
- Raw IP addresses are never stored.
- Banner off until the wizard is finished or an admin switches it on.
- All user-facing strings go through `__()` / `@wordpress/i18n` with domain `augrafi-consent`.
- Divi integration targets Divi 5 only.

## Review Focus

1. **Page with JSON-LD, inline config objects, or `type="module"` scripts that aren't trackers** — must come through the rewriter byte-identical. Test in Task 3 (`test_leaves_non_tracker_scripts_untouched`).
2. **Visitor returns after the admin bumps the policy version** — stored consent is ignored and the banner shows again; trackers stay paused. Test in Task 6 (`readConsent returns null when version is stale`).
3. **Page served from a full-page cache to visitors with different consent** — HTML must contain no per-visitor state; everything consent-related happens in the browser. Test in Task 4 (`test_output_is_identical_with_and_without_consent_cookie`) and E2E in Task 18.
4. **Client admin without agency rights posts a hidden setting straight to the REST API** — server must drop it, not just the UI hide it. Test in Task 13 (`test_non_agency_admin_cannot_change_consent_mode`).
5. **Malformed or tampered `agc_consent` cookie** (bad JSON, unknown service ids, huge value) — treated as no consent, no PHP warnings, no JS exceptions. Tests in Task 5 (`test_parse_rejects_garbage`) and Task 6 (`readConsent returns null for garbage`).

---

## File Structure

```
augrafi-consent/                      (repo root = plugin root)
  augrafi-consent.php                 bootstrap: header, constants, autoload, Plugin::boot()
  uninstall.php                       clean uninstall (Task 17)
  composer.json, phpunit.xml.dist, package.json, tsconfig.json, esbuild.config.mjs, playwright.config.ts
  data/services.json                  service library (Task 2)
  src/
    Plugin.php                        wires all modules onto hooks
    Settings/Settings.php             agc_settings option: defaults, get, update, sanitize, policy version
    Services/Service.php              value object
    Services/ServiceLibrary.php       loads JSON + custom rules + overrides; matching
    Blocker/Rewriter.php              pure HTML → HTML transformation
    Blocker/Exclusions.php            "should we rewrite this request?"
    Blocker/OutputBuffer.php          ob_start hook using Exclusions + Rewriter
    Consent/ConsentCookie.php         parse cookie; agc_has_consent() helper in src/functions.php
    ConsentMode/ConsentMode.php       <head> default-denied gtag + config inline script
    Frontend/Assets.php               enqueue bundle, print agcConfig and CSS variables
    Style/StyleSettings.php           agc_style option: defaults, sanitize, presets, import/export, to_css()
    Style/Contrast.php                WCAG contrast ratio
    Style/SiteMatcher.php             Divi 5 / theme.json colours and fonts
    Log/LogTable.php                  dbDelta schema, version
    Log/LogRepository.php             insert, query, counts, export rows, purge
    Log/IpHasher.php                  salted truncated hash
    Log/RetentionCron.php             daily purge
    Rest/ConsentController.php        POST agc/v1/consent (public, rate-limited)
    Rest/AdminController.php          settings, style, scan, log, services endpoints
    Access/AgencyMode.php             agency users, field visibility, claim flow
    Scan/Scanner.php                  loopback fetch + match
    Conflicts/ConflictDetector.php    competing consent plugins
    Frontend/Shortcodes.php           [agc_preferences_link] [agc_do_not_sell_link] [agc_cookie_declaration]
    Admin/Menu.php                    admin menu + React app mount + dashboard notices
    Divi/Divi5Integration.php         module registration (Divi 5 module lives in assets/src/divi/)
    Update/Updater.php                Plugin Update Checker bootstrap
    I18n/StringRegistry.php           WPML/Polylang string registration
    functions.php                     agc_has_consent()
  assets/src/frontend/                TypeScript: config.ts, store.ts, activator.ts, consent-mode.ts,
                                      banner.ts, modal.ts, placeholder.ts, floating.ts, api.ts, logger.ts, index.ts, banner.css
  assets/src/admin/                   React: index.tsx, api.ts, Wizard/, Styler/, Log/, Advanced/, Agency/
  assets/src/divi/                    Divi 5 "Cookie Preferences Link" module
  tests/php/                          PHPUnit (Brain Monkey)
  tests/php/fixtures/                 HTML fixture pages
  tests/js/                           Vitest
  tests/e2e/                          Playwright + Playground blueprint
  bin/build-release.sh                production zip + size budget check
```

---

### Task 1: Scaffold, bootstrap and Settings

**Files:**
- Create: `augrafi-consent.php`, `composer.json`, `phpunit.xml.dist`, `package.json`, `tsconfig.json`, `.gitignore`, `src/Plugin.php`, `src/Settings/Settings.php`, `tests/php/bootstrap.php`, `tests/php/TestCase.php`
- Test: `tests/php/Settings/SettingsTest.php`

**Interfaces:**
- Produces:
  - `Settings::defaults(): array`, `Settings::get(): array`, `Settings::update(array $partial): array` (sanitises, merges, saves, returns full settings), `Settings::bump_policy_version(): int`.
  - Settings keys and defaults: `enabled`=false, `wizard_done`=false, `regions`=[] (allowed `eu`,`za`,`us`,`other`), `company_name`='', `contact_email`='', `privacy_page_id`=0, `cookie_policy_page_id`=0, `services_hidden`=[] (ids unticked in wizard), `services_necessary`=[] (map id ⇒ reason string), `custom_rules`=[] (list of `{pattern:string, category:string, name:string}`), `consent_months`=12, `policy_version`=1, `consent_mode`='basic', `disable_for_admins`=false, `floating_button`=true, `credit_link`=false, `log_retention_months`=36, `delete_data_on_uninstall`=false, `agency_mode`=true, `agency_users`=[], `texts`=array of editable strings (title, message, accept, reject, preferences, save, category descriptions, placeholder text, do-not-sell label).
  - `Plugin::boot(string $plugin_file): void` — later tasks register their hooks here.
  - Constants `AGC_VERSION`, `AGC_FILE`, `AGC_DIR`, `AGC_URL`.
  - `tests/php/TestCase.php` sets up Brain Monkey and an in-memory option store stubbing `get_option`/`update_option`.

- [ ] **Step 1:** Create plugin header (Requires at least: 6.3, Requires PHP: 7.4, Text Domain: augrafi-consent), `composer.json` (PSR-4 `Augrafi\\Consent\\` ⇒ `src/`, files `src/functions.php`; dev: `phpunit/phpunit:^9.6`, `brain/monkey:^2.6`, `yoast/phpunit-polyfills:^2`), `package.json` with scripts `test:js`, `build`, `test:e2e`. Run `composer install` and `npm install`; expected: both succeed.
- [ ] **Step 2: Write failing tests** in `SettingsTest`:
  - `test_defaults_returned_when_option_missing` — `Settings::get()['consent_months'] === 12`, `['enabled'] === false`, `['consent_mode'] === 'basic'`, `['agency_mode'] === true`.
  - `test_update_clamps_consent_months` — update with 0 ⇒ 1; with 24 ⇒ 12.
  - `test_update_rejects_unknown_region_and_consent_mode` — regions `['eu','mars']` ⇒ `['eu']`; consent_mode `'turbo'` ⇒ `'basic'`.
  - `test_update_ignores_unknown_keys`.
  - `test_custom_rule_with_invalid_category_dropped` — category `'necessary'` and `'analytics'` kept, `'x'` dropped.
  - `test_bump_policy_version_increments` — 1 ⇒ 2.
  - `test_services_change_bumps_policy_version` — updating `services_hidden`, `services_necessary` or `custom_rules` to a different value increments `policy_version`; updating `texts` does not.
- [ ] **Step 3:** Run `vendor/bin/phpunit --filter SettingsTest`; expected FAIL (class not found).
- [ ] **Step 4:** Implement `Settings` (single option `agc_settings`, autoload yes) and `Plugin::boot`.
- [ ] **Step 5:** Run `vendor/bin/phpunit`; expected all PASS.
- [ ] **Step 6:** Commit `feat: scaffold plugin and settings`.

### Task 2: Service library

**Files:**
- Create: `data/services.json`, `src/Services/Service.php`, `src/Services/ServiceLibrary.php`
- Test: `tests/php/Services/ServiceLibraryTest.php`

**Interfaces:**
- Consumes: `Settings::get()` (`custom_rules`, `services_necessary`).
- Produces:
  - `Service` public readonly-by-convention props: `string $id, string $name, string $category, string[] $src_patterns, string[] $inline_patterns, string[] $cookies, string $policy_url, bool $embed, string $description`.
  - `ServiceLibrary::__construct(array $settings, ?string $json_path = null)`; `all(): Service[]` (library + custom rules as services with ids `custom-<n>`); `get(string $id): ?Service`; `match_url(string $url): ?Service`; `match_inline(string $code): ?Service`; `effective_category(string $id): string` (returns `necessary` when in `services_necessary`).
  - JSON entry shape: `{"id","name","category","src":[],"inline":[],"cookies":[],"policy_url","embed":bool,"description"}`. Patterns are case-insensitive substrings (no regex in JSON).
- Library contents (ids): `ga4`, `gtm`, `google-ads`, `meta-pixel`, `linkedin-insight`, `tiktok-pixel`, `pinterest-tag`, `clarity`, `hotjar`, `hubspot`, `mailchimp`, `youtube` (embed), `vimeo` (embed), `google-maps` (embed), `recaptcha` (category `necessary`, description notes why), `facebook-embed` (embed), `instagram-embed` (embed), `x-embed` (embed), `calendly` (embed), `spotify` (embed), `soundcloud` (embed).

- [ ] **Step 1: Write failing tests:**
  - `test_matches_ga4_by_src` — `match_url('https://www.googletagmanager.com/gtag/js?id=G-ABC')->id === 'ga4'`.
  - `test_matches_gtm_container_not_ga4` — `gtm.js?id=GTM-XYZ` ⇒ `gtm`.
  - `test_matches_meta_pixel_inline` — inline containing `fbq('init'` ⇒ `meta-pixel`.
  - `test_matches_youtube_nocookie_embed` — `https://www.youtube-nocookie.com/embed/x` ⇒ `youtube`.
  - `test_unknown_url_returns_null` — `https://example.com/app.js` ⇒ null.
  - `test_custom_rule_becomes_service` — rule `{pattern:'widget.acme.io', category:'marketing', name:'Acme'}` ⇒ match id `custom-0`, category `marketing`.
  - `test_necessary_override` — `services_necessary=['hotjar'=>'needed for X']` ⇒ `effective_category('hotjar') === 'necessary'`.
  - `test_every_json_entry_valid` — each entry has a known category, non-empty name, at least one pattern; ids unique.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter ServiceLibraryTest`; expected FAIL.
- [ ] **Step 3:** Write `services.json` with real hostnames/snippet markers for each service; implement classes. Order matters: check `gtm` before `ga4` where URL overlaps.
- [ ] **Step 4:** Run tests; expected PASS.
- [ ] **Step 5:** Commit `feat: add service library`.

### Task 3: HTML rewriter

**Files:**
- Create: `src/Blocker/Rewriter.php`
- Test: `tests/php/Blocker/RewriterTest.php`, fixtures `tests/php/fixtures/{ga4.html,gtm.html,meta-pixel.html,youtube.html,divi5-page.html,jsonld.html,module.html,mixed.html}`

**Interfaces:**
- Consumes: `ServiceLibrary` (`match_url`, `match_inline`, `effective_category`).
- Produces: `Rewriter::__construct(ServiceLibrary $lib, string $consent_mode = 'basic')` (the `advanced` behaviour is added in Task 8); `Rewriter::rewrite(string $html): string`.
- Output contract (used by the front-end activator, Task 7):
  - Blocked `<script>`: `type="text/plain"`, `data-agc-service="<id>"`, `data-agc-category="<cat>"`, original `type` (if any) kept in `data-agc-type`; external `src` moved to `data-agc-src`. `async`/`defer` kept as-is.
  - Blocked `<iframe>`: `src` ⇒ `data-agc-src`, add `data-agc-service`, `data-agc-category`, class `agc-blocked`, keep width/height.
  - Blocked `<img>` tracking pixel: `src` ⇒ `data-agc-src` + data attrs.
  - `<noscript>` whose content matches a service: removed entirely (no-JS visitors can't consent).
  - Services whose effective category is `necessary`: untouched.
- Approach: use `WP_HTML_Tag_Processor` for attribute edits; for inline script bodies and noscript removal, a careful regex over `<script\b[^>]*>(.*?)</script>` / `<noscript\b…</noscript>` (s, i flags). In unit tests, load `WP_HTML_Tag_Processor` from a pinned copy of WordPress core classes via Composer dev dependency `roots/wordpress-no-content` (autoload just `wp-includes/html-api/*`).

- [ ] **Step 1: Write failing tests:**
  - `test_blocks_ga4_external_and_inline` — result contains `data-agc-src="https://www.googletagmanager.com/gtag/js?id=G-ABC"`, `data-agc-service="ga4"`, the inline `gtag('config'` script has `type="text/plain"`, and no `<script async src=` for it remains.
  - `test_blocks_meta_pixel_and_removes_noscript` — no `<noscript>` with `facebook.com/tr` remains.
  - `test_blocks_youtube_iframe_keeps_dimensions` — `data-agc-src` present, `width="560"` kept, `class` contains `agc-blocked`.
  - `test_leaves_non_tracker_scripts_untouched` — `jsonld.html` and `module.html` round-trip byte-identical.
  - `test_necessary_service_not_blocked` — recaptcha script unchanged.
  - `test_existing_type_preserved_in_data_attr` — `type="module"` tracker ⇒ `data-agc-type="module"`.
  - `test_divi5_page_round_trip` — fixture of real Divi 5 output with one YouTube module: only the iframe changes (compare after stripping the expected attribute diff).
  - `test_malformed_html_does_not_throw` — unclosed `<script` input returns a string.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter RewriterTest`; expected FAIL.
- [ ] **Step 3:** Implement `Rewriter::rewrite`.
- [ ] **Step 4:** Run tests; expected PASS.
- [ ] **Step 5:** Commit `feat: add HTML rewriter`.

### Task 4: Output buffer and exclusions

**Files:**
- Create: `src/Blocker/Exclusions.php`, `src/Blocker/OutputBuffer.php`
- Modify: `src/Plugin.php` (register on `template_redirect`, priority 0)
- Test: `tests/php/Blocker/ExclusionsTest.php`, `tests/php/Blocker/OutputBufferTest.php`

**Interfaces:**
- Consumes: `Settings`, `Rewriter`.
- Produces: `Exclusions::should_rewrite(): bool`; `OutputBuffer::start(): void`, `OutputBuffer::callback(string $html): string`.
- `should_rewrite()` false when: `enabled` is false; `is_admin()`; `wp_doing_ajax()`; REST request (`REST_REQUEST` defined); `is_feed()`; `is_customize_preview()`; sitemap request (`get_query_var('sitemap')`); Divi 5 Visual Builder or its preview requests (`et_fb` query var or Divi 5's builder flag; confirm the exact Divi 5 detection signal against Divi 5 source when building and add it as a constant list in `Exclusions`); `disable_for_admins` && `current_user_can('manage_options')`; response is not HTML (check `headers_list()` Content-Type).

- [ ] **Step 1: Write failing tests:**
  - `test_skips_when_disabled`, `test_skips_admin_ajax_rest_feed_customizer_sitemap`, `test_skips_divi_builder`, `test_skips_admins_only_when_option_on`, `test_skips_non_html_content_type`, `test_runs_on_normal_front_end`.
  - `test_output_is_identical_with_and_without_consent_cookie` — `callback()` on the same HTML with `$_COOKIE['agc_consent']` set to a full-accept value returns the same string as with no cookie.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter 'Exclusions|OutputBuffer'`; expected FAIL.
- [ ] **Step 3:** Implement; `callback` returns input unchanged if `should_rewrite()` is false or the buffer has no `<html`.
- [ ] **Step 4:** Run tests; expected PASS.
- [ ] **Step 5:** Commit `feat: rewrite front-end output in buffer`.

### Task 5: Consent cookie (server side) and PHP helper

**Files:**
- Create: `src/Consent/ConsentCookie.php`, `src/functions.php`
- Test: `tests/php/Consent/ConsentCookieTest.php`

**Interfaces:**
- Cookie `agc_consent`, value = `encodeURIComponent(JSON)` with shape `{"id":uuid-v4,"v":int policy_version,"t":int unix seconds,"s":{service_id:0|1,...},"m":"accept_all"|"reject_all"|"custom"|"embed_placeholder","gpc":0|1,"am":[service ids set ON by hand]}`. This format is shared with Task 6 and must match exactly.
- Produces: `ConsentCookie::parse(?string $raw, int $policy_version, int $months): ?array` (null when missing, invalid, > 4096 bytes, wrong version, or older than `$months`); `ConsentCookie::has(array $state, string $key, ServiceLibrary $lib): bool` (key is a service id or category; `necessary` always true; category true only if every non-hidden service in it is on); global `agc_has_consent(string $key): bool`.

- [ ] **Step 1: Write failing tests:** `test_parse_valid_cookie`, `test_parse_rejects_garbage` (non-JSON, array instead of object, missing `s`, 5000-byte value ⇒ null, no warnings), `test_parse_rejects_stale_version`, `test_parse_rejects_expired`, `test_has_service`, `test_has_category_requires_all_services`, `test_necessary_always_true`, `test_unknown_service_false`.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter ConsentCookieTest`; expected FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run tests; expected PASS.
- [ ] **Step 5:** Commit `feat: parse consent cookie and add agc_has_consent`.

### Task 6: Front-end consent store (incl. GPC)

**Files:**
- Create: `assets/src/frontend/config.ts`, `assets/src/frontend/store.ts`, `esbuild.config.mjs`, `vitest.config.ts`
- Test: `tests/js/store.test.ts`

**Interfaces:**
- `config.ts`: `export interface AgcService { id: string; name: string; category: Category; description: string; policyUrl: string; embed: boolean }`; `export type Category = 'necessary'|'preferences'|'analytics'|'marketing'`; `export interface AgcConfig { version: number; months: number; services: AgcService[]; consentMode: 'basic'|'advanced'; restUrl: string; texts: Record<string,string>; regions: string[]; floatingButton: boolean; doNotSell: boolean; buttonOrder: 'reject-accept'|'accept-reject'; layout: string; creditLink: boolean; patterns: Record<string, string[]> }`; `getConfig(): AgcConfig` reads `window.agcConfig`.
- `store.ts`: `export interface ConsentState { id: string; v: number; t: number; s: Record<string, boolean>; m: Method; gpc: boolean; am: string[] }`; `readConsent(cfg): ConsentState | null`; `writeConsent(state, cfg): void` (cookie `agc_consent`, path `/`, `SameSite=Lax`, `Secure` on https, max-age `months*30*86400`); `applyChoice(method: Method, cfg, prev: ConsentState|null, gpc: boolean, choices?: Record<string,boolean>): ConsentState`; `hasConsent(state|null, key, cfg): boolean`; `gpcActive(): boolean`.
- GPC rules (spec 7.1): with `gpc` true, `accept_all` leaves every `marketing` service off; `custom` honours explicit choices and records ids switched on by hand in `am`; a stored state whose marketing services were set by `accept_all` (not in `am`) is downgraded to marketing-off on read when GPC is active.

- [ ] **Step 1: Write failing tests:**
  - `readConsent returns null when no cookie`, `readConsent returns null for garbage`, `readConsent returns null when version is stale`, `readConsent returns null when expired`.
  - `accept_all turns every non-necessary service on`; `reject_all turns all off`.
  - `accept_all with GPC leaves marketing off`.
  - `custom with GPC allows marketing switched on by hand and records it in am`.
  - `GPC downgrades earlier accept_all marketing on read`.
  - `hasConsent category requires all services`.
  - `writeConsent then readConsent round-trips` and cookie string contains `SameSite=Lax`.
  - `new state gets a uuid v4 id`; `existing id is kept across choices`.
- [ ] **Step 2:** Run `npx vitest run tests/js/store.test.ts`; expected FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run; expected PASS.
- [ ] **Step 5:** Commit `feat: front-end consent store with GPC`.

### Task 7: Script activator and late-injection guard

**Files:**
- Create: `assets/src/frontend/activator.ts`
- Test: `tests/js/activator.test.ts`

**Interfaces:**
- Consumes: Task 3 output contract; `ConsentState`, `hasConsent`.
- Produces: `activate(allowed: (serviceId: string) => boolean, root?: Document): number` (returns count activated; skips iframes with class `agc-blocked` that have a placeholder — Task 10 owns those); `startGuard(cfg: AgcConfig, allowed: (id: string) => boolean): MutationObserver` (pauses `<script>`/`<iframe>` added after load whose `src` matches a service URL pattern; patterns come from `agcConfig.patterns`).
- Activation order: process paused scripts in document order; for each, create a fresh `<script>` copying attributes (restoring `type` from `data-agc-type` or removing it, `src` from `data-agc-src`), replace the old node; if an external script is followed (next element sibling) by a paused inline script of the same service, insert the inline one only after the external one's `load` (or `error`) event.

- [ ] **Step 1: Write failing tests:** `activates only allowed services`, `restores module type`, `inline waits for preceding external load`, `activating twice is a no-op`, `guard pauses a late-injected hotjar script when not allowed`, `guard leaves late script alone when allowed`.
- [ ] **Step 2:** Run `npx vitest run tests/js/activator.test.ts`; expected FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run; expected PASS.
- [ ] **Step 5:** Commit `feat: activate paused scripts after consent`.

### Task 8: Google Consent Mode v2

**Files:**
- Create: `src/ConsentMode/ConsentMode.php`, `assets/src/frontend/consent-mode.ts`
- Modify: `src/Plugin.php` (hook `wp_head` priority 1), `src/Blocker/Rewriter.php` (in `advanced` mode, do not block services `ga4`, `gtm`, `google-ads`)
- Test: `tests/php/ConsentMode/ConsentModeTest.php`, `tests/js/consent-mode.test.ts`, extend `RewriterTest`

**Interfaces:**
- `ConsentMode::head_script(): string` — returns the inline script: define `dataLayer`/`gtag`, then `gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',functionality_storage:'denied',personalization_storage:'denied',security_storage:'granted',wait_for_update:500})`. Printed only when `Exclusions::should_rewrite()`.
- `consent-mode.ts`: `toGcm(state, cfg): Record<string,'granted'|'denied'>` mapping per spec 7.3 (category granted only if whole category granted); `pushConsentUpdate(state, cfg): void` calls `gtag('consent','update', …)` and `dataLayer.push({event:'agc_consent_update', agc_categories:{…}})`.

- [ ] **Step 1: Write failing tests:** PHP `test_head_script_denies_all_but_security`, `test_wait_for_update_500`; Rewriter `test_advanced_mode_leaves_google_tags`; JS `analytics granted maps analytics_storage`, `marketing maps three ad signals`, `partial marketing is denied`, `update pushes dataLayer event`.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter 'ConsentMode|Rewriter' && npx vitest run tests/js/consent-mode.test.ts`; expected FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run; expected PASS.
- [ ] **Step 5:** Commit `feat: Google Consent Mode v2`.

### Task 9: Style settings, contrast and presets

**Files:**
- Create: `src/Style/StyleSettings.php`, `src/Style/Contrast.php`, `data/presets.json`
- Test: `tests/php/Style/StyleSettingsTest.php`, `tests/php/Style/ContrastTest.php`

**Interfaces:**
- Option `agc_style`. Keys: `layout` (`bar-bottom`|`bar-top`|`box-bl`|`box-br`|`box-tl`|`box-tr`|`popup`), `box_width` (280–600 px, default 400), `colors` {`bg`,`text`,`link`,`primary_bg`,`primary_text`,`secondary_bg`,`secondary_text`,`secondary_border`,`toggle_on`,`overlay`}, `overlay_opacity` (0–0.9), `font_family` (`inherit` or a family string), `font_size` (12–20 px), `radius_banner`, `radius_button` (0–32 px), `border_width` (0–4), `shadow` (0–3), `button_preset` (`solid`|`outline`|`pill`), `preferences_as_link` (bool), `button_order` (`reject-accept`|`accept-reject`), `logo_id` (attachment id), `logo_size` (16–96), `floating_icon` (`cookie`|`shield`|`gear`), `floating_position` (`bl`|`br`), `custom_css` (string, agency-only — Task 13).
- Produces: `StyleSettings::defaults(): array`; `get(): array`; `update(array $partial): array` (hex colours validated `#rgb`/`#rrggbb`, ranges clamped, enums enforced, `custom_css` stripped of `</style` and `<`); `to_css(array $style): string` returning `.agc-root{--agc-bg:#fff;…}` plus custom CSS; `presets(): array` (from `data/presets.json`: `minimal-light`, `minimal-dark`, `rounded-card`, `bold-bar`, `glass`); `export_json(): string`; `import_json(string $json): array` (validates through `update`, rejects unknown version).
- `Contrast::ratio(string $hex_a, string $hex_b): float`; `Contrast::warnings(array $style): array` of `{pair:'text/bg', ratio:float}` for pairs < 4.5: text/bg, link/bg, primary_text/primary_bg, secondary_text/secondary_bg.

- [ ] **Step 1: Write failing tests:** `test_invalid_hex_falls_back_to_default`, `test_ranges_clamped`, `test_custom_css_cannot_close_style_tag`, `test_to_css_outputs_variables` (contains `--agc-primary-bg:`), `test_import_roundtrip_equals_export`, `test_import_rejects_garbage`, `test_presets_all_pass_contrast`; Contrast `test_black_on_white_is_21`, `test_warning_for_light_grey_on_white`.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter 'Style|Contrast'`; expected FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run; expected PASS.
- [ ] **Step 5:** Commit `feat: style settings, presets and contrast checks`.

### Task 10: Banner, preferences modal, embed placeholders, floating button

**Files:**
- Create: `assets/src/frontend/banner.ts`, `modal.ts`, `placeholder.ts`, `floating.ts`, `api.ts`, `index.ts`, `banner.css`; `src/Frontend/Assets.php`
- Modify: `src/Plugin.php`
- Test: `tests/js/banner.test.ts`, `tests/js/modal.test.ts`, `tests/js/placeholder.test.ts`, `tests/js/api.test.ts`, `tests/php/Frontend/AssetsTest.php`

**Interfaces:**
- Consumes: store (Task 6), activator (Task 7), consent-mode (Task 8), `StyleSettings::to_css` (Task 9), `Settings`, `ServiceLibrary`.
- `Assets::enqueue(): void` — when `should_rewrite()`: prints `<style id="agc-vars">` from `to_css`, enqueues `assets/build/frontend.js` (defer, in head, before other scripts via priority) and `frontend.css`, prints `window.agcConfig` JSON (`AgcConfig` from Task 6/7; excludes services in `services_hidden` from the UI list but keeps their patterns).
- `index.ts` flow: read state ⇒ if valid: activate + pushConsentUpdate + mount floating button; else mount banner. Every choice: `applyChoice` ⇒ `writeConsent` ⇒ `activate` ⇒ `pushConsentUpdate` ⇒ `logConsent` (Task 12) ⇒ dispatch `agc:consent` on `document` with `detail: state`.
- `banner.ts`: `mountBanner(cfg, onChoice: (m: Method) => void, onPrefs: () => void): HTMLElement`. Root `.agc-root` with `role="region"` `aria-label`; buttons Accept/Reject share class `agc-btn agc-btn--choice`; Preferences `agc-btn agc-btn--secondary`; order from style `button_order` (`cfg.buttonOrder`). Layout `popup` uses `role="dialog"` `aria-modal="true"` and focus trap.
- `modal.ts`: `openModal(cfg, state, onSave: (choices: Record<string,boolean>) => void): void` — `role="dialog"`, `aria-modal`, labelled by title, focus trapped, Esc closes (no choice recorded), returns focus to opener; category switches (`role="switch"`, `aria-checked`) with expandable per-service switches; shows the consent ID and, when GPC is active, the line "Your browser's Global Privacy Control signal is on, so marketing is off unless you turn it on here."; Necessary shown on and disabled; when `creditLink` is true, a small "Consent by Augrafi" link in the modal footer.
- `placeholder.ts`: `mountPlaceholders(cfg, isAllowed, onAllowService: (id: string, remember: boolean) => void): void` — replaces each `iframe.agc-blocked` (not allowed) with `.agc-placeholder` keeping aspect ratio, service name, text, "Load content" button and "Always allow {name}" checkbox. Not remembered ⇒ load that iframe only, no cookie write, no log. Remembered ⇒ `applyChoice('embed_placeholder', …, {[id]: true})` path.
- `floating.ts`: `mountFloating(cfg, onOpen): void` (hidden when `floatingButton` false); `aria-label` "Cookie settings".
- `api.ts`: `window.agcConsent = { get(): ConsentState|null, has(key): boolean, open(): void }`.
- Size budget: built `frontend.js` + `frontend.css` ≤ 25 KB gzipped (checked in Task 19).

- [ ] **Step 1: Write failing tests:**
  - banner: `renders accept reject and preferences`, `accept and reject share the same class`, `button order follows config`, `reject records reject_all`.
  - modal: `focus is trapped and Esc closes without saving`, `necessary switch is disabled and on`, `category switch toggles its services`, `shows GPC notice when active`, `save calls onSave with service map`.
  - placeholder: `replaces blocked iframe with placeholder`, `load without remember loads one iframe and writes no cookie`, `load with remember writes consent for that service only` (other marketing services stay off).
  - api: `has returns category result`, `open opens modal`, `agc:consent fires with state`.
  - PHP Assets: `test_config_hides_hidden_services_from_ui_but_keeps_patterns`, `test_nothing_printed_when_disabled`.
- [ ] **Step 2:** Run `npx vitest run tests/js && vendor/bin/phpunit --filter AssetsTest`; expected FAIL.
- [ ] **Step 3:** Implement; CSS reads only `--agc-*` variables; mobile (<600px) renders all layouts as a full-width bottom sheet.
- [ ] **Step 4:** Run; expected PASS. Run `npm run build`; expected `assets/build/frontend.js` and `.css` produced.
- [ ] **Step 5:** Commit `feat: banner, preferences modal and embed placeholders`.

### Task 11: Consent log storage

**Files:**
- Create: `src/Log/LogTable.php`, `src/Log/LogRepository.php`, `src/Log/IpHasher.php`, `src/Log/RetentionCron.php`
- Modify: `src/Plugin.php` (activation hook installs table; `plugins_loaded` upgrades on `agc_db_version` mismatch; schedule `agc_purge_log` daily)
- Test: `tests/php/Log/LogRepositoryTest.php`, `tests/php/Log/IpHasherTest.php`

**Interfaces:**
- Table `{$wpdb->prefix}agc_consent_log`: `id BIGINT UNSIGNED AUTO_INCREMENT PK`, `consent_id CHAR(36)`, `created_at DATETIME (UTC)`, `policy_version INT`, `choices LONGTEXT (JSON)`, `method VARCHAR(20)`, `gpc TINYINT(1)`, `path VARCHAR(255)`, `ip_hash CHAR(16)`, `ua_family VARCHAR(64)`; indexes on `consent_id`, `created_at`, `method`.
- `IpHasher::hash(string $ip): string` — `substr(hash_hmac('sha256', $ip, wp_salt('nonce') . 'agc'), 0, 16)`.
- `LogRepository::__construct(\wpdb $db)`; `insert(array $row): int`; `query(array $filters, int $page, int $per_page): array{rows: array, total: int}` (filters: `from`, `to`, `method`, `consent_id`); `counts(string $from, string $to): array` (per method); `export_rows(array $filters): \Generator`; `purge_older_than(int $months): int`.
- `ua_family(string $ua): string` static helper on `LogRepository` returning e.g. `Chrome / Windows` (simple token matching; no version numbers).

- [ ] **Step 1: Write failing tests** (fake `wpdb` capturing `prepare`/`insert` calls in `tests/php/Fakes/FakeWpdb.php`): `test_insert_never_contains_raw_ip`, `test_path_trimmed_to_path_only` (query string removed), `test_query_builds_prepared_filters`, `test_purge_uses_months_cutoff`, `test_ua_family_strips_versions`, `test_ip_hash_stable_and_16_chars`.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter 'Log|IpHasher'`; expected FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run; expected PASS.
- [ ] **Step 5:** Commit `feat: consent log storage and retention`.

### Task 12: Public consent REST endpoint and front-end logger

**Files:**
- Create: `src/Rest/ConsentController.php`, `assets/src/frontend/logger.ts`
- Modify: `src/Plugin.php`, `assets/src/frontend/index.ts`
- Test: `tests/php/Rest/ConsentControllerTest.php`, `tests/js/logger.test.ts`

**Interfaces:**
- `POST /wp-json/agc/v1/consent`, `permission_callback` `__return_true`. Body: `{id, v, s, m, gpc, path}`. Validates: `id` uuid v4; `v` equals current policy version; `m` in the four methods; `s` keys are known service ids, values bool; `path` ≤ 255 chars. Rate limit: 30 requests per hour per `ip_hash` via transient `agc_rl_<hash>` ⇒ 429. Returns `201 {ok:true}`.
- `logger.ts`: `logConsent(state, cfg): void` using `navigator.sendBeacon` with JSON Blob, fallback `fetch(…, {keepalive:true})`; never throws.

- [ ] **Step 1: Write failing tests:** `test_valid_payload_inserts_row`, `test_rejects_bad_uuid`, `test_rejects_unknown_method`, `test_rejects_stale_version`, `test_unknown_service_keys_dropped`, `test_rate_limited_after_30`; JS `uses sendBeacon`, `falls back to fetch`, `never throws when both fail`.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter ConsentControllerTest && npx vitest run tests/js/logger.test.ts`; expected FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run; expected PASS.
- [ ] **Step 5:** Commit `feat: log consent decisions via REST`.

### Task 13: Agency mode and admin REST API

**Files:**
- Create: `src/Access/AgencyMode.php`, `src/Rest/AdminController.php`
- Modify: `src/Plugin.php` (activation: add activating user id to `agency_users` if empty)
- Test: `tests/php/Access/AgencyModeTest.php`, `tests/php/Rest/AdminControllerTest.php`

**Interfaces:**
- `AgencyMode::is_agency_user(int $user_id): bool`; `AgencyMode::restricted_settings(): string[]` = `['custom_rules','services_necessary','consent_mode','disable_for_admins','agency_mode','agency_users','delete_data_on_uninstall']`; `restricted_style(): string[]` = `['custom_css']`; `filter_for_user(array $data, array $restricted, int $user_id): array` (removes restricted keys when agency mode on and user isn't agency); `can_claim(): bool` (true when `agency_users` has no existing user with `manage_options`); `claim(int $user_id): void` (adds user, logs `{user_id, time}` to option `agc_agency_claims`).
- Admin endpoints (all require `manage_options`; restricted keys stripped on read and silently ignored on write for non-agency users):
  - `GET/POST agc/v1/settings` ⇒ `Settings`.
  - `GET/POST agc/v1/style`, `GET agc/v1/style/export`, `POST agc/v1/style/import`, `GET agc/v1/style/presets`, `GET agc/v1/style/match-site` (Task 16).
  - `GET agc/v1/services` (library + effective categories + hidden flags).
  - `POST agc/v1/scan` (Task 14).
  - `GET agc/v1/log?from&to&method&consent_id&page`, `GET agc/v1/log/counts`, `GET agc/v1/log/export` (CSV stream, columns: created_at, consent_id, method, gpc, policy_version, choices, path, ua_family).
  - `POST agc/v1/policy/bump` ("Ask everyone again").
  - `GET agc/v1/me` ⇒ `{agency: bool, agency_mode: bool, can_claim: bool}`; `POST agc/v1/agency/claim`.

- [ ] **Step 1: Write failing tests:** `test_activator_becomes_agency_user`, `test_non_agency_admin_cannot_change_consent_mode`, `test_non_agency_admin_does_not_see_custom_rules`, `test_non_agency_cannot_set_custom_css`, `test_agency_user_can_change_everything`, `test_agency_mode_off_shows_all`, `test_non_agency_cannot_turn_agency_mode_off`, `test_claim_only_when_no_agency_admin_left`, `test_editor_role_gets_403`, `test_csv_export_has_header_row`.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter 'AgencyMode|AdminController'`; expected FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run; expected PASS.
- [ ] **Step 5:** Commit `feat: agency mode and admin REST API`.

### Task 14: Site scan and conflict detection

**Files:**
- Create: `src/Scan/Scanner.php`, `src/Conflicts/ConflictDetector.php`
- Modify: `src/Rest/AdminController.php` (`POST agc/v1/scan`, and `conflicts` array added to `GET agc/v1/me`); warnings are displayed by the Dashboard in Task 17
- Test: `tests/php/Scan/ScannerTest.php`, `tests/php/Conflicts/ConflictDetectorTest.php`

**Interfaces:**
- `Scanner::__construct(ServiceLibrary $lib, callable $fetch)` (`$fetch(string $url): ?string`, default wraps `wp_remote_get` with 10s timeout, `sslverify` false for loopback, query arg `agc_scan=1`); `Scanner::urls(): string[]` (home + up to 20 most recent published pages/posts); `Scanner::run(): array{found: array<string,string[]>, errors: string[]}` (service id ⇒ URLs where seen). Matching runs on raw (un-rewritten) HTML: `Exclusions::should_rewrite()` returns false when `agc_scan=1` and a valid one-time token (transient `agc_scan_token`) is present.
- `ConflictDetector::active(): string[]` — names of active plugins among: `complianz-gdpr`, `cookie-law-info` (CookieYes), `cookiebot`, `borlabs-cookie`, `gdpr-cookie-compliance`, `real-cookie-banner`, `cookie-notice`.

- [ ] **Step 1: Write failing tests:** `test_scan_finds_ga4_and_youtube_on_fixture_pages`, `test_scan_reports_fetch_errors_without_failing`, `test_scan_caps_at_21_urls`, `test_scan_token_disables_rewriting_once`, `test_conflict_detects_complianz`, `test_conflict_empty_when_none`.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter 'Scanner|Conflict'`; expected FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run; expected PASS.
- [ ] **Step 5:** Commit `feat: site scan and conflict warnings`.

### Task 15: Admin app — style panel with live preview

**Files:**
- Create: `src/Admin/Menu.php`, `assets/src/admin/index.tsx`, `assets/src/admin/api.ts`, `assets/src/admin/Styler/*.tsx`, `assets/src/admin/Preview/Preview.tsx`
- Test: `tests/js/admin/styler.test.tsx` (Vitest + @testing-library/react)

**Interfaces:**
- Admin menu "Augrafi Consent" (dashicon `dashicons-shield`) with subpages: Dashboard, Setup wizard, Style, Banner text, Consent log, Advanced (agency only), Agency (agency only). Single React root `#agc-admin` with `data-page`.
- `api.ts`: typed wrappers over Task 13 endpoints using `@wordpress/api-fetch`; `getMe()` decides which controls render.
- Preview renders the real front-end modules (`mountBanner`, `openModal`, `mountPlaceholders`, `mountFloating` from Task 10) inside a shadow root with CSS from a client-side `toCss(style)` mirroring PHP `to_css` (shared variable names). Tabs: Banner, Preferences, Embed placeholder, Floating button. Desktop/mobile width toggle.
- Controls per spec 7.5 grouped: Layout, Colours, Typography, Shape, Buttons, Logo, Floating button, Presets (+ "Match my site", Task 16), Import/Export, Custom CSS (agency only). Contrast warnings shown inline next to the offending colour pair.

- [ ] **Step 1: Write failing tests:** `changing primary colour updates preview variable`, `contrast warning appears for #ccc on #fff`, `custom css field hidden for non-agency`, `preset click applies preset values`, `save posts to /agc/v1/style`.
- [ ] **Step 2:** Run `npx vitest run tests/js/admin/styler.test.tsx`; expected FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run; expected PASS. `npm run build` succeeds.
- [ ] **Step 5:** Commit `feat: style panel with live preview`.

### Task 16: Divi 5 integration and "Match my site"

**Files:**
- Create: `src/Style/SiteMatcher.php`, `src/Divi/Divi5Integration.php`, `assets/src/divi/preferences-link/*`
- Modify: `src/Rest/AdminController.php` (`match-site`), `src/Plugin.php`
- Test: `tests/php/Style/SiteMatcherTest.php`

**Interfaces:**
- `SiteMatcher::match(): array` returns a partial style (`colors.*`, `font_family`) or `[]`. Order: Divi 5 global colours/variables and global fonts (read from Divi 5's stored global data; confirm option names against Divi 5 source and keep them in constants at the top of the class) ⇒ `wp_get_global_settings()` palette + body font from `theme.json` ⇒ `[]`. Role mapping: primary ⇒ `primary_bg`; contrast-checked text colour (`#000`/`#fff` whichever has higher ratio) ⇒ `primary_text`; base/background ⇒ `bg`; body text ⇒ `text`; secondary/accent ⇒ `link`.
- Divi 5 module "Cookie Preferences Link" (text, alignment, uses Divi typography options) renders `[agc_preferences_link]` output. Registered only when Divi 5 is active (detect via Divi 5 version constant; Divi 4 ⇒ no module).
- E2E for the module requires a Divi 5 zip (commercial; not downloadable here): read path from env `DIVI5_ZIP`; tests skip when unset.

- [ ] **Step 1: Write failing tests:** `test_divi5_globals_mapped_to_style`, `test_theme_json_fallback`, `test_no_source_returns_empty`, `test_primary_text_picks_readable_colour`.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter SiteMatcherTest`; expected FAIL.
- [ ] **Step 3:** Implement matcher and module.
- [ ] **Step 4:** Run; expected PASS.
- [ ] **Step 5:** Commit `feat: Divi 5 integration and match my site`.

### Task 17: Wizard, banner text, log, advanced and agency screens; shortcodes; uninstall

**Files:**
- Create: `assets/src/admin/Wizard/*.tsx`, `assets/src/admin/Texts/*.tsx`, `assets/src/admin/Log/*.tsx`, `assets/src/admin/Advanced/*.tsx`, `assets/src/admin/Agency/*.tsx`, `assets/src/admin/Dashboard/*.tsx`, `src/Frontend/Shortcodes.php`, `uninstall.php`
- Test: `tests/js/admin/wizard.test.tsx`, `tests/js/admin/log.test.tsx`, `tests/php/Frontend/ShortcodesTest.php`, `tests/php/UninstallTest.php`

**Interfaces:**
- Wizard steps exactly as spec 7.4 (Welcome, Your visitors, Your business, Your tools, Your look, Done). "Your business" offers "Create a Cookie Policy page" ⇒ creates a draft page containing `[agc_cookie_declaration]` and stores `cookie_policy_page_id`. "Your tools" calls scan, shows service cards with category and a tick (unticking ⇒ `services_hidden`). "Done" sets `wizard_done` and `enabled` true. Re-runnable from Dashboard.
- Dashboard: status (on/off), conflict warnings (Task 14), policy version + "Ask everyone again", last-30-days counts.
- Log screen: filters, table, consent ID lookup, CSV export, retention months (agency only? no — visible to all).
- Advanced (agency only): custom rules editor, reclassify-as-Necessary with reason, Consent Mode Basic/Advanced with explanation, disable for admins, credit link, delete data on uninstall.
- Agency (agency only): agency mode switch, agency users list (add/remove by user), claim log.
- Shortcodes: `[agc_preferences_link text=""]` ⇒ `<a href="#" data-agc-open>`; `[agc_do_not_sell_link]` renders only when `us` in `regions` (opens modal with marketing off); `[agc_cookie_declaration]` ⇒ table grouped by category: service name, purpose, cookies, privacy link (excludes `services_hidden`). Also a nav-menu item option: custom link `#agc-preferences` handled by front-end. Front-end `index.ts` binds `[data-agc-open]` and `a[href="#agc-preferences"]` / `#agc-do-not-sell`.
- `uninstall.php`: delete `agc_settings`, `agc_style`, `agc_db_version`, `agc_agency_claims`, transients `agc_%`, unschedule cron; drop log table only when `delete_data_on_uninstall`.

- [ ] **Step 1: Write failing tests:** wizard `finishing enables banner`, `unticking a service saves it to services_hidden`, `create policy page button posts page`; log `export link includes filters`; PHP `test_do_not_sell_hidden_without_us_region`, `test_declaration_excludes_hidden_services`, `test_uninstall_keeps_log_table_by_default`, `test_uninstall_drops_table_when_opted_in`.
- [ ] **Step 2:** Run `npx vitest run tests/js/admin && vendor/bin/phpunit --filter 'Shortcodes|Uninstall'`; expected FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run; expected PASS.
- [ ] **Step 5:** Commit `feat: wizard, admin screens, shortcodes and uninstall`.

### Task 18: Updater, i18n strings, and end-to-end suite

**Files:**
- Create: `src/Update/Updater.php`, `src/I18n/StringRegistry.php`, `languages/augrafi-consent.pot`, `tests/e2e/blueprint.json`, `tests/e2e/fixtures/trackers-page.html`, `tests/e2e/*.spec.ts`, `playwright.config.ts`
- Test: `tests/php/Update/UpdaterTest.php`, `tests/e2e/*.spec.ts`

**Interfaces:**
- `Updater::boot(string $plugin_file): void` — Plugin Update Checker v5 pointed at constant `AGC_UPDATE_URL` (default: URL of a JSON metadata file on a public release repo/site; value supplied by the agency at release time, defined in `augrafi-consent.php`). No token. Filter `agc_update_url` allows override; filter `agc_update_request_args` is the future hook for a licence key.
- `StringRegistry::register(): void` — when WPML (`icl_register_string`) or Polylang (`pll_register_string`) exists, register every `texts.*` value under context "Augrafi Consent"; front-end config uses translated values.
- E2E: Playground CLI (`npx @wp-playground/cli server --blueprint tests/e2e/blueprint.json --mount .:/wordpress/wp-content/plugins/augrafi-consent`) with a page containing GA4, Meta Pixel, Hotjar and a YouTube iframe; plus WP Super Cache (free, installable by blueprint) for the cached run.
- Specs:
  - `no-tracking-before-consent.spec.ts` — record network: no requests to `googletagmanager.com`, `facebook.net`, `hotjar.com`, `youtube.com` before a choice.
  - `accept-reject.spec.ts` — Accept ⇒ those requests occur and `gtag` consent update granted; Reject ⇒ none occur; reload keeps choice; consent row exists via `GET agc/v1/log` as admin.
  - `embed.spec.ts` — placeholder load without remember loads YouTube only for that view.
  - `gpc.spec.ts` — context with `Sec-GPC: 1` and `navigator.globalPrivacyControl=true` init script ⇒ Accept all leaves Meta Pixel unloaded.
  - `version-bump.spec.ts` — after "Ask everyone again", banner reappears.
  - `cache.spec.ts` — with page cache on, visitor A accepts, visitor B (new context) still sees banner and no trackers.
  - `agency.spec.ts` — second administrator cannot see Advanced menu; direct REST POST of `consent_mode` is ignored.
  - `a11y.spec.ts` — axe on banner, modal, placeholder: zero serious/critical violations; keyboard-only flow can reach and press Reject.
  - `divi5.spec.ts` — skipped unless `DIVI5_ZIP` set: builder loads without rewriting; Match my site returns colours; module renders link.

- [ ] **Step 1: Write failing tests:** `test_update_url_filterable`, `test_no_auth_header_sent`; write the E2E specs above.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter UpdaterTest && npm run test:e2e`; expected FAIL on updater; E2E reveals any integration gaps — fix within the owning module.
- [ ] **Step 3:** Implement Updater and StringRegistry; generate POT with `wp i18n make-pot` (via `npx @wp-playground/cli` or `wp-cli` phar).
- [ ] **Step 4:** Run full suite: `vendor/bin/phpunit && npx vitest run && npm run test:e2e -- --trace off`; expected all PASS (Divi spec skipped without zip).
- [ ] **Step 5:** Commit `feat: updater, translations and E2E suite`.

### Task 19: Release build

**Files:**
- Create: `bin/build-release.sh`, `README.md` (agency-facing: install, release, update URL setup), `readme.txt` (WordPress plugin readme, used for update changelog)

**Interfaces:**
- `bin/build-release.sh <version>`: sets version in header + `AGC_VERSION`, runs `composer install --no-dev -o`, `npm ci && npm run build`, fails if `gzip -c assets/build/frontend.js assets/build/frontend.css | wc -c` > 25600, zips to `dist/augrafi-consent-<version>.zip` excluding `tests/`, `assets/src/`, `node_modules/`, `docs/`, dotfiles, and writes `dist/update.json` (`name`, `version`, `download_url` placeholder from `AGC_RELEASE_BASE_URL` env, `requires`, `requires_php`, `sections.changelog`).

- [ ] **Step 1:** Write the script; run `bin/build-release.sh 1.0.0`; expected: zip and `update.json` created, size check prints value ≤ 25600 and exits 0.
- [ ] **Step 2:** Install the zip into a fresh Playground (`--blueprint` with `installPlugin` from the zip) and run `no-tracking-before-consent.spec.ts` against it; expected PASS.
- [ ] **Step 3:** Commit `chore: release build script`.
