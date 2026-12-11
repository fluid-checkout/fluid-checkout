/**
 * Theme lists and per-run theme selection for Playwright suites that run per theme.
 *
 * Spec file prefixes (see fc-e2e-temp.mdc): feature-, flow-, compat-plugin-, compat-theme-.
 *
 * Theme selection (first match wins):
 *   E2E_THEME=shoptimizer           — one theme (all theme-matrix specs in this run)
 *   E2E_THEME=shoptimizer@3.9.0     — optional @version (or E2E_THEME_VERSIONS=shoptimizer=3.9.0)
 *   E2E_THEMES=purple,storefront@4.6.0 — comma-separated list
 *   RUN_FULL_THEME_AUDIT=1          — full matrix below
 *   (default)                       — phase 1 only (purple, storefront)
 *
 * Legacy aliases: E2E_SIDE_CART_THEME, E2E_SIDE_CART_THEMES.
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { execSync } = require( 'child_process' );
const { DOCKER_DIR, getDockerEnv } = require( './e2e-stack' );
const {
	parseSlugVersionToken,
	resolveThemeVersion,
} = require( './e2e-component-versions' );

const THEME_PHASE_1 = [ 'purple', 'storefront' ];

const THEME_PHASE_2_ORG = [
	'twentytwentytwo',
	'twentytwentythree',
	'twentytwentyfour',
	'twentytwentyfive',
	'hello-elementor',
	'astra',
	'kadence',
	'blocksy',
	'oceanwp',
	'woostify',
];

const THEME_PHASE_2_PREMIUM = [
	'flatsome',
	'woodmart',
	'shoptimizer',
	'avada',
	'divi',
	'martfury',
];

/**
 * @return {string[]}
 */
function getAllMatrixThemes() {
	return [ ...THEME_PHASE_1, ...THEME_PHASE_2_ORG, ...THEME_PHASE_2_PREMIUM ];
}

/**
 * @param {string[]} tokens
 * @return {Array<{ slug: string, version: string|null }>}
 */
function normalizeThemeTokens( tokens ) {
	return tokens
		.map( ( token ) => {
			const parsed = parseSlugVersionToken( token );
			return {
				slug: parsed.slug,
				version: resolveThemeVersion( parsed.slug, parsed.version ),
			};
		} )
		.filter( ( theme ) => theme.slug );
}

/**
 * @return {Array<{ slug: string, version: string|null }>}
 */
function resolveThemesForRun() {
	const single = (
		process.env.E2E_THEME
		|| process.env.E2E_SIDE_CART_THEME
		|| ''
	).trim();
	if ( single ) {
		return normalizeThemeTokens( [ single ] );
	}

	const listRaw = process.env.E2E_THEMES || process.env.E2E_SIDE_CART_THEMES || '';
	const list = listRaw
		.split( ',' )
		.map( ( slug ) => slug.trim() )
		.filter( Boolean );
	if ( list.length ) {
		return normalizeThemeTokens( list );
	}

	if ( process.env.RUN_FULL_THEME_AUDIT === '1' ) {
		return normalizeThemeTokens( getAllMatrixThemes() );
	}

	return normalizeThemeTokens( [ ...THEME_PHASE_1 ] );
}

/**
 * @param {string} value
 * @return {string}
 */
function shellQuote( value ) {
	return `'${ String( value ).replace( /'/g, `'\\''` ) }'`;
}

/**
 * @param {string} slug
 * @param {string|null|undefined} version Version, "stable", or omit (theme already on stack).
 */
function switchTheme( slug, version ) {
	try {
		const arg = version ? `${ slug }@${ version }` : slug;
		execSync( `./scripts/switch-theme.sh ${ shellQuote( arg ) }`, {
			cwd: DOCKER_DIR,
			env: getDockerEnv(),
			stdio: 'inherit',
		} );
		return { ok: true };
	} catch ( error ) {
		return { ok: false, error: error.message };
	}
}

/**
 * @param {string} runSlug Suite id matching the spec basename (e.g. flow-checkout, feature-side-cart).
 * @param {string} themeSlug
 * @return {string}
 */
function runOutputDir( runSlug, themeSlug ) {
	const dir = path.join( __dirname, '../../temp', runSlug, themeSlug );
	fs.mkdirSync( dir, { recursive: true } );
	return dir;
}

/**
 * Step log for one suite × theme run.
 *
 * @param {{ runSlug: string, runLabel: string, themeSlug: string, logFileName?: string }} options
 */
function createRunLog( { runSlug, runLabel, themeSlug, logFileName = 'run-log.md' } ) {
	const lines = [];
	const issues = [];
	const outputDir = runOutputDir( runSlug, themeSlug );

	return {
		outputDir,
		step( message ) {
			lines.push( `- ${ message }` );
		},
		issue( message ) {
			issues.push( message );
			lines.push( `- **ISSUE:** ${ message }` );
		},
		blocking( message ) {
			issues.push( `[BLOCKING] ${ message }` );
			lines.push( `- **BLOCKING:** ${ message }` );
		},
		hasBlocking() {
			return issues.some( ( issue ) => issue.startsWith( '[BLOCKING]' ) );
		},
		write() {
			const header = `# ${ runLabel } — ${ themeSlug }\n\nGenerated: ${ new Date().toISOString() }\n\n## Steps\n\n`;
			const issueBlock = issues.length
				? `\n## Issues (${ issues.length })\n\n${ issues.map( ( i ) => `- ${ i }` ).join( '\n' ) }\n`
				: '\n## Issues\n\nNone flagged.\n';
			fs.writeFileSync(
				path.join( outputDir, logFileName ),
				header + lines.join( '\n' ) + issueBlock,
				'utf8'
			);
			return issues.some( ( i ) => i.startsWith( '[BLOCKING]' ) );
		},
	};
}

module.exports = {
	THEME_PHASE_1,
	THEME_PHASE_2_ORG,
	THEME_PHASE_2_PREMIUM,
	getAllMatrixThemes,
	resolveThemesForRun,
	switchTheme,
	runOutputDir,
	createRunLog,
};