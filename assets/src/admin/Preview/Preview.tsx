import { createElement, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { mountBanner } from '../../frontend/banner';
import { mountFloating } from '../../frontend/floating';
import { openModal } from '../../frontend/modal';
import { mountPlaceholders } from '../../frontend/placeholder';
import { toCss } from '../Styler/toCss';
import type { Style } from '../Styler/style';
import { previewConfig } from './previewConfig';

type Tab = 'banner' | 'preferences' | 'placeholder' | 'floating';
type Width = 'desktop' | 'mobile';

interface Props {
	style: Style;
	/** Text of the built front-end stylesheet. */
	frontendCss: string;
	texts?: Record<string, string>;
	logoUrl?: string;
}

const noop = (): void => {};

/**
 * Run a front-end module that appends to document.body, then move what it added into
 * `stage`. The page's focus is put back so a popup layout cannot steal it from the control being edited.
 */
function mountInto(stage: HTMLElement, run: () => void): void {
	const focused = document.activeElement as HTMLElement | null;
	const before = new Set(Array.from(document.body.children));
	run();
	Array.from(document.body.children)
		.filter((n) => !before.has(n))
		.forEach((n) => stage.appendChild(n));
	if (focused && focused !== document.body && focused.isConnected) {
		focused.focus();
	}
}

/**
 * Live preview. The real front-end modules render into a shadow root, styled with the
 * built front-end CSS plus toCss(style). Callbacks are dummies: nothing is stored or logged.
 */
export function Preview({ style, frontendCss, texts = {}, logoUrl = '' }: Props) {
	const [tab, setTab] = useState<Tab>('banner');
	const [width, setWidth] = useState<Width>('desktop');
	const [run, setRun] = useState(0);
	const host = useRef<HTMLDivElement>(null);
	const css = useMemo(() => toCss(style), [style]);

	useEffect(() => {
		const el = host.current;
		if (!el) {
			return;
		}
		const root = el.shadowRoot || el.attachShadow({ mode: 'open' });
		root.innerHTML = '';

		const sheet = document.createElement('style');
		sheet.textContent = frontendCss + '\n' + css;
		const page = document.createElement('style');
		// A transform makes position:fixed children lay out inside the stage instead of the browser window.
		page.textContent = ':host{display:block}.stage{position:relative;min-height:420px;overflow:hidden;transform:translateZ(0);background:#f0f0f1;color:#1f2937;font-family:system-ui,sans-serif}.stage .sample{padding:24px}.stage .sample h3{margin:0 0 8px}';
		const stage = document.createElement('div');
		stage.className = 'stage';
		const sample = document.createElement('div');
		sample.className = 'sample';
		sample.innerHTML = '<h3></h3><p></p>';
		(sample.firstChild as HTMLElement).textContent = __('Your page', 'augrafi-consent');
		(sample.lastChild as HTMLElement).textContent = __('This is how the banner sits on top of your site.', 'augrafi-consent');
		stage.appendChild(sample);
		root.append(sheet, page, stage);

		const cfg = previewConfig(style, texts, logoUrl);
		const toPrefs = (): void => setTab('preferences');

		if (tab === 'banner') {
			mountInto(stage, () => mountBanner(cfg, noop, toPrefs));
		} else if (tab === 'preferences') {
			mountInto(stage, () => openModal(cfg, null, noop));
		} else if (tab === 'placeholder') {
			const holder = document.createElement('div');
			holder.innerHTML = '<iframe class="agc-blocked" data-agc-service="youtube" data-agc-src="about:blank" width="560" height="315" title=""></iframe>';
			document.body.appendChild(holder);
			mountInto(stage, () => mountPlaceholders(cfg, () => false, noop));
			// The module replaced the iframe inside `holder`; its placeholder is now in the stage.
			const box = holder.querySelector('.agc-placeholder');
			if (box) {
				const wrap = document.createElement('div');
				wrap.className = 'sample';
				wrap.appendChild(box);
				stage.appendChild(wrap);
			}
			holder.remove();
		} else {
			mountInto(stage, () => mountFloating(cfg, toPrefs));
		}
	}, [style, css, frontendCss, texts, logoUrl, tab, run]);

	const tabs: Array<[Tab, string]> = [
		['banner', __('Banner', 'augrafi-consent')],
		['preferences', __('Preferences', 'augrafi-consent')],
		['placeholder', __('Embed placeholder', 'augrafi-consent')],
		['floating', __('Floating button', 'augrafi-consent')],
	];

	return (
		<div className="agc-preview">
			<div className="agc-preview__bar">
				<div role="tablist" aria-label={__('Preview', 'augrafi-consent')} className="agc-preview__tabs">
					{tabs.map(([key, label]) => (
						<button key={key} type="button" role="tab" aria-selected={tab === key} className={'button' + (tab === key ? ' button-primary' : '')} onClick={() => setTab(key)}>
							{label}
						</button>
					))}
				</div>
				<div className="agc-preview__tools">
					{(['desktop', 'mobile'] as Width[]).map((w) => (
						<button key={w} type="button" aria-pressed={width === w} className={'button' + (width === w ? ' button-primary' : '')} onClick={() => setWidth(w)}>
							{w === 'desktop' ? __('Desktop', 'augrafi-consent') : __('Mobile (approximate)', 'augrafi-consent')}
						</button>
					))}
					<button type="button" className="button" onClick={() => setRun(run + 1)}>
						{__('Reset preview', 'augrafi-consent')}
					</button>
				</div>
			</div>
			<div className="agc-preview__frame" data-testid="agc-preview-frame" data-width={width}>
				<div ref={host} data-testid="agc-preview" />
			</div>
			<p className="description">{__('Mobile only narrows the frame; the phone-specific CSS rules follow your real screen width. ', 'augrafi-consent')}{__('The preview is interactive but nothing you click is saved or logged.', 'augrafi-consent')}</p>
		</div>
	);
}
