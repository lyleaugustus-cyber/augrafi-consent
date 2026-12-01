import apiFetch from '@wordpress/api-fetch';
import type { Style } from './Styler/style';

const NS = '/agc/v1';

export interface AdminUser {
	id: number;
	name: string;
	email: string;
}

export interface Claim {
	user_id: number;
	name: string;
	time: number;
}

export interface Me {
	agency: boolean;
	agency_mode: boolean;
	can_claim: boolean;
	/** Display names of other active consent plugins. */
	conflicts: string[];
	/** Administrators, for agency users only. */
	users?: AdminUser[];
	/** Claim log, for agency users only. */
	claims?: Claim[];
}

export interface Preset {
	label: string;
	style: Style;
}

export interface CustomRule {
	pattern: string;
	category: string;
	name: string;
}

/** Settings as the REST API returns them; restricted keys are absent for client admins in Agency mode. */
export interface SettingsView {
	enabled?: boolean;
	wizard_done?: boolean;
	regions?: string[];
	company_name?: string;
	contact_email?: string;
	privacy_page_id?: number;
	cookie_policy_page_id?: number;
	services_hidden?: string[];
	services_necessary?: Record<string, string>;
	custom_rules?: CustomRule[];
	policy_version?: number;
	consent_mode?: 'basic' | 'advanced';
	disable_for_admins?: boolean;
	consent_months?: number;
	floating_button?: boolean;
	credit_link?: boolean;
	log_retention_months?: number;
	delete_data_on_uninstall?: boolean;
	agency_mode?: boolean;
	agency_users?: number[];
	texts?: Record<string, string>;
}

export const getMe = (): Promise<Me> => apiFetch<Me>({ path: `${NS}/me` });

/** Whether the Custom CSS field is shown; the server enforces the same rule. */
export const canEditCustomCss = (me: Me): boolean => me.agency || !me.agency_mode;

export const getSettings = (): Promise<SettingsView> => apiFetch<SettingsView>({ path: `${NS}/settings` });
export const saveSettings = (partial: Partial<SettingsView>): Promise<SettingsView> => apiFetch<SettingsView>({ path: `${NS}/settings`, method: 'POST', data: partial });

export interface ServiceInfo {
	id: string;
	name: string;
	category: string;
	effective_category: string;
	hidden: boolean;
}
export const getServices = (): Promise<ServiceInfo[]> => apiFetch<ServiceInfo[]>({ path: `${NS}/services` });

export interface ScanResult {
	found: Record<string, string[]>;
	errors: string[];
	services: Array<{ id: string; name: string; category: string }>;
}
export const scanSite = (): Promise<ScanResult> => apiFetch<ScanResult>({ path: `${NS}/scan`, method: 'POST' });

export const bumpPolicy = (): Promise<{ policy_version: number }> => apiFetch<{ policy_version: number }>({ path: `${NS}/policy/bump`, method: 'POST' });
export const claimAgency = (): Promise<Me> => apiFetch<Me>({ path: `${NS}/agency/claim`, method: 'POST' });
export const createCookiePolicyPage = (): Promise<{ id: number; edit_url: string }> => apiFetch<{ id: number; edit_url: string }>({ path: `${NS}/pages/cookie-policy`, method: 'POST' });

export interface PageOption {
	id: number;
	title: { rendered: string };
}
export const getPages = (): Promise<PageOption[]> => apiFetch<PageOption[]>({ path: '/wp/v2/pages?per_page=100&status=publish&orderby=title&order=asc&_fields=id,title' });

export interface LogFilters {
	from?: string;
	to?: string;
	method?: string;
	consent_id?: string;
}
export interface LogRow {
	id: number;
	created_at: string;
	consent_id: string;
	method: string;
	gpc: boolean;
	policy_version: number;
	path: string;
	ua_family: string;
}
export interface LogPage {
	rows: LogRow[];
	total: number;
	page: number;
	per_page: number;
	pages: number;
}

function query(params: Record<string, string | number | undefined>): string {
	const q = new URLSearchParams();
	for (const [k, v] of Object.entries(params)) {
		if (v !== undefined && v !== '') {
			q.set(k, String(v));
		}
	}
	const text = q.toString();
	return text ? `?${text}` : '';
}

export const getLog = (filters: LogFilters, page: number): Promise<LogPage> => apiFetch<LogPage>({ path: `${NS}/log${query({ ...filters, page })}` });
export const getLogCounts = (from: string, to: string): Promise<Record<string, number>> => apiFetch<Record<string, number>>({ path: `${NS}/log/counts${query({ from, to })}` });

/** The REST nonce, for links the browser follows itself (WordPress accepts it as `_wpnonce` on cookie-authenticated requests). */
export function restNonce(): string {
	const w = window as unknown as { wpApiSettings?: { nonce?: string }; wp?: { apiFetch?: { nonceMiddleware?: { nonce?: string } } } };
	return w.wp?.apiFetch?.nonceMiddleware?.nonce || w.wpApiSettings?.nonce || '';
}

/** Download link for the CSV export, carrying the current filters and the REST nonce. */
export function logExportUrl(filters: LogFilters): string {
	const base = window.agcAdmin?.exportUrl || `${window.location.origin}/wp-json/agc/v1/log/export`;
	const url = new URL(base, window.location.href);
	for (const [k, v] of Object.entries(filters)) {
		if (v) {
			url.searchParams.set(k, v);
		}
	}
	const nonce = restNonce();
	if (nonce) {
		url.searchParams.set('_wpnonce', nonce);
	}
	return url.toString();
}

/** Admin screen URLs passed from PHP (fall back to relative links). */
export const pageUrl = (key: 'wizard' | 'style' | 'log'): string => window.agcAdmin?.pageUrls?.[key] || `admin.php?page=${key === 'wizard' ? 'agc-wizard' : key === 'style' ? 'agc-style' : 'agc-log'}`;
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
