import type { AgcConfig } from './config';
import type { ConsentState } from './store';

const TYPE = 'text/plain;charset=UTF-8';

/**
 * Posts the decision to the consent log. Fire and forget: never throws, never blocks.
 * text/plain keeps the request CORS-simple, so there is no preflight.
 */
export function logConsent(state: ConsentState, cfg: AgcConfig): void {
	try {
		const s: Record<string, number> = {};
		for (const id of Object.keys(state.s)) {
			s[id] = state.s[id] ? 1 : 0;
		}
		const body = JSON.stringify({ id: state.id, v: state.v, s, m: state.m, gpc: !!state.gpc, path: location.pathname });

		let sent = false;
		try {
			if (typeof navigator.sendBeacon === 'function') {
				sent = navigator.sendBeacon(cfg.restUrl, new Blob([body], { type: TYPE }));
			}
		} catch (e) {
			sent = false;
		}
		if (!sent && typeof fetch === 'function') {
			const p = fetch(cfg.restUrl, {
				method: 'POST',
				keepalive: true,
				credentials: 'omit',
				headers: { 'Content-Type': TYPE },
				body,
			});
			if (p && typeof p.catch === 'function') {
				p.catch(() => {});
			}
		}
	} catch (e) {
		// Logging must never affect the visitor.
	}
}
