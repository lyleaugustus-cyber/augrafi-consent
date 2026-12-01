import { createElement, useEffect, useState } from '@wordpress/element';
import type { ReactNode } from 'react';

const HEX = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i;

function expand(hex: string): string {
	const h = hex.toLowerCase();
	return h.length === 4 ? '#' + h[1] + h[1] + h[2] + h[2] + h[3] + h[3] : h;
}

/** Colour picker plus a hex text field, both labelled with `label`. */
export function ColorField({ id, label, value, onChange }: { id: string; label: string; value: string; onChange: (hex: string) => void }) {
	const [text, setText] = useState(value);
	useEffect(() => setText(value), [value]);
	const commit = (next: string): void => {
		setText(next);
		if (HEX.test(next)) {
			onChange(expand(next));
		}
	};
	return (
		<div className="agc-field agc-field--color">
			<label htmlFor={id}>{label}</label>
			<input type="color" aria-label={label + ' (picker)'} value={HEX.test(value) ? value : '#000000'} onChange={(e) => commit(e.target.value)} />
			<input id={id} type="text" className="small-text" value={text} spellCheck={false} maxLength={7} onChange={(e) => commit(e.target.value)} />
		</div>
	);
}

/** Range slider with a number box. The box keeps what is typed and clamps on blur. */
export function RangeField({ id, label, value, min, max, step = 1, unit = '', onChange }: { id: string; label: string; value: number; min: number; max: number; step?: number; unit?: string; onChange: (n: number) => void }) {
	const [text, setText] = useState(String(value));
	useEffect(() => setText(String(value)), [value]);
	const clamp = (n: number): number => Math.max(min, Math.min(max, n));
	const slide = (raw: string): void => {
		const n = parseFloat(raw);
		if (!isNaN(n)) {
			onChange(clamp(n));
		}
	};
	const type = (raw: string): void => {
		setText(raw);
		const n = parseFloat(raw);
		if (!isNaN(n) && n >= min && n <= max) {
			onChange(n);
		}
	};
	const settle = (): void => {
		const n = parseFloat(text);
		const next = isNaN(n) ? value : clamp(n);
		setText(String(next));
		onChange(next);
	};
	return (
		<div className="agc-field agc-field--range">
			<label htmlFor={id}>{label}</label>
			<input id={id} type="range" min={min} max={max} step={step} value={value} onChange={(e) => slide(e.target.value)} />
			<input type="number" aria-label={label + ' (number)'} className="small-text" min={min} max={max} step={step} value={text} onChange={(e) => type(e.target.value)} onBlur={settle} />
			{unit ? <span className="agc-unit">{unit}</span> : null}
		</div>
	);
}

/** Radio group; `options` are [value, label]. */
export function RadioGroup<T extends string>({ legend, name, value, options, onChange }: { legend: string; name: string; value: T; options: Array<[T, string]>; onChange: (v: T) => void }) {
	return (
		<fieldset className="agc-field agc-field--radio">
			<legend>{legend}</legend>
			{options.map(([v, label]) => (
				<label key={v}>
					<input type="radio" name={name} value={v} checked={value === v} onChange={() => onChange(v)} /> {label}
				</label>
			))}
		</fieldset>
	);
}

export function CheckField({ label, checked, onChange }: { label: string; checked: boolean; onChange: (b: boolean) => void }) {
	return (
		<div className="agc-field">
			<label>
				<input type="checkbox" checked={checked} onChange={(e) => onChange(e.target.checked)} /> {label}
			</label>
		</div>
	);
}

export function Group({ title, children }: { title: string; children: ReactNode }) {
	return (
		<section className="agc-group postbox">
			<h2 className="hndle">{title}</h2>
			<div className="inside">{children}</div>
		</section>
	);
}
