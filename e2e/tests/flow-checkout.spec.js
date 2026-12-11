/**
 * flow-checkout — complete an order with default payment methods, per theme.
 *
 * npm run test:e2e -- flow-checkout --project=flow-checkout
 */

const { registerFeatureThemeTests } = require( './helpers/e2e-register-theme-tests' );
const { RUN_SLUG, prepareCheckoutFlowStack } = require( './helpers/flow-checkout' );
const { runCheckout } = require( './helpers/flow-checkout-flow' );

registerFeatureThemeTests( {
	runSlug: RUN_SLUG,
	testTitlePrefix: 'flow checkout',
	prepareStack: prepareCheckoutFlowStack,
	timeoutMs: 180000,
	run: runCheckout,
} );