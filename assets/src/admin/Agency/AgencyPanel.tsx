import { createElement, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { saveSettings, type Me } from '../api';
import { CheckField, Group } from '../Styler/Controls';
import { errorText, Loading, Status, useSettings, type StatusMessage } from '../ui';

export function AgencyPanel({ me }: { me: Me }) {
	const { settings, setSettings, error, reload } = useSettings();
	const [status, setStatus] = useState<StatusMessage | null>(null);
	const [pick, setPick] = useState('');

	if (!settings) {
		return <Loading error={error} reload={reload} />;
	}
	const ids = settings.agency_users || [];
	const users = me.users || [];
	const nameOf = (id: number): string => users.find((u) => u.id === id)?.name || sprintf(__('User #%d', 'augrafi-consent'), id);

	const save = async (partial: Parameters<typeof saveSettings>[0]): Promise<void> => {
		setStatus(null);
		try {
			setSettings(await saveSettings(partial));
		} catch (e) {
			setStatus({ kind: 'error', text: errorText(e, __('Could not save.', 'augrafi-consent')) });
		}
	};

	const addable = users.filter((u) => !ids.includes(u.id));

	return (
		<div className="agc-agency">
			<Group title={__('Agency mode', 'augrafi-consent')}>
				<CheckField label={__('Agency mode', 'augrafi-consent')} checked={!!settings.agency_mode} onChange={(agency_mode) => save({ agency_mode })} />
				<p className="description">{__('When on, client administrators do not see custom rules, necessary overrides, Consent Mode, custom CSS, the admin banner switch, or this screen.', 'augrafi-consent')}</p>
			</Group>

			<Group title={__('Agency users', 'augrafi-consent')}>
				<ul aria-label={__('Agency users', 'augrafi-consent')} className="agc-agency-users">
					{ids.map((id) => (
						<li key={id}>
							{nameOf(id)}{' '}
							<button type="button" className="button-link-delete" disabled={ids.length <= 1} aria-label={sprintf(__('Remove %s', 'augrafi-consent'), nameOf(id))} onClick={() => save({ agency_users: ids.filter((x) => x !== id) })}>
								{__('Remove', 'augrafi-consent')}
							</button>
						</li>
					))}
				</ul>
				{ids.length <= 1 ? <p className="description">{__('At least one agency user must remain.', 'augrafi-consent')}</p> : null}
				<div className="agc-field">
					<label htmlFor="agc-agency-add">{__('Add an administrator', 'augrafi-consent')}</label>
					<select id="agc-agency-add" value={pick} onChange={(e) => setPick(e.target.value)}>
						<option value="">{__('Choose…', 'augrafi-consent')}</option>
						{addable.map((u) => (
							<option key={u.id} value={String(u.id)}>
								{u.name} ({u.email})
							</option>
						))}
					</select>{' '}
					<button
						type="button"
						className="button"
						disabled={!pick}
						onClick={() => {
							save({ agency_users: [...ids, parseInt(pick, 10)] });
							setPick('');
						}}
					>
						{__('Add agency user', 'augrafi-consent')}
					</button>
				</div>
			</Group>

			<Group title={__('Claim log', 'augrafi-consent')}>
				{(me.claims || []).length ? (
					<ul>
						{(me.claims || []).map((c, i) => (
							<li key={i}>{sprintf(__('%1$s claimed agency control on %2$s', 'augrafi-consent'), c.name, new Date(c.time * 1000).toLocaleString())}</li>
						))}
					</ul>
				) : (
					<p>{__('Nobody has claimed agency control.', 'augrafi-consent')}</p>
				)}
			</Group>
			<Status status={status} />
		</div>
	);
}
