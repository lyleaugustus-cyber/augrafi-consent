import { createElement, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { getPresets, getStyle, matchSite, pageUrl, saveStyle, type Preset } from '../api';
import { RadioGroup } from '../Styler/Controls';
import { DEFAULT_STYLE, type Style } from '../Styler/style';
import { Status, type StatusMessage } from '../ui';
import type { StepProps } from './types';

const LAYOUTS: Array<[Style['layout'], string]> = [
	['bar-bottom', __('Bar at bottom', 'augrafi-consent')],
	['box-bl', __('Box bottom left', 'augrafi-consent')],
	['popup', __('Centre popup', 'augrafi-consent')],
];

/** A compact version of the Style page: layout, "Match my site" and presets. The full panel has the rest. */
export function LookStep({ saver }: StepProps) {
	const [style, setStyle] = useState<Style>(DEFAULT_STYLE);
	const [dirty, setDirty] = useState(false);
	const [presets, setPresets] = useState<Record<string, Preset>>({});
	const [status, setStatus] = useState<StatusMessage | null>(null);

	useEffect(() => {
		getStyle().then((s) => setStyle({ ...DEFAULT_STYLE, ...s, colors: { ...DEFAULT_STYLE.colors, ...s.colors } }), () => setStatus({ kind: 'error', text: __('Could not load your saved style.', 'augrafi-consent') }));
		getPresets().then(setPresets, () => {});
	}, []);

	const change = (fn: (s: Style) => Style): void => {
		setStyle(fn);
		setDirty(true);
		setStatus(null);
	};

	saver.current = async () => {
		if (!dirty) {
			return;
		}
		const payload: Partial<Style> = { ...style };
		delete payload.custom_css; // Custom CSS is the agency's; never part of the wizard.
		await saveStyle(payload);
	};

	const doMatch = async (): Promise<void> => {
		const none = __("Couldn't find your site's colours — pick them manually", 'augrafi-consent');
		try {
			const found = await matchSite();
			if (found.source === 'none' || !found.matched) {
				setStatus({ kind: 'error', text: none });
				return;
			}
			change((s) => ({ ...s, ...(found.style.font_family ? { font_family: found.style.font_family } : {}), colors: { ...s.colors, ...found.style.colors } }));
			setStatus({ kind: 'ok', text: sprintf(__('Matched %1$d colours from %2$s', 'augrafi-consent'), found.matched, found.source === 'divi5' ? 'Divi 5' : 'theme.json') });
		} catch {
			setStatus({ kind: 'error', text: none });
		}
	};

	return (
		<div>
			<RadioGroup legend={__('Layout', 'augrafi-consent')} name="wizard-layout" value={style.layout} options={LAYOUTS} onChange={(layout) => change((s) => ({ ...s, layout }))} />
			<p>
				<button type="button" className="button" onClick={doMatch}>
					{__('Match my site', 'augrafi-consent')}
				</button>
			</p>
			<Status status={status} />
			{Object.keys(presets).length ? (
				<div>
					<p>{__('Or start from a look:', 'augrafi-consent')}</p>
					<div className="agc-presets">
						{Object.keys(presets).map((slug) => (
							<button key={slug} type="button" className="button" onClick={() => change((s) => ({ ...presets[slug].style, colors: { ...presets[slug].style.colors }, logo_id: s.logo_id, logo_size: s.logo_size, custom_css: s.custom_css }))}>
								{presets[slug].label}
							</button>
						))}
					</div>
				</div>
			) : null}
			<p>
				<a href={pageUrl('style')}>{__('Open the full style page for every colour and option', 'augrafi-consent')}</a>
			</p>
		</div>
	);
}
