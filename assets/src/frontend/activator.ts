import { markOurs, startGuard, type Allowed, type Guard } from './guard';

export { startGuard };
export type { Guard };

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

/** Put the live copy in place. Only that node is exempt from the guard, never the code it runs. */
function swap(old: HTMLScriptElement, fresh: HTMLScriptElement): void {
	markOurs(fresh);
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
