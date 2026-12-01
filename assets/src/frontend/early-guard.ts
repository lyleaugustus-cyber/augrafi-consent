import { startGuard } from './guard';

/**
 * Printed inline in <head> (built to assets/build/early-guard.js) right after the config, so
 * tags a tag manager injects before the deferred bundle boots are paused too. Nothing is
 * allowed yet; the main bundle's startGuard() stops this guard and the bundle's activate()
 * then starts whatever the stored consent permits.
 */
if (window.agcConfig && window.agcConfig.patterns) {
	window.agcEarlyGuard = startGuard(window.agcConfig, () => false);
}
