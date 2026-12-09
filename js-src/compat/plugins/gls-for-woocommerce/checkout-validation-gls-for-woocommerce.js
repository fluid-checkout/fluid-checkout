/**
 * Manage checkout front-end validation for: GLS for WooCommerce (by GLS).
 *
 * DEPENDS ON:
 * - checkout-validation.js // Main checkout validation script from Fluid Checkout
 */

(function (root, factory) {
	if ( typeof define === 'function' && define.amd ) {
		define([], factory(root));
	} else if ( typeof exports === 'object' ) {
		module.exports = factory(root);
	} else {
		root.CheckoutValidationGLSForWooCommerce = factory(root);
	}
})(typeof global !== 'undefined' ? global : this.window || this.global, function (root) {

	'use strict';

	var _hasInitialized = false;
	var _publicMethods = { };
	var _settings = {
		typeFieldSelector: '.validate-gls-for-woocommerce',
		sectionSelector: '.fc-shipping-method__packages',
		validationMessages: {
			pickup_point_not_selected: 'Selecting a pickup point is required before proceeding.',
		},
	};



	/**
	 * METHODS
	 */



	/**
	 * Check whether the field is the pickup point field.
	 *
	 * @param  {Field}    field             Field for validation.
	 * @param  {Element}  _formRow          An unused form row element.
	 * @param  {String}   _validationEvent  An unused event name that triggered the validation.
	 *
	 * @return {Boolean}                    Whether the field is the pickup point field.
	 */
	var isValidateField = function( field, _formRow, _validationEvent ) {
		return field.matches( _settings.typeFieldSelector );
	};



	/**
	 * Validate whether a pickup point is selected.
	 *
	 * @param  {Field}    field             Field for validation.
	 * @param  {Element}  _formRow          An unused form row element.
	 * @param  {String}   _validationEvent  An unused event name that triggered the validation.
	 *
	 * @return {Object}                     Validation result, with the message when invalid.
	 */
	var validateField = function( field, _formRow, _validationEvent ) {
		// Bail with an invalid result when no pickup point is selected
		if ( '' === field.value ) {
			// Get the shipping methods section
			var section = document.querySelector( _settings.sectionSelector );

			// Maybe scroll to the shipping methods section
			if ( section && section.scrollIntoView ) {
				section.scrollIntoView();
			}

			return { valid: false, message: _settings.validationMessages.pickup_point_not_selected };
		}

		return { valid: true };
	};



	/**
	 * Register validation types.
	 */
	var registerValidationTypes = function() {
		CheckoutValidation.registerValidationType( 'gls-for-woocommerce', 'gls-for-woocommerce', isValidateField, validateField );
	};



	/**
	 * Initialize component and set related handlers.
	 *
	 * @param  {Object}  options  Optional settings passed from PHP, merged with the default settings.
	 */
	_publicMethods.init = function( options ) {
		// Bail if already initialized
		if ( _hasInitialized ) { return; }

		// Bail if `CheckoutValidation` is not available
		if ( ! window.CheckoutValidation ) { return; }

		// Merge settings
		_settings = FCUtils.extendObject( _settings, options );

		// Register validation types
		registerValidationTypes();

		_hasInitialized = true;
	};



	//
	// Public APIs
	//
	return _publicMethods;

});
