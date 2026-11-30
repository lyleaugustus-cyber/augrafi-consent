import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import type { AgcConfig } from '../../assets/src/frontend/config';
import { activate, releaseGuarded, startGuard } from '../../assets/src/frontend/activator';

const cfg = {
	services: [
		{ id: 'ga4', category: 'analytics' },
		{ id: 'hotjar', category: 'analytics' },
	],
	patterns: { ga4: ['googletagmanager.com/gtag'], hotjar: ['static.hotjar.com'] },
} as unknown as AgcConfig;

const only = (...ids: string[]) => (id: string) => ids.includes(id);
const scripts = () => Array.from(document.querySelectorAll('script'));

beforeEach(() => {
	document.body.innerHTML = '';
});

describe('activate', () => {
	it('activates only allowed services', () => {
		document.body.innerHTML =
			'<script type="text/plain" data-agc-service="ga4" data-agc-category="analytics" data-agc-src="https://x.test/ga.js" async></script>' +
			'<script type="text/plain" data-agc-service="meta" data-agc-category="marketing" data-agc-src="https://x.test/fb.js"></script>';
		expect(activate(only('ga4'))).toBe(1);
		const [a, b] = scripts();
		expect(a.getAttribute('src')).toBe('https://x.test/ga.js');
		expect(a.hasAttribute('type')).toBe(false);
		expect(a.hasAttribute('data-agc-src')).toBe(false);
		expect(a.hasAttribute('data-agc-service')).toBe(false);
		expect(a.hasAttribute('async')).toBe(true);
		expect(b.getAttribute('type')).toBe('text/plain');
		expect(b.hasAttribute('src')).toBe(false);
	});

	it('restores module type', () => {
		document.body.innerHTML =
			'<script type="text/plain" data-agc-type="module" data-agc-service="ga4" data-agc-src="/m.js"></script>';
		activate(only('ga4'));
		expect(scripts()[0].getAttribute('type')).toBe('module');
		expect(scripts()[0].getAttribute('src')).toBe('/m.js');
	});

	it('activates inline scripts by copying their text', () => {
		document.body.innerHTML =
			'<script type="text/plain" data-agc-service="ga4">window.x = 1;</script>';
		activate(only('ga4'));
		expect(scripts()[0].textContent).toBe('window.x = 1;');
		expect(scripts()[0].hasAttribute('type')).toBe(false);
	});

	it('inline waits for preceding external load', () => {
		document.body.innerHTML =
			'<script type="text/plain" data-agc-service="ga4" data-agc-src="/ga.js"></script>' +
			'<script type="text/plain" data-agc-service="ga4">void 0;</script>';
		expect(activate(only('ga4'))).toBe(2);
		let list = scripts();
		expect(list).toHaveLength(2);
		expect(list[0].getAttribute('src')).toBe('/ga.js');
		expect(list[1].getAttribute('type')).toBe('text/plain'); // still paused
		list[0].dispatchEvent(new Event('load'));
		list = scripts();
		expect(list).toHaveLength(2);
		expect(list[1].hasAttribute('type')).toBe(false);
		expect(list[1].textContent).toBe('void 0;');
	});

	it('releases the inline script even when the external one errors', () => {
		document.body.innerHTML =
			'<script type="text/plain" data-agc-service="ga4" data-agc-src="/ga.js"></script>' +
			'<script type="text/plain" data-agc-service="ga4">void 0;</script>';
		activate(only('ga4'));
		scripts()[0].dispatchEvent(new Event('error'));
		expect(scripts()[1].hasAttribute('type')).toBe(false);
	});

	it('activating twice is a no-op', () => {
		document.body.innerHTML =
			'<script type="text/plain" data-agc-service="ga4" data-agc-src="/ga.js"></script>' +
			'<script type="text/plain" data-agc-service="ga4">void 0;</script>';
		expect(activate(only('ga4'))).toBe(2);
		expect(activate(only('ga4'))).toBe(0);
		expect(scripts()[1].getAttribute('type')).toBe('text/plain'); // not released early
		scripts()[0].dispatchEvent(new Event('load'));
		expect(activate(only('ga4'))).toBe(0);
		expect(scripts()).toHaveLength(2);
	});

	it('activates paused pixels and bare blocked iframes', () => {
		document.body.innerHTML =
			'<img data-agc-src="https://p.test/px.gif" data-agc-service="ga4">' +
			'<iframe class="agc-blocked foo" data-agc-src="https://e.test/v" data-agc-service="ga4"></iframe>';
		expect(activate(only('ga4'))).toBe(2);
		expect(document.querySelector('img')!.getAttribute('src')).toBe('https://p.test/px.gif');
		const f = document.querySelector('iframe')!;
		expect(f.getAttribute('src')).toBe('https://e.test/v');
		expect(f.classList.contains('agc-blocked')).toBe(false);
		expect(f.classList.contains('foo')).toBe(true);
	});

	it('leaves an iframe alone when its placeholder replaced it', () => {
		document.body.innerHTML = '<div class="agc-placeholder" data-agc-service="ga4"></div>';
		expect(activate(only('ga4'))).toBe(0);
	});
});

describe('guard', () => {
	let observer: MutationObserver;
	afterEach(() => observer?.disconnect());
	const flush = () => new Promise((r) => setTimeout(r, 0));

	it('guard pauses a late-injected hotjar script when not allowed', async () => {
		observer = startGuard(cfg, only('ga4'));
		const s = document.createElement('script');
		s.src = 'https://static.hotjar.com/c/hotjar-1.js?sv=6';
		document.body.appendChild(s);
		const f = document.createElement('iframe');
		f.src = 'https://static.hotjar.com/frame';
		document.body.appendChild(f);
		await flush();
		expect(s.getAttribute('type')).toBe('text/plain');
		expect(s.hasAttribute('src')).toBe(false);
		expect(s.getAttribute('data-agc-src')).toBe('https://static.hotjar.com/c/hotjar-1.js?sv=6');
		expect(s.getAttribute('data-agc-service')).toBe('hotjar');
		expect(s.getAttribute('data-agc-category')).toBe('analytics');
		expect(f.hasAttribute('src')).toBe(false);
		expect(f.getAttribute('data-agc-src')).toBe('https://static.hotjar.com/frame');
		expect(f.classList.contains('agc-blocked')).toBe(true);
	});

	it('guard leaves late script alone when allowed', async () => {
		observer = startGuard(cfg, only('hotjar'));
		const s = document.createElement('script');
		s.src = 'https://static.hotjar.com/c/hotjar-1.js';
		document.body.appendChild(s);
		await flush();
		expect(s.getAttribute('src')).toBe('https://static.hotjar.com/c/hotjar-1.js');
		expect(s.hasAttribute('data-agc-service')).toBe(false);
	});

	it('guard ignores unrelated scripts and scripts nested in added nodes are checked', async () => {
		observer = startGuard(cfg, only());
		const wrap = document.createElement('div');
		wrap.innerHTML = '<script src="https://other.test/a.js"></script><script src="https://static.hotjar.com/x.js"></script>';
		document.body.appendChild(wrap);
		await flush();
		const [a, b] = Array.from(wrap.querySelectorAll('script'));
		expect(a.getAttribute('src')).toBe('https://other.test/a.js');
		expect(b.hasAttribute('src')).toBe(false);
	});

	it('guard-paused scripts are released by releaseGuarded', async () => {
		observer = startGuard(cfg, only());
		const s = document.createElement('script');
		s.src = 'https://static.hotjar.com/c/hotjar-1.js';
		document.body.appendChild(s);
		await flush();
		expect(releaseGuarded(only('hotjar'))).toBe(1);
		const live = scripts()[0];
		expect(live.getAttribute('src')).toBe('https://static.hotjar.com/c/hotjar-1.js');
		expect(live.hasAttribute('type')).toBe(false);
	});
});
