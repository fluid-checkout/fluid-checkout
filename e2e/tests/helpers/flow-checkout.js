/**
 * flow-checkout — stack prep (theme list: e2e-theme-matrix.js).
 */

const { prepareE2eStack, runWp } = require( './e2e-stack' );

const RUN_SLUG = 'flow-checkout';

function prepareCheckoutFlowStack() {
	prepareE2eStack();
	runWp( 'option update woocommerce_coming_soon no' );
	runWp( 'option update woocommerce_store_pages_only no' );
}

module.exports = {
	RUN_SLUG,
	prepareCheckoutFlowStack,
};