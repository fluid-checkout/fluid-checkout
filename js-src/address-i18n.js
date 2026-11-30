/*global wc_address_i18n_params */
jQuery( function( $ ) {

	// wc_address_i18n_params is required to continue, ensure the object exists
	if ( typeof wc_address_i18n_params === 'undefined' ) {
		return false;
	}

	// CHANGE: Add settings
	var _settings = {
		formRowSelector: '.form-row',
		formRowExpansibleSelector: '.form-row.fc-expansible-form-section',
		expansibleToggleSelector: '.fc-expansible-form-section__toggle',
		expansibleContentSelector: '.fc-expansible-form-section__content',
		inputSelector: 'input, select, textarea',
		countryFieldsSelector: '#billing_country, #shipping_country, #country',
		localeHiddenFieldClass: 'fc-address-locale-hidden',

		addressFieldGroupSelector: '.woocommerce-billing-fields, .woocommerce-shipping-fields, .woocommerce-address-fields',
		billingAddressFieldGroupSelector: '.woocommerce-billing-fields',
		shippingAddressFieldGroupSelector: '.woocommerce-shipping-fields',
		editAddressFieldsSelector: '.woocommerce-address-fields',

		/**
		 * The `overrideLocaleAttributes` setting defines which attributes in the address field locale
		 * should be overridden by values from the site or plugin settings, instead of being replaced 
		 * by the defaults provided by the country locale information.
		 * 
		 * Expected format:
		 *   An array of strings, where each string is the key of a field attribute to override,
		 *   e.g.: [ 'label', 'placeholder', 'required' ]
		 */
		overrideLocaleAttributes: [],

		/**
		 * The `overrideLocaleFieldAttributes` setting defines which attributes in the address field locale
		 * should be overridden by values from the site or plugin settings, instead of being replaced 
		 * by the defaults provided by the country locale information.
		 * 
		 * Expected format:
		 *   An object, where the key is the field key and the value is an array of attribute keys to override,
		 *   e.g.: { "billing_phone": [ "label", "required" ], "shipping_phone": [ "label", "required" ] }
		 */
		overrideLocaleFieldAttributes: {},

		/**
		 * Edit address fields for My Account edit address pages.
		 *
		 * Expected format:
		 *   An object, where the key is the field key and the value is the field arguments object,
		 *   e.g.: { "shipping_phone": { "label": "Shipping phone", "required": true } }
		 */
		editAddressFields: {},

		/**
		 * Context for edit address field key resolution on My Account edit address pages.
		 *
		 * Expected format:
		 *   {
		 *     source: "woocommerce",
		 *     addressType: "shipping",
		 *     fieldKeyFormat: "prefixed",
		 *     fieldKeyPrefix: "shipping_"
		 *   }
		 *
		 * Extensions such as the Address Book add-on may use `fieldKeyFormat: "unprefixed"` and an empty `fieldKeyPrefix`.
		 */
		editAddressContext: {},
	};
	if ( FCUtils && window.fcSettings && window.fcSettings.addressI18n ) {
		_settings = FCUtils.extendObject( true, _settings, window.fcSettings.addressI18n );
	}
	// CHANGE: END - Add settings

	var locale_json = wc_address_i18n_params.locale.replace( /&quot;/g, '"' ), locale = JSON.parse( locale_json );

	function field_is_required( field, is_required ) {
		// CHANGE: Include the caption used when the control is a hidden input (`span.fc-form-field-label`)
		var $caption = field.find( 'label, span.fc-form-field-label' );

		if ( is_required ) {
			// CHANGE: Use the caption that points at the visible control (`label`)
			$caption.find( '.optional' ).remove();
			field.addClass( 'validate-required' );

			// CHANGE: Should also add required markers to fields that are not currently visible
			if ( $caption.find( '.required' ).length === 0 ) {
				// CHANGE: Add title attribute to required marker in label to enhance accessibility
				$caption.append(
					'&nbsp;<abbr class="required" title="' +
					wc_address_i18n_params.i18n_required_text +
					'">*</abbr>'
				);
			}
		} else {
			// CHANGE: Use the caption that points at the visible control (`label`)
			$caption.find( '.required' ).remove();
			field.removeClass( 'validate-required woocommerce-invalid woocommerce-invalid-required-field' );

			if ( $caption.find( '.optional' ).length === 0 ) {
				$caption.append( '&nbsp;<span class="optional">(' + wc_address_i18n_params.i18n_optional_text + ')</span>' );
			}
			// CHANGE: END - Use the caption that points at the visible control (`label`)
		}
	}

	// CHANGE: Add helpers for labels that point at a hidden state/country input
	/**
	 * Whether an element can be the target of a label `for` attribute.
	 *
	 * @param   {Element|null}  element  Candidate control.
	 * @return  {boolean}
	 */
	var isLabelableControl = function( element ) {
		if ( ! element || ! element.tagName ) { return false; }

		var tag = element.tagName.toLowerCase();
		if ( 'select' === tag || 'textarea' === tag || 'button' === tag ) { return true; }

		if ( 'input' === tag ) {
			var type = ( element.getAttribute( 'type' ) || 'text' ).toLowerCase();
			return 'hidden' !== type;
		}

		return false;
	};

	/**
	 * Replace a label that does not point at a labelable control with a span.
	 *
	 * Chrome reports a label whose `for` points at `input[type="hidden"]`, or at an id
	 * that enhanced-select removed. A span keeps the caption for sighted users.
	 *
	 * @param   {Element}  row        Field row.
	 * @param   {string}   controlId  Id of the hidden control.
	 */
	var neutralizeHiddenControlLabel = function( row, controlId ) {
		var labels = row.querySelectorAll( 'label[for]' );
		var index, label, forId, target, span, className, plainText;

		for ( index = 0; index < labels.length; index++ ) {
			label = labels[ index ];
			forId = label.getAttribute( 'for' );
			target = forId ? document.getElementById( forId ) : null;

			// Leave a label that already points at a real control (for example a Tom Select search box)
			if ( isLabelableControl( target ) ) { continue; }

			// Leave labels that belong to some other control outside this row
			if ( forId !== controlId && target && ! row.contains( target ) ) { continue; }

			plainText = ( label.textContent || '' ).replace( /\s+/g, ' ' ).trim();
			// An empty label cannot name the hidden control. Remove it instead of keeping an empty caption.
			if ( ! plainText ) {
				label.remove();
				continue;
			}

			span = document.createElement( 'span' );
			className = ( label.className || '' ).replace( /\s+/g, ' ' ).trim();
			if ( -1 === className.indexOf( 'fc-form-field-label' ) ) {
				className = ( className + ' fc-form-field-label' ).trim();
			}
			span.className = className;
			span.setAttribute( 'data-fc-label-for', controlId );
			span.innerHTML = label.innerHTML;

			if ( ! row.getAttribute( 'data-fc-field-label' ) ) {
				row.setAttribute( 'data-fc-field-label', plainText );
			}

			label.replaceWith( span );
		}
	};

	/**
	 * Point a label at the visible control, including a Tom Select search box when that is what the shopper uses.
	 *
	 * @param   {Element}  label    Label element.
	 * @param   {Element}  control  Native select, text input, or similar.
	 */
	var pointLabelAtVisibleControl = function( label, control ) {
		var focusNode = control.tomselect && control.tomselect.focus_node ? control.tomselect.focus_node : null;

		if ( focusNode ) {
			if ( ! focusNode.id ) {
				focusNode.id = control.id + '-ts-control';
			}
			label.setAttribute( 'for', focusNode.id );
			if ( ! label.id ) {
				label.id = control.id + '-ts-label';
			}
			focusNode.setAttribute( 'aria-labelledby', label.id );
			return;
		}

		label.setAttribute( 'for', control.id );
	};

	/**
	 * Turn the hidden-field caption back into a label when the control is visible again.
	 *
	 * @param   {Element}  row      Field row.
	 * @param   {Element}  control  Labelable state/country control.
	 */
	var restoreVisibleControlLabel = function( row, control ) {
		var labels = row.querySelectorAll( 'label[for]' );
		var index, target, staleLabel, span, label, content, stored;

		for ( index = 0; index < labels.length; index++ ) {
			target = document.getElementById( labels[ index ].getAttribute( 'for' ) );
			if ( isLabelableControl( target ) ) { return; }
			if ( ! staleLabel ) {
				staleLabel = labels[ index ];
			}
		}

		// Enhanced select leaves `for` on a removed search box when the state field becomes a text input.
		if ( staleLabel ) {
			if ( ! ( staleLabel.textContent || '' ).replace( /\s+/g, ' ' ).trim() ) {
				stored = row.getAttribute( 'data-fc-field-label' ) || '';
				if ( stored.replace( /\s+/g, ' ' ).trim() ) {
					staleLabel.textContent = stored;
				}
			}
			if ( ! ( staleLabel.textContent || '' ).replace( /\s+/g, ' ' ).trim() ) {
				staleLabel.remove();
			}
			else {
				pointLabelAtVisibleControl( staleLabel, control );
				return;
			}
		}

		span = row.querySelector( '.fc-form-field-label' );
		label = document.createElement( 'label' );
		content = '';

		if ( span && ( span.textContent || '' ).replace( /\s+/g, ' ' ).trim() ) {
			content = span.innerHTML;
			label.className = ( span.className || '' ).replace( /\bfc-form-field-label\b/g, '' ).replace( /\s+/g, ' ' ).trim();
		}

		if ( ! content ) {
			stored = row.getAttribute( 'data-fc-field-label' ) || '';
			if ( ! stored.replace( /\s+/g, ' ' ).trim() ) { return; }
			label.textContent = stored;
		}
		else {
			label.innerHTML = content;
		}

		pointLabelAtVisibleControl( label, control );

		if ( span ) {
			span.replaceWith( label );
		}
		else {
			var wrapper = row.querySelector( '.woocommerce-input-wrapper' );
			if ( wrapper && wrapper.parentNode ) {
				wrapper.parentNode.insertBefore( label, wrapper );
			}
			else {
				row.insertBefore( label, row.firstChild );
			}
		}
	};

	/**
	 * Keep the field caption associated only with a labelable control.
	 *
	 * @param   {jQuery}  field  Field row.
	 */
	var syncFieldLabelAssociation = function( field ) {
		if ( ! field || ! field.length || ! field[ 0 ] || ! field[ 0 ].id ) { return; }

		var row = field[ 0 ];
		if ( row.id.slice( -6 ) !== '_field' ) { return; }

		var controlId = row.id.slice( 0, -6 );
		var control = document.getElementById( controlId );
		if ( ! control || ! row.contains( control ) ) { return; }

		if ( control.matches( 'input[type="hidden"]' ) ) {
			neutralizeHiddenControlLabel( row, controlId );
			return;
		}

		if ( isLabelableControl( control ) ) {
			restoreVisibleControlLabel( row, control );
		}
	};
	// CHANGE: END - Add helpers for labels that point at a hidden state/country input

	// CHANGE: Add function to check if the field is hidden by the country locale
	/**
	 * Whether the address locale hides this field for the selected country.
	 *
	 * WooCommerce sets `hidden: true` (and `required: false`) for fields the country does not use,
	 * such as postcode in the United Arab Emirates. The field stays optional, so the "Add ..." link
	 * would otherwise remain visible while only the inner input is hidden.
	 *
	 * @param   {object}  fieldLocale  Merged locale entry for one address field.
	 * @return  {boolean}
	 */
	var isAddressLocaleFieldHidden = function( fieldLocale ) {
		if ( ! fieldLocale || 'undefined' === typeof fieldLocale.hidden ) { return false; }

		var hidden = fieldLocale.hidden;
		return true === hidden || 1 === hidden || '1' === hidden || 'yes' === hidden || 'true' === hidden;
	};
	// CHANGE: END - Add function to check if the field is hidden by the country locale

	// CHANGE: Add function to get list of locale attributes to override for a specific checkout field
	/**
	 * Get the list of locale attributes to override for a checkout field.
	 *
	 * @param   string  field_key  Checkout field key.
	 *
	 * @return  Array               List of attribute keys to override from checkout field settings.
	 */
	var getFieldLocaleOverrideAttributes = function( field_key ) {
		// Initialize variables
		var fieldOverrides = [];

		// Bail early if no override field attributes are set, return the global overrides
		if (
			! _settings.overrideLocaleFieldAttributes
			|| ! _settings.overrideLocaleFieldAttributes[ field_key ]
			|| ! Array.isArray( _settings.overrideLocaleFieldAttributes[ field_key ] )
		) {
			// Get the global overrides
			fieldOverrides = Array.isArray( _settings.overrideLocaleAttributes ) ? _settings.overrideLocaleAttributes : [];
			return fieldOverrides;
		}

		// Get the per-field locale attribute overrides
		fieldOverrides = _settings.overrideLocaleFieldAttributes[ field_key ];

		// Get the global overrides
		var globalOverrides = Array.isArray( _settings.overrideLocaleAttributes ) ? _settings.overrideLocaleAttributes : [];

		// Combine global and per-field locale attribute overrides, per-field attributes take precedence
		fieldOverrides = globalOverrides.filter( function( attr ) {
			return fieldOverrides.indexOf( attr ) === -1; // Prevent duplicates
		} ).concat( fieldOverrides );

		return fieldOverrides;
	};
	// CHANGE: END - Add function to get list of locale attributes to override for a specific checkout field

	// CHANGE: Add function to resolve field key for address locale attribute overrides
	/**
	 * Resolve the field key used to look up field arguments for locale attribute overrides.
	 *
	 * @param   string  locale_field_key  Locale field key from country locale information.
	 * @param   object  wrapper           jQuery wrapper for the address field group.
	 *
	 * @return  object                    Field key and field arguments source for locale attribute overrides.
	 */
	var getFieldArgsForLocaleOverride = function( locale_field_key, wrapper ) {
		// Initialize variables
		var field_key   = locale_field_key;
		var groupFields = null;

		// Bail if settings are not available
		if ( ! window.fcSettings ) {
			return {
				field_key:   field_key,
				groupFields: groupFields,
			};
		}

		// Edit address page
		if ( wrapper.is( _settings.editAddressFieldsSelector ) && _settings.editAddressFields ) {
			// Get edit address context
			var editAddressContext = _settings.editAddressContext || {};

			// Maybe add field key prefix for prefixed field key format
			if ( 'prefixed' === editAddressContext.fieldKeyFormat ) {
				var field_key_prefix = editAddressContext.fieldKeyPrefix || '';

				// Maybe fallback to address type as field key prefix
				if ( ! field_key_prefix && editAddressContext.addressType ) {
					field_key_prefix = editAddressContext.addressType + '_';
				}

				if ( field_key_prefix ) {
					field_key = field_key_prefix + locale_field_key;
				}
			}

			// Get edit address fields
			groupFields = _settings.editAddressFields;

			return {
				field_key:   field_key,
				groupFields: groupFields,
			};
		}
		// Checkout page
		else if ( window.fcSettings.checkoutFields ) {
			// Determine address field group
			var addressFieldGroup = null;
			if ( wrapper.is( _settings.billingAddressFieldGroupSelector ) ) { addressFieldGroup = 'billing'; }
			else if ( wrapper.is( _settings.shippingAddressFieldGroupSelector ) ) { addressFieldGroup = 'shipping'; }

			// Maybe set field key and group fields
			if ( addressFieldGroup ) {
				field_key   = addressFieldGroup + '_' + locale_field_key;
				groupFields = window.fcSettings.checkoutFields[ addressFieldGroup ];
			}
		}

		return {
			field_key:   field_key,
			groupFields: groupFields,
		};
	};
	// CHANGE: END - Add function to resolve field key for address locale attribute overrides

	// Handle locale
	// CHANGE: Extract function to process country to state changing as it needs to be used when event `updated_checkout` is triggered
	var process_country_to_state_changing = function( event, country, wrapper ) {
		var thisform = wrapper, thislocale;

		// CHANGE: Get current focused element and its value
		var currentFocusedElement = document.activeElement;

		if ( typeof locale[ country ] !== 'undefined' ) {
			thislocale = locale[ country ];
		} else {
			thislocale = locale['default'];
		}

		// CHANGE: Add selector for address fields without prefix
		var $postcodefield = thisform.find( '#postcode_field, #billing_postcode_field, #shipping_postcode_field' ),
			$cityfield     = thisform.find( '#city_field, #billing_city_field, #shipping_city_field' ),
			$statefield    = thisform.find( '#state_field, #billing_state_field, #shipping_state_field' );

		if ( ! $postcodefield.attr( 'data-o_class' ) ) {
			$postcodefield.attr( 'data-o_class', $postcodefield.attr( 'class' ) );
			$cityfield.attr( 'data-o_class', $cityfield.attr( 'class' ) );
			$statefield.attr( 'data-o_class', $statefield.attr( 'class' ) );
		}

		var locale_fields = JSON.parse( wc_address_i18n_params.locale_fields );

		$.each( locale_fields, function( key, value ) {

			var field       = thisform.find( value ),
				fieldLocale = $.extend( true, {}, locale['default'][ key ], thislocale[ key ] );

			// CHANGE: Maybe replace field attributes from locale with attributes from checkout fields
			if ( window.fcSettings ) {
				// Get field key and field arguments source for locale attribute overrides
				var fieldArgsForLocaleOverride = getFieldArgsForLocaleOverride( key, wrapper );
				var field_key                  = fieldArgsForLocaleOverride.field_key;
				var groupFields                = fieldArgsForLocaleOverride.groupFields;

				// Get attributes to override for the current field
				var fieldOverrideAttributes = getFieldLocaleOverrideAttributes( field_key );

				// Maybe replace field attributes from locale with attributes from checkout fields
				if ( fieldOverrideAttributes.length > 0 && groupFields ) {
					// Get field attributes for the current field
					var checkoutField = groupFields[ field_key ];

					// Check whether field attributes exist
					if ( checkoutField ) {
						// Maybe replace field attribute (native JS)
						Object.keys( checkoutField ).forEach( function( attr_key ) {
							if ( fieldOverrideAttributes.indexOf( attr_key ) > -1 ) {
								fieldLocale[ attr_key ] = checkoutField[ attr_key ];
							}
						} );
					}
				}
			}
			// CHANGE: END - Maybe replace field attributes from locale with attributes from checkout fields

			// CHANGE: Add variable to check if the field is hidden by the country locale
			var isLocaleHidden = isAddressLocaleFieldHidden( fieldLocale );

			// Labels.
			// CHANGE: Do not replace the caption with an empty string. An empty `<label for="...">` is what Chrome flags on hidden state fields.
			if ( typeof fieldLocale.label === 'string' && '' !== fieldLocale.label.replace( /\s/g, '' ) ) {
				field.find( 'label, span.fc-form-field-label' ).html( fieldLocale.label );
			}

			// Placeholders.
			if ( typeof fieldLocale.placeholder !== 'undefined' ) {
				field.find( ':input' ).attr( 'placeholder', fieldLocale.placeholder );
				field.find( ':input' ).attr( 'data-placeholder', fieldLocale.placeholder );
				field.find( '.select2-selection__placeholder' ).text( fieldLocale.placeholder );
			}

			// Use the i18n label as a placeholder if there is no label element and no i18n placeholder.
			if (
				typeof fieldLocale.placeholder === 'undefined' &&
				typeof fieldLocale.label !== 'undefined' &&
				// CHANGE: A hidden-input caption (`span.fc-form-field-label`) still counts as the field caption
				! field.find( 'label:not(.screen-reader-text), span.fc-form-field-label' ).length
			) {
				field.find( ':input' ).attr( 'placeholder', fieldLocale.label );
				field.find( ':input' ).attr( 'data-placeholder', fieldLocale.label );
				field.find( '.select2-selection__placeholder' ).text( fieldLocale.label );
			}

			// Required. A field the locale hides is not required, as on the server.
			if ( typeof fieldLocale.required !== 'undefined' ) {
				// CHANGE: Add condition to check if the field is hidden by the country locale
				field_is_required( field, fieldLocale.required && ! isLocaleHidden );
			} else {
				field_is_required( field, false );
			}

			// Priority.
			if ( typeof fieldLocale.priority !== 'undefined' ) {
				field.data( 'priority', fieldLocale.priority );
			}

			// CHANGE: Replace upstream hidden-field comments (state visibility managed by country-select.js, locale can still hide it)
			// Hidden fields. country-select.js swaps the State input for a hidden
			// one when the country has an empty state list; keep that row hidden.
			if ( isLocaleHidden ) {
				field.hide().find( ':input' ).val( '' );
			} else if ( 'state' !== key || ! field.find( 'input[type="hidden"]' ).length ) {
				field.show();
			}
			// CHANGE: END - hidden fields

			// CHANGE: Hide the whole "Add ..." section while the locale hides the field.
			// CollapsibleBlock initializes on window load, after this handler, and checkout fragments
			// rebuild the markup, so collapsing the toggle is not enough to keep the link hidden.
			var expansibleSection = field.length ? field[ 0 ].closest( _settings.formRowExpansibleSelector ) : null;
			if ( expansibleSection ) {
				expansibleSection.classList.toggle( _settings.localeHiddenFieldClass, isLocaleHidden );
			} else if ( field.length ) {
				field[ 0 ].classList.toggle( _settings.localeHiddenFieldClass, isLocaleHidden );
			}
			// CHANGE: END - Hide the whole "Add ..." section while the locale hides the field.

			// CHANGE: Handle collapsible fields state
			var fieldCollapsibleToggle, fieldCollapsibleContent;
			if ( ! isLocaleHidden && window.CollapsibleBlock && expansibleSection ) {
				fieldCollapsibleToggle = expansibleSection.querySelector( _settings.expansibleToggleSelector );
				fieldCollapsibleContent = expansibleSection.querySelector( _settings.expansibleContentSelector );
				if ( fieldCollapsibleToggle && fieldCollapsibleContent ) {
					var expandContent = false;

					// Required fields
					if ( typeof fieldLocale.required !== 'undefined' && true === fieldLocale.required ) {
						expandContent = true;
					}
					// Optional fields with a value
					else {
						var input = field[ 0 ].querySelector( _settings.inputSelector );
						if ( input && '' !== input.value ) {
							expandContent = true;
						}
					}

					// Expand content
					if ( expandContent ) {
						CollapsibleBlock.collapse( fieldCollapsibleToggle, false ); // Collapse without transitions
						CollapsibleBlock.expand( fieldCollapsibleContent, false, false ); // Expand without transitions and without setting focus
					}
					// Collapse content
					else {
						CollapsibleBlock.collapse( fieldCollapsibleContent, false ); // Collapse without transitions
						CollapsibleBlock.expand( fieldCollapsibleToggle, false, false ); // Expand without transitions and without setting focus
					}
				}
			}
			// CHANGE: END - Handle collapsible fields state

			// Class changes.
			if ( Array.isArray( fieldLocale.class ) ) {
				// CHANGE: Add custom form row classes to be removed
				field.removeClass( 'form-row-first form-row-last form-row-wide form-row-one-third form-row-two-thirds form-row-middle' );
				field.addClass( fieldLocale.class.join( ' ' ) );
			}

			// CHANGE: A hidden state/country input must not keep a `label for` association. Restore the label when the control is visible.
			syncFieldLabelAssociation( field );
		});

		var fieldsets = $(
			'.woocommerce-billing-fields__field-wrapper,' +
			'.woocommerce-shipping-fields__field-wrapper,' +
			'.woocommerce-address-fields__field-wrapper,' +
			'.woocommerce-additional-fields__field-wrapper .woocommerce-account-fields'
		);

		fieldsets.each( function( index, fieldset ) {
			// CHANGE: Change form row selector to exclude nested `.form-row` elements (used for expansible form fields)
			var rows    = $( fieldset ).find( '.form-row:not( .form-row .form-row )' );
			var wrapper = rows.first().parent();

			// Before sorting, ensure all fields have a priority for bW compatibility.
			var last_priority = 0;

			rows.each( function() {
				if ( ! $( this ).data( 'priority' ) ) {
						$( this ).data( 'priority', last_priority + 1 );
				}
				last_priority = $( this ).data( 'priority' );
			} );

			// Sort the fields.
			rows.sort( function( a, b ) {
				var asort = parseInt( $( a ).data( 'priority' ), 10 ),
					bsort = parseInt( $( b ).data( 'priority' ), 10 );

				if ( asort > bsort ) {
					return 1;
				}
				if ( asort < bsort ) {
					return -1;
				}
				return 0;
			});

			// CHANGE: Detach rows and re-attach them in the correct order, without moving the row of the field currently focused.
			// This prevents the field from losing focus and keeps the virtual keyboard on mobile devices open.

			// Get focused row
			var focusedRow, referenceNode;
			var before = true;
			var rowsBefore = [], rowsAfter = [];
			var _rows = rows.toArray();
			for ( var i = 0; i < _rows.length; i++) {
				var row = _rows[ i ];
				if ( row.contains( currentFocusedElement ) ) {
					focusedRow = row;
					referenceNode = focusedRow;
					break;
				}
			}

			// Iterate over rows
			for ( var i = 0; i < _rows.length; i++) {
				var row = _rows[ i ];

				// Maybe skip row with the field currently focused
				if ( row === focusedRow ) {
					before = false;
					continue;
				}

				// Set reference node to last child
				if ( ! focusedRow ) {
					referenceNode = row.parentNode.lastChild;
				}

				// Maybe add row to the before list
				if ( before ) {
					rowsBefore.push( row );
				}
				// Maybe add row to the after list
				else {
					rowsAfter.push( row );
				}
			}

			// Re-attach rows before the field currently focused
			for ( var j = 0; j < rowsBefore.length; j++ ) {
				var row = rowsBefore[ j ];
				row.parentNode.insertBefore( row, referenceNode );
			}

			// Re-attach rows after the field currently focused
			rowsAfter = rowsAfter.reverse();
			for ( var j = 0; j < rowsAfter.length; j++ ) {
				var row = rowsAfter[ j ];
				row.parentNode.insertBefore( row, referenceNode.nextSibling );
			}
			// CHANGE: END - Detach rows and re-attach them in the correct order, without moving the row of the field currently focused.

		} ); // CHANGE: Close the `fieldsets.each` loop (replaces upstream `rows.detach().appendTo`)

		// CHANGE: Re-set focus to the element previously with focus
		FCUtils.maybeRefocusElement( currentFocusedElement );
	};
	// CHANGE: END - Extract function to process country to state changing as it needs to be used when event `updated_checkout` is triggered

	// CHANGE: Add function to handle country to state changing when event `updated_checkout` is triggered
	var process_country_to_state_changing_updated_checkout = function() {		
		// Get all country fields on the page
		var country_fields = document.querySelectorAll( _settings.countryFieldsSelector );

		// Iterate all country fields and process country changing event for each one
		if ( country_fields.length > 0 ) {
			for ( var i = 0; i < country_fields.length; i++ ) {
				var field = country_fields[i];
				var wrapper = field.closest( _settings.addressFieldGroupSelector );
				process_country_to_state_changing( null, field.value, $( wrapper ) );
			}
		}
	}
	// CHANGE: END - Add function to handle country to state changing when event `updated_checkout` is triggered

	// CHANGE: Add event listeners
	$( document.body )
		// CHANGE: Use extracted function to process country to state changing
		.on( 'country_to_state_changing', process_country_to_state_changing )
		// CHANGE: Use extracted function to process country to state changing when event `updated_checkout` is triggered
		.on( 'updated_checkout', process_country_to_state_changing_updated_checkout )
		.trigger( 'wc_address_i18n_ready' );
});
