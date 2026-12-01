import apiFetch from '@wordpress/api-fetch';
import { vi } from 'vitest';
import { DEFAULT_STYLE } from '../../../assets/src/admin/Styler/style';

export interface Call {
	path: string;
	method: string;
	data?: any;
}

export const LIBRARY = [
	{ id: 'ga4', name: 'Google Analytics', category: 'analytics', effective_category: 'analytics', hidden: false },
	{ id: 'meta-pixel', name: 'Meta Pixel', category: 'marketing', effective_category: 'marketing', hidden: false },
	{ id: 'youtube', name: 'YouTube', category: 'marketing', effective_category: 'marketing', hidden: false },
	{ id: 'recaptcha', name: 'Google reCAPTCHA', category: 'necessary', effective_category: 'necessary', hidden: false },
];

export interface Server {
	calls: Call[];
	settings: Record<string, any>;
	me: Record<string, any>;
	scan: any;
	log: any;
	counts: Record<string, number>;
	called: (method: string, path: string) => Call[];
}

/** A stateful fake of the plugin's REST API behind the apiFetch mock. */
export function startServer(over: Partial<Server> = {}): Server {
	const fetchMock = apiFetch as unknown as ReturnType<typeof vi.fn>;
	const server: Server = {
		calls: [],
		settings: { enabled: false, wizard_done: false, regions: [], company_name: '', contact_email: '', privacy_page_id: 0, cookie_policy_page_id: 0, services_hidden: [], policy_version: 3, log_retention_months: 36, texts: { title: 'We value your privacy', message: 'We use cookies.', accept: 'Accept all' } },
		me: { agency: false, agency_mode: false, can_claim: false, conflicts: [] },
		scan: { found: { ga4: ['a.js', 'b.js'], recaptcha: ['r.js'] }, errors: [], services: [{ id: 'ga4', name: 'Google Analytics', category: 'analytics' }, { id: 'recaptcha', name: 'Google reCAPTCHA', category: 'necessary' }] },
		log: { rows: [], total: 0, page: 1, per_page: 50, pages: 0 },
		counts: { accept_all: 5, reject_all: 2, custom: 1, gpc: 0, embed_placeholder: 0 },
		called: (method, path) => server.calls.filter((c) => c.method === method && c.path === path),
		...over,
	};
	fetchMock.mockReset();
	fetchMock.mockImplementation(async (req: { path: string; method?: string; data?: any }) => {
		const method = req.method || 'GET';
		const path = req.path;
		server.calls.push({ path, method, data: req.data });
		const route = path.split('?')[0];
		if (route === '/agc/v1/me') return server.me;
		if (route === '/agc/v1/settings' && method === 'GET') return server.settings;
		if (route === '/agc/v1/settings') {
			server.settings = { ...server.settings, ...req.data, ...(req.data.texts ? { texts: { ...server.settings.texts, ...req.data.texts } } : {}) };
			return server.settings;
		}
		if (route === '/agc/v1/services') return LIBRARY;
		if (route === '/agc/v1/scan') {
			if (server.scan instanceof Error) throw server.scan;
			return server.scan;
		}
		if (route === '/agc/v1/style' && method === 'GET') return { ...DEFAULT_STYLE };
		if (route === '/agc/v1/style') return { ...DEFAULT_STYLE, ...req.data };
		if (route === '/agc/v1/style/presets') return { 'minimal-dark': { label: 'Minimal dark', style: { ...DEFAULT_STYLE, colors: { ...DEFAULT_STYLE.colors, bg: '#111111' } } } };
		if (route === '/agc/v1/style/match-site') return { source: 'theme.json', style: { colors: { primary_bg: '#336699' } }, matched: 1 };
		if (route === '/wp/v2/pages') return [{ id: 7, title: { rendered: 'Privacy Policy' } }, { id: 8, title: { rendered: 'About' } }];
		if (route === '/agc/v1/pages/cookie-policy') return { id: 42, edit_url: 'http://example.test/wp-admin/post.php?post=42&action=edit' };
		if (route === '/agc/v1/log') return server.log;
		if (route === '/agc/v1/log/counts') return server.counts;
		if (route === '/agc/v1/policy/bump') {
			server.settings = { ...server.settings, policy_version: server.settings.policy_version + 1 };
			return { policy_version: server.settings.policy_version };
		}
		if (route === '/agc/v1/agency/claim') {
			server.me = { ...server.me, agency: true, can_claim: false };
			return server.me;
		}
		throw new Error('unexpected ' + method + ' ' + path);
	});
	return server;
}
