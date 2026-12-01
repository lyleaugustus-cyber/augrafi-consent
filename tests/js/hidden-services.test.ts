import { beforeEach, describe, expect, it } from 'vitest';
import { boot } from '../../assets/src/frontend';
import { readConsent } from '../../assets/src/frontend/store';
import { clearCookie, makeCfg } from './helpers';

// GTM is listed; GA4 and the Meta pixel are hidden (the scan found no direct tag for them).
function gtmCfg() {
	const cfg = makeCfg();
	cfg.services = [
		{ id: 'cookie-law', name: 'Site essentials', category: 'necessary', description: '', policyUrl: '', embed: false, hidden: false },
		{ id: 'gtm', name: 'Google Tag Manager', category: 'analytics', description: '', policyUrl: '', embed: false, hidden: false },
		{ id: 'ga4', name: 'Google Analytics 4', category: 'analytics', description: '', policyUrl: '', embed: false, hidden: true },
		{ id: 'meta-pixel', name: 'Meta Pixel', category: 'marketing', description: '', policyUrl: '', embed: false, hidden: true },
		{ id: 'youtube', name: 'YouTube', category: 'marketing', description: '', policyUrl: '', embed: true, hidden: true },
	];
	cfg.patterns = {
		gtm: ['googletagmanager.com/gtm.js'],
		ga4: ['googletagmanager.com/gtag/js'],
		'meta-pixel': ['connect.facebook.net'],
		youtube: ['youtube.com/embed'],
	};
	return cfg;
}

const btn = (text: string) => Array.from(document.querySelectorAll('button')).find((b) => b.textContent === text) as HTMLButtonElement;

/** What a tag manager does: build a script element and append it to <head>. */
function inject(src: string): HTMLScriptElement {
	const s = document.createElement('script');
	s.async = true;
	s.src = src;
	document.head.appendChild(s);
	return s;
}

beforeEach(() => {
	document.body.innerHTML = '';
	document.head.innerHTML = '';
	clearCookie();
	delete (window as any).agcConsent;
});

describe('tags injected for a hidden service', () => {
	it('are paused before any choice', () => {
		boot(gtmCfg());
		const s = inject('https://www.googletagmanager.com/gtag/js?id=G-1');
		expect(s.getAttribute('type')).toBe('text/plain');
		expect(s.hasAttribute('src')).toBe(false);
		expect(s.getAttribute('data-agc-service')).toBe('ga4');
	});

	it('run after Accept all', () => {
		boot(gtmCfg());
		btn('Accept all').click();
		const ga = inject('https://www.googletagmanager.com/gtag/js?id=G-1');
		const meta = inject('https://connect.facebook.net/en_US/fbevents.js');
		for (const s of [ga, meta]) {
			expect(s.getAttribute('type')).toBeNull();
			expect(s.getAttribute('src')).toContain('http');
			expect(s.hasAttribute('data-agc-service')).toBe(false);
		}
		expect(window.agcConsent!.has('ga4')).toBe(true);
		expect(window.agcConsent!.has('analytics')).toBe(true);
	});

	it('stay paused after Reject all', () => {
		boot(gtmCfg());
		btn('Reject all').click();
		const s = inject('https://www.googletagmanager.com/gtag/js?id=G-1');
		expect(s.getAttribute('type')).toBe('text/plain');
		expect(s.getAttribute('data-agc-service')).toBe('ga4');
	});

	it('already paused ones start on Accept all', () => {
		boot(gtmCfg());
		const s = inject('https://www.googletagmanager.com/gtag/js?id=G-1');
		btn('Accept all').click();
		const live = document.head.querySelector('script[src*="gtag/js"]') as HTMLScriptElement;
		expect(live).toBeTruthy();
		expect(live.hasAttribute('data-agc-service')).toBe(false);
		expect(s.isConnected || live.isConnected).toBe(true);
	});

	it('a hidden embed gets a placeholder as soon as the guard pauses its iframe', async () => {
		boot(gtmCfg());
		const f = document.createElement('iframe');
		f.src = 'https://www.youtube.com/embed/abc';
		document.body.appendChild(f);
		await Promise.resolve();
		await Promise.resolve();
		expect(document.querySelector('.agc-placeholder')).toBeTruthy();
		expect(document.querySelector('iframe')).toBeNull();
	});
});

describe('Always allow before the banner is answered', () => {
	const YT = '<iframe class="agc-blocked" data-agc-service="youtube" data-agc-category="marketing" data-agc-src="https://www.youtube.com/embed/abc" width="560" height="315"></iframe>';

	it('keeps the banner and stores only that service', () => {
		document.body.innerHTML = YT;
		const cfg = gtmCfg();
		boot(cfg);
		const ph = document.querySelector('.agc-placeholder') as HTMLElement;
		(ph.querySelector('input[type="checkbox"]') as HTMLInputElement).click();
		(Array.from(ph.querySelectorAll('button')).find((b) => b.textContent === 'Load content') as HTMLButtonElement).click();

		expect(document.querySelector('.agc-banner')).toBeTruthy();
		expect(document.querySelector('.agc-floating')).toBeNull();
		const saved = readConsent(cfg)!;
		expect(saved.m).toBe('embed_placeholder');
		expect(saved.s).toEqual({ youtube: true });
		expect(window.agcConsent!.has('youtube')).toBe(true);
		expect(window.agcConsent!.has('ga4')).toBe(false);
	});

	it('shows the banner again on the next page view and a real choice replaces it', () => {
		const cfg = gtmCfg();
		document.body.innerHTML = YT;
		boot(cfg);
		const ph = document.querySelector('.agc-placeholder') as HTMLElement;
		(ph.querySelector('input[type="checkbox"]') as HTMLInputElement).click();
		(Array.from(ph.querySelectorAll('button')).find((b) => b.textContent === 'Load content') as HTMLButtonElement).click();

		document.body.innerHTML = '';
		boot(cfg);
		expect(document.querySelector('.agc-banner')).toBeTruthy();
		btn('Reject all').click();
		expect(document.querySelector('.agc-banner')).toBeNull();
		expect(document.querySelector('.agc-floating')).toBeTruthy();
		expect(readConsent(cfg)!.m).toBe('reject_all');
	});
});
