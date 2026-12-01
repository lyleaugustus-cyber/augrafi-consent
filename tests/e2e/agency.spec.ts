import { expect, test, type Page } from '@playwright/test';
import { adminApi, BASE } from './helpers';

async function login(page: Page, user: string, pass: string): Promise<void> {
	await page.goto('/wp-login.php');
	await page.locator('#user_login').fill(user);
	await page.locator('#user_pass').fill(pass);
	await page.locator('#wp-submit').click();
	await page.waitForURL(/wp-admin/);
}

async function submenu(page: Page): Promise<string[]> {
	await page.goto('/wp-admin/admin.php?page=agc');
	await page.locator('#toplevel_page_agc').waitFor();
	return page.locator('#toplevel_page_agc .wp-submenu li a').allTextContents();
}

test('the agency administrator sees Advanced and Agency', async ({ browser }) => {
	const context = await browser.newContext({ baseURL: BASE });
	const page = await context.newPage();
	await login(page, 'admin', 'admin');
	const items = await submenu(page);
	expect(items.join('|')).toContain('Advanced');
	expect(items.join('|')).toContain('Agency');
	await context.close();
});

test('a second administrator cannot see Advanced, and cannot change consent_mode over REST', async ({ browser, playwright }) => {
	const context = await browser.newContext({ baseURL: BASE });
	const page = await context.newPage();
	await login(page, 'admin2', 'admin2');
	const items = await submenu(page);
	expect(items.join('|')).not.toContain('Advanced');
	expect(items.join('|')).not.toContain('Agency');
	expect(items.join('|')).toContain('Banner text');

	// The page itself is refused, not just hidden from the menu.
	const res = await page.goto('/wp-admin/admin.php?page=agc-advanced');
	expect(res?.status()).toBeGreaterThanOrEqual(400);
	await expect(page.locator('#agc-admin')).toHaveCount(0);
	await context.close();

	const second = await adminApi(playwright, 'admin2', 'admin2');
	const before = await second.get('agc/v1/settings');
	expect(before).not.toHaveProperty('consent_mode');
	const attempt = await second.post('agc/v1/settings', { consent_mode: 'advanced', agency_mode: false, agency_users: [2] });
	expect(attempt.status).toBeLessThan(500);
	await second.dispose();

	const agency = await adminApi(playwright, 'admin', 'admin');
	const after = await agency.get('agc/v1/settings');
	expect(after.consent_mode).toBe('basic');
	expect(after.agency_mode).toBe(true);
	expect(after.agency_users).not.toContain(2);
	await agency.dispose();
});
