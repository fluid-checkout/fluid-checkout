/**
 * Manage checkout front-end instant validation.
 *
 * DEPENDS ON:
 * - jQuery // Interact with WooCommerce events
 * - FCUtils // Utility functions
 */

(function (root, factory) {
	if ( typeof define === 'function' && define.amd ) {
		define([], factory(root));
	} else if ( typeof exports === 'object' ) {
		module.exports = factory(root);
	} else {
		root.CheckoutValidation = factory(root);
	}
})(typeof global !== 'undefined' ? global : this.window || this.global, function (root) {

	'use strict';

	var $ = jQuery;
	var _hasJQuery = ( $ != null );

	var _hasInitialized = false;
	var _publicMethods = {};
	var _validationTypes = {};
	var _settings = {
		bodyClass:                               'fc-checkout-validation--active',
		formSelector:                            'form.checkout',
		formRowSelector:                         '.form-row, .shipping-method__package',
		inputWrapperSelector:                    '.woocommerce-input-wrapper, .form-row',
		validateFieldsSelector:                  '.input-text, .input-checkbox, input[type="date"], select, .shipping-method__options',
		referenceNodeSelector:                   '.input-text, .input-checkbox, input[type="date"], select, .shipping-method__options', // Usually same as `validateFieldsSelector`
		clearValidationCountryChangedSelector:   '#state, #shipping_state, #billing_state',
		alwaysValidateFieldsSelector:            '',

		select2Selector:                         '.select2, .select2-hidden-accessible',
		select2WrapperSelector:                  '.select2-container',
		selectTomSelector:                       '.ts-hidden-accessible',
		selectTomWrapperSelector:                '.ts-wrapper',
		selectTomControlSelector:                '.ts-wrapper .ts-control',
		formElementSelector:                     'form',
		inputSelector:                           'input',
		textInputSelector:                       'input.input-text, input[type="text"]',
		selectSelector:                          'select',
		billingCountrySelector:                  '#billing_country, [name="billing_country"]',
		shippingCountrySelector:                 '#shipping_country, [name="shipping_country"]',
		customCountrySelectorTemplate:           '####PREFIX###_country, [name="###PREFIX###_country"]',
		defaultCountrySelector:                  '#country, [name="country"], select.country_select',

		typeRequiredSelector:                    '.validate-required',
		typeEmailSelector:                       '.validate-email',
		typePostcodeSelector:                    '.validate-postcode',
		postcodeTextInputSelector:               '.validate-postcode input.input-text, .validate-postcode input[type="text"]',
		typeConfirmationSelector:                '[data-confirm-with]',
		typeShippingMethodSelector:              '.shipping-method__package',

		postcodeRules:                           null,
		numericInputCountries:                   [],

		validClass:                              'woocommerce-validated',
		invalidClass:                            'woocommerce-invalid',
		errorMessageClass:                       'fc-inline-error',

		validationMessages: {
			required:                            'This is a required field.',
			email:                               'This is not a valid email address.',
			confirmation:                        'This field does not match the related field value.',
			postcode:                            'Please enter a valid postcode / ZIP.',
		},
	};



	/**
	 * METHODS
	 */



	/**
	 * Check if field is hidden to the user.
	 * @param  {Field}  field  Field to test visibility.
	 * @return {Boolean}       True if field is hidden to the user.
	 */
	var isFieldHidden = function( field ) {
		return ( field.offsetParent === null );
	};



	/**
	 * Check if field is in allow list for always validate.
	 * @param  {Field}  field  Field to test for allow list.
	 * @return {Boolean}       True if field is in allow list for always validate.
	 */
	var isAlwaysValidate = function( field ) {
		// Bail if field not found or selector empty
		if ( ! field || ! _settings.alwaysValidateFieldsSelector ) { return false; }

		// Check if field is in allow list
		if ( field.matches( _settings.alwaysValidateFieldsSelector ) ) { return true; }
		return false;
	};



	/**
	 * Get the form-row element related to the field.
	 * @param  {Field}  field  Form field.
	 * @return {Element}       Form row related to the passed field.
	 */
	var getFormRow = function( field ) {
		// Bail if field not valid
		if ( !field ) { return; }

		return field.closest( _settings.formRowSelector );
	};



	/**
	 * Add markup for inline message of required fields.
	 * @param  {Field}   field         Field to validate.
	 * @param  {Element} formRow       Form row related to the field.
	 * @param  {String}  message       Message to add.
	 * @param  {String}  invalidClass  Type of error used to identify which message is related to which error.
	 */
	var addInlineMessage = function( field, formRow, message, invalidClass ) {
		// Bail if field not valid
		if ( ! field ) { return; }

		// Bail if message is empty
		if ( ! message || message.length == 0 ) { return; }

		var inputWrapper = field.closest( _settings.inputWrapperSelector ) || formRow;
		var referenceNode = inputWrapper.querySelector( _settings.referenceNodeSelector );

		// Change reference field for select2
		if ( isSelect2Field( field ) ) {
			var newReference = field.parentNode.querySelector( _settings.select2WrapperSelector );
			if ( newReference ) { referenceNode = newReference; }
		}

		// Change reference field for TomSelect control element 
		if ( isSelectTomField( field ) ) {
			var newReference = field.parentNode.querySelector( _settings.selectTomWrapperSelector );
			if ( newReference ) { referenceNode = newReference; }
		}

		// Change reference field for checkbox
		if ( isCheckboxField( field ) ) {
			var newReference = field.closest( _settings.inputWrapperSelector );
			if ( newReference ) { referenceNode = newReference.lastChild; }
		}

		// Create message element and add it after the field.
		var parent = referenceNode.parentNode;
		var elementId = field.id + '-invalid-' + invalidClass;
		var element = document.createElement( 'span' );
		element.className = _settings.errorMessageClass + ' invalid-' + invalidClass;
		element.id = elementId;
		element.innerText = message;
		parent.insertBefore( element, referenceNode.nextSibling );

		// Add aria-describedby attribute to the field
		var describedbyValue = field.getAttribute( 'aria-describedby' );
		describedbyValue = describedbyValue ? describedbyValue : '';
		field.setAttribute( 'aria-describedby', describedbyValue + ' ' + elementId );
	};


	/**
	 * Remove inline message from the field.
	 * @param  {Field}    field         Field to validate.
	 * @param  {Element}  formRow       Form row related to the field.
	 * @param  {String}   invalidClass  Type of error used to identify which message is related to which error.
	 */
	var removeInlineMessage = function( field, formRow, invalidClass ) {
		var messageElements = formRow.querySelectorAll( 'span.' + _settings.errorMessageClass + '.invalid-' + invalidClass );
		for ( var messageIndex = 0; messageIndex < messageElements.length; messageIndex++ ) {
			var messageElement = messageElements[ messageIndex ];
			var elementId = messageElement.id;

			// Maybe remove validation `aria-describedby` attribute from the field
			if ( elementId ) {
				var describedbyValue = field.getAttribute( 'aria-describedby' );
				describedbyValue = describedbyValue ? describedbyValue : '';
				field.setAttribute( 'aria-describedby', describedbyValue.replace( ' ' + elementId, '' ) );
			}

			// Remove message
			messageElements[ messageIndex ].parentNode.removeChild( messageElements[ messageIndex ] );
		}
	}



	/**
	 * Check field is a select2 element.
	 * @param  {Field}  field     Field to check.
	 * @return {Boolean}          True if field is select2.
	 */
	var isSelect2Field = function( field ) {
		if ( field.closest( _settings.select2Selector ) ) { return true; }
		return false;
	};

	/**
	 * Check field is a TomSelect element.
	 * @param  {Field}  field     Field to check.
	 * @return {Boolean}          True if field is a TomSelect element.
	 */
	var isSelectTomField = function( field ) {
		if ( field.closest( _settings.selectTomSelector ) ) { return true; }
		return false;
	};

	/**
	 * Tom Select fires events on the combobox input inside `.ts-control`; the canonical value is on the hidden `select.ts-hidden-accessible`.
	 * @param  {Element}  field  Event target or element to test.
	 * @return {Boolean}         True if this is the Tom Select control input (not the native select).
	 */
	var isSelectTomControlInput = function( field ) {
		if ( ! field || ! field.matches || ! field.matches( _settings.inputSelector ) ) { return false; }
		return !! field.closest( _settings.selectTomControlSelector );
	};

	/**
	 * Check if field is a select field.
	 * @param  {Element}  field  Field to check.
	 * @return {Boolean}         True if is a select field.
	 */
	var isSelectField = function( field ) {
		if ( field.matches( _settings.selectSelector ) ) { return true; }
		return false;
	};

	/**
	 * Check if field is a checkbox field.
	 * @param  {Element}  field  Field to check.
	 * @return {Boolean}         True if is a checkbox field.
	 */
	var isCheckboxField = function( field ) {
		if ( field.matches( 'input[type="checkbox"]' ) ) { return true; }
		return false;
	};



	/**
	 * Check if field has value.
	 * @param  {Field}   field  Field to check.
	 * @return {Boolean}        True if field has value.
	 */
	_publicMethods.hasValue = function( field ) {
		// Check for select fields
		if ( isSelectField( field ) ) {
			if ( field.options && field.selectedIndex > -1 && field.options[ field.selectedIndex ].value != '' ) {
				return true;
			}
			else {
				return false;
			}
		}

		// Check for checkbox fields
		if ( isCheckboxField( field ) ) {
			return field.checked;
		}

		// Check for all other fields
		if ( field.value != '' ) { return true; }

		return false;
	};



	/**
	 * Check if form row is required.
	 * @param  {Field}    field            Field for validation.
	 * @param  {Element}  formRow          Form row element.
	 * @param  {String}   validationEvent  Event that triggered the validation.
	 * @return {Boolean}                   Whether the field is required or not.
	 */
	var isRequiredField = function( field, formRow, validationEvent ) {
		if ( ! formRow.matches( _settings.typeRequiredSelector ) ) { return false; }
		return true;
	};

	/**
	 * Validate required field.
	 * @param  {Field}    field            Field for validation.
	 * @param  {Element}  formRow          Form row element.
	 * @param  {String}   validationEvent  Event that triggered the validation.
	 * @return {Boolean}                   Whether the required field has a value or not.
	 */
	var validateRequired = function( field, formRow, validationEvent ) {
		// Bail if field does not have a value
		if ( ! _publicMethods.hasValue( field ) ) { return { valid: false, message: _settings.validationMessages.required }; }

		return { valid: true };
	};



	/**
	 * Check if form row is email field.
	 * @param  {Field}    field            Field for validation.
	 * @param  {Element}  formRow          Form row element.
	 * @param  {String}   validationEvent  Event that triggered the validation.
	 * @return {Boolean}                   Whether the field is an email address field.
	 */
	var isEmailField = function( field, formRow, validationEvent ) {
		if ( ! formRow.matches( _settings.typeEmailSelector ) ) { return false; }
		return true;
	};

	/**
	 * Validate email field.
	 * @param  {Field}    field            Field for validation.
	 * @param  {Element}  formRow          Form row element.
	 * @param  {String}   validationEvent  Event that triggered the validation.
	 * @return {Boolean}                   Whether the field has a valid email address value.
	 */
	var validateEmail = function( field, formRow, validationEvent ) {
		// Bail if does not have value
		if ( ! _publicMethods.hasValue( field ) ) { return { valid: true }; }

		/* https://stackoverflow.com/questions/2855865/jquery-validate-e-mail-address-regex */
		var emailPattern = new RegExp(/^((([a-z]|\d|[!#\$%&'\*\+\-\/=\?\^_`{\|}~]|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])+(\.([a-z]|\d|[!#\$%&'\*\+\-\/=\?\^_`{\|}~]|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])+)*)|((\x22)((((\x20|\x09)*(\x0d\x0a))?(\x20|\x09)+)?(([\x01-\x08\x0b\x0c\x0e-\x1f\x7f]|\x21|[\x23-\x5b]|[\x5d-\x7e]|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])|(\\([\x01-\x09\x0b\x0c\x0d-\x7f]|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF]))))*(((\x20|\x09)*(\x0d\x0a))?(\x20|\x09)+)?(\x22)))@((([a-z]|\d|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])|(([a-z]|\d|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])([a-z]|\d|-|\.|_|~|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])*([a-z]|\d|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])))\.)+(([a-z]|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])|(([a-z]|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])([a-z]|\d|-|\.|_|~|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])*([a-z]|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])))\.?$/i);

		// Validate email value
		if ( ! emailPattern.test( field.value ) ) { return { valid: false, message: _settings.validationMessages.email }; }

		return { valid: true };
	};



	/**
	 * Whether a postcode contains characters WooCommerce rejects before country rules run.
	 *
	 * @param   {string}  postcode  Postcode to check.
	 * @return  {boolean}           True when characters outside letters, digits, spaces, and hyphens remain.
	 */
	var hasDisallowedPostcodeCharacters = function( postcode ) {
		// Bail if postcode is missing
		if ( null === postcode || 'undefined' === typeof postcode ) { return false; }

		var stripped = String( postcode ).replace( /[\s\-A-Za-z0-9]/g, '' );
		return stripped.trim().length > 0;
	};

	/**
	 * Find the country field related to a postcode input.
	 *
	 * @param   {Element}       field  Postcode input.
	 * @param   {Element}       form   Form that contains the postcode input.
	 * @return  {Element|null}         Country field, or null when none is found.
	 */
	var getCountryFieldForPostcodeField = function( field, form ) {
		// Bail if field or form is not valid
		if ( ! field || ! form ) { return null; }

		// Get field id and name
		var id = field.id || '';
		var name = field.name || '';

		// Initialize country selector
		var countrySelector = null;

		// Billing postcode field
		if ( id.indexOf( 'billing_' ) === 0 || name.indexOf( 'billing_' ) === 0 ) {
			countrySelector = _settings.billingCountrySelector;
		}
		// Shipping postcode field
		else if ( id.indexOf( 'shipping_' ) === 0 || name.indexOf( 'shipping_' ) === 0 ) {
			countrySelector = _settings.shippingCountrySelector;
		}
		// Custom {prefix}_postcode fields (pickup_, plugin fields, and similar)
		else {
			var customMatch = id.match( /^(.+)_postcode$/ ) || name.match( /^(.+)_postcode$/ );
			var customPrefix = customMatch && customMatch[ 1 ] ? customMatch[ 1 ] : '';

			// Maybe build the country selector from the field prefix
			if ( customPrefix ) {
				// Escape characters that would make querySelector throw
				var safePrefix = ( window.CSS && 'function' === typeof window.CSS.escape ) ? window.CSS.escape( customPrefix ) : customPrefix;
				countrySelector = _settings.customCountrySelectorTemplate.replace( /###PREFIX###/g, safePrefix );
			}
		}

		// Check if country selector is valid
		var found = countrySelector ? form.querySelector( countrySelector ) : null;
		if ( found ) { return found; }

		// Fallback when prefix logic misses or markup is non-standard: unprefixed `country` / `postcode`
		return form.querySelector( _settings.defaultCountrySelector );
	};



	/**
	 * Read the selected country code from a country field.
	 *
	 * @param   {Element}  countryField  Country select or hidden input.
	 * @return  {string}                 Selected country code, or an empty string.
	 */
	var readCountryFieldValue = function( countryField ) {
		// Bail if country field is not valid
		if ( ! countryField ) { return ''; }

		// Check if country field is a select field
		if ( ! countryField.matches( _settings.selectSelector ) ) {
			// Return country code from hidden input
			return countryField.value || '';
		}

		// Get selected country code
		var idx = countryField.selectedIndex;
		var opt = countryField.options[ idx ];

		// Bail if no selected option
		if ( idx < 0 || ! opt ) { return ''; }

		// Return selected country code
		return opt.value || '';
	};


	/**
	 * Insert text at a character offset, same as PHP substr_replace() with a zero length.
	 *
	 * Negative offsets count from the end. Offsets outside the string are clamped.
	 *
	 * @param   {string}  value      String to edit.
	 * @param   {string}  insertion  Text to insert.
	 * @param   {number}  start      Character offset.
	 * @return  {string}             String with the insertion.
	 */
	var insertPostcodeSeparator = function( value, insertion, start ) {
		var length = value.length;

		// Count a negative offset from the end, same as PHP
		if ( start < 0 ) {
			start = length + start;
		}

		// Clamp an offset before the start
		if ( start < 0 ) {
			start = 0;
		}

		// Clamp an offset past the end
		if ( start > length ) {
			start = length;
		}

		return value.slice( 0, start ) + insertion + value.slice( start );
	};

	/**
	 * Format a postcode the same way WooCommerce's wc_format_postcode() does before validation.
	 *
	 * @param   {string}  postcode  Postcode to format.
	 * @param   {string}  country   Country code.
	 * @return  {string}            Formatted postcode.
	 */
	var formatPostcode = function( postcode, country ) {
		var value = String( null === postcode || 'undefined' === typeof postcode ? '' : postcode );
		value = value.trim().toUpperCase().replace( /[\s\-]/g, '' );

		// Insert the separator WooCommerce adds for this country
		switch ( country ) {
			// Space before the last two digits
			case 'SE':
				value = insertPostcodeSeparator( value, ' ', -2 );
				break;
			// Space before the last three characters
			case 'CA':
			case 'GB':
				value = insertPostcodeSeparator( value, ' ', -3 );
				break;
			// Space after the first three characters
			case 'IE':
				value = insertPostcodeSeparator( value, ' ', 3 );
				break;
			// Hyphen before the last three digits
			case 'BR':
			case 'PL':
				value = insertPostcodeSeparator( value, '-', -3 );
				break;
			// Hyphen after the first three digits
			case 'JP':
				value = insertPostcodeSeparator( value, '-', 3 );
				break;
			// Hyphen after the first four digits
			case 'PT':
				value = insertPostcodeSeparator( value, '-', 4 );
				break;
			// ZIP+4 hyphen, dropped when the value has no extra digits
			case 'PR':
			case 'US':
			case 'MN':
				value = insertPostcodeSeparator( value, '-', 5 ).replace( /-+$/, '' );
				break;
			// Space after the first four characters
			case 'NL':
				value = insertPostcodeSeparator( value, ' ', 4 );
				break;
			// Latvia prefix
			case 'LV':
				value = value.replace( /^(LV)?-?(\d+)$/, 'LV-$2' );
				break;
			// Optional country prefix, then a space before the last two digits
			case 'CZ':
			case 'SK':
				value = value.replace( new RegExp( '^(' + country + ')-?(\\d+)$' ), '$1-$2' );
				value = insertPostcodeSeparator( value, ' ', -2 );
				break;
			// Keep a DK prefix attached with a hyphen
			case 'DK':
				value = value.replace( /^(DK)(.+)$/, '$1-$2' );
				break;
		}

		return value.trim();
	};

	/**
	 * Normalize a postcode the same way the matching WooCommerce rule does.
	 *
	 * @param   {string}  postcode        Postcode to normalize.
	 * @param   {string}  normalization   Normalization name from the country rule.
	 * @return  {string}                  Normalized postcode.
	 */
	var normalizePostcodeForRule = function( postcode, normalization ) {
		var value = String( postcode );

		// Remove spaces only, same as WooCommerce removeSpaces
		if ( 'removeSpaces' === normalization ) {
			return value.replace( / /g, '' );
		}

		// Remove spaces and hyphens after trimming, same as WooCommerce removeSpacesAndHyphens
		if ( 'removeSpacesAndHyphens' === normalization ) {
			return value.trim().replace( /[\s\-]/g, '' );
		}

		// Same steps as wc_normalize_postcode(), used by older Ireland rules
		if ( 'wcNormalize' === normalization ) {
			return value.trim().toUpperCase().replace( /[\s\-]/g, '' );
		}

		return value;
	};

	/**
	 * Whether a postcode matches one country rule from WooCommerce.
	 *
	 * Case-insensitive patterns, including NL and CA, use the rule flag instead of a global flag. The value is not trimmed unless that rule's normalization says so.
	 *
	 * @param   {string}  postcode  Postcode to check.
	 * @param   {Object}  rule      Country rule with pattern, and optional flags, normalization, and anchored.
	 * @return  {boolean}           True when the postcode matches, or when the pattern cannot be compiled.
	 */
	var postcodeMatchesCountryRule = function( postcode, rule ) {
		// Bail if the rule has no pattern. WooCommerce accepts the value in that case.
		if ( ! rule || 'string' !== typeof rule.pattern || '' === rule.pattern ) { return true; }

		var subject = normalizePostcodeForRule( postcode, rule.normalization );
		var expression = rule.pattern;

		// Require the whole postcode to match unless this is a legacy unanchored pattern
		if ( false !== rule.anchored ) {
			expression = '^(?:' + rule.pattern + ')$';
		}

		var flags = 'i' === rule.flags ? 'i' : '';

		// Test the pattern
		try {
			return new RegExp( expression, flags ).test( subject );
		}
		// Fail open when the pattern cannot be compiled, same as WooCommerce
		catch ( err ) {
			return true;
		}
	};

	/**
	 * Whether a postcode matches the WooCommerce rule for a country.
	 *
	 * @param   {string}  postcode  Postcode to check.
	 * @param   {string}  country   Country code.
	 * @param   {Object}  rules     Script postcode rules, including countryRules.
	 * @return  {boolean}           True when WooCommerce would accept the postcode.
	 */
	var isPostcodeValidForCountry = function( postcode, country, rules ) {
		// Bail if rules or country is not valid
		if ( ! rules || ! country ) { return true; }

		// Format the same way WooCommerce does before is_postcode()
		var formatted = formatPostcode( postcode, country );

		// Bail if postcode contains disallowed characters
		if ( hasDisallowedPostcodeCharacters( formatted ) ) { return false; }

		var countryRules = rules.countryRules || {};
		var rule = countryRules[ country ];

		// Countries without a format rule are accepted
		if ( ! rule ) { return true; }

		return postcodeMatchesCountryRule( formatted, rule );
	};



	/**
	 * Set inputmode on postcode fields from the selected country.
	 *
	 * @param   {Element}  container  Element that contains the postcode fields.
	 */
	var updatePostcodeInputModesInContainer = function( container ) {
		// Bail if container is not valid
		if ( ! container ) { return; }

		// Get numeric countries. This list is separate from postcodeRules so the keyboard hint still updates when format validation is disabled.
		var numericCountries = _settings.numericInputCountries || [];

		// Get rows
		var rows = container.querySelectorAll( _settings.typePostcodeSelector );

		// Iterate postcode rows
		for ( var rowIndex = 0; rowIndex < rows.length; rowIndex++ ) {
			var row = rows[ rowIndex ];

			// Get input
			var input = row.querySelector( _settings.textInputSelector );

			// Skip rows without a text input
			if ( ! input ) { continue; }

			// Get form
			var form = row.closest( _settings.formElementSelector );

			// Get country field
			var countryField = getCountryFieldForPostcodeField( input, form );

			// Get country code
			var countryCode = readCountryFieldValue( countryField );

			// Skip rows without a selected country
			if ( ! countryCode ) { continue; }

			// Numeric postcode countries use a numeric keyboard
			if ( numericCountries.indexOf( countryCode ) !== -1 ) {
				input.setAttribute( 'inputmode', 'numeric' );
			}
			// Otherwise use a text keyboard
			else {
				input.setAttribute( 'inputmode', 'text' );
			}
		}
	};



	/**
	 * Check whether a form row should use postcode validation.
	 *
	 * @param   {Element}  field             Field to check.
	 * @param   {Element}  formRow           Form row that contains the field.
	 * @param   {string}   validationEvent   Event that triggered validation. Unused by this check.
	 * @return  {boolean}                    True when the row is a postcode field.
	 */
	var isPostcodeFieldRow = function( field, formRow, validationEvent ) {
		// Bail if form row or field does not match postcode selector
		if ( ! formRow || ! formRow.matches( _settings.typePostcodeSelector ) ) { return false; }

		// Bail if field does not match input.input-text or input[type="text"]
		if ( ! field.matches( _settings.textInputSelector ) ) { return false; }

		// Get field id and name
		var fid = field.id || '';
		var fname = field.name || '';

		// Field id or name identifies a postcode input
		if ( fid.indexOf( 'postcode' ) !== -1 || fname.indexOf( 'postcode' ) !== -1 ) { return true; }

		// Get first text input in form row
		var firstText = formRow.querySelector( _settings.textInputSelector );

		// Treat the first text input in the row as the postcode field
		return firstText === field;
	};



	/**
	 * Validate a postcode against the WooCommerce format for the selected country.
	 *
	 * @param   {Element}  field             Postcode input.
	 * @param   {Element}  formRow           Form row that contains the field.
	 * @param   {string}   validationEvent   Event that triggered validation. Unused by this check.
	 * @return  {Object}                     Validation result with valid, and message when invalid.
	 */
	var validatePostcode = function( field, formRow, validationEvent ) {
		// Bail if postcode rules are not valid
		if ( ! _settings.postcodeRules ) { return { valid: true }; }

		// Bail if field does not have a value. Required fields are handled by the required check.
		if ( ! _publicMethods.hasValue( field ) ) { return { valid: true }; }

		// Get form
		var form = formRow.closest( _settings.formElementSelector );
		var countryField = getCountryFieldForPostcodeField( field, form );

		// Bail if country field is not valid
		if ( ! countryField ) { return { valid: true }; }

		// Get country
		var country = readCountryFieldValue( countryField );

		// Bail if country was not selected
		if ( ! country ) { return { valid: true }; }

		// Check if postcode is valid for country
		if ( ! isPostcodeValidForCountry( field.value, country, _settings.postcodeRules ) ) {
			return { valid: false, message: _settings.validationMessages.postcode };
		}

		// Return valid
		return { valid: true };
	};



	/**
	 * Check if form row is a confirmation field.
	 * @param  {Field}    field            Field for validation.
	 * @param  {Element}  formRow          Form row element.
	 * @param  {String}   validationEvent  Event that triggered the validation.
	 * @return {Boolean}                   Whether the field is a confirmation field that is related to another field in the form.
	 */
	var isConfirmationField = function( field, formRow, validationEvent ) {
		if ( ! field.matches( _settings.typeConfirmationSelector ) ) { return false; }
		return true;
	};

	/**
	 * Validate confirmation field.
	 * @param  {Field}    field            Field for validation.
	 * @param  {Element}  formRow          Form row element.
	 * @param  {String}   validationEvent  Event that triggered the validation.
	 * @return {Boolean}                   Whether the confirmation field has the same value as the field it is related to.
	 */
	var validateConfirmation = function( field, formRow, validationEvent ) {
		// Bail if does not have value
		if ( ! _publicMethods.hasValue( field ) ) { return { valid: false }; }

		// Get confirmation field
		var form = formRow.closest( 'form' );
		var confirmWith = form ? form.querySelector( field.getAttribute( 'data-confirm-with' ) ) : null;

		// Validate whether fields do not have the same value
		if ( confirmWith && field.value != confirmWith.value ) { return { valid: false, message: _settings.validationMessages.confirmation }; }

		return { valid: true };
	};

	/**
	 * Check if the form row is a shipping method field wrapper.
	 * @param  {Field}    field            Field for validation.
	 * @param  {Element}  formRow          Form row element.
	 * @param  {String}   validationEvent  Event that triggered the validation.
	 * @return {Boolean}                   Whether the form row is a shipping method field wrapper.
	 */
	 var isShippingMethodField = function( field, formRow, validationEvent ) {
		if ( ! formRow.matches( _settings.typeShippingMethodSelector ) ) { return false; }
		return true;
	};

	/**
	 * Validate shipping method field.
	 * @param  {Field}    field            Field for validation.
	 * @param  {Element}  formRow          Form row element.
	 * @param  {String}   validationEvent  Event that triggered the validation.
	 * @return {Boolean}                   Whether a shipping method has been selected in the form row.
	 */
	var validateShippingMethod = function( field, formRow, validationEvent ) {
		var selectedShippingMethod = formRow.querySelector( 'input[type="radio"]:checked' );

		// Bail if field does not have a value
		if ( ! selectedShippingMethod ) { return { valid: false, message: _settings.validationMessages.required }; }

		return { valid: true };
	};



	/**
	 * Check if field needs validation.
	 * @param  {Field}   field            Field to validate.
	 * @param  {Element} formRow          Form row for validation.
	 * @param  {String}  validationEvent  Event that triggered the validation.
	 * @return {Boolean}                  True if field needs any validation.
	 */
	var needsValidation = function( field, formRow, validationEvent ) {
		// Bail if field should always validate
		if ( isAlwaysValidate( field ) ) { return true; }

		// Test if field needs validation from any validation type
		var validationTypeNames = Object.getOwnPropertyNames( _validationTypes );
		for ( var validationTypeNameIndex = 0; validationTypeNameIndex < validationTypeNames.length; validationTypeNameIndex++ ) {
			var validationTypeName = validationTypeNames[ validationTypeNameIndex ];
			var validationType = _validationTypes[ validationTypeName ];
			if ( validationType.needsValidation( field, formRow, validationEvent ) ) {
				return true;
			}
		}

		return false;
	};



	/**
	 * Process validation results of a field.
	 * @param  {Field}    field              Field to validation.
	 * @param  {Element}  formRow            Form row element.
	 * @param  {Array}    validationResults  Validation results array.
	 * @return {Boolean}                     True if all fields are valid.
	 */
	var processValidationResults = function( field, formRow, validationResults ) {
		// Initialize variables
		var valid = true;

		// Iterate validation results
		var validationResultsNames = Object.getOwnPropertyNames( validationResults );
		for ( var validationResultIndex = 0; validationResultIndex < validationResultsNames.length; validationResultIndex++ ) {
			var validationTypeName = validationResultsNames[ validationResultIndex ];
			var validationType = _validationTypes[ validationTypeName ];
			var result = validationResults[ validationTypeName ].valid;
			var message = validationResults[ validationTypeName ].message;
			var invalidClass = validationType.invalidClass;

			// Remove class and message for the current validation type
			formRow.classList.remove( _settings.invalidClass +'-'+ validationType.invalidClass );
			removeInlineMessage( field, formRow, invalidClass );

			// Maybe set field as invalid
			if ( true !== result ) {
				// Set validation result as invalid
				valid = false;

				// Maybe display inline message and set field as invalid
				if ( null !== result ) {
					// Add inline message
					addInlineMessage( field, formRow, message, invalidClass );

					// Add field validation invalid classes for the validation type
					formRow.classList.add( _settings.invalidClass +'-'+ validationType.invalidClass );
				}
			}
		}

		// Keep base invalid class aligned with type-specific ones (e.g. woocommerce-invalid-postcode) so
		// CSS that keys off .woocommerce-invalid and border rules that match [class*='woocommerce-invalid']
		// stay in sync.
		var hasAnyTypeSpecificInvalid = false;
		var allValidationTypeNames = Object.getOwnPropertyNames( _validationTypes );

		// Iterate validation types
		for ( var validationTypeIndex = 0; validationTypeIndex < allValidationTypeNames.length; validationTypeIndex++ ) {
			var invalidClassSuffix = _validationTypes[ allValidationTypeNames[ validationTypeIndex ] ].invalidClass;

			// Stop when this row already has a type-specific invalid class
			if ( formRow.classList.contains( _settings.invalidClass + '-' + invalidClassSuffix ) ) {
				hasAnyTypeSpecificInvalid = true;
				break;
			}
		}
		var isEffectivelyInvalid = ( ! valid ) || hasAnyTypeSpecificInvalid;

		formRow.classList.toggle( _settings.validClass, valid && ! hasAnyTypeSpecificInvalid );
		formRow.classList.toggle( _settings.invalidClass, isEffectivelyInvalid );
		field.setAttribute( 'aria-invalid', isEffectivelyInvalid ? 'true' : 'false' );

		return valid && ! hasAnyTypeSpecificInvalid;
	};



	/**
	 * Clear the state fields validation status classes when the field loses the value due changes to the country fields.
	 *
	 * @param   jQuery.Event  event    Event object as a `jQuery.Event`.
	 * @param   string        country  Selected country code value of the related country field.
	 * @param   jQuery.fn     wrapper  jQuery object representing the field wrapper element related to the country field that was changed. See variable `wrapper_selectors` ~LN103 of the `country-select.js`.
	 */
	var maybeClearStateFields = function( event, country, wrapper ) {
		// Bail if jQuery is not available
		if ( ! _hasJQuery ) { return; }

		// Get wrappers list
		var wrappersList = $( wrapper ).toArray();

		// Iterate wrappers list
		wrappersList.forEach( function( wrapperItem ) {
			// Get fields to clear validation results
			var fields = Array.from( wrapperItem.querySelectorAll( _settings.clearValidationCountryChangedSelector ) );

			// Iterate fields to clear validation results
			fields.forEach( function( field ) {
				// Continue if field does not have a value
				if ( ! _publicMethods.hasValue( field ) ) { return; }

				// Clear validation results
				var formRow = field.closest( _settings.formRowSelector );
				_publicMethods.clearValidationResults( field, formRow );
			} );

			// Update inputmode on postcode fields under container from current country (numeric vs text)
			updatePostcodeInputModesInContainer( wrapperItem );

			// Get postcode inputs
			var postcodeInputs = wrapperItem.querySelectorAll( _settings.postcodeTextInputSelector );

			// Iterate postcode inputs
			for ( var postcodeInputIndex = 0; postcodeInputIndex < postcodeInputs.length; postcodeInputIndex++ ) {
				// Skip empty fields so a country change does not show the required-field message
				if ( ! _publicMethods.hasValue( postcodeInputs[ postcodeInputIndex ] ) ) { continue; }

				_publicMethods.validateField( postcodeInputs[ postcodeInputIndex ], 'change', false );
			}

		} );
	};

	/**
	 * Re-query postcode inputs in each FC form and validate with validateHidden (avoids stale nodes after fragment replace).
	 *
	 * @param {string} validationEvent  Passed to validateField (e.g. 'updated_checkout').
	 */
	var revalidatePostcodeFieldsInAllForms = function( validationEvent ) {
		var forms = document.querySelectorAll( _settings.formSelector );

		// Iterate checkout and address forms
		for ( var formIndex = 0; formIndex < forms.length; formIndex++ ) {
			var postcodeInputs = forms[ formIndex ].querySelectorAll( _settings.postcodeTextInputSelector );

			// Iterate postcode inputs
			for ( var postcodeInputIndex = 0; postcodeInputIndex < postcodeInputs.length; postcodeInputIndex++ ) {
				_publicMethods.validateField( postcodeInputs[ postcodeInputIndex ], validationEvent, true );
			}
		}
	};

	/**
	 * After update_checkout: fragment HTML replaces markup and drops FC inline errors while values may still be invalid.
	 */
	var revalidatePostcodeFieldsAfterCheckoutUpdate = function() {
		revalidatePostcodeFieldsInAllForms( 'updated_checkout' );
	};



	/**
	 * Handle document clicks and route to the appropriate function.
	 */
	var handleValidateEvent = function( e ) {
		// Bail if processing checkout update
		if ( true === window.processing_checkout_update ) { return; }

		// Get variables
		var field = e.target;
		var formRow = e.target.closest( _settings.formRowSelector );
		var validateHidden = false;

		// Bail if field or formRow not available
		if ( ! field || ! formRow ) { return; }

		// Bail if field is not inside a validation form
		if ( ! field.closest( _settings.formSelector ) ) { return; }

		// Get correct field when is select2 (native value is on the hidden/inaccessible original select)
		if ( isSelect2Field( e.target ) ) {
			// Read the native select from the form row
			if ( formRow ) {
				var select2Native = formRow.querySelector( _settings.selectSelector );

				// Validate the native select, which holds the value
				if ( select2Native ) {
					field = select2Native;
					validateHidden = true;
				}
			}
		}

		// Get correct field when is Tom Select combobox (events target the control input; value lives on select.ts-hidden-accessible)
		if ( isSelectTomControlInput( e.target ) ) {
			// Read the native select from the form row
			if ( formRow ) {
				var tomNative = formRow.querySelector( _settings.selectTomSelector );

				// Validate the hidden select, which holds the value
				if ( tomNative ) {
					field = tomNative;
					validateHidden = true;
				}
			}
		}

		// Maybe delay validation when user is typing for the first time in the field
		if ( 'input' === e.type && ! formRow.classList.contains( _settings.validClass ) && ! formRow.classList.contains( _settings.invalidClass ) ) {
			_publicMethods.validateFieldDebounced( field, e.type, validateHidden );
		}
		// Otherwise, trigger validation immediatelly
		else {
			_publicMethods.validateField( field, e.type, validateHidden );

			// Postcode: change/focusout can schedule update_checkout; fragment replace drops .fc-inline-error.
			// Defer a second pass with validateHidden so FC state is restored after sibling handlers / layout.
			if ( ( 'change' === e.type || 'focusout' === e.type ) && field.closest( _settings.typePostcodeSelector ) ) {
				// Get field for later
				var fieldForLater = field;
				// Set timeout to validate field later
				window.setTimeout( function() {
					// Bail if field for later is not valid
					if ( fieldForLater && fieldForLater.isConnected ) {
						// Validate field later
						_publicMethods.validateField( fieldForLater, 'postcode-post-blur', true );
					}
				}, 0 );
			}
		}
	};



	/**
	 * Register validation types.
	 */
	var registerValidationTypes = function() {
		_publicMethods.registerValidationType( 'required', 'required-field', isRequiredField, validateRequired );
		_publicMethods.registerValidationType( 'email', 'email', isEmailField, validateEmail );
		_publicMethods.registerValidationType( 'postcode', 'postcode', isPostcodeFieldRow, validatePostcode );
		_publicMethods.registerValidationType( 'confirmation', 'confirmation-field', isConfirmationField, validateConfirmation );
		_publicMethods.registerValidationType( 'shipping-method', 'shipping-method-field', isShippingMethodField, validateShippingMethod );
	}



	/**
	 * Clear validation results status of a field.
	 * @param  {Field} field             Field to validation.
	 * @param  {Element} formRow          Form row element.
	 */
	 _publicMethods.clearValidationResults = function( field, formRow ) {
		// Bail if field or form row invalid
		if ( ! field || ! formRow ) { return; }

		// Remove invalid classes for validation types
		var validationTypeKeys = Object.keys( _validationTypes );
		for ( var validationTypeKeyIndex = 0; validationTypeKeyIndex < validationTypeKeys.length; validationTypeKeyIndex++ ) {
			var validationTypeKey = validationTypeKeys[ validationTypeKeyIndex ];
			formRow.classList.remove( _settings.invalidClass +'-'+ validationTypeKey );
			formRow.classList.remove( _settings.invalidClass +'-'+ validationTypeKey + '-field' );
		}

		// Remove valid/invalid classes
		formRow.classList.remove( _settings.validClass );
		formRow.classList.remove( _settings.invalidClass );
	};



	/**
	 * Test multiple validations on the passed field.
	 * 
	 * @param  {Field}    field             Field for validation.
	 * @param  {String}   validationEvent   Event that triggered the field validation. Can also be an arbitrary event name.
	 * @param  {Boolean}  validateHidden    True to validate hidden fields.
	 * 
	 * @return {Boolean}                    True if field is valid.
	 */
	_publicMethods.validateField = function( field, validationEvent, validateHidden ) {
		// Bail if field is null
		if ( ! field ) { return true; }

		var validationResults = {},
			formRow = getFormRow( field );

		// Bail if formRow not found
		if ( ! formRow ) { return true; }

		// Bail if hidden to the user
		if ( ! isAlwaysValidate( field ) && true !== validateHidden && isFieldHidden( field ) ) { return true; }

		// Bail if field doesn't need validation
		if ( ! needsValidation( field, formRow, validationEvent ) ) { return true; }

		// Execute validate field for all applicable validation types
		var validationTypeNames = Object.getOwnPropertyNames( _validationTypes );
		for ( var validationTypeNameIndex = 0; validationTypeNameIndex < validationTypeNames.length; validationTypeNameIndex++ ) {
			var validationTypeName = validationTypeNames[ validationTypeNameIndex ];
			var validationType = _validationTypes[ validationTypeName ];
			if ( validationType.needsValidation( field, formRow, validationEvent ) ) {
				validationResults[ validationTypeName ] = validationType.validate( field, formRow, validationEvent );
			}
		}

		// Process results
		return processValidationResults( field, formRow, validationResults );
	};

	/**
	 * Test multiple validations on the passed field, debounced to allow time for the user to interact with the field.
	 * 
	 * @param  {Field}    field             Field for validation.
	 * @param  {String}   validationEvent   Event that triggered the field validation. Can also be an arbitrary event name.
	 * @param  {Boolean}  validateHidden    True to validate hidden fields.
	 * 
	 * @return {Boolean}                    True if field is valid.
	 */
	_publicMethods.validateFieldDebounced = FCUtils.debounce( _publicMethods.validateField, 1000 );



	/**
	 * Trigger validation in all fields inside the container.
	 * @param  {Element} container Element to look for fields in, if not passed consider the checkout form as container.
	 * @return {Boolean}           True if all fields are valid.
	 */
	_publicMethods.validateAllFields = function( container, validateHidden ) {
		var all_valid = true;

		// Validate every checkout and address form when no container was passed
		if ( ! container ) {
			var formList = document.querySelectorAll( _settings.formSelector );

			// Iterate forms
			for ( var formIndex = 0; formIndex < formList.length; formIndex++ ) {
				// Keep going so every form reports its invalid fields
				if ( ! _publicMethods.validateAllFields( formList[ formIndex ], validateHidden ) ) {
					all_valid = false;
				}
			}
			return all_valid;
		}

		var fields = container.querySelectorAll( _settings.validateFieldsSelector );

		for ( var fieldIndex = 0; fieldIndex < fields.length; fieldIndex++ ) {
			if ( ! _publicMethods.validateField( fields[ fieldIndex ], 'validate-all', validateHidden ) ) {
				all_valid = false;
			}
		}

		return all_valid;
	};



	/**
	 * Register a new validation type.
	 *
	 * @param   String    validationType      A `snake_case` string representing the type of validation. Used as the validation type property on the `_validationTypes` object.
	 * @param   String    invalidClass        CSS class to be used on the `form-row` related to the field when the validation fails.
	 * @param   Function  fnNeedsValidation   A function to check if the field needs validation, should return `true` when the field needs validation.
	 * @param   Function  fnValidate          A function to validate the form field, should accept 2 parameters being `field` and `formRow`, both expected to be an HTMLElement.
	 *
	 * @return  Boolean                  `true` when the registration of the validation type has been successful, `false` otherwise.
	 */
	_publicMethods.registerValidationType = function( validationType, invalidClass, fnNeedsValidation, fnValidate ) {
		// Bail if _validationTypes not initialized
		if ( ! _validationTypes ) { return false; }

		// Bail if validationType or invalidClass not a string
		if ( typeof validationType !== 'string' || typeof invalidClass !== 'string' ) { return false; }

		// Bail if fnNeedsValidation or fnValidate are not functions
		if ( ! ( fnNeedsValidation instanceof Function ) || ! ( fnValidate instanceof Function ) ) { return false; }

		// Bail if validation type already registered
		if ( _validationTypes.hasOwnProperty( validationType ) ) {
			console.log( 'Validation type "' + validationType + '" already registered.' );
			return false;
		}

		// Register validation type
		_validationTypes[ validationType ] = {
			invalidClass: invalidClass,
			needsValidation: fnNeedsValidation,
			validate: fnValidate,
		}

		return true;
	}



	/**
	 * Return the registered validation types.
	 *
	 * @return  Object  Object with the registered validation types as properties.
	 */
	_publicMethods.getValidationTypes = function() {
		return _validationTypes;
	}



	/**
	 * Initialize component and set related handlers.
	 */
	_publicMethods.init = function( options ) {
		if ( _hasInitialized ) return;

		// Merge settings
		_settings = FCUtils.extendObject( _settings, options );

		// Register validation types
		registerValidationTypes();

		if ( _hasJQuery ) {
			// Validation events (focusout: WooCommerce checkout.js runs validate_field on focusout before
			// bubble reaches body; it has no client-side postcode format check and can mark the row valid.
			// Re-run FC validation here so postcode/email state stays consistent after blur.)
			$( document.body ).on( 'input validate change focusout', _settings.validateFieldsSelector, handleValidateEvent );

			// Run on checkout or cart changes
			$( document ).on( 'load_ajax_content_done', _publicMethods.init );
			$( document ).on( 'country_to_state_changed', maybeClearStateFields );
			$( document.body ).on( 'updated_checkout', revalidatePostcodeFieldsAfterCheckoutUpdate );
		}

		// Add body class
		document.body.classList.add( _settings.bodyClass );

		updatePostcodeInputModesInContainer( document.body );

		_hasInitialized = true;
	};



	//
	// Public APIs
	//
	return _publicMethods;

});
