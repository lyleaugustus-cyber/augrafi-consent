export type Category = 'necessary' | 'preferences' | 'analytics' | 'marketing';

export interface AgcService {
	id: string;
	name: string;
	category: Category;
	description: string;
	policyUrl: string;
	embed: boolean;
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
}

declare global {
	interface Window {
		agcConfig?: AgcConfig;
	}
}

export function getConfig(): AgcConfig {
	if (!window.agcConfig) {
		throw new Error('Augrafi Consent: window.agcConfig is missing; the plugin config was not printed.');
	}
	return window.agcConfig;
}
