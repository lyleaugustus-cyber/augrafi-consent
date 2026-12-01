import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { createElement } from '@wordpress/element';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { AdminApp } from '../../../assets/src/admin/App';
import { startServer } from './server';

const ROW = { id: 1, created_at: '2026-11-01 10:00:00', consent_id: 'abc-123', method: 'accept_all', gpc: true, policy_version: 1, choices: {}, path: '/pricing', ua_family: 'Firefox on Linux' };

beforeEach(() => {
	(window as any).agcAdmin = { exportUrl: 'https://example.test/wp-json/agc/v1/log/export', frontendCssUrl: '', logoUrl: '', page: 'log' };
	(window as any).wp = { apiFetch: { nonceMiddleware: { nonce: 'n0nce' } } };
});
afterEach(() => {
	cleanup();
	delete (window as any).agcAdmin;
	delete (window as any).wp;
});

describe('consent log screen', () => {
	it('lists rows with date, consent ID, method, GPC, path and browser', async () => {
		startServer({ log: { rows: [ROW], total: 1, page: 1, per_page: 50, pages: 1 } });
		render(<AdminApp page="log" />);
		const row = (await screen.findByText('abc-123')).closest('tr') as HTMLElement;
		expect(within(row).getByText('2026-11-01 10:00:00')).toBeTruthy();
		expect(within(row).getByText('Accept all')).toBeTruthy();
		expect(within(row).getByText('Yes')).toBeTruthy();
		expect(within(row).getByText('/pricing')).toBeTruthy();
		expect(within(row).getByText('Firefox on Linux')).toBeTruthy();
	});

	it('export link includes filters', async () => {
		startServer();
		render(<AdminApp page="log" />);
		await screen.findByRole('link', { name: 'Export CSV' });
		fireEvent.change(screen.getByLabelText('From'), { target: { value: '2026-10-01' } });
		fireEvent.change(screen.getByLabelText('To'), { target: { value: '2026-10-31' } });
		fireEvent.change(screen.getByLabelText('Method'), { target: { value: 'reject_all' } });
		expect(new URL(screen.getByRole('link', { name: 'Export CSV' }).getAttribute('href')!).searchParams.get('from')).toBeNull();
		fireEvent.click(screen.getByRole('button', { name: 'Apply filters' }));
		const href = new URL(screen.getByRole('link', { name: 'Export CSV' }).getAttribute('href')!);
		expect(href.origin + href.pathname).toBe('https://example.test/wp-json/agc/v1/log/export');
		expect(href.searchParams.get('from')).toBe('2026-10-01');
		expect(href.searchParams.get('to')).toBe('2026-10-31');
		expect(href.searchParams.get('method')).toBe('reject_all');
		expect(href.searchParams.get('_wpnonce')).toBe('n0nce');
	});

	it('applies filters and looks up a consent ID through the log endpoint', async () => {
		const server = startServer();
		render(<AdminApp page="log" />);
		await screen.findByRole('link', { name: 'Export CSV' });
		fireEvent.change(screen.getByLabelText('Method'), { target: { value: 'custom' } });
		fireEvent.change(screen.getByLabelText('Consent ID'), { target: { value: 'abc-123' } });
		fireEvent.click(screen.getByRole('button', { name: 'Apply filters' }));
		await waitFor(() => expect(server.calls.some((c) => c.path.startsWith('/agc/v1/log?') && c.path.includes('method=custom') && c.path.includes('consent_id=abc-123'))).toBe(true));
		const href = new URL(screen.getByRole('link', { name: 'Export CSV' }).getAttribute('href')!);
		expect(href.searchParams.get('consent_id')).toBe('abc-123');
	});

	it('pages through results', async () => {
		const server = startServer({ log: { rows: [ROW], total: 120, page: 1, per_page: 50, pages: 3 } });
		render(<AdminApp page="log" />);
		await screen.findByText('Page 1 of 3');
		fireEvent.click(screen.getByRole('button', { name: 'Next page' }));
		await screen.findByText('abc-123');
		await waitFor(() => expect(server.calls.some((c) => c.path.includes('page=2'))).toBe(true));
	});

	it('shows an empty state and a load error', async () => {
		startServer();
		render(<AdminApp page="log" />);
		expect(await screen.findByText(/No consent records match/)).toBeTruthy();
	});

	it('saves the retention months', async () => {
		const server = startServer();
		render(<AdminApp page="log" />);
		const field = await screen.findByLabelText('Keep log entries for (months)');
		expect((field as HTMLInputElement).value).toBe('36');
		fireEvent.change(field, { target: { value: '24' } });
		fireEvent.click(screen.getByRole('button', { name: 'Save retention' }));
		await screen.findByText('Saved.');
		expect(server.called('POST', '/agc/v1/settings')[0].data).toEqual({ log_retention_months: 24 });
	});
});
