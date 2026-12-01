import type { MutableRefObject } from 'react';
import type { Me, ScanResult, ServiceInfo, SettingsView } from '../api';

/** What each step gets from the wizard shell. */
export interface StepProps {
	me: Me;
	settings: SettingsView;
	/** Replace the wizard's copy of the settings after a save. */
	onSettings: (s: SettingsView) => void;
	/** A step sets this to the function that saves its slice; the shell calls it on Next. */
	saver: MutableRefObject<(() => Promise<void>) | null>;
}

/** The "Your tools" state lives in the shell so Back and Next do not lose the ticks. */
export interface ToolsState {
	scan: ScanResult | null;
	scanOk: boolean;
	library: ServiceInfo[];
	/** Ticks by service id; only found and added services appear. */
	ticked: Record<string, boolean>;
	/** Ids added by hand from the library. */
	added: string[];
}
