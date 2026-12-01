import { beforeEach, describe, expect, it, vi } from 'vitest';
import { boot } from '../../assets/src/frontend';
import { readConsent, writeConsent } from '../../assets/src/frontend/store';
import * as logger from '../../assets/src/frontend/logger';
import { clearCookie, makeCfg } from './helpers';

const btn = (text: string) =>
	Array.from(document.querySelectorAll('button')).find((b) => b.textContent === text) as HTMLButtonElement;

beforeEach(() => {
	document.body.innerHTML = '';
	document.head.innerHTML = '';
	clearCookie();
	delete (window as any).agcConsent;
	delete (window as any).dataLayer;
	delete (window as any).gtag;
});

describe('boot and window.agcConsent', () => {
	it('shows banner without stored consent and no floating button', () => {
		boot(makeCfg());
		expect(document.querySelector('.agc-banner')).toBeTruthy();
		expect(document.querySelector('.agc-floating')).toBeNull();
		expect(window.agcConsent!.get()).toBeNull();
	});

	it('with valid consent: floating button, no banner, consent update pushed', () => {
		const cfg = makeCfg();
		writeConsent(
			{ id: 'i', v: 1, t: Math.floor(Date.now() / 1000), s: { 'cookie-law': true, ga4: true, hotjar: false, youtube: false, vimeo: false }, m: 'custom', gpc: false, am: [] },
			cfg
		);
		boot(cfg);
		expect(document.querySelector('.agc-banner')).toBeNull();
		expect(document.querySelector('.agc-floating')).toBeTruthy();
		expect((window as any).dataLayer.some((e: any) => e.event === 'agc_consent_update')).toBe(true);
	});

	it('has returns category and service results', () => {
		const cfg = makeCfg();
		boot(cfg);
		expect(window.agcConsent!.has('necessary')).toBe(true);
		expect(window.agcConsent!.has('analytics')).toBe(false);
		btn('Accept all').click();
		expect(window.agcConsent!.has('analytics')).toBe(true);
		expect(window.agcConsent!.has('marketing')).toBe(true);
		expect(window.agcConsent!.has('ga4')).toBe(true);
		expect(window.agcConsent!.has('nope')).toBe(false);
	});

	it('reject stores reject_all, logs, hides banner and shows the floating button', () => {
		const log = vi.spyOn(logger, 'logConsent');
		const cfg = makeCfg();
		boot(cfg);
		btn('Reject all').click();
		expect(readConsent(cfg)!.m).toBe('reject_all');
		expect(log).toHaveBeenCalledTimes(1);
		expect(document.querySelector('.agc-banner')).toBeNull();
		expect(document.querySelector('.agc-floating')).toBeTruthy();
		expect(document.activeElement).toBe(document.querySelector('.agc-floating'));
		log.mockRestore();
	});

	it('agc:consent fires with state', () => {
		boot(makeCfg());
		const seen: any[] = [];
		document.addEventListener('agc:consent', (e) => seen.push((e as CustomEvent).detail), { once: true });
		btn('Accept all').click();
		expect(seen.length).toBe(1);
		expect(seen[0].m).toBe('accept_all');
		expect(seen[0].s.ga4).toBe(true);
	});

	it('open opens modal and saving records custom', () => {
		const cfg = makeCfg();
		boot(cfg);
		window.agcConsent!.open();
		expect(document.querySelector('[role="dialog"]')).toBeTruthy();
		(document.querySelector('[data-category="analytics"]') as HTMLButtonElement).click();
		btn('Save choices').click();
		const st = readConsent(cfg)!;
		expect(st.m).toBe('custom');
		expect(st.s.ga4).toBe(true);
		expect(st.s.youtube).toBe(false);
		expect(document.querySelector('.agc-banner')).toBeNull();
	});

	it('accept activates paused scripts and releases iframes, rejecting keeps placeholders', () => {
		document.body.innerHTML =
			'<script type="text/plain" data-agc-service="ga4" data-agc-src="https://x.test/ga.js"></script>' +
			'<iframe class="agc-blocked" data-agc-src="https://www.youtube.com/embed/a" data-agc-service="youtube"></iframe>';
		boot(makeCfg());
		expect(document.querySelector('.agc-placeholder')).toBeTruthy();
		expect(document.querySelector('iframe')).toBeNull();
		btn('Accept all').click();
		expect(document.querySelector('script[src="https://x.test/ga.js"]')).toBeTruthy();
		expect(document.querySelector('iframe')?.getAttribute('src')).toBe('https://www.youtube.com/embed/a');
		expect(document.querySelector('.agc-placeholder')).toBeNull();
	});

	it('placeholder with remember records embed_placeholder and keeps other marketing off', () => {
		document.body.innerHTML = '<iframe class="agc-blocked" data-agc-src="https://www.youtube.com/embed/a" data-agc-service="youtube"></iframe>';
		const cfg = makeCfg();
		boot(cfg);
		const ph = document.querySelector('.agc-placeholder') as HTMLElement;
		(ph.querySelector('input') as HTMLInputElement).click();
		(Array.from(ph.querySelectorAll('button')).find((b) => b.textContent === 'Load content') as HTMLButtonElement).click();
		const st = readConsent(cfg)!;
		expect(st.m).toBe('embed_placeholder');
		expect(st.s.youtube).toBe(true);
		expect(st.s.vimeo).toBeUndefined();
		expect(document.querySelector('.agc-banner')).toBeTruthy(); // not an answer to the banner
		expect(document.querySelector('iframe')?.getAttribute('src')).toBe('https://www.youtube.com/embed/a');
	});

	it('one-off placeholder load writes nothing and logs nothing', () => {
		const log = vi.spyOn(logger, 'logConsent');
		document.body.innerHTML = '<iframe class="agc-blocked" data-agc-src="https://www.youtube.com/embed/a" data-agc-service="youtube"></iframe>';
		boot(makeCfg());
		(Array.from(document.querySelectorAll('.agc-placeholder button')).find((b) => b.textContent === 'Load content') as HTMLButtonElement).click();
		expect(document.cookie).not.toContain('agc_consent');
		expect(log).not.toHaveBeenCalled();
		log.mockRestore();
	});
});

describe('[data-agc-open] links', () => {
	it('open the preferences modal and do not follow the href', () => {
		boot(makeCfg());
		const a = document.createElement('a');
		a.href = '#';
		a.setAttribute('data-agc-open', '');
		a.textContent = 'Cookie preferences';
		document.body.appendChild(a);
		expect(document.querySelector('.agc-modal')).toBeNull();
		const ev = new MouseEvent('click', { bubbles: true, cancelable: true });
		a.dispatchEvent(ev);
		expect(ev.defaultPrevented).toBe(true);
		expect(document.querySelector('.agc-modal')).toBeTruthy();
	});

	it('opens the modal once even after booting twice', () => {
		boot(makeCfg());
		boot(makeCfg());
		const a = document.createElement('a');
		a.setAttribute('data-agc-open', '');
		document.body.appendChild(a);
		a.click();
		expect(document.querySelectorAll('.agc-modal').length).toBe(1);
	});

	it('menu links and the dns opener open the preferences; dns starts with marketing off', () => {
		const cfg = makeCfg();
		const cfgState = { id: 'i', v: 1, t: Math.floor(Date.now() / 1000), s: { 'cookie-law': true, ga4: true, hotjar: true, youtube: true, vimeo: true }, m: 'accept_all' as const, gpc: false, am: [] };
		writeConsent(cfgState, cfg);
		boot(cfg);
		document.body.insertAdjacentHTML('beforeend', '<a id="m1" href="#agc-preferences">Prefs</a><a id="m2" href="#agc-do-not-sell">DNS</a><a id="m3" href="#" data-agc-open="dns">DNS2</a>');

		(document.getElementById('m1') as HTMLElement).click();
		expect(document.querySelector('.agc-modal')).toBeTruthy();
		expect(document.querySelector('[data-category="marketing"]')!.getAttribute('aria-checked')).toBe('true');
		document.querySelector('.agc-modal')!.remove();

		(document.getElementById('m2') as HTMLElement).click();
		expect(document.querySelector('[data-category="marketing"]')!.getAttribute('aria-checked')).toBe('false');
		document.querySelector('.agc-modal')!.remove();

		(document.getElementById('m3') as HTMLElement).click();
		expect(document.querySelector('[data-category="marketing"]')!.getAttribute('aria-checked')).toBe('false');
	});
});
