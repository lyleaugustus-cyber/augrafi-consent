import { expect, test } from '@playwright/test';
import { accept, adminApi, consentUpdate, HOSTS, newVisitor, openSite, reject } from './helpers';

async function consentId(page: import('@playwright/test').Page): Promise<string> {
	return page.evaluate(() => (window as any).agcConsent.get().id as string);
}

test('Accept all loads the trackers, updates Google consent and is logged', async ({ browser, playwright }) => {
	const v = await newVisitor(browser);
	await openSite(v);
	await accept(v.page).click();

	await expect.poll(() => v.loadedUrl('gtag/js?id=G-E2ETEST01&src=fixture'), { message: 'the fixture GA4 tag loads after Accept' }).toBe(true);
	await expect.poll(() => v.loadedUrl('gtm.js?id=GTM-E2E0001&src=enqueue'), { message: 'the enqueued GTM script loads after Accept' }).toBe(true);
	await expect.poll(() => v.loadedUrl('fbevents.js?src=fixture'), { message: 'the fixture Meta Pixel loads' }).toBe(true);
	await expect.poll(() => v.loadedUrl('fbevents.js?src=enqueue'), { message: 'the enqueued Meta script loads' }).toBe(true);
	await expect.poll(() => v.loaded(HOSTS.hotjar)).toBe(true);
	await expect.poll(() => v.loaded(HOSTS.youtube), { message: 'the YouTube embed loads' }).toBe(true);

	const update = await consentUpdate(v.page);
	expect(update).toMatchObject({ analytics_storage: 'granted', ad_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted' });
	await expect(v.page.locator('.agc-banner')).toHaveCount(0);

	// Reload keeps the choice: no banner, trackers load again.
	v.requests.length = 0;
	await v.page.reload({ waitUntil: 'load' });
	await expect(v.page.locator('.agc-floating')).toBeVisible();
	await expect(v.page.locator('.agc-banner')).toHaveCount(0);
	await expect.poll(() => v.loaded(HOSTS.ga4)).toBe(true);

	// The consent row exists, as seen by an administrator.
	const id = await consentId(v.page);
	const admin = await adminApi(playwright);
	await expect
		.poll(async () => {
			const log = await admin.get('agc/v1/log');
			return (log.rows as Array<{ consent_id: string; method: string }>).find((r) => r.consent_id === id)?.method;
		})
		.toBe('accept_all');
	await admin.dispose();
	await v.context.close();
});

test('Reject all loads nothing, denies Google consent and the choice survives a reload', async ({ browser, playwright }) => {
	const v = await newVisitor(browser);
	await openSite(v);
	await reject(v.page).click();
	await v.page.waitForLoadState('networkidle');
	await v.page.waitForTimeout(400);

	expect(v.requests, 'nothing third-party after Reject').toEqual([]);
	const update = await consentUpdate(v.page);
	expect(update).toMatchObject({ analytics_storage: 'denied', ad_storage: 'denied' });

	await v.page.reload({ waitUntil: 'load' });
	await v.page.waitForLoadState('networkidle');
	await v.page.waitForTimeout(400);
	await expect(v.page.locator('.agc-banner')).toHaveCount(0);
	await expect(v.page.locator('.agc-floating')).toBeVisible();
	expect(v.requests).toEqual([]);

	const id = await consentId(v.page);
	const admin = await adminApi(playwright);
	await expect
		.poll(async () => {
			const log = await admin.get('agc/v1/log');
			return (log.rows as Array<{ consent_id: string; method: string }>).find((r) => r.consent_id === id)?.method;
		})
		.toBe('reject_all');
	await admin.dispose();
	await v.context.close();
});

test('choosing categories in Preferences loads only those services', async ({ browser }) => {
	const v = await newVisitor(browser);
	await openSite(v);
	await v.page.locator('.agc-banner').getByRole('button', { name: 'Preferences' }).click();
	const modal = v.page.getByRole('dialog', { name: 'Preferences' });
	await expect(modal).toBeVisible();
	await modal.getByRole('switch', { name: /Analytics/ }).first().click();
	await modal.getByRole('button', { name: 'Save choices' }).click();

	await expect.poll(() => v.loadedUrl('gtag/js?id=G-E2ETEST01&src=fixture')).toBe(true);
	await expect.poll(() => v.loadedUrl('gtm.js?id=GTM-E2E0001&src=enqueue')).toBe(true);
	await expect.poll(() => v.loaded(HOSTS.hotjar)).toBe(true);
	await v.page.waitForTimeout(400);
	expect(v.loaded(HOSTS.meta), 'marketing stays off').toBe(false);
	expect(v.loaded(HOSTS.youtube), 'marketing stays off').toBe(false);
	await v.context.close();
});
