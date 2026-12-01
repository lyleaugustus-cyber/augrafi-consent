import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { openModal } from '../../assets/src/frontend/modal';
import type { ConsentState } from '../../assets/src/frontend/store';
import { makeCfg } from './helpers';

const state = (s: Record<string, boolean>): ConsentState => ({ id: 'abc-123', v: 1, t: 1, s, m: 'custom', gpc: false, am: [] });

beforeEach(() => {
	document.body.innerHTML = '<button id="opener">Open</button>';
});
afterEach(() => {
	Object.defineProperty(navigator, 'globalPrivacyControl', { value: undefined, configurable: true });
});

const dialog = () => document.querySelector('[role="dialog"]') as HTMLElement;
const sw = (id: string) => document.querySelector(`[data-service="${id}"]`) as HTMLButtonElement;
const catSw = (id: string) => document.querySelector(`[data-category="${id}"]`) as HTMLButtonElement;

describe('modal', () => {
	it('focus is trapped and Esc closes without saving', () => {
		const opener = document.getElementById('opener') as HTMLButtonElement;
		opener.focus();
		const onSave = vi.fn();
		openModal(makeCfg(), null, onSave);
		const d = dialog();
		expect(d.getAttribute('aria-modal')).toBe('true');
		const label = document.getElementById(d.getAttribute('aria-labelledby')!);
		expect(label?.textContent).toBeTruthy();
		expect(d.contains(document.activeElement)).toBe(true);

		const focusables = Array.from(d.querySelectorAll<HTMLElement>('button:not([disabled]), a[href], input')).filter(
			(e) => !e.closest('[hidden]')
		);
		const last = focusables[focusables.length - 1];
		last.focus();
		const tab = new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true });
		last.dispatchEvent(tab);
		expect(tab.defaultPrevented).toBe(true);
		expect(document.activeElement).toBe(focusables[0]);

		const shift = new KeyboardEvent('keydown', { key: 'Tab', shiftKey: true, bubbles: true, cancelable: true });
		focusables[0].dispatchEvent(shift);
		expect(document.activeElement).toBe(last);

		last.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
		expect(document.querySelector('[role="dialog"]')).toBeNull();
		expect(onSave).not.toHaveBeenCalled();
		expect(document.activeElement).toBe(opener);
	});

	it('necessary switch is disabled and on', () => {
		openModal(makeCfg(), null, () => {});
		const n = catSw('necessary');
		expect(n.getAttribute('role')).toBe('switch');
		expect(n.disabled).toBe(true);
		expect(n.getAttribute('aria-checked')).toBe('true');
		n.click();
		expect(n.getAttribute('aria-checked')).toBe('true');
	});

	it('category switch toggles its services', () => {
		openModal(makeCfg(), null, () => {});
		expect(catSw('analytics').getAttribute('aria-checked')).toBe('false');
		catSw('analytics').click();
		expect(catSw('analytics').getAttribute('aria-checked')).toBe('true');
		expect(sw('ga4').getAttribute('aria-checked')).toBe('true');
		expect(sw('hotjar').getAttribute('aria-checked')).toBe('true');
		expect(sw('youtube').getAttribute('aria-checked')).toBe('false');
		sw('hotjar').click();
		expect(sw('hotjar').getAttribute('aria-checked')).toBe('false');
		expect(catSw('analytics').getAttribute('aria-checked')).toBe('false');
	});

	it('service list expands with aria-expanded', () => {
		openModal(makeCfg(), null, () => {});
		const toggle = document.querySelector('[data-expand="analytics"]') as HTMLButtonElement;
		const list = document.getElementById(toggle.getAttribute('aria-controls')!) as HTMLElement;
		expect(toggle.getAttribute('aria-expanded')).toBe('false');
		expect(list.hidden).toBe(true);
		toggle.click();
		expect(toggle.getAttribute('aria-expanded')).toBe('true');
		expect(list.hidden).toBe(false);
	});

	it('starts from the stored state and shows the consent id', () => {
		openModal(makeCfg(), state({ ga4: true, hotjar: true, youtube: false, vimeo: false }), () => {});
		expect(catSw('analytics').getAttribute('aria-checked')).toBe('true');
		expect(catSw('marketing').getAttribute('aria-checked')).toBe('false');
		expect(dialog().textContent).toContain('abc-123');
	});

	it('shows GPC notice when active', () => {
		openModal(makeCfg(), null, () => {});
		expect(dialog().textContent).not.toContain('Global Privacy Control');
		document.body.innerHTML = '';
		Object.defineProperty(navigator, 'globalPrivacyControl', { value: true, configurable: true });
		openModal(makeCfg(), null, () => {});
		expect(dialog().textContent).toContain(
			"Your browser's Global Privacy Control signal is on, so marketing is off unless you turn it on here."
		);
	});

	it('save calls onSave with service map', () => {
		const onSave = vi.fn();
		openModal(makeCfg(), null, onSave);
		catSw('analytics').click();
		sw('youtube').click();
		(Array.from(dialog().querySelectorAll('button')).find((b) => b.textContent === 'Save choices') as HTMLButtonElement).click();
		expect(onSave).toHaveBeenCalledWith({ ga4: true, hotjar: true, youtube: true, vimeo: false });
		expect(document.querySelector('[role="dialog"]')).toBeNull();
	});

	it('credit link only when enabled', () => {
		openModal(makeCfg(), null, () => {});
		expect(dialog().textContent).not.toContain('Consent by Augrafi');
		document.body.innerHTML = '';
		openModal(makeCfg({ creditLink: true }), null, () => {});
		expect(dialog().textContent).toContain('Consent by Augrafi');
		expect(dialog().querySelector('a.agc-credit')?.getAttribute('href')).toBe('https://augrafi.co.za/');
	});

	it('opens only one modal at a time', () => {
		openModal(makeCfg(), null, () => {});
		openModal(makeCfg(), null, () => {});
		expect(document.querySelectorAll('[role="dialog"]').length).toBe(1);
	});

	it('dns option opens with marketing off even when it was on, and saves nothing by itself', () => {
		const onSave = vi.fn();
		openModal(makeCfg(), state({ ga4: true, hotjar: true, youtube: true, vimeo: true }), onSave, { dns: true });
		expect(catSw('marketing').getAttribute('aria-checked')).toBe('false');
		expect(sw('youtube').getAttribute('aria-checked')).toBe('false');
		expect(sw('vimeo').getAttribute('aria-checked')).toBe('false');
		expect(catSw('analytics').getAttribute('aria-checked')).toBe('true');
		expect(onSave).not.toHaveBeenCalled();
	});

	describe('hidden services', () => {
		const hiddenCfg = () => {
			const cfg = makeCfg();
			cfg.services.find((x) => x.id === 'hotjar')!.hidden = true;
			cfg.services.find((x) => x.id === 'youtube')!.hidden = true;
			cfg.services.find((x) => x.id === 'vimeo')!.hidden = true;
			return cfg;
		};

		it('never lists a hidden service', () => {
			openModal(hiddenCfg(), null, () => {});
			expect(sw('ga4')).toBeTruthy();
			expect(sw('hotjar')).toBeNull();
			expect(document.body.textContent).not.toContain('Hotjar');
		});

		it('a category with only hidden services still shows its switch and description, without a service list', () => {
			openModal(hiddenCfg(), null, () => {});
			expect(catSw('marketing')).toBeTruthy();
			expect(document.body.textContent).toContain('Ads.');
			expect(document.querySelector('[data-expand="marketing"]')).toBeNull();
			expect(document.querySelector('[data-expand="analytics"]')).toBeTruthy();
		});

		it('category switch and save carry hidden services', () => {
			const saved: Record<string, boolean>[] = [];
			openModal(hiddenCfg(), null, (c) => saved.push(c));
			catSw('marketing').click();
			catSw('analytics').click();
			(document.querySelector('.agc-modal__foot .agc-btn') as HTMLButtonElement).click();
			expect(saved[0]).toMatchObject({ youtube: true, vimeo: true, ga4: true, hotjar: true });
		});

		it('category switch starts on only when hidden services are on as well', () => {
			openModal(hiddenCfg(), state({ ga4: true, hotjar: false }), () => {});
			expect(catSw('analytics').getAttribute('aria-checked')).toBe('false');
			document.querySelector('.agc-modal')?.remove();
			openModal(hiddenCfg(), state({ ga4: true, hotjar: true }), () => {});
			expect(catSw('analytics').getAttribute('aria-checked')).toBe('true');
		});

		it('switching one visible service keeps the hidden ones as they were', () => {
			const saved: Record<string, boolean>[] = [];
			openModal(hiddenCfg(), state({ ga4: false, hotjar: true }), (c) => saved.push(c));
			sw('ga4').click();
			(document.querySelector('.agc-modal__foot .agc-btn') as HTMLButtonElement).click();
			expect(saved[0]).toMatchObject({ ga4: true, hotjar: true });
		});
	});
});
