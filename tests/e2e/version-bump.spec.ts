import { expect, test } from '@playwright/test';
import { accept, adminApi, newVisitor, openSite } from './helpers';

test('"Ask everyone again" brings the banner back for a visitor who had accepted', async ({ browser, playwright }) => {
	const v = await newVisitor(browser);
	await openSite(v);
	await accept(v.page).click();
	await v.page.reload({ waitUntil: 'load' });
	await expect(v.page.locator('.agc-banner')).toHaveCount(0);

	const admin = await adminApi(playwright);
	const before = (await admin.get('agc/v1/settings')).policy_version;
	const res = await admin.post('agc/v1/policy/bump');
	expect(res.status).toBe(200);
	const after = (await admin.get('agc/v1/settings')).policy_version;
	expect(after).toBe(before + 1);
	await admin.dispose();

	v.requests.length = 0;
	await v.page.reload({ waitUntil: 'load' });
	await expect(v.page.locator('.agc-banner')).toBeVisible();
	await v.page.waitForLoadState('networkidle');
	await v.page.waitForTimeout(400);
	expect(v.requests, 'trackers are paused again until the new choice').toEqual([]);
	await v.context.close();
});
