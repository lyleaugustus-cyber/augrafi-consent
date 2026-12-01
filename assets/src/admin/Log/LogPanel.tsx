import { createElement, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { getLog, logExportUrl, saveSettings, type LogFilters, type LogPage } from '../api';
import { errorText, Loading, Status, TextField, useSettings, type StatusMessage } from '../ui';

const METHODS: Array<[string, string]> = [
	['accept_all', __('Accept all', 'augrafi-consent')],
	['reject_all', __('Reject all', 'augrafi-consent')],
	['custom', __('Custom choice', 'augrafi-consent')],
	['gpc', __('Browser privacy signal', 'augrafi-consent')],
	['embed_placeholder', __('Allowed an embed', 'augrafi-consent')],
];
export const methodLabel = (m: string): string => METHODS.find(([v]) => v === m)?.[1] || m;

export function LogPanel() {
	// `draft` is what the fields show; `applied` is what the table and the export link use.
	const [draft, setDraft] = useState<LogFilters>({});
	const [applied, setApplied] = useState<LogFilters>({});
	const [page, setPage] = useState(1);
	const [data, setData] = useState<LogPage | null>(null);
	const [loadError, setLoadError] = useState('');
	const { settings, setSettings, error, reload } = useSettings();
	const [months, setMonths] = useState<string | null>(null);
	const [status, setStatus] = useState<StatusMessage | null>(null);

	useEffect(() => {
		let current = true;
		setLoadError('');
		getLog(applied, page).then(
			(d) => current && setData(d),
			(e) => current && setLoadError(errorText(e, __('Could not load the consent log.', 'augrafi-consent')))
		);
		return () => {
			current = false;
		};
	}, [applied, page]);

	const patch = (p: Partial<LogFilters>): void => setDraft((d) => ({ ...d, ...p }));
	const apply = (): void => {
		setPage(1);
		setApplied({ ...draft });
	};

	const saveMonths = async (): Promise<void> => {
		try {
			const saved = await saveSettings({ log_retention_months: Math.max(1, parseInt(months ?? '', 10) || 36) });
			setSettings(saved);
			setMonths(null);
			setStatus({ kind: 'ok', text: __('Saved.', 'augrafi-consent') });
		} catch (e) {
			setStatus({ kind: 'error', text: errorText(e, __('Could not save.', 'augrafi-consent')) });
		}
	};

	return (
		<div className="agc-log">
			<fieldset className="agc-filters">
				<legend>{__('Filter the log', 'augrafi-consent')}</legend>
				<TextField id="agc-log-from" label={__('From', 'augrafi-consent')} type="date" value={draft.from || ''} onChange={(from) => patch({ from })} className="" />
				<TextField id="agc-log-to" label={__('To', 'augrafi-consent')} type="date" value={draft.to || ''} onChange={(to) => patch({ to })} className="" />
				<div className="agc-field">
					<label htmlFor="agc-log-method">{__('Method', 'augrafi-consent')}</label>
					<select id="agc-log-method" value={draft.method || ''} onChange={(e) => patch({ method: e.target.value })}>
						<option value="">{__('Any method', 'augrafi-consent')}</option>
						{METHODS.map(([v, l]) => (
							<option key={v} value={v}>
								{l}
							</option>
						))}
					</select>
				</div>
				<TextField id="agc-log-id" label={__('Consent ID', 'augrafi-consent')} value={draft.consent_id || ''} onChange={(consent_id) => patch({ consent_id })} help={__('A visitor can find their ID in the cookie preferences window.', 'augrafi-consent')} />
				<p>
					<button type="button" className="button" onClick={apply}>
						{__('Apply filters', 'augrafi-consent')}
					</button>{' '}
					<a className="button" href={logExportUrl(applied)}>
						{__('Export CSV', 'augrafi-consent')}
					</a>
				</p>
			</fieldset>

			{loadError ? (
				<p className="notice notice-error inline" role="alert">
					{loadError}
				</p>
			) : null}
			{data ? (
				data.rows.length ? (
					<table className="widefat striped agc-log__table">
						<thead>
							<tr>
								<th scope="col">{__('Date', 'augrafi-consent')}</th>
								<th scope="col">{__('Consent ID', 'augrafi-consent')}</th>
								<th scope="col">{__('Method', 'augrafi-consent')}</th>
								<th scope="col">{__('Privacy signal', 'augrafi-consent')}</th>
								<th scope="col">{__('Page', 'augrafi-consent')}</th>
								<th scope="col">{__('Browser', 'augrafi-consent')}</th>
							</tr>
						</thead>
						<tbody>
							{data.rows.map((r) => (
								<tr key={r.id}>
									<td>{r.created_at}</td>
									<td>
										<code>{r.consent_id}</code>
									</td>
									<td>{methodLabel(r.method)}</td>
									<td>{r.gpc ? __('Yes', 'augrafi-consent') : __('No', 'augrafi-consent')}</td>
									<td>{r.path}</td>
									<td>{r.ua_family}</td>
								</tr>
							))}
						</tbody>
					</table>
				) : (
					<p>{__('No consent records match these filters.', 'augrafi-consent')}</p>
				)
			) : loadError ? null : (
				<p>{__('Loading…', 'augrafi-consent')}</p>
			)}
			{data && data.pages > 1 ? (
				<p className="agc-log__pager">
					<button type="button" className="button" disabled={page <= 1} onClick={() => setPage(page - 1)}>
						{__('Previous page', 'augrafi-consent')}
					</button>{' '}
					<span>{sprintf(__('Page %1$d of %2$d', 'augrafi-consent'), data.page, data.pages)}</span>{' '}
					<button type="button" className="button" disabled={page >= data.pages} onClick={() => setPage(page + 1)}>
						{__('Next page', 'augrafi-consent')}
					</button>
				</p>
			) : null}

			<h2>{__('Retention', 'augrafi-consent')}</h2>
			{settings ? (
				<div>
					<TextField id="agc-retention" label={__('Keep log entries for (months)', 'augrafi-consent')} type="number" className="small-text" value={months ?? String(settings.log_retention_months ?? 36)} onChange={setMonths} help={__('Older entries are deleted automatically every day.', 'augrafi-consent')} />
					<p>
						<button type="button" className="button" onClick={saveMonths}>
							{__('Save retention', 'augrafi-consent')}
						</button>
					</p>
					<Status status={status} />
				</div>
			) : (
				<Loading error={error} reload={reload} />
			)}
		</div>
	);
}
