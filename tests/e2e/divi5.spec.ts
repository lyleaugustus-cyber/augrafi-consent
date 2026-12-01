import { expect, test, type Page, type Response } from '@playwright/test';
import { adminApi, BASE, HOSTS, newVisitor, openSite, wpEval } from './helpers';

// Needs the licensed Divi 5 theme: set DIVI5_ZIP to its path (setup.sh installs and activates it, and builds
// the fixture pages from our own markup). Without it the suite is skipped, never faked.
// Verified against Divi 5.19.1. Not covered (BLOCKED): Divi's licence/updates API (WP_HTTP_BLOCK_EXTERNAL keeps the
// site offline, and the builder opens without a licence), and inserting the module from the builder's module picker by
// hand (Divi's builder UI source is not part of the theme zip); what is checked is the module definition the builder is sent.
test.describe('Divi 5', () => {
	test.skip(!process.env.DIVI5_ZIP, 'DIVI5_ZIP is not set: Divi 5 is a licensed theme and is not available to this suite.');

	/** On the server's HTML (the live DOM reorders attributes once the front end has run). */
	const trackersPaused = (html: string) =>
		/<script[^>]*data-agc-service="ga4"[^>]*type="text\/plain"/.test(html) && /<iframe[^>]*class="agc-blocked"[^>]*data-agc-service="youtube"/.test(html);

	const rewritten = (html: string) => /id="agc-config"/.test(html) || /data-agc-service=/.test(html);

	async function login(page: Page): Promise<void> {
		await page.goto('/wp-login.php');
		await page.locator('#user_login').fill('admin');
		await page.locator('#user_pass').fill('admin');
		await page.locator('#wp-submit').click();
		await page.waitForURL(/wp-admin/);
	}

	test('a Divi page keeps trackers paused and shows the banner for visitors', async ({ browser }) => {
		const v = await newVisitor(browser);
		await openSite(v, '/divi-page/');
		// The tracker markup sits in a Divi Code module: it is rewritten in place, not loaded.
		expect(trackersPaused(await (await v.context.request.get('/divi-page/')).text())).toBe(true);
		expect(v.loadedUrl('src=divi')).toBe(false);
		expect(v.loaded(HOSTS.youtube)).toBe(false);
		await v.context.close();
	});

	test('the Visual Builder is not rewritten for a logged-in editor: top window, canvas iframe and previews', async ({ browser }) => {
		const v = await newVisitor(browser);
		const seen: { kind: string; url: string; status: number; html: string }[] = [];
		v.page.on('response', async (res: Response) => {
			const url = res.url();
			if (!url.startsWith(BASE) || !/[?&]et_(fb|pb_preview)=/.test(url)) {
				return;
			}
			const kind = /[?&]app_window=1/.test(url) ? 'canvas' : /[?&]et_pb_preview=/.test(url) ? 'preview' : 'top';
			try {
				seen.push({ kind, url, status: res.status(), html: await res.text() });
			} catch {
				// a body that was never read (aborted navigation) is not evidence either way
			}
		});
		await login(v.page);

		// Control: the same page without the builder params IS rewritten for this editor.
		const control = await v.page.goto('/divi-page/');
		expect(rewritten(await control!.text())).toBe(true);

		await v.page.goto('/divi-page/?et_fb=1&PageSpeed=off', { waitUntil: 'load' });
		const frame = v.page.locator('iframe#et-vb-app-frame');
		await expect(frame).toBeAttached({ timeout: 20_000 });
		expect(await frame.getAttribute('src')).toMatch(/[?&]et_fb=1(&|$)[^#]*[?&]app_window=1|[?&]app_window=1/);
		await expect.poll(() => seen.some((r) => r.kind === 'canvas'), { timeout: 20_000 }).toBe(true);
		// Let the builder boot and fire its preview requests.
		await v.page.waitForLoadState('networkidle', { timeout: 20_000 }).catch(() => undefined);
		await v.page.waitForTimeout(3000);

		const kinds = new Set(seen.map((r) => r.kind));
		expect(kinds.has('top')).toBe(true);
		expect(kinds.has('canvas')).toBe(true);
		for (const r of seen) {
			expect(r.status, r.url).toBe(200);
			expect(rewritten(r.html), `${r.kind} ${r.url}`).toBe(false);
		}
		// What the editor sees inside the canvas: no banner, nothing paused.
		const canvas = v.page.frameLocator('iframe#et-vb-app-frame');
		await expect(canvas.locator('.agc-banner')).toHaveCount(0);
		await expect(canvas.locator('[data-agc-service]')).toHaveCount(0);
		await v.context.close();
	});

	test('an anonymous visitor cannot switch the consent plugin off with builder params', async ({ browser }) => {
		const urls = [
			'/divi-page/?et_fb=1&PageSpeed=off',
			'/divi-page/?et_fb=1&PageSpeed=off&app_window=1',
			'/divi-page/?et_vb_preview_id=9&et_bfb=1&et_block_layout_preview=1',
		];
		for (const url of urls) {
			const v = await newVisitor(browser);
			await v.page.goto(url, { waitUntil: 'load' });
			await v.page.waitForLoadState('networkidle');
			await expect(v.page.locator('.agc-banner'), url).toBeVisible();
			expect(trackersPaused(await (await v.context.request.get(url)).text()), url).toBe(true);
			expect(v.loadedUrl('src=divi'), url).toBe(false);
			expect(v.loaded(HOSTS.youtube), url).toBe(false);
			await v.context.close();
		}
	});

	test('an anonymous visitor gets no unpaused trackers from the builder preview URL either', async ({ browser }) => {
		// With et_pb_preview Divi itself refuses a visitor without a valid nonce (a WordPress error page), so there is nothing to
		// rewrite; what matters is that no raw tracker markup comes back.
		const v = await newVisitor(browser);
		const res = await v.context.request.get('/divi-page/?et_pb_preview=true&et_pb_preview_nonce=abc&et_fb=1');
		const html = await res.text();
		expect(html).not.toMatch(/<script[^>]+src="https:\/\/www\.googletagmanager\.com\/gtag\/js\?id=G-E2ETEST01/);
		expect(html).not.toMatch(/<iframe[^>]+src="https:\/\/www\.youtube\.com\//);
		await v.context.close();
	});

	test('Match my site reads Divi 5 global colours and the body font the way Divi stores them', async ({ playwright }) => {
		const admin = await adminApi(playwright);
		// A fresh Divi: its built-in global colours (Primary, Link, text) are what the site looks like.
		const fresh = await admin.get('agc/v1/style/match-site');
		expect(fresh.source).toBe('divi5');
		expect(fresh.style.colors.primary_bg).toBe('#2ea3f2');

		const before = wpEval('echo json_encode( get_option( "et_divi" ) );');
		try {
			// Real structure (Divi 5.19.1 GlobalData::set_global_colors): `et_divi` option, key et_global_data.global_colors,
			// entries keyed gcid-<uuid>; the built-in colours and fonts are plain keys of the same option.
			wpEval(`
				$o = get_option( "et_divi" );
				$o["et_global_data"]["global_colors"] = [
					"gcid-8ce98ce1-4460-49e4-9cd7-b148b47c216c" => [ "color" => "#ff6600", "folder" => "", "label" => "Brand Primary", "lastUpdated" => "2026-12-01T10:00:00.000Z", "status" => "active", "usedInPosts" => [] ],
					"gcid-27d27316-00ff-460e-9cc1-5df31af25225" => [ "color" => "#fafafa", "folder" => "", "label" => "Page Background", "lastUpdated" => "2026-12-01T10:00:00.000Z", "status" => "active", "usedInPosts" => [] ],
					"gcid-3cf7c930-5f16-4c4e-9613-90a9edb8c65a" => [ "color" => "#abcdef", "folder" => "", "label" => "Old Primary", "lastUpdated" => "2026-12-01T10:00:00.000Z", "status" => "inactive", "usedInPosts" => [] ],
				];
				$o["font_color"] = "#222222";
				$o["link_color"] = "#0066cc";
				$o["body_font"] = "Roboto";
				update_option( "et_divi", $o );
			`);
			// Divi itself reads the same data back (so the structure above is the one Divi uses).
			const divi = wpEval('echo class_exists( "ET\\\\Builder\\\\Packages\\\\GlobalData\\\\GlobalData" ) ? json_encode( ET\\Builder\\Packages\\GlobalData\\GlobalData::get_global_colors() ) : "";');
			if (divi) {
				expect(divi).toContain('#ff6600');
			}

			const res = await admin.get('agc/v1/style/match-site');
			expect(res.source).toBe('divi5');
			const c = res.style.colors;
			expect(c.primary_bg).toBe('#ff6600');
			expect(c.bg).toBe('#fafafa');
			expect(c.text).toBe('#222222');
			expect(c.link).toBe('#0066cc');
			expect(JSON.stringify(res)).not.toContain('#abcdef');
			expect(res.style.font_family).toContain('Roboto');
		} finally {
			wpEval(`update_option( "et_divi", json_decode( '${before.replace(/'/g, "\\'")}', true ) );`);
		}
		await admin.dispose();
	});

	test('the preferences shortcode in a Divi Text module renders and opens the modal', async ({ browser }) => {
		const v = await newVisitor(browser);
		await openSite(v, '/divi-page/');
		// The plugin's own shortcode, not the module's wrapper (the module has its own slug).
		await expect(v.page.locator('.agc-preferences-link-wrap')).toHaveCount(0);
		const link = v.page.locator('.et_pb_text a.agc-preferences-link');
		await expect(link).toHaveText('Cookie choices');
		await link.click();
		await expect(v.page.getByRole('dialog', { name: 'Preferences' })).toBeVisible();
		await v.context.close();
	});

	test('the Cookie Preferences Link module renders and opens the modal', async ({ browser }) => {
		const v = await newVisitor(browser);
		await openSite(v, '/divi-module/');
		const link = v.page.locator('.agc-preferences-link-wrap a.agc-preferences-link');
		await expect(link).toHaveText('Module link');
		await link.click();
		await expect(v.page.getByRole('dialog', { name: 'Preferences' })).toBeVisible();
		await v.context.close();
	});

	test('Divi registers the module for the Visual Builder (backward-compatible module)', async ({ browser }) => {
		const slugs = wpEval('$o = get_option( "et_divi" ); echo json_encode( $o["all_third_party_shortcode_slugs"] ?? [] );');
		expect(JSON.parse(slugs)).toContain('agc_preferences_link_module');

		// The definition the builder receives for third-party modules (its module list), name and fields included.
		const v = await newVisitor(browser);
		let definitions = '';
		v.page.on('response', async (res) => {
			if (res.url().includes('/wp-json/divi/v1/settings-data/after-app-load')) {
				definitions = await res.text().catch(() => '');
			}
		});
		await login(v.page);
		await v.page.goto('/divi-page/?et_fb=1&PageSpeed=off', { waitUntil: 'load' });
		await expect.poll(() => definitions.length, { timeout: 30_000 }).toBeGreaterThan(0);
		expect(definitions).toContain('"agc_preferences_link_module":{"name":"Cookie Preferences Link"');
		await v.context.close();
	});
});
