import { createElement, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { getServices, saveSettings, scanSite } from '../api';
import { CATEGORY_LABELS } from '../ui';
import type { StepProps, ToolsState } from './types';

interface Props extends StepProps {
	tools: ToolsState | null;
	setTools: (t: ToolsState) => void;
}

/** Run the scan and read the library. A scan that failed outright, or fetched nothing, leaves `scanOk` false. */
async function scan(): Promise<ToolsState> {
	const library = await getServices();
	let result = null;
	let scanOk = false;
	try {
		result = await scanSite();
		scanOk = !(result.errors.length > 0 && !result.services.length);
	} catch {
		result = null;
	}
	const ticked: Record<string, boolean> = {};
	for (const s of result?.services || []) {
		ticked[s.id] = true;
	}
	return { scan: result, scanOk, library, ticked, added: [] };
}

export function ToolsStep({ tools, setTools, onSettings, saver }: Props) {
	const [pick, setPick] = useState('');
	const [scanning, setScanning] = useState(!tools);

	const run = (): void => {
		setScanning(true);
		scan().then(
			(t) => {
				setTools(t);
				setScanning(false);
			},
			() => {
				setTools({ scan: null, scanOk: false, library: [], ticked: {}, added: [] });
				setScanning(false);
			}
		);
	};
	useEffect(() => {
		if (!tools) {
			run();
		}
	}, []);

	saver.current = async () => {
		// Without a trustworthy scan, leave the service list alone rather than hide everything.
		if (!tools || !tools.scanOk) {
			return;
		}
		const hidden = tools.library.filter((s) => !tools.ticked[s.id] && !isNecessaryFound(tools, s.id)).map((s) => s.id);
		onSettings(await saveSettings({ services_hidden: hidden }));
	};

	if (scanning || !tools) {
		return <p role="status">{__('Scanning your site for cookies and trackers. This can take a minute…', 'augrafi-consent')}</p>;
	}

	const found = tools.scan?.found || {};
	const cards = (tools.scan?.services || []).map((s) => ({ id: s.id, name: s.name, category: s.category, pages: (found[s.id] || []).length }));
	for (const id of tools.added) {
		const s = tools.library.find((x) => x.id === id);
		if (s && !cards.some((c) => c.id === id)) {
			cards.push({ id, name: s.name, category: s.effective_category, pages: 0 });
		}
	}
	const addable = tools.library.filter((s) => !cards.some((c) => c.id === s.id));

	const tick = (id: string, on: boolean): void => setTools({ ...tools, ticked: { ...tools.ticked, [id]: on } });
	const add = (): void => {
		if (pick) {
			setTools({ ...tools, added: [...tools.added, pick], ticked: { ...tools.ticked, [pick]: true } });
			setPick('');
		}
	};

	return (
		<div>
			{!tools.scanOk ? (
				<p className="notice notice-warning inline" role="alert">
					{__('We could not scan your site just now, so your list of tools stays as it is. You can try again or add tools by hand.', 'augrafi-consent')}
				</p>
			) : null}
			{tools.scanOk && tools.scan?.errors.length ? (
				<p className="notice notice-warning inline" role="status">
					{__('Some pages could not be scanned, so this list may be incomplete.', 'augrafi-consent')}
				</p>
			) : null}
			{tools.scanOk && !cards.length ? <p>{__('No tools that need consent were found.', 'augrafi-consent')}</p> : null}
			{cards.length ? <p>{__('Untick anything that is wrong. Visitors only see the tools that stay ticked. Tools we didn’t find stay blocked until a visitor accepts that category.', 'augrafi-consent')}</p> : null}
			<ul className="agc-cards">
				{cards.map((c) => (
					<li key={c.id} className="agc-card">
						{c.category === 'necessary' ? (
							<span className="agc-card__name">{c.name}</span>
						) : (
							<label>
								<input type="checkbox" checked={!!tools.ticked[c.id]} onChange={(e) => tick(c.id, e.target.checked)} /> <span className="agc-card__name">{c.name}</span>
							</label>
						)}{' '}
						<span className="agc-card__category">{CATEGORY_LABELS[c.category] || c.category}</span>
						{c.pages ? <span className="agc-card__pages"> {c.pages === 1 ? __('found on 1 page', 'augrafi-consent') : sprintf(__('found on %d pages', 'augrafi-consent'), c.pages)}</span> : null}
						{c.category === 'necessary' ? <span className="agc-card__always"> {__('Always on', 'augrafi-consent')}</span> : null}
					</li>
				))}
			</ul>
			<div className="agc-field">
				<label htmlFor="agc-add-tool">{__('Add a tool we didn’t find', 'augrafi-consent')}</label>
				<select id="agc-add-tool" value={pick} onChange={(e) => setPick(e.target.value)}>
					<option value="">{__('Choose…', 'augrafi-consent')}</option>
					{addable.map((s) => (
						<option key={s.id} value={s.id}>
							{s.name}
						</option>
					))}
				</select>{' '}
				<button type="button" className="button" disabled={!pick} onClick={add}>
					{__('Add tool', 'augrafi-consent')}
				</button>
			</div>
			<p>
				<button type="button" className="button" onClick={run}>
					{__('Scan again', 'augrafi-consent')}
				</button>
			</p>
		</div>
	);
}

/** A found service in the Necessary category is always on and never hidden. */
function isNecessaryFound(tools: ToolsState, id: string): boolean {
	return !!tools.scan?.services.some((s) => s.id === id && s.category === 'necessary');
}
