import type { AgcConfig, Category } from './config';
import { t } from './config';
import { h, trapFocus, uid } from './dom';
import { gpcActive, type ConsentState } from './store';

const CATEGORIES: Category[] = ['necessary', 'preferences', 'analytics', 'marketing'];

function setSwitch(b: HTMLElement, on: boolean): void {
	b.setAttribute('aria-checked', on ? 'true' : 'false');
}

const isOn = (b: Element): boolean => b.getAttribute('aria-checked') === 'true';

/**
 * Preferences dialog: a switch per category with an expandable switch per service.
 * Esc, the close button and the overlay close it without recording anything.
 * Only Save calls onSave, with every optional service's on/off value.
 * With `opts.dns` the marketing switches start off whatever was stored.
 */
export function openModal(
	cfg: AgcConfig,
	state: ConsentState | null,
	onSave: (choices: Record<string, boolean>) => void,
	opts: { dns?: boolean } = {}
): void {
	if (document.querySelector('.agc-modal')) {
		return;
	}
	const opener = document.activeElement as HTMLElement | null;
	const titleId = uid('agc-modal-title');

	const sw = (label: string, on: boolean, locked: boolean, attrs: Record<string, string>): HTMLButtonElement => {
		const b = h('button', { type: 'button', role: 'switch', class: 'agc-switch', 'aria-labelledby': label, disabled: locked, ...attrs });
		setSwitch(b, on);
		return b;
	};

	const serviceSwitches: HTMLButtonElement[] = [];
	// Hidden services have no switch of their own; the category switch and Save still carry them.
	const hiddenOn: Record<string, boolean> = {};
	const rows: HTMLElement[] = [];

	for (const cat of CATEGORIES) {
		const list = cfg.services.filter((s) => s.category === cat);
		if (cat !== 'necessary' && !list.length) {
			continue;
		}
		const locked = cat === 'necessary';
		const nameId = uid('agc-cat');
		const listId = uid('agc-services');
		const catName = t(cfg, 'cat_' + cat);
		// "Do not sell or share" opens with marketing off; nothing is saved until the visitor saves.
		const forcedOff = !!opts.dns && cat === 'marketing';
		const catSwitch = sw(nameId, locked || (!forcedOff && list.length > 0 && list.every((s) => !!state && !!state.s[s.id])), locked, {
			'data-category': cat,
		});
		const shown = list.filter((s) => !s.hidden);
		for (const s of list) {
			if (s.hidden) {
				hiddenOn[s.id] = !locked && !forcedOff && !!(state && state.s[s.id]);
			}
		}
		const serviceOn = (id: string): boolean =>
			id in hiddenOn ? hiddenOn[id] : isOn(serviceSwitches.find((b) => b.getAttribute('data-service') === id) as HTMLElement);

		const items = shown.map((s) => {
			const sid = uid('agc-svc');
			const b = sw(sid, locked || (!forcedOff && !!(state && state.s[s.id])), locked, { 'data-service': s.id });
			serviceSwitches.push(b);
			b.addEventListener('click', () => {
				setSwitch(b, !isOn(b));
				setSwitch(catSwitch, list.every((x) => serviceOn(x.id)));
			});
			return h(
				'li',
				{ class: 'agc-service' },
				h(
					'div',
					{ class: 'agc-service__info' },
					h('span', { class: 'agc-service__name', id: sid }, s.name),
					s.description ? h('span', { class: 'agc-service__desc' }, s.description) : null,
					s.policyUrl
						? h('a', { href: s.policyUrl, target: '_blank', rel: 'noopener noreferrer' }, t(cfg, 'privacy_policy'))
						: null
				),
				b
			);
		});
		const servicesEl = h('ul', { class: 'agc-services', id: listId, hidden: true }, ...items);
		const expand = h(
			'button',
			{
				type: 'button',
				class: 'agc-expand',
				'data-expand': cat,
				'aria-expanded': 'false',
				'aria-controls': listId,
				'aria-label': t(cfg, 'show_services', catName),
			},
			h('span', { class: 'agc-chevron', 'aria-hidden': 'true' })
		);
		expand.addEventListener('click', () => {
			const open = expand.getAttribute('aria-expanded') !== 'true';
			expand.setAttribute('aria-expanded', open ? 'true' : 'false');
			servicesEl.hidden = !open;
		});

		if (!locked) {
			catSwitch.addEventListener('click', () => {
				const next = !isOn(catSwitch);
				setSwitch(catSwitch, next);
				serviceSwitches.filter((b) => list.some((s) => s.id === b.getAttribute('data-service'))).forEach((b) => setSwitch(b, next));
				list.forEach((s) => {
					if (s.hidden) {
						hiddenOn[s.id] = next;
					}
				});
			});
		}

		rows.push(
			h(
				'section',
				{ class: 'agc-cat' },
				h(
					'div',
					{ class: 'agc-cat__head' },
					shown.length ? expand : null,
					h(
						'div',
						{ class: 'agc-cat__info' },
						h('span', { class: 'agc-cat__name', id: nameId }, catName),
						locked ? h('span', { class: 'agc-cat__always' }, t(cfg, 'always_on')) : null,
						h('span', { class: 'agc-cat__desc' }, cfg.texts[cat + '_description'] || '')
					),
					catSwitch
				),
				shown.length ? servicesEl : null
			)
		);
	}

	const save = h('button', { type: 'button', class: 'agc-btn agc-btn--choice' }, t(cfg, 'save'));
	const close = h('button', { type: 'button', class: 'agc-close', 'aria-label': t(cfg, 'close') }, h('span', { 'aria-hidden': 'true' }, '×'));

	const box = h(
		'div',
		{ class: 'agc-modal__box', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': titleId, tabindex: '-1' },
		h('div', { class: 'agc-modal__head' }, h('h2', { id: titleId }, t(cfg, 'preferences')), close),
		h(
			'div',
			{ class: 'agc-modal__body' },
			h('p', {}, t(cfg, 'message')),
			gpcActive() ? h('p', { class: 'agc-gpc' }, t(cfg, 'gpc')) : null,
			...rows,
			state && state.id ? h('p', { class: 'agc-consent-id' }, `${t(cfg, 'consent_id')}: `, h('code', {}, state.id)) : null
		),
		h(
			'div',
			{ class: 'agc-modal__foot' },
			save,
			cfg.creditLink
				? h('a', { class: 'agc-credit', href: 'https://augrafi.co.za/', target: '_blank', rel: 'noopener' }, t(cfg, 'credit'))
				: null
		)
	);
	const overlay = h('div', { class: 'agc-overlay', 'aria-hidden': 'true' });
	const root = h('div', { class: `agc-root agc-modal agc-preset-${cfg.buttonPreset || 'solid'}` }, overlay, box);

	const release = trapFocus(root);
	const dismiss = (): void => {
		release();
		root.remove();
		if (opener && opener.isConnected) {
			opener.focus();
		}
	};

	root.addEventListener('keydown', (e) => {
		if (e.key === 'Escape') {
			e.stopPropagation();
			dismiss();
		}
	});
	overlay.addEventListener('click', dismiss);
	close.addEventListener('click', dismiss);
	save.addEventListener('click', () => {
		const choices: Record<string, boolean> = {};
		for (const b of serviceSwitches) {
			if (!b.disabled) {
				choices[b.getAttribute('data-service') as string] = isOn(b);
			}
		}
		Object.assign(choices, hiddenOn);
		dismiss();
		onSave(choices);
	});

	document.body.appendChild(root);
	box.focus();
}
