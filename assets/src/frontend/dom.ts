type Attrs = Record<string, string | boolean | undefined>;

/** Create an element. `true` sets an empty attribute; `false`/undefined skip it. Strings become text nodes. */
export function h<K extends keyof HTMLElementTagNameMap>(
	tag: K,
	attrs: Attrs = {},
	...kids: Array<Node | string | null>
): HTMLElementTagNameMap[K] {
	const el = document.createElement(tag);
	for (const k of Object.keys(attrs)) {
		const v = attrs[k];
		if (v === undefined || v === false) {
			continue;
		}
		el.setAttribute(k, v === true ? '' : v);
	}
	for (const kid of kids) {
		if (kid !== null) {
			el.append(kid);
		}
	}
	return el;
}

let seq = 0;
export const uid = (prefix: string): string => `${prefix}-${++seq}`;

const ICONS: Record<string, string> = {
	cookie: '<path d="M12 3a9 9 0 1 0 9 9 4 4 0 0 1-4-4 4 4 0 0 1-5-5z"/><path d="M8.5 11h.01M12 16h.01M15.5 13h.01M9 15.5h.01"/>',
	shield: '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="m9 12 2 2 4-4"/>',
	gear: '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M5 19l2-2M17 7l2-2"/>',
};

/** Inline SVG icon, decorative (aria-hidden). Markup is static, never from user input. */
export function icon(name: string): HTMLElement {
	const span = document.createElement('span');
	span.className = 'agc-icon';
	span.innerHTML =
		'<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' +
		(ICONS[name] || ICONS.cookie) +
		'</svg>';
	return span;
}

const FOCUSABLE = 'a[href],button:not([disabled]),input:not([disabled]),select,textarea,[tabindex]:not([tabindex="-1"])';

export function focusables(root: HTMLElement): HTMLElement[] {
	return Array.from(root.querySelectorAll<HTMLElement>(FOCUSABLE)).filter((e) => !e.closest('[hidden]'));
}

const traps: HTMLElement[] = [];

/** The admin preview renders the real modules inside a shadow root; there the trap must stay out of the admin's way. */
const inShadow = (el: HTMLElement): boolean => typeof ShadowRoot !== 'undefined' && el.getRootNode() instanceof ShadowRoot;

/**
 * Keep Tab inside `root` (Shift+Tab wraps backwards) and pull stray focus back in.
 * Only the most recently trapped root is active, so a modal can open over a popup banner.
 * Returns a function that releases the trap.
 */
export function trapFocus(root: HTMLElement): () => void {
	traps.push(root);
	const top = (): boolean => {
		// A root removed from the page without release() must not block the traps beneath it.
		for (let i = traps.length - 1; i >= 0; i--) {
			if (!traps[i].isConnected) {
				traps.splice(i, 1);
			}
		}
		return traps[traps.length - 1] === root;
	};
	const onKey = (e: KeyboardEvent): void => {
		if (e.key !== 'Tab' || inShadow(root) || !top()) {
			return;
		}
		const list = focusables(root);
		if (!list.length) {
			e.preventDefault();
			root.focus();
			return;
		}
		const first = list[0];
		const last = list[list.length - 1];
		const active = document.activeElement;
		if (e.shiftKey && (active === first || active === root || !root.contains(active))) {
			e.preventDefault();
			last.focus();
		} else if (!e.shiftKey && (active === last || !root.contains(active))) {
			e.preventDefault();
			first.focus();
		}
	};
	const onFocusIn = (e: FocusEvent): void => {
		if (!root.isConnected) {
			release();
			return;
		}
		if (!inShadow(root) && top() && !root.contains(e.target as Node)) {
			(focusables(root)[0] || root).focus();
		}
	};
	root.addEventListener('keydown', onKey);
	document.addEventListener('focusin', onFocusIn);
	const release = (): void => {
		root.removeEventListener('keydown', onKey);
		document.removeEventListener('focusin', onFocusIn);
		const i = traps.indexOf(root);
		if (i >= 0) {
			traps.splice(i, 1);
		}
	};
	return release;
}
