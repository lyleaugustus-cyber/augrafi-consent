import { expect, test, type Page } from '@playwright/test';
import { accept, adminApi, newVisitor, openSite, type AdminApi, type Visitor } from './helpers';

// The page has Google Tag Manager (enqueued by a mu-plugin). Its script body is stubbed so that, when it runs,
// it does what the real GTM does: build a tag and append it to <head>.
const GTM_PATTERN = /gtm\.js\?id=GTM-E2E0001/;

async function stubGtm(page: Page, body: string): Promise<{ ran: () => boolean }> {
	let ran = false;
	await page.route(GTM_PATTERN, (route) => {
		ran = true;
		return route.fulfill({ status: 200, contentType: 'application/javascript', body });
	});
	return { ran: () => ran };
}

const injecting = (src: string): string =>
	`(function(){var s=document.createElement('script');s.async=true;s.src=${JSON.stringify(src)};document.head.appendChild(s);})();`;

let settingsBefore: Record<string, unknown> = {};

async function withSettings(playwright: Parameters<Parameters<typeof test>[2]>[0]['playwright'], patch: Record<string, unknown>): Promise<void> {
	const admin = await adminApi(playwright);
	const current = await admin.get('agc/v1/settings');
	settingsBefore = { services_hidden: current.services_hidden, consent_mode: current.consent_mode };
	const res = await admin.post('agc/v1/settings', patch);
	expect(res.status).toBe(200);
	await admin.dispose();
}

async function restore(playwright: Parameters<Parameters<typeof test>[2]>[0]['playwright']): Promise<void> {
	const admin: AdminApi = await adminApi(playwright);
	await admin.post('agc/v1/settings', settingsBefore);
	await admin.dispose();
}

test.describe('services the scan did not find (hidden)', () => {
	test.afterEach(async ({ playwright }) => {
		await restore(playwright);
	});

	test('GA4 is hidden: GTM injects gtag/js only after Accept all', async ({ browser, playwright }) => {
		await withSettings(playwright, { services_hidden: ['ga4'] });
		const v: Visitor = await newVisitor(browser);
		const gtm = await stubGtm(v.page, injecting('https://www.googletagmanager.com/gtag/js?id=G-INJECTED&src=gtm'));
		await openSite(v);
		expect(gtm.ran(), 'GTM itself is blocked before consent').toBe(false);
		expect(v.loadedUrl('G-INJECTED')).toBe(false);

		await accept(v.page).click();
		await expect.poll(() => gtm.ran(), { message: 'GTM runs after Accept all' }).toBe(true);
		await expect.poll(() => v.loadedUrl('gtag/js?id=G-INJECTED&src=gtm'), { message: 'the hidden GA4 service was consented to with the rest' }).toBe(true);
		await v.context.close();
	});

	test('GA4 is hidden and not consented: the tag GTM injects stays paused', async ({ browser, playwright }) => {
		await withSettings(playwright, { services_hidden: ['ga4'] });
		const v: Visitor = await newVisitor(browser);
		const gtm = await stubGtm(v.page, injecting('https://www.googletagmanager.com/gtag/js?id=G-INJECTED&src=gtm'));
		await openSite(v);

		// Allow Tag Manager alone: ga4 is hidden, so it stays off.
		await v.page.locator('.agc-banner').getByRole('button', { name: 'Preferences' }).click();
		const modal = v.page.getByRole('dialog', { name: 'Preferences' });
		await modal.locator('[data-expand="analytics"]').click();
		await modal.getByRole('switch', { name: 'Google Tag Manager' }).click();
		await expect(modal.getByRole('switch', { name: /Google Analytics 4/ })).toHaveCount(0);
		await modal.getByRole('button', { name: 'Save choices' }).click();

		await expect.poll(() => gtm.ran()).toBe(true);
		await v.page.waitForTimeout(600);
		expect(v.loadedUrl('G-INJECTED'), 'hidden, not consented: still blocked').toBe(false);
		await expect(v.page.locator('script[type="text/plain"][data-agc-service="ga4"][data-agc-src*="G-INJECTED"]')).toBeAttached();
		await v.context.close();
	});

	test('Advanced Consent Mode: a Meta pixel GTM injects immediately is paused before consent', async ({ browser, playwright }) => {
		await withSettings(playwright, { consent_mode: 'advanced' });
		const v: Visitor = await newVisitor(browser);
		// In advanced mode gtm.js loads at once (denied state) and runs before the deferred bundle.
		const gtm = await stubGtm(v.page, injecting('https://connect.facebook.net/en_US/fbevents.js?src=gtm-injected'));
		await openSite(v);

		expect(gtm.ran(), 'GTM did run before any choice').toBe(true);
		expect(v.loaded('facebook.net'), `no facebook request before consent. Seen: ${v.requests.join(', ')}`).toBe(false);
		await expect(v.page.locator('script[type="text/plain"][data-agc-service="meta-pixel"][data-agc-src*="gtm-injected"]')).toBeAttached();

		await accept(v.page).click();
		await expect.poll(() => v.loadedUrl('fbevents.js?src=gtm-injected'), { message: 'the paused pixel starts after Accept all' }).toBe(true);
		await v.context.close();
	});
});
