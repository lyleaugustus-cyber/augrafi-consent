import type { AgcConfig, Category } from './config';
import { hasConsent, type ConsentState } from './store';

export type GcmValue = 'granted' | 'denied';

/** Spec 7.3: which Google signals each category controls. */
const GCM_MAP: Record<Exclude<Category, 'necessary'>, string[]> = {
	analytics: ['analytics_storage'],
	marketing: ['ad_storage', 'ad_user_data', 'ad_personalization'],
	preferences: ['functionality_storage', 'personalization_storage'],
};

const CATEGORIES: Category[] = ['necessary', 'preferences', 'analytics', 'marketing'];

/** A category is granted only when it has services and every one of them is on. */
export function toGcm(state: ConsentState | null, cfg: AgcConfig): Record<string, GcmValue> {
	const out: Record<string, GcmValue> = { security_storage: 'granted' };
	for (const cat of Object.keys(GCM_MAP) as Array<keyof typeof GCM_MAP>) {
		const value: GcmValue = hasConsent(state, cat, cfg) ? 'granted' : 'denied';
		for (const key of GCM_MAP[cat]) {
			out[key] = value;
		}
	}
	return out;
}

type GtagWindow = Window & { dataLayer?: unknown[]; gtag?: (...args: unknown[]) => void };

export function pushConsentUpdate(state: ConsentState | null, cfg: AgcConfig): void {
	const w = window as GtagWindow;
	w.dataLayer = w.dataLayer || [];
	if (typeof w.gtag !== 'function') {
		// Standard Google shim: it must push `arguments`, not an array, for gtag.js to read it.
		w.gtag = function () {
			// eslint-disable-next-line prefer-rest-params
			w.dataLayer!.push(arguments);
		};
	}
	w.gtag('consent', 'update', toGcm(state, cfg));

	const categories: Record<string, boolean> = {};
	for (const cat of CATEGORIES) {
		categories[cat] = hasConsent(state, cat, cfg);
	}
	w.dataLayer.push({ event: 'agc_consent_update', agc_categories: categories });
}
