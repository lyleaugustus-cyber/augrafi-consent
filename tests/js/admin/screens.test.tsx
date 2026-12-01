import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { createElement } from '@wordpress/element';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AdminApp } from '../../../assets/src/admin/App';
import { startServer } from './server';

beforeEach(() => {
	(window as any).agcAdmin = { pageUrls: { wizard: 'http://x/wizard', style: 'http://x/style', log: 'http://x/log' }, frontendCssUrl: '', logoUrl: '', page: '' };
});
afterEach(() => {
	cleanup();
	vi.restoreAllMocks();
	delete (window as any).agcAdmin;
});

describe('dashboard', () => {
	it('shows Start setup until the wizard is done, with the banner status', async () => {
		startServer();
		render(<AdminApp page="dashboard" />);
		expect((await screen.findByRole('link', { name: 'Start setup' })).getAttribute('href')).toBe('http://x/wizard');
		expect(screen.getByText(/The banner is off/)).toBeTruthy();
	});

	it('toggles the banner on and off', async () => {
		const server = startServer({ settings: { enabled: true, wizard_done: true, policy_version: 3 } as any });
		render(<AdminApp page="dashboard" />);
		expect(screen.queryByRole('link', { name: 'Start setup' })).toBeNull();
		const toggle = (await screen.findByLabelText('Show the cookie banner')) as HTMLInputElement;
		expect(toggle.checked).toBe(true);
		fireEvent.click(toggle);
		await waitFor(() => expect(server.called('POST', '/agc/v1/settings')[0]?.data).toEqual({ enabled: false }));
	});

	it('warns about conflicting consent plugins', async () => {
		startServer({ me: { agency: false, agency_mode: false, can_claim: false, conflicts: ['Cookiebot'] } });
		render(<AdminApp page="dashboard" />);
		expect(await screen.findByText(/Deactivate Cookiebot to avoid double banners/)).toBeTruthy();
	});

	it('asks again only after confirming', async () => {
		const server = startServer();
		const confirm = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValueOnce(true);
		render(<AdminApp page="dashboard" />);
		await screen.findByText(/Policy version: 3/);
		fireEvent.click(screen.getByRole('button', { name: 'Ask everyone again' }));
		expect(server.called('POST', '/agc/v1/policy/bump')).toHaveLength(0);
		fireEvent.click(screen.getByRole('button', { name: 'Ask everyone again' }));
		await screen.findByText(/Policy version: 4/);
		expect(confirm).toHaveBeenCalledTimes(2);
	});

	it('shows the last 30 days of choices', async () => {
		const server = startServer();
		render(<AdminApp page="dashboard" />);
		const accepted = await screen.findByText('Accepted all');
		expect(accepted.parentElement!.textContent).toContain('5');
		const call = server.calls.find((c) => c.path.startsWith('/agc/v1/log/counts'))!;
		expect(call.path).toMatch(/from=\d{4}-\d{2}-\d{2}&to=\d{4}-\d{2}-\d{2}/);
	});

	it('re-scans the site and reports what it found', async () => {
		const server = startServer();
		render(<AdminApp page="dashboard" />);
		fireEvent.click(await screen.findByRole('button', { name: 'Re-scan your site' }));
		await screen.findByText(/Found 2 tools/);
		expect(server.called('POST', '/agc/v1/scan')).toHaveLength(1);
	});
});

describe('banner text screen', () => {
	it('edits every text with labelled fields and saves them', async () => {
		const server = startServer();
		render(<AdminApp page="text" />);
		const title = (await screen.findByLabelText('Title')) as HTMLInputElement;
		expect(title.value).toBe('We value your privacy');
		expect(screen.getByLabelText('Message').tagName).toBe('TEXTAREA');
		fireEvent.change(title, { target: { value: 'Hello' } });
		fireEvent.click(screen.getByRole('button', { name: 'Save text' }));
		await screen.findByText('Saved.');
		expect(server.called('POST', '/agc/v1/settings')[0].data.texts).toEqual({ title: 'Hello' });
		expect((screen.getByLabelText('Title') as HTMLInputElement).value).toBe('Hello');

		// A second save keeps the first change.
		fireEvent.change(screen.getByLabelText('Accept button'), { target: { value: 'Yes' } });
		fireEvent.click(screen.getByRole('button', { name: 'Save text' }));
		await waitFor(() => expect(server.called('POST', '/agc/v1/settings')).toHaveLength(2));
		expect(server.called('POST', '/agc/v1/settings')[1].data.texts).toEqual({ accept: 'Yes' });
		expect(server.settings.texts.title).toBe('Hello');
		expect((screen.getByLabelText('Title') as HTMLInputElement).value).toBe('Hello');
		expect((screen.getByLabelText('Accept button') as HTMLInputElement).value).toBe('Yes');
	});
});

describe('advanced screen', () => {
	const settings = { consent_mode: 'basic', custom_rules: [{ pattern: 'my-tracker.js', category: 'analytics', name: 'My tracker' }], services_necessary: { recaptcha: 'Contact form' }, disable_for_admins: false, credit_link: false, delete_data_on_uninstall: false };

	it('edits custom rules and warns about shifting ids', async () => {
		const server = startServer({ me: { agency: true, agency_mode: true, can_claim: false, conflicts: [] }, settings: settings as any });
		render(<AdminApp page="advanced" />);
		expect(await screen.findByText(/ids shift/)).toBeTruthy();
		expect((screen.getByLabelText('Pattern 1') as HTMLInputElement).value).toBe('my-tracker.js');
		fireEvent.click(screen.getByRole('button', { name: 'Add rule' }));
		fireEvent.change(screen.getByLabelText('Pattern 2'), { target: { value: 'other-tracker.js' } });
		fireEvent.change(screen.getByLabelText('Category 2'), { target: { value: 'marketing' } });
		fireEvent.change(screen.getByLabelText('Name 2'), { target: { value: 'Other' } });
		fireEvent.click(screen.getByRole('button', { name: 'Save advanced settings' }));
		await screen.findByText('Saved.');
		const data = server.called('POST', '/agc/v1/settings')[0].data;
		expect(data.custom_rules).toEqual([settings.custom_rules[0], { pattern: 'other-tracker.js', category: 'marketing', name: 'Other' }]);
		expect(data.services_necessary).toEqual({ recaptcha: 'Contact form' });
	});

	it('removes a rule', async () => {
		const server = startServer({ me: { agency: true, agency_mode: true, can_claim: false, conflicts: [] }, settings: settings as any });
		render(<AdminApp page="advanced" />);
		fireEvent.click(await screen.findByRole('button', { name: 'Remove rule 1' }));
		fireEvent.click(screen.getByRole('button', { name: 'Save advanced settings' }));
		await screen.findByText('Saved.');
		expect(server.called('POST', '/agc/v1/settings')[0].data.custom_rules).toEqual([]);
	});

	it('reclassifies a service as necessary with a reason, and chooses Consent Mode', async () => {
		const server = startServer({ me: { agency: true, agency_mode: true, can_claim: false, conflicts: [] }, settings: { ...settings, services_necessary: {} } as any });
		render(<AdminApp page="advanced" />);
		const box = await screen.findByLabelText('Treat YouTube as necessary');
		fireEvent.click(box);
		fireEvent.change(screen.getByLabelText('Reason for YouTube'), { target: { value: 'Needed for checkout' } });
		fireEvent.click(within(screen.getByRole('group', { name: 'Google Consent Mode' })).getByLabelText(/Advanced/));
		fireEvent.click(screen.getByLabelText('Do not show the banner to logged-in administrators'));
		fireEvent.click(screen.getByLabelText('Show a small “Consent by Augrafi” credit link'));
		fireEvent.click(screen.getByLabelText('Delete all plugin data when the plugin is deleted'));
		fireEvent.click(screen.getByRole('button', { name: 'Save advanced settings' }));
		await screen.findByText('Saved.');
		const data = server.called('POST', '/agc/v1/settings')[0].data;
		expect(data.services_necessary).toEqual({ youtube: 'Needed for checkout' });
		expect(data.consent_mode).toBe('advanced');
		expect(data.disable_for_admins).toBe(true);
		expect(data.credit_link).toBe(true);
		expect(data.delete_data_on_uninstall).toBe(true);
	});
});

describe('agency screen', () => {
	const me = { agency: true, agency_mode: true, can_claim: false, conflicts: [], users: [{ id: 1, name: 'Ann Agency', email: 'a@x.test' }, { id: 2, name: 'Cal Client', email: 'c@x.test' }], claims: [{ user_id: 2, name: 'Cal Client', time: 1700000000 }] };

	it('lists agency users by display name and adds one', async () => {
		const server = startServer({ me, settings: { agency_mode: true, agency_users: [1] } as any });
		render(<AdminApp page="agency" />);
		const list = await screen.findByRole('list', { name: 'Agency users' });
		expect(within(list).getByText(/Ann Agency/)).toBeTruthy();
		fireEvent.change(screen.getByLabelText('Add an administrator'), { target: { value: '2' } });
		fireEvent.click(screen.getByRole('button', { name: 'Add agency user' }));
		await waitFor(() => expect(server.called('POST', '/agc/v1/settings')[0]?.data).toEqual({ agency_users: [1, 2] }));
	});

	it('removes a user but never the last one', async () => {
		const server = startServer({ me, settings: { agency_mode: true, agency_users: [1, 2] } as any });
		render(<AdminApp page="agency" />);
		fireEvent.click(await screen.findByRole('button', { name: 'Remove Cal Client' }));
		await waitFor(() => expect(server.called('POST', '/agc/v1/settings')[0]?.data).toEqual({ agency_users: [1] }));
		await waitFor(() => expect((screen.getByRole('button', { name: 'Remove Ann Agency' }) as HTMLButtonElement).disabled).toBe(true));
	});

	it('switches agency mode and shows the claim log', async () => {
		const server = startServer({ me, settings: { agency_mode: true, agency_users: [1] } as any });
		render(<AdminApp page="agency" />);
		fireEvent.click(await screen.findByLabelText('Agency mode'));
		await waitFor(() => expect(server.called('POST', '/agc/v1/settings')[0]?.data).toEqual({ agency_mode: false }));
		expect(screen.getByText(/Cal Client claimed agency control/)).toBeTruthy();
	});
});

describe('agency screen access', () => {
	it('is not shown to non-agency admins even when agency mode is off', async () => {
		startServer({ me: { agency: false, agency_mode: false, can_claim: false, conflicts: [] } });
		render(<AdminApp page="agency" />);
		expect(await screen.findByText(/for the agency that set up the site/)).toBeTruthy();
		expect(screen.queryByLabelText('Agency mode')).toBeNull();
	});
});

describe('claim banner', () => {
	it('is offered to non-agency admins when control can be claimed', async () => {
		const server = startServer({ me: { agency: false, agency_mode: true, can_claim: true, conflicts: [] } });
		render(<AdminApp page="dashboard" />);
		fireEvent.click(await screen.findByRole('button', { name: 'Claim agency control' }));
		await waitFor(() => expect(server.called('POST', '/agc/v1/agency/claim')).toHaveLength(1));
		await waitFor(() => expect(screen.queryByRole('button', { name: 'Claim agency control' })).toBeNull());
	});
});
