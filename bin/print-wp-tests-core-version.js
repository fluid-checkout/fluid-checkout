#!/usr/bin/env node
/**
 * Print the WordPress version from the PHPUnit test core install (after npm test).
 *
 * Usage: node bin/print-wp-tests-core-version.js [plugin-dir]
 */

const fs = require( 'fs' );
const path = require( 'path' );

const {
	readWpTestsPaths,
	wpRootFromPluginDir,
} = require( '../fluid-checkout-standards/scripts/lib/install-cache/wp-tests-dir-setting' );

function readWpVersionFromCore( wpCoreDir ) {
	const versionFile = path.join( wpCoreDir, 'wp-includes', 'version.php' );

	if ( ! fs.existsSync( versionFile ) ) {
		return null;
	}

	const content = fs.readFileSync( versionFile, 'utf8' );
	const match = content.match( /\$wp_version\s*=\s*'([^']+)'/ );

	return match ? match[ 1 ] : null;
}

function main() {
	const pluginDir = path.resolve( process.argv[ 2 ] || process.cwd() );
	const wpRoot = wpRootFromPluginDir( pluginDir );
	const standardsRoot = path.resolve( pluginDir, 'fluid-checkout-standards' );
	const { wpTestsCoreDir } = readWpTestsPaths( { cwd: pluginDir, wpRoot, standardsRoot } );
	const version = readWpVersionFromCore( wpTestsCoreDir );

	console.log( '' );

	if ( version ) {
		console.log( `WordPress (PHPUnit test install): ${ version }` );
		return;
	}

	console.log(
		`WordPress (PHPUnit test install): unknown (core not found at ${ wpTestsCoreDir })`
	);
}

main();