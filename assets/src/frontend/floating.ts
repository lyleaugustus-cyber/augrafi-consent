import type { AgcConfig } from './config';
import { t } from './config';
import { h, icon } from './dom';

export function removeFloating(): void {
	document.querySelectorAll('.agc-floating').forEach((n) => n.remove());
}

/** Small button that reopens the preferences, so consent can be withdrawn as easily as given. */
export function mountFloating(cfg: AgcConfig, onOpen: () => void): void {
	removeFloating();
	if (!cfg.floatingButton) {
		return;
	}
	const b = h(
		'button',
		{
			type: 'button',
			class: `agc-root agc-floating agc-floating--${cfg.floatingPosition === 'br' ? 'br' : 'bl'}`,
			'aria-label': t(cfg, 'cookie_settings'),
		},
		icon(cfg.floatingIcon)
	);
	b.addEventListener('click', onOpen);
	document.body.appendChild(b);
}
