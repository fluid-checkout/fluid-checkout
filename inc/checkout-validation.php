<?php
defined( 'ABSPATH' ) || exit;

/**
 * Customizations to the checkout page.
 */
class FluidCheckout_Validation extends FluidCheckout {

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
		if ( 'yes' !== FluidCheckout_Settings::instance()->get_option( 'fc_enable_checkout_validation' ) ) { return false; }

		return true;
	}



	/**
	 * Initialize hooks.
	 */
	public function hooks() {
		// Bail if not on front end
		if ( is_admin() ) { return; }

		// Bail if feature is not enabled
		if( ! $this->is_feature_enabled() ) { return; }

		// Body class
		add_filter( 'body_class', array( $this, 'add_body_class' ) );

		// Enqueue assets
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ), 10 );
		// After FluidCheckout_Enqueue::maybe_enqueue_checkout_scripts (105) restores the `wc-checkout` chain.
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ), 110 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_mailcheck_assets' ), 10 );

		// JS settings object
		add_filter( 'fc_js_settings', array( $this, 'add_js_settings' ), 10 );

		// Mailcheck validation
		add_filter( 'fc_checkout_field_args' , array( $this, 'maybe_enable_mailcheck_on_email_field_args' ), 10 );

		// Add validation status classes to checkout fields
		add_filter( 'woocommerce_form_field_args', array( $this, 'add_checkout_field_validation_status_classes' ), 100, 3 );
		add_filter( 'woocommerce_form_field_args', array( $this, 'add_checkout_field_validation_icon_hide_class' ), 100, 3 );
		add_filter( 'woocommerce_form_field_args', array( $this, 'maybe_add_postcode_inputmode_attribute' ), 110, 3 );

		// Fix required marker accessibility
		add_filter( 'woocommerce_form_field', array( $this, 'change_required_field_attributes' ), 100, 4 );
	}



	/**
	 * Undo hooks.
	 */
	public function undo_hooks() {
		// Bail if not on front end
		if ( is_admin() ) { return; }

		// Body class
		remove_filter( 'body_class', array( $this, 'add_body_class' ) );

		// Enqueue assets
		remove_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );
		remove_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ), 10 );
		remove_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ), 110 );
		remove_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_mailcheck_assets' ), 10 );

		// JS settings object
		remove_filter( 'fc_js_settings', array( $this, 'add_js_settings' ), 10 );

		// Mailcheck validation
		remove_filter( 'fc_checkout_field_args' , array( $this, 'maybe_enable_mailcheck_on_email_field_args' ), 10 );

		// Add validation status classes to checkout fields
		remove_filter( 'woocommerce_form_field_args', array( $this, 'add_checkout_field_validation_status_classes' ), 100, 3 );
		remove_filter( 'woocommerce_form_field_args', array( $this, 'add_checkout_field_validation_icon_hide_class' ), 100, 3 );
		remove_filter( 'woocommerce_form_field_args', array( $this, 'maybe_add_postcode_inputmode_attribute' ), 110, 3 );

		// Fix required marker accessibility
		remove_filter( 'woocommerce_form_field', array( $this, 'change_required_field_attributes' ), 100, 4 );
	}



	/**
	 * Add page body class for feature detection.
	 *
	 * @param array  $classes  Current classes.
	 */
	public function add_body_class( $classes ) {
		// Bail if not on checkout or the edit address page
		if ( ! $this->should_enqueue_validation_assets() ) { return $classes; }

		return array_merge( $classes, array( 'has-fc-checkout-validation' ) );
	}



	/**
	 * Register assets.
	 */
	public function register_assets() {
		// Styles
		wp_register_style( 'fc-checkout-validation', FluidCheckout_Enqueue::instance()->get_style_url( 'css/checkout-validation' ), NULL, NULL );

		// Scripts
		wp_register_script( 'fc-checkout-validation', FluidCheckout_Enqueue::instance()->get_script_url( 'js/checkout-validation' ), array( 'jquery', 'wc-checkout', 'fc-utils' ), NULL, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_add_inline_script( 'fc-checkout-validation', 'window.addEventListener("load",function(){CheckoutValidation.init(fcSettings.checkoutValidation);});' );
		wp_register_script( 'fc-mailcheck', FluidCheckout_Enqueue::instance()->get_script_url( 'js/lib/mailcheck' ), array( 'jquery' ), NULL, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_register_script( 'fc-mailcheck-init', FluidCheckout_Enqueue::instance()->get_script_url( 'js/mailcheck-init' ), array( 'jquery', 'fc-utils', 'fc-mailcheck' ), NULL, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_add_inline_script( 'fc-mailcheck-init', 'window.addEventListener("load",function(){MailcheckInit.init(fcSettings.checkoutValidation.mailcheckSuggestions);});' );

		// Brazilian documents validation script
		wp_register_script( 'fc-checkout-validation-brazilian-documents', FluidCheckout_Enqueue::instance()->get_script_url( 'js/checkout-validation-brazilian-documents' ), array( 'jquery', 'fc-utils', 'fc-checkout-validation' ), NULL, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_add_inline_script( 'fc-checkout-validation-brazilian-documents', 'window.addEventListener("load",function(){CheckoutValidationBrazilianDocuments.init(fcSettings.checkoutValidationBrazilianDocuments);});' );
	}

	/**
	 * Enqueue scripts.
	 */
	public function enqueue_assets() {
		// Styles
		wp_enqueue_style( 'fc-checkout-validation' );

		// Scripts
		wp_enqueue_script( 'fc-checkout-validation' );
	}

	/**
	 * Enqueue scripts for Brazilian documents validation.
	 */
	public function enqueue_mailcheck_assets() {
		// Scripts
		wp_enqueue_script( 'fc-mailcheck' );
		wp_enqueue_script( 'fc-mailcheck-init' );
	}

	/**
	 * Enqueue scripts for Brazilian documents validation.
	 */
	public function enqueue_scripts_brazilian_documents_validation() {
		// Scripts
		wp_enqueue_script( 'fc-checkout-validation-brazilian-documents' );
	}

	/**
	 * Maybe enqueue assets.
	 */
	public function maybe_enqueue_assets() {
		// Bail if not on checkout or the edit address page
		if ( ! $this->should_enqueue_validation_assets() ) { return; }

		$this->enqueue_assets();
	}

	/**
	 * Whether checkout validation scripts should load (checkout or customer account address).
	 */
	public function should_enqueue_validation_assets() {
		// Checkout page or checkout fragment
		if ( FluidCheckout_Steps::instance()->is_checkout_page_or_fragment() ) { return true; }

		// Edit address endpoint on the account page
		if ( function_exists( 'is_account_page' ) && function_exists( 'is_wc_endpoint_url' ) && is_account_page() && is_wc_endpoint_url( 'edit-address' ) ) { return true; }

		return false;
	}

	/**
	 * Maybe enqueue assets.
	 */
	public function maybe_enqueue_mailcheck_assets() {
		// Bail if not at checkout
		if ( ! FluidCheckout_Steps::instance()->is_checkout_page_or_fragment() ) { return; }

		// Bail if feature is not enabled
		if ( ! $this->is_email_typo_suggestions_enabled() ) { return; }

		// Enqueue Mailcheck assets
		$this->enqueue_mailcheck_assets();
	}




	/**
	 * Add settings to the plugin settings JS object.
	 *
	 * @param   array  $settings  JS settings object of the plugin.
	 */
	public function add_js_settings( $settings ) {

		/**
		 * Filters the checkout field validation settings passed to the frontend script.
		 *
		 * @since 1.2.0
		 *
		 * @param array $settings Settings to output.
		 */
		$settings[ 'checkoutValidation' ] = apply_filters( 'fc_checkout_validation_script_settings', array(
			'formSelector'                       => 'form.checkout, .woocommerce-MyAccount-content form',
			'formRowSelector'                    => '.form-row, .shipping-method__package',
			'validateFieldsSelector'             => '.input-text, .input-checkbox, input[type="date"], select, .shipping-method__options',
			'referenceNodeSelector'              => '.input-text, .input-checkbox, input[type="date"], select, .shipping-method__options',
			'alwaysValidateFieldsSelector'       => '',
			'typePostcodeSelector'               => '.validate-postcode',
			// Disable instant postcode validation when WooCommerce rules are filtered because PHP callbacks cannot be safely mirrored in the browser.
			'postcodeRules'                      => has_filter( 'woocommerce_validate_postcode' ) ? null : $this->get_postcode_validation_rules_for_script(),
			// Keep the numeric keyboard hint even when postcode rules are disabled.
			'numericInputCountries'              => $this->get_numeric_input_postcode_countries(),
			'mailcheckSuggestions'               => array(
				/**
				 * Filters the email typo suggestion message.
				 *
				 * @since 4.1.5
				 *
				 * @param string $text Text to display.
				 */
				'suggestedElementTemplate'       => '<div class="fc-mailcheck-suggestion" data-mailcheck-suggestion>' . sprintf( apply_filters( 'fc_mailcheck_suggestion_message', 
					/* translators: %s: html for the email address typo correction suggestion link */
					__( 'Did you mean %s?', 'fluid-checkout' ) ), '<a class="mailcheck-suggestion" href="#apply-suggestion" role="button" aria-label="'.esc_attr( __( 'Change email address to: {suggestion-value}', 'fluid-checkout' ) ).'" data-mailcheck-apply data-suggestion-value="{suggestion-value}">{suggestion}</a>' ) . '</div>',
			),
			'validationMessages'                 => array(
				'required'                       => __( 'This is a required field.', 'fluid-checkout' ),
				'email'                          => __( 'This is not a valid email address.', 'fluid-checkout' ),
				'confirmation'                   => __( 'This field does not match the related field value.', 'fluid-checkout' ),
				'postcode'                       => __( 'Please enter a valid postcode / ZIP.', 'fluid-checkout' ),
			),
		) );

		// Add validation settings
		/**
		 * Filters the Brazilian CPF and CNPJ validation settings passed to the frontend script.
		 *
		 * @since 2.5.0
		 *
		 * @param array $settings Settings to output.
		 */
		$settings[ 'checkoutValidationBrazilianDocuments' ] = apply_filters( 'fc_checkout_validation_brazilian_documents_script_settings', array(
			'validateCPF'         => 'yes',
			'validateCNPJ'        => 'yes',
			'validationMessages'  => array(
				'cpf_invalid'          => __( 'The CPF number "{cpf_number}" is invalid.', 'fluid-checkout' ),
				'cnpj_invalid'         => __( 'The CNPJ number "{cnpj_number}" is invalid.', 'fluid-checkout' ),
			),
		) );

		return $settings;
	}



	/**
	 * Check whether the Mailcheck email typo suggestions feature is enabled.
	 */
	public function is_email_typo_suggestions_enabled() {
		/**
		 * Filters whether email typo suggestions are enabled at checkout.
		 *
		 * @since 3.1.5
		 *
		 * @param bool $enabled Whether the feature is enabled. Default true.
		 */
		return true === apply_filters( 'fc_enable_checkout_email_mailcheck', true );
	}



	/**
	 * Checks whether a phone number is valid.
	 *
	 * @param   string  $phone_number  The phone number to validate.
	 * @param   string  $field_key     The field key.
	 * @param   array   $field_args    The field args.
	 *
	 * @return  boolean                 Whether the phone number is valid.
	 */
	public function is_valid_phone_number( $phone_number, $field_key = null, $field_args = null ) {
		$is_valid = WC_Validation::is_phone( $phone_number );
		/**
		 * Filters whether a checkout phone number passes validation.
		 *
		 * @since 2.0.4
		 *
		 * @param bool   $is_valid     Is valid.
		 * @param string $phone_number Phone number to validate.
		 * @param string $field_key    Checkout field key.
		 * @param array  $field_args   Checkout field arguments.
		 */
		return apply_filters( 'fc_checkout_is_valid_phone_number', $is_valid, $phone_number, $field_key, $field_args );
	}



	/**
	 * Change email fields to include custom attribute for Mailcheck selector.
	 *
	 * @param   array  $field_args  Contains checkout field arguments.
	 */
	public function maybe_enable_mailcheck_on_email_field_args( $field_args ) {
		// Bail if feature is not enabled
		if ( ! $this->is_email_typo_suggestions_enabled() ) { return $field_args; }

		// Define custom attributes to enable the Mailcheck feature on email fields
		$email_field_custom_attributes = array( 'data-mailcheck' => 1 );

		// Get list of email fields to apply the custom attributes
		/**
		 * Filters the field keys that receive email typo suggestions.
		 *
		 * @since 1.2.0
		 *
		 * @param array $value Value to filter.
		 */
		$checkout_email_fields = apply_filters( 'fc_checkout_email_fields_for_mailcheck', array( 'billing_email' ) );

		// Apply custom attributes to each email field
		foreach( $field_args as $field => $values ) {
			// Bail if field is not an email field
			if ( ! in_array( $field, $checkout_email_fields ) ) { continue; }

			// Maybe create array of custom attributes for the field
			if ( ! array_key_exists( 'custom_attributes', $field_args[ $field ] ) ) {
				$field_args[ $field ][ 'custom_attributes' ] = array();
			}

			// Add custom attributes to the field
			$field_args[ $field ][ 'custom_attributes' ] = array_merge( $field_args[ $field ][ 'custom_attributes' ] ?: array(), $email_field_custom_attributes );
		}

		return $field_args;
	}



	/**
	 * Add validation status classes to checkout fields args before outputting them to the page.
	 *
	 * @param   array   $args   Checkout field args.
	 * @param   string  $key    Field key.
	 * @param   mixed   $value  Field value.
	 *
	 * @return  array           Modified checkout field args.
	 */
	public function add_checkout_field_validation_status_classes( $args, $key, $value ) {
		// Bail, skip validation for the field
		if ( array_key_exists( 'fc_skip_server_validation', $args ) && true === $args[ 'fc_skip_server_validation' ] ) { return $args; }

		// Initialize class argument if not existing yet
		if ( ! array_key_exists( 'class', $args ) ) { $args['class'] = array(); }

		$format = array_filter( isset( $args['validate'] ) ? (array) $args['validate'] : array() );
		$field_valid = false;

		// Set field as `valid` when it has any value, applies for required or optional fields,
		// other validation rules are applied later that may invalidate the field
		if ( ! empty( $value ) ) {
			$field_valid = true;
		}

		// Validate email fields
		if ( $field_valid && in_array( 'email', $format, true ) && '' !== $value && ! is_email( $value ) ) {
			$field_valid = false;
			$args['class'] = array_merge( $args['class'], array( 'woocommerce-invalid', 'woocommerce-invalid-email' ) );
		}

		// Validate phone fields
		if ( $field_valid && in_array( 'phone', $format, true ) && '' !== $value && ! $this->is_valid_phone_number( $value, $key, $args ) ) {
			$field_valid = false;
			$args['class'] = array_merge( $args['class'], array( 'woocommerce-invalid', 'woocommerce-invalid-phone' ) );
		}

		// Validate postcode fields
		if ( $field_valid && in_array( 'postcode', $format, true ) && '' !== $value ) {
			$fieldset = strpos( $key, 'shipping_' ) !== false ? 'shipping' : 'billing';
			$country = WC()->customer->{"get_{$fieldset}_country"}();
			$formatted_postcode = wc_format_postcode( $value, $country );

			if ( ! WC_Validation::is_postcode( $formatted_postcode, $country ) ) {
				$field_valid = false;
				$args['class'] = array_merge( $args['class'], array( 'woocommerce-invalid', 'woocommerce-invalid-postcode' ) );
			}
		}

		return $args;
	}

	/**
	 * Add extra class to checkout fields to hide the validation icon.
	 *
	 * @param   array   $args   Checkout field args.
	 * @param   string  $key    Field key.
	 * @param   mixed   $value  Field value.
	 *
	 * @return  array           Modified checkout field args.
	 */
	public function add_checkout_field_validation_icon_hide_class( $args, $key, $value ) {
		/**
		 * Filters the no validation icon field types.
		 *
		 * @since 1.5.0
		 *
		 * @param array $types List of values to filter.
		 */
		$no_validation_icon_field_types = apply_filters( 'fc_no_validation_icon_field_types', array( 'hidden', 'checkbox', 'radio' ) );
		/**
		 * Filters the no validation icon field keys.
		 *
		 * @since 1.5.0
		 *
		 * @param array $value Value to filter. Default empty array.
		 */
		$no_validation_icon_field_keys = apply_filters( 'fc_no_validation_icon_field_keys', array() );

		// Bail if field type
		if ( ! in_array( $args[ 'type' ], $no_validation_icon_field_types ) && ! in_array( $args[ 'id' ], $no_validation_icon_field_keys ) ) { return $args; }

		// Initialize class argument if not existing yet
		if ( ! array_key_exists( 'class', $args ) ) { $args['class'] = array(); }

		// Add extra class
		$args['class'] = array_merge( $args['class'], array( 'fc-no-validation-icon' ) );

		return $args;
	}



	/**
	 * Change the fields args for required fields.
	 *
	 * @param   string  $field  Field html markup to be changed.
	 * @param   string  $key    Field key.
	 * @param   arrray  $args   Field args.
	 * @param   mixed   $value  Value of the field. Defaults to `null`.
	 */
	public function change_required_field_attributes( $field, $key, $args, $value ) {
		// Bail if field is not required
		// Use loose comparison for `required` attribute to allow type casting as some plugins use `1` instead of `true` to set fields as required.
		if ( ! array_key_exists( 'required', $args ) || true != $args['required'] ) { return $field; }
		
		// Add `aria-label` to required field labels
		$field = str_replace( '<abbr class="required"', '<abbr class="required" aria-label="' . __( '(Required)', 'fluid-checkout' ) . '" ', $field );
		
		// Add `required` attribute to required fields
		$search_str = null;
		switch ( $args['type'] ) {
			case 'country':
				$countries = 'shipping_country' === $key ? WC()->countries->get_shipping_countries() : WC()->countries->get_allowed_countries();
				if ( 1 !== count( $countries ) ) {
					$search_str = '<select';
				}
				break;
			case 'state':
				/* Get country this state field is representing */
				$for_country = isset( $args['country'] ) ? $args['country'] : WC()->checkout()->get_value( 'billing_state' === $key ? 'billing_country' : 'shipping_country' );
				$states      = WC()->countries->get_states( $for_country );
				// State field is a select when the country has a state list
				if ( ! is_null( $for_country ) && is_array( $states ) ) {
					$search_str = '<select';
				}
				// Otherwise the state field is a text input
				else {
					$search_str = '<input';
				}
				break;
			case 'textarea':
				$search_str = '<textarea';
				break;
			case 'text':
			case 'password':
			case 'datetime':
			case 'datetime-local':
			case 'date':
			case 'month':
			case 'time':
			case 'week':
			case 'number':
			case 'email':
			case 'url':
			case 'tel':
			case 'radio':
			case 'checkbox':
				$search_str = '<input';
				break;
			case 'select':
				$search_str = '<select';
				break;
		}

		// Maybe add required attribute for accessibility
		if ( ! empty( $search_str ) ) {
			$field = str_replace( $search_str, $search_str . ' aria-required="true" ', $field );
		}

		return $field;
	}



	/**
	 * Format a postcode the same way WooCommerce does before is_postcode().
	 *
	 * Checkout runs wc_format_postcode() first. That uppercases the value, removes spaces and hyphens, then inserts the country separator. Values such as PL 00001 and PT 1000001 only match after that step.
	 *
	 * @param   string  $postcode  Postcode to format.
	 * @param   string  $country   Country code.
	 *
	 * @return  string
	 */
	public function format_postcode( $postcode, $country ) {
		$postcode = (string) $postcode;
		$country  = (string) $country;

		// Use WooCommerce's formatter, including the woocommerce_format_postcode filter
		if ( function_exists( 'wc_format_postcode' ) ) {
			return wc_format_postcode( $postcode, $country );
		}

		// Same steps as wc_normalize_postcode()
		$postcode = (string) preg_replace( '/[\s\-]/', '', trim( strtoupper( $postcode ) ) );

		// Insert the separator WooCommerce adds for this country
		switch ( $country ) {
			// Space before the last two digits
			case 'SE':
				$postcode = substr_replace( $postcode, ' ', -2, 0 );
				break;
			// Space before the last three characters
			case 'CA':
			case 'GB':
				$postcode = substr_replace( $postcode, ' ', -3, 0 );
				break;
			// Space after the first three characters
			case 'IE':
				$postcode = substr_replace( $postcode, ' ', 3, 0 );
				break;
			// Hyphen before the last three digits
			case 'BR':
			case 'PL':
				$postcode = substr_replace( $postcode, '-', -3, 0 );
				break;
			// Hyphen after the first three digits
			case 'JP':
				$postcode = substr_replace( $postcode, '-', 3, 0 );
				break;
			// Hyphen after the first four digits
			case 'PT':
				$postcode = substr_replace( $postcode, '-', 4, 0 );
				break;
			// ZIP+4 hyphen, dropped when the value has no extra digits
			case 'PR':
			case 'US':
			case 'MN':
				$postcode = rtrim( substr_replace( $postcode, '-', 5, 0 ), '-' );
				break;
			// Space after the first four characters
			case 'NL':
				$postcode = substr_replace( $postcode, ' ', 4, 0 );
				break;
			// Latvia prefix
			case 'LV':
				$postcode = preg_replace( '/^(LV)?-?(\d+)$/', 'LV-${2}', $postcode );
				break;
			// Optional country prefix, then a space before the last two digits
			case 'CZ':
			case 'SK':
				$postcode = preg_replace( "/^({$country})-?(\d+)$/", '${1}-${2}', $postcode );
				$postcode = substr_replace( $postcode, ' ', -2, 0 );
				break;
			// Keep a DK prefix attached with a hyphen
			case 'DK':
				$postcode = preg_replace( '/^(DK)(.+)$/', '${1}-${2}', $postcode );
				break;
		}

		return trim( $postcode );
	}

	/**
	 * Check whether a postcode matches WooCommerce's format for a country.
	 *
	 * The value is formatted with format_postcode() first, same as checkout. WooCommerce 11.2 and newer stores the patterns in PostcodeValidation. Those rules are used when present. Older versions use the fallback rules, which follow WC_Validation::is_postcode() from that era, including case-insensitive NL and CA patterns.
	 *
	 * @param   string  $postcode  Postcode to check.
	 * @param   string  $country   Country code.
	 *
	 * @return  bool
	 */
	public function is_postcode( $postcode, $country ) {
		$country  = (string) $country;
		$postcode = $this->format_postcode( (string) $postcode, $country );

		// Bail if the postcode contains characters WooCommerce rejects
		if ( strlen( trim( preg_replace( '/[\s\-A-Za-z0-9]/', '', $postcode ) ) ) > 0 ) { return false; }

		$country_rules = $this->get_postcode_country_rules();

		// Countries without a format rule are accepted
		if ( ! isset( $country_rules[ $country ] ) ) { return true; }

		return $this->postcode_matches_country_rule( $postcode, $country_rules[ $country ] );
	}

	/**
	 * Country postcode rules passed to the checkout script.
	 *
	 * @return  array
	 */
	public function get_postcode_country_rules() {
		$shared_rules = $this->get_woocommerce_shared_postcode_country_rules();

		// Use WooCommerce's own rules when this version publishes them
		if ( ! empty( $shared_rules ) ) { return $shared_rules; }

		return $this->get_fallback_postcode_country_rules();
	}

	/**
	 * Build postcode validation rules for the front-end script.
	 *
	 * @return  array
	 */
	public function get_postcode_validation_rules_for_script() {
		return array(
			'countryRules'          => $this->get_postcode_country_rules(),
			'numericInputCountries' => $this->get_numeric_input_postcode_countries(),
		);
	}

	/**
	 * Read postcode rules from WooCommerce when it publishes the shared list.
	 *
	 * @return  array
	 */
	public function get_woocommerce_shared_postcode_country_rules() {
		$class_name = 'Automattic\WooCommerce\Internal\Utilities\PostcodeValidation';

		// Bail if this WooCommerce version does not publish shared postcode rules
		if ( ! class_exists( $class_name ) || ! is_callable( array( $class_name, 'get_rules' ) ) ) { return array(); }

		$rules = call_user_func( array( $class_name, 'get_rules' ) );

		// Bail if WooCommerce did not return a rule list
		if ( ! is_array( $rules ) ) { return array(); }

		return $this->prepare_postcode_country_rules( $rules );
	}

	/**
	 * Keep only the pattern fields the checkout script and is_postcode() read.
	 *
	 * @param   array  $rules  Country rules from WooCommerce or the fallback list.
	 *
	 * @return  array
	 */
	public function prepare_postcode_country_rules( $rules ) {
		$prepared = array();

		// Iterate country rules
		foreach ( $rules as $country => $rule ) {
			// Skip rules that are not a pattern for a country code
			if ( ! is_string( $country ) || ! is_array( $rule ) || empty( $rule['pattern'] ) || ! is_string( $rule['pattern'] ) ) { continue; }

			$entry = array(
				'pattern' => $rule['pattern'],
			);

			// Keep the case-insensitive flag when the rule sets it
			if ( isset( $rule['flags'] ) && 'i' === $rule['flags'] ) {
				$entry['flags'] = 'i';
			}

			// Keep normalization applied before the pattern
			if ( isset( $rule['normalization'] ) && is_string( $rule['normalization'] ) && '' !== $rule['normalization'] ) {
				$entry['normalization'] = $rule['normalization'];
			}

			// Keep an explicit unanchored match for legacy fallback rules
			if ( isset( $rule['anchored'] ) && false === $rule['anchored'] ) {
				$entry['anchored'] = false;
			}

			$prepared[ $country ] = $entry;
		}

		return $prepared;
	}

	/**
	 * Postcode rules for WooCommerce versions before the shared PostcodeValidation list.
	 *
	 * Patterns are unanchored bodies. is_postcode() anchors them the same way WooCommerce 11.2+ does, except Ireland, which stayed an unanchored match until that change. Flags match WC_Validation::is_postcode(), so NL and CA stay case-insensitive and DK's country prefix stays case-sensitive.
	 *
	 * @return  array
	 */
	public function get_fallback_postcode_country_rules() {
		$gb_pattern = '(?:[abcdefghijklmnoprstuwyz][abcdefghklmnopqrstuvwxy]?[0-9]{1,2}[0-9][abdefghjlnpqrstuwxyz]{2}|[abcdefghijklmnoprstuwyz][0-9][abcdefghjkpstuw][0-9][abdefghjlnpqrstuwxyz]{2}|[abcdefghijklmnoprstuwyz][abcdefghklmnopqrstuvwxy][0-9][abehmnprvwxy][0-9][abdefghjlnpqrstuwxyz]{2}|gir0aa|bfpo[0-9]{1,4}|bfpoc\/o[0-9]{1,3})';

		return array(
			'AT' => array( 'pattern' => '[0-9]{4}' ),
			'BE' => array( 'pattern' => '[0-9]{4}' ),
			'CH' => array( 'pattern' => '[0-9]{4}' ),
			'HU' => array( 'pattern' => '[0-9]{4}' ),
			'NO' => array( 'pattern' => '[0-9]{4}' ),
			'BA' => array( 'pattern' => '[7-8][0-9]{4}' ),
			'BR' => array( 'pattern' => '[0-9]{5}-?[0-9]{3}' ),
			'DE' => array( 'pattern' => '(?:0[1-9]|[1-9][0-9])[0-9]{3}' ),
			'DK' => array( 'pattern' => '(?:DK-)?(?:[1-24-9]\d{3}|3[0-8]\d{2})' ),
			'ES' => array(
				'pattern' => '[0-9]{5}',
				'flags'   => 'i',
			),
			'FI' => array(
				'pattern' => '[0-9]{5}',
				'flags'   => 'i',
			),
			'EE' => array(
				'pattern' => '[0-9]{5}',
				'flags'   => 'i',
			),
			'FR' => array(
				'pattern' => '[0-9]{5}',
				'flags'   => 'i',
			),
			'IT' => array(
				'pattern' => '[0-9]{5}',
				'flags'   => 'i',
			),
			'IN' => array( 'pattern' => '[1-9][0-9]{2}\s?[0-9]{3}' ),
			'JP' => array( 'pattern' => '[0-9]{3}-?[0-9]{4}' ),
			'PT' => array( 'pattern' => '[0-9]{4}-[0-9]{3}' ),
			'PR' => array(
				'pattern' => '[0-9]{5}(?:-[0-9]{4})?',
				'flags'   => 'i',
			),
			'US' => array(
				'pattern' => '[0-9]{5}(?:-[0-9]{4})?',
				'flags'   => 'i',
			),
			'CA' => array(
				'pattern' => '[ABCEGHJKLMNPRSTVXY]\d[ABCEGHJKLMNPRSTVWXYZ] ?\d[ABCEGHJKLMNPRSTVWXYZ]\d',
				'flags'   => 'i',
			),
			'PL' => array( 'pattern' => '[0-9]{2}-[0-9]{3}' ),
			'CZ' => array( 'pattern' => '(?:CZ-)?[0-9]{3}\s?[0-9]{2}' ),
			'SE' => array( 'pattern' => '(?:SE-)?[0-9]{3}\s?[0-9]{2}' ),
			'SK' => array( 'pattern' => '(?:SK-)?[0-9]{3}\s?[0-9]{2}' ),
			'NL' => array(
				'pattern' => '[1-9][0-9]{3}\s?(?!SA|SD|SS)[A-Z]{2}',
				'flags'   => 'i',
			),
			'SI' => array( 'pattern' => '[1-9][0-9]{3}' ),
			'LI' => array( 'pattern' => '94[8-9][0-9]' ),
			'GB' => array(
				'pattern'       => $gb_pattern,
				'flags'         => 'i',
				'normalization' => 'removeSpaces',
			),
			'IE' => array(
				'pattern'       => '(?:[AC-FHKNPRTV-Y]\d{2}|D6W)[0-9AC-FHKNPRTV-Y]{4}',
				'normalization' => 'wcNormalize',
				'anchored'      => false,
			),
		);
	}

	/**
	 * Countries whose postcode is digits, spaces, and hyphens, for the numeric keyboard hint.
	 *
	 * @return  array
	 */
	public function get_numeric_input_postcode_countries() {
		return array(
			'AT', 'BE', 'CH', 'HU', 'NO', 'BA', 'BR', 'DE', 'ES', 'FI', 'EE', 'FR', 'IT',
			'IN', 'JP', 'PL', 'PR', 'US', 'SI', 'LI', 'CZ', 'SE', 'SK', 'KH', 'MN', 'NI',
		);
	}

	/**
	 * Whether a postcode matches one country rule.
	 *
	 * @param   string  $postcode  Postcode to check.
	 * @param   array   $rule      Country rule with pattern, and optional flags, normalization, and anchored.
	 *
	 * @return  bool
	 */
	public function postcode_matches_country_rule( $postcode, $rule ) {
		// Bail if the rule has no pattern. WooCommerce accepts the value in that case.
		if ( ! is_array( $rule ) || empty( $rule['pattern'] ) || ! is_string( $rule['pattern'] ) ) { return true; }

		$normalization = isset( $rule['normalization'] ) ? $rule['normalization'] : '';
		$subject = $this->normalize_postcode_for_rule( $postcode, $normalization );

		// Legacy Ireland patterns match a substring
		if ( isset( $rule['anchored'] ) && false === $rule['anchored'] ) {
			$expression = $rule['pattern'];
		}
		// Otherwise require the whole postcode to match
		else {
			$expression = '\A(?:' . $rule['pattern'] . ')\z';
		}

		$flags = ( isset( $rule['flags'] ) && 'i' === $rule['flags'] ) ? 'i' : '';
		$matched = preg_match( '~' . str_replace( '~', '\~', $expression ) . '~' . $flags, $subject );

		// Fail open when the pattern cannot be compiled, same as WooCommerce
		if ( false === $matched ) { return true; }

		return 1 === $matched;
	}

	/**
	 * Normalize a postcode the way the matching WooCommerce rule does.
	 *
	 * @param   string  $postcode        Postcode to normalize.
	 * @param   string  $normalization   Normalization name, or an empty string.
	 *
	 * @return  string
	 */
	public function normalize_postcode_for_rule( $postcode, $normalization ) {
		$postcode = (string) $postcode;

		// Remove spaces only, same as WooCommerce removeSpaces
		if ( 'removeSpaces' === $normalization ) {
			return str_replace( ' ', '', $postcode );
		}

		// Remove spaces and hyphens after trimming, same as WooCommerce removeSpacesAndHyphens
		if ( 'removeSpacesAndHyphens' === $normalization ) {
			return (string) preg_replace( '/[\s\-]/', '', trim( $postcode ) );
		}

		// Same result as wc_normalize_postcode(), used by older Ireland rules
		if ( 'wcNormalize' === $normalization ) {
			// Use WooCommerce's own normalizer when it is loaded
			if ( function_exists( 'wc_normalize_postcode' ) ) {
				return wc_normalize_postcode( $postcode );
			}

			return (string) preg_replace( '/[\s\-]/', '', trim( strtoupper( $postcode ) ) );
		}

		return $postcode;
	}



	/**
	 * Set inputmode on postcode fields when store / customer country uses a digits-only format (optional initial hint).
	 *
	 * @param array  $args  Field args.
	 * @param string $key   Field key.
	 * @param mixed  $value Field value.
	 *
	 * @return array
	 */
	public function maybe_add_postcode_inputmode_attribute( $args, $key, $value ) {
		// Get validation formats for the field
		$format = array_filter( isset( $args['validate'] ) ? (array) $args['validate'] : array() );

		// Bail if field does not have postcode validation
		if ( ! in_array( 'postcode', $format, true ) ) { return $args; }

		// Bail if field type is not text
		if ( ! isset( $args['type'] ) || 'text' !== $args['type'] ) { return $args; }

		// Get country
		$country = '';

		// Maybe read the country from the customer
		if ( function_exists( 'WC' ) && WC()->customer ) {
			// Shipping fields use the shipping country
			if ( 0 === strpos( (string) $key, 'shipping_' ) ) {
				$country = (string) WC()->customer->get_shipping_country();
			}
			// Otherwise use the billing country
			else {
				$country = (string) WC()->customer->get_billing_country();
			}
		}

		// Bail if country is not set
		if ( '' === $country ) { return $args; }

		// Get countries whose postcode is digits, spaces, and hyphens
		$numeric_countries = $this->get_numeric_input_postcode_countries();

		// Bail if country does not use a numeric postcode
		if ( empty( $numeric_countries ) || ! in_array( $country, $numeric_countries, true ) ) { return $args; }

		// Maybe create array of custom attributes for the field
		if ( ! isset( $args['custom_attributes'] ) || ! is_array( $args['custom_attributes'] ) ) {
			$args['custom_attributes'] = array();
		}

		// Set inputmode to numeric
		$args['custom_attributes']['inputmode'] = 'numeric';

		// Return modified field args
		return $args;
	}

}

FluidCheckout_Validation::instance();
