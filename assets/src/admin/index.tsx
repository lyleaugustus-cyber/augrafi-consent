import { createElement, createRoot } from '@wordpress/element';
import { AdminApp } from './App';

const mount = document.getElementById('agc-admin');
if (mount) {
	createRoot(mount).render(<AdminApp page={mount.getAttribute('data-page') || 'dashboard'} />);
}
