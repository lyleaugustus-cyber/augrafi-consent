# Consent Plugin for WordPress: Design

Date: 2026-11-30
Status: Ready for approval
Name: **Augrafi Consent** (slug `augrafi-consent`, prefix `agc_`). Confirmed final.

---

## 1. Intent and why

An agency-owned cookie consent plugin, branded as the agency's own, installed on the WordPress (mostly Divi) sites the agency builds and maintains for clients. It replaces third-party consent tools (Complianz, CookieYes and similar) so that:

- the banner looks like part of the client's site, not a third-party widget;
- clients can set it up and restyle it themselves without calling the agency;
- the agency owns the product and can present it as part of its offer and care plan.

Success: a non-technical client installs or activates it, completes a short wizard, matches it to their brand in a few minutes, and the site no longer fires tracking before consent, without anyone pasting code.

## 2. Goals

1. Compliant consent for **GDPR (EU/UK), POPIA (South Africa) and CCPA/CPRA (California)** out of the box.
2. **Prior blocking**: no non-essential script, pixel or embed runs before the visitor consents to its category.
3. **Easy setup** via a first-run wizard that a non-technical client can finish in about 5 minutes.
4. **Easy styling** via a visual style panel with live preview, including a one-click "match my site" that reads Divi global colours and fonts.
5. **Proof of consent**: a log of each consent decision, exportable as CSV.
6. **Google Consent Mode v2** support so Google Ads and GA4 keep working in the EEA.
7. Works on cached sites (WP Rocket, LiteSpeed Cache, Cloudflare page cache, SiteGround Optimizer).

## 3. Non-goals (v1)

- Licensing, licence keys, payments, sales page. (Distribution decision: own clients only.)
- WordPress.org listing.
- Per-country banners via geolocation. v1 shows one strict opt-in banner to everyone.
- Automatic cookie-policy or privacy-policy *text generation*. v1 ships a cookie declaration table shortcode (lists services and cookies) but not legal prose.
- IAB TCF v2.2 framework (needed only for programmatic ad networks).
- Multisite network-wide settings (works per site; network admin not specially supported).
- A remote cookie scanner service.

## 4. Anti-goals (failure even if it "works")

- Tracking fires before consent on a default install. This is the one thing the plugin exists to prevent.
- "Reject" is harder to find or weaker-looking than "Accept" (dark pattern; non-compliant under GDPR/POPIA guidance). Styling controls must not allow hiding Reject on the first layer.
- Clients need to edit code, paste script tags or understand categories to get a working setup.
- The plugin noticeably slows the site (front-end payload must stay small; see Constraints).
- A cached page serves one visitor's consent state to another.
- The plugin breaks the Divi Visual Builder or the WP admin.

## 5. Constraints

- **Platform**: WordPress 6.3+, PHP 7.4+ (tested to 8.3). Must work with any theme; Divi gets extra integration.
- **Front-end weight**: banner JS + CSS under ~25 KB gzipped combined, no jQuery, no external requests (no CDN, no Google Fonts fetch unless the site already loads that font).
- **No external services**: everything runs on the client's own site. Consent logs stay in the site's database.
- **Accessibility**: banner and preferences modal meet WCAG 2.2 AA: keyboard operable, focus trapped in modal, visible focus, `role="dialog"` with labels, contrast checked in the style panel (warning when a colour pair fails AA).
- **Translatable**: all strings through WordPress i18n (`augrafi-consent` text domain); banner text editable in settings. Compatible with WPML/Polylang string translation (register strings). *Minor, my call.*
- **Updates**: source code lives in a private GitHub repository; built release zips are published to a separate **public release-only repo** (or a static `update.json` + zip on the agency's own site), and client sites check that with the Plugin Update Checker library. No token sits on client sites. *(My call, from builder check: the PHP is readable on every client site anyway, so a token protects nothing and is a liability.)* Code structured so a licence check can be added to the updater later without touching the rest.

## 6. Approaches considered (script blocking)

| Approach | How it works | Trade-off |
|---|---|---|
| **A. Server-side HTML rewriting (chosen)** | Output buffer on the front end. Before the page is sent, matching `<script>`, `<iframe>`, `<img>` (pixels) and `<noscript>` tags are neutralised (`type="text/plain"`, `src` → `data-agc-src`, tagged with a category). A small front-end script re-activates them once the visitor consents to that category. | Catches scripts from themes, Divi modules, other plugins and hard-coded snippets. Cache-safe because every visitor gets the same blocked HTML and consent is applied in the browser. Cost: a regex/HTML pass on each uncached page render (small), and some care needed with inline scripts that depend on each other. |
| B. Browser-only blocking | A script in `<head>` watches the DOM (MutationObserver) and pauses scripts as they appear. | Lighter, but scripts earlier in `<head>` or injected before the observer runs slip through. Not reliable enough for prior blocking. Rejected. |
| C. Google Tag Manager only | Rely on GTM's consent settings and Consent Mode. | Only covers tags inside GTM; client sites commonly have tags added by plugins or Divi integrations. Rejected as the sole method; still supported as a signal (Consent Mode). |

**Chosen: A**, plus Consent Mode v2 signalling and a browser-side fallback (B-style observer) only for scripts injected *after* page load by other JS.

## 7. Decided parts of the how

### 7.1 Legal behaviour (v1)

- **One mode everywhere: strict opt-in.** Non-essential categories are off until the visitor chooses. This satisfies GDPR and POPIA, and over-satisfies CCPA.
- **CCPA extras**: a "Do Not Sell or Share My Personal Information" link (footer shortcode/widget + menu-item option) that opens preferences with marketing off; honour the **Global Privacy Control** (`navigator.globalPrivacyControl`) signal by treating it as "reject marketing" and showing a small acknowledgment in the preferences modal.
- **Wizard question "Where are your visitors?"** (EU/UK, South Africa, California/USA, elsewhere) drives which notices and links are switched on (e.g. the Do Not Sell link appears only if USA is ticked). It does *not* change the opt-in behaviour in v1.
- **Categories (fixed in v1)**: Necessary (always on, not toggleable), Preferences, Analytics, Marketing. Each has editable description text.
- **Consent is stored per service, shown per category.** *(My call, from builder check.)* The preferences modal has a toggle per category and, expandable under it, a toggle per service. A category toggle sets all its services. The stored state, log `choices`, `agc_has_consent()` and the JS API all work at service level (`has('youtube')`) and category level (`has('marketing')` = true only if every service in it is on). Consent Mode maps from categories: a Google signal is granted only when the whole category is granted.
- **Embed placeholders consent to that one service only**, never the whole category. "Load content" with "Always allow YouTube" unticked loads that embed for this page view only, sets nothing and logs nothing. Ticked, it sets consent for that service and writes a log entry with method `embed_placeholder`.
- **GPC**: *(my call)* when `navigator.globalPrivacyControl` is true, the banner still shows (other categories still need a choice), Marketing services are pre-set off and "Accept all" does not switch them on. The visitor can still switch Marketing on by hand in the preferences modal. GPC overrides an earlier stored Marketing "on" when that consent was given via Accept all, not by hand. No log entry is written for GPC alone; the visitor's next choice is logged with `gpc: true` on the record.
- **First layer buttons**: Accept all, Reject all, Preferences. Accept and Reject must use the same style (enforced: the style panel styles them as one "primary choice" style; Preferences uses a secondary style).
- **Consent lifetime**: 12 months by default (configurable 1–12 months). Re-prompt when the policy version changes.
- **Policy version**: bumped automatically when categories/services change or manually by the admin ("Ask everyone again" button).
- **Withdrawal**: a floating "cookie settings" button (style and position configurable, can be hidden if a footer link is used instead) and a `[agc_preferences_link]` shortcode.

### 7.2 Script and embed blocking

- **Service library**: a bundled JSON list of known services, each with name, category, URL/inline patterns, cookies set, privacy-policy link, and Consent Mode mapping. v1 list: Google Analytics 4, Google Tag Manager, Google Ads, Meta Pixel, LinkedIn Insight, TikTok Pixel, Pinterest Tag, Microsoft Clarity, Hotjar, HubSpot tracking, Mailchimp popup, YouTube, Vimeo, Google Maps, Google reCAPTCHA (Necessary by default with a note), Facebook embeds, Instagram embeds, X/Twitter embeds, Calendly, Spotify, SoundCloud.
- **Detection**: on activation and on demand ("Scan my site"), the plugin fetches the homepage plus up to 20 recent published pages/posts server-side (loopback request), runs the same matcher, and lists services found. The client confirms them in the wizard. Matching at runtime always uses the full library, so a service found later is still blocked.
- **Unticking a service in the wizard** only removes it from the cookie declaration and the preferences modal list. It stays blocked. *(My call: safe default; a wrong untick can never let tracking through.)* If blocking breaks something (e.g. a form using reCAPTCHA), the fix is to reclassify that service as Necessary on the advanced screen, which shows it as "always on" with a reason field.
- **Conflict check**: on activation and on the dashboard, detect active consent plugins (Complianz, CookieYes, Cookiebot, Borlabs, GDPR Cookie Compliance, Real Cookie Banner) and show a warning to deactivate them. No import of their settings or visitor consents in v1; returning visitors are asked once. *(My call.)*
- **Custom blocking**: an advanced screen where the admin adds a URL fragment or script keyword and picks a category. (For the agency, not expected of clients.)
- **Re-activation order**: blocked scripts are re-inserted in original document order; inline scripts wait for the external script they follow when they were adjacent in the source. *Builder detail.*
- **Embeds**: blocked iframes are replaced by a placeholder sized to the original (aspect-ratio kept) showing the service name, a short line of text and a "Load content" button. Clicking it consents to that category (with a "remember for all X" checkbox). Placeholder follows the banner style.
- **Exclusions**: no rewriting in wp-admin, REST/AJAX responses, feeds, XML sitemaps, the Divi Visual Builder (`et_fb` query var), Customizer previews, or for logged-in admins when "Disable for admins" is on (default off, so admins see what visitors see).

### 7.3 Google Consent Mode v2

- Output `gtag('consent','default', {...all denied..., wait_for_update: 500})` as the first thing in `<head>` (before any blocked or unblocked Google tag).
- On choice, call `gtag('consent','update', {...})` mapping: Analytics → `analytics_storage`; Marketing → `ad_storage`, `ad_user_data`, `ad_personalization`; Preferences → `functionality_storage`, `personalization_storage`. `security_storage` always granted.
- Setting: "Google Consent Mode: Advanced / Basic". **Basic (default)**: Google tags are blocked until consent (via 7.2). **Advanced**: Google tags load immediately in denied state and send cookieless pings; documented in-plugin as a choice for the site owner. *Default Basic is my call: it's the safer legal reading.*
- Also push a `agc_consent_update` event to `dataLayer` so GTM users can trigger tags.

### 7.4 Setup wizard (first run, re-runnable)

1. **Welcome** – what the plugin does, in plain words.
2. **Your visitors** – region checkboxes (see 7.1).
3. **Your business** – company name, contact email, privacy policy page (page picker; offer to create a draft "Cookie Policy" page containing the declaration shortcode).
4. **Your tools** – runs the site scan, shows services found as cards with their category; client can untick false positives or add from the library list.
5. **Your look** – pick a layout (bottom bar, bottom-left box, centre popup), click "Match my site" (Divi) or pick colours; live preview.
6. **Done** – turn banner on; link to the style panel and log.

Banner stays off until the wizard is finished or the admin switches it on, so a half-configured banner never shows. *My call.*

### 7.5 Style panel

Admin page with controls on the left and a live, interactive preview on the right (banner, preferences modal, embed placeholder, floating button: tabbed).

Controls:
- Layout: bar (top/bottom), box (4 corners), centre popup; width for box; mobile behaviour (full-width bottom sheet).
- Colours: background, text, link, primary button bg/text, secondary button bg/text/border, toggle on-colour, overlay colour/opacity (popup).
- Typography: inherit site font (default) or choose from fonts already loaded by the site; base size.
- Shape: corner radius (banner, buttons separately), border, shadow strength.
- Buttons: style preset (solid, outline, pill, text-link for Preferences only), label text, order (Reject–Accept or Accept–Reject; same visual weight enforced).
- Logo/icon: optional image, size.
- Floating button: icon choice, position, show/hide.
- Text: title, message (limited rich text: bold, link), button labels, category descriptions.
- Custom CSS box (for the agency).
- **Presets**: 4–6 bundled starting looks (e.g. Minimal light, Minimal dark, Rounded card, Bold bar, Glass) and **"Match my site"** which reads Divi 5 global colours/fonts or, for non-Divi themes, `theme.json` palette and the theme's body font.
- **Export/import style** as JSON so the agency can reuse a look across clients. *My call; cheap and useful for an agency.*
- Contrast checker: inline warning when text/background pairs fail WCAG AA.

Styles are emitted as CSS custom properties on a single root element; the banner CSS reads only those variables. No inline style per element.

### 7.6 Consent log

- Custom table `{prefix}agc_consent_log`: id, consent_id (random UUID stored in the visitor's consent cookie), timestamp (UTC), policy_version, choices (JSON of category → bool), method (accept_all / reject_all / custom / gpc / embed_placeholder), page URL (path only), hashed IP (salted SHA-256, truncated; raw IP never stored), user agent family (browser + OS only).
- Written via a REST endpoint (`/wp-json/agc/v1/consent`) with nonce-free but rate-limited posting (per hashed IP), since visitors are anonymous.
- Admin screen: filter by date/method, view counts (accept/reject/custom rates), export CSV, look up by consent ID (visitor can see their ID in the preferences modal).
- Retention: auto-delete entries older than a configurable period (default 3 years, matching common proof-of-consent guidance). *My call.*

### 7.7 Front-end storage

- First-party cookie `agc_consent` (JSON: consent_id, version, timestamp, categories), `SameSite=Lax`, `Secure` on HTTPS, lifetime from 7.1. Cookie rather than localStorage so server-side code and other plugins can read it.
- JS API for developers: `window.agcConsent.get()`, `.has('analytics')`, `.open()`, and a `agc:consent` DOM event. PHP helper `agc_has_consent('marketing')`.

### 7.8 Divi integration (Divi 5 only)

- **Target: Divi 5.** Divi 4 is not specially supported in v1 (the plugin still works there as on any theme: shortcodes, manual colours, theme-agnostic exclusions). Decided by the agency.
- "Match my site" (7.5) reads Divi 5's global colours/variables and global fonts.
- A Divi 5 module "Cookie Preferences Link" (built with Divi 5's module API), plus shortcodes usable in the Theme Builder footer.
- Ensure the Divi 5 Visual Builder and its preview/iframe requests are never blocked or rewritten. The builder must find the exact detection signals for the Divi 5 builder.

### 7.8a Agency mode (permissions)

- Decided by the agency: an **Agency mode** switch, controllable only by the user account(s) that activated the plugin or that are listed as agency users (stored by user ID; settable only by an existing agency user).
- **Agency mode on** (default after activation by the agency): client admins see the wizard, the style panel (minus custom CSS), the banner text, the consent log and the scan. Hidden from them: custom blocking rules, reclassifying services as Necessary, Consent Mode Advanced/Basic, custom CSS, "Disable for admins", updater settings, the agency user list and the switch itself.
- **Agency mode off**: every admin sees everything, with warning labels on risky settings.
- Enforced server-side (REST permission callbacks and settings sanitisation check for agency users), not just hidden in the UI.
- If no agency user remains (e.g. account deleted), the first administrator to open settings sees a prompt to claim agency control; claiming is logged. *(My call; prevents lock-out.)*

### 7.9 Branding of the plugin itself

- Agency name/logo in the admin menu, wizard and a small optional "Consent by [Agency]" link in the preferences modal (off by default). *My call: on-by-default credit links on clients' sites tend to annoy them.*

### 7.10 Updates and code structure

- Private GitHub repo; GitHub Releases as update source via an update-checker library.
- Namespaced PHP (`Augrafi\Consent\…`), autoloaded; separate modules: Settings, Wizard, Styler, Blocker (rewriter + service library), ConsentMode, Log, REST, Updater, Divi integration.
- Admin UI built with WordPress's bundled React (`@wordpress/element`, `@wordpress/components`) via `@wordpress/scripts`; front-end banner in plain TypeScript compiled to a single small bundle.
- Settings stored in one autoloaded option (`agc_settings`) plus `agc_style`; service library shipped as a JSON file in the plugin.
- Clean uninstall: removes options and (if the admin ticks "delete data on uninstall") the log table.

## 8. Testing expectations

- Unit tests (PHPUnit) for the HTML rewriter against fixture pages: GA4 snippet, GTM, Meta Pixel inline + noscript, YouTube iframe, Divi module output, scripts with `async/defer/module`, JSON-LD (must not be touched), inline scripts with no tracker (untouched).
- JS unit tests for consent state, re-activation order, GPC handling, Consent Mode calls.
- End-to-end (Playwright) on a WordPress + Divi test site: no tracker requests before consent; correct requests after each choice; embed placeholder flow; withdrawal; cached page (with a caching plugin active) behaves the same.
- Accessibility check (axe) on banner, modal and placeholder.

## 9. Left to the builder

- Exact HTML parsing approach for the rewriter (regex-based tag matching vs `WP_HTML_Tag_Processor`; prefer `WP_HTML_Tag_Processor` where available on WP 6.3+).
- Exact preset designs and default copy (plain English, friendly, short).
- Admin screen layout details within the WordPress admin look.
- Handling of edge cases in third-party plugins that add trackers via `wp_add_inline_script` dependencies.
- Rate-limit thresholds for the log endpoint.

## 10. Open for later versions

- Per-region banners via geolocation (Cloudflare `CF-IPCountry` header when present, otherwise a bundled lookup).
- Licensing layer and selling beyond own clients.
- Cookie/privacy policy text generator.
- Agency dashboard showing consent stats across all client sites.
