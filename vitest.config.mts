import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

const shim = (name: string): string => fileURLToPath(new URL(`./tests/js/shims/${name}.ts`, import.meta.url));

export default defineConfig({
	// Admin code uses the classic JSX transform so it works with the `wp.element` global at runtime.
	oxc: { jsx: { runtime: 'classic', pragma: 'createElement', pragmaFrag: 'Fragment' } },
	resolve: {
		alias: {
			'@wordpress/element': shim('wp-element'),
			'@wordpress/api-fetch': shim('wp-api-fetch'),
			'@wordpress/i18n': shim('wp-i18n'),
		},
	},
	test: {
		environment: 'jsdom',
		include: ['tests/js/**/*.test.{ts,tsx}'],
	},
});
