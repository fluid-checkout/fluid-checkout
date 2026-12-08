#!/usr/bin/env node
/**
 * Resolve WP_TESTS_DIR and WP_CORE_DIR for bin/install-wp-tests.sh.
 *
 * Usage:
 *   node bin/resolve-wp-tests-paths.js --shell [plugin-dir]
 *   node bin/resolve-wp-tests-paths.js --json [plugin-dir]
 */

const path = require( 'path' );

const {
	readWpTestsPaths,
	wpRootFromPluginDir,
} = require( '../fluid-checkout-standards/scripts/lib/install-cache/wp-tests-dir-setting' );

function main() {
	const args = process.argv.slice( 2 );
	const shellMode = args.includes( '--shell' );
	const jsonMode = args.includes( '--json' );
	const pluginDir = path.resolve(
		args.find( ( arg ) => arg !== '--shell' && arg !== '--json' ) || process.cwd()
	);
	const wpRoot = wpRootFromPluginDir( pluginDir );
	const standardsRoot = path.resolve( pluginDir, 'fluid-checkout-standards' );
	const paths = readWpTestsPaths( { cwd: pluginDir, wpRoot, standardsRoot } );

	if ( shellMode ) {
		const escape = ( value ) => String( value ).replace( /'/g, "'\\''" );
		console.log( `export WP_TESTS_DIR='${ escape( paths.wpTestsLibDir ) }'` );
		console.log( `export WP_CORE_DIR='${ escape( paths.wpTestsCoreDir ) }'` );
		return;
	}

	if ( jsonMode ) {
		console.log( JSON.stringify( paths ) );
		return;
	}

	console.log( `WP_TESTS_DIR=${ paths.wpTestsLibDir }` );
	console.log( `WP_CORE_DIR=${ paths.wpTestsCoreDir }` );
}

main();