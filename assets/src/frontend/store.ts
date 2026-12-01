import type { AgcConfig, Category } from './config';

export type Method = 'accept_all' | 'reject_all' | 'custom' | 'embed_placeholder';

export interface ConsentState {
	id: string;
	v: number;
	t: number;
	s: Record<string, boolean>;
	m: Method;
	gpc: boolean;
	am: string[];
}

const COOKIE = 'agc_consent';
const METHODS: Method[] = ['accept_all', 'reject_all', 'custom', 'embed_placeholder'];
const CATEGORIES: Category[] = ['necessary', 'preferences', 'analytics', 'marketing'];

export function gpcActive(): boolean {
	return (navigator as Navigator & { globalPrivacyControl?: boolean }).globalPrivacyControl === true;
}

function uuidV4(): string {
	const c = typeof crypto !== 'undefined' ? crypto : undefined;
	if (c && typeof c.randomUUID === 'function') {
		return c.randomUUID();
	}
	const b = new Uint8Array(16);
	if (c && typeof c.getRandomValues === 'function') {
		c.getRandomValues(b);
	} else {
		for (let i = 0; i < 16; i++) {
			b[i] = Math.floor(Math.random() * 256);
		}
	}
	b[6] = (b[6] & 0x0f) | 0x40;
	b[8] = (b[8] & 0x3f) | 0x80;
	const h = Array.from(b, (x) => x.toString(16).padStart(2, '0')).join('');
	return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

function readCookieRaw(): string | null {
	const parts = document.cookie ? document.cookie.split('; ') : [];
	for (const p of parts) {
		if (p.indexOf(COOKIE + '=') === 0) {
			return p.slice(COOKIE.length + 1);
		}
	}
	return null;
}

export function readConsent(cfg: AgcConfig): ConsentState | null {
	const raw = readCookieRaw();
	if (!raw) {
		return null;
	}
	let data: any;
	try {
		data = JSON.parse(decodeURIComponent(raw));
	} catch (e) {
		return null;
	}
	if (!data || typeof data !== 'object' || Array.isArray(data)) {
		return null;
	}
	if (!data.s || typeof data.s !== 'object' || Array.isArray(data.s)) {
		return null;
	}
	if (!Number.isInteger(data.v) || !Number.isInteger(data.t) || data.v !== cfg.version) {
		return null;
	}
	const now = Math.floor(Date.now() / 1000);
	if (data.t < now - cfg.months * 30 * 86400 || data.t > now + 86400) {
		return null;
	}

	const s: Record<string, boolean> = {};
	for (const id of Object.keys(data.s)) {
		s[id] = !!data.s[id];
	}
	const am: string[] = Array.isArray(data.am) ? data.am.filter((x: unknown) => typeof x === 'string') : [];
	const state: ConsentState = {
		id: typeof data.id === 'string' ? data.id : '',
		v: data.v,
		t: data.t,
		s,
		m: METHODS.indexOf(data.m) >= 0 ? data.m : 'custom',
		gpc: !!data.gpc,
		am,
	};

	if (gpcActive()) {
		// Marketing that was not switched on by hand does not survive GPC.
		for (const svc of cfg.services) {
			if (svc.category === 'marketing' && state.s[svc.id] && state.am.indexOf(svc.id) < 0) {
				state.s[svc.id] = false;
			}
		}
	}
	return state;
}

export function writeConsent(state: ConsentState, cfg: AgcConfig): void {
	const s: Record<string, number> = {};
	for (const id of Object.keys(state.s)) {
		s[id] = state.s[id] ? 1 : 0;
	}
	const value = encodeURIComponent(
		JSON.stringify({
			id: state.id,
			v: Math.trunc(state.v),
			t: Math.trunc(state.t),
			s,
			m: state.m,
			gpc: state.gpc ? 1 : 0,
			am: state.am,
		})
	);
	let cookie = `${COOKIE}=${value}; path=/; max-age=${cfg.months * 30 * 86400}; SameSite=Lax`;
	if (location.protocol === 'https:') {
		cookie += '; Secure';
	}
	document.cookie = cookie;
}

/**
 * Whether the visitor has made a real choice. "Always allow" on an embed placeholder before
 * the banner is answered stores just that service (other services absent), which leaves the
 * banner showing; every other method writes a decision for every service.
 */
export function hasAnswered(state: ConsentState | null, cfg: AgcConfig): boolean {
	if (!state) {
		return false;
	}
	return state.m !== 'embed_placeholder' || cfg.services.every((svc) => svc.id in state.s);
}

export function applyChoice(
	method: Method,
	cfg: AgcConfig,
	prev: ConsentState | null,
	gpc: boolean,
	choices: Record<string, boolean> = {}
): ConsentState {
	const s: Record<string, boolean> = {};
	const handOn: string[] = [];
	// Before any real choice only the allowed embed is recorded; the rest stays undecided.
	const partial = method === 'embed_placeholder' && !hasAnswered(prev, cfg);

	for (const svc of cfg.services) {
		let on: boolean;
		if (svc.category === 'necessary') {
			on = true;
		} else if (method === 'accept_all') {
			on = !(gpc && svc.category === 'marketing');
		} else if (method === 'reject_all') {
			on = false;
		} else if (Object.prototype.hasOwnProperty.call(choices, svc.id)) {
			on = !!choices[svc.id];
			if (on && svc.category === 'marketing') {
				handOn.push(svc.id);
			}
		} else {
			// custom / embed_placeholder: untouched services keep their previous value.
			on = !!(prev && prev.s[svc.id]);
			if (on && svc.category === 'marketing' && prev && prev.am.indexOf(svc.id) >= 0) {
				handOn.push(svc.id);
			}
		}
		if (partial && (svc.category === 'necessary' || !on)) {
			continue;
		}
		s[svc.id] = on;
	}

	return {
		id: prev && prev.id ? prev.id : uuidV4(),
		v: cfg.version,
		t: Math.floor(Date.now() / 1000),
		s,
		m: method,
		gpc,
		am: handOn,
	};
}

export function hasConsent(state: ConsentState | null, key: string, cfg: AgcConfig): boolean {
	if (key === 'necessary') {
		return true;
	}
	if (CATEGORIES.indexOf(key as Category) >= 0) {
		const list = cfg.services.filter((svc) => svc.category === key);
		return list.length > 0 && list.every((svc) => !!state && !!state.s[svc.id]);
	}
	const svc = cfg.services.find((x) => x.id === key);
	if (!svc) {
		return false;
	}
	if (svc.category === 'necessary') {
		return true;
	}
	return !!state && !!state.s[key];
}
