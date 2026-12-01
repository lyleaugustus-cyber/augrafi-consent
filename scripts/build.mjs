import { build } from 'esbuild';

const shared = { bundle: true, minify: true, legalComments: 'none' };

await build({
	...shared,
	entryPoints: ['assets/src/frontend/index.ts'],
	outfile: 'assets/build/frontend.js',
	format: 'iife',
	target: 'es2018',
});

await build({
	...shared,
	entryPoints: ['assets/src/frontend/banner.css'],
	outfile: 'assets/build/frontend.css',
	target: ['chrome90', 'firefox90', 'safari14'],
});
