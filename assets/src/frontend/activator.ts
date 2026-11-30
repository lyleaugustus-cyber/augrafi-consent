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

function swap(old: HTMLScriptElement, fresh: HTMLScriptElement): void {
	old.parentNode?.replaceChild(fresh, old);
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
		if (el instanceof HTMLScriptElement) {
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
			(el instanceof HTMLImageElement || (el instanceof HTMLIFrameElement && el.classList.contains('agc-blocked'))) &&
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

/** Release elements that the guard paused; they share the server-side contract. */
export function releaseGuarded(allowed: Allowed, root: Document = document): number {
	return activate(allowed, root);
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

function pauseLate(el: Element, cfg: AgcConfig, allowed: Allowed): void {
	const isScript = el instanceof HTMLScriptElement;
	if (!isScript && !(el instanceof HTMLIFrameElement)) {
		return;
	}
	const src = el.getAttribute('src');
	if (!src || el.hasAttribute('data-agc-service')) {
		return;
	}
	const service = serviceFor(cfg, src);
	if (service === null || allowed(service)) {
		return;
	}
	const category = cfg.services.find((s) => s.id === service)?.category ?? '';
	if (isScript) {
		const type = el.getAttribute('type');
		if (type === 'module') {
			el.setAttribute('data-agc-type', type);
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

/**
 * Watch for scripts and iframes added after page load and pause those that
 * belong to a not-yet-allowed service. Mutation observers run as a microtask,
 * so this narrows rather than provably closes the window before a fetch starts.
 */
export function startGuard(cfg: AgcConfig, allowed: Allowed): MutationObserver {
	const observer = new MutationObserver((records) => {
		for (const record of records) {
			record.addedNodes.forEach((node) => {
				if (!(node instanceof Element)) {
					return;
				}
				pauseLate(node, cfg, allowed);
				node.querySelectorAll('script[src], iframe[src]').forEach((child) => pauseLate(child, cfg, allowed));
			});
		}
	});
	observer.observe(document.documentElement, { childList: true, subtree: true });
	return observer;
}
