import type { AgcConfig } from './config';
import { hasConsent, type ConsentState } from './store';

/** window.agcConsent, the small public API for themes and other plugins. */
export function installApi(cfg: AgcConfig, getState: () => ConsentState | null, open: () => void): void {
	window.agcConsent = {
		get: getState,
		has: (key: string) => hasConsent(getState(), key, cfg),
		open,
	};
}
