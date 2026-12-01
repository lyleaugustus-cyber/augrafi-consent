import { expect, test } from '@playwright/test';
import { HOSTS, newVisitor, openSite } from './helpers';

test('no tracker request leaves the browser before a choice', async ({ browser }) => {
	const v = await newVisitor(browser);
	await openSite(v);

	for (const [name, host] of Object.entries(HOSTS)) {
		expect(v.loaded(host), `${name} (${host}) must not be requested before consent. Seen: ${v.requests.join(', ')}`).toBe(false);
	}
	expect(v.requests, 'no third-party request of any kind').toEqual([]);

	// Trackers are present in the page but paused, and the YouTube iframe is replaced by a placeholder.
	await expect(v.page.locator('script[type="text/plain"][data-agc-service="ga4"]').first()).toBeAttached();
	await expect(v.page.locator('script[type="text/plain"][data-agc-service="meta-pixel"]').first()).toBeAttached();
	await expect(v.page.locator('script[type="text/plain"][data-agc-service="hotjar"]').first()).toBeAttached();
	await expect(v.page.locator('.agc-placeholder')).toBeVisible();
	await expect(v.page.locator('iframe[src*="youtube.com"]')).toHaveCount(0);
	await v.context.close();
});

test('no preconnect or dns-prefetch link points at a tracker host before a choice', async ({ browser }) => {
	const v = await newVisitor(browser);
	await openSite(v);
	const hints = await v.page.evaluate(() =>
		Array.from(document.querySelectorAll('link[rel~="preconnect"], link[rel~="dns-prefetch"]')).map((l) => l.getAttribute('href') || '')
	);
	const trackerHosts = Object.values(HOSTS).concat(['google-analytics.com', 'youtube-nocookie.com', 'doubleclick.net']);
	for (const href of hints) {
		for (const host of trackerHosts) {
			expect(href, `resource hint ${href} must not point at ${host}`).not.toContain(host);
		}
	}
	// The raw HTML too (the DOM could hide a link removed by script).
	const html = await (await v.context.request.get('/')).text();
	expect(html).not.toMatch(/<link[^>]+rel=['"][^'"]*(?:preconnect|dns-prefetch)[^>]*(?:googletagmanager|facebook\.net|hotjar|youtube)/i);
	await v.context.close();
});

test('trackers added with wp_enqueue_script are paused too', async ({ browser }) => {
	const v = await newVisitor(browser);
	await openSite(v);
	await expect(v.page.locator('script#e2e-gtm-js[type="text/plain"]')).toBeAttached();
	await expect(v.page.locator('script#e2e-fbevents-js[type="text/plain"]')).toBeAttached();
	expect(v.requests.filter((u) => /gtm\.js|fbevents\.js/.test(u))).toEqual([]);
	await v.context.close();
});

test('the Google Consent Mode default is denied and printed before any Google tag', async ({ browser }) => {
	const v = await newVisitor(browser);
	await openSite(v);
	const html = await v.page.content();
	const defaultAt = html.indexOf("gtag('consent','default'");
	expect(defaultAt).toBeGreaterThan(-1);
	expect(html.slice(defaultAt, defaultAt + 400)).toContain('"analytics_storage":"denied"');
	await v.context.close();
});

test('an anonymous visitor cannot switch blocking off with Divi builder parameters', async ({ browser }) => {
	// With Divi installed, Divi itself refuses a visitor's et_pb_preview request (a WordPress error page, no content): divi5.spec.ts covers it.
	const queries = ['et_fb=1', 'et_bfb=1', 'et_pb_preview=true', 'et_block_layout_preview=1', 'et_pb_custom=1'].filter((q) => !(process.env.DIVI5_ZIP && q === 'et_pb_preview=true'));
	for (const query of queries) {
		const v = await newVisitor(browser);
		await openSite(v, `/?${query}`);
		await expect(v.page.locator('.agc-banner'), query).toBeVisible();
		await expect(v.page.locator('script[type="text/plain"][data-agc-service="ga4"]').first(), query).toBeAttached();
		expect(v.requests, `${query}: no tracker request`).toEqual([]);
		await v.context.close();
	}
});
