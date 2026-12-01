import { defineConfig } from '@playwright/test';

const port = process.env.E2E_PORT ?? '8889';

export default defineConfig({
	testDir: 'tests/e2e',
	testMatch: '**/*.spec.ts',
	// The specs share one WordPress and one database, and some change settings: run them in order.
	fullyParallel: false,
	workers: 1,
	retries: 0,
	timeout: 30_000,
	reporter: [['list']],
	globalSetup: './tests/e2e/global-setup.ts',
	use: {
		baseURL: `http://127.0.0.1:${port}`,
		trace: 'off',
		launchOptions: process.env.PW_CHROMIUM ? { executablePath: process.env.PW_CHROMIUM } : {},
	},
	projects: [{ name: 'chromium', use: { browserName: 'chromium' } }],
});
