import { afterEach, describe, expect, it } from 'vitest';
import { trapFocus } from '../../assets/src/frontend/dom';

afterEach(() => {
	document.body.innerHTML = '';
});

function tabOnLast(root: HTMLElement): KeyboardEvent {
	const buttons = root.querySelectorAll('button');
	(buttons[buttons.length - 1] as HTMLElement).focus();
	const e = new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true });
	buttons[buttons.length - 1].dispatchEvent(e);
	return e;
}

describe('trapFocus', () => {
	it('wraps Tab at the last control for a root in the document', () => {
		const root = document.createElement('div');
		root.innerHTML = '<button>a</button><button>b</button>';
		document.body.appendChild(root);
		trapFocus(root);
		expect(tabOnLast(root).defaultPrevented).toBe(true);
		expect(document.activeElement).toBe(root.querySelector('button'));
	});

	it('leaves a root inside a shadow root alone (admin preview)', () => {
		const outside = document.createElement('input');
		document.body.appendChild(outside);
		const host = document.createElement('div');
		document.body.appendChild(host);
		const root = document.createElement('div');
		root.innerHTML = '<button>a</button><button>b</button>';
		host.attachShadow({ mode: 'open' }).appendChild(root);
		trapFocus(root);
		expect(tabOnLast(root).defaultPrevented).toBe(false);
		outside.focus();
		expect(document.activeElement).toBe(outside);
	});
});
