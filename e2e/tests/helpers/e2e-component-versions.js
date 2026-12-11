/**
 * Parse slug@version tokens for e2e stack overrides (WooCommerce, plugins, themes).
 *
 * Env:
 *   E2E_WC_VERSION          — WooCommerce version or "stable" (test run; overrides docker .env for prepare)
 *   E2E_PLUGINS             — comma-separated plugins: woocommerce-germanized@3.16.0,other@stable
 *   E2E_PLUGIN_VERSIONS     — alias for E2E_PLUGINS
 *   E2E_THEME_VERSIONS      — comma-separated slug=version (applies when theme list has no @version)
 */

/**
 * @param {string} token
 * @return {{ slug: string, version: string|null }}
 */
function parseSlugVersionToken( token ) {
	const trimmed = String( token ).trim();
	if ( ! trimmed ) {
		return { slug: '', version: null };
	}

	const at = trimmed.indexOf( '@' );
	if ( at === -1 ) {
		return { slug: trimmed, version: null };
	}

	const slug = trimmed.slice( 0, at ).trim();
	const version = trimmed.slice( at + 1 ).trim() || null;
	return { slug, version };
}

/**
 * @param {string} raw
 * @return {Record<string, string>}
 */
function parseKeyValuePairs( raw ) {
	const map = {};
	const parts = String( raw ).split( ',' );

	for ( const part of parts ) {
		const piece = part.trim();
		if ( ! piece ) {
			continue;
		}

		const eq = piece.indexOf( '=' );
		if ( eq === -1 ) {
			continue;
		}

		const key = piece.slice( 0, eq ).trim();
		const value = piece.slice( eq + 1 ).trim();
		if ( key && value ) {
			map[ key ] = value;
		}
	}

	return map;
}

/**
 * @param {string|undefined|null} envValue
 * @return {Array<{ slug: string, version: string|null }>}
 */
function parseComponentListEnv( envValue ) {
	if ( ! envValue ) {
		return [];
	}

	return envValue
		.split( ',' )
		.map( parseSlugVersionToken )
		.filter( ( entry ) => entry.slug );
}

/**
 * @return {Array<{ slug: string, version: string|null }>}
 */
function getE2ePluginsFromEnv() {
	return parseComponentListEnv(
		process.env.E2E_PLUGINS || process.env.E2E_PLUGIN_VERSIONS || ''
	);
}

/**
 * @param {string} slug
 * @param {string|null} inlineVersion From slug@version in E2E_THEME / E2E_THEMES
 * @return {string|null}
 */
function resolveThemeVersion( slug, inlineVersion ) {
	if ( inlineVersion ) {
		return inlineVersion;
	}

	const overrides = parseKeyValuePairs( process.env.E2E_THEME_VERSIONS || '' );
	return overrides[ slug ] || null;
}

module.exports = {
	parseSlugVersionToken,
	parseComponentListEnv,
	parseKeyValuePairs,
	getE2ePluginsFromEnv,
	resolveThemeVersion,
};