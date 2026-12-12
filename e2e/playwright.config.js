/**
 * Playwright config for the Lite end-to-end suite.
 * One site, one worker. baseURL is the Docker stack (WP_URL).
 */

const { defineConfig, devices } = require( '@playwright/test' );

module.exports = defineConfig( {
	testDir: './tests',
	timeout: 180000,
	expect: { timeout: 20000 },
	fullyParallel: false,
	workers: 1,
	retries: process.env.CI ? 1 : 0,
	reporter: [
		[ 'list' ],
		[ 'html', { open: 'never' } ],
	],
	use: {
		baseURL: process.env.WP_URL || 'http://localhost:8890',
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
		video: 'retain-on-failure',
		...devices[ 'Desktop Chrome' ],
		channel: process.env.PLAYWRIGHT_CHANNEL || undefined,
	},
} );
