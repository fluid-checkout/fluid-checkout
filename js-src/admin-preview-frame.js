/**
 * Keep pages shown in the admin preview frame inside the preview.
 *
 * DEPENDS ON:
 * - FCUtils // Utility functions
 */
(function (root, factory) {
	if ( typeof define === 'function' && define.amd ) {
		define([], factory(root));
	} else if ( typeof exports === 'object' ) {
		module.exports = factory(root);
	} else {
		root.FCAdminPreviewFrame = factory(root);
	}
})(typeof global !== 'undefined' ? global : this.window || this.global, function (root) {

	'use strict';

	var _hasInitialized = false;
	var _publicMethods = {};
	var _settings = {
		adminOrigin:                  '',
		tokenQueryArg:                'fc_preview',
		tokenHeader:                  'X-FC-Preview',
		previewArgs:                  {},
		shippingMethodsQueryArg:      'fc_preview_shipping_methods',
		sessionFieldsQueryArg:        'fc_preview_session_fields',
		sessionFieldKeys:             [],
		navigablePaths:               [],
		navigableQueryArgs:           [],
		isCartEditable:               false,
		isPlaceOrderEnabled:          false,
		messageSource:                'fc-admin-preview',
		darkModeCssVariables:         {},

		hideHeaderFooterClass:        'fc-admin-preview--hide-header-footer',
		navigableLinksClass:          'fc-admin-preview--navigable-links',
		editableCartClass:            'fc-admin-preview--editable-cart',
		placeOrderEnabledClass:       'fc-admin-preview--place-order-enabled',
		inertActionClass:             'fc-admin-preview__inert-action',
		darkModeClass:                'has-fc-dark-mode',

		stylesId:                     'fc-admin-preview-styles',
		probeId:                      'fc-admin-preview-probe',
		customStylesId:               'fc-custom-styles',

		inertActionSelector:          '.fc-place-order__custom-buttons, .fc-express-checkout, .checkout-button, .fc-cart-action__proceed-checkout, .add_to_cart_button, .single_add_to_cart_button, .wc-block-components-product-button__button',
		frameContainerSelector:       'body :has( > iframe )',
		paymentFieldsSelector:        '#payment',
		cartActionSelector:           '.quantity, .fc-coupon-code__apply, [name="calc_shipping"]',
		placeOrderActionSelector:     '#place_order, .fc-place-order-button',
		quantityFieldSelector:        '.quantity input',
		couponCodeFieldSelector:      'input[name="coupon_code"]',
		linkSelector:                 'a[href], area[href]',
		submitButtonSelector:         'button:not([type="button"]):not([type="reset"]), input[type="submit"], input[type="image"]',
		scriptLinkSelector:           '.woocommerce-terms-and-conditions-link',
		cartLinkSelector:             'a.remove, a.restore-item, a.woocommerce-remove-coupon',
		checkoutFormSelector:         'form.checkout',
		orderPayFormSelector:         'form#order_review',
		shippingCalcFormSelector:     'form.woocommerce-shipping-calculator',
		checkoutFieldSelector:        'input[name]:not([type="hidden"]):not([type="password"]):not([type="submit"]):not([type="button"]):not([type="radio"]:not(:checked)), select[name], textarea[name]',
		checkableFieldSelector:       '[type="checkbox"], [type="radio"]',
		countryFieldSelector:         '.country_to_state',
		fieldByNameSelector:          '[name="###NAME###"]',
		fieldByNameValueSelector:     '[name="###NAME###"][value="###VALUE###"]',
		sessionFieldSelector:         '[name="###NAME###"]:not([type="radio"]:not(:checked))',
		shippingMethodSelector:       '#shipping_method input',
		colorSchemeSelector:          ':root',

		packageIndexAttribute:        'data-index',
	};
	var _cssVariables = {};
	var _colorScheme = '';
	var _hasDarkModeClass = false;
	var _ignoredStyleIds = [];
	var _colorSchemeBodyClasses = {};
	var _shippingMethods = {};
	var _enteredFieldValues = {};
	var _fieldValuesBeforeAction = null;
	var _changedFields = [];
	var _originalFetch = null;
	var _originalXhrOpen = null;
	var _originalSendBeacon = null;



	/**
	 * METHODS
	 */



	/**
	 * Stop an event from reaching other scripts and from running its default action.
	 *
	 * @param {Event}  e  Event to stop.
	 */
	var preventAction = function( e ) {
		// Stop the default action and the other listeners
		e.preventDefault();
		e.stopImmediatePropagation();
	};

	/**
	 * Stop scripts from opening other windows, such as social login popups.
	 *
	 * @return {null}  Always `null`, like browsers return for blocked popups.
	 */
	var preventWindowOpen = function() {
		return null;
	};



	/**
	 * Get a request URL with the preview arguments, and the shipping methods and session field values in the page, when the request is sent to the frontend.
	 *
	 * @param {string}  requestUrl  Request URL, which can be relative to the preview page.
	 *
	 * @return {string}  The request URL with the preview arguments, or the same URL when sent to another origin or when there are no arguments to add.
	 */
	var getPreviewRequestUrl = function( requestUrl ) {
		var url;
		var addedArgs = new URLSearchParams();
		var name;
		var index;
		var field;
		var i;

		// Get request URL, resolving relative URLs from the preview page
		try {
			url = new URL( requestUrl, root.location.href );
		}
		// Bail if the URL is not valid
		catch ( error ) {
			return requestUrl;
		}

		// Bail if the request is sent to another origin, which must not receive the preview token
		if ( root.location.origin !== url.origin ) { return requestUrl; }

		// Iterate preview arguments
		for ( name in _settings.previewArgs ) {
			// Skip arguments the URL already has, such as on WooCommerce AJAX URLs
			if ( url.searchParams.has( name ) ) { continue; }

			// Add preview argument
			addedArgs.set( name, _settings.previewArgs[ name ] );
		}

		// Iterate shipping methods chosen in the page, as preview requests do not keep them for the next requests
		for ( index in _shippingMethods ) {
			addedArgs.set( _settings.shippingMethodsQueryArg + '[' + index + ']', _shippingMethods[ index ] );
		}

		// Iterate session fields, reading their values from the page, as scripts can change them without change events
		for ( i = 0; i < _settings.sessionFieldKeys.length; i++ ) {
			// Get session field, the checked one for radio buttons
			field = document.querySelector( _settings.sessionFieldSelector.replace( '###NAME###', CSS.escape( _settings.sessionFieldKeys[ i ] ) ) );

			// Skip fields not in the page
			if ( ! field ) { continue; }

			// Add session field value
			addedArgs.set( _settings.sessionFieldsQueryArg + '[' + _settings.sessionFieldKeys[ i ] + ']', field.value );
		}

		// Bail if there are no arguments to add
		if ( ! addedArgs.toString() ) { return requestUrl; }

		// Add the arguments after the existing ones, keeping the existing ones as they are
		url.search = ( url.search ? url.search + '&' : '?' ) + addedArgs.toString();

		return url.href;
	};

	/**
	 * Get whether a request URL is same-origin as the preview page.
	 *
	 * @param {string}  requestUrl  Request URL, which can be relative to the preview page.
	 *
	 * @return {boolean}  Whether the request is same-origin.
	 */
	var isSameOriginRequestUrl = function( requestUrl ) {
		// Compare the origins, resolving relative URLs from the preview page
		try {
			return root.location.origin === new URL( requestUrl, root.location.href ).origin;
		}
		// Treat URLs that are not valid as other origins
		catch ( error ) {
			return false;
		}
	};

	/**
	 * Get request headers with the preview token header for same-origin requests.
	 *
	 * @param {HeadersInit}  headers  Existing request headers.
	 *
	 * @return {Headers}  Headers including the preview token.
	 */
	var getHeadersWithPreviewToken = function( headers ) {
		var nextHeaders = new Headers( headers || undefined );

		// Set the preview token header when available
		if ( _settings.previewArgs[ _settings.tokenQueryArg ] ) {
			nextHeaders.set( _settings.tokenHeader, _settings.previewArgs[ _settings.tokenQueryArg ] );
		}

		return nextHeaders;
	};

	/**
	 * Send `fetch` requests with the preview arguments when sent to the frontend.
	 *
	 * @param {string|URL|Request}  resource  Request URL or request object.
	 * @param {Object}              options   Request options.
	 *
	 * @return {Promise}  The response promise.
	 */
	var fetchWithPreviewArgs = function( resource, options ) {
		var requestUrl = resource instanceof Request ? resource.url : String( resource );
		var previewRequestUrl = getPreviewRequestUrl( requestUrl );
		var nextOptions;

		// Bail with the original request when sent to another origin
		if ( ! isSameOriginRequestUrl( requestUrl ) ) { return _originalFetch.call( root, resource, options ); }

		// Copy options and set the preview token header
		nextOptions = options ? FCUtils.extendObject( {}, options ) : {};
		nextOptions.headers = getHeadersWithPreviewToken( nextOptions.headers || ( resource instanceof Request ? resource.headers : undefined ) );

		// Maybe copy request objects with the new URL, keeping their method, headers and body
		if ( resource instanceof Request ) {
			return _originalFetch.call( root, new Request( previewRequestUrl, resource ), nextOptions );
		}

		// Send the request to the URL with the preview arguments
		return _originalFetch.call( root, previewRequestUrl, nextOptions );
	};

	/**
	 * Open `XMLHttpRequest` requests with the preview arguments when sent to the frontend, including jQuery AJAX requests.
	 *
	 * @param {string}  method  Request method.
	 * @param {string}  url     Request URL.
	 */
	var openXhrWithPreviewArgs = function( method, url ) {
		var args = Array.prototype.slice.call( arguments );
		var result;

		// Use the request URL with the preview arguments, keeping the other arguments as they are
		args[ 1 ] = getPreviewRequestUrl( String( url ) );

		// Open the request
		result = _originalXhrOpen.apply( this, args );

		// Handle ready state changes before the page scripts, which add their handlers when sending the request
		this.addEventListener( 'readystatechange', handleXhrReadyStateChange );

		// Maybe set the preview token header on same-origin requests after `open`, before `send`
		if ( isSameOriginRequestUrl( String( args[ 1 ] ) ) && _settings.previewArgs[ _settings.tokenQueryArg ] ) {
			// Set the header, which the browser can reject in some request states
			try {
				this.setRequestHeader( _settings.tokenHeader, _settings.previewArgs[ _settings.tokenQueryArg ] );
			}
			// Ignore headers the browser rejects for this request state
			catch ( error ) {
				// Intentionally empty
			}
		}

		return result;
	};

	/**
	 * Send beacon requests with the preview arguments when sent to the frontend.
	 *
	 * @param {string}  url   Request URL.
	 * @param {*}       data  Request data.
	 *
	 * @return {boolean}  Whether the browser queued the request.
	 */
	var sendBeaconWithPreviewArgs = function( url, data ) {
		return _originalSendBeacon.call( root.navigator, getPreviewRequestUrl( String( url ) ), data );
	};



	/**
	 * Forward a message to the settings page holding the frame.
	 *
	 * @param  {Object}  data  Message payload without the shared source field.
	 */
	var postToAdmin = function( data ) {
		// Bail if not shown in a frame, or the admin origin is not available
		if ( root.parent === root || ! _settings.adminOrigin ) { return; }

		// Send the message to the admin page, with the message source
		data.source = _settings.messageSource;
		root.parent.postMessage( data, _settings.adminOrigin );
	};

	/**
	 * Maybe send the ready message to the admin page, with the color scheme of the page, when the preview is shown in its frame.
	 */
	var maybeSendReadyMessage = function() {
		// Send ready message to the admin page, with the color scheme the page has before the admin page forces one
		postToAdmin( { type: 'ready', colorScheme: _hasDarkModeClass ? 'dark' : 'light' } );
	};



	/**
	 * Get the key of a field value, with the value for checkboxes and radio buttons, as their fields can share the same name.
	 *
	 * @param {Object}  fieldValue  Field value, with the field name, value, checked state and package index.
	 *
	 * @return {string}  Field value key.
	 */
	var getFieldValueKey = function( fieldValue ) {
		return null !== fieldValue.checked ? fieldValue.name + '=' + fieldValue.value : fieldValue.name;
	};

	/**
	 * Get the value of a checkout field.
	 *
	 * @param {HTMLElement}  field  Checkout field.
	 *
	 * @return {Object}  Field value, with the field name, value, checked state and package index of shipping methods.
	 */
	var getFieldValue = function( field ) {
		return { name: field.name, value: field.value, checked: field.matches( _settings.checkableFieldSelector ) ? field.checked : null, packageIndex: field.matches( _settings.shippingMethodSelector ) ? field.getAttribute( _settings.packageIndexAttribute ) : null };
	};

	/**
	 * Send the values entered in the checkout fields to the admin page, which sends them back after the page preview reloads.
	 *
	 * @param {HTMLFormElement}  form  Checkout form.
	 */
	var sendFieldValues = function( form ) {
		var countryFieldNames;
		var values;

		// Get the names of the country fields in the page
		countryFieldNames = Array.prototype.map.call( form.querySelectorAll( _settings.countryFieldSelector ), function( field ) {
			return field.name;
		} );

		// Get the entered values with the country fields first, so they are set again before the state fields they replace
		values = Object.keys( _enteredFieldValues ).map( function( key ) {
			return _enteredFieldValues[ key ];
		} ).sort( function( a, b ) {
			return ( -1 !== countryFieldNames.indexOf( b.name ) ) - ( -1 !== countryFieldNames.indexOf( a.name ) );
		} );

		// Send field values to the admin page
		postToAdmin( { type: 'fieldValues', values: values } );
	};

	/**
	 * Maybe keep the values of the checkout fields before a visitor action, to record the values that the action changes once the page scripts handle it.
	 *
	 * @param {HTMLElement}  changedField  (optional) Field that the action changed directly, the target of input and change events.
	 */
	var maybeKeepFieldValuesBeforeAction = function( changedField ) {
		var form = document.querySelector( _settings.checkoutFormSelector );
		var fields;
		var fieldValue;
		var i;

		// Bail if not a checkout page
		if ( ! form ) { return; }

		// Maybe keep the field that the action changed directly
		if ( changedField ) {
			_changedFields.push( changedField );
		}

		// Bail if the values are already kept for another event of the same action
		if ( _fieldValuesBeforeAction ) { return; }

		// Get fields, and start keeping their values
		fields = form.querySelectorAll( _settings.checkoutFieldSelector );
		_fieldValuesBeforeAction = {};

		// Iterate fields
		for ( i = 0; i < fields.length; i++ ) {
			// Keep the field value
			fieldValue = getFieldValue( fields[ i ] );
			_fieldValuesBeforeAction[ getFieldValueKey( fieldValue ) ] = fieldValue;
		}

		// Record the changes after the page scripts handle the action
		root.setTimeout( recordChangedFieldValues );
	};

	/**
	 * Record the field values that a visitor action changed, in the field itself and in the visible fields that page scripts change in response, such as the state field after a country change.
	 * Values that the page fills without a visitor action, such as saved addresses and pickup locations from checkout updates, are not recorded, so they are not set in other fields after the page preview reloads.
	 */
	var recordChangedFieldValues = function() {
		var form = document.querySelector( _settings.checkoutFormSelector );
		var fieldValuesBefore = _fieldValuesBeforeAction;
		var changedFields = _changedFields;
		var fieldValues = {};
		var hasChanged = false;
		var fields;
		var fieldValue;
		var key;
		var i;

		// Bail if not a checkout page, or no values are kept before an action, as they were already recorded
		if ( ! form || ! fieldValuesBefore ) { return; }

		// Clear the values and fields kept for the action
		_fieldValuesBeforeAction = null;
		_changedFields = [];

		// Get fields after the action
		fields = form.querySelectorAll( _settings.checkoutFieldSelector );

		// Iterate fields
		for ( i = 0; i < fields.length; i++ ) {
			// Get the field value
			fieldValue = getFieldValue( fields[ i ] );
			key = getFieldValueKey( fieldValue );
			fieldValues[ key ] = fieldValue;

			// Skip fields that the action did not change, except the fields it changed directly, as their change events can come after the change, such as for autofill
			if ( -1 === changedFields.indexOf( fields[ i ] ) && fieldValuesBefore[ key ] && fieldValuesBefore[ key ].value === fieldValue.value && fieldValuesBefore[ key ].checked === fieldValue.checked ) { continue; }

			// Skip hidden fields that page scripts changed in response to the action, such as billing fields that mirror the shipping fields
			if ( -1 === changedFields.indexOf( fields[ i ] ) && ! FCUtils.isElementVisible( fields[ i ] ) ) { continue; }

			// Record the value
			_enteredFieldValues[ key ] = fieldValue;
			hasChanged = true;
		}

		// Iterate field values before the action
		for ( key in fieldValuesBefore ) {
			// Skip fields still in the page
			if ( fieldValues[ key ] ) { continue; }

			// Remove the values of fields that the action removed, such as radio buttons no longer checked and the state field of countries without states
			delete _enteredFieldValues[ key ];
			hasChanged = true;
		}

		// Maybe send the field values to the admin page
		if ( hasChanged ) {
			sendFieldValues( form );
		}
	};

	/**
	 * Set the values entered in the checkout fields before the page preview reloaded.
	 *
	 * @param {Array}  values  Field values, each with the field name, value, checked state and package index, with the country fields first.
	 */
	var setFieldValues = function( values ) {
		var form = document.querySelector( _settings.checkoutFormSelector );
		var hasChanged = false;
		var field;
		var i;

		// Bail if not a checkout page
		if ( ! form ) { return; }

		// Iterate field values
		for ( i = 0; i < values.length; i++ ) {
			// Record the value, so the values of fields not in the page are sent again with the values entered in the page
			_enteredFieldValues[ getFieldValueKey( values[ i ] ) ] = values[ i ];

			// Get the field, matching checkboxes and radio buttons by their value too
			field = form.querySelector( ( null !== values[ i ].checked ? _settings.fieldByNameValueSelector : _settings.fieldByNameSelector ).replace( '###NAME###', CSS.escape( values[ i ].name ) ).replace( '###VALUE###', CSS.escape( values[ i ].value ) ) );

			// Maybe remember shipping methods not in the page yet, such as pickup locations shown after the checkout update, to send them with the next requests
			if ( ! field && null !== values[ i ].packageIndex ) {
				_shippingMethods[ values[ i ].packageIndex ] = values[ i ].value;
			}

			// Skip fields no longer in the page, such as fields that settings changes removed, and fields that already have the value
			if ( ! field || ( null !== values[ i ].checked ? values[ i ].checked === field.checked : values[ i ].value === field.value ) ) { continue; }

			// Maybe set the checked state of checkboxes and radio buttons
			if ( null !== values[ i ].checked ) {
				field.checked = values[ i ].checked;
			}
			// Otherwise, set the value
			else {
				field.value = values[ i ].value;
			}

			// Let other scripts know about the change, such as to replace the state field when the country changes
			field.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			hasChanged = true;
		}

		// Maybe update the checkout, so the order summary and the step review texts show the values
		if ( hasChanged ) {
			form.dispatchEvent( new Event( 'update' ) );
		}
	};

	/**
	 * Set the values entered in the checkout fields before the page preview reloaded, once the page scripts set up the fields.
	 *
	 * @param {Array}  values  Field values, each with the field name, value, checked state and package index, with the country fields first.
	 */
	var setFieldValuesWhenLoaded = function( values ) {
		// Maybe wait for the page scripts to set up the fields, such as the country fields that replace the state fields
		if ( 'complete' !== document.readyState ) {
			root.addEventListener( 'load', setFieldValuesWhenLoaded.bind( null, values ), { once: true } );
		}
		// Maybe wait for the jQuery ready callbacks of the page scripts, which can run after the page loads
		else if ( root.jQuery ) {
			root.jQuery( setFieldValues.bind( null, values ) );
		}
		// Otherwise, set the values right away
		else {
			setFieldValues( values );
		}
	};



	/**
	 * Add CSS variables to a style sheet, as a map of selectors to CSS variable names and values.
	 * Rules and values are added through the CSS object model, so values cannot add other rules.
	 *
	 * @param {CSSStyleSheet}  sheet      Style sheet.
	 * @param {Object}         variables  CSS variables by selector.
	 */
	var addCssVariablesRules = function( sheet, variables ) {
		var selector;
		var name;
		var rule;

		// Iterate selectors
		for ( selector in variables ) {
			// Add an empty rule for the selector
			try {
				rule = sheet.cssRules[ sheet.insertRule( selector + '{}', sheet.cssRules.length ) ];
			}
			// Skip selectors that are not valid, such as selectors the browser does not support
			catch ( error ) {
				continue;
			}

			// Iterate CSS variables of the selector
			for ( name in variables[ selector ] ) {
				// Skip properties other than CSS variables
				if ( 0 !== name.indexOf( '--' ) ) { continue; }

				// Set the CSS variable, which the CSS object model ignores when the value is not valid
				rule.style.setProperty( name, variables[ selector ][ name ] );
			}
		}
	};

	/**
	 * Get the CSS variables that force the color scheme: the dark mode values for the dark scheme, or no value for the light scheme so the default colors apply.
	 *
	 * @return {Object}  CSS variables by selector.
	 */
	var getColorSchemeCssVariables = function() {
		var variables = {};
		var name;

		// Bail if the color scheme is not forced
		if ( 'light' !== _colorScheme && 'dark' !== _colorScheme ) { return variables; }

		// Define CSS variables of the color scheme selector
		variables[ _settings.colorSchemeSelector ] = {};

		// Iterate dark mode CSS variables
		for ( name in _settings.darkModeCssVariables ) {
			variables[ _settings.colorSchemeSelector ][ name ] = 'dark' === _colorScheme ? _settings.darkModeCssVariables[ name ] : 'initial';
		}

		return variables;
	};

	/**
	 * Keep the side cart drawer open on the side cart settings preview canvas.
	 */
	var maybeKeepSideCartOpenForAdminPreview = function() {
		// Bail if the page is not the side cart preview canvas
		if ( ! document.body.classList.contains( 'fc-admin-preview--side-cart-canvas' ) ) { return; }

		// Bail if the side cart script is not available yet
		if ( 'undefined' === typeof SideCart || 'function' !== typeof SideCart.open ) { return; }

		SideCart.open();
	};

	/**
	 * Update the preview styles with the CSS variables of the color scheme, then the CSS variables set by the admin page, which override them.
	 */
	var updatePreviewStyles = function() {
		var styleElement = document.getElementById( _settings.stylesId );

		// Maybe add the style element at the end of the body, so its rules come after the page styles
		if ( ! styleElement ) {
			styleElement = document.createElement( 'style' );
			styleElement.id = _settings.stylesId;
			document.body.appendChild( styleElement );
		}

		// Remove the previous rules
		while ( styleElement.sheet.cssRules.length ) {
			styleElement.sheet.deleteRule( 0 );
		}

		// Add the CSS variables
		addCssVariablesRules( styleElement.sheet, getColorSchemeCssVariables() );
		addCssVariablesRules( styleElement.sheet, _cssVariables );

		maybeKeepSideCartOpenForAdminPreview();
	};

	/**
	 * Force the color scheme of the page preview, or keep the color scheme of the page.
	 *
	 * @param {string}  scheme  `light` or `dark`, or any other value to keep the color scheme of the page.
	 */
	var setColorScheme = function( scheme ) {
		// Remember the color scheme for the preview styles
		_colorScheme = scheme;

		// Add or remove the dark mode class, as some styles also depend on it
		document.body.classList.toggle( _settings.darkModeClass, 'dark' === scheme || ( 'light' !== scheme && _hasDarkModeClass ) );

		// Update the CSS variables of the color scheme
		updatePreviewStyles();

		// Update the body classes of the color scheme
		setColorSchemeBodyClasses( _colorSchemeBodyClasses );
	};

	/**
	 * Add or remove body classes of the page preview.
	 *
	 * @param {Object}  classes  Whether each class is added, by class name.
	 */
	var setBodyClasses = function( classes ) {
		var className;

		// Iterate classes
		for ( className in classes ) {
			document.body.classList.toggle( className, true === classes[ className ] );
		}
	};

	/**
	 * Add or remove the body classes of the color scheme that the page preview shows, forced or its own.
	 *
	 * @param {Object}  classes  Whether each class is added, by color scheme (`light` or `dark`) and class name.
	 */
	var setColorSchemeBodyClasses = function( classes ) {
		// Remember the classes, used again when the color scheme changes
		_colorSchemeBodyClasses = classes;

		// Add or remove the classes of the color scheme that the page shows
		setBodyClasses( _colorSchemeBodyClasses[ document.body.classList.contains( _settings.darkModeClass ) ? 'dark' : 'light' ] || {} );
	};

	/**
	 * Disable or enable the styles of style elements.
	 *
	 * @param {Array}    ids         IDs of the style elements.
	 * @param {boolean}  isDisabled  Whether to disable the styles.
	 */
	var setStyleElementsDisabled = function( ids, isDisabled ) {
		var styleElement;
		var i;

		// Iterate style elements
		for ( i = 0; i < ids.length; i++ ) {
			styleElement = document.getElementById( ids[ i ] );

			// Maybe disable or enable the styles of the element
			if ( styleElement && styleElement.sheet ) {
				styleElement.sheet.disabled = isDisabled;
			}
		}
	};

	/**
	 * Ignore the styles of style elements, replacing the ones ignored before.
	 *
	 * @param {Array}  ids  IDs of the style elements to ignore.
	 */
	var setIgnoredStyleIds = function( ids ) {
		// Use the styles of the elements ignored before again
		setStyleElementsDisabled( _ignoredStyleIds, false );

		// Ignore the styles of the new elements
		_ignoredStyleIds = ids;
		setStyleElementsDisabled( _ignoredStyleIds, true );
	};

	/**
	 * Send the computed value of a CSS property value in the page preview to the admin page, such as a font size in pixels.
	 * Values are computed on a hidden text field, which gets the theme styles for text fields.
	 *
	 * @param {number|string}  requestId  Request ID from the admin page, sent back with the value.
	 * @param {string}         property   CSS property name.
	 * @param {string}         value      CSS property value.
	 */
	var sendComputedCssValue = function( requestId, property, value ) {
		var probe = document.getElementById( _settings.probeId );
		var computedValue = '';

		// Maybe add the hidden text field
		if ( ! probe ) {
			probe = document.createElement( 'input' );
			probe.type = 'text';
			probe.id = _settings.probeId;
			probe.hidden = true;
			document.body.appendChild( probe );
		}

		// Set the value on the hidden text field
		probe.style.setProperty( property, value );

		// Maybe get the computed value, unless the value is not valid for the property
		if ( probe.style.getPropertyValue( property ) ) {
			computedValue = root.getComputedStyle( probe ).getPropertyValue( property );
		}

		// Remove the value from the hidden text field
		probe.style.removeProperty( property );

		// Send the computed value to the admin page
		postToAdmin( { type: 'computedCssValue', requestId: requestId, value: computedValue } );
	};

	/**
	 * Send the computed values of CSS variables for each color scheme to the admin page, read from a hidden element with a class whose styles set them.
	 * The CSS variables set by the admin page do not apply while reading the values, and the ignored style elements stay ignored.
	 *
	 * @param {number|string}  requestId     Request ID.
	 * @param {string}         className     Class of the element whose styles set the CSS variables.
	 * @param {Array}          names         CSS variable names.
	 * @param {Array}          colorSchemes  Color schemes to read the values for, `light` or `dark`.
	 */
	var sendComputedCssVariables = function( requestId, className, names, colorSchemes ) {
		var values = {};
		var probe;
		var colorScheme;
		var cssVariables;
		var computedStyle;
		var i;
		var j;

		// Add the hidden element with the class
		probe = document.createElement( 'div' );
		probe.className = className;
		probe.hidden = true;
		document.body.appendChild( probe );

		// Remember the color scheme and the CSS variables set by the admin page, restored after reading the values
		colorScheme = _colorScheme;
		cssVariables = _cssVariables;

		// Read the values, restoring the page preview afterwards
		try {
			// Ignore the CSS variables set by the admin page while reading the values
			_cssVariables = {};

			// Iterate color schemes
			for ( i = 0; i < colorSchemes.length; i++ ) {
				// Use the color scheme, then get the styles of the hidden element
				setColorScheme( colorSchemes[ i ] );
				computedStyle = root.getComputedStyle( probe );
				values[ colorSchemes[ i ] ] = {};

				// Iterate CSS variables
				for ( j = 0; j < names.length; j++ ) {
					values[ colorSchemes[ i ] ][ names[ j ] ] = computedStyle.getPropertyValue( names[ j ] ).trim();
				}
			}
		}
		// Restore the CSS variables and the color scheme set by the admin page, also when reading the values fails
		finally {
			_cssVariables = cssVariables;
			setColorScheme( colorScheme );

			// Remove the hidden element
			probe.remove();
		}

		// Send the computed values to the admin page
		postToAdmin( { type: 'computedCssVariables', requestId: requestId, values: values } );
	};



	/**
	 * Refresh the custom styles of the page from a fresh render, such as after the admin page changes style settings, without reloading the page.
	 */
	var refreshCustomStyles = function() {
		// Get a fresh render of the page, use its custom styles unless the request fails, then let the admin page know
		fetch( root.location.href, { credentials: 'same-origin' } )
			.then( function( response ) { return response.ok ? response.text() : Promise.reject( response ); } )
			.then( replaceCustomStyles )
			.then( sendStylesRefreshedMessage, sendStylesRefreshedMessage );
	};

	/**
	 * Replace the custom styles of the page with the custom styles of a fresh render.
	 *
	 * @param {string}  html  HTML of the fresh render.
	 */
	var replaceCustomStyles = function( html ) {
		var newStyleElement = new DOMParser().parseFromString( html, 'text/html' ).getElementById( _settings.customStylesId );
		var styleElement = document.getElementById( _settings.customStylesId );

		// Maybe add the custom styles element, as pages without custom styles have none
		if ( ! styleElement ) {
			styleElement = document.createElement( 'style' );
			styleElement.id = _settings.customStylesId;
			document.head.appendChild( styleElement );
		}

		// Replace the custom styles, or clear them when the fresh render has none
		styleElement.textContent = newStyleElement ? newStyleElement.textContent : '';
	};

	/**
	 * Send the styles refreshed message to the admin page, which shows the page preview as busy until then.
	 */
	var sendStylesRefreshedMessage = function() {
		// Send styles refreshed message to the admin page
		postToAdmin( { type: 'stylesRefreshed' } );
	};



	/**
	 * Check whether a link points to the current page, which only changes the URL fragment or is handled by scripts within the page.
	 *
	 * @param {HTMLAnchorElement}  link  Link element.
	 *
	 * @return {boolean}  Whether the link points to the current page.
	 */
	var isCurrentPageLink = function( link ) {
		return root.location.origin === link.origin && root.location.pathname === link.pathname && root.location.search === link.search;
	};

	/**
	 * Check whether a link opens a page that may open in the preview.
	 *
	 * @param {HTMLAnchorElement}  link  Link element.
	 *
	 * @return {boolean}  Whether the link opens a navigable page.
	 */
	var isNavigableLink = function( link ) {
		var argNames = Array.from( new URLSearchParams( link.search ).keys() );
		var i;

		// Bail if the link opens another site
		if ( root.location.origin !== link.origin ) { return false; }

		// Bail if the link points to the current page
		if ( isCurrentPageLink( link ) ) { return false; }

		// Iterate query arguments of the link
		for ( i = 0; i < argNames.length; i++ ) {
			// Bail if the link has query arguments other than the preview arguments and the navigable query arguments, as those links run actions such as removing cart items
			if ( ! _settings.previewArgs.hasOwnProperty( argNames[ i ] ) && -1 === _settings.navigableQueryArgs.indexOf( argNames[ i ] ) ) { return false; }
		}

		// Iterate navigable paths
		for ( i = 0; i < _settings.navigablePaths.length; i++ ) {
			// Accept the link when its path starts with the navigable path
			if ( 0 === link.pathname.indexOf( _settings.navigablePaths[ i ] ) ) { return true; }
		}

		return false;
	};

	/**
	 * Open the page of a link in the preview, with the preview arguments.
	 *
	 * @param {Event}              e     Click event.
	 * @param {HTMLAnchorElement}  link  Link element.
	 */
	var openLinkInPreview = function( e, link ) {
		// Stop the default navigation, which would open the page without the preview arguments
		e.preventDefault();

		// Open the page with the preview arguments
		root.location.href = getPreviewRequestUrl( link.href );
	};

	/**
	 * Check whether a link is a script link or a link that scripts handle within the page, such as cart links of editable carts.
	 *
	 * @param {HTMLAnchorElement}  link  Link element.
	 *
	 * @return {boolean}  Whether scripts handle the link within the page.
	 */
	var isScriptLink = function( link ) {
		return 'javascript:' === link.protocol || link.matches( _settings.scriptLinkSelector ) || ( _settings.isCartEditable && link.matches( _settings.cartLinkSelector ) );
	};

	/**
	 * Check whether the preview stops a link, so it shows the not-allowed cursor.
	 *
	 * @param {HTMLAnchorElement}  link  Link element.
	 *
	 * @return {boolean}  Whether the link is stopped.
	 */
	var isStoppedLink = function( link ) {
		// Bail if the link opens in the preview
		if ( isNavigableLink( link ) ) { return false; }

		// Bail if the link points to the current page
		if ( isCurrentPageLink( link ) ) { return false; }

		return ! isScriptLink( link );
	};

	/**
	 * Check whether the preview stops a submit button, as forms do not submit from the preview.
	 * Buttons of the checkout and order pay forms are left out, as placing orders has its own styles, and so are the cart actions of editable carts, which scripts handle.
	 *
	 * @param {HTMLElement}  button  Submit button.
	 *
	 * @return {boolean}  Whether the submit button is stopped.
	 */
	var isStoppedSubmitButton = function( button ) {
		return !! button.form && ! button.form.matches( _settings.checkoutFormSelector ) && ! button.form.matches( _settings.orderPayFormSelector ) && ! ( _settings.isCartEditable && button.closest( _settings.cartActionSelector ) );
	};

	/**
	 * Maybe stop a link from navigating away from the preview page.
	 *
	 * @param {Event}              e     Click or auxiliary click event.
	 * @param {HTMLAnchorElement}  link  Link element.
	 */
	var maybePreventLinkNavigation = function( e, link ) {
		// Bail if the link points to the current page
		if ( isCurrentPageLink( link ) ) { return; }

		// Maybe only stop the default action of script links and links that scripts handle within the page, such as cart links of editable carts, so their scripts still run
		if ( isScriptLink( link ) ) {
			e.preventDefault();
		}
		// Otherwise, stop the link scripts too, such as social login scripts that open other windows
		else {
			preventAction( e );
		}
	};



	/**
	 * Handle document clicks, including middle clicks, and route to the appropriate handler.
	 * Navigable links only open on clicks, as middle clicks would open them in other tabs.
	 *
	 * @param {Event}  e  Click or auxiliary click event.
	 */
	var handleClick = function( e ) {
		var matchedElement;

		// NAVIGABLE LINKS
		if ( 'click' === e.type && ( matchedElement = e.target.closest( _settings.linkSelector ) ) && isNavigableLink( matchedElement ) ) {
			openLinkInPreview( e, matchedElement );
		}
		// INERT ACTIONS
		else if ( e.target.closest( _settings.inertActionSelector ) ) {
			preventAction( e );
		}
		// CART ACTIONS
		else if ( ! _settings.isCartEditable && e.target.closest( _settings.cartActionSelector ) ) {
			preventAction( e );
		}
		// PLACE ORDER ACTIONS
		else if ( ! _settings.isPlaceOrderEnabled && e.target.closest( _settings.placeOrderActionSelector ) ) {
			preventAction( e );
		}
		// EMBEDDED FRAMES
		else if ( e.target.closest( _settings.frameContainerSelector ) && ! ( _settings.isPlaceOrderEnabled && e.target.closest( _settings.paymentFieldsSelector ) ) ) {
			preventAction( e );
		}
		// LINKS
		else if ( matchedElement = e.target.closest( _settings.linkSelector ) ) {
			maybePreventLinkNavigation( e, matchedElement );
		}
	};

	/**
	 * Whether keyboard events should not forward admin shortcuts to the settings page.
	 *
	 * @param  {Element}  target  Event target.
	 * @return {boolean}
	 */
	var isAdminShortcutBlockedTarget = function( target ) {
		// Bail if target is missing
		if ( ! target || ! target.tagName ) { return false; }

		// Bail if the target is a text area or select field
		if ( 'TEXTAREA' === target.tagName || 'SELECT' === target.tagName ) { return true; }

		// Bail if the target is a text-like input
		if ( 'INPUT' === target.tagName && -1 !== [ 'text', 'search', 'url', 'tel', 'email', 'password', 'number', 'color' ].indexOf( ( target.type || 'text' ).toLowerCase() ) ) { return true; }

		return !! target.isContentEditable;
	};

	/**
	 * Whether the event key is Cmd or Ctrl.
	 *
	 * @param  {KeyboardEvent}  e  Keyboard event.
	 * @return {boolean}
	 */
	var isShortcutModifierKey = function( e ) {
		return FCUtils.keyboardKeys.COMMAND_OR_WINDOWS === e.key || FCUtils.keyboardKeys.CONTROL === e.key || 'MetaLeft' === e.code || 'MetaRight' === e.code || 'ControlLeft' === e.code || 'ControlRight' === e.code;
	};

	/**
	 * Forward admin keyboard shortcuts to the settings page holding the frame.
	 *
	 * @param  {KeyboardEvent}  e  Key down event.
	 * @return {boolean}  Whether an admin shortcut was handled.
	 */
	var maybeForwardAdminShortcut = function( e ) {
		var isExpandShortcut;
		var isHeaderFooterShortcut;
		var isGuestShortcut;
		var isLoggedInShortcut;
		var isSaveShortcut;
		var isShiftShortcut;

		// Bail if not shown in a frame, or the admin origin is not available
		if ( root.parent === root || ! _settings.adminOrigin ) { return false; }

		// Get the pressed shortcut
		isExpandShortcut = ( e.metaKey || e.ctrlKey ) && e.shiftKey && ! e.altKey && 'p' === e.key.toLowerCase();
		isHeaderFooterShortcut = ( e.metaKey || e.ctrlKey ) && e.shiftKey && ! e.altKey && 'h' === e.key.toLowerCase();
		isGuestShortcut = ( e.metaKey || e.ctrlKey ) && e.shiftKey && ! e.altKey && 'g' === e.key.toLowerCase();
		isLoggedInShortcut = ( e.metaKey || e.ctrlKey ) && e.shiftKey && ! e.altKey && 'l' === e.key.toLowerCase();
		isSaveShortcut = ( e.metaKey || e.ctrlKey ) && ! e.altKey && ! e.shiftKey && 's' === e.key.toLowerCase();
		isShiftShortcut = isExpandShortcut || isHeaderFooterShortcut || isGuestShortcut || isLoggedInShortcut;

		// Bail if no admin shortcut was pressed
		if ( ! isShiftShortcut && ! isSaveShortcut ) { return false; }

		// Bail if running a preview shortcut while the user is typing in a field
		if ( isShiftShortcut && isAdminShortcutBlockedTarget( e.target ) ) { return false; }

		// Stop the browser shortcut and keep it inside the settings page flow
		preventAction( e );

		// EXPAND PREVIEW
		if ( isExpandShortcut ) {
			postToAdmin( { type: 'adminShortcut', shortcut: 'expandPreview' } );
		}
		// TOGGLE HEADER AND FOOTER
		else if ( isHeaderFooterShortcut ) {
			postToAdmin( { type: 'adminShortcut', shortcut: 'toggleHeaderFooter' } );
		}
		// GUEST MODE
		else if ( isGuestShortcut ) {
			postToAdmin( { type: 'adminShortcut', shortcut: 'previewGuest' } );
		}
		// LOGGED-IN MODE
		else if ( isLoggedInShortcut ) {
			postToAdmin( { type: 'adminShortcut', shortcut: 'previewLoggedIn' } );
		}
		// SAVE SETTINGS
		else if ( isSaveShortcut ) {
			postToAdmin( { type: 'adminShortcut', shortcut: 'saveSettings' } );
		}

		return true;
	};

	/**
	 * Forward Cmd/Ctrl hold start to the settings page so shortcut hints can show.
	 *
	 * @param  {KeyboardEvent}  e  Key down event.
	 */
	var maybeForwardModifierHoldStart = function( e ) {
		// Bail if this is not Cmd or Ctrl
		if ( ! isShortcutModifierKey( e ) ) { return; }

		// Bail on key repeat while the key is already held
		if ( e.repeat ) { return; }

		// Send modifier hold start message to the admin page
		postToAdmin( { type: 'adminShortcut', shortcut: 'modifierHoldStart' } );
	};

	/**
	 * Forward Cmd/Ctrl release to the settings page so shortcut hints can hide.
	 *
	 * @param  {KeyboardEvent}  e  Key up event.
	 */
	var maybeForwardModifierHoldEnd = function( e ) {
		// Bail if this is not Cmd or Ctrl
		if ( ! isShortcutModifierKey( e ) ) { return; }

		// Bail while the other modifier is still held
		if ( e.metaKey || e.ctrlKey ) { return; }

		// Send modifier hold end message to the admin page
		postToAdmin( { type: 'adminShortcut', shortcut: 'modifierHoldEnd' } );
	};

	/**
	 * Hide shortcut hints on the settings page when focus leaves the preview frame.
	 */
	var handleWindowBlur = function() {
		// Send modifier hold end message to the admin page
		postToAdmin( { type: 'adminShortcut', shortcut: 'modifierHoldEnd' } );
	};

	/**
	 * Handle document key down events and route to the appropriate handler.
	 * Quantity changes and coupon codes are inert unless the cart is editable, as the preview starts again from the dummy cart on each request.
	 *
	 * @param {Event}  e  Key down event.
	 */
	var handleKeyDown = function( e ) {
		// MODIFIER HOLD
		maybeForwardModifierHoldStart( e );

		// CHECKOUT FIELDS
		maybeKeepFieldValuesBeforeAction();

		// ADMIN SHORTCUTS
		if ( maybeForwardAdminShortcut( e ) ) {
			return;
		}
		// QUANTITY FIELDS
		else if ( ! _settings.isCartEditable && FCUtils.keyboardKeys.TAB !== e.key && e.target.closest( _settings.quantityFieldSelector ) ) {
			preventAction( e );
		}
		// COUPON CODE FIELDS
		else if ( ! _settings.isCartEditable && FCUtils.keyboardKeys.ENTER === e.key && e.target.closest( _settings.couponCodeFieldSelector ) ) {
			preventAction( e );
		}
	};

	/**
	 * Handle document key up events and route to the appropriate handler.
	 *
	 * @param {Event}  e  Key up event.
	 */
	var handleKeyUp = function( e ) {
		// MODIFIER HOLD
		maybeForwardModifierHoldEnd( e );
	};

	/**
	 * Handle document before input events and route to the appropriate handler.
	 *
	 * @param {Event}  e  Before input event.
	 */
	var handleBeforeInput = function( e ) {
		// QUANTITY FIELDS
		if ( ! _settings.isCartEditable && e.target.closest( _settings.quantityFieldSelector ) ) {
			preventAction( e );
		}
	};

	/**
	 * Handle document input and change events and route to the appropriate handler.
	 * Shipping methods are remembered by package index, to send them with the next requests.
	 *
	 * @param {Event}  e  Input or change event.
	 */
	var handleChange = function( e ) {
		// SHIPPING METHODS
		if ( e.target.matches( _settings.shippingMethodSelector ) ) {
			_shippingMethods[ e.target.getAttribute( _settings.packageIndexAttribute ) ] = e.target.value;
		}

		// CHECKOUT FIELDS
		maybeKeepFieldValuesBeforeAction( e.target );
	};

	/**
	 * Handle document mouse down and up events and route to the appropriate handler.
	 * Enhanced fields change their values on these events without sending change events, such as select2 dropdowns.
	 */
	var handleMouseDownUp = function() {
		// CHECKOUT FIELDS
		maybeKeepFieldValuesBeforeAction();
	};

	/**
	 * Handle document mouse over events and route to the appropriate handler.
	 * Stopped links and submit buttons are marked when the pointer reaches them, so they show the not-allowed cursor like the other inert actions, also in content that scripts replace.
	 *
	 * @param {Event}  e  Mouse over event.
	 */
	var handleMouseOver = function( e ) {
		var matchedElement;

		// LINKS
		if ( matchedElement = e.target.closest( _settings.linkSelector ) ) {
			matchedElement.classList.toggle( _settings.inertActionClass, isStoppedLink( matchedElement ) );
		}
		// SUBMIT BUTTONS
		else if ( matchedElement = e.target.closest( _settings.submitButtonSelector ) ) {
			matchedElement.classList.toggle( _settings.inertActionClass, isStoppedSubmitButton( matchedElement ) );
		}
	};

	/**
	 * Handle ready state changes of `XMLHttpRequest` requests and route to the appropriate handler.
	 * Field values that a visitor action changed are recorded when requests finish, before page scripts fill fields with the response.
	 */
	var handleXhrReadyStateChange = function() {
		// CHECKOUT FIELDS
		if ( XMLHttpRequest.DONE === this.readyState ) {
			recordChangedFieldValues();
		}
	};

	/**
	 * Handle form submissions, which are stopped as forms must not submit from the preview.
	 *
	 * @param {Event}  e  Submit event.
	 */
	var handleSubmit = function( e ) {
		// Bail if submitting the checkout or order pay form while placing orders is enabled, so the page scripts place or pay for the order
		if ( _settings.isPlaceOrderEnabled && ( e.target.matches( _settings.checkoutFormSelector ) || e.target.matches( _settings.orderPayFormSelector ) ) ) { return; }

		// Bail if submitting the shipping calculator of editable carts, so the page scripts update the shipping address
		if ( _settings.isCartEditable && e.target.matches( _settings.shippingCalcFormSelector ) ) { return; }

		// Stop the form submission
		preventAction( e );
	};

	/**
	 * Handle messages and route to the appropriate handler.
	 *
	 * @param {MessageEvent}  e  Message event.
	 */
	var handleMessage = function( e ) {
		// Bail if the message does not come from the admin page holding the frame
		if ( root.parent !== e.source || _settings.adminOrigin !== e.origin || ! e.data || _settings.messageSource !== e.data.source ) { return; }

		// SET HEADER AND FOOTER VISIBILITY
		if ( 'setHeaderFooterVisibility' === e.data.type ) {
			document.body.classList.toggle( _settings.hideHeaderFooterClass, true !== e.data.visible );
		}
		// SET FIELD VALUES
		else if ( 'setFieldValues' === e.data.type ) {
			setFieldValuesWhenLoaded( e.data.values );
		}
		// SET CSS VARIABLES
		else if ( 'setCssVariables' === e.data.type ) {
			_cssVariables = e.data.variables;
			updatePreviewStyles();
		}
		// SET COLOR SCHEME
		else if ( 'setColorScheme' === e.data.type ) {
			setColorScheme( e.data.scheme );
		}
		// SET BODY CLASSES
		else if ( 'setBodyClasses' === e.data.type ) {
			setBodyClasses( e.data.classes );
		}
		// SET COLOR SCHEME BODY CLASSES
		else if ( 'setColorSchemeBodyClasses' === e.data.type ) {
			setColorSchemeBodyClasses( e.data.classes );
		}
		// SET IGNORED STYLE IDS
		else if ( 'setIgnoredStyleIds' === e.data.type ) {
			setIgnoredStyleIds( e.data.ids );
		}
		// GET COMPUTED CSS VALUE
		else if ( 'getComputedCssValue' === e.data.type ) {
			sendComputedCssValue( e.data.requestId, e.data.property, e.data.value );
		}
		// GET COMPUTED CSS VARIABLES
		else if ( 'getComputedCssVariables' === e.data.type ) {
			sendComputedCssVariables( e.data.requestId, e.data.className, e.data.names, e.data.colorSchemes );
		}
		// REFRESH STYLES
		else if ( 'refreshStyles' === e.data.type ) {
			refreshCustomStyles();
		}
		// RELOAD
		else if ( 'reload' === e.data.type ) {
			root.location.reload();
		}
	};



	/**
	 * Initialize the script.
	 *
	 * @param {Object}  options  Optional settings passed from PHP. Will be merged with the default settings when provided.
	 */
	_publicMethods.init = function( options ) {
		// Bail if already initialized
		if ( _hasInitialized ) { return; }

		// Merge settings
		_settings = FCUtils.extendObject( _settings, options );

		// Stop scripts from opening other windows
		root.open = preventWindowOpen;

		// Keep the dark mode class of the page, to restore it when the color scheme is no longer forced
		_hasDarkModeClass = document.body.classList.contains( _settings.darkModeClass );

		// Mark the page when links open pages in the preview, the cart can be changed or orders can be placed, so their actions do not look inert
		document.body.classList.toggle( _settings.navigableLinksClass, 0 < _settings.navigablePaths.length );
		document.body.classList.toggle( _settings.editableCartClass, _settings.isCartEditable );
		document.body.classList.toggle( _settings.placeOrderEnabledClass, _settings.isPlaceOrderEnabled );

		// Add event listeners
		window.addEventListener( 'click', handleClick, true );
		window.addEventListener( 'auxclick', handleClick, true ); // Middle clicks open links in new tabs
		window.addEventListener( 'mousedown', handleMouseDownUp, true );
		window.addEventListener( 'mouseup', handleMouseDownUp, true );
		window.addEventListener( 'mouseover', handleMouseOver, true );
		window.addEventListener( 'keydown', handleKeyDown, true );
		window.addEventListener( 'keyup', handleKeyUp, true );
		window.addEventListener( 'blur', handleWindowBlur );
		window.addEventListener( 'beforeinput', handleBeforeInput, true );
		window.addEventListener( 'input', handleChange, true );
		window.addEventListener( 'change', handleChange, true );
		window.addEventListener( 'submit', handleSubmit, true );
		window.addEventListener( 'message', handleMessage, true );

		// Send requests to the frontend with the preview arguments, from jQuery and any other script
		_originalFetch = root.fetch;
		_originalXhrOpen = root.XMLHttpRequest.prototype.open;
		_originalSendBeacon = root.navigator.sendBeacon;
		root.fetch = fetchWithPreviewArgs;
		root.XMLHttpRequest.prototype.open = openXhrWithPreviewArgs;
		root.navigator.sendBeacon = sendBeaconWithPreviewArgs;

		// Let the admin page know the preview is ready
		maybeSendReadyMessage();

		// Open the side cart drawer after SideCart.init runs on window load
		window.addEventListener( 'load', maybeKeepSideCartOpenForAdminPreview );

		_hasInitialized = true;
	};



	//
	// Public APIs
	//
	return _publicMethods;

} );
