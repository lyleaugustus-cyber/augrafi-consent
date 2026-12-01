// Types for the WordPress packages the admin bundle reads from `window.wp` at runtime.
declare module '@wordpress/element' {
	export { createElement, Fragment, useState, useEffect, useMemo, useRef, useCallback } from 'react';
	export { createRoot } from 'react-dom/client';
}

declare module '@wordpress/api-fetch' {
	interface Options {
		path: string;
		method?: string;
		data?: unknown;
	}
	const apiFetch: <T = unknown>(options: Options) => Promise<T>;
	export default apiFetch;
}

declare module '@wordpress/i18n' {
	export function __(text: string, domain?: string): string;
	export function sprintf(format: string, ...args: Array<string | number>): string;
}

interface Window {
	agcAdmin?: {
		page: string;
		restRoot: string;
		nonce: string;
		frontendCssUrl: string;
		logoUrl: string;
	};
	wp?: {
		media?: (options: Record<string, unknown>) => {
			on: (event: string, cb: () => void) => void;
			open: () => void;
			state: () => { get: (name: string) => { first: () => { toJSON: () => { id: number; url: string } } } };
		};
	};
}
