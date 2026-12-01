import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { toCss } from '../../../assets/src/admin/Styler/toCss';
import { DEFAULT_STYLE } from '../../../assets/src/admin/Styler/style';
import { contrastRatio, contrastWarnings } from '../../../assets/src/admin/Styler/contrast';

const fixture = (name: string): string => readFileSync(resolve(process.cwd(), 'tests/fixtures', name), 'utf8');

describe('toCss', () => {
	it('matches PHP StyleSettings::to_css for the defaults', () => {
		expect(toCss(DEFAULT_STYLE)).toBe(fixture('style-css.txt'));
	});

	it('matches PHP for a customised style, including custom CSS', () => {
		const { style, css } = JSON.parse(fixture('style-css-custom.json'));
		expect(toCss(style)).toBe(css);
	});
});

describe('contrast', () => {
	it('computes the WCAG ratio', () => {
		expect(contrastRatio('#000000', '#ffffff')).toBeCloseTo(21, 1);
		expect(contrastRatio('#cccccc', '#ffffff')).toBeCloseTo(1.6, 1);
		expect(contrastRatio('nope', '#ffffff')).toBe(1);
	});

	it('flags only failing pairs from the same four pairs as PHP', () => {
		expect(contrastWarnings(DEFAULT_STYLE.colors)).toEqual([]);
		const bad = contrastWarnings({ ...DEFAULT_STYLE.colors, text: '#cccccc' });
		expect(bad.map((w) => w.pair)).toEqual(['text/bg']);
	});
});
