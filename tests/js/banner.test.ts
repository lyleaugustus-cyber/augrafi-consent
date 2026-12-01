import { beforeEach, describe, expect, it, vi } from 'vitest';
import { mountBanner } from '../../assets/src/frontend/banner';
import { makeCfg } from './helpers';

beforeEach(() => {
	document.body.innerHTML = '<main><a href="#">page link</a></main>';
});

const labels = (root: Element) => Array.from(root.querySelectorAll('button')).map((b) => b.textContent);

describe('banner', () => {
	it('renders accept reject and preferences', () => {
		const root = mountBanner(makeCfg(), () => {}, () => {});
		expect(root.classList.contains('agc-root')).toBe(true);
		expect(root.getAttribute('role')).toBe('region');
		expect(root.getAttribute('aria-label')).toBeTruthy();
		expect(labels(root)).toEqual(expect.arrayContaining(['Accept all', 'Reject all', 'Preferences']));
		expect(root.textContent).toContain('We value your privacy');
		expect(document.body.firstElementChild).toBe(root);
	});

	it('accept and reject share the same class', () => {
		const root = mountBanner(makeCfg(), () => {}, () => {});
		const [accept, reject, prefs] = ['Accept all', 'Reject all', 'Preferences'].map(
			(t) => Array.from(root.querySelectorAll('button')).find((b) => b.textContent === t)!
		);
		expect(accept.className).toBe(reject.className);
		expect(accept.classList.contains('agc-btn--choice')).toBe(true);
		expect(accept.classList.contains('agc-btn')).toBe(true);
		expect(prefs.classList.contains('agc-btn--secondary')).toBe(true);
		expect(prefs.classList.contains('agc-btn--choice')).toBe(false);
	});

	it('button order follows config', () => {
		const a = mountBanner(makeCfg({ buttonOrder: 'reject-accept' }), () => {}, () => {});
		expect(labels(a).filter((l) => l !== 'Preferences')).toEqual(['Reject all', 'Accept all']);
		a.remove();
		const b = mountBanner(makeCfg({ buttonOrder: 'accept-reject' }), () => {}, () => {});
		expect(labels(b).filter((l) => l !== 'Preferences')).toEqual(['Accept all', 'Reject all']);
	});

	it('reject records reject_all', () => {
		const onChoice = vi.fn();
		const onPrefs = vi.fn();
		const root = mountBanner(makeCfg(), onChoice, onPrefs);
		const click = (t: string) => Array.from(root.querySelectorAll('button')).find((b) => b.textContent === t)!.click();
		click('Reject all');
		expect(onChoice).toHaveBeenLastCalledWith('reject_all');
		click('Accept all');
		expect(onChoice).toHaveBeenLastCalledWith('accept_all');
		click('Preferences');
		expect(onPrefs).toHaveBeenCalledTimes(1);
	});

	it('popup layout is a modal dialog that traps focus', () => {
		const root = mountBanner(makeCfg({ layout: 'popup' }), () => {}, () => {});
		expect(root.getAttribute('role')).toBe('dialog');
		expect(root.getAttribute('aria-modal')).toBe('true');
		expect(root.getAttribute('aria-labelledby')).toBeTruthy();
		const buttons = Array.from(root.querySelectorAll('button'));
		const last = buttons[buttons.length - 1];
		last.focus();
		const ev = new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true });
		last.dispatchEvent(ev);
		expect(ev.defaultPrevented).toBe(true);
		expect(document.activeElement).toBe(buttons[0]);
	});

	it('non-popup banner does not trap focus or claim modality', () => {
		const root = mountBanner(makeCfg({ layout: 'bar-bottom' }), () => {}, () => {});
		expect(root.hasAttribute('aria-modal')).toBe(false);
		const buttons = Array.from(root.querySelectorAll('button'));
		const last = buttons[buttons.length - 1];
		last.focus();
		const ev = new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true });
		last.dispatchEvent(ev);
		expect(ev.defaultPrevented).toBe(false);
	});

	it('preset, layout and link style are class driven; logo is optional', () => {
		const root = mountBanner(
			makeCfg({ layout: 'box-br', buttonPreset: 'pill', preferencesAsLink: true, logoUrl: 'http://x.test/l.png' }),
			() => {},
			() => {}
		);
		expect(root.classList.contains('agc-layout-box-br')).toBe(true);
		expect(root.classList.contains('agc-preset-pill')).toBe(true);
		const prefs = Array.from(root.querySelectorAll('button')).find((b) => b.textContent === 'Preferences')!;
		expect(prefs.classList.contains('agc-btn--link')).toBe(true);
		const img = root.querySelector('img')!;
		expect(img.getAttribute('src')).toBe('http://x.test/l.png');
		expect(img.getAttribute('alt')).toBe('');
	});

	it('mounting twice leaves one banner', () => {
		mountBanner(makeCfg(), () => {}, () => {});
		mountBanner(makeCfg(), () => {}, () => {});
		expect(document.querySelectorAll('.agc-banner').length).toBe(1);
	});
});
