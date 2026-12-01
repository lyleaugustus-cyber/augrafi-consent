import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { createElement } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AdminApp } from '../../../assets/src/admin/App';
import { DEFAULT_STYLE } from '../../../assets/src/admin/Styler/style';

const fetchMock = apiFetch as unknown as ReturnType<typeof vi.fn>;

const FRONTEND_CSS = '.agc-banner{position:fixed}';
const PRESETS = {
	'minimal-dark': { label: 'Minimal dark', style: { ...DEFAULT_STYLE, colors: { ...DEFAULT_STYLE.colors, bg: '#111111', text: '#f5f5f5', primary_bg: '#ff8800', primary_text: '#000000' } } },
	'rounded-card': { label: 'Rounded card', style: { ...DEFAULT_STYLE, layout: 'box-br', radius_banner: 24 } },
};

function program(me: Record<string, unknown> = {}): void {
	fetchMock.mockReset();
	fetchMock.mockImplementation(async (req: { path: string; method?: string; data?: unknown }) => {
		const { path, method = 'GET' } = req;
		if (path === '/agc/v1/me') return { agency: false, agency_mode: false, can_claim: false, conflicts: [], ...me };
		if (path === '/agc/v1/style' && method === 'GET') return { ...DEFAULT_STYLE };
		if (path === '/agc/v1/style' && method === 'POST') return { ...DEFAULT_STYLE, ...(req.data as object) };
		if (path === '/agc/v1/style/presets') return PRESETS;
		if (path === '/agc/v1/settings') return { texts: { title: 'Cookies, please', message: 'Hello.' } };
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
	(window as unknown as { agcAdmin: unknown }).agcAdmin = { page: 'style', restRoot: '/wp-json/', nonce: 'x', frontendCssUrl: 'http://example.test/frontend.css', logoUrl: '' };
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

	it('never calls the log endpoint while previewing', async () => {
		await renderStyle();
		await waitFor(() => expect(shadow().querySelector('.agc-banner')).toBeTruthy());
		fireEvent.click(within(shadow() as unknown as HTMLElement).getByRole('button', { name: 'Accept all' }));
		expect(fetchMock.mock.calls.every(([r]) => !String(r.path).includes('consent'))).toBe(true);
		expect(document.cookie).not.toContain('agc_consent');
	});

	it('toggles a mobile width', async () => {
		await renderStyle();
		fireEvent.click(screen.getByRole('button', { name: 'Mobile' }));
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
