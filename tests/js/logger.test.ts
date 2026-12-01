import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { logConsent } from '../../assets/src/frontend/logger';
import type { ConsentState } from '../../assets/src/frontend/store';
import { makeCfg } from './helpers';

const state: ConsentState = {
	id: '3f2b8c1e-5d4a-4e6f-9a7b-1c2d3e4f5a6b',
	v: 1,
	t: 1700000000,
	s: { 'cookie-law': true, ga4: true, youtube: false },
	m: 'custom',
	gpc: true,
	am: [],
};

const nav = navigator as any;
let original: unknown;

beforeEach(() => {
	original = nav.sendBeacon;
});
afterEach(() => {
	nav.sendBeacon = original;
	vi.unstubAllGlobals();
});

describe('logConsent', () => {
	it('uses sendBeacon', async () => {
		const beacon = vi.fn(() => true);
		nav.sendBeacon = beacon;
		const fetchMock = vi.fn();
		vi.stubGlobal('fetch', fetchMock);
		logConsent(state, makeCfg());
		expect(beacon).toHaveBeenCalledTimes(1);
		const [url, blob] = beacon.mock.calls[0] as unknown as [string, Blob];
		expect(url).toBe('http://example.test/wp-json/agc/v1/consent');
		expect(blob.type.toLowerCase()).toBe('text/plain;charset=utf-8');
		const body = JSON.parse(await blob.text());
		expect(body).toEqual({
			id: state.id,
			v: 1,
			s: { 'cookie-law': 1, ga4: 1, youtube: 0 },
			m: 'custom',
			gpc: true,
			path: location.pathname,
		});
		expect(fetchMock).not.toHaveBeenCalled();
	});

	it('falls back to fetch when sendBeacon is missing or returns false', () => {
		const fetchMock = vi.fn(() => Promise.resolve(new Response()));
		vi.stubGlobal('fetch', fetchMock);
		nav.sendBeacon = undefined;
		logConsent(state, makeCfg());
		nav.sendBeacon = vi.fn(() => false);
		logConsent(state, makeCfg());
		expect(fetchMock).toHaveBeenCalledTimes(2);
		const [url, init] = fetchMock.mock.calls[0] as unknown as [string, RequestInit];
		expect(url).toBe('http://example.test/wp-json/agc/v1/consent');
		expect(init.method).toBe('POST');
		expect(init.keepalive).toBe(true);
		expect(init.credentials).toBe('omit');
		expect(init.headers).toEqual({ 'Content-Type': 'text/plain;charset=UTF-8' });
		expect(JSON.parse(init.body as string).id).toBe(state.id);
	});

	it('never throws when both fail', async () => {
		nav.sendBeacon = vi.fn(() => {
			throw new Error('beacon');
		});
		vi.stubGlobal('fetch', vi.fn(() => Promise.reject(new Error('net'))));
		expect(() => logConsent(state, makeCfg())).not.toThrow();
		vi.stubGlobal('fetch', vi.fn(() => {
			throw new Error('sync');
		}));
		expect(() => logConsent(state, makeCfg())).not.toThrow();
		await new Promise((r) => setTimeout(r, 0));
	});
});
