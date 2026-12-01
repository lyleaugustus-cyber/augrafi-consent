import { createElement, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { saveSettings } from '../api';
import type { StepProps } from './types';

const REGIONS: Array<[string, string]> = [
	['eu', __('EU and UK', 'augrafi-consent')],
	['za', __('South Africa', 'augrafi-consent')],
	['us', __('California / USA', 'augrafi-consent')],
	['other', __('Somewhere else', 'augrafi-consent')],
];

export function VisitorsStep({ settings, onSettings, saver }: StepProps) {
	const [regions, setRegions] = useState<string[]>(settings.regions || []);
	saver.current = async () => onSettings(await saveSettings({ regions }));
	const toggle = (id: string, on: boolean): void => setRegions(on ? [...regions, id] : regions.filter((r) => r !== id));
	return (
		<fieldset className="agc-field agc-field--radio">
			<legend>{__('Where are your visitors?', 'augrafi-consent')}</legend>
			{REGIONS.map(([id, label]) => (
				<label key={id}>
					<input type="checkbox" checked={regions.includes(id)} onChange={(e) => toggle(id, e.target.checked)} /> {label}
				</label>
			))}
			<p className="description">{__('Tick every place. This switches on the right links, for example the Do Not Sell link for California. Everyone gets the same careful opt-in banner.', 'augrafi-consent')}</p>
		</fieldset>
	);
}
