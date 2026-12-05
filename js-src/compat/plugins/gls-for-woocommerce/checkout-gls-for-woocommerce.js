/**
 * Checkout scripts for: GLS for WooCommerce (by GLS).
 */

(function (root, factory) {
	if ( typeof define === 'function' && define.amd ) {
		define([], factory(root));
	} else if ( typeof exports === 'object' ) {
		module.exports = factory(root);
	} else {
		root.CheckoutGLSForWooCommerce = factory(root);
	}
})(typeof global !== 'undefined' ? global : this.window || this.global, function (root) {

	'use strict';

	var $ = jQuery;
	var _hasJQuery = ( $ != null );

	var _hasInitialized = false;
	var _selectionPollIntervalId = null;
	var _legacyPreviousPickupPointId = null;
	var _publicMethods = {};
	var _settings = {
		mapWidgetSelector: '#GLS-pickup-map-widget-root, .GLS-pickup-map-widget-root',
		mapOpenButtonSelector: '.GLS-choose-pickup .sp-trigger-btn',
		mapSearchFieldSelector: '.sp-search__input',
		mapSearchButtonSelector: '.sp-search__btn',
		countryFieldKey: 'country',
		postcodeFieldKey: 'postcode',
		searchAddressFieldSelectorTemplate: '',
		postcodeOnlySearchCountries: [ 'NL', 'PT' ],
		pickupPointIdFieldSelector: '#GLSpickup',
		pickupPointFieldsSelector: 'form.checkout [name="GLSpickup"], form.checkout [name="shipping_pickup_id"], form.checkout [name="shipping_pickup_label"], form.checkout [name="GLS_pickup_extended"]',
		checkoutFormSelector: 'form.checkout',
		selectedShippingMethodFieldSelector: 'input[name^="shipping_method"]:checked, input[type="hidden"][name^="shipping_method"]',
		shippingMethodLabelSelectorTemplate: 'label[for="###FIELD_ID###"]',
		pickupShippingMethodLabelSelector: '[data-has-pickup="1"]',
		legacyMapSelector: '#sw',
		legacyPickupPointIdFieldSelector: '#shipping_pickup_id',
		legacySavePickupPointAction: 'GLS_set_pickup_point',
		selectionPollInterval: 100,
		selectionPollMaxAttempts: 100,
	};



	/**
	 * METHODS
	 */



	/**
	 * Trigger checkout fragments update.
	 */
	var triggerUpdateCheckout = function() {
		// Bail if jQuery is not available
		if ( ! _hasJQuery ) { return; }

		// Trigger update checkout
		$( document.body ).trigger( 'update_checkout' );
	};

	/**
	 * Stop waiting for the selected pickup point to change.
	 */
	var clearSelectionPoll = function() {
		// Bail if not waiting
		if ( null === _selectionPollIntervalId ) { return; }

		// Stop polling
		window.clearInterval( _selectionPollIntervalId );
		_selectionPollIntervalId = null;
	};

	/**
	 * Get the selected pickup point ID from the plugin field.
	 *
	 * @param  {String}  fieldSelector  Selector for the pickup point ID field.
	 *
	 * @return  {String}  The selected pickup point ID, or an empty string when the field is not available.
	 */
	var getPickupPointId = function( fieldSelector ) {
		var pickupPointIdField = document.querySelector( fieldSelector );

		// Bail if field is not available
		if ( ! pickupPointIdField ) { return ''; }

		return pickupPointIdField.value;
	};

	/**
	 * Wait until the plugin saves another pickup point, then trigger checkout update.
	 */
	var maybeTriggerUpdateCheckoutAfterSelection = function() {
		var attempts = 0;

		// Get the selected pickup point ID before the change
		var previousPickupPointId = getPickupPointId( _settings.pickupPointIdFieldSelector );

		// Replace any poll already waiting on a previous click
		clearSelectionPoll();

		// Check the selected pickup point periodically, as the plugin only updates the field after saving it
		_selectionPollIntervalId = window.setInterval( function() {
			attempts++;

			// Maybe trigger checkout update when the selected pickup point changes
			if ( getPickupPointId( _settings.pickupPointIdFieldSelector ) !== previousPickupPointId ) {
				clearSelectionPoll();
				triggerUpdateCheckout();
				return;
			}

			// Stop polling after max attempts
			if ( attempts >= _settings.selectionPollMaxAttempts ) {
				clearSelectionPoll();
			}
		}, _settings.selectionPollInterval );
	};

	/**
	 * Keep the selected pickup point ID before a change on the legacy pickup point map.
	 */
	var maybeSetLegacyPreviousPickupPointId = function() {
		// Bail if already waiting for a change
		if ( null !== _legacyPreviousPickupPointId ) { return; }

		// Keep the selected pickup point ID
		_legacyPreviousPickupPointId = getPickupPointId( _settings.legacyPickupPointIdFieldSelector );
	};

	/**
	 * Maybe trigger checkout update when the legacy pickup point map saves another pickup point.
	 * The plugin also saves the same pickup point again after each checkout update, which must not trigger another update.
	 *
	 * @param  {Event}   _event           An unused `jQuery.Event` object.
	 * @param  {Object}  _xhr             An unused jQuery XHR object.
	 * @param  {Object}  requestSettings  Settings of the completed AJAX request.
	 */
	var maybeTriggerUpdateCheckoutAfterLegacySave = function( _event, _xhr, requestSettings ) {
		// Bail if not waiting for a change
		if ( null === _legacyPreviousPickupPointId ) { return; }

		// Bail if the request has no form data
		if ( ! requestSettings || 'string' !== typeof requestSettings.data ) { return; }

		// Get the request data
		var requestData = new URLSearchParams( requestSettings.data );

		// Bail if not a request to save the pickup point
		if ( _settings.legacySavePickupPointAction !== requestData.get( 'action' ) ) { return; }

		// Bail if the saved pickup point did not change
		if ( _legacyPreviousPickupPointId === ( requestData.get( 'shipping_pickup_id' ) || '' ) ) { return; }

		// Stop waiting for a change and trigger checkout update
		_legacyPreviousPickupPointId = null;
		triggerUpdateCheckout();
	};



	/**
	 * Get a search address field, from which the plugin pickup point map searches pickup points instead of the shipping address.
	 *
	 * @param  {String}  fieldKey  The address field key, such as `postcode`.
	 *
	 * @return  {HTMLElement}  The search address field, if available.
	 */
	var getSearchAddressField = function( fieldKey ) {
		// Bail if no search address fields are set
		if ( ! _settings.searchAddressFieldSelectorTemplate ) { return; }

		return document.querySelector( _settings.searchAddressFieldSelectorTemplate.replace( '###FIELD_KEY###', fieldKey ) );
	};

	/**
	 * Get the name of the country selected in a country field.
	 *
	 * @param  {HTMLElement}  countryField  The country field.
	 *
	 * @return  {String}  The selected country name, or an empty string when not available.
	 */
	var getSelectedCountryName = function( countryField ) {
		// Bail if not a select field with a country selected
		if ( ! countryField || ! countryField.options || countryField.selectedIndex < 0 || '' === countryField.value ) { return ''; }

		return countryField.options[ countryField.selectedIndex ].text.trim();
	};

	/**
	 * Get the text to search a postcode in a country on the plugin pickup point map.
	 *
	 * @param  {String}       postcode      The postcode.
	 * @param  {HTMLElement}  countryField  The country field.
	 *
	 * @return  {String}  The search text.
	 */
	var getPostcodeSearchText = function( postcode, countryField ) {
		// Get the selected country name
		var countryName = getSelectedCountryName( countryField );

		// Bail if no country name is available
		if ( '' === countryName ) { return postcode; }

		// Bail if the map recognizes postcodes of the country, as it then searches the postcode in that country
		if ( -1 !== _settings.postcodeOnlySearchCountries.indexOf( countryField.value ) ) { return postcode; }

		// Search for the postcode before the country name, as a country name before the postcode also matches places named after the country
		return postcode + ' ' + countryName;
	};

	/**
	 * Maybe search pickup points for the country and postcode from the search address fields on the plugin pickup point map.
	 * The map otherwise searches for the address from the checkout fields, which can include parts of the billing address.
	 * Runs after clicks on the map open button with a delay, as the plugin opens the map after this script handles the click.
	 */
	var maybeSearchPickupPointsForPostcode = function() {
		// Get the search postcode field and the map
		var postcodeField = getSearchAddressField( _settings.postcodeFieldKey );
		var mapWidget = document.querySelector( _settings.mapWidgetSelector );

		// Bail if the postcode field or the map is not available
		if ( ! postcodeField || ! mapWidget ) { return; }

		// Bail if the postcode is empty
		if ( '' === postcodeField.value.trim() ) { return; }

		// Get the map search elements
		var searchField = mapWidget.querySelector( _settings.mapSearchFieldSelector );
		var searchButton = mapWidget.querySelector( _settings.mapSearchButtonSelector );

		// Bail if the map search elements are not available
		if ( ! searchField || ! searchButton ) { return; }

		// Search for the postcode in the selected country, replacing the search the map starts when opened
		// Otherwise the map lists places to choose from for postcodes used in more than one country
		searchField.value = getPostcodeSearchText( postcodeField.value.trim(), getSearchAddressField( _settings.countryFieldKey ) );
		searchButton.click();
	};



	/**
	 * Maybe clear the pickup point from the plugin fields when placing an order with a shipping method without pickup points.
	 * The plugin pickup point map keeps the pickup point in its fields after changing to another shipping method, and the plugin saves it to the order.
	 *
	 * @return  {Boolean}  Always `true`, so the order is placed.
	 */
	var maybeClearPickupPointFieldsBeforePlaceOrder = function() {
		// Get the selected shipping method field
		var shippingMethodField = document.querySelector( _settings.selectedShippingMethodFieldSelector );

		// Bail if no shipping method is selected
		if ( ! shippingMethodField || ! shippingMethodField.id ) { return true; }

		// Get the selected shipping method label
		var shippingMethodLabel = document.querySelector( _settings.shippingMethodLabelSelectorTemplate.replace( '###FIELD_ID###', shippingMethodField.id ) );

		// Bail if the selected shipping method allows pickup points
		if ( shippingMethodLabel && shippingMethodLabel.querySelector( _settings.pickupShippingMethodLabelSelector ) ) { return true; }

		// Get the plugin pickup point fields
		var pickupPointFields = document.querySelectorAll( _settings.pickupPointFieldsSelector );

		// Iterate pickup point fields
		for ( var i = 0; i < pickupPointFields.length; i++ ) {
			// Clear the pickup point
			pickupPointFields[ i ].value = '';
		}

		return true;
	};



	/**
	 * Handle document clicks and route to the appropriate function.
	 *
	 * @param  {Event}  e  Click event.
	 */
	var handleClick = function( e ) {
		// OPEN PICKUP POINT MAP
		if ( e.target.closest( _settings.mapOpenButtonSelector ) ) {
			window.setTimeout( maybeSearchPickupPointsForPostcode, 0 );
		}
		// PICKUP POINT MAP
		else if ( e.target.closest( _settings.mapWidgetSelector ) ) {
			maybeTriggerUpdateCheckoutAfterSelection();
		}
		// LEGACY PICKUP POINT MAP
		else if ( e.target.closest( _settings.legacyMapSelector ) ) {
			maybeSetLegacyPreviousPickupPointId();
		}
	};



	/**
	 * Initialize component and set related handlers.
	 *
	 * @param  {Object}  options  Optional settings passed from PHP, merged with the default settings.
	 */
	_publicMethods.init = function( options ) {
		// Bail if already initialized
		if ( _hasInitialized ) { return; }

		// Merge settings
		_settings = FCUtils.extendObject( _settings, options );

		// Add event listeners
		window.addEventListener( 'click', handleClick, true );

		// Maybe add jQuery event listeners
		if ( _hasJQuery ) {
			// Update checkout after the legacy pickup point map saves another pickup point
			$( document ).on( 'ajaxComplete', maybeTriggerUpdateCheckoutAfterLegacySave );

			// Clear the pickup point before placing the order, as WooCommerce triggers this event only on the checkout form
			$( _settings.checkoutFormSelector ).on( 'checkout_place_order', maybeClearPickupPointFieldsBeforePlaceOrder );
		}

		_hasInitialized = true;
	};



	//
	// Public APIs
	//
	return _publicMethods;

});
