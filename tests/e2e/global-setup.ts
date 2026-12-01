import { execFileSync, spawn, type ChildProcess } from 'node:child_process';
import { resolve } from 'node:path';

const port = process.env.E2E_PORT ?? '8889';
const base = `http://127.0.0.1:${port}`;

async function waitFor(url: string, ms: number): Promise<void> {
	const end = Date.now() + ms;
	while (Date.now() < end) {
		try {
			const res = await fetch(url);
			if (res.status < 500) {
				return;
			}
		} catch {
			// not up yet
		}
		await new Promise((r) => setTimeout(r, 250));
	}
	throw new Error(`Timed out waiting for ${url}`);
}

/** Builds the throw-away WordPress (setup.sh) and serves it with PHP's built-in server. */
export default async function globalSetup(): Promise<() => Promise<void>> {
	const dir = resolve(__dirname);
	execFileSync('bash', [resolve(dir, 'setup.sh')], { stdio: 'inherit', env: { ...process.env, E2E_PORT: port } });

	const server: ChildProcess = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', resolve(dir, '.wp'), resolve(dir, 'router.php')], {
		env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4' },
		stdio: 'ignore',
	});
	await waitFor(`${base}/`, 30_000);

	return async () => {
		server.kill('SIGTERM');
	};
}
