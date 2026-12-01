import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { createElement } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AdminApp } from '../../../assets/src/admin/App';
import { resetFrontendCss } from '../../../assets/src/admin/api';
import { DEFAULT_STYLE } from '../../../assets/src/admin/Styler/style';

const fetchMock = apiFetch as unknown as ReturnType<typeof vi.fn>;

const FRONTEND_CSS = '.agc-banner{position:fixed}';
const PRESETS = {
	'minimal-dark': { label: 'Minimal dark', style: { ...DEFAULT_STYLE, colors: { ...DEFAULT_STYLE.colors, bg: '#111111', text: '#f5f5f5', primary_bg: '#ff8800', primary_text: '#000000' } } },
	'rounded-card': { label: 'Rounded card', style: { ...DEFAULT_STYLE, layout: 'box-br', radius_banner: 24 } },
};

let MATCH: unknown = { source: 'none', style: {}, matched: 0 };

function program(me: Record<string, unknown> = {}): void {
	fetchMock.mockReset();
	fetchMock.mockImplementation(async (req: { path: string; method?: string; data?: unknown }) => {
		const { path, method = 'GET' } = req;
		if (path === '/agc/v1/me') return { agency: false, agency_mode: false, can_claim: false, conflicts: [], ...me };
		if (path === '/agc/v1/style' && method === 'GET') return { ...DEFAULT_STYLE };
		if (path === '/agc/v1/style' && method === 'POST') return { ...DEFAULT_STYLE, ...(req.data as object) };
		if (path === '/agc/v1/style/presets') return PRESETS;
		if (path === '/agc/v1/settings') return { consent_months: 12, floating_button: true, texts: { title: 'Cookies, please', message: 'Hello.' } };
		if (path === '/agc/v1/style/match-site') return MATCH;
		if (path === '/agc/v1/style/export') return { json: '{"agc_style_version":1}' };
		if (path === '/agc/v1/style/import') return { ...DEFAULT_STYLE, layout: 'popup' };
		throw new Error('unexpected ' + method + ' ' + path);
	});
}

async function renderStyle(me: Record<string, unknown> = {}) {
	program(me);
	const utils = render(createElement(AdminApp, { page: 'style' }));
	await screen.findByLabelText('Primary button background');
	return utils;
}

const shadow = (): ShadowRoot => (screen.getByTestId('agc-preview') as HTMLElement).shadowRoot as ShadowRoot;
const previewCss = (): string => Array.from(shadow().querySelectorAll('style')).map((s) => s.textContent).join('\n');

beforeEach(() => {
	resetFrontendCss();
	(window as unknown as { agcAdmin: unknown }).agcAdmin = { page: 'style', frontendCssUrl: 'http://example.test/frontend.css', logoUrl: '' };
	vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, text: async () => FRONTEND_CSS })));
	document.body.innerHTML = '';
});

afterEach(() => {
	cleanup();
	vi.unstubAllGlobals();
});

describe('style panel', () => {
	it('changing primary colour updates preview variable', async () => {
		await renderStyle();
		await waitFor(() => expect(previewCss()).toContain('--agc-primary-bg:#1d4ed8'));
		fireEvent.change(screen.getByLabelText('Primary button background'), { target: { value: '#ff0000' } });
		await waitFor(() => expect(previewCss()).toContain('--agc-primary-bg:#ff0000'));
		expect(previewCss()).toContain(FRONTEND_CSS);
	});

	it('contrast warning appears for #ccc on #fff', async () => {
		await renderStyle();
		expect(screen.queryByText(/Low contrast/)).toBeNull();
		fireEvent.change(screen.getByLabelText('Text'), { target: { value: '#cccccc' } });
		const warning = await screen.findByText(/Low contrast/);
		expect(warning.textContent).toMatch(/1\.6/);
		expect(warning.textContent).toMatch(/4\.5/);
	});

	it('custom css field hidden for non-agency', async () => {
		await renderStyle({ agency: false, agency_mode: true });
		expect(screen.queryByLabelText('Custom CSS')).toBeNull();
	});

	it('custom css field shown for agency users, and when agency mode is off', async () => {
		await renderStyle({ agency: true, agency_mode: true });
		expect(screen.getByLabelText('Custom CSS')).toBeTruthy();
		cleanup();
		await renderStyle({ agency: false, agency_mode: false });
		expect(screen.getByLabelText('Custom CSS')).toBeTruthy();
	});

	it('preset click applies preset values', async () => {
		await renderStyle();
		fireEvent.click(await screen.findByRole('button', { name: 'Minimal dark' }));
		expect((screen.getByLabelText('Primary button background') as HTMLInputElement).value).toBe('#ff8800');
		await waitFor(() => expect(previewCss()).toContain('--agc-primary-bg:#ff8800'));
	});

	it('save posts to /agc/v1/style', async () => {
		await renderStyle();
		fireEvent.change(screen.getByLabelText('Primary button background'), { target: { value: '#aa0000' } });
		fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));
		await waitFor(() => {
			const call = fetchMock.mock.calls.find(([r]) => r.path === '/agc/v1/style' && r.method === 'POST');
			expect(call).toBeTruthy();
			expect(call![0].data.colors.primary_bg).toBe('#aa0000');
		});
		await screen.findByText('Style saved.');
	});

	it('does not send custom_css when the field is hidden', async () => {
		await renderStyle({ agency: false, agency_mode: true });
		fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));
		await waitFor(() => expect(fetchMock.mock.calls.some(([r]) => r.method === 'POST')).toBe(true));
		const call = fetchMock.mock.calls.find(([r]) => r.method === 'POST')!;
		expect('custom_css' in call[0].data).toBe(false);
	});
});

describe('preview', () => {
	it('renders the real banner inside a shadow root, leaving the page untouched', async () => {
		await renderStyle();
		await waitFor(() => expect(shadow().querySelector('.agc-banner')).toBeTruthy());
		expect(shadow().querySelector('.agc-banner')!.textContent).toContain('Cookies, please');
		expect(document.querySelector('.agc-banner')).toBeNull();
		expect(document.cookie).not.toContain('agc_consent');
	});

	it('switches between banner, preferences, embed placeholder and floating button', async () => {
		await renderStyle();
		fireEvent.click(screen.getByRole('tab', { name: 'Preferences' }));
		await waitFor(() => expect(shadow().querySelector('.agc-modal')).toBeTruthy());
		fireEvent.click(screen.getByRole('tab', { name: 'Embed placeholder' }));
		await waitFor(() => expect(shadow().querySelector('.agc-placeholder')).toBeTruthy());
		fireEvent.click(screen.getByRole('tab', { name: 'Floating button' }));
		await waitFor(() => expect(shadow().querySelector('.agc-floating')).toBeTruthy());
		expect(document.querySelector('.agc-floating, .agc-modal, .agc-placeholder')).toBeNull();
	});

	it('never logs, beacons or sets a cookie when a choice is clicked', async () => {
		const beacon = vi.fn(() => true);
		Object.defineProperty(navigator, 'sendBeacon', { value: beacon, configurable: true });
		await renderStyle();
		await waitFor(() => expect(shadow().querySelector('.agc-banner')).toBeTruthy());
		const fetchSpy = globalThis.fetch as unknown as ReturnType<typeof vi.fn>;
		fetchSpy.mockClear();
		fireEvent.click(within(shadow() as unknown as HTMLElement).getByRole('button', { name: 'Accept all' }));
		fireEvent.click(within(shadow() as unknown as HTMLElement).getByRole('button', { name: 'Reject all' }));
		expect(fetchSpy).not.toHaveBeenCalled();
		expect(beacon).not.toHaveBeenCalled();
		expect(fetchMock.mock.calls.every(([r]) => !String(r.path).includes('consent'))).toBe(true);
		expect(document.cookie).not.toContain('agc_consent');
		// The only front-end request of the whole session was the stylesheet.
		expect(fetchSpy.mock.calls.length).toBe(0);
	});

	it('does not steal focus from an admin control when a popup preview re-renders', async () => {
		program();
		fetchMock.mockImplementation(async (req: { path: string; method?: string }) => {
			if (req.path === '/agc/v1/style' && (req.method || 'GET') === 'GET') return { ...DEFAULT_STYLE, layout: 'popup' };
			if (req.path === '/agc/v1/me') return { agency: false, agency_mode: false, can_claim: false, conflicts: [] };
			if (req.path === '/agc/v1/style/presets') return {};
			return { texts: {} };
		});
		render(createElement(AdminApp, { page: 'style' }));
		await screen.findByLabelText('Primary button background');
		await waitFor(() => expect(shadow().querySelector('.agc-layout-popup')).toBeTruthy());
		const input = screen.getByLabelText('Primary button background') as HTMLInputElement;
		input.focus();
		expect(document.activeElement).toBe(input);
		fireEvent.change(input, { target: { value: '#aa0000' } });
		await waitFor(() => expect(previewCss()).toContain('--agc-primary-bg:#aa0000'));
		expect(document.activeElement).toBe(input);
		// Focusing another admin control must not be pulled back into the popup either.
		const other = screen.getByLabelText('Text') as HTMLInputElement;
		other.focus();
		expect(document.activeElement).toBe(other);
	});

	it('toggles a mobile width', async () => {
		await renderStyle();
		fireEvent.click(screen.getByRole('button', { name: 'Mobile (approximate)' }));
		expect((screen.getByTestId('agc-preview-frame') as HTMLElement).dataset.width).toBe('mobile');
	});
});

describe('import and export', () => {
	it('imports pasted JSON and applies the returned style', async () => {
		await renderStyle();
		fireEvent.change(screen.getByLabelText('Paste style JSON'), { target: { value: '{"agc_style_version":1,"style":{}}' } });
		await act(async () => {
			fireEvent.click(screen.getByRole('button', { name: 'Import' }));
		});
		await waitFor(() => expect((screen.getByRole('radio', { name: 'Popup' }) as HTMLInputElement).checked).toBe(true));
	});
});

describe('loading failures', () => {
	it('shows an alert with retry when the saved style cannot load, and recovers', async () => {
		program();
		let fail = true;
		const ok = fetchMock.getMockImplementation()!;
		fetchMock.mockImplementation(async (req: { path: string; method?: string }) => {
			if (fail && req.path === '/agc/v1/style' && (req.method || 'GET') === 'GET') throw new Error('boom');
			return (ok as (r: unknown) => unknown)(req);
		});
		render(createElement(AdminApp, { page: 'style' }));
		const alert = await screen.findByRole('alert');
		expect(alert.textContent).toContain('Could not load your saved style');
		expect((screen.getByRole('button', { name: 'Save changes' }) as HTMLButtonElement).disabled).toBe(true);
		fail = false;
		fireEvent.click(screen.getByRole('button', { name: 'Try again' }));
		await waitFor(() => expect((screen.getByRole('button', { name: 'Save changes' }) as HTMLButtonElement).disabled).toBe(false));
		expect(screen.queryByRole('alert')).toBeNull();
	});

	it('tells the user when the preview stylesheet cannot be fetched', async () => {
		vi.stubGlobal('fetch', vi.fn(async () => ({ ok: false, text: async () => '' })));
		await renderStyle();
		const alert = await screen.findByRole('alert');
		expect(alert.textContent).toContain('preview styles could not be loaded');
	});
});

describe('number fields', () => {
	it('keeps what is typed and clamps on blur', async () => {
		await renderStyle();
		const box = screen.getByLabelText('Font size (number)') as HTMLInputElement;
		fireEvent.change(box, { target: { value: '99' } });
		expect(box.value).toBe('99');
		fireEvent.blur(box);
		expect(box.value).toBe('20');
		expect(previewCss()).toContain('--agc-font-size:20px');
	});
});

describe('match my site', () => {
	it('merges the partial style into the editor without saving and reports the count', async () => {
		await renderStyle();
		MATCH = { source: 'divi5', style: { colors: { primary_bg: '#ff6600', primary_text: '#000000' }, font_family: "'Open Sans', sans-serif" }, matched: 2 };
		fireEvent.click(screen.getByRole('button', { name: 'Match my site' }));
		await waitFor(() => expect((screen.getByLabelText('Primary button background') as HTMLInputElement).value).toBe('#ff6600'));
		expect((screen.getByLabelText('Text') as HTMLInputElement).value).toBe(DEFAULT_STYLE.colors.text);
		expect((screen.getByLabelText('Font') as HTMLSelectElement).value).toBe("'Open Sans', sans-serif");
		expect((await screen.findByText('Matched 2 colours from Divi 5')).closest('[role="status"]')).toBeTruthy();
		expect(fetchMock.mock.calls.some(([r]) => r.path === '/agc/v1/style' && r.method === 'POST')).toBe(false);
	});

	it('uses a source name for theme.json', async () => {
		await renderStyle();
		MATCH = { source: 'theme.json', style: { colors: { bg: '#fafafa' } }, matched: 1 };
		fireEvent.click(screen.getByRole('button', { name: 'Match my site' }));
		expect(await screen.findByText('Matched 1 colours from theme.json')).toBeTruthy();
	});

	it('says so when nothing is found and leaves the style alone', async () => {
		await renderStyle();
		MATCH = { source: 'none', style: {}, matched: 0 };
		fireEvent.click(screen.getByRole('button', { name: 'Match my site' }));
		expect(await screen.findByText("Couldn't find your site's colours \u2014 pick them manually")).toBeTruthy();
		expect((screen.getByLabelText('Primary button background') as HTMLInputElement).value).toBe(DEFAULT_STYLE.colors.primary_bg);
	});

	it('shows an error when the request fails', async () => {
		await renderStyle();
		MATCH = null;
		fetchMock.mockImplementationOnce(async () => { throw new Error('boom'); });
		fireEvent.click(screen.getByRole('button', { name: 'Match my site' }));
		expect(await screen.findByText(/Couldn't find your site's colours/)).toBeTruthy();
	});

	describe('behaviour', () => {
		const settingsPosts = () => fetchMock.mock.calls.filter(([r]) => r.path === '/agc/v1/settings' && r.method === 'POST');

		it('shows how long consent lasts and whether the floating button appears', async () => {
			await renderStyle();
			const months = (await screen.findByLabelText('Consent lasts for')) as HTMLInputElement;
			expect(months.value).toBe('12');
			expect(months.min).toBe('1');
			expect(months.max).toBe('12');
			expect((screen.getByLabelText(/Show the floating cookie settings button/) as HTMLInputElement).checked).toBe(true);
		});

		it('saves changed values to /agc/v1/settings', async () => {
			await renderStyle();
			fireEvent.change(await screen.findByLabelText('Consent lasts for'), { target: { value: '6' } });
			fireEvent.click(screen.getByLabelText(/Show the floating cookie settings button/));
			fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));
			await waitFor(() => expect(settingsPosts()).toHaveLength(1));
			expect(settingsPosts()[0][0].data).toEqual({ consent_months: 6, floating_button: false });
			await screen.findByText('Style saved.');
		});

		it('does not post settings when nothing in it changed', async () => {
			await renderStyle();
			await screen.findByLabelText('Consent lasts for');
			fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));
			await screen.findByText('Style saved.');
			expect(settingsPosts()).toHaveLength(0);
		});
	});
});
