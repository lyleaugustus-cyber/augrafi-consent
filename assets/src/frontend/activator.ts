import type { AgcConfig } from './config';

type Allowed = (serviceId: string) => boolean;

const PAUSED_SCRIPT = 'script[type="text/plain"][data-agc-service]';

// Inline scripts already queued behind an external script; stops a second
// activate() call from releasing them before the external one has loaded.
const waiting = new WeakSet<Element>();

function isPausedScript(el: Element | null): el is HTMLScriptElement {
	return !!el && el.matches(PAUSED_SCRIPT);
}

/** Build a live copy of a paused script. Cloning would not execute, so create anew. */
function liveScript(old: HTMLScriptElement): HTMLScriptElement {
	const doc = old.ownerDocument;
	const fresh = doc.createElement('script');
	for (const attr of Array.from(old.attributes)) {
		if (attr.name === 'type' || attr.name === 'src' || attr.name.startsWith('data-agc-')) {
			continue;
		}
		fresh.setAttribute(attr.name, attr.value);
	}
	if (old.nonce) {
		fresh.nonce = old.nonce; // browsers hide the nonce attribute; copy the property
	}
	const type = old.getAttribute('data-agc-type');
	if (type) {
		fresh.setAttribute('type', type);
	}
	const src = old.getAttribute('data-agc-src');
	if (src) {
		// Injected scripts default to async; keep document order unless the page asked for async.
		if (!old.hasAttribute('async')) {
			fresh.async = false;
		}
		fresh.setAttribute('src', src);
	} else {
		fresh.textContent = old.textContent;
	}
	return fresh;
}

// Non-zero while activate() inserts its own elements, so the guard never re-pauses them.
let bypass = 0;

function swap(old: HTMLScriptElement, fresh: HTMLScriptElement): void {
	bypass++;
	try {
		old.parentNode?.replaceChild(fresh, old);
	} finally {
		bypass--;
	}
}

function activateScript(old: HTMLScriptElement, allowed: Allowed): void {
	const service = old.getAttribute('data-agc-service') ?? '';
	const fresh = liveScript(old);
	const next = old.nextElementSibling;
	const followed =
		old.hasAttribute('data-agc-src') &&
		isPausedScript(next) &&
		!next.hasAttribute('data-agc-src') &&
		next.getAttribute('data-agc-service') === service &&
		allowed(service)
			? next
			: null;

	if (followed) {
		waiting.add(followed);
		const release = (): void => {
			waiting.delete(followed);
			swap(followed, liveScript(followed));
		};
		fresh.addEventListener('load', release, { once: true });
		fresh.addEventListener('error', release, { once: true });
	}
	swap(old, fresh);
}

/**
 * Turn paused scripts, pixels and bare blocked iframes back on for allowed
 * services. Returns the number of elements activated. Iframes already replaced
 * by a placeholder are no longer in the DOM as iframe.agc-blocked, so they are
 * left to the placeholder module.
 */
export function activate(allowed: Allowed, root: Document = document): number {
	let count = 0;
	const nodes = Array.from(root.querySelectorAll('[data-agc-service]'));
	for (const el of nodes) {
		const service = el.getAttribute('data-agc-service') ?? '';
		if (!allowed(service) || waiting.has(el) || !el.isConnected) {
			continue;
		}
		if (el.tagName === 'SCRIPT') {
			if (!isPausedScript(el)) {
				continue;
			}
			const followed = el.hasAttribute('data-agc-src') ? el.nextElementSibling : null;
			activateScript(el, allowed);
			count++;
			if (followed && waiting.has(followed)) {
				count++; // the inline script is committed; it runs after the external one settles
			}
		} else if (
			(el.tagName === 'IMG' || (el.tagName === 'IFRAME' && el.classList.contains('agc-blocked'))) &&
			el.hasAttribute('data-agc-src')
		) {
			el.setAttribute('src', el.getAttribute('data-agc-src') as string);
			el.removeAttribute('data-agc-src');
			el.removeAttribute('data-agc-service');
			el.removeAttribute('data-agc-category');
			el.classList.remove('agc-blocked');
			count++;
		}
	}
	return count;
}

function serviceFor(cfg: AgcConfig, url: string): string | null {
	const haystack = url.toLowerCase();
	for (const [id, patterns] of Object.entries(cfg.patterns)) {
		if (patterns.some((p) => p !== '' && haystack.includes(p.toLowerCase()))) {
			return id;
		}
	}
	return null;
}

/** The service id when this element is a script/iframe with a src of a not-allowed service. */
function blockedService(el: Element, cfg: AgcConfig, allowed: Allowed): string | null {
	if ((el.tagName !== 'SCRIPT' && el.tagName !== 'IFRAME') || el.hasAttribute('data-agc-service')) {
		return null;
	}
	const src = el.getAttribute('src');
	if (!src) {
		return null;
	}
	const service = serviceFor(cfg, src);
	return service === null || allowed(service) ? null : service;
}

/** Apply the paused-tag contract to `el` (src moves to data-agc-src, service attrs added). */
function pause(el: Element, service: string, cfg: AgcConfig): void {
	const src = el.getAttribute('src') as string;
	const category = cfg.services.find((s) => s.id === service)?.category ?? '';
	if (el.tagName === 'SCRIPT') {
		if ((el.getAttribute('type') ?? '').trim().toLowerCase() === 'module') {
			el.setAttribute('data-agc-type', 'module');
		}
		el.setAttribute('type', 'text/plain');
	} else {
		el.classList.add('agc-blocked');
	}
	el.setAttribute('data-agc-src', src);
	el.removeAttribute('src');
	el.setAttribute('data-agc-service', service);
	el.setAttribute('data-agc-category', category);
}

/** Pause an element and its script/iframe descendants in place (used before insertion). */
function pauseTree(node: unknown, cfg: AgcConfig, allowed: Allowed): void {
	if (!node || typeof node !== 'object') {
		return;
	}
	const n = node as Node;
	if (n.nodeType === 1) {
		const service = blockedService(n as Element, cfg, allowed);
		if (service !== null) {
			pause(n as Element, service, cfg);
		}
	}
	if (n.nodeType === 1 || n.nodeType === 11) {
		(n as Element | DocumentFragment).querySelectorAll('script[src], iframe[src]').forEach((child) => {
			const service = blockedService(child, cfg, allowed);
			if (service !== null) {
				pause(child, service, cfg);
			}
		});
	}
}

/**
 * Fallback for nodes already in the DOM (innerHTML / insertAdjacentHTML). Such
 * scripts never execute, so they are paused in place; an iframe has already
 * started navigating, so it is replaced by a fresh src-less one.
 */
function pauseInserted(el: Element, cfg: AgcConfig, allowed: Allowed): void {
	const service = blockedService(el, cfg, allowed);
	if (service === null) {
		return;
	}
	if (el.tagName === 'SCRIPT') {
		pause(el, service, cfg);
		return;
	}
	const fresh = el.ownerDocument.createElement('iframe');
	for (const attr of Array.from(el.attributes)) {
		if (attr.name !== 'src') {
			fresh.setAttribute(attr.name, attr.value);
		}
	}
	fresh.setAttribute('src', el.getAttribute('src') as string);
	pause(fresh, service, cfg);
	el.parentNode?.replaceChild(fresh, el);
}

export interface Guard {
	stop(): void;
}

type Pick = 'first' | 'second' | 'all';

// Which arguments are nodes being inserted. For insertBefore/replaceChild the
// second argument is an existing live node and must not be touched.
const WRAPPED: Array<[string, Array<[string, Pick]>]> = [
	['Node', [['appendChild', 'first'], ['insertBefore', 'first'], ['replaceChild', 'first']]],
	[
		'Element',
		[
			['append', 'all'], ['prepend', 'all'], ['before', 'all'], ['after', 'all'],
			['replaceWith', 'all'], ['replaceChildren', 'all'], ['insertAdjacentElement', 'second'],
		],
	],
	['CharacterData', [['before', 'all'], ['after', 'all'], ['replaceWith', 'all']]],
	['Document', [['append', 'all'], ['prepend', 'all'], ['replaceChildren', 'all']]],
	['DocumentFragment', [['append', 'all'], ['prepend', 'all'], ['replaceChildren', 'all']]],
];

let current: Guard | null = null;

/**
 * Pause scripts and iframes of not-allowed services that other JavaScript
 * inserts after load. Insertion APIs are wrapped so the node is paused BEFORE
 * the browser sees it (a script's fetch starts on insertion, too early for a
 * MutationObserver); the observer remains as a fallback for HTML-string
 * insertion. Best-effort only: not covered are document.write, setting src on
 * an already-inserted script or iframe, and insertion into shadow roots via
 * paths not listed above. Server-side rewriting is the primary defence.
 * Only one guard runs at a time: starting a new one stops the previous.
 * Call stop() to restore the prototypes and disconnect.
 */
export function startGuard(cfg: AgcConfig, allowed: Allowed): Guard {
	current?.stop();
	const restore: Array<() => void> = [];
	const w = window as unknown as Record<string, { prototype: Record<string, unknown> } | undefined>;
	for (const [ctor, methods] of WRAPPED) {
		const proto = w[ctor]?.prototype;
		if (!proto) {
			continue;
		}
		for (const [name, pick] of methods) {
			const original = Object.getOwnPropertyDescriptor(proto, name);
			if (!original || typeof original.value !== 'function') {
				continue;
			}
			const fn = original.value as (...a: unknown[]) => unknown;
			Object.defineProperty(proto, name, {
				...original,
				value: function (this: unknown, ...args: unknown[]): unknown {
					try {
						if (!bypass) {
							const nodes = pick === 'all' ? args : pick === 'first' ? args.slice(0, 1) : args.slice(1, 2);
							nodes.forEach((a) => pauseTree(a, cfg, allowed));
						}
					} catch (e) {
						// never break the page because of the guard
					}
					return fn.apply(this, args);
				},
			});
			restore.push(() => Object.defineProperty(proto, name, original));
		}
	}

	const observer = new MutationObserver((records) => {
		for (const record of records) {
			record.addedNodes.forEach((node) => {
				if (node.nodeType !== 1) {
					return;
				}
				const el = node as Element;
				pauseInserted(el, cfg, allowed);
				el.querySelectorAll('script[src], iframe[src]').forEach((child) => pauseInserted(child, cfg, allowed));
			});
		}
	});
	observer.observe(document.documentElement, { childList: true, subtree: true });

	const guard: Guard = {
		stop(): void {
			observer.disconnect();
			restore.forEach((r) => r());
			restore.length = 0;
			if (current === guard) {
				current = null;
			}
		},
	};
	current = guard;
	return guard;
}
