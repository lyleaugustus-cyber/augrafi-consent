export type Category = 'necessary' | 'preferences' | 'analytics' | 'marketing';

export interface AgcService {
	id: string;
	name: string;
	category: Category;
	description: string;
	policyUrl: string;
	embed: boolean;
	/** Not listed in the preferences dialog; consented to with its category (and Accept all). */
	hidden: boolean;
}

export interface AgcConfig {
	version: number;
	months: number;
	services: AgcService[];
	consentMode: 'basic' | 'advanced';
	restUrl: string;
	texts: Record<string, string>;
	regions: string[];
	floatingButton: boolean;
	doNotSell: boolean;
	buttonOrder: 'reject-accept' | 'accept-reject';
	layout: string;
	creditLink: boolean;
	patterns: Record<string, string[]>;
	buttonPreset: 'solid' | 'outline' | 'pill';
	preferencesAsLink: boolean;
	logoUrl: string;
	logoSize: number;
	floatingIcon: 'cookie' | 'shield' | 'gear';
	floatingPosition: 'bl' | 'br';
}

export interface AgcApi {
	get(): import('./store').ConsentState | null;
	has(key: string): boolean;
	open(): void;
}

declare global {
	interface Window {
		agcConfig?: AgcConfig;
		agcConsent?: AgcApi;
	}
}

/** Fixed interface strings. PHP sends translated versions in `texts`; these are the English fallbacks. */
const FALLBACK: Record<string, string> = {
	cat_necessary: 'Necessary',
	cat_preferences: 'Preferences',
	cat_analytics: 'Analytics',
	cat_marketing: 'Marketing',
	always_on: 'Always on',
	cookie_settings: 'Cookie settings',
	close: 'Close',
	consent_id: 'Your consent ID',
	gpc: "Your browser's Global Privacy Control signal is on, so marketing is off unless you turn it on here.",
	show_services: 'Show services in {name}',
	privacy_policy: 'Privacy policy',
	placeholder_button: 'Load content',
	always_allow: 'Always allow {name}',
	credit: 'Consent by Augrafi',
};

/** Text for `key`, with `{name}` filled in when given. */
export function t(cfg: AgcConfig, key: string, name = ''): string {
	return (cfg.texts[key] || FALLBACK[key] || key).replace('{name}', name);
}

export function getConfig(): AgcConfig {
	if (!window.agcConfig) {
		throw new Error('Augrafi Consent: window.agcConfig is missing; the plugin config was not printed.');
	}
	return window.agcConfig;
}
