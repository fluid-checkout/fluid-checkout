/**
 * Which Fluid Checkout product line this Playwright tree belongs to.
 * Derived from the plugin repository folder name only (no env override).
 */

const path = require( 'path' );

/**
 * @return {'lite' | 'pro'}
 */
function getE2eProductLine() {
	const pluginRoot = path.join( __dirname, '../../..' );
	const slug = path.basename( pluginRoot );

	if ( slug === 'fluid-checkout-pro' ) {
		return 'pro';
	}

	if ( slug === 'fluid-checkout' ) {
		return 'lite';
	}

	throw new Error(
		`e2e-product: expected plugin root "fluid-checkout" or "fluid-checkout-pro", got "${ slug }" (${ pluginRoot })`
	);
}

module.exports = {
	getE2eProductLine,
};