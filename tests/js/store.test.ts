import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { AgcConfig, AgcService } from '../../assets/src/frontend/config';
import {
	applyChoice,
	gpcActive,
	hasAnswered,
	hasConsent,
	readConsent,
	writeConsent,
	type ConsentState,
} from '../../assets/src/frontend/store';

const svc = (id: string, category: AgcService['category']): AgcService => ({
	id,
	name: id,
	category,
	description: '',
	policyUrl: '',
	embed: false,
	hidden: false,
});

const cfg: AgcConfig = {
	version: 3,
	months: 12,
	services: [
		svc('session', 'necessary'),
		svc('prefs', 'preferences'),
		svc('ga4', 'analytics'),
		svc('clarity', 'analytics'),
		svc('meta', 'marketing'),
		svc('youtube', 'marketing'),
	],
	consentMode: 'basic',
	restUrl: '/wp-json/agc/v1',
	texts: {},
	regions: [],
	floatingButton: true,
	doNotSell: false,
	buttonOrder: 'reject-accept',
	layout: 'bar',
	creditLink: false,
	patterns: {},
	buttonPreset: 'solid',
	preferencesAsLink: false,
	logoUrl: '',
	logoSize: 32,
	floatingIcon: 'cookie',
	floatingPosition: 'bl',
};

const UUID_V4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

function clearCookie() {
	document.cookie = 'agc_consent=; path=/; max-age=0';
}

function setRaw(obj: unknown) {
	document.cookie = 'agc_consent=' + encodeURIComponent(JSON.stringify(obj)) + '; path=/';
}

function setGpc(on: boolean | undefined) {
	Object.defineProperty(navigator, 'globalPrivacyControl', { value: on, configurable: true });
}

const now = () => Math.floor(Date.now() / 1000);

beforeEach(() => {
	clearCookie();
	setGpc(undefined);
});
afterEach(() => {
	vi.useRealTimers();
});

describe('readConsent', () => {
	it('readConsent returns null when no cookie', () => {
		expect(readConsent(cfg)).toBeNull();
	});

	it('readConsent returns null for garbage', () => {
		document.cookie = 'agc_consent=%7Bnot-json; path=/';
		expect(readConsent(cfg)).toBeNull();
		document.cookie = 'agc_consent=' + encodeURIComponent('[1,2]') + '; path=/';
		expect(readConsent(cfg)).toBeNull();
	});

	it('readConsent returns null when version is stale', () => {
		setRaw({ id: 'x', v: 2, t: now(), s: { ga4: 1 }, m: 'custom', gpc: 0, am: [] });
		expect(readConsent(cfg)).toBeNull();
	});

	it('readConsent returns null when expired', () => {
		setRaw({ id: 'x', v: 3, t: now() - 12 * 30 * 86400 - 10, s: { ga4: 1 }, m: 'custom', gpc: 0, am: [] });
		expect(readConsent(cfg)).toBeNull();
	});

	it('accepts booleans or integers on read', () => {
		setRaw({ id: 'x', v: 3, t: now(), s: { ga4: true, meta: 0 }, m: 'custom', gpc: false, am: [] });
		const st = readConsent(cfg)!;
		expect(st.s.ga4).toBe(true);
		expect(st.s.meta).toBe(false);
		expect(st.gpc).toBe(false);
	});
});

describe('applyChoice', () => {
	it('accept_all turns every non-necessary service on', () => {
		const st = applyChoice('accept_all', cfg, null, false);
		for (const s of cfg.services) {
			expect(st.s[s.id]).toBe(true);
		}
		expect(st.m).toBe('accept_all');
		expect(st.v).toBe(3);
	});

	it('reject_all turns all off (necessary stays on)', () => {
		const st = applyChoice('reject_all', cfg, null, false);
		expect(st.s.session).toBe(true);
		expect(st.s.prefs).toBe(false);
		expect(st.s.ga4).toBe(false);
		expect(st.s.meta).toBe(false);
	});

	it('accept_all with GPC leaves marketing off', () => {
		const st = applyChoice('accept_all', cfg, null, true);
		expect(st.s.ga4).toBe(true);
		expect(st.s.prefs).toBe(true);
		expect(st.s.meta).toBe(false);
		expect(st.s.youtube).toBe(false);
		expect(st.gpc).toBe(true);
	});

	it('custom with GPC allows marketing switched on by hand and records it in am', () => {
		const st = applyChoice('custom', cfg, null, true, { ga4: true, meta: true });
		expect(st.s.meta).toBe(true);
		expect(st.s.youtube).toBe(false);
		expect(st.s.ga4).toBe(true);
		expect(st.am).toEqual(['meta']);
	});

	it('new state gets a uuid v4 id', () => {
		expect(applyChoice('reject_all', cfg, null, false).id).toMatch(UUID_V4);
	});

	it('uses the getRandomValues fallback when randomUUID is missing', () => {
		const orig = crypto.randomUUID;
		// @ts-expect-error simulate old browser
		crypto.randomUUID = undefined;
		try {
			expect(applyChoice('reject_all', cfg, null, false).id).toMatch(UUID_V4);
		} finally {
			crypto.randomUUID = orig;
		}
	});

	it('existing id is kept across choices', () => {
		const first = applyChoice('accept_all', cfg, null, false);
		const second = applyChoice('reject_all', cfg, first, false);
		expect(second.id).toBe(first.id);
	});

	it('embed_placeholder before any choice stores only that service, others absent', () => {
		const st = applyChoice('embed_placeholder', cfg, null, false, { youtube: true });
		expect(st.s).toEqual({ youtube: true });
		expect(st.m).toBe('embed_placeholder');
		expect(hasAnswered(st, cfg)).toBe(false);
		expect(hasConsent(st, 'youtube', cfg)).toBe(true);
		expect(hasConsent(st, 'meta', cfg)).toBe(false);
		expect(hasAnswered(applyChoice('accept_all', cfg, st, false), cfg)).toBe(true);
	});

	it('further embed allowances accumulate while the banner is still unanswered', () => {
		const first = applyChoice('embed_placeholder', cfg, null, false, { youtube: true });
		const second = applyChoice('embed_placeholder', cfg, first, false, { meta: true });
		expect(second.s).toEqual({ youtube: true, meta: true });
		expect(second.id).toBe(first.id);
		expect(hasAnswered(second, cfg)).toBe(false);
	});

	it('embed_placeholder after a full choice keeps that choice answered', () => {
		const prev = applyChoice('reject_all', cfg, null, false);
		const st = applyChoice('embed_placeholder', cfg, prev, false, { youtube: true });
		expect(Object.keys(st.s).sort()).toEqual(cfg.services.map((x) => x.id).sort());
		expect(hasAnswered(st, cfg)).toBe(true);
	});

	it('a partial embed cookie survives a round trip and is still unanswered', () => {
		const st = applyChoice('embed_placeholder', cfg, null, false, { youtube: true });
		writeConsent(st, cfg);
		const back = readConsent(cfg)!;
		expect(back.s).toEqual({ youtube: true });
		expect(hasAnswered(back, cfg)).toBe(false);
		expect(hasAnswered(null, cfg)).toBe(false);
	});

	it('embed_placeholder changes only the given service and keeps the rest', () => {
		const prev = applyChoice('custom', cfg, null, false, { ga4: true });
		const st = applyChoice('embed_placeholder', cfg, prev, false, { youtube: true });
		expect(st.s.youtube).toBe(true);
		expect(st.s.ga4).toBe(true);
		expect(st.s.meta).toBe(false);
		expect(st.m).toBe('embed_placeholder');
		expect(st.am).toContain('youtube');
	});
});

describe('hidden services', () => {
	const hcfg: AgcConfig = {
		...cfg,
		services: [
			svc('session', 'necessary'),
			{ ...svc('gtm', 'analytics'), hidden: false },
			{ ...svc('ga4', 'analytics'), hidden: true },
			{ ...svc('meta', 'marketing'), hidden: true },
		],
	};

	it('accept_all turns hidden services on, GPC keeps hidden marketing off', () => {
		const st = applyChoice('accept_all', hcfg, null, false);
		expect(st.s).toEqual({ session: true, gtm: true, ga4: true, meta: true });
		expect(hasConsent(st, 'ga4', hcfg)).toBe(true);
		expect(hasConsent(st, 'analytics', hcfg)).toBe(true);
		const gpc = applyChoice('accept_all', hcfg, null, true);
		expect(gpc.s.meta).toBe(false);
		expect(gpc.s.ga4).toBe(true);
	});

	it('reject_all turns hidden services off', () => {
		const st = applyChoice('reject_all', hcfg, applyChoice('accept_all', hcfg, null, false), false);
		expect(st.s).toEqual({ session: true, gtm: false, ga4: false, meta: false });
	});

	it('a category is granted only when every service in it, hidden included, is on', () => {
		const st = applyChoice('custom', hcfg, null, false, { gtm: true });
		expect(hasConsent(st, 'analytics', hcfg)).toBe(false);
		expect(hasConsent(applyChoice('custom', hcfg, null, false, { gtm: true, ga4: true }), 'analytics', hcfg)).toBe(true);
	});
});

describe('GPC on read', () => {
	it('GPC downgrades earlier accept_all marketing on read', () => {
		const st = applyChoice('accept_all', cfg, null, false);
		writeConsent(st, cfg);
		expect(readConsent(cfg)!.s.meta).toBe(true);
		setGpc(true);
		expect(gpcActive()).toBe(true);
		const down = readConsent(cfg)!;
		expect(down.s.meta).toBe(false);
		expect(down.s.youtube).toBe(false);
		expect(down.s.ga4).toBe(true);
	});

	it('GPC keeps marketing that was switched on by hand', () => {
		writeConsent(applyChoice('custom', cfg, null, false, { meta: true }), cfg);
		setGpc(true);
		const st = readConsent(cfg)!;
		expect(st.s.meta).toBe(true);
		expect(st.s.youtube).toBe(false);
	});
});

describe('hasConsent', () => {
	it('hasConsent category requires all services', () => {
		const st = applyChoice('custom', cfg, null, false, { ga4: true });
		expect(hasConsent(st, 'analytics', cfg)).toBe(false);
		const st2 = applyChoice('custom', cfg, null, false, { ga4: true, clarity: true });
		expect(hasConsent(st2, 'analytics', cfg)).toBe(true);
		expect(hasConsent(st2, 'ga4', cfg)).toBe(true);
		expect(hasConsent(st2, 'meta', cfg)).toBe(false);
	});

	it('necessary is always on, null state and unknown keys are off', () => {
		expect(hasConsent(null, 'necessary', cfg)).toBe(true);
		expect(hasConsent(null, 'session', cfg)).toBe(true);
		expect(hasConsent(null, 'analytics', cfg)).toBe(false);
		expect(hasConsent(null, 'nope', cfg)).toBe(false);
	});
});

describe('writeConsent', () => {
	it('writeConsent then readConsent round-trips', () => {
		const st = applyChoice('custom', cfg, null, false, { ga4: true });
		writeConsent(st, cfg);
		const back = readConsent(cfg)!;
		expect(back).toEqual(st);
	});

	it('cookie string contains SameSite=Lax and serialises integers', () => {
		const spy = vi.spyOn(document, 'cookie', 'set');
		const st = applyChoice('accept_all', cfg, null, true);
		writeConsent(st, cfg);
		const written = spy.mock.calls[0][0] as string;
		spy.mockRestore();
		expect(written).toContain('SameSite=Lax');
		expect(written).toContain('path=/');
		expect(written).toContain('max-age=' + 12 * 30 * 86400);
		const raw = JSON.parse(decodeURIComponent(written.split(';')[0].replace('agc_consent=', '')));
		expect(Number.isInteger(raw.t)).toBe(true);
		expect(Number.isInteger(raw.v)).toBe(true);
		expect(raw.gpc).toBe(1);
		expect(raw.s.ga4).toBe(1);
		expect(raw.s.meta).toBe(0);
	});
});

describe('gpcActive', () => {
	it('reflects navigator.globalPrivacyControl', () => {
		expect(gpcActive()).toBe(false);
		setGpc(true);
		expect(gpcActive()).toBe(true);
	});
});

export type { ConsentState };
