import { beforeEach, describe, expect, it, vi } from 'vitest';
import { mountFloating } from '../../assets/src/frontend/floating';
import { makeCfg } from './helpers';

beforeEach(() => {
	document.body.innerHTML = '';
});

describe('floating button', () => {
	it('renders an accessible button that opens preferences', () => {
		const open = vi.fn();
		mountFloating(makeCfg({ floatingPosition: 'br', floatingIcon: 'shield' }), open);
		const b = document.querySelector('.agc-floating') as HTMLButtonElement;
		expect(b.getAttribute('aria-label')).toBe('Cookie settings');
		expect(b.classList.contains('agc-floating--br')).toBe(true);
		expect(b.querySelector('svg')?.getAttribute('aria-hidden')).toBe('true');
		b.click();
		expect(open).toHaveBeenCalledTimes(1);
	});

	it('is not mounted when disabled and never duplicated', () => {
		mountFloating(makeCfg({ floatingButton: false }), () => {});
		expect(document.querySelector('.agc-floating')).toBeNull();
		mountFloating(makeCfg(), () => {});
		mountFloating(makeCfg(), () => {});
		expect(document.querySelectorAll('.agc-floating').length).toBe(1);
	});
});
