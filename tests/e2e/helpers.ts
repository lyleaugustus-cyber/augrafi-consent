import { expect, type APIRequestContext, type Browser, type BrowserContext, type Page, type Playwright } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { rmSync, writeFileSync, mkdirSync } from 'node:fs';
import { resolve } from 'node:path';

export const PORT = process.env.E2E_PORT ?? '8889';
export const BASE = `http://127.0.0.1:${PORT}`;
const WP_CONTENT = resolve(__dirname, '.wp/wp-content');

/** Hosts of the trackers on the fixture page. "Loaded" means a request to the host was made. */
export const HOSTS = {
	ga4: 'googletagmanager.com',
	meta: 'facebook.net',
	hotjar: 'hotjar.com',
	youtube: 'youtube.com',
} as const;

export interface Visitor {
	context: BrowserContext;
	page: Page;
	/** Every request that left the browser for a host other than the test site. */
	requests: string[];
	/** True when a request to the host (or a subdomain) was made. */
	loaded: (host: string) => boolean;
	/** True when a request whose URL contains the text was made (tells fixture tags from enqueued ones by `src=` marker). */
	loadedUrl: (part: string) => boolean;
}

function hostOf(url: string): string {
	try {
		return new URL(url).hostname;
	} catch {
		return '';
	}
}

/**
 * A fresh visitor (own cookies). External requests are recorded and answered with an empty
 * stub, so the suite never touches the real trackers and stays offline-safe.
 */
export async function newVisitor(browser: Browser, options: Parameters<Browser['newContext']>[0] = {}): Promise<Visitor> {
	const context = await browser.newContext({ baseURL: BASE, ...options });
	const requests: string[] = [];
	await context.route('**/*', (route) => {
		const url = route.request().url();
		const host = hostOf(url);
		if (host === '127.0.0.1' || host === 'localhost') {
			return route.continue();
		}
		requests.push(url);
		if (route.request().resourceType() === 'document') {
			return route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><title>stub</title>' });
		}
		if (/\.gif|\/tr\b/.test(url)) {
			return route.fulfill({ status: 200, contentType: 'image/gif', body: Buffer.from('R0lGODlhAQABAAAAACw=', 'base64') });
		}
		return route.fulfill({ status: 200, contentType: 'application/javascript', body: '' });
	});
	const page = await context.newPage();
	const loaded = (host: string): boolean => requests.some((u) => hostOf(u) === host || hostOf(u).endsWith('.' + host));
	const loadedUrl = (part: string): boolean => requests.some((u) => u.includes(part));
	return { context, page, requests, loaded, loadedUrl };
}

/** Wait until the banner is on screen and the page has been quiet for a moment. */
export async function openSite(v: Visitor, path = '/'): Promise<void> {
	await v.page.goto(path, { waitUntil: 'load' });
	await v.page.waitForLoadState('networkidle');
	await expect(v.page.locator('.agc-banner')).toBeVisible();
	// Late loaders (timers, observers) would show up within this window.
	await v.page.waitForTimeout(400);
}

export const accept = (page: Page) => page.locator('.agc-banner').getByRole('button', { name: 'Accept all' });
export const reject = (page: Page) => page.locator('.agc-banner').getByRole('button', { name: 'Reject all' });
export const preferences = (page: Page) => page.locator('.agc-banner').getByRole('button', { name: 'Preferences' });

/** Logged-in REST client (cookie + nonce), like the admin screens use. */
export interface AdminApi {
	request: APIRequestContext;
	get: (path: string) => Promise<any>;
	post: (path: string, data?: unknown) => Promise<{ status: number; body: any }>;
	dispose: () => Promise<void>;
}

export async function adminApi(playwright: Playwright, user = 'admin', password = user): Promise<AdminApi> {
	const request = await playwright.request.newContext({ baseURL: BASE });
	await request.get('/wp-login.php'); // sets the test cookie WordPress checks
	const login = await request.post('/wp-login.php', {
		form: { log: user, pwd: password, 'wp-submit': 'Log In', redirect_to: `${BASE}/wp-admin/`, testcookie: '1' },
		maxRedirects: 0,
	});
	expect([302, 200]).toContain(login.status());
	const nonce = await (await request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text();
	expect(nonce).toMatch(/^[a-f0-9]{10}$/);
	const headers = { 'X-WP-Nonce': nonce };
	return {
		request,
		get: async (path) => {
			const res = await request.get(`/wp-json/${path}`, { headers });
			expect(res.status(), `GET ${path}`).toBe(200);
			return res.json();
		},
		post: async (path, data = {}) => {
			const res = await request.post(`/wp-json/${path}`, { headers, data });
			return { status: res.status(), body: await res.json().catch(() => null) };
		},
		dispose: () => request.dispose(),
	};
}

/** Turns the stand-in page cache (mu-plugin) on or off and empties it. */
export function setPageCache(on: boolean): void {
	rmSync(resolve(WP_CONTENT, 'e2e-cache'), { recursive: true, force: true });
	const flag = resolve(WP_CONTENT, 'e2e-cache-on');
	if (on) {
		mkdirSync(WP_CONTENT, { recursive: true });
		writeFileSync(flag, '1');
	} else {
		rmSync(flag, { force: true });
	}
}

/** The `consent update` call the page pushed to dataLayer, if any. */
export function consentUpdate(page: Page): Promise<Record<string, string> | null> {
	return page.evaluate(() => {
		const layer = ((window as any).dataLayer || []) as unknown[];
		for (const entry of layer) {
			const a = Array.from(entry as ArrayLike<unknown>);
			if (a[0] === 'consent' && a[1] === 'update') {
				return a[2] as Record<string, string>;
			}
		}
		return null;
	});
}

/** Runs PHP inside the E2E WordPress with WP-CLI (`wp eval`), as the site's first administrator; returns what it printed. */
export function wpEval(php: string): string {
	return execFileSync(
		'php',
		['-d', 'memory_limit=512M', resolve(__dirname, '../../vendor/wp-cli/wp-cli/php/boot-fs.php'), `--path=${resolve(__dirname, '.wp')}`, '--allow-root', '--quiet', '--user=admin', 'eval', php],
		{ encoding: 'utf8' },
	).trim();
}
