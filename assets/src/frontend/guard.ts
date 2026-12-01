import type { AgcConfig } from './config';

export type Allowed = (serviceId: string) => boolean;

// Elements activate() inserted itself. The guard leaves exactly these alone; anything
// the activated code inserts meanwhile is still checked.
const ours = new WeakSet<Element>();

export function markOurs(el: Element): void {
	ours.add(el);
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
	if ((el.tagName !== 'SCRIPT' && el.tagName !== 'IFRAME') || el.hasAttribute('data-agc-service') || ours.has(el)) {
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
function pause(el: Element, service: string, cfg: AgcConfig, onIframe?: () => void): void {
	const src = el.getAttribute('src') as string;
	const category = cfg.services.find((s) => s.id === service)?.category ?? '';
	if (el.tagName === 'SCRIPT') {
		if ((el.getAttribute('type') ?? '').trim().toLowerCase() === 'module') {
			el.setAttribute('data-agc-type', 'module');
		}
		el.setAttribute('type', 'text/plain');
	} else {
		el.classList.add('agc-blocked');
		// The iframe is inserted right after this returns; let the caller put a placeholder on it then.
		if (onIframe) {
			queueMicrotask(onIframe);
		}
	}
	el.setAttribute('data-agc-src', src);
	el.removeAttribute('src');
	el.setAttribute('data-agc-service', service);
	el.setAttribute('data-agc-category', category);
}

/** Pause an element and its script/iframe descendants in place (used before insertion). */
function pauseTree(node: unknown, cfg: AgcConfig, allowed: Allowed, onIframe?: () => void): void {
	if (!node || typeof node !== 'object') {
		return;
	}
	const n = node as Node;
	if (n.nodeType === 1) {
		const service = blockedService(n as Element, cfg, allowed);
		if (service !== null) {
			pause(n as Element, service, cfg, onIframe);
		}
	}
	if (n.nodeType === 1 || n.nodeType === 11) {
		(n as Element | DocumentFragment).querySelectorAll('script[src], iframe[src]').forEach((child) => {
			const service = blockedService(child, cfg, allowed);
			if (service !== null) {
				pause(child, service, cfg, onIframe);
			}
		});
	}
}

/**
 * Fallback for nodes already in the DOM (innerHTML / insertAdjacentHTML). Such
 * scripts never execute, so they are paused in place; an iframe has already
 * started navigating, so it is replaced by a fresh src-less one.
 */
function pauseInserted(el: Element, cfg: AgcConfig, allowed: Allowed, onIframe?: () => void): void {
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
	pause(fresh, service, cfg, onIframe);
	el.parentNode?.replaceChild(fresh, el);
}

export interface Guard {
	stop(): void;
}

declare global {
	interface Window {
		/** The guard the small inline script in <head> started before this bundle loaded. */
		agcEarlyGuard?: Guard;
	}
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
export function startGuard(cfg: AgcConfig, allowed: Allowed, onIframePaused?: () => void): Guard {
	current?.stop();
	// Hand over from the early inline guard: restore its prototypes before wrapping them again.
	if (window.agcEarlyGuard) {
		window.agcEarlyGuard.stop();
		delete window.agcEarlyGuard;
	}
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
						const nodes = pick === 'all' ? args : pick === 'first' ? args.slice(0, 1) : args.slice(1, 2);
						nodes.forEach((a) => pauseTree(a, cfg, allowed, onIframePaused));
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
				pauseInserted(el, cfg, allowed, onIframePaused);
				el.querySelectorAll('script[src], iframe[src]').forEach((child) => pauseInserted(child, cfg, allowed, onIframePaused));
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
