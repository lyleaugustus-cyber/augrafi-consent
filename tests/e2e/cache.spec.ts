import { expect, test } from '@playwright/test';
import { accept, BASE, HOSTS, newVisitor, openSite, setPageCache } from './helpers';

// Stand-in for WP Super Cache: tests/e2e/mu-plugins/e2e-page-cache.php stores the HTML of the first
// anonymous request and serves it to everyone after. WP Super Cache itself could not be downloaded
// here (downloads.wordpress.org is blocked), and the property under test is the same.
test.describe('page cache', () => {
	test.beforeAll(async ({ playwright }) => {
		setPageCache(true);
		// Divi (when installed for divi5.spec.ts) sets DONOTCACHEPAGE for the request after it rewrites its static CSS, as real cache
		// plugins honour it: warm the page up, then empty the cache so the specs start from a page Divi allows caching.
		const warm = await playwright.request.newContext({ baseURL: BASE });
		for (let i = 0; i < 3; i++) {
			await warm.get('/');
		}
		await warm.dispose();
		setPageCache(true);
	});
	test.afterAll(() => setPageCache(false));

	test('a cached page never carries one visitor\'s consent to the next', async ({ browser }) => {
		const a = await newVisitor(browser);
		const first = await a.page.goto('/');
		expect(first?.headers()['x-e2e-cache'], 'first request fills the cache').toBe('MISS');
		await expect(a.page.locator('.agc-banner')).toBeVisible();
		await accept(a.page).click();
		await expect.poll(() => a.loaded(HOSTS.ga4)).toBe(true);

		const b = await newVisitor(browser);
		const second = await b.page.goto('/');
		expect(second?.headers()['x-e2e-cache'], 'second visitor is served from the cache').toBe('HIT');
		await expect(b.page.locator('.agc-banner')).toBeVisible();
		await b.page.waitForLoadState('networkidle');
		await b.page.waitForTimeout(400);
		expect(b.requests, 'no tracker for visitor B').toEqual([]);
		await expect(b.page.locator('.agc-floating')).toHaveCount(0);

		// The cached HTML itself holds no consent state.
		const html = await (await b.context.request.get('/')).text();
		expect(html).not.toMatch(/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}/); // no consent id
		await a.context.close();
		await b.context.close();
	});

	test('the cached HTML still has the trackers paused', async ({ browser }) => {
		const c = await newVisitor(browser);
		const res = await c.page.goto('/');
		expect(res?.headers()['x-e2e-cache']).toBe('HIT');
		const html = await res!.text();
		expect(html).toMatch(/<script[^>]+data-agc-service="ga4"[^>]+type="text\/plain"|<script[^>]+type="text\/plain"[^>]+data-agc-service="ga4"/);
		expect(html).not.toMatch(/<script[^>]*\ssrc="https:\/\/www\.googletagmanager\.com/);
		await c.context.close();
	});
});
