/**
 * Which prefixed specs run in the default `e2e` Playwright project (CI smoke).
 * Other prefixed specs need their own entry in `suiteProjects`.
 */

module.exports = {
	e2eDefaultSpecBasenames: [
		'flow-place-order.spec.js',
	],
	suiteProjects: [
		{
			name: 'flow-checkout',
			testMatch: /flow-checkout\.spec\.js/,
		},
	],
};