import { createElement, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { getSettings, type SettingsView } from './api';

export interface StatusMessage {
	kind: 'ok' | 'error';
	text: string;
}

/** Message from a failed REST call, or the fallback. */
export const errorText = (e: unknown, fallback: string): string => (e as { message?: string } | null)?.message || fallback;

/** Result message: errors are announced at once (role="alert"), successes politely (role="status"). */
export function Status({ status }: { status: StatusMessage | null }) {
	if (!status) {
		return null;
	}
	return status.kind === 'error' ? (
		<p className="notice notice-error inline" role="alert">
			{status.text}
		</p>
	) : (
		<p className="notice notice-success inline" role="status">
			{status.text}
		</p>
	);
}

export function TextField({ id, label, value, onChange, type = 'text', help, className = 'regular-text' }: { id: string; label: string; value: string; onChange: (v: string) => void; type?: string; help?: string; className?: string }) {
	return (
		<div className="agc-field">
			<label htmlFor={id}>{label}</label>
			<input id={id} type={type} className={className} value={value} onChange={(e) => onChange(e.target.value)} aria-describedby={help ? id + '-help' : undefined} />
			{help ? (
				<p className="description" id={id + '-help'}>
					{help}
				</p>
			) : null}
		</div>
	);
}

/** Loads the settings once; `settings` is null until they arrive. */
export function useSettings(): { settings: SettingsView | null; setSettings: (s: SettingsView) => void; error: string; reload: () => void } {
	const [settings, setSettings] = useState<SettingsView | null>(null);
	const [error, setError] = useState('');
	const load = (): void => {
		setError('');
		getSettings().then(setSettings, () => setError(__('Could not load your settings.', 'augrafi-consent')));
	};
	useEffect(load, []);
	return { settings, setSettings, error, reload: load };
}

/** Shown while settings load, or when they could not be loaded. Returns null once `settings` is ready. */
export function Loading({ error, reload }: { error: string; reload: () => void }): ReactNode {
	if (error) {
		return (
			<div className="notice notice-error inline" role="alert">
				<p>{error}</p>
				<p>
					<button type="button" className="button" onClick={reload}>
						{__('Try again', 'augrafi-consent')}
					</button>
				</p>
			</div>
		);
	}
	return <p>{__('Loading…', 'augrafi-consent')}</p>;
}

export const CATEGORY_LABELS: Record<string, string> = {
	necessary: __('Necessary', 'augrafi-consent'),
	preferences: __('Preferences', 'augrafi-consent'),
	analytics: __('Analytics', 'augrafi-consent'),
	marketing: __('Marketing', 'augrafi-consent'),
};
