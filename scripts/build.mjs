import { build } from 'esbuild';

// The admin bundle reads WordPress packages from the globals WordPress already loaded.
const wpGlobals = {
	'@wordpress/element': 'wp.element',
	'@wordpress/api-fetch': 'wp.apiFetch',
	'@wordpress/i18n': 'wp.i18n',
};
const wpExternals = {
	name: 'wp-externals',
	setup(b) {
		b.onResolve({ filter: /^@wordpress\// }, (args) => (wpGlobals[args.path] ? { path: args.path, namespace: 'wp-global' } : undefined));
		b.onLoad({ filter: /.*/, namespace: 'wp-global' }, (args) => ({ contents: `module.exports = window.${wpGlobals[args.path]};`, loader: 'js' }));
	},
};

const shared = { bundle: true, minify: true, legalComments: 'none' };

await build({
	...shared,
	entryPoints: ['assets/src/frontend/index.ts'],
	outfile: 'assets/build/frontend.js',
	format: 'iife',
	target: 'es2018',
});

// Printed inline in <head> by PHP (a few hundred bytes gzipped): pauses tags injected before the bundle boots.
await build({
	...shared,
	entryPoints: ['assets/src/frontend/early-guard.ts'],
	outfile: 'assets/build/early-guard.js',
	format: 'iife',
	target: 'es2018',
});

await build({
	...shared,
	entryPoints: ['assets/src/frontend/banner.css'],
	outfile: 'assets/build/frontend.css',
	target: ['chrome90', 'firefox90', 'safari14'],
});

// Admin app. Classic JSX transform so it uses the createElement imported from wp.element.
await build({
	...shared,
	entryPoints: ['assets/src/admin/index.tsx'],
	outfile: 'assets/build/admin.js',
	format: 'iife',
	target: 'es2018',
	jsx: 'transform',
	jsxFactory: 'createElement',
	jsxFragment: 'Fragment',
	plugins: [wpExternals],
});

await build({
	...shared,
	entryPoints: ['assets/src/admin/admin.css'],
	outfile: 'assets/build/admin.css',
	target: ['chrome90', 'firefox90', 'safari14'],
});
