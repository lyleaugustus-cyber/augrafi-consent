import { beforeEach, describe, expect, it, vi } from 'vitest';
import { mountPlaceholders } from '../../assets/src/frontend/placeholder';
import { applyChoice, readConsent, writeConsent, type ConsentState } from '../../assets/src/frontend/store';
import { clearCookie, makeCfg } from './helpers';

const YT = '<iframe class="agc-blocked" width="560" height="315" data-agc-src="https://www.youtube.com/embed/abc" data-agc-service="youtube" data-agc-category="marketing" title="Video"></iframe>';
const VM = '<iframe class="agc-blocked" data-agc-src="https://player.vimeo.com/video/1" data-agc-service="vimeo" data-agc-category="marketing"></iframe>';

beforeEach(() => {
	document.body.innerHTML = '';
	clearCookie();
});

const none = () => false;
const btn = (root: ParentNode, text: string) =>
	Array.from(root.querySelectorAll('button')).find((b) => b.textContent === text) as HTMLButtonElement;

describe('placeholder', () => {
	it('replaces blocked iframe with placeholder', () => {
		document.body.innerHTML = `<div id="w">${YT}</div>`;
		mountPlaceholders(makeCfg(), none, () => {});
		expect(document.querySelector('iframe')).toBeNull();
		const ph = document.querySelector('.agc-placeholder') as HTMLElement;
		expect(ph.classList.contains('agc-root')).toBe(true);
		expect(ph.textContent).toContain('YouTube');
		expect(ph.textContent).toContain('This content needs your consent to load.');
		expect(btn(ph, 'Load content')).toBeTruthy();
		expect(ph.querySelector('input[type="checkbox"]')).toBeTruthy();
		expect(ph.textContent).toContain('Always allow YouTube');
		expect(ph.getAttribute('data-agc-ratio')).toBe('560 / 315');
	});

	it('leaves allowed services alone and is idempotent', () => {
		document.body.innerHTML = YT + VM;
		const allowed = (id: string) => id === 'youtube';
		mountPlaceholders(makeCfg(), allowed, () => {});
		mountPlaceholders(makeCfg(), allowed, () => {});
		expect(document.querySelectorAll('.agc-placeholder').length).toBe(1);
		expect(document.querySelector('iframe.agc-blocked')?.getAttribute('data-agc-service')).toBe('youtube');
	});

	it('load without remember loads one iframe and writes no cookie', () => {
		document.body.innerHTML = YT + YT.replace('abc', 'def');
		const onAllow = vi.fn();
		mountPlaceholders(makeCfg(), none, onAllow);
		const first = document.querySelectorAll('.agc-placeholder')[0] as HTMLElement;
		btn(first, 'Load content').click();
		const frames = document.querySelectorAll('iframe');
		expect(frames.length).toBe(1);
		expect(frames[0].getAttribute('src')).toBe('https://www.youtube.com/embed/abc');
		expect(frames[0].classList.contains('agc-blocked')).toBe(false);
		expect(frames[0].hasAttribute('data-agc-src')).toBe(false);
		expect(frames[0].getAttribute('title')).toBe('Video');
		expect(document.querySelectorAll('.agc-placeholder').length).toBe(1);
		expect(document.cookie).not.toContain('agc_consent');
		expect(onAllow).toHaveBeenCalledWith('youtube', false);
	});

	it('a one-off loaded iframe is not paused again by the guard', async () => {
		const { startGuard } = await import('../../assets/src/frontend/activator');
		const cfg = makeCfg();
		const guard = startGuard(cfg, () => false);
		try {
			document.body.innerHTML = YT;
			mountPlaceholders(cfg, none, () => {});
			btn(document.querySelector('.agc-placeholder')!, 'Load content').click();
			await Promise.resolve();
			await new Promise((r) => setTimeout(r, 0));
			expect(document.querySelector('iframe')?.getAttribute('src')).toBe('https://www.youtube.com/embed/abc');
		} finally {
			guard.stop();
		}
	});

	it('load with remember writes consent for that service only', () => {
		document.body.innerHTML = YT + VM + YT.replace('abc', 'def');
		const cfg = makeCfg();
		let state: ConsentState | null = null;
		const allowed = (id: string) => !!state && !!state.s[id];
		const onAllow = (id: string, remember: boolean) => {
			if (!remember) return;
			state = applyChoice('embed_placeholder', cfg, state, false, { [id]: true });
			writeConsent(state, cfg);
		};
		mountPlaceholders(cfg, allowed, onAllow);
		const ph = document.querySelectorAll('.agc-placeholder')[0] as HTMLElement;
		(ph.querySelector('input[type="checkbox"]') as HTMLInputElement).click();
		btn(ph, 'Load content').click();

		const saved = readConsent(cfg)!;
		expect(saved.s.youtube).toBe(true);
		expect(saved.s.vimeo).toBeUndefined(); // absent, not off: nothing else was decided
		expect(saved.s.ga4).toBeUndefined();
		expect(saved.m).toBe('embed_placeholder');
		// the clicked one is loaded; the other YouTube placeholder is released on the next scan
		expect(document.querySelectorAll('iframe').length).toBe(1);
		mountPlaceholders(cfg, allowed, onAllow);
		expect(document.querySelectorAll('iframe').length).toBe(2);
		expect(document.querySelectorAll('.agc-placeholder').length).toBe(1);
		expect(document.querySelector('.agc-placeholder')?.textContent).toContain('Vimeo');
	});

	it('offers Always allow for a hidden embed service too', () => {
		document.body.innerHTML = YT;
		const cfg = makeCfg();
		cfg.services.find((x) => x.id === 'youtube')!.hidden = true;
		mountPlaceholders(cfg, none, () => {});
		const ph = document.querySelector('.agc-placeholder') as HTMLElement;
		expect(ph.textContent).toContain('Always allow YouTube');
	});

	it('uses default ratio when the iframe has no size', () => {
		document.body.innerHTML = VM;
		mountPlaceholders(makeCfg(), none, () => {});
		expect(document.querySelector('.agc-placeholder')?.getAttribute('data-agc-ratio')).toBe('16 / 9');
	});
});
