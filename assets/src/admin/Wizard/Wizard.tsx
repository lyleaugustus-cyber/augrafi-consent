import { createElement, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { pageUrl, saveSettings, type Me } from '../api';
import { errorText, Loading, Status, useSettings, type StatusMessage } from '../ui';
import { BusinessStep } from './BusinessStep';
import { LookStep } from './LookStep';
import { ToolsStep } from './ToolsStep';
import type { StepProps, ToolsState } from './types';
import { VisitorsStep } from './VisitorsStep';

const TITLES = [
	__('Welcome', 'augrafi-consent'),
	__('Your visitors', 'augrafi-consent'),
	__('Your business', 'augrafi-consent'),
	__('Your tools', 'augrafi-consent'),
	__('Your look', 'augrafi-consent'),
	__('Done', 'augrafi-consent'),
];
const LAST = TITLES.length - 1;

export function Wizard({ me }: { me: Me }) {
	const { settings, setSettings, error, reload } = useSettings();
	const [step, setStep] = useState(0);
	const [busy, setBusy] = useState(false);
	const [status, setStatus] = useState<StatusMessage | null>(null);
	const [finished, setFinished] = useState(false);
	const [tools, setTools] = useState<ToolsState | null>(null);
	const saver = useRef<(() => Promise<void>) | null>(null);
	const heading = useRef<HTMLHeadingElement | null>(null);
	const moved = useRef(false);

	// Keyboard and screen reader users land on the new step's heading.
	useEffect(() => {
		if (moved.current) {
			heading.current?.focus();
		}
	}, [step]);

	if (!settings) {
		return <Loading error={error} reload={reload} />;
	}

	const go = async (delta: number): Promise<void> => {
		setStatus(null);
		if (delta > 0 && saver.current) {
			setBusy(true);
			try {
				await saver.current();
			} catch (e) {
				setStatus({ kind: 'error', text: errorText(e, __('Could not save this step. Try again.', 'augrafi-consent')) });
				setBusy(false);
				return;
			}
			setBusy(false);
		}
		saver.current = null;
		moved.current = true;
		setStep(step + delta);
	};

	const finish = async (): Promise<void> => {
		setBusy(true);
		setStatus(null);
		try {
			setSettings(await saveSettings({ wizard_done: true, enabled: true }));
			setFinished(true);
		} catch (e) {
			setStatus({ kind: 'error', text: errorText(e, __('Could not finish the setup.', 'augrafi-consent')) });
		}
		setBusy(false);
	};

	const props: StepProps = { me, settings, onSettings: setSettings, saver };
	let body;
	switch (step) {
		case 0:
			body = <p>{__('This quick setup gets your cookie banner ready in a few minutes. We will ask where your visitors are, a few details about your business, check which tools your site uses, and pick a look. The banner stays off until you finish.', 'augrafi-consent')}</p>;
			break;
		case 1:
			body = <VisitorsStep {...props} />;
			break;
		case 2:
			body = <BusinessStep {...props} />;
			break;
		case 3:
			body = <ToolsStep {...props} tools={tools} setTools={setTools} />;
			break;
		case 4:
			body = <LookStep {...props} />;
			break;
		default:
			body = finished ? (
				<div>
					<p className="notice notice-success inline" role="status">
						{__('All done. The cookie banner is now on.', 'augrafi-consent')}
					</p>
					<ul>
						<li>
							<a href={pageUrl('style')}>{__('Style the banner', 'augrafi-consent')}</a>
						</li>
						<li>
							<a href={pageUrl('log')}>{__('Consent log', 'augrafi-consent')}</a>
						</li>
					</ul>
				</div>
			) : (
				<p>{__('That is everything. Turn the banner on when you are ready; you can change anything later.', 'augrafi-consent')}</p>
			);
	}

	return (
		<div className="agc-wizard">
			<h2 ref={heading} tabIndex={-1}>
				{sprintf(__('Step %1$d of %2$d', 'augrafi-consent'), step + 1, TITLES.length)}: {TITLES[step]}
			</h2>
			{body}
			<Status status={status} />
			<p className="agc-wizard__nav">
				{step > 0 && !finished ? (
					<button type="button" className="button" disabled={busy} onClick={() => go(-1)}>
						{__('Back', 'augrafi-consent')}
					</button>
				) : null}{' '}
				{step < LAST ? (
					<button type="button" className="button button-primary" disabled={busy} onClick={() => go(1)}>
						{__('Next', 'augrafi-consent')}
					</button>
				) : !finished ? (
					<button type="button" className="button button-primary" disabled={busy} onClick={finish}>
						{__('Finish and turn the banner on', 'augrafi-consent')}
					</button>
				) : null}
			</p>
		</div>
	);
}
