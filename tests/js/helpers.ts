import type { AgcConfig } from '../../assets/src/frontend/config';

export function makeCfg(over: Partial<AgcConfig> = {}): AgcConfig {
	return {
		version: 1,
		months: 12,
		services: [
			{ id: 'cookie-law', name: 'Site essentials', category: 'necessary', description: 'Needed.', policyUrl: '', embed: false, hidden: false },
			{ id: 'ga4', name: 'Google Analytics 4', category: 'analytics', description: 'Stats.', policyUrl: 'https://policies.google.com/privacy', embed: false, hidden: false },
			{ id: 'hotjar', name: 'Hotjar', category: 'analytics', description: '', policyUrl: '', embed: false, hidden: false },
			{ id: 'youtube', name: 'YouTube', category: 'marketing', description: '', policyUrl: '', embed: true, hidden: false },
			{ id: 'vimeo', name: 'Vimeo', category: 'marketing', description: '', policyUrl: '', embed: true, hidden: false },
		],
		consentMode: 'basic',
		restUrl: 'http://example.test/wp-json/agc/v1/consent',
		texts: {
			title: 'We value your privacy',
			message: 'We use cookies.',
			accept: 'Accept all',
			reject: 'Reject all',
			preferences: 'Preferences',
			save: 'Save choices',
			necessary_description: 'Always on.',
			preferences_description: 'Remember settings.',
			analytics_description: 'Stats.',
			marketing_description: 'Ads.',
			placeholder: 'This content needs your consent to load.',
		},
		regions: [],
		floatingButton: true,
		doNotSell: false,
		buttonOrder: 'reject-accept',
		layout: 'bar-bottom',
		creditLink: false,
		patterns: { youtube: ['youtube.com/embed'], vimeo: ['player.vimeo.com'], ga4: ['googletagmanager.com/gtag'] },
		buttonPreset: 'solid',
		preferencesAsLink: false,
		logoUrl: '',
		logoSize: 32,
		floatingIcon: 'cookie',
		floatingPosition: 'bl',
		...over,
	};
}

export function clearCookie(): void {
	document.cookie = 'agc_consent=; path=/; max-age=0';
}
