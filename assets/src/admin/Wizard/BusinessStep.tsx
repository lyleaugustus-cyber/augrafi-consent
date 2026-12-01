import { createElement, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { createCookiePolicyPage, getPages, saveSettings, type PageOption } from '../api';
import { errorText, Status, TextField, type StatusMessage } from '../ui';
import type { StepProps } from './types';

export function BusinessStep({ settings, onSettings, saver }: StepProps) {
	const [company, setCompany] = useState(settings.company_name || '');
	const [email, setEmail] = useState(settings.contact_email || '');
	const [privacyId, setPrivacyId] = useState(String(settings.privacy_page_id || 0));
	const [pages, setPages] = useState<PageOption[]>([]);
	const [created, setCreated] = useState<{ id: number; edit_url: string } | null>(null);
	const [status, setStatus] = useState<StatusMessage | null>(null);

	useEffect(() => {
		getPages().then(setPages, () => {});
	}, []);

	saver.current = async () =>
		onSettings(await saveSettings({ company_name: company, contact_email: email, privacy_page_id: parseInt(privacyId, 10) || 0 }));

	const createPage = async (): Promise<void> => {
		setStatus(null);
		try {
			setCreated(await createCookiePolicyPage());
		} catch (e) {
			setStatus({ kind: 'error', text: errorText(e, __('The page could not be created.', 'augrafi-consent')) });
		}
	};

	return (
		<div>
			<TextField id="agc-company" label={__('Company name', 'augrafi-consent')} value={company} onChange={setCompany} />
			<TextField id="agc-email" label={__('Contact email', 'augrafi-consent')} type="email" value={email} onChange={setEmail} />
			<div className="agc-field">
				<label htmlFor="agc-privacy-page">{__('Privacy policy page', 'augrafi-consent')}</label>
				<select id="agc-privacy-page" value={privacyId} onChange={(e) => setPrivacyId(e.target.value)}>
					<option value="0">{__('None yet', 'augrafi-consent')}</option>
					{pages.map((p) => (
						<option key={p.id} value={String(p.id)}>
							{p.title.rendered}
						</option>
					))}
				</select>
			</div>
			<p>
				<button type="button" className="button" onClick={createPage}>
					{__('Create a Cookie Policy page', 'augrafi-consent')}
				</button>
			</p>
			<p className="description">{__('Makes a draft page with a list of the cookies and tools on your site. You can edit and publish it when you are ready.', 'augrafi-consent')}</p>
			{created ? (
				<p className="notice notice-success inline" role="status">
					{__('The draft page is ready.', 'augrafi-consent')}{' '}
					<a href={created.edit_url}>{__('Edit the Cookie Policy page', 'augrafi-consent')}</a>
				</p>
			) : null}
			<Status status={status} />
		</div>
	);
}
