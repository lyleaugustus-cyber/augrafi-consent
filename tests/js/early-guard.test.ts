import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { clearCookie, makeCfg } from './helpers';
import { writeConsent } from '../../assets/src/frontend/store';

const nativeAppend = Node.prototype.appendChild;

function inject(src: string): HTMLScriptElement {
	const s = document.createElement('script');
	s.src = src;
	document.head.appendChild(s);
	return s;
}

beforeEach(() => {
	vi.resetModules();
	document.body.innerHTML = '';
	document.head.innerHTML = '';
	clearCookie();
	delete (window as any).agcEarlyGuard;
	delete (window as any).agcConsent;
	(window as any).agcConfig = makeCfg();
});

afterEach(async () => {
	const g = (window as any).agcEarlyGuard;
	g?.stop();
	delete (window as any).agcConfig;
	Node.prototype.appendChild = nativeAppend;
});

describe('early guard', () => {
	it('pauses a not-yet-consented tracker before the main bundle exists', async () => {
		await import('../../assets/src/frontend/early-guard');
		expect(typeof (window as any).agcEarlyGuard.stop).toBe('function');
		const s = inject('https://www.googletagmanager.com/gtag/js?id=G-1');
		expect(s.getAttribute('type')).toBe('text/plain');
		expect(s.hasAttribute('src')).toBe(false);
		expect(s.getAttribute('data-agc-service')).toBe('ga4');
		expect(s.getAttribute('data-agc-category')).toBe('analytics');
	});

	it('does nothing when the config is missing', async () => {
		delete (window as any).agcConfig;
		await import('../../assets/src/frontend/early-guard');
		expect((window as any).agcEarlyGuard).toBeUndefined();
		expect(Node.prototype.appendChild).toBe(nativeAppend);
	});

	it('hands over to the main guard: the early one stops and returning visitors get their tags', async () => {
		await import('../../assets/src/frontend/early-guard');
		const cfg = (window as any).agcConfig;
		const paused = inject('https://www.googletagmanager.com/gtag/js?id=G-1');
		const blocked = inject('https://player.vimeo.com/x.js');
		expect(paused.getAttribute('type')).toBe('text/plain');

		writeConsent(
			{ id: 'i', v: 1, t: Math.floor(Date.now() / 1000), s: { 'cookie-law': true, ga4: true, hotjar: false, youtube: false, vimeo: false }, m: 'custom', gpc: false, am: [] },
			cfg
		);
		const { boot } = await import('../../assets/src/frontend');
		boot(cfg);

		expect((window as any).agcEarlyGuard).toBeUndefined();
		const live = document.head.querySelector('script[src*="gtag/js"]') as HTMLScriptElement;
		expect(live).toBeTruthy();
		expect(live.hasAttribute('data-agc-service')).toBe(false);
		expect(blocked.getAttribute('type')).toBe('text/plain'); // vimeo was not allowed
		// Still guarded, once, by the main guard.
		const later = inject('https://player.vimeo.com/y.js');
		expect(later.getAttribute('data-agc-service')).toBe('vimeo');
	});

	it('stopping everything restores the native insertion methods', async () => {
		await import('../../assets/src/frontend/early-guard');
		expect(Node.prototype.appendChild).not.toBe(nativeAppend);
		const { boot } = await import('../../assets/src/frontend');
		boot((window as any).agcConfig);
		const { startGuard } = await import('../../assets/src/frontend/activator');
		startGuard((window as any).agcConfig, () => false).stop();
		expect(Node.prototype.appendChild).toBe(nativeAppend);
	});
});
