import { expect, test } from '@playwright/test';
import { HOSTS, newVisitor, openSite } from './helpers';

test('"Allow and load" without remembering loads the embed for this view only', async ({ browser }) => {
	const v = await newVisitor(browser);
	await openSite(v);
	expect(v.loaded(HOSTS.youtube)).toBe(false);

	const placeholder = v.page.locator('.agc-placeholder');
	await expect(placeholder).toBeVisible();
	await placeholder.getByRole('button', { name: 'Allow and load' }).click();

	await expect.poll(() => v.loaded(HOSTS.youtube)).toBe(true);
	await expect(v.page.locator('iframe[src*="youtube.com/embed"]')).toHaveCount(1);
	// Loading once is not a consent choice: the banner is still there and nothing else loaded.
	await expect(v.page.locator('.agc-banner')).toBeVisible();
	expect(v.loaded(HOSTS.ga4)).toBe(false);
	expect(v.loaded(HOSTS.meta)).toBe(false);

	// A new view starts again with the placeholder and no YouTube request.
	v.requests.length = 0;
	await v.page.reload({ waitUntil: 'load' });
	await v.page.waitForLoadState('networkidle');
	await v.page.waitForTimeout(400);
	await expect(v.page.locator('.agc-placeholder')).toBeVisible();
	await expect(v.page.locator('.agc-banner')).toBeVisible();
	expect(v.loaded(HOSTS.youtube)).toBe(false);
	await v.context.close();
});

test('"Always allow" remembers the service', async ({ browser }) => {
	const v = await newVisitor(browser);
	await openSite(v);
	const placeholder = v.page.locator('.agc-placeholder');
	await placeholder.getByRole('checkbox', { name: /Always allow YouTube/ }).check();
	await placeholder.getByRole('button', { name: 'Allow and load' }).click();
	await expect.poll(() => v.loaded(HOSTS.youtube)).toBe(true);
	// Always allow is not an answer to the banner: it stays until the visitor chooses.
	await expect(v.page.locator('.agc-banner')).toBeVisible();

	v.requests.length = 0;
	await v.page.reload({ waitUntil: 'load' });
	await expect.poll(() => v.loaded(HOSTS.youtube)).toBe(true);
	expect(v.loaded(HOSTS.ga4), 'analytics was not allowed').toBe(false);
	await expect(v.page.locator('.agc-banner')).toBeVisible();
	await v.context.close();
});
