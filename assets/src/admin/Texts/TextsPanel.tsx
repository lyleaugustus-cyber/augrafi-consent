import { createElement, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { saveSettings } from '../api';
import { errorText, Loading, Status, TextField, useSettings, type StatusMessage } from '../ui';

/** Editable banner strings: key => [label, long text?]. */
const FIELDS: Array<[string, string, boolean?]> = [
	['title', __('Title', 'augrafi-consent')],
	['message', __('Message', 'augrafi-consent'), true],
	['accept', __('Accept button', 'augrafi-consent')],
	['reject', __('Reject button', 'augrafi-consent')],
	['preferences', __('Preferences button', 'augrafi-consent')],
	['save', __('Save choices button', 'augrafi-consent')],
	['necessary_description', __('Necessary cookies description', 'augrafi-consent'), true],
	['preferences_description', __('Preferences cookies description', 'augrafi-consent'), true],
	['analytics_description', __('Analytics cookies description', 'augrafi-consent'), true],
	['marketing_description', __('Marketing cookies description', 'augrafi-consent'), true],
	['placeholder', __('Blocked content message', 'augrafi-consent'), true],
	['placeholder_button', __('Blocked content button', 'augrafi-consent')],
	['do_not_sell', __('Do not sell link', 'augrafi-consent')],
];

export function TextsPanel() {
	const { settings, setSettings, error, reload } = useSettings();
	const [edits, setEdits] = useState<Record<string, string>>({});
	const [status, setStatus] = useState<StatusMessage | null>(null);
	const [saving, setSaving] = useState(false);

	if (!settings) {
		return <Loading error={error} reload={reload} />;
	}
	const texts = { ...(settings.texts || {}), ...edits };

	const save = async (): Promise<void> => {
		setSaving(true);
		try {
			// Only what was changed: untouched defaults stay unsaved so they keep following the site language.
			setSettings(await saveSettings({ texts: edits }));
			setEdits({});
			setStatus({ kind: 'ok', text: __('Saved.', 'augrafi-consent') });
		} catch (e) {
			setStatus({ kind: 'error', text: errorText(e, __('Could not save the text.', 'augrafi-consent')) });
		}
		setSaving(false);
	};

	return (
		<div className="agc-texts">
			<p>{__('These are the words visitors see. Leave a field empty to use the default.', 'augrafi-consent')}</p>
			{FIELDS.map(([key, label, long]) =>
				long ? (
					<div className="agc-field" key={key}>
						<label htmlFor={'agc-text-' + key}>{label}</label>
						<textarea id={'agc-text-' + key} className="large-text" rows={3} value={texts[key] || ''} onChange={(e) => { setEdits({ ...edits, [key]: e.target.value }); setStatus(null); }} />
					</div>
				) : (
					<TextField key={key} id={'agc-text-' + key} label={label} value={texts[key] || ''} onChange={(v) => { setEdits({ ...edits, [key]: v }); setStatus(null); }} className="large-text" />
				)
			)}
			<p>
				<button type="button" className="button button-primary" disabled={saving} onClick={save}>
					{__('Save text', 'augrafi-consent')}
				</button>
			</p>
			<Status status={status} />
		</div>
	);
}
