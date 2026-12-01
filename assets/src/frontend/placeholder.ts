import type { AgcConfig } from './config';
import { t } from './config';
import { h, uid } from './dom';

interface Entry {
	box: HTMLElement;
	iframe: HTMLIFrameElement;
	service: string;
}

// Blocked iframes live here, out of the DOM, so activate() cannot release them underneath the placeholder.
let entries: Entry[] = [];

function ratio(iframe: HTMLElement): string {
	const w = parseInt(iframe.getAttribute('width') || '', 10);
	const hh = parseInt(iframe.getAttribute('height') || '', 10);
	return w > 0 && hh > 0 ? `${w} / ${hh}` : '16 / 9';
}

/** Put the original iframe back with its src restored. */
function load(entry: Entry): void {
	const { box, iframe } = entry;
	entries = entries.filter((e) => e !== entry);
	if (!box.isConnected) {
		return;
	}
	iframe.setAttribute('src', iframe.getAttribute('data-agc-src') as string);
	iframe.removeAttribute('data-agc-src');
	iframe.classList.remove('agc-blocked');
	if (!iframe.getAttribute('class')) {
		iframe.removeAttribute('class');
	}
	// data-agc-service stays on purpose: the guard treats a tagged element as already decided and leaves it alone.
	const focusInside = box.contains(document.activeElement);
	box.replaceWith(iframe);
	if (focusInside) {
		iframe.focus();
	}
}

/**
 * Replace each blocked iframe of a not-allowed service with a placeholder, and
 * load the iframes of placeholders whose service has since been allowed.
 * Safe to call again after every choice.
 */
export function mountPlaceholders(
	cfg: AgcConfig,
	isAllowed: (serviceId: string) => boolean,
	onAllowService: (id: string, remember: boolean) => void
): void {
	entries = entries.filter((e) => e.box.isConnected);
	for (const entry of entries.slice()) {
		if (isAllowed(entry.service)) {
			load(entry);
		}
	}

	document.querySelectorAll<HTMLIFrameElement>('iframe.agc-blocked[data-agc-service]').forEach((iframe) => {
		const service = iframe.getAttribute('data-agc-service') as string;
		if (isAllowed(service) || !iframe.parentNode) {
			return;
		}
		const known = cfg.services.find((s) => s.id === service);
		const name = known ? known.name : service;
		const check = h('input', { type: 'checkbox', id: uid('agc-remember') });
		const button = h('button', { type: 'button', class: 'agc-btn agc-btn--choice' }, t(cfg, 'placeholder_button'));
		const box = h(
			'div',
			{ class: 'agc-root agc-placeholder', role: 'group', 'aria-label': name, 'data-agc-ratio': ratio(iframe) },
			h('p', { class: 'agc-placeholder__name' }, name),
			h('p', { class: 'agc-placeholder__text' }, t(cfg, 'placeholder')),
			button,
			// Hidden services are in the config too, so they can be remembered; only an unknown id cannot.
			known ? h('label', { class: 'agc-check', for: check.id }, check, t(cfg, 'always_allow', name)) : null
		);
		box.style.setProperty('aspect-ratio', ratio(iframe));
		const width = parseInt(iframe.getAttribute('width') || '', 10);
		if (width > 0) {
			box.style.setProperty('max-width', width + 'px');
		}

		const entry: Entry = { box, iframe, service };
		button.addEventListener('click', () => {
			onAllowService(service, check.checked);
			// Remembered or not, only this placeholder loads here; the rest follow on the next scan.
			load(entry);
		});
		iframe.replaceWith(box);
		entries.push(entry);
	});
}
