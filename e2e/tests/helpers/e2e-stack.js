/**
 * Docker e2e WordPress stack (plugins, WP-CLI).
 *
 * PRO: activate WooCommerce + fluid-checkout-pro only (Lite loads from the PRO bundle).
 * Lite: activate WooCommerce + fluid-checkout only; PRO must stay inactive.
 */

const path = require( 'path' );
const { execSync } = require( 'child_process' );
const { getE2eProductLine } = require( './e2e-product' );
const { getE2ePluginsFromEnv } = require( './e2e-component-versions' );

const DOCKER_DIR = path.join( __dirname, '../../docker' );

function getE2eWorkspacePaths() {
	const repoRoot = path.join( DOCKER_DIR, '../..' );
	const wpContent = path.join( repoRoot, '..', '..' );
	const workspace = path.join( wpContent, 'e2e-fc' );
	return {
		pluginsSrc: path.join( workspace, 'plugins-src' ),
		pluginsCache: path.join( workspace, 'plugins-cache' ),
	};
}

function getDockerEnv() {
	const paths = getE2eWorkspacePaths();
	const env = { ...process.env };
	env.PLUGINS_SRC = paths.pluginsSrc;
	env.PLUGINS_CACHE_DIR = paths.pluginsCache;
	return env;
}

function ensurePluginLinks() {
	execSync( './scripts/link-sources.sh', {
		cwd: DOCKER_DIR,
		env: getDockerEnv(),
		stdio: 'pipe',
	} );
}

function runWp( args ) {
	const cmd = `bash -c 'source scripts/lib.sh && wp ${ args.replace( /'/g, "'\\''" ) }'`;
	return execSync( cmd, {
		cwd: DOCKER_DIR,
		env: getDockerEnv(),
		encoding: 'utf8',
		stdio: [ 'pipe', 'pipe', 'pipe' ],
	} ).trim();
}

/**
 * @param {string} args
 */
function runWpOptional( args ) {
	try {
		runWp( args );
	} catch ( error ) {
		// Plugin may be absent (Lite stack has no PRO checkout).
	}
}

/**
 * @param {string} slug
 * @param {string|null|undefined} versionArg Explicit version or "stable".
 * @return {string}
 */
function resolvePluginVersion( slug, versionArg ) {
	const version = versionArg || 'stable';
	return execSync( `./scripts/resolve-component-version.sh plugin ${ slug } ${ version }`, {
		cwd: DOCKER_DIR,
		env: getDockerEnv(),
		encoding: 'utf8',
		stdio: [ 'pipe', 'pipe', 'pipe' ],
	} ).trim();
}

/**
 * @param {string} slug
 * @param {string|null|undefined} versionArg
 */
function switchPluginCached( slug, versionArg ) {
	const resolved = resolvePluginVersion( slug, versionArg );
	execSync( `./scripts/plugins-cache.sh switch ${ slug } ${ resolved }`, {
		cwd: DOCKER_DIR,
		env: getDockerEnv(),
		stdio: 'inherit',
	} );
}

function applyE2eVersionOverrides() {
	const wcVersion = process.env.E2E_WC_VERSION;
	if ( wcVersion ) {
		switchPluginCached( 'woocommerce', wcVersion );
	}

	const plugins = getE2ePluginsFromEnv();
	for ( const entry of plugins ) {
		if ( entry.slug === 'woocommerce' ) {
			continue;
		}
		switchPluginCached( entry.slug, entry.version || 'stable' );
	}
}

function hasE2eVersionOverrides() {
	return Boolean( process.env.E2E_WC_VERSION ) || getE2ePluginsFromEnv().length > 0;
}

function activateProductPlugins() {
	const line = getE2eProductLine();

	runWp( 'plugin activate woocommerce' );

	if ( line === 'pro' ) {
		runWpOptional( 'plugin deactivate fluid-checkout' );
		runWp( 'plugin activate fluid-checkout-pro' );
	} else {
		runWpOptional( 'plugin deactivate fluid-checkout-pro' );
		runWp( 'plugin activate fluid-checkout' );
	}

	for ( const entry of getE2ePluginsFromEnv() ) {
		if ( entry.slug === 'woocommerce' ) {
			continue;
		}
		runWpOptional( `plugin activate ${ entry.slug }` );
	}
}

/**
 * Sync plugins and activate the correct FC product for this repository.
 */
function prepareE2eStack() {
	if ( process.env.SKIP_E2E_STACK_PREPARE === '1' ) {
		return;
	}
	ensurePluginLinks();
	if ( hasE2eVersionOverrides() ) {
		applyE2eVersionOverrides();
		execSync( './scripts/sync-plugins.sh --no-fc', {
			cwd: DOCKER_DIR,
			env: getDockerEnv(),
			stdio: 'inherit',
		} );
	} else {
		execSync( './scripts/sync-plugins.sh --no-cache', {
			cwd: DOCKER_DIR,
			env: getDockerEnv(),
			stdio: 'inherit',
		} );
	}
	activateProductPlugins();
	try {
		runWp( 'cache flush' );
	} catch ( error ) {
		// Optional.
	}
}

module.exports = {
	DOCKER_DIR,
	getE2eProductLine,
	getDockerEnv,
	runWp,
	prepareE2eStack,
	activateProductPlugins,
	switchPluginCached,
	applyE2eVersionOverrides,
};