import { createElement, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { getServices, saveSettings, type CustomRule, type ServiceInfo, type SettingsView } from '../api';
import { CheckField, Group, RadioGroup } from '../Styler/Controls';
import { CATEGORY_LABELS, errorText, Loading, Status, useSettings, type StatusMessage } from '../ui';

const CATEGORIES = ['necessary', 'preferences', 'analytics', 'marketing'];

export function AdvancedPanel() {
	const { settings, error, reload } = useSettings();
	const [form, setForm] = useState<SettingsView | null>(null);
	const [services, setServices] = useState<ServiceInfo[]>([]);
	const [status, setStatus] = useState<StatusMessage | null>(null);
	const [saving, setSaving] = useState(false);

	useEffect(() => {
		getServices().then(setServices, () => {});
	}, []);
	useEffect(() => {
		if (settings && !form) {
			setForm({ ...settings, custom_rules: [...(settings.custom_rules || [])], services_necessary: { ...(settings.services_necessary || {}) } });
		}
	}, [settings]);

	if (!form) {
		return <Loading error={error} reload={reload} />;
	}
	const change = (p: Partial<SettingsView>): void => {
		setForm({ ...form, ...p });
		setStatus(null);
	};
	const rules = form.custom_rules || [];
	const necessary = form.services_necessary || {};
	const setRule = (i: number, p: Partial<CustomRule>): void => change({ custom_rules: rules.map((r, n) => (n === i ? { ...r, ...p } : r)) });
	const setNecessary = (id: string, reason: string | null): void => {
		const next = { ...necessary };
		if (reason === null) {
			delete next[id];
		} else {
			next[id] = reason;
		}
		change({ services_necessary: next });
	};

	const save = async (): Promise<void> => {
		setSaving(true);
		try {
			const saved = await saveSettings({
				custom_rules: rules,
				services_necessary: necessary,
				consent_mode: form.consent_mode,
				disable_for_admins: !!form.disable_for_admins,
				credit_link: !!form.credit_link,
				delete_data_on_uninstall: !!form.delete_data_on_uninstall,
			});
			setForm({ ...form, ...saved, custom_rules: saved.custom_rules || [], services_necessary: saved.services_necessary || {} });
			setStatus({ kind: 'ok', text: __('Saved.', 'augrafi-consent') });
		} catch (e) {
			setStatus({ kind: 'error', text: errorText(e, __('Could not save.', 'augrafi-consent')) });
		}
		setSaving(false);
	};

	return (
		<div className="agc-advanced">
			<Group title={__('Custom blocking rules', 'augrafi-consent')}>
				<p>{__('Block a script or embed that is not in the built-in list. The pattern is part of its web address or a keyword in its code (at least 4 characters).', 'augrafi-consent')}</p>
				<p className="notice notice-warning inline">
					{__('Custom tools are numbered in the order of this list (custom-0, custom-1, and so on). When you delete a rule, the ids shift up for every rule below it, so check any reclassification you made for a custom rule afterwards.', 'augrafi-consent')}
				</p>
				{rules.map((rule, i) => (
					<div className="agc-rule" key={i}>
						<div className="agc-field">
							<label htmlFor={'agc-rule-pattern-' + i}>{sprintf(__('Pattern %d', 'augrafi-consent'), i + 1)}</label>
							<input id={'agc-rule-pattern-' + i} type="text" className="regular-text" value={rule.pattern} onChange={(e) => setRule(i, { pattern: e.target.value })} />
						</div>
						<div className="agc-field">
							<label htmlFor={'agc-rule-category-' + i}>{sprintf(__('Category %d', 'augrafi-consent'), i + 1)}</label>
							<select id={'agc-rule-category-' + i} value={rule.category} onChange={(e) => setRule(i, { category: e.target.value })}>
								{CATEGORIES.map((c) => (
									<option key={c} value={c}>
										{CATEGORY_LABELS[c]}
									</option>
								))}
							</select>
						</div>
						<div className="agc-field">
							<label htmlFor={'agc-rule-name-' + i}>{sprintf(__('Name %d', 'augrafi-consent'), i + 1)}</label>
							<input id={'agc-rule-name-' + i} type="text" className="regular-text" value={rule.name} onChange={(e) => setRule(i, { name: e.target.value })} />
						</div>
						<button type="button" className="button-link-delete" aria-label={sprintf(__('Remove rule %d', 'augrafi-consent'), i + 1)} onClick={() => change({ custom_rules: rules.filter((_, n) => n !== i) })}>
							{__('Remove', 'augrafi-consent')}
						</button>
					</div>
				))}
				<p>
					<button type="button" className="button" onClick={() => change({ custom_rules: [...rules, { pattern: '', category: 'marketing', name: '' }] })}>
						{__('Add rule', 'augrafi-consent')}
					</button>
				</p>
			</Group>

			<Group title={__('Treat a service as necessary', 'augrafi-consent')}>
				<p>{__('Use this when blocking a service breaks the site, for example a contact form that needs reCAPTCHA. Necessary services always load and are shown as always on.', 'augrafi-consent')}</p>
				<ul className="agc-necessary">
					{services.map((s) => {
						const on = Object.prototype.hasOwnProperty.call(necessary, s.id);
						return (
							<li key={s.id}>
								<label>
									<input type="checkbox" aria-label={sprintf(__('Treat %s as necessary', 'augrafi-consent'), s.name)} checked={on} onChange={(e) => setNecessary(s.id, e.target.checked ? necessary[s.id] || '' : null)} /> {s.name}
								</label>
								{on ? (
									<span className="agc-field">
										<label htmlFor={'agc-reason-' + s.id}>{sprintf(__('Reason for %s', 'augrafi-consent'), s.name)}</label>
										<input id={'agc-reason-' + s.id} type="text" className="regular-text" value={necessary[s.id] || ''} onChange={(e) => setNecessary(s.id, e.target.value)} />
									</span>
								) : null}
							</li>
						);
					})}
				</ul>
			</Group>

			<Group title={__('Google Consent Mode', 'augrafi-consent')}>
				<RadioGroup
					legend={__('Google Consent Mode', 'augrafi-consent')}
					name="consent_mode"
					value={(form.consent_mode || 'basic') as 'basic' | 'advanced'}
					options={[
						['basic', __('Basic (recommended)', 'augrafi-consent')],
						['advanced', __('Advanced', 'augrafi-consent')],
					]}
					onChange={(consent_mode) => change({ consent_mode })}
				/>
				<p className="description">{__('Basic: Google tags are blocked until the visitor agrees. Advanced: Google tags load straight away in a denied state and send cookieless pings until the visitor agrees. Advanced is a choice for the site owner; Basic is the safer reading of the law.', 'augrafi-consent')}</p>
			</Group>

			<Group title={__('Other settings', 'augrafi-consent')}>
				<CheckField label={__('Do not show the banner to logged-in administrators', 'augrafi-consent')} checked={!!form.disable_for_admins} onChange={(disable_for_admins) => change({ disable_for_admins })} />
				<p className="description">{__('Careful: administrators then do not see what visitors see.', 'augrafi-consent')}</p>
				<CheckField label={__('Show a small “Consent by Augrafi” credit link', 'augrafi-consent')} checked={!!form.credit_link} onChange={(credit_link) => change({ credit_link })} />
				<CheckField label={__('Delete all plugin data when the plugin is deleted', 'augrafi-consent')} checked={!!form.delete_data_on_uninstall} onChange={(delete_data_on_uninstall) => change({ delete_data_on_uninstall })} />
				<p className="description">{__('Careful: this also deletes the consent log, which is your proof of consent.', 'augrafi-consent')}</p>
			</Group>

			<p>
				<button type="button" className="button button-primary" disabled={saving} onClick={save}>
					{__('Save advanced settings', 'augrafi-consent')}
				</button>
			</p>
			<Status status={status} />
		</div>
	);
}
