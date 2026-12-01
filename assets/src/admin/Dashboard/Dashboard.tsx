import { createElement, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { bumpPolicy, getLogCounts, pageUrl, saveSettings, scanSite, type Me } from '../api';
import { errorText, Loading, Status, useSettings, type StatusMessage } from '../ui';

const COUNT_LABELS: Array<[string, string]> = [
	['accept_all', __('Accepted all', 'augrafi-consent')],
	['reject_all', __('Rejected all', 'augrafi-consent')],
	['custom', __('Chose for themselves', 'augrafi-consent')],
	['gpc', __('Sent a privacy signal', 'augrafi-consent')],
	['embed_placeholder', __('Allowed an embed', 'augrafi-consent')],
];

const day = (d: Date): string => d.toISOString().slice(0, 10);

export function Dashboard({ me }: { me: Me }) {
	const { settings, setSettings, error, reload } = useSettings();
	const [counts, setCounts] = useState<Record<string, number> | null>(null);
	const [countsFailed, setCountsFailed] = useState(false);
	const [status, setStatus] = useState<StatusMessage | null>(null);
	const [scanStatus, setScanStatus] = useState<StatusMessage | null>(null);
	const [scanning, setScanning] = useState(false);

	useEffect(() => {
		const to = new Date();
		const from = new Date(to.getTime() - 29 * 86400000);
		getLogCounts(day(from), day(to)).then(setCounts, () => setCountsFailed(true));
	}, []);

	if (!settings) {
		return <Loading error={error} reload={reload} />;
	}

	const toggle = async (enabled: boolean): Promise<void> => {
		setStatus(null);
		try {
			setSettings(await saveSettings({ enabled }));
		} catch (e) {
			setStatus({ kind: 'error', text: errorText(e, __('Could not change the banner.', 'augrafi-consent')) });
		}
	};

	const askAgain = async (): Promise<void> => {
		if (!window.confirm(__('Every visitor will be asked for their cookie choices again. Continue?', 'augrafi-consent'))) {
			return;
		}
		setStatus(null);
		try {
			const { policy_version } = await bumpPolicy();
			setSettings({ ...settings, policy_version });
			setStatus({ kind: 'ok', text: __('Everyone will be asked again.', 'augrafi-consent') });
		} catch (e) {
			setStatus({ kind: 'error', text: errorText(e, __('Could not update the policy version.', 'augrafi-consent')) });
		}
	};

	const rescan = async (): Promise<void> => {
		setScanning(true);
		setScanStatus(null);
		try {
			const result = await scanSite();
			const names = result.services.map((s) => s.name).join(', ');
			setScanStatus({
				kind: result.errors.length && !result.services.length ? 'error' : 'ok',
				text: result.errors.length && !result.services.length
					? __('Could not scan your site. Try again in a moment.', 'augrafi-consent')
					: sprintf(__('Found %1$d tools: %2$s', 'augrafi-consent'), result.services.length, names || '-'),
			});
		} catch (e) {
			setScanStatus({ kind: 'error', text: errorText(e, __('Could not scan your site.', 'augrafi-consent')) });
		}
		setScanning(false);
	};

	const on = !!settings.enabled;
	return (
		<div className="agc-dashboard">
			{!settings.wizard_done ? (
				<div className="notice notice-info inline">
					<p>
						{__('Your cookie banner is not set up yet.', 'augrafi-consent')}{' '}
						<a className="button button-primary" href={pageUrl('wizard')}>
							{__('Start setup', 'augrafi-consent')}
						</a>
					</p>
				</div>
			) : null}

			{me.conflicts.map((name) => (
				<div key={name} className="notice notice-warning inline" role="alert">
					<p>{sprintf(__('%s is also active. Deactivate %s to avoid double banners.', 'augrafi-consent'), name, name)}</p>
				</div>
			))}

			<section className="agc-group postbox">
				<h2 className="hndle">{__('Status', 'augrafi-consent')}</h2>
				<div className="inside">
					<p>{on ? __('The banner is on and visitors can see it.', 'augrafi-consent') : __('The banner is off. Visitors do not see it.', 'augrafi-consent')}</p>
					<div className="agc-field">
						<label>
							<input type="checkbox" checked={on} onChange={(e) => toggle(e.target.checked)} /> {__('Show the cookie banner', 'augrafi-consent')}
						</label>
					</div>
					{settings.wizard_done ? (
						<p>
							<a href={pageUrl('wizard')}>{__('Run the setup wizard again', 'augrafi-consent')}</a>
						</p>
					) : null}
				</div>
			</section>

			<section className="agc-group postbox">
				<h2 className="hndle">{__('Last 30 days', 'augrafi-consent')}</h2>
				<div className="inside">
					{counts ? (
						<dl className="agc-counts">
							{COUNT_LABELS.map(([key, label]) => (
								<div key={key}>
									<dt>{label}</dt>
									<dd>{counts[key] ?? 0}</dd>
								</div>
							))}
						</dl>
					) : countsFailed ? (
						<p role="alert">{__('Could not load the consent counts.', 'augrafi-consent')}</p>
					) : (
						<p>{__('Loading…', 'augrafi-consent')}</p>
					)}
					<p>
						<a href={pageUrl('log')}>{__('See the consent log', 'augrafi-consent')}</a>
					</p>
				</div>
			</section>

			<section className="agc-group postbox">
				<h2 className="hndle">{__('Your tools', 'augrafi-consent')}</h2>
				<div className="inside">
					<p>{__('Check your site for trackers and embeds that need consent.', 'augrafi-consent')}</p>
					<p>
						<button type="button" className="button" disabled={scanning} onClick={rescan}>
							{__('Re-scan your site', 'augrafi-consent')}
						</button>
					</p>
					<Status status={scanStatus} />
				</div>
			</section>

			<section className="agc-group postbox">
				<h2 className="hndle">{__('Ask everyone again', 'augrafi-consent')}</h2>
				<div className="inside">
					<p>{sprintf(__('Policy version: %d', 'augrafi-consent'), settings.policy_version ?? 1)}</p>
					<p className="description">{__('Use this after you change what your site does with cookies. Every visitor sees the banner again.', 'augrafi-consent')}</p>
					<p>
						<button type="button" className="button" onClick={askAgain}>
							{__('Ask everyone again', 'augrafi-consent')}
						</button>
					</p>
				</div>
			</section>
			<Status status={status} />
		</div>
	);
}
