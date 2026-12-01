import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { createElement } from '@wordpress/element';
import { afterEach, describe, expect, it } from 'vitest';
import { AdminApp } from '../../../assets/src/admin/App';
import { startServer, type Server } from './server';

afterEach(cleanup);

async function open(server: Server = startServer()): Promise<Server> {
	render(<AdminApp page="wizard" />);
	await screen.findByRole('heading', { level: 2, name: /Welcome/ });
	return server;
}

const next = () => fireEvent.click(screen.getByRole('button', { name: 'Next' }));
const heading = () => screen.getByRole('heading', { level: 2 });

async function goTo(step: number): Promise<void> {
	for (let i = 1; i < step; i++) {
		next();
		await screen.findByRole('heading', { level: 2, name: new RegExp(`Step ${i + 1} of 6`) });
	}
}

describe('wizard', () => {
	it('shows a step indicator, moves focus to the step heading and supports Back', async () => {
		await open();
		expect(heading().textContent).toMatch(/Step 1 of 6/);
		next();
		const h = await screen.findByRole('heading', { level: 2, name: /Step 2 of 6.*Your visitors/ });
		await waitFor(() => expect(document.activeElement).toBe(h));
		fireEvent.click(screen.getByRole('button', { name: 'Back' }));
		await screen.findByRole('heading', { level: 2, name: /Step 1 of 6.*Welcome/ });
		expect(screen.queryByRole('button', { name: 'Back' })).toBeNull();
	});

	it('saves the chosen regions when moving on', async () => {
		const server = await open();
		await goTo(2);
		const group = screen.getByRole('group', { name: /Where are your visitors/ });
		fireEvent.click(within(group).getByLabelText(/EU and UK/));
		fireEvent.click(within(group).getByLabelText(/California/));
		next();
		await screen.findByRole('heading', { level: 2, name: /Step 3 of 6/ });
		expect(server.called('POST', '/agc/v1/settings')[0].data).toEqual({ regions: ['eu', 'us'] });
	});

	it('saves business details and the privacy page', async () => {
		const server = await open();
		await goTo(3);
		fireEvent.change(screen.getByLabelText('Company name'), { target: { value: 'Acme Ltd' } });
		fireEvent.change(screen.getByLabelText('Contact email'), { target: { value: 'hi@acme.test' } });
		fireEvent.change(await screen.findByLabelText('Privacy policy page'), { target: { value: '7' } });
		next();
		await screen.findByRole('heading', { level: 2, name: /Step 4 of 6/ });
		expect(server.called('POST', '/agc/v1/settings')[1].data).toEqual({ company_name: 'Acme Ltd', contact_email: 'hi@acme.test', privacy_page_id: 7 });
	});

	it('create policy page button posts page', async () => {
		const server = await open();
		await goTo(3);
		fireEvent.click(screen.getByRole('button', { name: 'Create a Cookie Policy page' }));
		const link = await screen.findByRole('link', { name: /Edit the Cookie Policy page/ });
		expect(link.getAttribute('href')).toBe('http://example.test/wp-admin/post.php?post=42&action=edit');
		expect(server.called('POST', '/agc/v1/pages/cookie-policy')).toHaveLength(1);
	});

	it('shows found services as ticked cards and necessary ones as always on', async () => {
		const server = await open();
		await goTo(4);
		const card = await screen.findByLabelText(/Google Analytics/);
		expect((card as HTMLInputElement).checked).toBe(true);
		expect(screen.getByText(/found on 2 pages/)).toBeTruthy();
		expect(screen.getByText('Analytics')).toBeTruthy();
		const necessary = screen.getByText('Google reCAPTCHA').closest('li') as HTMLElement;
		expect(within(necessary).getByText('Always on')).toBeTruthy();
		expect(within(necessary).queryByRole('checkbox')).toBeNull();
		expect(server.called('POST', '/agc/v1/scan')).toHaveLength(1);
	});

	it('explains that tools we did not find stay blocked until the visitor accepts the category', async () => {
		await open();
		await goTo(4);
		await screen.findByLabelText(/Google Analytics/);
		expect(screen.getByText(/Tools we didn’t find stay blocked until a visitor accepts that category/)).toBeTruthy();
	});

	it('unticking a service saves it to services_hidden, with every service not found hidden too', async () => {
		const server = await open();
		await goTo(4);
		fireEvent.click(await screen.findByLabelText(/Google Analytics/));
		next();
		await screen.findByRole('heading', { level: 2, name: /Step 5 of 6/ });
		const saved = server.called('POST', '/agc/v1/settings').pop()!.data;
		expect(saved.services_hidden.sort()).toEqual(['ga4', 'meta-pixel', 'youtube']);
	});

	it('keeps found services visible: only the unfound ones are hidden', async () => {
		const server = await open();
		await goTo(4);
		await screen.findByLabelText(/Google Analytics/);
		next();
		await screen.findByRole('heading', { level: 2, name: /Step 5 of 6/ });
		expect(server.called('POST', '/agc/v1/settings').pop()!.data.services_hidden.sort()).toEqual(['meta-pixel', 'youtube']);
	});

	it('adds a tool the scan did not find', async () => {
		const server = await open();
		await goTo(4);
		await screen.findByLabelText(/Google Analytics/);
		fireEvent.change(screen.getByLabelText('Add a tool we didn’t find'), { target: { value: 'youtube' } });
		fireEvent.click(screen.getByRole('button', { name: 'Add tool' }));
		expect(((await screen.findByLabelText(/YouTube/)) as HTMLInputElement).checked).toBe(true);
		next();
		await screen.findByRole('heading', { level: 2, name: /Step 5 of 6/ });
		expect(server.called('POST', '/agc/v1/settings').pop()!.data.services_hidden).toEqual(['meta-pixel']);
	});

	it('does not change services when the scan fails', async () => {
		const server = startServer();
		server.scan = new Error('loopback blocked');
		await open(server);
		await goTo(4);
		expect((await screen.findByRole('alert')).textContent).toMatch(/could not scan/i);
		const before = server.called('POST', '/agc/v1/settings').length;
		next();
		await screen.findByRole('heading', { level: 2, name: /Step 5 of 6/ });
		expect(server.called('POST', '/agc/v1/settings')).toHaveLength(before);
	});

	it('saves the look: layout, match my site and presets', async () => {
		const server = await open();
		await goTo(5);
		fireEvent.click(await screen.findByLabelText('Centre popup'));
		fireEvent.click(screen.getByRole('button', { name: 'Match my site' }));
		await screen.findByText(/Matched 1 colours/);
		next();
		await screen.findByRole('heading', { level: 2, name: /Step 6 of 6/ });
		const saved = server.called('POST', '/agc/v1/style')[0].data;
		expect(saved.layout).toBe('popup');
		expect(saved.colors.primary_bg).toBe('#336699');
		expect(saved).not.toHaveProperty('custom_css');
		expect(screen.queryByRole('link', { name: /full style page/ })).toBeNull();
	});

	it('the look step links to the full style page and offers presets', async () => {
		await open();
		await goTo(5);
		expect((await screen.findByRole('link', { name: /full style page/ })).getAttribute('href')).toContain('agc-style');
		fireEvent.click(screen.getByRole('button', { name: 'Minimal dark' }));
	});

	it('finishing enables banner', async () => {
		const server = await open();
		await goTo(6);
		fireEvent.click(screen.getByRole('button', { name: 'Finish and turn the banner on' }));
		await screen.findByText(/banner is now on/i);
		const last = server.called('POST', '/agc/v1/settings').pop()!.data;
		expect(last).toEqual({ wizard_done: true, enabled: true });
		expect(screen.getByRole('link', { name: /Style/ }).getAttribute('href')).toContain('agc-style');
		expect(screen.getByRole('link', { name: /Consent log/ }).getAttribute('href')).toContain('agc-log');
	});

	it('shows a save error with role alert and stays on the step', async () => {
		const server = await open();
		const original = (await import('@wordpress/api-fetch')).default as any;
		const impl = original.getMockImplementation();
		await goTo(2);
		original.mockImplementation(async (req: any) => {
			if (req.method === 'POST' && req.path === '/agc/v1/settings') throw { message: 'Nope.' };
			return impl(req);
		});
		next();
		expect((await screen.findByRole('alert')).textContent).toContain('Nope.');
		expect(heading().textContent).toMatch(/Step 2 of 6/);
		expect(server).toBeTruthy();
	});
});
