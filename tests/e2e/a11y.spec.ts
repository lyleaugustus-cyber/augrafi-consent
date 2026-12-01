import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { newVisitor, openSite, preferences } from './helpers';

async function serious(page: Page, include: string) {
	const results = await new AxeBuilder({ page })
		.include(include)
		.withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
		.analyze();
	return results.violations.filter((v) => v.impact === 'serious' || v.impact === 'critical').map((v) => `${v.id}: ${v.help} (${v.nodes.map((n) => n.target.join(' ')).join(', ')})`);
}

test('banner has no serious or critical axe violations', async ({ browser }) => {
	const v = await newVisitor(browser);
	await openSite(v);
	expect(await serious(v.page, '.agc-banner')).toEqual([]);
	await v.context.close();
});

test('preferences modal has no serious or critical axe violations', async ({ browser }) => {
	const v = await newVisitor(browser);
	await openSite(v);
	await preferences(v.page).click();
	await expect(v.page.getByRole('dialog', { name: 'Preferences' })).toBeVisible();
	await v.page.waitForTimeout(500); // let the 250ms entrance animation finish: axe would read blended colours mid-fade
	expect(await serious(v.page, '.agc-modal')).toEqual([]);
	await v.context.close();
});

test('embed placeholder has no serious or critical axe violations', async ({ browser }) => {
	const v = await newVisitor(browser);
	await openSite(v);
	expect(await serious(v.page, '.agc-placeholder')).toEqual([]);
	await v.context.close();
});

test('a keyboard-only visitor can reach and press Reject all', async ({ browser }) => {
	const v = await newVisitor(browser);
	await openSite(v);
	let reached = false;
	for (let i = 0; i < 12 && !reached; i++) {
		await v.page.keyboard.press('Tab');
		reached = await v.page.evaluate(() => (document.activeElement as HTMLElement | null)?.textContent?.trim() === 'Reject all');
	}
	expect(reached, 'Reject all is reachable with Tab').toBe(true);
	await v.page.keyboard.press('Enter');
	await expect(v.page.locator('.agc-banner')).toHaveCount(0);
	expect(await v.page.evaluate(() => (window as any).agcConsent.get().s)).toMatchObject({ ga4: false, 'meta-pixel': false });
	expect(v.requests).toEqual([]);
	await v.context.close();
});
