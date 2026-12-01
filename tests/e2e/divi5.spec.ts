import { expect, test } from '@playwright/test';
import { adminApi, BASE } from './helpers';

// Needs the licensed Divi 5 theme: set DIVI5_ZIP to its path (setup.sh installs and activates it).
// It cannot run without the zip, so it is skipped rather than faked. UNVERIFIED: written without Divi 5 available.
test.describe('Divi 5', () => {
	test.skip(!process.env.DIVI5_ZIP, 'DIVI5_ZIP is not set: Divi 5 is a licensed theme and is not available to this suite.');

	test('the Visual Builder page is not rewritten by the consent plugin', async ({ browser }) => {
		const context = await browser.newContext({ baseURL: BASE });
		const page = await context.newPage();
		await page.goto('/wp-login.php');
		await page.locator('#user_login').fill('admin');
		await page.locator('#user_pass').fill('admin');
		await page.locator('#wp-submit').click();
		await page.waitForURL(/wp-admin/);
		const res = await page.goto('/?et_fb=1&PageSpeed=off');
		const html = await res!.text();
		expect(html).not.toContain('id="agc-config"');
		expect(html).not.toMatch(/<script[^>]+type="text\/plain"[^>]+data-agc-service/);
		await context.close();
	});

	test('Match my site returns colours', async ({ playwright }) => {
		const admin = await adminApi(playwright);
		const res = await admin.get('agc/v1/style/match-site');
		expect(JSON.stringify(res)).toMatch(/#[0-9a-fA-F]{3,8}/);
		await admin.dispose();
	});
});
