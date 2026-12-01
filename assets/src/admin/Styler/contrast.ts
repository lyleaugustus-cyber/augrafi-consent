import type { StyleColors } from './style';

export const AA_NORMAL = 4.5;

/** Same pairs as PHP Contrast::PAIRS: label => [foreground key, background key]. */
export const PAIRS: Record<string, [keyof StyleColors, keyof StyleColors]> = {
	'text/bg': ['text', 'bg'],
	'link/bg': ['link', 'bg'],
	'primary_text/primary_bg': ['primary_text', 'primary_bg'],
	'secondary_text/secondary_bg': ['secondary_text', 'secondary_bg'],
};

function luminance(hex: string): number | null {
	const m = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(hex);
	if (!m) {
		return null;
	}
	let h = m[1];
	if (h.length === 3) {
		h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
	}
	const ch = [0, 2, 4].map((i) => {
		const c = parseInt(h.slice(i, i + 2), 16) / 255;
		return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
	});
	return 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2];
}

/** WCAG contrast ratio (1 to 21); unparseable input gives 1, the worst ratio. */
export function contrastRatio(a: string, b: string): number {
	const la = luminance(a);
	const lb = luminance(b);
	if (la === null || lb === null) {
		return 1;
	}
	return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}

export interface ContrastWarning {
	pair: string;
	ratio: number;
}

/** Pairs below WCAG AA (4.5:1), ratio rounded to 2 places like PHP. */
export function contrastWarnings(colors: StyleColors): ContrastWarning[] {
	const out: ContrastWarning[] = [];
	for (const pair of Object.keys(PAIRS)) {
		const [fg, bg] = PAIRS[pair];
		const ratio = contrastRatio(colors[fg], colors[bg]);
		if (ratio < AA_NORMAL) {
			out.push({ pair, ratio: Math.round(ratio * 100) / 100 });
		}
	}
	return out;
}
