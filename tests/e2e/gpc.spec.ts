import { expect, test } from '@playwright/test';
import { accept, HOSTS, newVisitor, openSite } from './helpers';

test('Global Privacy Control keeps Meta Pixel off even after Accept all', async ({ browser }) => {
	const v = await newVisitor(browser, { extraHTTPHeaders: { 'Sec-GPC': '1' } });
	await v.context.addInitScript(() => {
		Object.defineProperty(navigator, 'globalPrivacyControl', { value: true, configurable: true });
	});
	await openSite(v);
	await accept(v.page).click();

	await expect.poll(() => v.loaded(HOSTS.ga4), { message: 'analytics still loads' }).toBe(true);
	await expect.poll(() => v.loaded(HOSTS.hotjar)).toBe(true);
	await v.page.waitForLoadState('networkidle');
	await v.page.waitForTimeout(500);
	expect(v.loaded(HOSTS.meta), 'Meta Pixel (marketing) must stay unloaded under GPC').toBe(false);
	expect(v.loaded(HOSTS.youtube), 'YouTube (marketing) must stay unloaded under GPC').toBe(false);
	await v.context.close();
});
