import apiFetch from '@wordpress/api-fetch';
import type { Style } from './Styler/style';

const NS = '/agc/v1';

export interface Me {
	agency: boolean;
	agency_mode: boolean;
	can_claim: boolean;
	conflicts: unknown[];
}

export interface Preset {
	label: string;
	style: Style;
}

export interface SettingsView {
	texts?: Record<string, string>;
	[key: string]: unknown;
}

export const getMe = (): Promise<Me> => apiFetch<Me>({ path: `${NS}/me` });

/** Whether the Custom CSS field is shown; the server enforces the same rule. */
export const canEditCustomCss = (me: Me): boolean => me.agency || !me.agency_mode;

export const getSettings = (): Promise<SettingsView> => apiFetch<SettingsView>({ path: `${NS}/settings` });
export const getStyle = (): Promise<Style> => apiFetch<Style>({ path: `${NS}/style` });
export const saveStyle = (style: Partial<Style>): Promise<Style> => apiFetch<Style>({ path: `${NS}/style`, method: 'POST', data: style });
export const getPresets = (): Promise<Record<string, Preset>> => apiFetch<Record<string, Preset>>({ path: `${NS}/style/presets` });

export interface SiteMatch {
	source: 'divi5' | 'theme.json' | 'none';
	style: { colors?: Partial<Style['colors']>; font_family?: string };
	matched: number;
}
export const matchSite = (): Promise<SiteMatch> => apiFetch<SiteMatch>({ path: `${NS}/style/match-site` });

export const exportStyle = async (): Promise<string> => (await apiFetch<{ json: string }>({ path: `${NS}/style/export` })).json;
export const importStyle = (json: string): Promise<Style> => apiFetch<Style>({ path: `${NS}/style/import`, method: 'POST', data: { json } });

let cssPromise: Promise<string> | null = null;

/** Text of the built front-end stylesheet, for the preview's shadow root. Rejects (and retries next call) if it cannot be fetched. */
export function loadFrontendCss(): Promise<string> {
	if (!cssPromise) {
		const url = window.agcAdmin?.frontendCssUrl;
		cssPromise = (url ? fetch(url) : Promise.reject(new Error('no stylesheet url')))
			.then((r) => {
				if (!r.ok) {
					throw new Error('stylesheet request failed');
				}
				return r.text();
			})
			.catch((e) => {
				cssPromise = null;
				throw e;
			});
	}
	return cssPromise;
}

/** Forget the cached stylesheet (used by tests). */
export function resetFrontendCss(): void {
	cssPromise = null;
}
