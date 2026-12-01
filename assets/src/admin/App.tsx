import { createElement, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { getMe, type Me } from './api';
import { ComingSoon } from './ComingSoon';
import { StylePanel } from './Styler/StylePanel';

const TITLES: Record<string, string> = {
	dashboard: __('Dashboard', 'augrafi-consent'),
	wizard: __('Setup wizard', 'augrafi-consent'),
	style: __('Style', 'augrafi-consent'),
	text: __('Banner text', 'augrafi-consent'),
	log: __('Consent log', 'augrafi-consent'),
	advanced: __('Advanced', 'augrafi-consent'),
	agency: __('Agency', 'augrafi-consent'),
};

export function AdminApp({ page }: { page: string }) {
	const [me, setMe] = useState<Me | null>(null);
	const [failed, setFailed] = useState(false);

	useEffect(() => {
		getMe().then(setMe, () => setFailed(true));
	}, []);

	return (
		<div className="agc-app">
			<h1>{TITLES[page] || TITLES.dashboard}</h1>
			{failed ? <p role="alert">{__('Could not load the plugin data. Reload the page to try again.', 'augrafi-consent')}</p> : null}
			{!me && !failed ? <p>{__('Loading…', 'augrafi-consent')}</p> : null}
			{me ? page === 'style' ? <StylePanel me={me} /> : <ComingSoon /> : null}
		</div>
	);
}
