import type { AgcConfig } from '../../frontend/config';
import type { Style } from '../Styler/style';

/** Sample services so the preferences dialog shows every category. */
const SERVICES: AgcConfig['services'] = [
	{ id: 'cookie-law', name: 'Site essentials', category: 'necessary', description: 'Needed for the site to work.', policyUrl: '', embed: false, hidden: false },
	{ id: 'ga4', name: 'Google Analytics 4', category: 'analytics', description: 'Anonymous visit statistics.', policyUrl: '', embed: false, hidden: false },
	{ id: 'youtube', name: 'YouTube', category: 'marketing', description: 'Embedded videos.', policyUrl: '', embed: true, hidden: false },
];

export const SAMPLE_TEXTS: Record<string, string> = {
	title: 'We value your privacy',
	message: 'We use cookies to make this site work and, with your permission, to understand how it is used.',
	accept: 'Accept all',
	reject: 'Reject all',
	preferences: 'Preferences',
	save: 'Save choices',
	necessary_description: 'Always on. Needed for the site to work.',
	preferences_description: 'Remember your settings.',
	analytics_description: 'Help us improve the site.',
	marketing_description: 'Show relevant content and ads.',
	placeholder: 'This content needs your consent to load.',
};

/** The config the front-end modules read, built from the style being edited. */
export function previewConfig(style: Style, texts: Record<string, string>, logoUrl: string): AgcConfig {
	return {
		version: 1,
		months: 12,
		services: SERVICES,
		consentMode: 'basic',
		restUrl: '',
		texts: { ...SAMPLE_TEXTS, ...texts },
		regions: [],
		floatingButton: true,
		doNotSell: false,
		buttonOrder: style.button_order,
		layout: style.layout,
		creditLink: false,
		patterns: {},
		buttonPreset: style.button_preset,
		preferencesAsLink: style.preferences_as_link,
		logoUrl,
		logoSize: style.logo_size,
		floatingIcon: style.floating_icon,
		floatingPosition: style.floating_position,
	};
}
