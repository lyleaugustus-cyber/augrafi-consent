import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { AgcConfig, AgcService } from '../../assets/src/frontend/config';
import type { ConsentState } from '../../assets/src/frontend/store';
import { pushConsentUpdate, toGcm } from '../../assets/src/frontend/consent-mode';

const svc = (id: string, category: AgcService['category']): AgcService => ({
	id, name: id, category, description: '', policyUrl: '', embed: false, hidden: false,
});

const cfg = {
	version: 1,
	months: 12,
	services: [
		svc('ga4', 'analytics'),
		svc('meta-pixel', 'marketing'),
		svc('google-ads', 'marketing'),
	],
} as unknown as AgcConfig;

const state = (s: Record<string, boolean>): ConsentState => ({ id: 'x', v: 1, t: 1, s, m: 'custom', gpc: false, am: [] });

describe('toGcm', () => {
	it('analytics granted maps analytics_storage', () => {
		const g = toGcm(state({ ga4: true, 'meta-pixel': false, 'google-ads': false }), cfg);
		expect(g.analytics_storage).toBe('granted');
		expect(g.ad_storage).toBe('denied');
		expect(g.security_storage).toBe('granted');
	});
	it('marketing maps three ad signals', () => {
		const g = toGcm(state({ ga4: false, 'meta-pixel': true, 'google-ads': true }), cfg);
		expect(g.ad_storage).toBe('granted');
		expect(g.ad_user_data).toBe('granted');
		expect(g.ad_personalization).toBe('granted');
		expect(g.analytics_storage).toBe('denied');
	});
	it('partial marketing is denied', () => {
		const g = toGcm(state({ ga4: true, 'meta-pixel': true, 'google-ads': false }), cfg);
		expect(g.ad_storage).toBe('denied');
		expect(g.ad_user_data).toBe('denied');
		expect(g.ad_personalization).toBe('denied');
	});
	it('category without services is denied; null state denies all but security', () => {
		const g = toGcm(null, cfg);
		expect(g.functionality_storage).toBe('denied');
		expect(g.personalization_storage).toBe('denied');
		expect(g.analytics_storage).toBe('denied');
		expect(g.security_storage).toBe('granted');
	});
});

describe('pushConsentUpdate', () => {
	beforeEach(() => {
		delete (window as any).gtag;
		delete (window as any).dataLayer;
	});
	afterEach(() => {
		delete (window as any).gtag;
		delete (window as any).dataLayer;
	});

	it('update pushes dataLayer event', () => {
		pushConsentUpdate(state({ ga4: true, 'meta-pixel': false, 'google-ads': false }), cfg);
		const dl = (window as any).dataLayer as unknown[];
		const items = dl.map((x) => Array.from(x as ArrayLike<unknown>));
		expect(items.some((a) => a[0] === 'consent' && a[1] === 'update' && (a[2] as any).analytics_storage === 'granted')).toBe(true);
		const ev = dl.find((x) => (x as any).event === 'agc_consent_update') as any;
		expect(ev.agc_categories).toEqual({ necessary: true, preferences: false, analytics: true, marketing: false });
	});

	it('uses an existing window.gtag', () => {
		const gtag = vi.fn();
		(window as any).gtag = gtag;
		pushConsentUpdate(state({ ga4: true }), cfg);
		expect(gtag).toHaveBeenCalledWith('consent', 'update', expect.objectContaining({ analytics_storage: 'granted' }));
	});
});
