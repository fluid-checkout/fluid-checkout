<?php
defined( 'ABSPATH' ) || exit;

/**
 * Customizations to the checkout fields.
 */
class FluidCheckout_CheckoutFields extends FluidCheckout {

	/**
	 * __construct function.
	 */
	public function __construct() {
		$this->hooks();
	}



	/**
	 * Check whether the feature is enabled or not.
	 */
	public function is_feature_enabled() {
		// Bail if feature is not enabled
		if ( 'yes' !== FluidCheckout_Settings::instance()->get_option( 'fc_apply_checkout_field_args' ) ) { return false; }

		return true;
	}



	/**
	 * Initialize hooks.
	 */
	public function hooks() {
		// Hidden state/country inputs are not labelable. Fix that association even when field-arg overrides are off.
		add_filter( 'woocommerce_form_field_state', array( $this, 'fix_hidden_field_label_association' ), 100, 4 );
		add_filter( 'woocommerce_form_field_country', array( $this, 'fix_hidden_field_label_association' ), 100, 4 );

		// Bail if feature is not enabled
		if( ! $this->is_feature_enabled() ) { return; }

		// JS settings object
		add_filter( 'fc_js_settings', array( $this, 'add_js_settings' ), 10 );

		// Checkout fields args
		add_filter( 'woocommerce_billing_fields', array( $this, 'change_checkout_field_args' ), 100 );
		add_filter( 'woocommerce_shipping_fields', array( $this, 'change_checkout_field_args' ), 100 );
		add_filter( 'woocommerce_shipping_fields', array( $this, 'maybe_change_shipping_company_field_args' ), 100 );
		add_filter( 'woocommerce_checkout_fields', array( $this, 'change_order_field_args' ), 100 );
		add_filter( 'woocommerce_checkout_fields', array( $this, 'change_account_field_args' ), 100 );
		add_filter( 'woocommerce_default_address_fields', array( $this, 'change_default_locale_field_args' ), 100 );
		add_filter( 'fc_checkout_address_i18n_override_locale_field_attributes', array( $this, 'add_address_i18n_override_field_attributes' ), 5 ); // Set to priority 5 to determine the default return value

		// Remove `screen-reader-text` from some fields
		add_filter( 'woocommerce_default_address_fields', array( $this, 'remove_screen_reader_class_default_locale_field_args' ), 100 );

		// Add class for fields with description
		add_filter( 'woocommerce_default_address_fields', array( $this, 'add_field_has_description_class_default_locale_field_args' ), 100 );
		add_filter( 'woocommerce_billing_fields', array( $this, 'add_field_has_description_class_checkout_fields_args' ), 100 );
		add_filter( 'woocommerce_shipping_fields', array( $this, 'add_field_has_description_class_checkout_fields_args' ), 100 );
		add_filter( 'woocommerce_checkout_fields', array( $this, 'add_field_has_description_class_checkout_fields_args' ), 100 );

		// Extra field classes
		add_filter( 'woocommerce_form_field_args', array( $this, 'add_field_type_class' ), 100, 3 );
		add_filter( 'woocommerce_form_field_args', array( $this, 'add_select2_field_class' ), 100, 3 );

		// Checkbox label wrapper
		add_filter( 'woocommerce_form_field_checkbox', array( $this, 'add_checkbox_label_text_wrapper' ), 100, 4 );
	}



	/**
	 * Undo hooks.
	 */
	public function undo_hooks() {
		// Hidden state/country label association
		remove_filter( 'woocommerce_form_field_state', array( $this, 'fix_hidden_field_label_association' ), 100 );
		remove_filter( 'woocommerce_form_field_country', array( $this, 'fix_hidden_field_label_association' ), 100 );

		// Checkout fields args
		remove_filter( 'woocommerce_billing_fields', array( $this, 'change_checkout_field_args' ), 100 );
		remove_filter( 'woocommerce_shipping_fields', array( $this, 'change_checkout_field_args' ), 100 );
		remove_filter( 'woocommerce_shipping_fields', array( $this, 'maybe_change_shipping_company_field_args' ), 100 );
		remove_filter( 'woocommerce_checkout_fields', array( $this, 'change_order_field_args' ), 100 );
		remove_filter( 'woocommerce_checkout_fields', array( $this, 'change_account_field_args' ), 100 );
		remove_filter( 'woocommerce_default_address_fields', array( $this, 'change_default_locale_field_args' ), 100 );

		// Remove `screen-reader-text` from some fields
		remove_filter( 'woocommerce_default_address_fields', array( $this, 'remove_screen_reader_class_default_locale_field_args' ), 100 );

		// Add class for fields with description
		remove_filter( 'woocommerce_default_address_fields', array( $this, 'add_field_has_description_class_default_locale_field_args' ), 100 );
		remove_filter( 'woocommerce_billing_fields', array( $this, 'add_field_has_description_class_checkout_fields_args' ), 100 );
		remove_filter( 'woocommerce_shipping_fields', array( $this, 'add_field_has_description_class_checkout_fields_args' ), 100 );
		remove_filter( 'woocommerce_checkout_fields', array( $this, 'add_field_has_description_class_checkout_fields_args' ), 100 );

		// Extra field classes
		remove_filter( 'woocommerce_form_field_args', array( $this, 'add_field_type_class' ), 100 );
		remove_filter( 'woocommerce_form_field_args', array( $this, 'add_select2_field_class' ), 100 );

		// Checkbox label wrapper
		remove_filter( 'woocommerce_form_field_checkbox', array( $this, 'add_checkbox_label_text_wrapper' ), 100 );
	}



	/**
	 * Add settings to the plugin settings JS object.
	 *
	 * @param   array  $settings  JS settings object of the plugin.
	 */
	public function add_js_settings( $settings ) {
		// Add checkout fields attributes to JS settings
		$settings[ 'checkoutFields' ] = WC()->checkout()->get_checkout_fields();

		// Initialize variables
		$override_attributes = array();

		/**
		 * Filters which attributes to override for specific checkout fields on address i18n locale information.
		 *
		 * @since 4.2.5
		 *
		 * @param array $override_field_attributes Field keys mapped to lists of attribute keys to override. Ie. `array( 'shipping_phone' => array( 'label', 'required' ) )`.
		 */
		$override_field_attributes = apply_filters( 'fc_checkout_address_i18n_override_locale_field_attributes', array() );

		/**
		 * Filters whether to override the `required` attribute for address i18n locale information.
		 *
		 * IMPORTANT: This filter is intended to be used with some 3rd-party Checkout Field Editor
		 * plugins. Be extra careful when changing the list of attributes to override for address
		 * i18n (internationalization), as it may cause other fields to behave unexpectedly, such
		 * as the State field becoming optional when it should be required.
		 *
		 * @since 3.0.5
		 *
		 * @param bool $override_required Whether to override the `required` attribute for address i18n.
		 */
		$override_required = apply_filters( 'fc_checkout_address_i18n_override_locale_required_attribute', false );

		// Maybe add `required` attribute to list of attributes to override globally
		if ( true === $override_required ) {
			$override_attributes[] = 'required';
		}

		// Add address i18n settings
		$settings[ 'addressI18n' ] = array(
			/**
			 * Filters which attributes to globally override for address i18n locale information.
			 *
			 * IMPORTANT: This filter is intended to be used with some 3rd-party Checkout Field Editor
			 * plugins. Be extra careful when changing the list of attributes to override for address
			 * i18n (internationalization), as it may cause other fields to behave unexpectedly, such
			 * as the State field becoming optional when it should be required.
			 *
			 * @since 3.0.5
			 *
			 * @param array $override_attributes Attributes to override globally.
			 */
			'overrideLocaleAttributes'      => apply_filters( 'fc_checkout_address_i18n_override_locale_attributes', $override_attributes ),
			'overrideLocaleFieldAttributes' => $override_field_attributes,
		);

		return $settings;
	}



	/**
	 * Get the checkout fields args.
	 */
	public function get_checkout_field_args() {
		/**
		 * Filters the description of the billing email field.
		 *
		 * @since 2.0.3
		 *
		 * @param string $value Value to filter.
		 */
		$billing_email_description = apply_filters( 'fc_checkout_email_field_description', __( 'Order number and receipt will be sent to this email address.', 'fluid-checkout' ) );
		$billing_company_class = 'required' === FluidCheckout_Settings::instance()->get_option( 'woocommerce_checkout_phone_field' ) ? 'form-row-last' : 'form-row-wide';

		$fields_args = array(
			'billing_email'         => array( 'priority' => 5, 'description' => $billing_email_description, 'type' => 'email', 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'contact email', 'data-leadin-email' => true ) ),

			'billing_first_name'    => array( 'priority' => 10, 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'contact given-name', 'data-leadin-fname' => true ) ),
			'billing_last_name'     => array( 'priority' => 20, 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'contact family-name', 'data-leadin-lname' => true ) ),
			'billing_phone'         => array( 'priority' => 30, 'class' => array( 'form-row-first' ), 'type' => 'tel', 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'contact tel', 'data-leadin-telephone' => true ) ),
			'billing_company'       => array( 'priority' => 40, 'class' => array( $billing_company_class ), 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'billing organization' ) ),
			'billing_address_1'     => array( 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'billing address-line1' ) ),
			'billing_address_2'     => array( 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'billing address-line2' ) ),
			'billing_city'          => array( 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'billing address-level2' ) ),
			'billing_state'         => array( 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'billing address-level1' ) ),
			'billing_country'       => array( 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'billing country' ) ),
			'billing_postcode'      => array( 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'billing postal-code' ) ),

			'shipping_first_name'   => array( 'priority' => 10, 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'shipping given-name' ) ),
			'shipping_last_name'    => array( 'priority' => 20, 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'shipping family-name' ) ),
			'shipping_company'      => array( 'priority' => 30, 'class' => array( 'form-row-wide' ), 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'shipping organization' ) ),
			'shipping_address_1'    => array( 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'shipping address-line1' ) ),
			'shipping_address_2'    => array( 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'shipping address-line2' ) ),
			'shipping_city'         => array( 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'shipping address-level2' ) ),
			'shipping_state'        => array( 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'shipping address-level1' ) ),
			'shipping_country'      => array( 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'shipping country' ) ),
			'shipping_postcode'     => array( 'autocomplete' => 'off', 'custom_attributes' => array( 'data-autocomplete' => 'shipping postal-code' ) ),

			'account_password'      => array( 'label' => __( 'Account password', 'fluid-checkout' ) ),
		);

		// Only apply class changes on checkout and account pages
		if ( function_exists( 'is_checkout' ) && ( is_checkout() || is_account_page() || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) ) {
			$fields_args[ 'shipping_city' ][ 'class' ] = array( 'form-row-first' );
			$fields_args[ 'shipping_state' ][ 'class' ] = array( 'form-row-last' );
			$fields_args[ 'shipping_postcode' ][ 'class' ] = array( 'form-row-first' );
		}

		/**
		 * Filters the argument overrides applied to checkout fields.
		 *
		 * @since 1.2.0
		 *
		 * @param array $fields_args Fields args.
		 */
		return apply_filters( 'fc_checkout_field_args', $fields_args );
	}

	/**
	 * Add address i18n override field attributes.
	 *
	 * @param   array  $override_field_attributes  Field keys mapped to lists of attribute keys to override. Ie. `array( 'shipping_phone' => array( 'label', 'required' ) )`.
	 */
	public function add_address_i18n_override_field_attributes( $override_field_attributes ) {
		// Merge with default attributes
		$override_field_attributes = array_merge(
			$override_field_attributes,
			array(
				'billing_phone' => array( 'label', 'required', 'priority' ),
			),
		);

		return $override_field_attributes;
	}



	/**
	 * Change default locale fields args.
	 *
	 * @param   array  $fields  Default address fields args.
	 */
	public function change_default_locale_field_args( $fields ) {
		$new_field_args = array();

		// Maybe change address 1 field description
		/**
		 * Filters whether the address line 1 field description is replaced.
		 *
		 * @since 3.0.2
		 *
		 * @param bool $value Value to filter. Default true.
		 */
		if ( true === apply_filters( 'fc_apply_address_1_field_description', true ) ) {
			$new_field_args[ 'address_1' ] = array( 'class' => array( 'form-row-wide' ), 'description' => __( 'House number and street name', 'woocommerce' ), 'placeholder' => '' );
		}

		// Maybe change address 2 field description and place holder
		/**
		 * Filters whether the address line 2 field description and placeholder are replaced.
		 *
		 * @since 3.0.2
		 *
		 * @param bool $value Value to filter. Default true.
		 */
		if ( true === apply_filters( 'fc_apply_address_2_field_description', true ) ) {
			$address_2_field_description = __( 'Apartment, unit, building, floor, etc.', 'fluid-checkout' );
			$new_field_args[ 'address_2' ] = array( 'class' => array( 'form-row-wide' ), 'description' => $address_2_field_description, 'placeholder' => $address_2_field_description );
		}

		// Only apply class changes on checkout and account pages
		if ( function_exists( 'is_checkout' ) && ( is_checkout() || is_account_page() || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) ) {
			$new_field_args[ 'city' ][ 'class' ] = array( 'form-row-first' );
			$new_field_args[ 'state' ][ 'class' ] = array( 'form-row-last' );
			$new_field_args[ 'postcode' ][ 'class' ] = array( 'form-row-first' );
		}

		/**
		 * Filters the default field arguments applied for the current locale.
		 *
		 * @since 1.2.0
		 *
		 * @param array $new_field_args New field args.
		 */
		$new_field_args = apply_filters( 'fc_default_locale_field_args', $new_field_args );

		foreach( $fields as $field_key => $original_args ) {
			$new_args = array_key_exists( $field_key, $new_field_args ) ? $new_field_args[ $field_key ] : array();
			$fields[ $field_key ] = $this->merge_form_field_args( $original_args, $new_args );
		}

		return $fields;
	}



	/**
	 * Maybe change shipping company field arguments to make it required, optional or remove the field.
	 *
	 * When shipping company is optional and billing company is required, also clears the shipping
	 * company `required` flag set by WooCommerce's shared company field option.
	 *
	 * @param   array  $fields  Fields used in checkout.
	 */
	public function maybe_change_shipping_company_field_args( $fields ) {
		// Bail if fields are not valid
		if ( ! is_array( $fields ) ) { return $fields; }

		// Bail if shipping company field is not available
		if ( ! array_key_exists( 'shipping_company', $fields ) ) { return $fields; }

		// Get field visibility option values
		$field_visibility           = FluidCheckout_Settings::instance()->get_option( 'fc_shipping_company_field_visibility' );
		$billing_company_visibility = FluidCheckout_Settings::instance()->get_option( 'woocommerce_checkout_company_field' );

		// Maybe remove the field
		if ( 'no' === $field_visibility ) {
			unset( $fields[ 'shipping_company' ] );
		}
		// Maybe set as required
		elseif ( 'required' === $field_visibility && is_array( $fields[ 'shipping_company' ] ) ) {
			$fields[ 'shipping_company' ][ 'required' ] = true;
		}
		// Maybe set as optional, only to undo the shared WooCommerce company option
		// leaking the billing `required` state into the shipping company field.
		elseif ( 'optional' === $field_visibility && 'required' === $billing_company_visibility && is_array( $fields[ 'shipping_company' ] ) ) {
			$fields[ 'shipping_company' ][ 'required' ] = false;
		}

		return $fields;
	}



	/**
	 * Remove the class `screen-reader-text` from the label of some fields.
	 *
	 * @param   array  $fields  Default address fields args.
	 */
	public function remove_screen_reader_class_default_locale_field_args( $fields ) {
		// Bail if fields are not valid
		if ( ! is_array( $fields ) ) { return $fields; }

		// Define target field ids
		$target_field_ids = array( 'address_2' );

		// Iterate over fields
		foreach( $fields as $field_key => $field_args ) {
			// Skip if field is not in the target list
			if ( ! in_array( $field_key, $target_field_ids ) ) { continue; }

			// Skip if field args are not valid
			if ( ! is_array( $fields[ $field_key ] ) ) { continue; }

			// Maybe initialize `label_class` array
			if ( ! array_key_exists( 'label_class', $fields[ $field_key ] ) || ! is_array( $fields[ $field_key ][ 'label_class' ] ) ) {
				$fields[ $field_key ][ 'label_class' ] = array();
			}

			// Remove `screen-reader-text` class from the field label
			if ( array_key_exists( 'label_class', $fields[ $field_key ] ) && in_array( 'screen-reader-text', $fields[ $field_key ][ 'label_class' ] ) ) {
				// Get class key
				$class_key = array_search( 'screen-reader-text', $fields[ $field_key ][ 'label_class' ] );

				// Unset the class directly to the field args
				unset( $fields[ $field_key ][ 'label_class' ][ $class_key ] );
			}
		}

		return $fields;
	}



	/**
	 * Add a class to fields with description for default locale fields.
	 *
	 * @param   array  $fields  Default address fields args.
	 */
	public function add_field_has_description_class_default_locale_field_args( $fields ) {
		// Bail if fields are not valid
		if ( ! is_array( $fields ) ) { return $fields; }

		foreach( $fields as $field_key => $field_args ) {
			// Skip if field args are not valid
			if ( ! is_array( $fields[ $field_key ] ) ) { continue; }

			// Bail if field does not have description
			if ( ! array_key_exists( 'description', $fields[ $field_key ] ) ) { continue; }

			// Maybe initialize `class` array
			if ( ! array_key_exists( 'class', $fields[ $field_key ] ) || ! is_array( $fields[ $field_key ][ 'class' ] ) ) {
				$fields[ $field_key ][ 'class' ] = array();
			}

			// Maybe add class for field with description
			if ( ! in_array( 'has-description', $fields[ $field_key ][ 'class' ] ) ) {
				array_push( $fields[ $field_key ][ 'class' ], 'has-description' );
			}
		}

		return $fields;
	}



	/**
	 * Add a class to fields with description for WooCommerce fields.
	 *
	 * @param   array  $fields  Default address fields args.
	 */
	public function add_field_has_description_class_checkout_fields_args( $fields ) {
		// Bail if fields are not valid
		if ( ! is_array( $fields ) ) { return $fields; }

		// Iterate over fields
		foreach( $fields as $field_key => $field_args ) {
			// Skip if field args are not valid
			if ( ! is_array( $field_args ) ) { continue; }

			// Skip if field does not have description
			if ( ! array_key_exists( 'description', $field_args ) ) { continue; }

			// Maybe initialize `class` array directly on `$fields`, because `$field_args` is a copy
			if ( ! array_key_exists( 'class', $fields[ $field_key ] ) || ! is_array( $fields[ $field_key ][ 'class' ] ) ) {
				// Create a new class array directly in the fields array
				$fields[ $field_key ][ 'class' ] = array();
			}

			// Maybe add class for field with description
			if ( ! in_array( 'has-description', $fields[ $field_key ][ 'class' ] ) ) {
				// Add class directly to the fields array
				array_push( $fields[ $field_key ][ 'class' ], 'has-description' );
			}
		}

		return $fields;
	}



	/**
	 * Remove `form-row-XX` classes from field classes to avoid conflicts the merge the new classes into it.
	 *
	 * @param   array  $field_classes  Contains field classes.
	 * @param   array  $new_classes   New classes to merge into $field_classes.
	 *
	 * @return  array  $field_classes  Changed field classes.
	 */
	public function merge_form_field_class_args( $field_classes, $new_classes ) {
		// Set default value
		$field_classes = is_array( $field_classes ) ? $field_classes : array();
		$new_classes = is_array( $new_classes ) ? $new_classes : array();

		// Maybe convert the class argument to an array
		if ( is_string( $field_classes ) ) {
			$field_classes = explode( ' ', $field_classes );
		}

		// Maybe remove form-row-XX classes
		$form_row_classes = array( 'form-row-first', 'form-row-last', 'form-row-wide', 'form-row-middle' );

		if ( array_intersect( $new_classes, $form_row_classes ) ) {
			$field_classes = array_diff( $field_classes, $form_row_classes );
		}

		$field_classes = array_merge( $field_classes, $new_classes );

		return $field_classes;
	}



	/**
	 * Merge args for one checkout field.
	 *
	 * @param   array  $field_args      The original field args.
	 * @param   array  $new_field_args  The new field args to be merged.
	 *
	 * @return  array                   Changed field arguments.
	 */
	public function merge_form_field_args( $field_args, $new_field_args ) {
		// Bail if parameters are invalid
		if ( ! is_array( $field_args ) || ! is_array( $new_field_args ) ) { return $field_args; }

		// Merge class args and remove it from $new_field_args to avoid conflicts when merging all field args below
		if ( array_key_exists( 'class', $new_field_args ) && array_key_exists( 'class', $field_args ) ) {
			$field_args[ 'class' ] = $this->merge_form_field_class_args( $field_args[ 'class' ], $new_field_args[ 'class' ] );
			unset( $new_field_args[ 'class' ] );
		}

		$field_args = array_merge( $field_args, $new_field_args );

		return $field_args;
	}



	/**
	 * Change Address Fields arguments for account address edit form.
	 *
	 * @param   array  $fields  Fields used in checkout.
	 */
	public function change_checkout_field_args( $fields ) {
		// Bail if fields are not available
		if ( ! is_array( $fields ) ) { return $fields; }

		// Get new field args
		$new_field_args = $this->get_checkout_field_args();

		// Merge new field args into the original field args
		foreach( $fields as $field_key => $original_args ) {
			// Skip if field args are not valid
			if ( ! is_array( $original_args ) ) { continue; }

			$new_args = array_key_exists( $field_key, $new_field_args ) ? $new_field_args[ $field_key ] : array();
			$fields[ $field_key ] = $this->merge_form_field_args( $original_args, $new_args );
		}

		return $fields;
	}



	/**
	 * Change order fields args.
	 *
	 * @param   array  $fields  Fields used in checkout.
	 */
	public function change_order_field_args( $fields ) {
		// Bail if checkout field groups are not valid
		if ( ! is_array( $fields ) ) { return $fields; }

		$field_group = 'order';

		// Skip if order field group is not available
		if ( ! array_key_exists( $field_group, $fields ) || ! is_array( $fields[ $field_group ] ) ) {
			return $fields;
		}

		$fields[ $field_group ] = $this->change_checkout_field_args( $fields[ $field_group ] );
		return $fields;
	}



	/**
	 * Change account fields args.
	 *
	 * @param   array  $fields  Fields used in checkout.
	 */
	public function change_account_field_args( $fields ) {
		// Bail if checkout field groups are not valid
		if ( ! is_array( $fields ) ) { return $fields; }

		$field_group = 'account';

		// Skip if account field group is not available
		if ( ! array_key_exists( $field_group, $fields ) || ! is_array( $fields[ $field_group ] ) ) {
			return $fields;
		}

		$fields[ $field_group ] = $this->change_checkout_field_args( $fields[ $field_group ] );
		return $fields;
	}



	/**
	 * Add extra class field types.
	 *
	 * @param   array   $args   Checkout field args.
	 * @param   string  $key    Field key.
	 * @param   mixed   $value  Field value.
	 *
	 * @return  array           Modified checkout field args.
	 */
	public function add_field_type_class( $args, $key, $value ) {
		// Initialize class argument if not existing yet
		if ( ! array_key_exists( 'class', $args ) ) { $args[ 'class' ] = array(); }

		// Add extra class
		$args[ 'class' ] = $this->merge_form_field_class_args( $args[ 'class' ], array( 'fc-' . $args[ 'type' ] . '-field' ) );

		return $args;
	}



	/**
	 * Add extra class for `select2` fields.
	 *
	 * @param   array   $args   Checkout field args.
	 * @param   string  $key    Field key.
	 * @param   mixed   $value  Field value.
	 *
	 * @return  array           Modified checkout field args.
	 */
	public function add_select2_field_class( $args, $key, $value ) {
		// Define field types which render as a `select2` field
		/**
		 * Filters the select2 field types.
		 *
		 * @since 1.5.0
		 *
		 * @param array $types List of values to filter.
		 */
		$select2_field_types = apply_filters( 'fc_select2_field_types', array( 'country', 'state', 'select' ) );

		// Bail if field type is not a `select2` field
		if ( ! in_array( $args[ 'type' ], $select2_field_types ) ) { return $args; }

		// Initialize class argument if not existing yet
		if ( ! array_key_exists( 'class', $args ) ) { $args[ 'class' ] = array(); }

		// Define extra classes to add
		$extra_classes = array( 'fc-select2-field' );

		// Add extra class for type of `select` fields
		// which is needed when fields change type dynamically.
		// Treat `state` fields differently
		if ( 'state' === $args[ 'type' ] ) {
			/* Get country this state field is representing */
			$for_country = isset( $args['country'] ) ? $args['country'] : WC()->checkout()->get_value( 'billing_state' === $key ? 'billing_country' : 'shipping_country' );
			$states      = WC()->countries->get_states( $for_country );

			// Text field
			if ( false === $states ) {
				$extra_classes[] = 'fc-select-field--text';
			}
			// Hidden field
			else if ( is_array( $states ) && empty( $states ) ) {
				$extra_classes[] = 'fc-select-field--hidden';
			}
			// Select field
			else {
				$extra_classes[] = 'fc-select-field--select';
			}
		}
		// Add `select` type class otherwise
		else {
			$extra_classes[] = 'fc-select-field--select';
		}

		// Add extra classes
		$args[ 'class' ] = $this->merge_form_field_class_args( $args[ 'class' ], $extra_classes );

		return $args;
	}



	/**
	 * Stop labels from pointing at a hidden state or country input.
	 *
	 * WooCommerce still prints `<label for="billing_state">` when the state list is empty,
	 * and `<label for="billing_country">` when only one country is sold. The control is
	 * `<input type="hidden">`, which is not a labelable element, so Chrome reports that
	 * the label's `for` does not match a form control. The caption is kept as a span and
	 * `address-i18n.js` restores a label when the state control becomes a text box or dropdown.
	 *
	 * @param   string  $field  Field HTML.
	 * @param   string  $key    Field key.
	 * @param   array   $args   Field arguments.
	 * @param   mixed   $value  Field value.
	 *
	 * @return  string          Field HTML.
	 */
	public function fix_hidden_field_label_association( $field, $key, $args, $value ) {
		// Bail if the field markup cannot be adjusted
		if ( ! is_string( $field ) || '' === $field || ! is_array( $args ) ) { return $field; }

		// Field id, falling back to the field key
		$field_id = '';
		if ( isset( $args['id'] ) && is_string( $args['id'] ) && '' !== $args['id'] ) {
			$field_id = $args['id'];
		}
		elseif ( is_string( $key ) ) {
			$field_id = $key;
		}

		// Bail if this field does not render its control as a hidden input
		if ( '' === $field_id || ! $this->markup_has_hidden_input_with_id( $field, $field_id ) ) { return $field; }

		$field = $this->replace_label_for_hidden_input( $field, $field_id );

		// Keep the plain label so `address-i18n.js` can rebuild it when the control becomes visible again
		$label_text = isset( $args['label'] ) ? trim( wp_strip_all_tags( (string) $args['label'] ) ) : '';
		if ( '' !== $label_text && false === strpos( $field, 'data-fc-field-label=' ) ) {
			$field = $this->add_hidden_field_label_data_attribute( $field, $field_id, $label_text );
		}

		return $field;
	}

	/**
	 * Whether the field markup contains a hidden input with this id.
	 *
	 * @param   string  $field     Field HTML.
	 * @param   string  $field_id  Control id.
	 *
	 * @return  bool
	 */
	public function markup_has_hidden_input_with_id( $field, $field_id ) {
		if ( ! is_string( $field ) || ! preg_match_all( '/<input\b[^>]*>/i', $field, $inputs ) ) { return false; }

		$id_pattern   = '/\bid=(["\'])' . preg_quote( $field_id, '/' ) . '\1/';
		$type_pattern = '/\btype=(["\'])hidden\1/i';

		foreach ( $inputs[0] as $input ) {
			if ( preg_match( $id_pattern, $input ) && preg_match( $type_pattern, $input ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Replace a label that targets a hidden input with a non-label caption.
	 *
	 * @param   string  $field     Field HTML.
	 * @param   string  $field_id  Control id.
	 *
	 * @return  string             Field HTML.
	 */
	public function replace_label_for_hidden_input( $field, $field_id ) {
		$replaced = preg_replace_callback(
			'/<label\b([^>]*)>(.*?)<\/label>/is',
			function( $matches ) use ( $field_id ) {
				$attributes = $matches[1];
				$inner_html = $matches[2];

				// Leave labels that point at a different control
				if ( ! preg_match( '/\bfor=(["\'])' . preg_quote( $field_id, '/' ) . '\1/', $attributes ) ) {
					return $matches[0];
				}

				// An empty label cannot name the control. Drop it instead of leaving an empty caption.
				if ( '' === trim( wp_strip_all_tags( html_entity_decode( $inner_html, ENT_QUOTES, 'UTF-8' ) ) ) ) {
					return '';
				}

				// Drop `for`. A hidden input is not labelable, and a label without `for` is its own DevTools issue.
				$attributes = preg_replace( '/\s*\bfor=(["\'])' . preg_quote( $field_id, '/' ) . '\1/', '', $attributes, 1 );

				if ( preg_match( '/\bclass=(["\'])(.*?)\1/', $attributes, $class_match ) ) {
					$classes    = trim( $class_match[2] . ' fc-form-field-label' );
					$attributes = preg_replace( '/\bclass=(["\']).*?\1/', 'class="' . esc_attr( $classes ) . '"', $attributes, 1 );
				}
				else {
					$attributes .= ' class="fc-form-field-label"';
				}

				if ( false === strpos( $attributes, 'data-fc-label-for=' ) ) {
					$attributes .= ' data-fc-label-for="' . esc_attr( $field_id ) . '"';
				}

				return '<span' . $attributes . '>' . $inner_html . '</span>';
			},
			$field
		);

		return is_string( $replaced ) ? $replaced : $field;
	}

	/**
	 * Store the plain label on the field row so a later country change can rebuild it.
	 *
	 * @param   string  $field       Field HTML.
	 * @param   string  $field_id    Control id.
	 * @param   string  $label_text  Plain label text.
	 *
	 * @return  string               Field HTML.
	 */
	public function add_hidden_field_label_data_attribute( $field, $field_id, $label_text ) {
		$replaced = preg_replace(
			'/(<[a-z0-9]+\b[^>]*\bid=(["\'])' . preg_quote( $field_id . '_field', '/' ) . '\2)([^>]*>)/i',
			'$1 data-fc-field-label="' . esc_attr( $label_text ) . '"$3',
			$field,
			1
		);

		return is_string( $replaced ) ? $replaced : $field;
	}



	/**
	 * Add a wrapper element to checkbox fields label text.
	 * 
	 * @param   string  $field  The HTML for the field.
	 * @param   string  $key    The field key.
	 * @param   array   $args   The field args.
	 * @param   string  $value  The field value.
	 */
	public function add_checkbox_label_text_wrapper( $field, $key, $args, $value ) {
		// Bail if field is not a checkbox field
		if ( ! is_array( $args ) || ! array_key_exists( 'type', $args ) || 'checkbox' !== $args[ 'type' ] ) { return $field; }

		//
		// COPIED FROM `woocommerce_form_field` function
		//
		if ( $args['required'] ) {
			$args['class'][] = 'validate-required';
			$required        = '&nbsp;<abbr class="required" title="' . esc_attr__( 'required', 'woocommerce' ) . '">*</abbr>';
		} else {
			$required = '&nbsp;<span class="optional">(' . esc_html__( 'optional', 'woocommerce' ) . ')</span>';
		}

		if ( is_string( $args['label_class'] ) ) {
			$args['label_class'] = array( $args['label_class'] );
		}

		if ( is_null( $value ) ) {
			$value = $args['default'];
		}

		// Custom attribute handling.
		$custom_attributes         = array();
		$args['custom_attributes'] = array_filter( (array) $args['custom_attributes'], 'strlen' );

		// CHANGE: Check whether the maxlength attribute is set and not empty and add it to the custom attributes
		if ( isset( $args['maxlength'] ) && $args['maxlength'] ) {
			$args['custom_attributes']['maxlength'] = absint( $args['maxlength'] );
		}

		// CHANGE: Check whether the minlength attribute is set and not empty
		if ( isset( $args['minlength'] ) && $args['minlength'] ) {
			$args['custom_attributes']['minlength'] = absint( $args['minlength'] );
		}

		if ( ! empty( $args['autocomplete'] ) ) {
			$args['custom_attributes']['autocomplete'] = $args['autocomplete'];
		}

		if ( true === $args['autofocus'] ) {
			$args['custom_attributes']['autofocus'] = 'autofocus';
		}

		if ( $args['description'] ) {
			$args['custom_attributes']['aria-describedby'] = $args['id'] . '-description';
		}

		if ( ! empty( $args['custom_attributes'] ) && is_array( $args['custom_attributes'] ) ) {
			foreach ( $args['custom_attributes'] as $attribute => $attribute_value ) {
				$custom_attributes[] = esc_attr( $attribute ) . '="' . esc_attr( $attribute_value ) . '"';
			}
		}
		//
		// END - COPIED FROM `woocommerce_form_field` function
		//

		// Replace the original label text adding a wrapper element to it
		$field = str_replace( $args['label'] . $required . '</label>', '<span class="fc-checkbox-label-text">' . $args['label'] . $required . '</span>' . '</label>', $field );

		return $field;
	}

}

FluidCheckout_CheckoutFields::instance();
