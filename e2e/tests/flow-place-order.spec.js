/**
 * flow-place-order — Lite checkout smoke (default theme).
 * One order: Northveld Mug, Direct bank transfer, then the order received page.
 * Runs in the default Playwright `e2e` project (see e2e/playwright.projects.js).
 */

const { test, expect } = require( '@playwright/test' );

/**
 * Fill a field when it is on screen.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string} selector
 * @param {string} value
 */
async function fillIfVisible( page, selector, value ) {
	const field = page.locator( selector );
	if ( await field.count() && await field.first().isVisible() ) {
		await field.first().fill( value );
	}
}

/**
 * Set a country select, including when Select2 hides the native control.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string} selector
 */
async function selectCountryIfPresent( page, selector ) {
	const field = page.locator( selector );
	if ( ! await field.count() ) {
		return;
	}
	await field.first().selectOption( 'AT', { force: true } );
}

/**
 * Type the address fields that are visible on the current step.
 *
 * @param {import('@playwright/test').Page} page
 */
async function fillVisibleCheckoutFields( page ) {
	await fillIfVisible( page, '#billing_email', 'guest.checkout@example.test' );
	await fillIfVisible( page, '#billing_first_name', 'Anna' );
	await fillIfVisible( page, '#billing_last_name', 'Huber' );
	await fillIfVisible( page, '#shipping_first_name', 'Anna' );
	await fillIfVisible( page, '#shipping_last_name', 'Huber' );
	await fillIfVisible( page, '#billing_phone', '431234567' );
	await fillIfVisible( page, '#shipping_address_1', 'Stephansplatz 1' );
	await fillIfVisible( page, '#billing_address_1', 'Stephansplatz 1' );
	await fillIfVisible( page, '#shipping_city', 'Vienna' );
	await fillIfVisible( page, '#billing_city', 'Vienna' );
	await fillIfVisible( page, '#shipping_postcode', '1010' );
	await fillIfVisible( page, '#billing_postcode', '1010' );
	await selectCountryIfPresent( page, '#shipping_country' );
	await selectCountryIfPresent( page, '#billing_country' );
}

/**
 * Choose the first available shipping method when the step shows one.
 *
 * @param {import('@playwright/test').Page} page
 */
async function chooseShippingMethod( page ) {
	const method = page.locator( 'input.shipping_method' ).first();
	if ( await method.count() && await method.isVisible() ) {
		await method.check();
	}
}

test( 'add a product and place an order with an offline gateway', async function( { page } ) {
	await page.goto( '/product/northveld-mug/' );
	const productId = await page.locator( 'button[name="add-to-cart"], input[name="add-to-cart"]' ).first().getAttribute( 'value' );
	await page.goto( '/?add-to-cart=' + productId );

	await page.goto( '/checkout/' );
	await expect( page ).toHaveURL( /\/checkout\/?/ );

	// Contact, shipping, then billing. Stop when the offline gateway is on screen.
	for ( let step = 0; step < 4; step++ ) {
		await fillVisibleCheckoutFields( page );
		await chooseShippingMethod( page );

		const gateway = page.locator( '#payment_method_bacs' );
		if ( await gateway.count() && await gateway.isVisible() ) {
			break;
		}

		const next = page.locator( '[data-step-next]:visible' ).first();
		await expect( next ).toBeVisible();
		await next.click();
		const overlay = page.locator( '.blockOverlay' );
		if ( await overlay.count() ) {
			await overlay.first().waitFor( { state: 'hidden', timeout: 20000 } ).catch( function() {} );
		}
	}

	await fillVisibleCheckoutFields( page );
	await chooseShippingMethod( page );

	const gateway = page.locator( '#payment_method_bacs' );
	await expect( gateway ).toBeVisible();
	await gateway.check();

	await page.locator( '#place_order' ).click();
	await page.waitForURL( /order-received/ );

	await expect( page.getByRole( 'heading', { name: 'Order received' } ) ).toBeVisible();
	await expect( page.getByText( 'Thank you. Your order has been received.' ) ).toBeVisible();
	await expect( page.getByText( 'Order #:' ) ).toBeVisible();
	await expect( page.getByText( 'Direct bank transfer' ) ).toBeVisible();
} );
