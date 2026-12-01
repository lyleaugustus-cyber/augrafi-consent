import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import type { AgcConfig } from '../../assets/src/frontend/config';
import { activate, startGuard, type Guard } from '../../assets/src/frontend/activator';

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

describe('activated scripts execute', () => {
	it('runs an activated inline script', () => {
		document.body.innerHTML =
			'<script type="text/plain" data-agc-service="ga4">document.body.setAttribute("data-ran", "1");</script>';
		expect(document.body.hasAttribute('data-ran')).toBe(false); // paused: not run
		activate(only('ga4'));
		expect(document.body.getAttribute('data-ran')).toBe('1');
		document.body.removeAttribute('data-ran');
	});
});

describe('guard', () => {
	let guard: Guard | undefined;
	afterEach(() => guard?.stop());
	const flush = () => new Promise((r) => setTimeout(r, 0));

	it('guard pauses a late-injected hotjar script when not allowed', async () => {
		guard = startGuard(cfg, only('ga4'));
		const s = document.createElement('script');
		s.src = 'https://static.hotjar.com/c/hotjar-1.js?sv=6';
		document.body.appendChild(s);
		await flush();
		expect(s.getAttribute('type')).toBe('text/plain');
		expect(s.hasAttribute('src')).toBe(false);
		expect(s.getAttribute('data-agc-src')).toBe('https://static.hotjar.com/c/hotjar-1.js?sv=6');
		expect(s.getAttribute('data-agc-service')).toBe('hotjar');
		expect(s.getAttribute('data-agc-category')).toBe('analytics');
	});

	it('guard leaves late script alone when allowed', async () => {
		guard = startGuard(cfg, only('hotjar'));
		const s = document.createElement('script');
		s.src = 'https://static.hotjar.com/c/hotjar-1.js';
		document.body.appendChild(s);
		await flush();
		expect(s.getAttribute('src')).toBe('https://static.hotjar.com/c/hotjar-1.js');
		expect(s.hasAttribute('data-agc-service')).toBe(false);
	});

	it('guard ignores unrelated scripts and scripts nested in added nodes are checked', async () => {
		guard = startGuard(cfg, only());
		const wrap = document.createElement('div');
		wrap.innerHTML = '<script src="https://other.test/a.js"></script><script src="https://static.hotjar.com/x.js"></script>';
		document.body.appendChild(wrap);
		await flush();
		const [a, b] = Array.from(wrap.querySelectorAll('script'));
		expect(a.getAttribute('src')).toBe('https://other.test/a.js');
		expect(b.hasAttribute('src')).toBe(false);
	});

	it('guard-paused scripts are released by activate', async () => {
		const granted: string[] = [];
		guard = startGuard(cfg, (id) => granted.includes(id));
		const s = document.createElement('script');
		s.src = 'https://static.hotjar.com/c/hotjar-1.js';
		document.body.appendChild(s);
		await flush();
		granted.push('hotjar');
		expect(activate((id) => granted.includes(id))).toBe(1);
		const live = scripts()[0];
		expect(live.getAttribute('src')).toBe('https://static.hotjar.com/c/hotjar-1.js');
		expect(live.hasAttribute('type')).toBe(false);
	});

	it('pauses synchronously before insertion via appendChild and returns the original value', () => {
		guard = startGuard(cfg, only());
		const s = document.createElement('script');
		s.src = 'https://static.hotjar.com/c/hotjar-1.js';
		const ret = document.body.appendChild(s);
		expect(ret).toBe(s);
		expect(s.getAttribute('type')).toBe('text/plain');
		expect(s.hasAttribute('src')).toBe(false);
		expect(s.getAttribute('data-agc-service')).toBe('hotjar');
	});

	it('pauses via insertBefore, append, prepend, before, after and replaceWith', () => {
		guard = startGuard(cfg, only());
		const mk = () => {
			const s = document.createElement('script');
			s.src = 'https://static.hotjar.com/x.js';
			return s;
		};
		const anchor = document.createElement('div');
		document.body.appendChild(anchor);
		const made = [mk(), mk(), mk(), mk(), mk()];
		document.body.insertBefore(made[0], anchor);
		document.body.append(made[1]);
		document.body.prepend(made[2]);
		anchor.before(made[3]);
		anchor.after(made[4]);
		const r = mk();
		anchor.replaceWith(r);
		[...made, r].forEach((s) => {
			expect(s.hasAttribute('src')).toBe(false);
			expect(s.getAttribute('data-agc-src')).toBe('https://static.hotjar.com/x.js');
		});
	});

	it('pauses iframes before insertion', () => {
		guard = startGuard(cfg, only());
		const f = document.createElement('iframe');
		f.src = 'https://static.hotjar.com/frame';
		document.body.appendChild(f);
		expect(f.hasAttribute('src')).toBe(false);
		expect(f.getAttribute('data-agc-src')).toBe('https://static.hotjar.com/frame');
		expect(f.classList.contains('agc-blocked')).toBe(true);
	});

	it('pauses scripts inside a DocumentFragment', () => {
		guard = startGuard(cfg, only());
		const frag = document.createDocumentFragment();
		const s = document.createElement('script');
		s.src = 'https://static.hotjar.com/x.js';
		frag.appendChild(s);
		const ok = document.createElement('script');
		ok.src = 'https://other.test/a.js';
		frag.appendChild(ok);
		document.body.appendChild(frag);
		expect(s.hasAttribute('src')).toBe(false);
		expect(ok.getAttribute('src')).toBe('https://other.test/a.js');
	});

	it('leaves allowed services untouched at insertion', () => {
		guard = startGuard(cfg, only('hotjar'));
		const s = document.createElement('script');
		s.src = 'https://static.hotjar.com/x.js';
		document.body.appendChild(s);
		expect(s.getAttribute('src')).toBe('https://static.hotjar.com/x.js');
	});

	it('keeps module type on a paused script', () => {
		guard = startGuard(cfg, only());
		const s = document.createElement('script');
		s.type = ' Module ';
		s.src = 'https://static.hotjar.com/x.js';
		document.body.appendChild(s);
		expect(s.getAttribute('data-agc-type')).toBe('module');
	});

	it('stop() restores the prototypes', () => {
		const before = [Node.prototype.appendChild, Element.prototype.append, Element.prototype.replaceWith];
		guard = startGuard(cfg, only());
		expect(Node.prototype.appendChild).not.toBe(before[0]);
		guard.stop();
		expect([Node.prototype.appendChild, Element.prototype.append, Element.prototype.replaceWith]).toEqual(before);
		const s = document.createElement('script');
		s.src = 'https://static.hotjar.com/x.js';
		document.body.appendChild(s);
		expect(s.getAttribute('src')).toBe('https://static.hotjar.com/x.js');
	});

	it('replaces an iframe inserted via innerHTML with a paused src-less one', async () => {
		guard = startGuard(cfg, only());
		const wrap = document.createElement('div');
		document.body.appendChild(wrap);
		wrap.innerHTML = '<iframe class="a" title="t" src="https://static.hotjar.com/frame"></iframe>';
		const original = wrap.firstElementChild;
		await flush();
		const f = wrap.querySelector('iframe')!;
		expect(f).not.toBe(original);
		expect(f.hasAttribute('src')).toBe(false);
		expect(f.getAttribute('data-agc-src')).toBe('https://static.hotjar.com/frame');
		expect(f.getAttribute('title')).toBe('t');
		expect(f.classList.contains('agc-blocked')).toBe(true);
		expect(f.classList.contains('a')).toBe(true);
	});

	it('does not pause a live script used as insertBefore/replaceChild reference', () => {
		const live = document.createElement('script');
		live.src = 'https://static.hotjar.com/live.js';
		document.body.appendChild(live);
		guard = startGuard(cfg, only());
		const ga = document.createElement('div');
		document.body.insertBefore(ga, live);
		expect(live.getAttribute('src')).toBe('https://static.hotjar.com/live.js');
		const other = document.createElement('div');
		document.body.replaceChild(other, live);
		expect(live.getAttribute('src')).toBe('https://static.hotjar.com/live.js');
	});

	it('covers insertAdjacentElement, replaceChildren and CharacterData.after', () => {
		guard = startGuard(cfg, only());
		const mk = () => {
			const s = document.createElement('script');
			s.src = 'https://static.hotjar.com/x.js';
			return s;
		};
		const div = document.createElement('div');
		document.body.appendChild(div);
		const a = mk(), b = mk(), c = mk();
		div.insertAdjacentElement('beforeend', a);
		div.replaceChildren(b);
		const text = document.createTextNode('t');
		div.appendChild(text);
		text.after(c);
		[a, b, c].forEach((s) => expect(s.hasAttribute('src')).toBe(false));
	});

	it('a second startGuard stops the previous one', () => {
		const first = startGuard(cfg, only());
		const wrapped = Node.prototype.appendChild;
		guard = startGuard(cfg, only());
		expect(Node.prototype.appendChild).not.toBe(wrapped);
		first.stop(); // stale stop must not break the active guard
		const s = document.createElement('script');
		s.src = 'https://static.hotjar.com/x.js';
		guard.stop();
		const orig = Node.prototype.appendChild;
		guard = startGuard(cfg, only());
		guard.stop();
		expect(Node.prototype.appendChild).toBe(orig);
		document.body.appendChild(s);
		expect(s.hasAttribute('src')).toBe(true);
	});

	it('activate() is not re-paused by a running guard', () => {
		document.body.innerHTML =
			'<script type="text/plain" data-agc-service="hotjar" data-agc-src="https://static.hotjar.com/x.js"></script>';
		guard = startGuard(cfg, only()); // allowed() still false for hotjar
		expect(activate(only('hotjar'))).toBe(1);
		const live = scripts()[0];
		expect(live.getAttribute('src')).toBe('https://static.hotjar.com/x.js');
		expect(live.hasAttribute('type')).toBe(false);
	});
});

describe('guard and activate together', () => {
	beforeEach(() => {
		document.head.innerHTML = '';
	});

	it('a tracker inserted synchronously by an activated inline script is still paused', () => {
		const guard = startGuard(cfg, only('ga4'));
		try {
			document.body.innerHTML =
				'<script type="text/plain" data-agc-service="ga4">' +
				'var s=document.createElement("script");s.src="https://static.hotjar.com/c/hotjar-1.js";document.head.appendChild(s);' +
				'</script>';
			activate(only('ga4'));
			const tracker = document.head.querySelector('script[data-agc-service="hotjar"]') as HTMLScriptElement;
			expect(tracker).toBeTruthy();
			expect(tracker.getAttribute('type')).toBe('text/plain');
			expect(tracker.hasAttribute('src')).toBe(false);
			expect(tracker.getAttribute('data-agc-src')).toBe('https://static.hotjar.com/c/hotjar-1.js');
			tracker.remove();
		} finally {
			guard.stop();
		}
	});

	it('the script activate() itself inserts is not paused, even when its URL matches a not-allowed service', () => {
		// service id says ga4 (allowed) but the URL also matches hotjar: the node is ours, so it runs.
		const guard = startGuard(cfg, only('ga4'));
		try {
			document.body.innerHTML =
				'<script type="text/plain" data-agc-service="ga4" data-agc-src="https://static.hotjar.com/x.js"></script>';
			activate(only('ga4'));
			const live = scripts()[0];
			expect(live.getAttribute('src')).toBe('https://static.hotjar.com/x.js');
			expect(live.hasAttribute('data-agc-service')).toBe(false);
		} finally {
			guard.stop();
		}
	});
});
