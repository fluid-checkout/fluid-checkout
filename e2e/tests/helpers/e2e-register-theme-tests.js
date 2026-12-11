/**
 * Register one Playwright test per theme (serial, shared WP site).
 *
 * Spec prefixes: feature-, flow-, compat-plugin-, compat-theme- (see fc-e2e-temp.mdc).
 * Pair each spec with helpers named like the spec basename (e.g. flow-checkout.js, flow-checkout-flow.js).
 */

const path = require( 'path' );
const { test } = require( '@playwright/test' );
const { resolveThemesForRun, createRunLog, switchTheme } = require( './e2e-theme-matrix' );
const { startHdVideo, shouldKeepHdVideo, VIDEO_WIDTH, VIDEO_HEIGHT } = require( './e2e-hd-video' );

/**
 * @param {{
 *   runSlug: string,
 *   testTitlePrefix: string,
 *   prepareStack?: () => void,
 *   timeoutMs?: number,
 *   hdVideo?: boolean Default true. Set false to skip custom 2× recording (Playwright video policy still applies per project).
 *   logFileName?: string,
 *   run: (context: {
 *     page: import('@playwright/test').Page,
 *     themeSlug: string,
 *     log: ReturnType<typeof createRunLog>,
 *     switchTheme: typeof switchTheme,
 *   }) => Promise<void>,
 * }} options
 */
function registerFeatureThemeTests( options ) {
	const themes = resolveThemesForRun();
	const hdVideoEnabled = options.hdVideo !== false;

	test.describe.configure( { mode: 'serial' } );

	if ( options.prepareStack ) {
		test.beforeAll( options.prepareStack );
	}

	for ( const theme of themes ) {
		const themeLabel = theme.version ? `${ theme.slug }@${ theme.version }` : theme.slug;

		test( `${ options.testTitlePrefix }: ${ themeLabel }`, async ( { page } ) => {
			test.setTimeout( options.timeoutMs ?? 240000 );

			const log = createRunLog( {
				runSlug: options.runSlug,
				runLabel: options.testTitlePrefix,
				themeSlug: theme.slug,
				logFileName: options.logFileName,
			} );

			let recording = null;
			let runThrew = false;

			if ( hdVideoEnabled ) {
				try {
					recording = await startHdVideo( page );
				} catch ( error ) {
					log.issue( `Could not start 2× video: ${ errorMessage( error ) }` );
				}
			}

			try {
				await options.run( {
					page,
					themeSlug: theme.slug,
					themeVersion: theme.version,
					log,
					switchTheme: ( slug ) => switchTheme( slug, slug === theme.slug ? theme.version : null ),
				} );
			} catch ( error ) {
				runThrew = true;
				log.issue( `Unhandled error: ${ errorMessage( error ) }` );
			} finally {
				const keepVideo = recording && shouldKeepHdVideo( {
					runThrew,
					hadBlockingLog: log.hasBlocking(),
				} );

				if ( recording ) {
					try {
						if ( keepVideo ) {
							await recording.save( path.join( log.outputDir, 'run.webm' ) );
							log.step( `Saved 2× video (${ VIDEO_WIDTH }×${ VIDEO_HEIGHT }).` );
						} else {
							await recording.discard();
						}
					} catch ( error ) {
						log.issue( `Could not finalize 2× video: ${ errorMessage( error ) }` );
					}
				}

				log.write();
			}
		} );
	}
}

/**
 * @param {unknown} error
 * @return {string}
 */
function errorMessage( error ) {
	const message = error instanceof Error ? error.message : String( error );
	return message.split( '\n' )[ 0 ];
}

module.exports = {
	registerFeatureThemeTests,
};