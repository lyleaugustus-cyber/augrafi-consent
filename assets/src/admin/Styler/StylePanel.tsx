import { createElement, useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { canEditCustomCss, exportStyle, getPresets, getSettings, getStyle, importStyle, loadFrontendCss, matchSite, saveSettings, saveStyle, type Me, type Preset } from '../api';
import { Preview } from '../Preview/Preview';
import { CheckField, ColorField, Group, RadioGroup, RangeField } from './Controls';
import { contrastWarnings } from './contrast';
import { DEFAULT_STYLE, type Style, type StyleColors } from './style';

const LAYOUT_LABELS: Array<[Style['layout'], string]> = [
	['bar-bottom', __('Bar at bottom', 'augrafi-consent')],
	['bar-top', __('Bar at top', 'augrafi-consent')],
	['box-bl', __('Box bottom left', 'augrafi-consent')],
	['box-br', __('Box bottom right', 'augrafi-consent')],
	['box-tl', __('Box top left', 'augrafi-consent')],
	['box-tr', __('Box top right', 'augrafi-consent')],
	['popup', __('Popup', 'augrafi-consent')],
];

const FONTS: Array<[string, string]> = [
	['inherit', __('Same as my theme', 'augrafi-consent')],
	['system-ui, sans-serif', __('System sans-serif', 'augrafi-consent')],
	['Georgia, serif', __('Serif', 'augrafi-consent')],
	['Arial, Helvetica, sans-serif', __('Arial', 'augrafi-consent')],
	['ui-monospace, monospace', __('Monospace', 'augrafi-consent')],
];

const PAIR_NAMES: Record<string, string> = {
	'text/bg': __('text on background', 'augrafi-consent'),
	'link/bg': __('link on background', 'augrafi-consent'),
	'primary_text/primary_bg': __('main button text on its background', 'augrafi-consent'),
	'secondary_text/secondary_bg': __('Preferences button text on its background', 'augrafi-consent'),
};

/** Inline warning for one colour pair, shown right under the fields that make it up. */
function Contrast({ pair, colors }: { pair: string; colors: StyleColors }) {
	const hit = contrastWarnings(colors).find((w) => w.pair === pair);
	if (!hit) {
		return null;
	}
	return (
		<p className="agc-contrast notice notice-warning inline" role="status">
			{sprintf(__('Low contrast: %1$s is %2$s:1. WCAG AA needs at least 4.5:1.', 'augrafi-consent'), PAIR_NAMES[pair], String(hit.ratio))}
		</p>
	);
}

interface Behaviour {
	consent_months: number;
	floating_button: boolean;
}

interface Props {
	me: Me;
}

export function StylePanel({ me }: Props) {
	const [style, setStyle] = useState<Style>(DEFAULT_STYLE);
	const [loaded, setLoaded] = useState(false);
	const [presets, setPresets] = useState<Record<string, Preset>>({});
	const [texts, setTexts] = useState<Record<string, string>>({});
	// Behaviour lives in the settings, not the style; it is saved with the same button.
	const [behaviour, setBehaviour] = useState<Behaviour | null>(null);
	const [savedBehaviour, setSavedBehaviour] = useState<Behaviour | null>(null);
	const [css, setCss] = useState('');
	const [loadError, setLoadError] = useState('');
	const [cssError, setCssError] = useState('');
	const [logoUrl, setLogoUrl] = useState(window.agcAdmin?.logoUrl || '');
	const [status, setStatus] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
	const [saving, setSaving] = useState(false);
	const [exported, setExported] = useState('');
	const [importText, setImportText] = useState('');
	const customCss = canEditCustomCss(me);

	const load = (): void => {
		setLoadError('');
		getStyle().then(
			(s) => {
				setStyle({ ...DEFAULT_STYLE, ...s, colors: { ...DEFAULT_STYLE.colors, ...s.colors } });
				setLoaded(true);
			},
			() => setLoadError(__('Could not load your saved style.', 'augrafi-consent'))
		);
		getPresets().then(setPresets, () => {});
		getSettings().then(
			(s) => {
				if (s.texts) {
					setTexts(s.texts);
				}
				if (typeof s.consent_months === 'number' && typeof s.floating_button === 'boolean') {
					const b = { consent_months: s.consent_months, floating_button: s.floating_button };
					setBehaviour(b);
					setSavedBehaviour(b);
				}
			},
			() => {}
		);
		loadFrontendCss().then(setCss, () => setCssError(__('The preview styles could not be loaded, so the preview will look unstyled.', 'augrafi-consent')));
	};
	useEffect(load, []);

	const patch = (p: Partial<Style>): void => {
		setStyle((s) => ({ ...s, ...p }));
		setStatus(null);
	};
	const setColor = (key: keyof StyleColors) => (hex: string): void => { setStyle((s) => ({ ...s, colors: { ...s.colors, [key]: hex } })); setStatus(null); };

	const applyPreset = (preset: Preset): void => {
		// A preset restyles; the site's own logo and custom CSS stay.
		setStyle((s) => ({ ...preset.style, colors: { ...preset.style.colors }, logo_id: s.logo_id, logo_size: s.logo_size, custom_css: s.custom_css }));
		setStatus(null);
	};

	const doMatch = async (): Promise<void> => {
		const none = __("Couldn't find your site's colours \u2014 pick them manually", 'augrafi-consent');
		try {
			const found = await matchSite();
			if (found.source === 'none' || !found.matched) {
				setStatus({ kind: 'error', text: none });
				return;
			}
			// Unsaved: merged into the editor like a preset, so the admin can review and then save.
			setStyle((s) => ({
				...s,
				...(found.style.font_family ? { font_family: found.style.font_family } : {}),
				colors: { ...s.colors, ...found.style.colors },
			}));
			const source = found.source === 'divi5' ? 'Divi 5' : 'theme.json';
			setStatus({ kind: 'ok', text: sprintf(__('Matched %1$d colours from %2$s', 'augrafi-consent'), found.matched, source) });
		} catch {
			setStatus({ kind: 'error', text: none });
		}
	};

	const save = async (): Promise<void> => {
		setSaving(true);
		const payload: Partial<Style> = { ...style };
		if (!customCss) {
			delete payload.custom_css;
		}
		try {
			const saved = await saveStyle(payload);
			setStyle((s) => ({ ...s, ...saved, colors: { ...s.colors, ...saved.colors } }));
			if (behaviour && savedBehaviour && (behaviour.consent_months !== savedBehaviour.consent_months || behaviour.floating_button !== savedBehaviour.floating_button)) {
				const view = await saveSettings({ consent_months: behaviour.consent_months, floating_button: behaviour.floating_button });
				const b = { consent_months: view.consent_months ?? behaviour.consent_months, floating_button: view.floating_button ?? behaviour.floating_button };
				setBehaviour(b);
				setSavedBehaviour(b);
			}
			setStatus({ kind: 'ok', text: __('Style saved.', 'augrafi-consent') });
		} catch (e) {
			setStatus({ kind: 'error', text: (e as { message?: string }).message || __('Could not save the style.', 'augrafi-consent') });
		}
		setSaving(false);
	};

	const doExport = async (): Promise<void> => {
		try {
			setExported(await exportStyle());
		} catch (e) {
			setStatus({ kind: 'error', text: (e as { message?: string }).message || __('Could not export.', 'augrafi-consent') });
		}
	};

	const doImport = async (): Promise<void> => {
		try {
			const s = await importStyle(importText);
			setStyle({ ...DEFAULT_STYLE, ...s, colors: { ...DEFAULT_STYLE.colors, ...s.colors } });
			setStatus({ kind: 'ok', text: __('Style imported and saved.', 'augrafi-consent') });
		} catch (e) {
			setStatus({ kind: 'error', text: (e as { message?: string }).message || __('This is not a valid style export.', 'augrafi-consent') });
		}
	};

	const chooseLogo = (): void => {
		const frame = window.wp?.media?.({ title: __('Choose a logo', 'augrafi-consent'), multiple: false, library: { type: 'image' } });
		if (!frame) {
			return;
		}
		frame.on('select', () => {
			const att = frame.state().get('selection').first().toJSON();
			setLogoUrl(att.url);
			patch({ logo_id: att.id });
		});
		frame.open();
	};

	const previewStyle = useMemo(() => style, [style]);
	const hasMedia = !!window.wp?.media;
	const c = style.colors;

	const retry = (): void => {
		setCssError('');
		load();
	};

	return (
		<div className="agc-styler">
			{loadError || cssError ? (
				<div className="notice notice-error inline agc-load-error" role="alert">
					<p>{loadError || cssError}</p>
					<p>
						<button type="button" className="button" onClick={retry}>
							{__('Try again', 'augrafi-consent')}
						</button>
					</p>
				</div>
			) : null}
			<div className="agc-styler__controls">
				<Group title={__('Layout', 'augrafi-consent')}>
					<RadioGroup legend={__('Position', 'augrafi-consent')} name="layout" value={style.layout} options={LAYOUT_LABELS} onChange={(layout) => patch({ layout })} />
					<RangeField id="agc-range-box-width" label={__('Box width', 'augrafi-consent')} unit="px" min={280} max={600} value={style.box_width} onChange={(box_width) => patch({ box_width })} />
				</Group>

				<Group title={__('Colours', 'augrafi-consent')}>
					<ColorField id="agc-color-bg" label={__('Background', 'augrafi-consent')} value={c.bg} onChange={setColor('bg')} />
					<ColorField id="agc-color-text" label={__('Text', 'augrafi-consent')} value={c.text} onChange={setColor('text')} />
					<Contrast pair="text/bg" colors={c} />
					<ColorField id="agc-color-link" label={__('Link', 'augrafi-consent')} value={c.link} onChange={setColor('link')} />
					<Contrast pair="link/bg" colors={c} />
					<ColorField id="agc-color-primary-bg" label={__('Primary button background', 'augrafi-consent')} value={c.primary_bg} onChange={setColor('primary_bg')} />
					<ColorField id="agc-color-primary-text" label={__('Primary button text', 'augrafi-consent')} value={c.primary_text} onChange={setColor('primary_text')} />
					<Contrast pair="primary_text/primary_bg" colors={c} />
					<ColorField id="agc-color-secondary-bg" label={__('Secondary button background', 'augrafi-consent')} value={c.secondary_bg} onChange={setColor('secondary_bg')} />
					<ColorField id="agc-color-secondary-text" label={__('Secondary button text', 'augrafi-consent')} value={c.secondary_text} onChange={setColor('secondary_text')} />
					<Contrast pair="secondary_text/secondary_bg" colors={c} />
					<ColorField id="agc-color-secondary-border" label={__('Secondary button border', 'augrafi-consent')} value={c.secondary_border} onChange={setColor('secondary_border')} />
					<ColorField id="agc-color-toggle-on" label={__('Switch when on', 'augrafi-consent')} value={c.toggle_on} onChange={setColor('toggle_on')} />
					<ColorField id="agc-color-overlay" label={__('Overlay', 'augrafi-consent')} value={c.overlay} onChange={setColor('overlay')} />
					<RangeField id="agc-range-overlay-opacity" label={__('Overlay opacity', 'augrafi-consent')} min={0} max={0.9} step={0.05} value={style.overlay_opacity} onChange={(overlay_opacity) => patch({ overlay_opacity })} />
				</Group>

				<Group title={__('Typography', 'augrafi-consent')}>
					<div className="agc-field">
						<label htmlFor="agc-font">{__('Font', 'augrafi-consent')}</label>
						<select id="agc-font" value={style.font_family} onChange={(e) => patch({ font_family: e.target.value })}>
							{FONTS.some(([v]) => v === style.font_family) ? null : <option value={style.font_family}>{style.font_family}</option>}
							{FONTS.map(([v, l]) => (
								<option key={v} value={v}>
									{l}
								</option>
							))}
						</select>
					</div>
					<RangeField id="agc-range-font-size" label={__('Font size', 'augrafi-consent')} unit="px" min={12} max={20} value={style.font_size} onChange={(font_size) => patch({ font_size })} />
				</Group>

				<Group title={__('Shape', 'augrafi-consent')}>
					<RangeField id="agc-range-radius-banner" label={__('Banner corner radius', 'augrafi-consent')} unit="px" min={0} max={32} value={style.radius_banner} onChange={(radius_banner) => patch({ radius_banner })} />
					<RangeField id="agc-range-radius-button" label={__('Button corner radius', 'augrafi-consent')} unit="px" min={0} max={32} value={style.radius_button} onChange={(radius_button) => patch({ radius_button })} />
					<RangeField id="agc-range-border-width" label={__('Border width', 'augrafi-consent')} unit="px" min={0} max={4} value={style.border_width} onChange={(border_width) => patch({ border_width })} />
					<RangeField id="agc-range-shadow" label={__('Shadow', 'augrafi-consent')} min={0} max={3} value={style.shadow} onChange={(shadow) => patch({ shadow })} />
				</Group>

				<Group title={__('Buttons', 'augrafi-consent')}>
					<RadioGroup
						legend={__('Button style', 'augrafi-consent')}
						name="button_preset"
						value={style.button_preset}
						options={[
							['solid', __('Solid', 'augrafi-consent')],
							['outline', __('Outline', 'augrafi-consent')],
							['pill', __('Pill', 'augrafi-consent')],
						]}
						onChange={(button_preset) => patch({ button_preset })}
					/>
					<RadioGroup
						legend={__('Button order', 'augrafi-consent')}
						name="button_order"
						value={style.button_order}
						options={[
							['reject-accept', __('Reject, then Accept', 'augrafi-consent')],
							['accept-reject', __('Accept, then Reject', 'augrafi-consent')],
						]}
						onChange={(button_order) => patch({ button_order })}
					/>
					<CheckField label={__('Show Preferences as a text link', 'augrafi-consent')} checked={style.preferences_as_link} onChange={(preferences_as_link) => patch({ preferences_as_link })} />
					<p className="description">{__('Accept and Reject always look identical, and Reject is always shown.', 'augrafi-consent')}</p>
				</Group>

				<Group title={__('Logo', 'augrafi-consent')}>
					{hasMedia ? (
						<p>
							<button type="button" className="button" onClick={chooseLogo}>
								{style.logo_id ? __('Change logo', 'augrafi-consent') : __('Choose logo', 'augrafi-consent')}
							</button>{' '}
							{style.logo_id ? (
								<button
									type="button"
									className="button-link"
									onClick={() => {
										setLogoUrl('');
										patch({ logo_id: 0 });
									}}
								>
									{__('Remove logo', 'augrafi-consent')}
								</button>
							) : null}
						</p>
					) : null}
					<RangeField id="agc-range-logo-size" label={__('Logo size', 'augrafi-consent')} unit="px" min={16} max={96} value={style.logo_size} onChange={(logo_size) => patch({ logo_size })} />
				</Group>

				<Group title={__('Floating button', 'augrafi-consent')}>
					<RadioGroup
						legend={__('Icon', 'augrafi-consent')}
						name="floating_icon"
						value={style.floating_icon}
						options={[
							['cookie', __('Cookie', 'augrafi-consent')],
							['shield', __('Shield', 'augrafi-consent')],
							['gear', __('Gear', 'augrafi-consent')],
						]}
						onChange={(floating_icon) => patch({ floating_icon })}
					/>
					<RadioGroup
						legend={__('Corner', 'augrafi-consent')}
						name="floating_position"
						value={style.floating_position}
						options={[
							['bl', __('Bottom left', 'augrafi-consent')],
							['br', __('Bottom right', 'augrafi-consent')],
						]}
						onChange={(floating_position) => patch({ floating_position })}
					/>
				</Group>

				{behaviour ? (
					<Group title={__('Behaviour', 'augrafi-consent')}>
						<RangeField
							id="agc-range-consent-months"
							label={__('Consent lasts for', 'augrafi-consent')}
							unit={__('months', 'augrafi-consent')}
							min={1}
							max={12}
							value={behaviour.consent_months}
							onChange={(consent_months) => {
								setBehaviour((b) => (b ? { ...b, consent_months } : b));
								setStatus(null);
							}}
						/>
						<p className="description">{__('After this time the banner asks again. Twelve months is the usual maximum.', 'augrafi-consent')}</p>
						<CheckField
							label={__('Show the floating cookie settings button after a choice', 'augrafi-consent')}
							checked={behaviour.floating_button}
							onChange={(floating_button) => {
								setBehaviour((b) => (b ? { ...b, floating_button } : b));
								setStatus(null);
							}}
						/>
						<p className="description">{__('Visitors use it to change their mind. If you turn it off, link to the preferences from your footer or Cookie Policy page.', 'augrafi-consent')}</p>
					</Group>
				) : null}

				<Group title={__('Presets', 'augrafi-consent')}>
					<div className="agc-presets">
						{Object.keys(presets).map((slug) => (
							<button key={slug} type="button" className="button" onClick={() => applyPreset(presets[slug])}>
								{presets[slug].label}
							</button>
						))}
					</div>
					<p>
						<button type="button" className="button" onClick={doMatch}>
							{__('Match my site', 'augrafi-consent')}
						</button>
					</p>
					<p className="description">{__('A preset changes the look only. Your logo and custom CSS stay.', 'augrafi-consent')}</p>
				</Group>

				<Group title={__('Import and export', 'augrafi-consent')}>
					<p>
						<button type="button" className="button" onClick={doExport}>
							{__('Export style', 'augrafi-consent')}
						</button>
					</p>
					{exported ? <textarea readOnly aria-label={__('Exported style JSON', 'augrafi-consent')} className="large-text code" rows={6} value={exported} onFocus={(e) => e.target.select()} /> : null}
					<label htmlFor="agc-import">{__('Paste style JSON', 'augrafi-consent')}</label>
					<textarea id="agc-import" className="large-text code" rows={4} value={importText} onChange={(e) => setImportText(e.target.value)} />
					<p>
						<button type="button" className="button" disabled={!importText.trim()} onClick={doImport}>
							{__('Import', 'augrafi-consent')}
						</button>
					</p>
				</Group>

				{customCss ? (
					<Group title={__('Custom CSS', 'augrafi-consent')}>
						<label htmlFor="agc-custom-css">{__('Custom CSS', 'augrafi-consent')}</label>
						<textarea id="agc-custom-css" className="large-text code" rows={6} value={style.custom_css || ''} onChange={(e) => patch({ custom_css: e.target.value })} />
					</Group>
				) : null}

				<p className="submit">
					<button type="button" className="button button-primary" disabled={!loaded || saving} onClick={save}>
						{__('Save changes', 'augrafi-consent')}
					</button>
				</p>
				{status ? (
					<div className={'notice inline notice-' + (status.kind === 'ok' ? 'success' : 'error')} role={status.kind === 'ok' ? 'status' : 'alert'}>
						<p>{status.text}</p>
					</div>
				) : null}
			</div>
			<div className="agc-styler__preview">
				<Preview style={previewStyle} frontendCss={css} texts={texts} logoUrl={logoUrl} />
			</div>
		</div>
	);
}
