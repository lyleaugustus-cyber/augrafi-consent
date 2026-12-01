import { createElement, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { AdvancedPanel } from './Advanced/AdvancedPanel';
import { AgencyPanel } from './Agency/AgencyPanel';
import { claimAgency, getMe, type Me } from './api';
import { Dashboard } from './Dashboard/Dashboard';
import { LogPanel } from './Log/LogPanel';
import { StylePanel } from './Styler/StylePanel';
import { TextsPanel } from './Texts/TextsPanel';
import { errorText, Status, type StatusMessage } from './ui';
import { Wizard } from './Wizard/Wizard';

const TITLES: Record<string, string> = {
	dashboard: __('Dashboard', 'augrafi-consent'),
	wizard: __('Setup wizard', 'augrafi-consent'),
	style: __('Style', 'augrafi-consent'),
	text: __('Banner text', 'augrafi-consent'),
	log: __('Consent log', 'augrafi-consent'),
	advanced: __('Advanced', 'augrafi-consent'),
	agency: __('Agency', 'augrafi-consent'),
};

/** Advanced and Agency are for agency users, or for everyone while Agency mode is off (the server enforces it too). */
const agencyAllowed = (me: Me): boolean => me.agency || !me.agency_mode;

function screen(page: string, me: Me) {
	switch (page) {
		case 'wizard':
			return <Wizard me={me} />;
		case 'style':
			return <StylePanel me={me} />;
		case 'text':
			return <TextsPanel />;
		case 'log':
			return <LogPanel />;
		case 'advanced':
			return agencyAllowed(me) ? <AdvancedPanel /> : <p role="alert">{__('This screen is for the agency that set up the site.', 'augrafi-consent')}</p>;
		case 'agency':
			return agencyAllowed(me) ? <AgencyPanel me={me} /> : <p role="alert">{__('This screen is for the agency that set up the site.', 'augrafi-consent')}</p>;
		default:
			return <Dashboard me={me} />;
	}
}

export function AdminApp({ page }: { page: string }) {
	const [me, setMe] = useState<Me | null>(null);
	const [failed, setFailed] = useState(false);
	const [claimStatus, setClaimStatus] = useState<StatusMessage | null>(null);

	useEffect(() => {
		getMe().then(setMe, () => setFailed(true));
	}, []);

	const claim = async (): Promise<void> => {
		try {
			setMe(await claimAgency());
			setClaimStatus(null);
		} catch (e) {
			setClaimStatus({ kind: 'error', text: errorText(e, __('Agency control could not be claimed.', 'augrafi-consent')) });
		}
	};

	return (
		<div className="agc-app">
			<h1>{TITLES[page] || TITLES.dashboard}</h1>
			{failed ? <p role="alert">{__('Could not load the plugin data. Reload the page to try again.', 'augrafi-consent')}</p> : null}
			{!me && !failed ? <p>{__('Loading…', 'augrafi-consent')}</p> : null}
			{me && !me.agency && me.can_claim ? (
				<div className="notice notice-warning inline">
					<p>{__('No agency administrator is left on this site. You can take over agency control so the advanced settings stay manageable.', 'augrafi-consent')}</p>
					<p>
						<button type="button" className="button button-primary" onClick={claim}>
							{__('Claim agency control', 'augrafi-consent')}
						</button>
					</p>
					<Status status={claimStatus} />
				</div>
			) : null}
			{me ? screen(page, me) : null}
		</div>
	);
}
