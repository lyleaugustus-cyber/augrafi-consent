import { activate, startGuard, type Guard } from './activator';
import { installApi } from './api';
import { mountBanner } from './banner';
import { getConfig, type AgcConfig } from './config';
import { pushConsentUpdate } from './consent-mode';
import { mountFloating } from './floating';
import { logConsent } from './logger';
import { openModal } from './modal';
import { mountPlaceholders } from './placeholder';
import { applyChoice, gpcActive, hasAnswered, hasConsent, readConsent, writeConsent, type ConsentState, type Method } from './store';

let guard: Guard | null = null;
let openLinkHandler: ((e: MouseEvent) => void) | null = null;

/** Start the front end. Exported so tests (and a later re-init) can run it with a given config. */
export function boot(cfg: AgcConfig): void {
	let state: ConsentState | null = readConsent(cfg);
	// Read the live state on every call: the guard outlives each choice.
	const allowed = (id: string): boolean => hasConsent(state, id, cfg);

	const showFloating = (): void => mountFloating(cfg, () => openPrefs());
	const placeholders = (): void => mountPlaceholders(cfg, allowed, onEmbedAllow);

	function openPrefs(dns = false): void {
		openModal(cfg, state, (choices) => choose('custom', choices, true), { dns });
	}

	function choose(method: Method, choices: Record<string, boolean> = {}, fromUi = false): void {
		state = applyChoice(method, cfg, state, gpcActive(), choices);
		writeConsent(state, cfg);
		activate(allowed);
		pushConsentUpdate(state, cfg);
		logConsent(state, cfg);
		document.dispatchEvent(new CustomEvent('agc:consent', { detail: state }));

		placeholders();
		if (!hasAnswered(state, cfg)) {
			// "Always allow" on an embed is not an answer to the banner: it stays up.
			return;
		}
		document.querySelectorAll('.agc-banner').forEach((n) => n.remove());
		showFloating();
		if (fromUi) {
			// The button that had focus is gone; keep keyboard users in place.
			(document.querySelector('.agc-floating') as HTMLElement | null)?.focus();
		}
	}

	// Only "always allow" is a consent choice; loading once leaves no trace.
	function onEmbedAllow(id: string, remember: boolean): void {
		if (remember) {
			choose('embed_placeholder', { [id]: true });
		}
	}

	guard?.stop();
	guard = startGuard(cfg, allowed, placeholders);
	// Any [data-agc-open] element (the preferences shortcode, Divi module) or menu link (#agc-preferences, #agc-do-not-sell) reopens the preferences.
	if (openLinkHandler) {
		document.removeEventListener('click', openLinkHandler);
	}
	openLinkHandler = (e: MouseEvent): void => {
		const target = e.target as Element | null;
		const opener = target?.closest?.('[data-agc-open], a[href="#agc-preferences"], a[href="#agc-do-not-sell"]');
		if (opener) {
			e.preventDefault();
			openPrefs(opener.getAttribute('data-agc-open') === 'dns' || opener.getAttribute('href') === '#agc-do-not-sell');
		}
	};
	document.addEventListener('click', openLinkHandler);
	installApi(cfg, () => state, () => openPrefs());

	if (state) {
		activate(allowed);
		pushConsentUpdate(state, cfg);
	}
	if (hasAnswered(state, cfg)) {
		placeholders();
		showFloating();
	} else {
		mountBanner(cfg, (m) => choose(m, {}, true), () => openPrefs());
		placeholders();
	}
}

if (window.agcConfig) {
	boot(getConfig());
}
