import { build } from 'esbuild';

await build({
	entryPoints: ['assets/src/frontend/index.ts'],
	outfile: 'assets/build/frontend.js',
	bundle: true,
	minify: true,
	format: 'iife',
	target: 'es2018',
	legalComments: 'none',
});
