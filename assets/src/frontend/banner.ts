import type { AgcConfig } from './config';
import { t } from './config';
import { h, trapFocus, uid } from './dom';
import type { Method } from './store';

const LAYOUTS = ['bar-bottom', 'bar-top', 'box-bl', 'box-br', 'box-tl', 'box-tr', 'popup'];

/**
 * First layer. Accept and Reject get the identical class list on purpose
 * (same size, colour and weight); Preferences is the secondary button.
 * Inserted as the first child of <body> so it is early in the tab order.
 */
export function mountBanner(cfg: AgcConfig, onChoice: (m: Method) => void, onPrefs: () => void): HTMLElement {
	document.querySelectorAll('.agc-banner').forEach((n) => n.remove());

	const layout = LAYOUTS.indexOf(cfg.layout) >= 0 ? cfg.layout : 'bar-bottom';
	const popup = layout === 'popup';
	const titleId = uid('agc-title');
	const msgId = uid('agc-msg');

	const choice = (key: 'accept' | 'reject', method: Method): HTMLButtonElement => {
		const b = h('button', { type: 'button', class: 'agc-btn agc-btn--choice' }, t(cfg, key));
		b.addEventListener('click', () => onChoice(method));
		return b;
	};
	const accept = choice('accept', 'accept_all');
	const reject = choice('reject', 'reject_all');
	const prefs = h(
		'button',
		{ type: 'button', class: 'agc-btn agc-btn--secondary' + (cfg.preferencesAsLink ? ' agc-btn--link' : '') },
		t(cfg, 'preferences')
	);
	prefs.addEventListener('click', onPrefs);

	const buttons = cfg.buttonOrder === 'accept-reject' ? [accept, reject, prefs] : [reject, accept, prefs];

	const box = h(
		'div',
		{ class: 'agc-banner__box', tabindex: popup ? '-1' : undefined },
		cfg.logoUrl ? h('img', { class: 'agc-banner__logo', src: cfg.logoUrl, alt: '' }) : null,
		h(
			'div',
			{ class: 'agc-banner__text' },
			h('h2', { class: 'agc-banner__title', id: titleId }, t(cfg, 'title')),
			h('p', { class: 'agc-banner__msg', id: msgId }, t(cfg, 'message'))
		),
		h('div', { class: 'agc-banner__actions' }, ...buttons)
	);

	const root = h(
		'div',
		{
			class: `agc-root agc-banner agc-layout-${layout} agc-preset-${cfg.buttonPreset || 'solid'}`,
			role: popup ? 'dialog' : 'region',
			'aria-modal': popup ? 'true' : undefined,
			'aria-labelledby': popup ? titleId : undefined,
			'aria-describedby': popup ? msgId : undefined,
			'aria-label': popup ? undefined : t(cfg, 'title'),
		},
		popup ? h('div', { class: 'agc-overlay', 'aria-hidden': 'true' }) : null,
		box
	);

	document.body.insertBefore(root, document.body.firstChild);
	if (popup) {
		trapFocus(root);
		box.focus();
	}
	return root;
}
