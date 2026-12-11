/**
 * Playwright config for the Lite end-to-end suite.
 * One site, one worker. baseURL is the Docker stack (WP_URL).
 */

const { defineConfig, devices } = require( '@playwright/test' );
const { e2eDefaultSpecBasenames, suiteProjects } = require( './playwright.projects' );

const sharedUse = {
	baseURL: process.env.WP_URL || 'http://localhost:8890',
	...devices[ 'Desktop Chrome' ],
	channel: process.env.PLAYWRIGHT_CHANNEL || undefined,
};

const defaultProjectUse = {
	...sharedUse,
	trace: 'retain-on-failure',
	screenshot: 'only-on-failure',
	video: 'retain-on-failure',
};

const projects = [
	{
		name: 'e2e',
		testMatch: e2eDefaultSpecBasenames,
		use: defaultProjectUse,
	},
	...suiteProjects.map( ( suite ) => ( {
		name: suite.name,
		testMatch: suite.testMatch,
		timeout: suite.timeout,
		use: defaultProjectUse,
	} ) ),
];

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
	projects,
} );