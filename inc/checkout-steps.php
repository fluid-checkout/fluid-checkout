<?php
defined( 'ABSPATH' ) || exit;

/**
 * Checkout layout and steps
 */
class FluidCheckout_Steps extends FluidCheckout {

	/**
	 * Holds configuration for each checkout step. Some additional attributes for steps and substeps might be added and used by add-ons and other extensions.
	 *
	 * $checkout_steps[]                     array       Defines the checkout steps to be displayed.
	 *      ['step_id']                      string      ID of the checkout step, it will be sanitized with `sanitize_title()`.
	 *      ['step_title']                   string      The checkout step title visible to the user.
	 *      ['priority']                     int         Defines the order the checkout step will be displayed.
	 *      ['substeps']                     array       Defines the list of substeps to be displayed within the checkout step.
	 *            ['substep_id']                     string      ID of the substep, it will be sanitized with `sanitize_title()`.
	 *            ['substep_title']                  string      The title of the substep visible to the user.
	 *            ['priority']                       int         Defines the order the substep will be displayed within the step.
	 *            ['render_fields_callback']         callable    Function name or callable array to display the fields of the substep step.
	 *            ['render_review_text_callback']    callable    Function name or callable array to display the substep review text of the substep step.
	 *            ['render_condition_callback']      callable    (optional) Function name or callable array to determine if the substep should be rendered. Defaults to `true`, considering that the substep should be displayed.
	 *            ['is_complete_callback']           callable    (optional) Function name or callable array to determine if all required data for the substep has been provided. Defaults to `false`, considering the substep as 'incomplete' if a callback is not provided.
	 *            ['additional_attributes']          array       (optional) Array of additional attributes to add to the substep container start tag.
	 *      ['next_step_button_classes']     array       Array of CSS classes to add to the "Next step" button.
	 *      ['render_condition_callback']    callable    (optional) Function name or callable array to determine if the step should be rendered. If a callback is not provided the checkout step will be displayed.
	 *
	 * @var array
	 **/
	private $registered_checkout_steps = array();

	/**
	 * Hold cached values for parsed `post_data`.
	 *
	 * @var array
	 */
	private $posted_data = null;
	private $set_parsed_posted_data_filter_applied = false;

	/**
	 * Hold cached values to improve performance.
	 */
	private $cached_values = array();

	/**
	 * Whether the shipping address backup was restored in the current request.
	 */
	private $is_shipping_address_backup_restored = false;



	/**
	 * __construct function.
	 */
	public function __construct() {
		$this->hooks();
	}



	/**
	 * Initialize hooks.
	 */
	public function hooks() {
		// Late hooks
		add_action( 'init', array( $this, 'late_hooks' ), 100 );

		// Very late hooks
		add_action( 'wp', array( $this, 'very_late_hooks' ), 100 );

		// Maybe set WooCommerce constants
		add_action( 'woocommerce_init', array( $this, 'maybe_set_woocommerce_constants' ), 1 );

		// General
		add_filter( 'body_class', array( $this, 'add_body_class' ), 10 );

		// Enqueue
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ), 10 );
		// After FluidCheckout_Enqueue::maybe_enqueue_checkout_scripts (105) restores the `wc-checkout` chain.
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ), 110 );

		// JS settings object
		add_filter( 'fc_js_settings', array( $this, 'add_js_settings' ), 10 );

		// Template file loader
		add_filter( 'woocommerce_locate_template', array( $this, 'locate_template' ), 100, 3 );

		// Container class
		add_filter( 'fc_content_section_class', array( $this, 'add_content_section_class' ), 10 );

		// Checkout page title
		add_filter( 'fc_display_checkout_page_title', array( $this, 'maybe_display_checkout_page_title' ), 10 );

		// Checkout progress bar
		add_action( 'woocommerce_before_checkout_form', array( $this, 'output_checkout_progress_bar' ), 4, 0 ); // 4 = Priority to display before the checkout form and notices; 0 = No arguments because the action passed in an object of unexpected type
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'maybe_remove_progress_bar_if_cart_expired' ), 10 );

		// Checkout steps
		add_action( 'wp', array( $this, 'register_default_checkout_steps' ), 10 ); // Register checkout steps for frontend requests
		add_action( 'admin_init', array( $this, 'register_default_checkout_steps' ), 5 ); // Register checkout steps for AJAX requests and admin requests, set priority to 5 to ensure it runs before other hooks that might need the steps
		add_action( 'parse_request', array( $this, 'register_default_checkout_steps' ), 5 ); // Register checkout steps for REST API requests, set priority to 5 to ensure it runs before other hooks that might need the steps
		add_action( 'fc_checkout_steps', array( $this, 'output_checkout_steps' ), 10 );

		// Checkout form hooks
		// Needs to be called in multiple places for compatibility with 3rd-party plugins
		// that move these hooks to other positions or call them early.
		$this->checkout_form_hooks();
		add_action( 'woocommerce_checkout_init', array( $this, 'checkout_form_hooks' ), 1 );

		// Notices
		add_action( 'woocommerce_before_checkout_form', array( $this, 'output_checkout_notices_wrapper_start_tag' ), 5 );
		add_action( 'woocommerce_before_checkout_form', array( $this, 'output_checkout_notices_wrapper_end_tag' ), 100 );

		// Customer details hooks
		add_action( 'fc_checkout_after_step_billing_fields', array( $this, 'run_action_woocommerce_checkout_after_customer_details' ), 90 );

		// Contact
		add_filter( 'fc_substep_contact_text_lines', array( $this, 'add_substep_text_lines_contact' ), 10 );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_contact_text_fragment' ), 10 );
		add_action( 'fc_checkout_account_after_fields', array( $this, 'output_account_creation_notice' ), 100 );
		add_action( 'fc_checkout_account_fields_empty_section', array( $this, 'output_account_creation_notice' ), 100 );

		// Log in
		add_action( 'woocommerce_checkout_before_customer_details', array( $this, 'output_substep_contact_login_link_section' ), 1 );
		add_action( 'wp_footer', array( $this, 'output_login_form_modal' ), 10 );
		add_action( 'woocommerce_login_form_end', array( $this, 'output_woocommerce_login_form_redirect_hidden_field'), 10 );
		add_filter( 'woocommerce_registration_error_email_exists', array( $this, 'change_message_registration_error_email_exists' ), 10 );

		// Account creation
		add_action( 'fc_checkout_after_contact_fields', array( $this, 'output_form_account_creation' ), 10 );

		// Shipping address
		add_filter( 'option_woocommerce_ship_to_destination', array( $this, 'change_woocommerce_ship_to_destination' ), 100, 2 );
		add_action( 'fc_before_checkout_shipping_address_wrapper', array( $this, 'output_ship_to_different_address_hidden_field' ), 10 );
		add_filter( 'fc_substep_shipping_address_text_lines', array( $this, 'add_substep_text_lines_shipping_address' ), 10 );
		add_filter( 'fc_substep_shipping_address_text_lines', array( $this, 'add_substep_text_lines_extra_fields_shipping_address' ), 20 );
		add_filter( 'woocommerce_ship_to_different_address_checked', array( $this, 'set_ship_to_different_address_true' ), 10 );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_shipping_address_fields_fragment' ), 10 );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_shipping_address_text_fragment' ), 10 );
		add_action( 'fc_checkout_after_step_shipping_fields_inside', array( $this, 'output_substep_state_hidden_fields_shipping_address' ), 10 );
		add_filter( 'fc_substep_shipping_address_attributes', array( $this, 'change_substep_attributes_shipping_address' ), 20, 2 ); // After PRO local pickup at priority 10
		add_filter( 'fc_set_parsed_posted_data', array( $this, 'maybe_update_saved_shipping_address' ), 7 ); // Set priority to 7 to ensure it runs after the phone data is set (priority 5) in the PRO plugin

		// Shipping method
		add_filter( 'fc_substep_shipping_method_text_lines', array( $this, 'add_substep_text_lines_shipping_method' ), 10 );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_shipping_methods_fields_fragment' ), 10 );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_shipping_methods_text_fragment' ), 10 );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_shipping_method_title_fragment' ), 10 );
		add_filter( 'woocommerce_shipping_chosen_method', array( $this, 'maybe_prevent_autoselect_shipping_method' ), 10, 3 );
		add_filter( 'fc_shipping_method_option_description' , array( $this, 'maybe_add_shipping_method_option_description' ), 10, 2 );
		add_filter( 'woocommerce_get_order_item_totals', array( $this, 'maybe_change_order_item_totals_shipping_row' ), 20, 3 );
		add_action( 'fc_shipping_methods_after_packages_inside', array( $this, 'output_substep_state_hidden_fields_shipping_methods' ), 10 );
		add_filter( 'fc_substep_shipping_method_attributes', array( $this, 'change_substep_attributes_shipping_method' ), 20, 2 ); // Match shipping address visibility filter priority

		// Billing address
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_checkout_billing_address_fields_fragment' ), 10 );
		add_filter( 'fc_substep_billing_address_text_lines', array( $this, 'add_substep_text_lines_billing_address' ), 10 );
		add_filter( 'fc_substep_billing_address_text_lines', array( $this, 'add_substep_text_lines_extra_fields_billing_address' ), 20 );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_billing_address_text_fragment' ), 10 );
		add_filter( 'fc_set_parsed_posted_data', array( $this, 'maybe_update_saved_billing_address' ), 7 ); // Set priority to 7 to ensure it runs after the phone data is set (priority 5) in the PRO plugin

		// Billing same as shipping
		add_action( 'woocommerce_before_checkout_billing_form', array( $this, 'output_billing_same_as_shipping_field' ), 100 );
		add_filter( 'fc_set_parsed_posted_data', array( $this, 'maybe_set_billing_address_same_as_shipping' ), 10 );
		add_filter( 'woocommerce_checkout_posted_data', array( $this, 'maybe_set_billing_address_same_as_shipping_on_process_checkout' ), 10 );

		// Shipping same as billing
		add_action( 'woocommerce_before_checkout_shipping_form', array( $this, 'output_shipping_same_as_billing_field' ), 100 );
		add_filter( 'fc_set_parsed_posted_data', array( $this, 'maybe_set_shipping_address_same_as_billing' ), 10 );
		add_filter( 'woocommerce_checkout_posted_data', array( $this, 'maybe_set_shipping_address_same_as_billing_on_process_checkout' ), 10 );

		// Shipping same as billing
		// Fix for when shipping is not needed while
		// billing address is displayed after shipping address.
		add_filter( 'fc_set_parsed_posted_data', array( $this, 'maybe_fix_shipping_address_when_shipping_not_needed' ), 10 );
		add_filter( 'woocommerce_checkout_posted_data', array( $this, 'maybe_fix_shipping_address_when_shipping_not_needed_on_process_checkout' ), 10 );

		// Shipping address backup while shipping is not needed
		add_filter( 'fc_set_parsed_posted_data', array( $this, 'maybe_restore_shipping_address_backup' ), 4 ); // Before the PRO address book sets the selected address entry data at priority 5
		add_filter( 'fc_set_parsed_posted_data', array( $this, 'maybe_save_shipping_address_backup' ), 9 ); // Before the billing address is copied to the shipping address at priority 10

		// Billing phone
		add_filter( 'fc_checkout_contact_step_field_ids', array( $this, 'add_billing_phone_field_to_contact_fields' ), 10 );
		add_filter( 'woocommerce_billing_fields', array( $this, 'maybe_change_billing_phone_field_args_for_contact' ), 10 );
		add_filter( 'fc_billing_substep_text_address_data', array( $this, 'maybe_remove_phone_address_data' ), 10 );

		// Payment
		add_action( 'fc_checkout_payment', 'woocommerce_checkout_payment', 20 );
		add_filter( 'woocommerce_gateway_icon', array( $this, 'change_payment_gateway_icon_html_remove_links' ), 10, 2 );
		add_filter( 'woocommerce_gateway_icon', array( $this, 'change_payment_gateway_icon_html_fix_accessibility_attributes' ), 10, 2 );
		add_filter( 'fc_substep_payment_method_text_lines', array( $this, 'add_substep_text_lines_payment_method' ), 10 );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_payment_method_text_fragment' ), 10 );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'maybe_suppress_payment_methods_fragment' ), 1000 );

		// Formatted address
		add_filter( 'woocommerce_localisation_address_formats', array( $this, 'maybe_add_phone_localisation_address_formats' ), 10 );
		add_filter( 'woocommerce_formatted_address_replacements', array( $this, 'add_phone_formatted_address_replacements' ), 10, 2 );
		add_filter( 'woocommerce_formatted_address_replacements', array( $this, 'add_custom_fields_formatted_address_replacements' ), 10, 2 );
		add_filter( 'fc_add_phone_localisation_formats', array( $this, 'maybe_skip_adding_phone_to_formatted' ), 100, 1 );

		// Place order
		add_action( 'fc_place_order', array( $this, 'output_checkout_place_order' ), 10, 2 );
		add_action( 'fc_place_order', array( $this, 'output_checkout_place_order_custom_buttons' ), 20, 2 );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_place_order_fragment' ), 10 );
		add_action( 'fc_checkout_place_order_terms', array( $this, 'output_checkout_place_order_terms' ), 10 );
		add_action( 'woocommerce_order_button_html', array( $this, 'add_place_order_button_wrapper_and_attributes' ), 10 );

		// Place order placeholder
		add_action( 'fc_checkout_end_step', array( $this, 'maybe_output_checkout_place_order_placeholder_for_substep' ), 100, 4 );
		add_action( 'fc_checkout_after_order_review_inside', array( $this, 'output_checkout_place_order_placeholder' ), 1 );

		// Order summary
		add_action( 'fc_checkout_after', array( $this, 'output_checkout_sidebar_wrapper' ), 10 );
		add_action( 'fc_checkout_order_review_section', array( $this, 'output_order_review' ), 10 );
		add_action( 'fc_checkout_order_review_content', array( $this, 'output_order_review_content' ), 10 );
		add_action( 'fc_checkout_after_order_review_title_after', array( $this, 'output_order_review_header_edit_cart_link' ), 10 );
		add_action( 'fc_review_order_shipping', array( $this, 'maybe_output_order_review_shipping_method_chosen' ), 30 );
		add_action( 'fc_checkout_order_review_actions', array( $this, 'run_action_sidebar_before_actions_for_backwards_compatibility' ), 1 );
		add_action( 'fc_checkout_order_review_actions', array( $this, 'output_order_review_actions_mobile' ), 10 );

		// Order summary cart items details
		add_action( 'fc_order_summary_cart_item_details', array( $this, 'output_order_summary_cart_item_product_name' ), 10, 3 );
		add_action( 'fc_order_summary_cart_item_details', array( $this, 'output_order_summary_cart_item_unit_price' ), 30, 3 );
		add_action( 'fc_order_summary_cart_item_details', array( $this, 'output_order_summary_cart_item_meta_data' ), 40, 3 );
		add_action( 'fc_order_summary_cart_item_details', array( $this, 'output_order_summary_cart_item_quantity' ), 90, 3 );

		// Persisted data
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'maybe_preserve_checkout_update_address_data' ), 1 );
		add_filter( 'fc_set_parsed_posted_data', array( $this, 'update_customer_persisted_data' ), 100 );
		add_filter( 'woocommerce_checkout_get_value', array( $this, 'change_default_checkout_field_value_from_session_or_posted_data' ), 100, 2 );
		add_filter( 'default_checkout_billing_email', array( $this, 'maybe_use_account_email_for_checkout_billing_email' ), 10, 2 );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'unset_session_customer_persisted_data_order_processed' ), 100 );
		add_filter( 'woocommerce_checkout_update_customer', array( $this, 'clear_customer_meta_order_processed' ), 10, 2 );
		add_action( 'wp_login', array( $this, 'unset_all_session_customer_persisted_data' ), 100 );
		add_action( 'woocommerce_customer_reset_password', array( $this, 'unset_all_session_customer_persisted_data' ), 100 );
		add_action( 'template_redirect', array( $this, 'maybe_update_checkout_address_from_account' ), 5 );

		// Order attribution
		// Run immediatelly for compatibility with WooCommerce versions prior to 9.2.0
		$this->order_attribution_hooks();
	}

	/**
	 * Add or remove late hooks.
	 */
	public function late_hooks() {
		// Checkout header and footer
		$this->checkout_header_cart_link_hooks();

		// Checkout form hooks
		// Needs to be called in multiple places for compatibility with 3rd-party plugins
		// that move these hooks to other positions or call them early.
		$this->checkout_form_hooks();

		// Place order position
		$this->place_order_position_hooks();

		// Order attribution
		// Needs to run at `init` hook for compatibility with WooCommerce versions 9.2.0+
		$this->order_attribution_hooks();
	}

	/**
	 * Add or remove very late hooks.
	 */
	public function very_late_hooks() {
		// Checkout form hooks
		// Needs to be called in multiple places for compatibility with 3rd-party plugins
		// that move these hooks to other positions or call them early.
		$this->checkout_form_hooks();

		// Order notes
		$this->order_notes_hooks();

		// Persisted data
		$this->customer_address_data_hooks();
	}

	/**
	 * Add or remove hooks for the checkout header cart link.
	 */
	public function checkout_header_cart_link_hooks() {
		// Bail if not using distraction free header and footer
		if ( ! FluidCheckout_CheckoutPageTemplate::instance()->is_distraction_free_header_footer_checkout() ) { return; }

		// Bail if order summary not set to display on site header
		if ( 'site_header' !== $this->get_extra_order_summary_position() ) { return; }

		// Cart link on header
		add_action( 'fc_checkout_header_cart_link', array( $this, 'output_checkout_header_cart_link' ), 10 );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_checkout_header_cart_link_fragment' ), 10 );
	}

	/**
	 * Add or remove hooks for the checkout form.
	 */
	public function checkout_form_hooks() {
		// Unhook checkout form sections
		remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 10 );
		remove_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', 20 );
		remove_action( 'woocommerce_checkout_after_order_review', 'woocommerce_checkout_payment', 20 );
		remove_action( 'woocommerce_checkout_shipping', 'woocommerce_checkout_payment', 20 );

		// Add hook to remove checkout form sections right before it would be output
		add_action( 'woocommerce_checkout_billing', array( $this, 'checkout_form_sections_hooks' ), 9 );
		add_action( 'woocommerce_checkout_shipping', array( $this, 'checkout_form_sections_hooks' ), 9 );
		add_action( 'woocommerce_checkout_billing', array( $this, 'checkout_form_sections_hooks' ), 11 );
		add_action( 'woocommerce_checkout_shipping', array( $this, 'checkout_form_sections_hooks' ), 11 );
	}

	/**
	 * Add or remove hooks for the checkout form sections.
	 */
	public function checkout_form_sections_hooks() {
		// Bail if checkout initialization has not been performed yet
		if ( ! did_action( 'woocommerce_checkout_init' ) ) { return; }

		// Unhook checkout form sections
		remove_action( 'woocommerce_checkout_billing', array( WC()->checkout(), 'checkout_form_billing' ), 10 );
		remove_action( 'woocommerce_checkout_shipping', array( WC()->checkout(), 'checkout_form_shipping' ), 10 );
	}

	/**
	 * Add or remove hooks for the place order position.
	 */
	public function place_order_position_hooks() {
		// Place order position
		$place_order_position = $this->get_place_order_position();

		// Below order summary
		if ( 'below_order_summary' === $place_order_position ) {
			add_action( 'fc_checkout_after_order_review_inside', array( $this, 'output_checkout_place_order_section' ), 1 );
		}
		// Both below payment section and order summary
		else if ( 'both_payment_and_order_summary' === $place_order_position ) {
			add_action( 'fc_checkout_end_step', array( $this, 'maybe_output_checkout_place_order_section_for_substep' ), 100, 4 );
			add_action( 'fc_checkout_after_order_review_inside', array( $this, 'output_checkout_place_order_section_for_sidebar' ), 1 );
			add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_place_order_fragment_for_order_summary' ), 10 );
		}
		// Defaults to below the payment section `below_payment_section`
		else {
			add_action( 'fc_checkout_end_step', array( $this, 'maybe_output_checkout_place_order_section_for_substep' ), 100, 4 );
		}
	}

	/**
	 * Add or remove hooks for order notes.
	 */
	public function order_notes_hooks() {
		// Bail if not on checkout or cart page or doing AJAX call
		if ( ! $this->is_checkout_page_or_fragment() && ! $this->is_cart_page_or_fragment() ) { return; }

		// Get checkout fields
		$all_fields = WC()->checkout()->get_checkout_fields();

		// Prepare the hooks related to the additional order notes substep.
		if ( $this->should_render_substep_order_notes() ) {
			// Add hooks
			add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_order_notes_text_fragment' ), 10 );
			add_filter( 'fc_substep_order_notes_text_lines', array( $this, 'add_substep_text_lines_order_notes' ), 10 );

			// Maybe move order notes to billing step
			if ( ! WC()->cart->needs_shipping() ) {
				$this->update_checkout_substep( 'order_notes', null, 'billing' );
			}
		}
		// Run order notes hooks for better compatibility with plugins that rely on them,
		// because they originally run regardless of the order notes fields existence.
		else {
			/**
			 * Filters the hook used to render the order notes section.
			 *
			 * @since 1.4.2
			 *
			 * @param string $value Value to filter.
			 */
			$order_notes_substep_position = apply_filters( 'fc_do_order_notes_hooks_position', 'fc_checkout_after_step_shipping_fields_inside' );
			/**
			 * Filters the priority used to render the order notes section.
			 *
			 * @since 1.4.2
			 *
			 * @param int $priority Hook or step priority. Default 100.
			 */
			$order_notes_substep_priority = apply_filters( 'fc_do_order_notes_hooks_priority', 100 );
			add_action( $order_notes_substep_position, array( $this, 'do_order_notes_hooks' ), $order_notes_substep_priority );
		}
	}

	/**
	 * Add or remove hooks for the customer address data.
	 */
	public function customer_address_data_hooks() {
		// Define fields to add hooks to, even if the fields are not available at checkout.
		//
		// IMPORTANT: Shoud not try to get fields from `WC()->checkout()->get_checkout_fields()` or similar functions
		// because other plugins do not expect these functions to be called early and may cause fatal errors.
		$field_keys = array(
			'billing_first_name',
			'billing_last_name',
			'billing_company',
			'billing_address_1',
			'billing_address_2',
			'billing_city',
			'billing_state',
			'billing_postcode',
			'billing_country',
			'billing_email',
			'billing_phone',

			'shipping_first_name',
			'shipping_last_name',
			'shipping_company',
			'shipping_address_1',
			'shipping_address_2',
			'shipping_city',
			'shipping_state',
			'shipping_postcode',
			'shipping_country',
			'shipping_phone',
		);

		// Iterate fields and add hook
		foreach ( $field_keys as $field_key ) {
			add_filter( 'woocommerce_customer_get_' . $field_key, array( $this, 'maybe_change_customer_address_field_value_from_checkout_data' ), 10, 2 );
		}
	}

	/**
	 * Add or remove order attribution hooks.
	 */
	public function order_attribution_hooks() {
		// Define class name
		$class_name = 'Automattic\WooCommerce\Internal\Orders\OrderAttributionController';

		// Bail if class is not available
		if ( ! class_exists( $class_name ) ) { return; }

		// Get class object
		$class_object = FluidCheckout::instance()->get_object_by_class_name_from_hooks( $class_name );

		// Bail if class object is not available
		if ( ! $class_object ) { return; }

		// Use `stamp_html_element` method for WooCommerce versions 10.5.0+
		if ( method_exists( $class_object, 'stamp_html_element' ) ) {
			$class_method = 'stamp_html_element';
		}
		// Otherwise, use deprecated `stamp_checkout_html_element_once` method
		elseif ( method_exists( $class_object, 'stamp_checkout_html_element_once' ) ) {
			$class_method = 'stamp_checkout_html_element_once';
		}
		// Bail if neither method is available
		else { return; }

		// Get list of hooks to which the order attribution stamp should be added
		$stamp_checkout_html_actions = apply_filters(
			'wc_order_attribution_stamp_checkout_html_actions',
			array(
				'woocommerce_checkout_billing',
				'woocommerce_after_checkout_billing_form',
				'woocommerce_checkout_shipping',
				'woocommerce_after_order_notes',
				'woocommerce_checkout_after_customer_details',
			)
		);

		// Remove the order attribution stamp hooks
		foreach ( $stamp_checkout_html_actions as $hook_name ) {
			remove_action( $hook_name, array( $class_object, $class_method ), 10 );
		}

		// Add the order attribution stamp hooks
		remove_action( 'fc_checkout_after', array( $class_object, $class_method ), 10 );
		add_action( 'fc_checkout_after', array( $class_object, $class_method ), 10 );
	}



	/**
	 * Undo hooks.
	 */
	public function undo_hooks() {
		// Maybe set WooCommerce constants
		remove_action( 'woocommerce_init', array( $this, 'maybe_set_woocommerce_constants' ), 1 );

		// General
		remove_filter( 'body_class', array( $this, 'add_body_class' ), 10 );

		// Enqueue
		remove_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );
		remove_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ), 10 );
		remove_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ), 110 );

		// JS settings object
		remove_filter( 'fc_js_settings', array( $this, 'add_js_settings' ), 10 );

		// Template file loader
		remove_filter( 'woocommerce_locate_template', array( $this, 'locate_template' ), 100 );

		// Checkout header and footer
		if ( FluidCheckout_CheckoutPageTemplate::instance()->is_distraction_free_header_footer_checkout() ) {
			// Cart link on header
			remove_action( 'fc_checkout_header_cart_link', array( $this, 'output_checkout_header_cart_link' ), 10 );
			remove_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_checkout_header_cart_link_fragment' ), 10 );
		}

		// Container class
		remove_filter( 'fc_content_section_class', array( $this, 'add_content_section_class' ), 10 );

		// Checkout page title
		remove_filter( 'fc_display_checkout_page_title', array( $this, 'maybe_display_checkout_page_title' ), 10 );

		// Checkout progress bar
		remove_action( 'woocommerce_before_checkout_form', array( $this, 'output_checkout_progress_bar' ), 4 ); // Display before the checkout form and notices
		remove_filter( 'woocommerce_update_order_review_fragments', array( $this, 'maybe_remove_progress_bar_if_cart_expired' ), 10 );

		// Checkout steps
		// Do not undo checkout step registration hooks, because steps meta data might be needed by other plugins
		remove_action( 'fc_checkout_steps', array( $this, 'output_checkout_steps' ), 10 );

		// Checkout form hooks
		remove_action( 'woocommerce_checkout_init', array( $this, 'checkout_form_hooks' ), 1 );

		// Notices
		remove_action( 'woocommerce_before_checkout_form', array( $this, 'output_checkout_notices_wrapper_start_tag' ), 5 );
		remove_action( 'woocommerce_before_checkout_form', array( $this, 'output_checkout_notices_wrapper_end_tag' ), 100 );

		// Customer details hooks
		remove_action( 'fc_checkout_after_step_billing_fields', array( $this, 'run_action_woocommerce_checkout_after_customer_details' ), 90 );

		// Contact
		remove_filter( 'fc_substep_contact_text_lines', array( $this, 'add_substep_text_lines_contact' ), 10 );
		remove_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_contact_text_fragment' ), 10 );
		remove_action( 'fc_checkout_account_after_fields', array( $this, 'output_account_creation_notice' ), 100 );
		remove_action( 'fc_checkout_account_fields_empty_section', array( $this, 'output_account_creation_notice' ), 100 );

		// Log in
		remove_action( 'woocommerce_checkout_before_customer_details', array( $this, 'output_substep_contact_login_link_section' ), 1 );
		remove_action( 'wp_footer', array( $this, 'output_login_form_modal' ), 10 );
		remove_action( 'woocommerce_login_form_end', array( $this, 'output_woocommerce_login_form_redirect_hidden_field'), 10 );
		remove_filter( 'woocommerce_registration_error_email_exists', array( $this, 'change_message_registration_error_email_exists' ), 10 );

		// Account creation
		remove_action( 'fc_checkout_after_contact_fields', array( $this, 'output_form_account_creation' ), 10 );

		// Shipping address
		remove_filter( 'option_woocommerce_ship_to_destination', array( $this, 'change_woocommerce_ship_to_destination' ), 100 );
		remove_action( 'fc_before_checkout_shipping_address_wrapper', array( $this, 'output_ship_to_different_address_hidden_field' ), 10 );
		remove_filter( 'fc_substep_shipping_address_text_lines', array( $this, 'add_substep_text_lines_shipping_address' ), 10 );
		remove_filter( 'fc_substep_shipping_address_text_lines', array( $this, 'add_substep_text_lines_extra_fields_shipping_address' ), 20 );
		remove_filter( 'woocommerce_ship_to_different_address_checked', array( $this, 'set_ship_to_different_address_true' ), 10 );
		remove_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_shipping_address_fields_fragment' ), 10 );
		remove_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_shipping_address_text_fragment' ), 10 );
		remove_action( 'fc_checkout_after_step_shipping_fields_inside', array( $this, 'output_substep_state_hidden_fields_shipping_address' ), 10 );
		remove_filter( 'fc_substep_shipping_address_attributes', array( $this, 'change_substep_attributes_shipping_address' ), 20 );
		remove_filter( 'fc_set_parsed_posted_data', array( $this, 'maybe_update_saved_shipping_address' ), 7 );

		// Shipping method
		remove_filter( 'fc_substep_shipping_method_text_lines', array( $this, 'add_substep_text_lines_shipping_method' ), 10 );
		remove_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_shipping_methods_fields_fragment' ), 10 );
		remove_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_shipping_methods_text_fragment' ), 10 );
		remove_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_shipping_method_title_fragment' ), 10 );
		remove_filter( 'woocommerce_shipping_chosen_method', array( $this, 'maybe_prevent_autoselect_shipping_method' ), 10 );
		remove_filter( 'fc_shipping_method_option_description' , array( $this, 'maybe_add_shipping_method_option_description' ), 10 );
		remove_filter( 'woocommerce_get_order_item_totals', array( $this, 'maybe_change_order_item_totals_shipping_row' ), 20 );
		remove_action( 'fc_shipping_methods_after_packages_inside', array( $this, 'output_substep_state_hidden_fields_shipping_methods' ), 10 );
		remove_filter( 'fc_substep_shipping_method_attributes', array( $this, 'change_substep_attributes_shipping_method' ), 20 );

		// Order notes
		remove_filter( 'fc_substep_order_notes_text_lines', array( $this, 'add_substep_text_lines_order_notes' ), 10 );

		// Billing address
		remove_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_checkout_billing_address_fields_fragment' ), 10 );
		remove_filter( 'fc_substep_billing_address_text_lines', array( $this, 'add_substep_text_lines_billing_address' ), 10 );
		remove_filter( 'fc_substep_billing_address_text_lines', array( $this, 'add_substep_text_lines_extra_fields_billing_address' ), 20 );
		remove_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_billing_address_text_fragment' ), 10 );
		remove_filter( 'fc_set_parsed_posted_data', array( $this, 'maybe_update_saved_billing_address' ), 7 );

		// Billing same as shipping
		remove_action( 'woocommerce_before_checkout_billing_form', array( $this, 'output_billing_same_as_shipping_field' ), 100 );
		remove_filter( 'fc_set_parsed_posted_data', array( $this, 'maybe_set_billing_address_same_as_shipping' ), 10 );
		remove_filter( 'woocommerce_checkout_posted_data', array( $this, 'maybe_set_billing_address_same_as_shipping_on_process_checkout' ), 10 );

		// Shipping same as billing
		remove_action( 'woocommerce_before_checkout_shipping_form', array( $this, 'output_shipping_same_as_billing_field' ), 100 );
		remove_filter( 'fc_set_parsed_posted_data', array( $this, 'maybe_set_shipping_address_same_as_billing' ), 10 );
		remove_filter( 'woocommerce_checkout_posted_data', array( $this, 'maybe_set_shipping_address_same_as_billing_on_process_checkout' ), 10 );

		// Shipping same as billing
		// Fix for when shipping is not needed while
		// billing address is displayed after shipping address.
		remove_filter( 'fc_set_parsed_posted_data', array( $this, 'maybe_fix_shipping_address_when_shipping_not_needed' ), 10 );
		remove_filter( 'woocommerce_checkout_posted_data', array( $this, 'maybe_fix_shipping_address_when_shipping_not_needed_on_process_checkout' ), 10 );

		// Shipping address backup while shipping is not needed
		remove_filter( 'fc_set_parsed_posted_data', array( $this, 'maybe_restore_shipping_address_backup' ), 4 );
		remove_filter( 'fc_set_parsed_posted_data', array( $this, 'maybe_save_shipping_address_backup' ), 9 );

		// Billing phone
		remove_filter( 'fc_checkout_contact_step_field_ids', array( $this, 'add_billing_phone_field_to_contact_fields' ), 10 );
		remove_filter( 'woocommerce_billing_fields', array( $this, 'maybe_change_billing_phone_field_args_for_contact' ), 10 );
		remove_filter( 'fc_billing_substep_text_address_data', array( $this, 'maybe_remove_phone_address_data' ), 10 );

		// Payment
		remove_action( 'fc_checkout_payment', 'woocommerce_checkout_payment', 20 );
		remove_filter( 'woocommerce_gateway_icon', array( $this, 'change_payment_gateway_icon_html_remove_links' ), 10 );
		remove_filter( 'woocommerce_gateway_icon', array( $this, 'change_payment_gateway_icon_html_fix_accessibility_attributes' ), 10 );
		remove_filter( 'fc_substep_payment_method_text_lines', array( $this, 'add_substep_text_lines_payment_method' ), 10 );
		remove_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_payment_method_text_fragment' ), 10 );
		remove_filter( 'woocommerce_update_order_review_fragments', array( $this, 'maybe_suppress_payment_methods_fragment' ), 1000 );

		// Formatted Address
		remove_filter( 'woocommerce_localisation_address_formats', array( $this, 'maybe_add_phone_localisation_address_formats' ), 10 );
		remove_filter( 'woocommerce_formatted_address_replacements', array( $this, 'add_phone_formatted_address_replacements' ), 10 );
		remove_filter( 'woocommerce_formatted_address_replacements', array( $this, 'add_custom_fields_formatted_address_replacements' ), 10);
		remove_filter( 'fc_add_phone_localisation_formats', array( $this, 'maybe_skip_adding_phone_to_formatted' ), 100);

		// Place order
		remove_action( 'fc_place_order', array( $this, 'output_checkout_place_order' ), 10 );
		remove_action( 'fc_place_order', array( $this, 'output_checkout_place_order_custom_buttons' ), 20 );
		remove_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_place_order_fragment' ), 10 );
		remove_action( 'fc_checkout_place_order_terms', array( $this, 'output_checkout_place_order_terms' ), 10 );
		remove_action( 'woocommerce_order_button_html', array( $this, 'add_place_order_button_wrapper_and_attributes' ), 10 );

		// Place order placeholder
		remove_action( 'fc_checkout_end_step', array( $this, 'maybe_output_checkout_place_order_placeholder_for_substep' ), 100 );
		remove_action( 'fc_checkout_after_order_review_inside', array( $this, 'output_checkout_place_order_placeholder' ), 1 );

		// Order summary
		remove_action( 'fc_checkout_after', array( $this, 'output_checkout_sidebar_wrapper' ), 10 );
		remove_action( 'fc_checkout_order_review_section', array( $this, 'output_order_review' ), 10 );
		remove_action( 'fc_checkout_order_review_content', array( $this, 'output_order_review_content' ), 10 );
		remove_action( 'fc_checkout_after_order_review_title_after', array( $this, 'output_order_review_header_edit_cart_link' ), 10 );
		remove_action( 'fc_review_order_shipping', array( $this, 'maybe_output_order_review_shipping_method_chosen' ), 30 );

		// Order summary cart items details
		remove_action( 'fc_order_summary_cart_item_details', array( $this, 'output_order_summary_cart_item_product_name' ), 10 );
		remove_action( 'fc_order_summary_cart_item_details', array( $this, 'output_order_summary_cart_item_unit_price' ), 30 );
		remove_action( 'fc_order_summary_cart_item_details', array( $this, 'output_order_summary_cart_item_meta_data' ), 40 );
		remove_action( 'fc_order_summary_cart_item_details', array( $this, 'output_order_summary_cart_item_quantity' ), 90 );

		// Persisted data
		remove_action( 'woocommerce_checkout_update_order_review', array( $this, 'maybe_preserve_checkout_update_address_data' ), 1 );
		remove_filter( 'fc_set_parsed_posted_data', array( $this, 'update_customer_persisted_data' ), 100 );
		remove_filter( 'woocommerce_checkout_get_value', array( $this, 'change_default_checkout_field_value_from_session_or_posted_data' ), 100 );
		remove_filter( 'default_checkout_billing_email', array( $this, 'maybe_use_account_email_for_checkout_billing_email' ), 10 );
		remove_action( 'woocommerce_checkout_order_processed', array( $this, 'unset_session_customer_persisted_data_order_processed' ), 100 );
		remove_filter( 'woocommerce_checkout_update_customer', array( $this, 'clear_customer_meta_order_processed' ), 10 );
		remove_action( 'wp_login', array( $this, 'unset_all_session_customer_persisted_data' ), 100 );
		remove_action( 'woocommerce_customer_reset_password', array( $this, 'unset_all_session_customer_persisted_data' ), 100 );
		remove_action( 'template_redirect', array( $this, 'maybe_update_checkout_address_from_account' ), 5 );

		// Re-hook removed WooCommerce functions
		add_action( 'woocommerce_checkout_billing', array( WC()->checkout(), 'checkout_form_billing' ), 10 );
		add_action( 'woocommerce_checkout_shipping', array( WC()->checkout(), 'checkout_form_shipping' ), 10 );
		add_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 10 );
		add_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', 20 );
		add_action( 'woocommerce_checkout_after_order_review', 'woocommerce_checkout_payment', 20 );

		// Place order position
		remove_action( 'fc_checkout_after_order_review_inside', array( $this, 'output_checkout_place_order_section' ), 1 );
		remove_action( 'fc_checkout_end_step', array( $this, 'maybe_output_checkout_place_order_section_for_substep' ), 100 );
		remove_action( 'fc_checkout_after_order_review_inside', array( $this, 'output_checkout_place_order_section_for_sidebar' ), 1 );
		remove_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_place_order_fragment_for_order_summary' ), 10 );

		// Order notes
		remove_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_order_notes_text_fragment' ), 10 );
		/**
		 * Filters the hook used to render the order notes section.
		 *
		 * @since 1.4.2
		 *
		 * @param string $value Value to filter.
		 */
		$order_notes_substep_position = apply_filters( 'fc_do_order_notes_hooks_position', 'fc_checkout_after_step_shipping_fields_inside' );
		/**
		 * Filters the priority used to render the order notes section.
		 *
		 * @since 1.4.2
		 *
		 * @param int $priority Hook or step priority. Default 100.
		 */
		$order_notes_substep_priority = apply_filters( 'fc_do_order_notes_hooks_priority', 100 );
		remove_action( $order_notes_substep_position, array( $this, 'do_order_notes_hooks' ), $order_notes_substep_priority );

		// Persisted data
		$this->undo_customer_address_data_hooks();

		// Order attribution
		$this->undo_order_attribution_hooks();

		// Checkout form
		$this->undo_checkout_form_hooks();
	}

	/**
	 * Undo customer address data hooks.
	 */
	public function undo_customer_address_data_hooks() {
		// Get checkout fields
		$checkout_fields = WC()->checkout()->get_checkout_fields();

		// Iterate checkout field groups
		foreach ( $checkout_fields as $field_group => $group_fields ) {
			// Skip if not shipping or billing groups
			if ( ! in_array( $field_group, array( 'shipping', 'billing' ) ) ) { continue; }

			// Iterate fields
			foreach ( $group_fields as $field_key => $field ) {
				remove_filter( 'woocommerce_customer_get_' . $field_key, array( $this, 'maybe_change_customer_address_field_value_from_checkout_data' ), 10 );
			}
		}
	}

	/**
	 * Undo order attribution hooks.
	 */
	public function undo_order_attribution_hooks() {
		// Define class name
		$class_name = 'Automattic\WooCommerce\Internal\Orders\OrderAttributionController';

		// Bail if class is not available
		if ( ! class_exists( $class_name ) ) { return; }

		// Get class object
		$class_object = FluidCheckout::instance()->get_object_by_class_name_from_hooks( $class_name );

		// Bail if class object is not available
		if ( ! $class_object ) { return; }

		// Use `stamp_html_element` method for WooCommerce versions 10.5.0+
		if ( method_exists( $class_object, 'stamp_html_element' ) ) {
			$class_method = 'stamp_html_element';
		}
		// Otherwise, use deprecated `stamp_checkout_html_element_once` method
		elseif ( method_exists( $class_object, 'stamp_checkout_html_element_once' ) ) {
			$class_method = 'stamp_checkout_html_element_once';
		}
		// Bail if neither method is available
		else { return; }

		// Get list of hooks to which the order attribution stamp should be added
		$stamp_checkout_html_actions = apply_filters(
			'wc_order_attribution_stamp_checkout_html_actions',
			array(
				'woocommerce_checkout_billing',
				'woocommerce_after_checkout_billing_form',
				'woocommerce_checkout_shipping',
				'woocommerce_after_order_notes',
				'woocommerce_checkout_after_customer_details',
			)
		);

		// Remove the order attribution stamp hooks from this plugin
		remove_action( 'fc_checkout_after', array( $class_object, $class_method ), 10 );

		// Re-add the order attribution stamp hooks
		foreach ( $stamp_checkout_html_actions as $hook_name ) {
			add_action( $hook_name, array( $class_object, $class_method ), 10 );
		}
	}

	/**
	 * Undo checkout form hooks.
	 */
	public function undo_checkout_form_hooks() {
		// Re-add checkout form sections
		add_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 10 );
		add_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', 20 );
		add_action( 'woocommerce_checkout_after_order_review', 'woocommerce_checkout_payment', 20 );
		add_action( 'woocommerce_checkout_shipping', 'woocommerce_checkout_payment', 20 );

		// Remove checkout form sections hooks
		remove_action( 'woocommerce_checkout_billing', array( $this, 'checkout_form_sections_hooks' ), 9 );
		remove_action( 'woocommerce_checkout_shipping', array( $this, 'checkout_form_sections_hooks' ), 9 );
		remove_action( 'woocommerce_checkout_billing', array( $this, 'checkout_form_sections_hooks' ), 11 );
		remove_action( 'woocommerce_checkout_shipping', array( $this, 'checkout_form_sections_hooks' ), 11 );
	}



	/**
	 * Maybe set WooCommerce constants.
	 */
	public function maybe_set_woocommerce_constants() {
		// Maybe define constants
		if ( ! defined( 'WOOCOMMERCE_CHECKOUT' ) && $this->is_checkout_page_or_fragment() ) { define( 'WOOCOMMERCE_CHECKOUT', true ); }
		if ( ! defined( 'WOOCOMMERCE_CART' ) && $this->is_cart_page_or_fragment() ) { define( 'WOOCOMMERCE_CART', true ); }
	}



	/**
	 * Add page body class for feature detection.
	 *
	 * @param array $classes Classes for the body element.
	 */
	public function add_body_class( $classes ) {
		// Bail if not on checkout page.
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() || is_checkout_pay_page() ) { return $classes; }

		// Classes
		$add_classes = array(
			'has-fluid-checkout',
			'has-checkout-layout--' . esc_attr( $this->get_checkout_layout() ),
			'has-checkout-column-layout--' . esc_attr( $this->get_checkout_column_layout() ),
			'has-order-summary-position--' . esc_attr( $this->get_extra_order_summary_position() ),
			'has-place-order--' . esc_attr( $this->get_place_order_position() ),
			'has-billing-address-position--' . esc_attr( FluidCheckout_Settings::instance()->get_option( 'fc_pro_checkout_billing_address_position' ) ),
		);

		// Add extra class for current step
		$current_step = $this->get_current_step();
		$last_step = $this->get_last_step();
		if ( $this->is_checkout_layout_multistep() && false !== $current_step ) {
			$current_step_index = array_keys( $current_step )[0];
			$current_step_id = $current_step[ $current_step_index ][ 'step_id' ];
			$add_classes[] = 'fc-checkout-step-current--' . esc_attr( $current_step_id );

			// Maybe add current last step class
			$last_step_index = array_keys( $last_step )[0];
			if ( $current_step_index === $last_step_index ) {
				$add_classes[] = 'fc-checkout-step-current-last';
			}
		}

		// Add extra class when sidebar is present
		if ( has_action( 'fc_checkout_after', array( $this, 'output_checkout_sidebar_wrapper' ) ) ) {
			$add_classes[] = 'has-fc-sidebar';
		}

		// Add extra class if using the our distraction free checkout header
		if ( FluidCheckout_CheckoutPageTemplate::instance()->is_distraction_free_header_footer_checkout() ) {
			$add_classes[] = 'has-checkout-header';
		}

		// Add extra class if displaying the `must-log-in` notice
		if ( ! WC()->checkout()->is_registration_enabled() && WC()->checkout()->is_registration_required() && ! is_user_logged_in() ) {
			$add_classes[] = 'has-checkout-must-login-notice';
		}

		// Add extra class if account creation is mandatory
		if ( WC()->checkout()->is_registration_enabled() && WC()->checkout()->is_registration_required() && ! is_user_logged_in() ) {
			$add_classes[] = 'has-checkout-must-create-account';
		}

		// Add extra class to highlight the shipping section
		/**
		 * Filters the show shipping section highlighted.
		 *
		 * @since 1.5.0
		 *
		 * @param string $value Value to filter.
		 */
		if ( true === apply_filters( 'fc_show_shipping_section_highlighted', ( 'yes' === FluidCheckout_Settings::instance()->get_option( 'fc_show_shipping_section_highlighted' ) ) ) ) {
			$add_classes[] = 'has-highlighted-shipping-section';
		}

		// Add extra class to highlight the billing section
		/**
		 * Filters the show billing section highlighted.
		 *
		 * @since 1.5.0
		 *
		 * @param string $value Value to filter.
		 */
		if ( true === apply_filters( 'fc_show_billing_section_highlighted', ( 'yes' === FluidCheckout_Settings::instance()->get_option( 'fc_show_billing_section_highlighted' ) ) ) ) {
			$add_classes[] = 'has-highlighted-billing-section';
		}

		// Add extra class to highlight the order totals row in the order summary table
		/**
		 * Filters the show order totals row highlighted.
		 *
		 * @since 3.0.4
		 *
		 * @param string $value Value to filter.
		 */
		if ( true === apply_filters( 'fc_show_order_totals_row_highlighted', ( 'yes' === FluidCheckout_Settings::instance()->get_option( 'fc_show_order_totals_row_highlighted' ) ) ) ) {
			$add_classes[] = 'has-highlighted-order-totals';
		}

		// Add extra class to enable form fields font-size styles
		/**
		 * Filters whether form fields use a 16px font size to prevent mobile browsers from zooming in.
		 *
		 * @since 4.0.1
		 *
		 * @param string $value Value to filter.
		 */
		if ( true === apply_filters( 'fc_fix_zoom_in_form_fields_mobile_devices', ( 'yes' === FluidCheckout_Settings::instance()->get_option( 'fc_fix_zoom_in_form_fields_mobile_devices' ) ) ) ) {
			$add_classes[] = 'has-form-field-font-size-fix';
		}

		// Add extra class to enable form fields font-size styles
		/**
		 * Filters the use verbose loading indicator.
		 *
		 * @since 4.0.2
		 *
		 * @param bool $value Value to filter. Default false.
		 */
		if ( true === apply_filters( 'fc_use_verbose_loading_indicator', false ) ) {
			$add_classes[] = 'has-loading-indicator-verbose';
		}

		return array_merge( $classes, $add_classes );
	}

	

	/**
	 * Register assets.
	 */
	public function register_assets() {
		// Scripts
		wp_register_script( 'fc-checkout-steps', FluidCheckout_Enqueue::instance()->get_script_url( 'js/checkout-steps' ), array( 'jquery', 'wc-checkout', 'fc-utils', 'fc-collapsible-block' ), NULL, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_add_inline_script( 'fc-checkout-steps', 'window.addEventListener("load",function(){CheckoutSteps.init(fcSettings.checkoutSteps);});' );

		// Styles
		wp_register_style( 'fc-checkout-layout', FluidCheckout_Enqueue::instance()->get_style_url( 'css/checkout-layout' ), NULL, NULL );
		wp_register_style( 'fc-checkout-steps', FluidCheckout_Enqueue::instance()->get_style_url( 'css/checkout-steps' ), NULL, NULL );
	}

	/**
	 * Enqueue assets.
	 */
	public function enqueue_assets() {
		// Scripts
		wp_enqueue_script( 'fc-checkout-steps' );

		// Styles
		wp_enqueue_style( 'fc-checkout-layout' );
		wp_enqueue_style( 'fc-checkout-steps' );
	}

	/**
	 * Maybe enqueue assets.
	 */
	public function maybe_enqueue_assets() {
		// Bail if not at checkout
		if( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() || is_checkout_pay_page() ) { return; }

		$this->enqueue_assets();
	}



	/**
	 * Add settings to the plugin settings JS object.
	 *
	 * @param   array  $settings  JS settings object of the plugin.
	 */
	public function add_js_settings( $settings ) {
		// Checkout steps settings
		/**
		 * Filters the checkout step settings passed to the frontend script.
		 *
		 * @since 1.6.1
		 *
		 * @param array $settings Settings to output.
		 */
		$settings[ 'checkoutSteps' ] = apply_filters( 'fc_checkout_steps_script_settings', array(
			'isMultistepLayout'               => $this->is_checkout_layout_multistep() ? 'yes' : 'no',
			/**
			 * Filters whether the place order button is disabled until the last checkout step.
			 *
			 * @since 1.6.1
			 *
			 * @param string $value Value to filter. Default `yes`.
			 */
			'maybeDisablePlaceOrderButton'    => apply_filters( 'fc_checkout_maybe_disable_place_order_button', 'yes' ),

			'enablePlaceOrderMove'            => 'yes',
			'enableOrderSummaryTableMove'     => 'yes',
		) );

		return $settings;
	}



	/**
	 * Return the list of values accepted for checkout layout.
	 *
	 * @return  array  List of values accepted for checkout layout.
	 */
	public function get_allowed_checkout_layouts() {
		return array( 'multi-step', 'single-step' );
	}



	/**
	 * Return the list of values accepted for checkout column layout.
	 *
	 * @return  array  List of values accepted for checkout column layout.
	 */
	public function get_allowed_checkout_column_layouts() {
		return array( 'two_columns', 'one_column' );
	}



	/**
	 * Return the list of values accepted for checkout layout.
	 *
	 * @return  array  List of values accepted for checkout layout.
	 */
	public function get_place_order_position() {
		// Get place order position option
		$place_order_position = FluidCheckout_Settings::instance()->get_option( 'fc_checkout_place_order_position', false ); // Pass in expected default value as `false` to detect if the option is not saved to the database yet.

		// Maybe handle deprecated option `fc_enable_checkout_place_order_sidebar`
		if ( false === $place_order_position && 'yes' === FluidCheckout_Settings::instance()->get_option( 'fc_enable_checkout_place_order_sidebar' ) ) {
			$place_order_position = 'both_payment_and_order_summary';
		}
		// Defaults to below the payment section `below_payment_section`
		else if ( false === $place_order_position ) {
			$place_order_position = 'below_payment_section';
		}

		return $place_order_position;
	}



	/**
	 * Get the position of the extra order summary section on mobile devices.
	 */
	public function get_extra_order_summary_position() {
		// Define accepted values
		$accepted_values = array(
			'site_header',
			'before_checkout_steps',
			'hidden',
		);

		// Get current value
		$current_value = FluidCheckout_Settings::instance()->get_option( 'fc_pro_checkout_order_summary_position_mobile' );

		// Set default value if value not set or not allowed
		if ( ! in_array( $current_value, $accepted_values ) ) {
			$current_value = 'site_header';
		}

		return $current_value;
	}



	/**
	 * Get the current checkout layout value.
	 *
	 * @return  string  The name of the currently selected checkout layout option. Defaults to `multi-step`.
	 */
	public function get_checkout_layout() {
		// Get allowed values and current selected value
		$allowed_values = $this->get_allowed_checkout_layouts();
		$current_value = FluidCheckout_Settings::instance()->get_option( 'fc_checkout_layout' );

		// Filter to allow other plugins to add their own conditions
		// Keep `_get` prefix on filter name for backward compatibility
		/**
		 * Filters the checkout layout slug.
		 *
		 * @since 1.2.0
		 *
		 * @param mixed $current_value Current value.
		 */
		$current_value = apply_filters( 'fc_get_checkout_layout', $current_value );

		// Set layout to default value if value not set or not allowed
		if ( ! in_array( $current_value, $allowed_values ) ) {
			$current_value = FluidCheckout_Settings::instance()->get_option_default( 'fc_checkout_layout' );
		}

		return $current_value;
	}

	/**
	 * Check if the current checkout layout is set to `multi-step`.
	 *
	 * @return  boolean  `true` if the current checkout layout option value is set to `multi-step`, `false` otherwise.
	 */
	public function is_checkout_layout_multistep() {
		/**
		 * Filters whether the checkout uses the multi-step layout.
		 *
		 * @since 1.2.0
		 *
		 * @param string $value Value to filter.
		 */
		return apply_filters( 'fc_is_checkout_layout_multistep', 'multi-step' === $this->get_checkout_layout() );
	}



	/**
	 * Get the current checkout column layout value.
	 *
	 * @return  string  The name of the currently selected checkout column layout option.
	 */
	public function get_checkout_column_layout() {
		// Get allowed values and current selected value
		$allowed_values = $this->get_allowed_checkout_column_layouts();
		$current_value = FluidCheckout_Settings::instance()->get_option( 'fc_checkout_column_layout' );

		// Filter to allow other plugins to add their own conditions
		/**
		 * Filters the checkout column layout slug.
		 *
		 * @since 4.2.0
		 *
		 * @param mixed $current_value Current value.
		 */
		$current_value = apply_filters( 'fc_checkout_column_layout', $current_value );

		// Set layout to default value if value not set or not allowed
		if ( ! in_array( $current_value, $allowed_values ) ) {
			$current_value = FluidCheckout_Settings::instance()->get_option_default( 'fc_checkout_column_layout' );
		}

		return $current_value;
	}



	/**
	 * Locate template files from this plugin.
	 * @since 2.3.0
	 */
	public function locate_template( $template, $template_name, $template_path ) {
		$_template = null;

		// Set template path to default value when not provided
		if ( ! $template_path ) { $template_path = 'woocommerce/'; };

		// Get plugin path
		$plugin_path = self::$directory_path . 'templates/fc/checkout-steps/';

		// Get the template from this plugin, if it exists
		if ( file_exists( $plugin_path . $template_name ) ) {
			$_template = $plugin_path . $template_name;
		}

		// Look for template file in the theme
		/**
		 * Filters whether a theme template file may replace a plugin template.
		 *
		 * @since 1.2.0
		 *
		 * @param bool   $value         Value to filter. Default false.
		 * @param string $template      Located template path.
		 * @param string $template_name Template name.
		 * @param string $template_path Template path.
		 */
		if ( apply_filters( 'fc_override_template_with_theme_file', false, $template, $template_name, $template_path ) ) {
			$_template_override = locate_template( array(
				trailingslashit( $template_path ) . $template_name,
				$template_name,
			) );

			// Check if files exist before changing template
			if ( file_exists( $_template_override ) ) {
				$_template = $_template_override;
			}
		}

		// Use default template
		if ( ! $_template ) {
			$_template = $template;
		}

		// Return what we found
		return $_template;
	}



	/**
	 * Get the selected payment method key.
	 * Should be used only with very late hooks (hook `wp`) as the necessary resources are not available before this hook.
	 */
	public function get_selected_payment_method() {
		// Bail if necessary WooCommerce functions are not available
		if ( ! function_exists( 'WC' ) || ! method_exists( WC(), 'payment_gateways' ) || ! method_exists( WC()->payment_gateways(), 'get_available_payment_gateways' ) ) { return; }

		// Get available gateways
		$available_gateways = WC()->payment_gateways()->get_available_payment_gateways();

		// Bail no payment methods are available
		if ( ! $available_gateways || ! is_array( $available_gateways ) || count( $available_gateways ) === 0 ) { return; }

		// Get chosen payment method from session
		$chosen_payment_method = WC()->session->get( 'chosen_payment_method' );

		// Set chosen payment method to first one available when the chosen method saved to session is not available.
		$chosen_payment_method_is_set = is_string( $chosen_payment_method ) && '' !== $chosen_payment_method;
		if ( ! $chosen_payment_method_is_set || ! array_key_exists( $chosen_payment_method, $available_gateways ) ) {
			reset( $available_gateways );
			$chosen_payment_method = key( $available_gateways );
		}

		return $chosen_payment_method;
	}





	/**
	 * Checkout Header.
	 */

	/**
	 * Output the checkout header.
	 */
	public function output_checkout_notices_wrapper_start_tag() {
		?>
		<div class="fc-checkout-notices">
		<?php
	}

	/**
	 * Output the checkout header.
	 */
	public function output_checkout_notices_wrapper_end_tag() {
		?>
		</div>
		<?php
	}



	/**
	 * Output the cart link for the checkout header.
	 */
	public function output_checkout_header_cart_link() {
		// Get cart totals
		$cart_totals_html = '<strong>' . WC()->cart->get_total() . '</strong> ';
		$link_label_html = preg_replace( '/<br\s*\/?>/i', '', $cart_totals_html );
		/**
		 * Filters the HTML label of the checkout header cart link.
		 *
		 * @since 2.0.3
		 *
		 * @param string $link_label_html Link label html.
		 */
		$link_label_html = apply_filters( 'fc_checkout_header_cart_link_label_html', $link_label_html );
		?>
		<a href="<?php echo esc_url( wc_get_cart_url() ); ?>" class="fc-checkout__cart-link" aria-description="<?php echo esc_attr( __( 'Click to go to the order summary', 'fluid-checkout' ) ); ?>" data-flyout-toggle data-flyout-target="[data-flyout-order-review]"><span class="screen-reader-text"><?php echo esc_html( __( 'Cart total:', 'fluid-checkout' ) ); ?></span> <?php echo wp_kses_post( $link_label_html ); ?></a>
		<?php
	}

	/**
	 * Get html for the cart link for the checkout header.
	 */
	public function get_checkout_header_cart_link() {
		ob_start();
		$this->output_checkout_header_cart_link();
		return ob_get_clean();
	}

	/**
	 * Add cart link for the checkout header as a checkout fragment.
	 *
	 * @param   array  $fragments  Checkout fragments.
	 */
	public function add_checkout_header_cart_link_fragment( $fragments ) {
		$html = $this->get_checkout_header_cart_link();
		$fragments['.fc-checkout__cart-link'] = $html;
		return $fragments;
	}

	/**
	 * Output a redirect hidden field to the WooCommerce login form to redirect the user to the checkout or previous page.
	 */
	public function output_woocommerce_login_form_redirect_hidden_field() {
		// Bail if visiting the checkout page.
		if( ! function_exists( 'is_checkout' ) || ( is_checkout() && ! is_order_received_page() && ! is_checkout_pay_page() ) ) { return; }

		// Get fallback and redirect URL
		$fallback = wc_get_page_permalink( 'myaccount' );
		$redirect_url = array_key_exists( '_redirect', $_GET ) ? esc_url_raw( wp_unslash( $_GET[ '_redirect' ] ?? '' ) ) : $fallback;

		echo '<input type="hidden" name="redirect" value="' . esc_url( wp_validate_redirect( $redirect_url, $fallback ) ) . '" />';
	}



	/**
	 * Add container class to the main content element,
	 * which adds spacing around the content for when the theme does not set any limits.
	 *
	 * @param  string  $class  Main content element classes.
	 */
	public function add_content_section_class( $class ) {
		// Bail if using distraction free header and footer
		if ( FluidCheckout_CheckoutPageTemplate::instance()->is_distraction_free_header_footer_checkout() ) { return $class; }

		// Maybe add the container class
		/**
		 * Filters whether the checkout step markup includes the container class.
		 *
		 * @since 1.6.0
		 *
		 * @param bool $classes CSS classes. Default true.
		 */
		if ( apply_filters( 'fc_add_container_class', true ) ) {
			$class = $class . ' fc-container';
		}

		return $class;
	}



	/**
	 * Conditionally display the title of the checkout page.
	 *
	 * @param   boolean  $display_title  Whether to display the checkout page title or not.
	 */
	public function maybe_display_checkout_page_title( $display_title ) {
		// Display title if user must log in before checkout
		if ( ! WC()->checkout()->is_registration_enabled() && WC()->checkout()->is_registration_required() && ! is_user_logged_in() ) {
			$display_title = true;
		}

		return $display_title;
	}



	/**
	 * Output the checkout footer.
	 */
	public function output_checkout_footer() {
		// Bail if using theme header and footer
		if ( ! FluidCheckout_CheckoutPageTemplate::instance()->is_distraction_free_header_footer_checkout() ) { return; }

		// Bail if nothing was added to the footer
		if ( ! has_action( 'fc_checkout_footer_widgets' ) || ! ( is_active_sidebar( 'fc_checkout_footer' ) || has_action( 'fc_checkout_footer_widgets_inside_before' ) || has_action( 'fc_checkout_footer_widgets_inside_after' ) ) ) { return; }

		wc_get_template( 'checkout/checkout-footer.php' );
	}





	/**
	 * Check whether the shipping phone field is enabled to be used.
	 */
	public function is_shipping_phone_enabled() {
		// Get current visibility value saved to database
		$visibility = FluidCheckout_Settings::instance()->get_option( 'fc_shipping_phone_field_visibility' );

		// Check whether set to a hidden value
		// 'no' = legacy value used before version 4.2.5, that was replaced with 'hidden'
		return 'hidden' !== $visibility && 'no' !== $visibility;
	}

	/**
	 * Check whether the billing phone field is enabled to be used.
	 */
	public function is_billing_phone_enabled() {
		return 'hidden' !== FluidCheckout_Settings::instance()->get_option( 'woocommerce_checkout_phone_field' );
	}



	/**
	 * Check whether the account creation notice is enabled.
	 */
	public function is_account_creation_notice_enabled() {
		/**
		 * Filters the show account creation notice checkout contact step text.
		 *
		 * @since 2.3.0
		 *
		 * @param string $text Text to display. Default `yes`.
		 */
		return 'yes' === FluidCheckout_Settings::instance()->get_option( 'fc_show_account_creation_notice_checkout_contact_step_text' ) && 'yes' === apply_filters( 'fc_show_account_creation_notice_checkout_contact_step_text', 'yes' );
	}



	/**
	 * Returns whether the current page is the checkout page or requesting for checkout fragments.
	 */
	public function is_checkout_page_or_fragment() {
		return FluidCheckout_Utils::instance()->is_checkout_page_or_fragment();
	}

	/**
	 * Returns whether the current page is the cart page or requesting for cart fragments.
	 */
	public function is_cart_page_or_fragment() {
		return FluidCheckout_Utils::instance()->is_cart_page_or_fragment();
	}



	/**
	 * Returns whether zero-cost shipping should apply to order totals tables.
	 *
	 * @since 5.1.0
	 */
	public function is_zero_cost_shipping_order_totals_context() {
		// Cart, checkout, or order pay pages and fragments
		$is_order_pay_page = class_exists( 'FluidCheckout_PRO_OrderPayPage' ) && FluidCheckout_PRO_OrderPayPage::instance()->is_order_pay_page_or_fragment();

		// Cart, checkout, or order pay pages and fragments
		if ( $this->is_cart_page_or_fragment() || $this->is_checkout_page_or_fragment() || $is_order_pay_page ) {
			return true;
		}

		// Order received (thank you) page
		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			return true;
		}

		// View order page (my account)
		if ( function_exists( 'is_view_order_page' ) && is_view_order_page() ) {
			return true;
		}

		// WooCommerce order emails
		if ( doing_action( 'woocommerce_email_order_details' ) ) {
			return true;
		}

		// Otherwise, return `false`
		return false;
	}

	/**
	 * Returns whether the shipping total is greater than zero.
	 *
	 * When prices are displayed including tax, shipping tax is included in the comparison.
	 *
	 * @param  float  $shipping_total                 Shipping total excluding tax.
	 * @param  float  $shipping_tax                   Shipping tax amount.
	 * @param  bool   $display_prices_including_tax   Whether prices are displayed including tax.
	 */
	public function is_shipping_total_greater_than_zero( $shipping_total, $shipping_tax = 0, $display_prices_including_tax = false ) {
		$amount = (float) $shipping_total;

		// Maybe add shipping tax to the total
		if ( $display_prices_including_tax ) {
			$amount += (float) $shipping_tax;
		}

		return 0 < $amount;
	}



	/**
	 * Returns whether the create account checkbox is checked or registration is required.
	 */
	public function is_create_account_checked() {
		// Get registration required state
		$is_registration_required = WC()->checkout()->is_registration_enabled() && WC()->checkout()->is_registration_required();

		// Get create account value
		$create_account_field_value = $this->get_checkout_field_value_from_session_or_posted_data( 'createaccount' );

		// Maybe get default checked state
		if ( null === $create_account_field_value ) {
			$create_account_field_value = apply_filters( 'woocommerce_create_account_default_checked', false ) ? '1' : '';
		}

		// Determine if the create account checkbox is checked
		$is_create_account_checked = $is_registration_required || ( '1' === $create_account_field_value || true === $create_account_field_value );

		return $is_create_account_checked;
	}





	/**
	 * Checkout Steps.
	 */



	/**
	 * User to sort checkout fields based on priority with uasort.
	 *
	 * @since 1.2.0
	 * @param array $a First step to compare.
	 * @param array $b Second step to compare.
	 * @return int
	 */
	public function checkout_step_priority_uasort_comparison( $a, $b ) {
		/*
		 * We are not guaranteed to get a priority setting.
		 * So don't compare if they don't exist.
		 */
		if ( ! isset( $a['priority'], $b['priority'] ) ) {
			return 0;
		}

		return wc_uasort_comparison( $a['priority'], $b['priority'] );
	}



	/**
	 * Check if a checkout step is registered with the `step_id`.
	 *
	 * @param   string  $step_id  ID of the checkout step.
	 *
	 * @return  boolean           `true` if a checkout step is registered with the `step_id`, `false` otherwise.
	 */
	public function is_checkout_step_registered( $step_id ) {
		// Look for a step with the same id
		foreach ( $this->get_registered_checkout_steps() as $step_args ) {
			if ( $step_args[ 'step_id' ] == sanitize_title( $step_id ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get the registered checkout steps to be rendered. Should only be used after the action `init` has been fired.
	 * 
	 * @param   string  $context   Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  array  An array of the registered checkout steps to be rendered. For more details of what is expected see the documentation of the private property `$checkout_steps` of this class.
	 */
	public function get_checkout_steps( $context = 'checkout' ) {
		// Allow developers to hijack the returning value
		/**
		 * Filters the checkout steps list before the default steps are returned.
		 *
		 * @since 4.0.0
		 *
		 * @param mixed  $value   Short-circuit value. Return a non-null value to override the default behavior. Default null.
		 * @param string $context Context in which the hook runs. Default `checkout`.
		 */
		$value_from_filter = apply_filters( 'fc_get_checkout_steps_before', null, $context );
		if ( null !== $value_from_filter ) {
			return $value_from_filter;
		}

		// Try to return value from cache
		$cache_handle = 'checkout_steps_to_render';
		if ( array_key_exists( $cache_handle, $this->cached_values ) ) {
			// Return value from cache
			return $this->cached_values[ $cache_handle ];
		}

		// Get registered steps
		$_checkout_steps = $this->get_registered_checkout_steps();

		// Iterate all steps and check if they should be rendered
		foreach ( $_checkout_steps as $step_index => $step_args ) {
			// Skip payment step
			if ( 'payment' === $step_args[ 'step_id' ] ) { continue; }

			// Maybe remove the step from the list if it has a render condition callback and it returns `false`.
			if ( array_key_exists( 'render_condition_callback', $step_args ) && ( ! is_callable( $step_args[ 'render_condition_callback' ] ) || ! call_user_func( $step_args[ 'render_condition_callback' ] ) ) ) {
				unset( $_checkout_steps[ $step_index ] );
			}

			// Maybe remove the step from the list if no substep is available
			if ( ! array_key_exists( 'substeps', $step_args ) || ! is_array( $step_args[ 'substeps' ] ) || empty( $step_args[ 'substeps' ] ) ) {
				unset( $_checkout_steps[ $step_index ] );
			}
		}

		// Reassign the steps indexes based on the steps position in the array
		$_checkout_steps = array_values( $_checkout_steps );

		// Set cache
		if ( count( $_checkout_steps ) > 0 && ( did_action( 'wp' ) || doing_action( 'wp' ) ) ) {
			$this->cached_values[ $cache_handle ] = $_checkout_steps;
		}

		return $_checkout_steps;
	}



	/**
	 * Get the checkout steps for the passed step id.
	 *
	 * @param   string  $step_id   ID of the step.
	 * @param   string  $context   Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  mixed             An array with only one value for the step args. The index is preserved from the registered checkout steps list. If not found, returns `false`.
	 */
	public function get_checkout_step( $step_id, $context = 'checkout' ) {
		// Look for a step with the same id
		foreach ( $this->get_checkout_steps( $context ) as $step_index => $step_args ) {
			if ( $step_args[ 'step_id' ] == sanitize_title( $step_id ) ) {
				return array( $step_index => $step_args );
			}
		}

		return false;
	}



	/**
	 * Get the list checkout steps considered complete, those which all required data has been provided.
	 * 
	 * @param   string  $context   Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  array              List of checkout steps which all required data has been provided. The index is preserved from the registered checkout steps list.
	 */
	public function get_complete_steps( $context = 'checkout' ) {
		// Maybe doing it wrong
		if ( ! did_action( 'wp' ) && ! doing_action( 'wp' ) ) {
			wc_doing_it_wrong( __FUNCTION__, 'This function should only be used during or after the `wp` hook runs.', '4.0.0' );
			return array();
		}

		// Try to return value from cache
		$cache_handle = 'complete_steps_' . $context;
		if ( array_key_exists( $cache_handle, $this->cached_values ) ) {
			// Return value from cache
			return $this->cached_values[ $cache_handle ];
		}

		// Initialize return value
		$complete_steps = array();

		// Get checkout steps
		$_checkout_steps = $this->get_checkout_steps( $context );

		// Iterate checkout steps
		foreach ( $_checkout_steps as $step_index => $step_args ) {
			// Get last step index
			$last_step = $this->get_last_step( $context );
			$last_step_index = array_keys( $last_step )[ 0 ];

			// Maybe skip checking last step
			if ( $step_index === $last_step_index ) { continue; }

			// Get step id
			$step_id = $step_args[ 'step_id' ];

			// Intialize step as complete
			$is_step_complete = true;

			// Check conditions for the `checkout` context
			if ( 'checkout' === $context ) {
				// Get substeps
				$substeps = array_key_exists( 'substeps', $step_args ) ? $step_args[ 'substeps' ] : false;

				// Maybe check if each substeps is complete
				if ( is_array( $substeps ) ) {
					foreach ( $substeps as $substep_args ) {
						// Get substep id
						$substep_id = $substep_args[ 'substep_id' ];

						// Get substep is complete callback
						// Defaults to 'true/complete' if callback is not provided.
						$is_substep_complete_callback = array_key_exists( 'is_complete_callback', $substep_args ) ? $substep_args[ 'is_complete_callback' ] : '__return_true';

						// Maybe set step as not complete if a substep is not complete
						if ( ! $is_substep_complete_callback || ! is_callable( $is_substep_complete_callback ) || ! call_user_func( $is_substep_complete_callback, $step_id, $substep_id ) ) {
							$is_step_complete = false;
							break;
						}
					}
				}
			}

			// Filter to allow other plugins to add their own conditions
			/**
			 * Filters whether a checkout step is complete.
			 *
			 * The dynamic portion of the hook name, `$step_id`, refers to the checkout step ID.
			 * Additional hook names are created for steps registered by other plugins.
			 * Possible hook names include:
			 *
			 * - `fc_is_step_complete_contact`
			 * - `fc_is_step_complete_shipping`
			 * - `fc_is_step_complete_billing`
			 * - `fc_is_step_complete_payment`
			 *
			 * @since 4.0.0
			 *
			 * @param bool   $is_step_complete Whether the step is complete.
			 * @param string $context          Context in which the hook runs. Default `checkout`.
			 */
			$is_step_complete = apply_filters( 'fc_is_step_complete_' . $step_id, $is_step_complete, $context );
			/**
			 * Filters whether a checkout step is complete.
			 *
			 * @since 4.0.0
			 *
			 * @param bool   $is_step_complete Whether the step is complete.
			 * @param string $step_id          Checkout step ID.
			 * @param string $context          Context in which the hook runs. Default `checkout`.
			 */
			$is_step_complete = apply_filters( 'fc_is_step_complete', $is_step_complete, $step_id, $context );

			// Maybe add steps to the complete steps list
			if ( $is_step_complete ) {
				$complete_steps[ $step_index ] = $step_args;
			}
		}

		// Set cache before checking for the current step to avoid infinite loop.
		// 
		// Because we need the list of complete steps to get the current step,
		// and to get the list of complete steps we need to check for the current step,
		// this would cause an infinite loop if we don't set the cache before checking for the current step.
		// 
		// Cache is then updated below before returning the value, which only happens in the first time this function is called.
		$this->cached_values[ $cache_handle ] = $complete_steps;

		// Get the current step
		$current_step = $this->get_current_step( $context );

		// Maybe set the current step as incomplete, as well as all steps after the current step.
		if ( false !== $current_step ) {
			// Remove the current step and steps after that,
			// leaving only the complete steps in the list.
			$current_step_index = array_keys( $current_step )[ 0 ];
			foreach ( $complete_steps as $step_index => $step_args ) {
				if ( $step_index >= $current_step_index ) {
					unset( $complete_steps[ $step_index ] );
				}
			}
		}

		// Update cache with complete steps considering the current step
		$this->cached_values[ $cache_handle ] = $complete_steps;

		return $complete_steps;
	}



	/**
	 * Get the list checkout steps considered incomplete, those missing required data.
	 * 
	 * @param   string  $context   Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  array  List of checkout steps with required data missing. The index is preserved from the registered checkout steps list.
	 */
	public function get_incomplete_steps( $context = 'checkout' ) {
		// Try to return value from cache
		$cache_handle = 'incomplete_steps_' . $context;
		if ( array_key_exists( $cache_handle, $this->cached_values ) ) {
			// Return value from cache
			return $this->cached_values[ $cache_handle ];
		}

		// Initialize return value
		$incomplete_steps = array();

		// Get checkout steps
		$_checkout_steps = $this->get_checkout_steps( $context );
		$complete_steps = $this->get_complete_steps( $context );

		// Iterate checkout steps
		foreach ( $_checkout_steps as $step_index => $step_args ) {
			// Skip if step is in the steps complete list
			if ( array_key_exists( $step_index, array_keys( $complete_steps ) ) ) { continue; }

			// Otherwise, incomplete steps to the list
			$incomplete_steps[ $step_index ] = $step_args;
		}

		// Set cache
		if ( did_action( 'wp' ) || doing_action( 'wp' ) ) {
			$this->cached_values[ $cache_handle ] = $incomplete_steps;
		}

		return $incomplete_steps;
	}



	/**
	 * Get the step arguments for the step ID passed.
	 *
	 * @param   string  $step_id   ID of the step.
	 * @param   string  $context   Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  array              Array with arguments of the step.
	 */
	public function get_step( $step_id, $context = 'checkout' ) {
		// Get list of checkout steps
		$_checkout_steps = $this->get_checkout_steps( $context );

		// Look for a step with the same id
		foreach ( $_checkout_steps as $step_index => $step_args ) {
			if ( $step_id == $step_args[ 'step_id' ] ) {
				return $step_args;
			}
		}

		return false;
	}

	/**
	 * Get the step arguments for the step next to the step ID passed.
	 *
	 * @param   string  $step_id   ID of the step.
	 * @param   string  $context   Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  array              Array with arguments of the next step.
	 */
	public function get_next_step( $step_id, $context = 'checkout' ) {
		// Get list of checkout steps
		$_checkout_steps = $this->get_checkout_steps( $context );

		foreach ( $_checkout_steps as $step_index => $step_args ) {
			// Maybe skip step until target step id is found
			if ( $step_id !== $step_args[ 'step_id' ] ) { continue; }

			// Get next step index
			$next_step_index = $step_index + 1;

			// Get the next step args
			$next_step_args = array_key_exists( $next_step_index, $_checkout_steps ) ? $_checkout_steps[ $next_step_index ] : false;

			// Maybe skip if next step args is not available
			if ( false === $next_step_args ) { continue; }

			// Get next step render conditional callback
			$render_conditional_callback = array_key_exists( 'render_condition_callback', $next_step_args ) ? $next_step_args[ 'render_condition_callback' ] : null;

			// Make sure the next step is available, otherwise skip to following step
			while ( $render_conditional_callback && is_callable( $render_conditional_callback ) && ! call_user_func( $render_conditional_callback ) ) {
				// Skip to next step index
				$next_step_index++;

				// Get the next step args
				$next_step_args = array_key_exists( $next_step_index, $_checkout_steps ) ? $_checkout_steps[ $next_step_index ] : false;

				// Maybe skip if next step args is not available
				if ( false === $next_step_args ) { continue; }

				// Get next step render conditional callback
				$render_conditional_callback = array_key_exists( 'render_condition_callback', $next_step_args ) ? $next_step_args[ 'render_condition_callback' ] : null;
			}

			return $next_step_args;
		}

		return false;
	}

	/**
	 * Get the current checkout step. The first checkout step which is considered incomplete.
	 * 
	 * @param   string  $context    Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  array               An array with only one value, the first checkout step which is considered incomplete, for `false` when no step was found. The index is preserved from the registered checkout steps list. When no step is incomplete, the last step is returned.
	 */
	public function get_current_step( $context = 'checkout' ) {
		// Try to return value from cache
		$cache_handle = 'current_step_' . $context;
		if ( array_key_exists( $cache_handle, $this->cached_values ) ) {
			// Return value from cache
			return $this->cached_values[ $cache_handle ];
		}

		// Defaults to last visible step, otherwise the customer would always return
		// to first step when all steps are completed, which does not make sense.
		$current_step = $this->get_last_visible_step( $context );

		// Get checkout steps
		$_checkout_steps = $this->get_checkout_steps( $context );

		// Try to get the first incomplete step
		if ( is_array( $_checkout_steps ) && count( $_checkout_steps ) > 0 ) {
			foreach ( $_checkout_steps as $step_index => $step_args ) {
				// Skip if step is complete
				if ( $this->is_step_complete( $step_args[ 'step_id' ], $context ) ) { continue; }

				// Skip if step is hidden (has no visible substeps)
				if ( ! $this->has_visible_substeps( $step_args[ 'step_id' ], $context ) ) { continue; }

				// Otherwise, set the current step
				$current_step = array( $step_index => $step_args );
				break;
			}
		}

		// Set cache
		if ( did_action( 'wp' ) || doing_action( 'wp' ) ) {
			$this->cached_values[ $cache_handle ] = $current_step;
		}

		return $current_step;
	}

	/**
 	 * Get the first checkout step.
	 * 
	 * @param   string  $context    Context in which the function is running. Defaults to `checkout`.
 	 */
	public function get_first_step( $context = 'checkout' ) {
		// Get checkout steps
		$_checkout_steps = $this->get_checkout_steps( $context );

		// Bail if no steps are registered
		if ( ! is_array( $_checkout_steps ) || count( $_checkout_steps ) === 0 ) { return false; }

		// Get first step
		$first_step_index = array_key_first( $_checkout_steps );
		$first_step = array( $first_step_index => $_checkout_steps[ $first_step_index ] );

		return $first_step;
	}

	/**
	 * Get the last checkout step.
	 * 
	 * @param   string  $context    Context in which the function is running. Defaults to `checkout`.
	 */
	public function get_last_step( $context = 'checkout' ) {
		// Get checkout steps
		$_checkout_steps = $this->get_checkout_steps( $context );

		// Bail if no steps are registered
		if ( ! is_array( $_checkout_steps ) || count( $_checkout_steps ) === 0 ) { return false; }

		// Get last step
		$last_step_index = array_key_last( $_checkout_steps );
		$last_step = array( $last_step_index => $_checkout_steps[ $last_step_index ] );

		return $last_step;
	}



	/**
	 * Determine if the step is the current step.
	 *
	 * @param   string    $step_id   Id of the step to check for the "current step" status.
	 * @param   string    $context   Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  boolean              `true` if the step is the current step, `false` otherwise.
	 */
	public function is_current_step( $step_id, $context = 'checkout' ) {
		// Get checkout current step
		$current_step = $this->get_current_step( $context );

		// Bail if current step is not defined
		if ( false === $current_step ) { return false; }

		// Get current steps arguments
		$current_step_index = ( array_keys( $current_step )[0] ); // First and only value in the array, the key is preserved from the registered checkout steps list
		$current_step_id = $current_step[ $current_step_index ][ 'step_id' ];

		// Define and filter return value
		$is_current_step = ( $step_id == $current_step_id );
		/**
		 * Filters whether a checkout step is the current step.
		 *
		 * @since 4.0.0
		 *
		 * @param bool   $is_current_step Is current step.
		 * @param string $step_id         Checkout step ID.
		 * @param string $context         Context in which the hook runs. Default `checkout`.
		 */
		$is_current_step = apply_filters( 'fc_is_current_step', $is_current_step, $step_id, $context );

		return $is_current_step;
	}



	/**
	 * Check if a substep is visible based on its attributes.
	 *
	 * @param   array   $substep_args  Arguments of the substep to check.
	 * @param   string  $context       Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  boolean                Whether the substep is visible.
	 */
	public function is_substep_visible( $substep_args, $context = 'checkout' ) {
		// Bail if substep id cannot be retrieved
		if ( ! is_array( $substep_args ) || ! array_key_exists( 'substep_id', $substep_args ) ) { return false; }

		// Initialize variables
		$is_substep_visible = true;

		// Get substep id
		$substep_id = $substep_args[ 'substep_id' ];

		// Get additional attributes
		$additional_attributes = array_key_exists( 'additional_attributes', $substep_args ) ? $substep_args[ 'additional_attributes' ] : array();
		$additional_attributes = $this->get_filtered_substep_additional_attributes_for_output( $additional_attributes, $substep_id, $context );

		// Set as not visible if the visibility attribute is set to `no`
		if ( array_key_exists( 'data-substep-visible', $additional_attributes ) && 'no' === $additional_attributes[ 'data-substep-visible' ] ) {
			$is_substep_visible = false;
		}

		return $is_substep_visible;
	}

	/**
	 * Check if a step has any visible substeps.
	 *
	 * @param   string  $step_id   Id of the checkout step.
	 * @param   string  $context   Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  boolean            Whether the step has at least one visible substep.
	 */
	public function has_visible_substeps( $step_id, $context = 'checkout' ) {
		// Try to return value from cache
		$cache_handle = 'has_visible_substeps_' . $step_id . '_' . $context;
		if ( array_key_exists( $cache_handle, $this->cached_values ) ) {
			return $this->cached_values[ $cache_handle ];
		}

		// Get substeps for this step
		$substeps = $this->get_checkout_substeps( $step_id, $context );

		// Return true if step has no substeps (e.g. payment step)
		if ( ! is_array( $substeps ) || count( $substeps ) < 1 ) { return true; }

		// Initialize variables
		$has_visible_substeps = false;

		// Iterate through substeps to check for visibility
		foreach ( $substeps as $substep_args ) {
			// Set as visible and stop iterating if this substep is visible
			if ( $this->is_substep_visible( $substep_args, $context ) ) {
				$has_visible_substeps = true;
				break;
			}
		}

		// Set cache
		if ( did_action( 'wp' ) || doing_action( 'wp' ) ) {
			$this->cached_values[ $cache_handle ] = $has_visible_substeps;
		}

		return $has_visible_substeps;
	}

	/**
	 * Get the ids of currently visible substeps for a checkout step.
	 *
	 * @param   string  $step_id   Id of the checkout step.
	 * @param   string  $context   Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  array               List of visible substep ids in render order.
	 */
	public function get_visible_substep_ids_for_output( $step_id, $context = 'checkout' ) {
		// Get substeps for this step
		$substeps = $this->get_checkout_substeps( $step_id, $context );

		// Bail if no substeps are registered
		if ( ! is_array( $substeps ) || count( $substeps ) < 1 ) { return array(); }

		// Initialize variables
		$visible_substep_ids = array();

		// Iterate substeps
		foreach ( $substeps as $substep_args ) {
			// Skip if render fields callback is not callable
			$render_fields_callback = array_key_exists( 'render_fields_callback', $substep_args ) ? $substep_args[ 'render_fields_callback' ] : null;
			if ( ! $render_fields_callback || ! is_callable( $render_fields_callback ) ) { continue; }

			// Skip if substep is not visible
			if ( ! $this->is_substep_visible( $substep_args, $context ) ) { continue; }

			// Add substep id to the list
			$visible_substep_ids[] = $substep_args[ 'substep_id' ];
		}

		return $visible_substep_ids;
	}



	/**
	 * Get the first checkout step that has visible substeps.
	 * 
	 * @param   string  $context   Context in which the function is running. Defaults to `checkout`.
	 * 
	 * @return  array|bool         An array with only one value, the first checkout step that has visible substeps,
	 *                             or `false` when no step was found. The index is preserved from the registered checkout steps list, and the value contains the step arguments.
	 */
	public function get_first_visible_step( $context = 'checkout' ) {
		// Get checkout steps
		$_checkout_steps = $this->get_checkout_steps( $context );

		// Bail if no steps are registered
		if ( ! is_array( $_checkout_steps ) || count( $_checkout_steps ) === 0 ) { return false; }

		// Iterate through steps and find first visible
		foreach ( $_checkout_steps as $step_index => $step_args ) {
			if ( $this->has_visible_substeps( $step_args[ 'step_id' ], $context ) ) {
				return array( $step_index => $step_args );
			}
		}

		return false;
	}

	/**
	 * Get the last checkout step that has visible substeps.
	 * 
	 * @param   string  $context   Context in which the function is running. Defaults to `checkout`.
	 * 
	 * @return  array|bool         An array with only one value, the last checkout step that has visible substeps,
	 *                             or `false` when no step was found. The index is preserved from the registered checkout steps list, and the value contains the step arguments.
	 */
	public function get_last_visible_step( $context = 'checkout' ) {
		// Get checkout steps
		$_checkout_steps = $this->get_checkout_steps( $context );

		// Bail if no steps are registered
		if ( ! is_array( $_checkout_steps ) || count( $_checkout_steps ) === 0 ) { return false; }

		// Iterate through steps and track last visible
		$last_visible_step = false;
		foreach ( $_checkout_steps as $step_index => $step_args ) {
			if ( $this->has_visible_substeps( $step_args[ 'step_id' ], $context ) ) {
				$last_visible_step = array( $step_index => $step_args );
			}
		}

		return $last_visible_step;
	}

	/**
	 * Get the next visible checkout step after the given step.
	 *
	 * @param   string  $step_id   Id of the step to find the next visible step after.
	 * @param   string  $context   Context in which the function is running. Defaults to `checkout`.
	 * 
	 * @return  array|bool         An array with only one value, the next checkout step that is visible,
	 *                             or `false` when no step was found. The index is preserved from the registered checkout steps list, and the value contains the step arguments.
	 */
	public function get_next_visible_step( $step_id, $context = 'checkout' ) {
		// Get list of checkout steps
		$_checkout_steps = $this->get_checkout_steps( $context );

		// Find the target step, then look for the next visible step after it
		$found_target = false;
		foreach ( $_checkout_steps as $step_index => $step_args ) {
			// Skip steps until the target step is found
			if ( ! $found_target ) {
				if ( $step_id === $step_args[ 'step_id' ] ) {
					$found_target = true;
				}
				continue;
			}

			// Return first visible step after the target
			if ( $this->has_visible_substeps( $step_args[ 'step_id' ], $context ) ) {
				return array( $step_index => $step_args );
			}
		}

		return false;
	}



	/**
	 * Determine if the step is completed.
	 *
	 * @param   string  $step_id  Id of the step to check for the "complete" status.
	 * @param   string  $context  Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  boolean  `true` if the step is considered complete, `false` otherwise. Defaults to `false`.
	 */
	public function is_step_complete( $step_id, $context = 'checkout' ) {
		// Initialize variables
		$is_step_complete = false;

		// Get complete steps
		$complete_steps = $this->get_complete_steps( $context );

		// Iterate complete steps
		foreach ( $complete_steps as $step_index => $step_args ) {
			if ( $step_id === $step_args[ 'step_id' ] ) {
				$is_step_complete = true;
				break;
			}
		}

		return $is_step_complete;
	}

	/**
	 * Determine if the step before the checked step is completed.
	 *
	 * @param   string   $step_id   Id of the step to use as a reference to check for the "complete" status of the previous step.
	 * @param   string   $context   Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  boolean             `true` if the step is considered complete, `false` otherwise. Defaults to `false`.
	 */
	public function is_prev_step_complete( $step_id, $context = 'checkout' ) {
		// Get complete steps
		$complete_steps = $this->get_complete_steps( $context );

		// Return `true` if previous step id is found in the complete steps list
		foreach ( $complete_steps as $step_index => $step_args ) {
			if ( $step_id == $step_args[ 'step_id' ] ) {
				$next_step_index = $step_index - 1;
				if ( array_key_exists( $next_step_index, $complete_steps ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Determine if the step after the checked step is completed.
	 *
	 * @param   string   $step_id   Id of the step to use as a reference to check for the "complete" status of the next step.
	 * @param   string   $context   Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  boolean             `true` if the step is considered complete, `false` otherwise. Defaults to `false`.
	 */
	public function is_next_step_complete( $step_id, $context = 'checkout' ) {
		// Get complete steps
		$complete_steps = $this->get_complete_steps( $context );

		// Return `true` if next step id is found in the complete steps list
		foreach ( $complete_steps as $step_index => $step_args ) {

			// Get next step args
			$next_step_index = $step_index + 1;
			$next_step_args = array_key_exists( $next_step_index, $complete_steps ) ? $complete_steps[ $next_step_index ] : false;

			// Maybe skip `shipping` step
			// TODO: Maybe use filter to determine if should skip the shipping step, so that it can be used in other contexts.
			if ( is_array( $next_step_args ) && 'shipping' == $next_step_args[ 'step_id' ] && ! WC()->cart->needs_shipping() ) {
				$next_step_index++;
			}

			if ( $step_id == $step_args[ 'step_id' ] ) {
				if ( array_key_exists( $next_step_index, $complete_steps ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Get the "Proceed to <next step>" button label for this step (from `$step_id`), which will then be used on a previous step when this step is the next visible step.
	 *
	 * Ie. for the `billing` step, it will return `Proceed to billing`.
	 *
	 * @param   string  $step_id   ID of the step to get the button label for.
	 * @param   string  $context   Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  string|bool        The button label "Proceed to <next step>" for this step, or `false` if the step is not registered.
	 */
	public function get_proceed_to_next_step_button_label( $step_id, $context = 'checkout' ) {
		// Get step arguments
		$step_args = $this->get_step( $step_id, $context );

		// Bail if step arguments are not an array
		if ( ! is_array( $step_args ) ) { return false; }

		// Get step title
		$step_title = $this->get_step_title( $step_args[ 'step_id' ], $context );

		// Fall back to use "Proceed to next step", without specifying the step title
		if ( false === $step_title ) {
			$step_title = _x( 'next step', 'Used as fallback for "Proceed to next step" button label', 'fluid-checkout' );
		}

		// Get default label for next step button
		/** translators: Next checkout step title */
		$button_label = sprintf( __( 'Proceed to %s', 'fluid-checkout' ), $step_title );

		// Check whether a specific button label is available for the next step
		if ( array_key_exists( 'proceed_to_step_button_label', $step_args ) ) {
			$button_label = $step_args[ 'proceed_to_step_button_label' ];
		}

		// (Deprecated) Filter to allow changes to the proceed to next step button label
		// TODO: Deprecated, remove this filter in version 5.0.0, use the filter 'fc_proceed_to_next_step_button_label' below instead.
		/**
		 * Filters the label of the button that proceeds to the next checkout step.
		 *
		 * Deprecated in favor of `fc_proceed_to_next_step_button_label`.
		 *
		 * @since 1.4.0
		 *
		 * @deprecated 5.0.0 Use `fc_proceed_to_next_step_button_label` instead.
		 *
		 * @param string $button_label Button label.
		 * @param string $step_id      Checkout step ID.
		 */
		$button_label = apply_filters_deprecated( 'fc_next_step_button_label', array( $button_label, $step_id ), '5.0.0', 'fc_proceed_to_next_step_button_label' );

		// Filter to allow changes to the proceed to next step button label
		/**
		 * Filters the label of the button that proceeds to the next checkout step.
		 *
		 * @since 3.2.6
		 *
		 * @param string $button_label Button label.
		 * @param string $step_id      Checkout step ID.
		 * @param array  $step_args    Checkout step arguments.
		 */
		$button_label = apply_filters( 'fc_proceed_to_next_step_button_label', $button_label, $step_id, $step_args );

		return $button_label;
	}

	/**
	 * Get the "Proceed to <next step>" button label for this step (from `$step_id`), which will then be used on a previous step when this step is the next visible step.
	 *
	 * Ie. for the `billing` step, it will return `Proceed to billing`.
	 *
	 * @deprecated      4.3.0      Deprecated in favor of `get_proceed_to_next_step_button_label()`.
	 *
	 * @param   string  $step_id   ID of the step to get the button label for.
	 * @param   string  $context   Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  string|bool        The button label "Proceed to <next step>" for this step, or `false` if the step is not registered.
	 */
	public function get_next_step_button_label( $step_id, $context = 'checkout' ) {
		// Add deprecation notice
		wc_doing_it_wrong( __FUNCTION__, 'Use `get_proceed_to_next_step_button_label()` instead.', '4.3.0' );

		return $this->get_proceed_to_next_step_button_label( $step_id, $context );
	}



	/**
	 * Get the registered checkout steps.
	 *
	 * @return  array  An array of the registered checkout steps. For more details of what is expected see the documentation of the private property `$checkout_steps` of this class.
	 */
	public function get_registered_checkout_steps() {
		return $this->registered_checkout_steps;
	}

	/**
	 * Register a new checkout step.
	 *
	 * @param   array  $step_args   Arguments of the checkout step. For more details of what is expected see the documentation of the property `$checkout_steps` of this class.
	 *
	 * @return  boolean             `true` if the step was successfully registered, `false` otherwise. See the PHP log files to troubleshoot the error.
	 */
	public function register_checkout_step( $step_args ) {
		// Check for required step arguments
		$required_args = array( 'step_id', 'step_title', 'priority' );
		if ( count( array_intersect( $required_args, array_keys( $step_args ) ) ) !== count( $required_args ) ) {
			$required_args_str = implode( ', ', $required_args );
			_doing_it_wrong( __FUNCTION__, sprintf( 'One or more of the required checkout step arguments (%s) were not provided. Skipping step.%s', $required_args_str, ( array_key_exists( 'step_id', $step_args ) ? sprintf( ' Step id `%s`.', $step_args['step_id'] ) : '' ) ), '3.0.0' );
			return false;
		}

		// Allow developers to change args for checkout steps at registration
		/**
		 * Filters the register checkout step args.
		 *
		 * @since 1.2.0
		 *
		 * @param array $step_args Checkout step arguments.
		 */
		$step_args = apply_filters( 'fc_register_checkout_step_args', $step_args );

		// Sanitize step id after applying filters to ensure it is safe to use
		$step_args[ 'step_id' ] = sanitize_title( $step_args[ 'step_id' ] );
		$step_id = $step_args[ 'step_id' ];

		// Sanitize "next step" button classes
		$step_args[ 'next_step_button_classes' ] = array_key_exists( 'next_step_button_classes', $step_args ) && is_array( $step_args[ 'next_step_button_classes' ] ) ? $step_args[ 'next_step_button_classes' ] : array();
		foreach ( $step_args[ 'next_step_button_classes' ] as $key => $class ) {
			$step_args[ 'next_step_button_classes' ][ $key ] = sanitize_html_class( $class );
		}

		// Check for duplicate step_id
		if ( $this->is_checkout_step_registered( $step_id ) ) {
			_doing_it_wrong( __FUNCTION__, sprintf( 'A checkout step with `step_id = %s` already exists. Skipping step.', $step_id ), '3.0.0' );
			return false;
		}

		// Add step to the list
		$_checkout_steps = $this->get_registered_checkout_steps();
		$_checkout_steps[] = $step_args;

		// Sort steps based on priority.
		uasort( $_checkout_steps, array( $this, 'checkout_step_priority_uasort_comparison' ) );
		$_checkout_steps = array_values( $_checkout_steps );

		// Update registered checkout steps
		$this->registered_checkout_steps = $_checkout_steps;

		return true;
	}

	/**
	 * Unregister a checkout step.
	 *
	 * @param   string  $step_id  ID of the checkout step.
	 *
	 * @return  boolean           `true` if the step was successfully unregistered, `false` otherwise.
	 */
	public function unregister_checkout_step( $step_id ) {
		// Bail if checkout step is not registered
		if ( ! $this->is_checkout_step_registered( $step_id ) ) { return false; }

		// Get registered steps
		$_checkout_steps = $this->get_registered_checkout_steps();

		// Look for a step with the same id and get the step index
		$step_index = false;
		foreach ( $_checkout_steps as $key => $step_args ) {
			if ( $step_args[ 'step_id' ] == sanitize_title( $step_id ) ) {
				$step_index = $key;
				break;
			}
		}

		// Bail if step index not found
		if ( false === $step_index ) { return false; }

		// Remove step from the registered steps
		unset( $_checkout_steps[ $step_index ] );

		// Sort steps based on priority.
		uasort( $_checkout_steps, array( $this, 'checkout_step_priority_uasort_comparison' ) );
		$_checkout_steps = array_values( $_checkout_steps );

		// Update registered checkout steps
		$this->registered_checkout_steps = $_checkout_steps;

		return true;
	}



	/**
	 * Check if a checkout substep is registered the `substep_id` for the step.
	 *
	 * @param   string  $substep_id   ID of the checkout substep.
	 * @param   string  $step_id      ID of the checkout step.
	 *
	 * @return  boolean               `true` if a checkout step is registered with the `step_id`, `false` otherwise.
	 */
	public function is_checkout_substep_registered( $substep_id, $step_id = false ) {
		// Maybe check for the substep id registered to any step if step id is not provided
		if ( false === $step_id ) {
			return false !== $this->get_registered_checkout_substep( $substep_id );
		}

		// Get substeps for the step
		$substeps = $this->get_registered_checkout_substeps( $step_id );

		// Bail if no substeps are registered
		if ( false === $substeps || empty( $substeps ) ) { return false; }

		// Look for a step with the same id
		foreach ( $substeps as $substep_args ) {
			if ( $substep_args[ 'substep_id' ] == sanitize_title( $substep_id ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get the registered checkout substeps of the step to be rendered. Should only be used after the action `init` has been fired.
	 * 
	 * @param   string  $step_id   ID of the checkout step.
	 * @param   string  $context   Context in which the function is running. Defaults to `checkout`.
	 *
	 * @return  array              An array of the registered checkout substeps to be rendered. For more details of what is expected see the documentation of the private property `$checkout_steps` of this class.
	 */
	public function get_checkout_substeps( $step_id, $context = 'checkout' ) {
		// Try to return value from cache
		$cache_handle = 'checkout_substeps_to_render_' . $step_id;
		if ( array_key_exists( $cache_handle, $this->cached_values ) ) {
			// Return value from cache
			return $this->cached_values[ $cache_handle ];
		}

		// Get registered steps
		$substeps = $this->get_registered_checkout_substeps( $step_id );

		// Bail if no substeps are registered
		if ( false === $substeps || empty( $substeps ) ) { return false; }

		// Iterate all substeps and check if they should be rendered
		foreach ( $substeps as $substep_index => $substep_args ) {
			// Maybe remove the substep from the list
			// if it has a render condition callback and it returns `false`.
			if ( array_key_exists( 'render_condition_callback', $substep_args ) && ( ! is_callable( $substep_args[ 'render_condition_callback' ] ) || ! call_user_func( $substep_args[ 'render_condition_callback' ] ) ) ) {
				unset( $substeps[ $substep_index ] );
			}
		}

		// Reassign the substeps indexes based on the substeps position in the array
		$substeps = array_values( $substeps );

		// Set cache
		if ( count( $substeps ) > 0 && ( did_action( 'wp' ) || doing_action( 'wp' ) ) ) {
			$this->cached_values[ $cache_handle ] = $substeps;
		}

		return $substeps;
	}



	/**
	 * Get the registered substeps for a checkout step.
	 * 
	 * @param   string  $step_id        ID of the checkout step.
	 *
	 * @return  array                   An array of the registered checkout steps. For more details of what is expected see the documentation of the private property `$checkout_steps` of this class.
	 */
	public function get_registered_checkout_substeps( $step_id ) {
		// Bail if checkout step is not registered
		if ( ! $this->is_checkout_step_registered( $step_id ) ) { return false; }

		// Look for a step with the same id and get the step index
		$step_index = false;
		foreach ( $this->get_registered_checkout_steps() as $key => $step_args ) {
			if ( $step_args[ 'step_id' ] == sanitize_title( $step_id ) ) {
				$step_index = $key;
				break;
			}
		}

		// Bail if step index not found
		if ( false === $step_index ) { return false; }

		// Bail if substeps is not present or not an array, , returning as an empty array.
		if ( ! array_key_exists( 'substeps', $this->registered_checkout_steps[ $step_index ] ) || ! is_array( $this->registered_checkout_steps[ $step_index ][ 'substeps' ] ) ) { return array(); }

		// Get substeps of the step
		$substeps = $this->registered_checkout_steps[ $step_index ][ 'substeps' ];

		return $substeps;
	}

	/**
	 * Register a new substep for the checkout step.
	 *
	 * @param   string  $step_id        ID of the checkout step.
	 * @param   array   $substep_args   Arguments of the checkout substep. For more details of what is expected see the documentation of the property `$checkout_steps` of this class.
	 *
	 * @return  boolean                 `true` if the substep was successfully registered, `false` otherwise. See the PHP log files to troubleshoot the error.
	 */
	public function register_checkout_substep( $step_id, $substep_args ) {
		// Bail if checkout step is not registered
		if ( ! $this->is_checkout_step_registered( $step_id ) ) { return false; }

		// Look for a step with the same id and get the step index
		$step_index = false;
		foreach ( $this->get_registered_checkout_steps() as $key => $step_args ) {
			if ( $step_args[ 'step_id' ] == sanitize_title( $step_id ) ) {
				$step_index = $key;
				break;
			}
		}

		// Bail if step index not found
		if ( false === $step_index ) { return false; }

		// Check for required substep arguments
		$required_args = array( 'substep_id', 'priority', 'render_fields_callback', 'render_review_text_callback' );
		if ( count( array_intersect( $required_args, array_keys( $substep_args ) ) ) !== count( $required_args ) ) {
			$required_args_str = implode( ', ', $required_args );
			_doing_it_wrong( __FUNCTION__, sprintf( 'One or more of the required checkout substep arguments (%s) were not provided. Skipping substep.%s', $required_args_str, ( array_key_exists( 'substep_id', $substep_args ) ? sprintf( ' Substep id `%s`.', $substep_args['substep_id'] ) : '' ) ), '3.0.0' );
			return false;
		}

		// Allow developers to change args for checkout steps at registration
		/**
		 * Filters the register checkout substep args.
		 *
		 * @since 4.0.0
		 *
		 * @param array  $substep_args Substep args.
		 * @param string $step_id      Checkout step ID.
		 */
		$substep_args = apply_filters( 'fc_register_checkout_substep_args', $substep_args, $step_id );

		// Sanitize substep id
		$substep_args[ 'substep_id' ] = sanitize_title( $substep_args[ 'substep_id' ] );
		$substep_id = $substep_args[ 'substep_id' ];

		// Check for duplicate substep_id
		if ( $this->is_checkout_substep_registered( $substep_id ) ) {
			_doing_it_wrong( __FUNCTION__, sprintf( 'A checkout substep with `substep_id = %s` already exists for the step %s. Skipping substep.', $substep_id, $step_id ), '3.0.0' );
			return false;
		}

		// Get list of substeps already registered
		$_substeps = $this->get_registered_checkout_substeps( $step_id );
		$_substeps = is_array( $_substeps ) ? $_substeps : array();

		// Add substep to the list
		$_substeps[] = $substep_args;

		// Sort steps based on priority.
		uasort( $_substeps, array( $this, 'checkout_step_priority_uasort_comparison' ) );
		$_substeps = array_values( $_substeps );

		// Update registered checkout steps
		$this->registered_checkout_steps[ $step_index ][ 'substeps' ] = $_substeps;

		return true;
	}

	/**
	 * Unregister a substep of the checkout step.
	 *
	 * @param   string  $substep_id  ID of the checkout substep.
	 *
	 * @return  boolean           `true` if the substep was successfully unregistered, `false` otherwise.
	 */
	public function unregister_checkout_substep( $substep_id ) {
		// Bail if checkout substep is not registered
		if ( ! $this->is_checkout_substep_registered( $substep_id ) ) { return false; }

		// Get the step id for the substep
		$step_id = $this->get_step_id_for_registered_substep( $substep_id );

		// Bail if step id was not found
		if ( false === $step_id ) { return false; }

		// Look for a step with the same id and get the step index
		$step_index = false;
		foreach ( $this->get_registered_checkout_steps() as $key => $step_args ) {
			if ( $step_args[ 'step_id' ] == sanitize_title( $step_id ) ) {
				$step_index = $key;
				break;
			}
		}

		// Bail if step index not found
		if ( false === $step_index ) { return false; }

		// Get substeps of the step
		$_substeps = $this->get_registered_checkout_substeps( $step_id );

		// Look for a substep with the same id within the step and get the substep index.
		$substep_index = false;
		foreach ( $_substeps as $key => $substep_args ) {
			if ( $substep_args[ 'substep_id' ] == sanitize_title( $substep_id ) ) {
				$substep_index = $key;
				break;
			}
		}

		// Bail if substep index not found
		if ( false === $substep_index ) { return false; }

		// Remove step from the registered steps
		unset( $_substeps[ $substep_index ] );

		// Sort steps based on priority.
		uasort( $_substeps, array( $this, 'checkout_step_priority_uasort_comparison' ) );
		$_substeps = array_values( $_substeps );

		// Update registered substeps for the step
		$this->registered_checkout_steps[ $step_index ][ 'substeps' ] = $_substeps;

		return true;
	}

	/**
	 * Get the registered substep arguments from the substep registed to any checkout step.
	 *
	 * @param   string       $substep_id   ID of the checkout substep.
	 *
	 * @return  array|bool                 Array with arguments of the substep, or `false` if the substep was not found.
	 */
	public function get_registered_checkout_substep( $substep_id ) {
		// Get registered steps
		$_checkout_steps = $this->get_registered_checkout_steps();

		// Iterate all steps
		foreach ( $_checkout_steps as $step_args ) {
			// Get substeps
			$substeps = array_key_exists( 'substeps', $step_args ) ? $step_args[ 'substeps' ] : false;

			// Maybe skip if no substeps are registered
			if ( false === $substeps || empty( $substeps ) ) { continue; }

			// Look for a substep with the same id
			foreach ( $substeps as $substep_args ) {
				// Skip if substep id does not match
				if ( $substep_args[ 'substep_id' ] != sanitize_title( $substep_id ) ) { continue; }

				// Return substep args
				return $substep_args;
			}
		}

		// Return false if substep was not found
		return false;
	}

	/**
	 * Check if a checkout substep is registered the `substep_id` for the step.
	 *
	 * @param   string  $substep_id   ID of the checkout substep.
	 *
	 * @return  boolean               `true` if a checkout step is registered with the `step_id`, `false` otherwise.
	 */
	public function get_step_id_for_registered_substep( $substep_id ) {
		// Get registered steps
		$_checkout_steps = $this->get_registered_checkout_steps();

		// Iterate all steps
		foreach ( $_checkout_steps as $step_args ) {
			// Get substeps
			$substeps = array_key_exists( 'substeps', $step_args ) ? $step_args[ 'substeps' ] : false;

			// Maybe skip if no substeps are registered
			if ( false === $substeps || empty( $substeps ) ) { continue; }

			// Look for a substep with the same id
			foreach ( $substeps as $substep_args ) {
				// Skip if substep id does not match
				// Intentionally use loose comparison.
				if ( $substep_args[ 'substep_id' ] != sanitize_title( $substep_id ) ) { continue; }

				// Return substep args
				return $step_args[ 'step_id' ];
			}
		}

		// Return false if substep was not found
		return false;
	}

	/**
	 * Update the arguments for a registered substep, and move the substep from one step to another when the `new_step_id` is provided.
	 *
	 * @param   string  $substep_id                ID of the checkout substep to be moved.
	 * @param   array   $additional_substep_args   Additional arguments to be merged with the substep arguments. This can be used to change the priority or other arguments of the substep.
	 * @param   string  $new_step_id               ID of the checkout step where to move the substep to. Optional.
	 *
	 * @return  boolean                            `true` if the substep was successfully updated, `false` otherwise.
	 */
	public function update_checkout_substep( $substep_id, $additional_substep_args = null, $new_step_id = null ) {
		// Bail if checkout substep is not registered
		if ( ! $this->is_checkout_substep_registered( $substep_id ) ) { return false; }

		// Get the step id for the substep
		$previous_step_id = $this->get_step_id_for_registered_substep( $substep_id );

		// Bail if step id was not found
		if ( false === $previous_step_id ) { return false; }

		// Initialize variables
		$additional_substep_args = is_array( $additional_substep_args ) ? $additional_substep_args : array();
		$new_step_id = null === $new_step_id ? $previous_step_id : $new_step_id;

		// Get step index for the previous step
		$previous_step_index = false;
		foreach ( $this->get_registered_checkout_steps() as $step_index => $step_args ) {
			// Skip if step id does not match
			// Intentionally use loose comparison.
			if ( $step_args[ 'step_id' ] != sanitize_title( $previous_step_id ) ) { continue; }

			// Get step index
			$previous_step_index = $step_index;
			break;
		}

		// Get step index for the previous step
		$new_step_index = false;
		foreach ( $this->get_registered_checkout_steps() as $step_index => $step_args ) {
			// Skip if step id does not match
			// Intentionally use loose comparison.
			if ( $step_args[ 'step_id' ] != sanitize_title( $new_step_id ) ) { continue; }

			// Get step index
			$new_step_index = $step_index;
			break;
		}

		// Bail if step index not found
		if ( false === $previous_step_index || false === $new_step_index ) { return false; }

		// Get substeps of the previous step
		$_previous_substeps = $this->get_registered_checkout_substeps( $previous_step_id );

		// Look for a substep with the same id within the step and get the substep index.
		$previous_substep_index = false;
		foreach ( $_previous_substeps as $substep_index => $substep_args ) {
			// Skip if substep id does not match
			// Intentionally use loose comparison.
			if ( $substep_args[ 'substep_id' ] != sanitize_title( $substep_id ) ) { continue; }

			// Get substep index
			$previous_substep_index = $substep_index;
			break;
		}

		// Bail if substep index not found
		if ( false === $previous_substep_index ) { return false; }

		// Get substeps of the new step
		$_new_substeps = $this->get_registered_checkout_substeps( $new_step_id );

		// Get substep args and merge additional args
		$_new_substep_args = $_previous_substeps[ $previous_substep_index ];
		$_new_substep_args = is_array( $additional_substep_args ) ? array_merge( $_new_substep_args, $additional_substep_args ) : $_new_substep_args;

		// Maybe add substep to the new step
		if ( $previous_step_id !== $new_step_id ) {
			$_new_substeps[] = $_new_substep_args;
		}
		// Update existing substep
		else {
			$_new_substeps[ $previous_substep_index ] = $_new_substep_args;
		}

		// Sort steps based on priority.
		uasort( $_new_substeps, array( $this, 'checkout_step_priority_uasort_comparison' ) );
		$_new_substeps = array_values( $_new_substeps );

		// Update registered substeps for the new step
		$this->registered_checkout_steps[ $new_step_index ][ 'substeps' ] = $_new_substeps;

		// Maybe update previous step substeps
		if ( $previous_step_index !== $new_step_index ) {
			// Remove substep from the previous step
			unset( $_previous_substeps[ $substep_index ] );

			// Sort steps based on priority.
			uasort( $_previous_substeps, array( $this, 'checkout_step_priority_uasort_comparison' ) );
			$_previous_substeps = array_values( $_previous_substeps );

			// Update registered substeps for the previous step
			$this->registered_checkout_steps[ $previous_step_index ][ 'substeps' ] = $_previous_substeps;
		}

		return true;
	}



	/**
	 * Register the default checkout steps supported by this plugin.
	 */
	public function register_default_checkout_steps() {
		// Bail if has already registered steps
		if ( count( $this->registered_checkout_steps ) > 0 ) { return; }

		//
		// STEPS
		//

		// CONTACT
		$step_id_contact = 'contact';
		$this->register_checkout_step( array(
			'step_id' => $step_id_contact,
			'step_title' => _x( 'Contact', 'Checkout step title', 'fluid-checkout' ),
			'proceed_to_step_button_label' => __( 'Proceed to contact', 'fluid-checkout' ),
			'priority' => 10,
		) );

		// SHIPPING
		// Always register and render the shipping step so AJAX cart updates can show or hide it
		// via `data-step-visible` / `data-substep-visible` without a full page reload.
		$step_id_shipping = 'shipping';
		$this->register_checkout_step( array(
			'step_id' => $step_id_shipping,
			'step_title' => _x( 'Shipping', 'Checkout step title', 'fluid-checkout' ),
			'proceed_to_step_button_label' => __( 'Proceed to shipping', 'fluid-checkout' ),
			'priority' => 20,
		) );

		// BILLING
		$step_id_billing = 'billing';
		$this->register_checkout_step( array(
			'step_id' => $step_id_billing,
			'step_title' => _x( 'Billing', 'Checkout step title', 'fluid-checkout' ),
			'proceed_to_step_button_label' => __( 'Proceed to billing', 'fluid-checkout' ),
			'priority' => $this->get_billing_step_hook_priority(),
		) );

		// PAYMENT
		$step_id_payment = 'payment';
		$this->register_checkout_step( array(
			'step_id' => $step_id_payment,
			'step_title' => _x( 'Payment', 'Checkout step title', 'fluid-checkout' ),
			'proceed_to_step_button_label' => __( 'Proceed to payment', 'fluid-checkout' ),
			'priority' => 100,
		) );

		//
		// SUBSTEPS
		//

		// CONTACT SUBSTEP
		$this->register_checkout_substep( $step_id_contact, array(
			'substep_id' => 'contact',
			'substep_title' => __( 'Contact', 'fluid-checkout' ),
			'priority' => 20,
			'render_fields_callback' => array( $this, 'output_substep_contact_fields' ),
			'render_review_text_callback' => array( $this, 'output_substep_text_contact' ),
			'is_complete_callback' => array( $this, 'is_substep_complete_contact' ),
		) );

		// SHIPPING ADDRESS SUBSTEP
		$this->register_checkout_substep( $step_id_shipping, array(
			'substep_id' => 'shipping_address',
			'substep_title' => __( 'Shipping address', 'fluid-checkout' ),
			'priority' => $this->get_shipping_address_hook_priority(),
			'render_fields_callback' => array( $this, 'output_substep_shipping_address_fields' ),
			'render_review_text_callback' => array( $this, 'output_substep_text_shipping_address' ),
			'is_complete_callback' => array( $this, 'is_substep_complete_shipping_address' ),
		) );

		// SHIPPING METHODS SUBSTEP
		$this->register_checkout_substep( $step_id_shipping, array(
			'substep_id' => 'shipping_method',
			'substep_title' => __( 'Shipping method', 'fluid-checkout' ),
			'priority' => $this->get_shipping_methods_hook_priority(),
			'render_fields_callback' => array( $this, 'output_shipping_methods_available' ),
			'render_review_text_callback' => array( $this, 'output_substep_text_shipping_method' ),
			'is_complete_callback' => array( $this, 'is_substep_complete_shipping_method' ),
		) );

		// ORDER NOTES
		$this->register_checkout_substep( $step_id_shipping, array(
			'substep_id' => 'order_notes',
			'substep_title' => __( 'Additional notes', 'fluid-checkout' ),
			'priority' => 100,
			'render_fields_callback' => array( $this, 'output_additional_fields' ),
			'render_review_text_callback' => array( $this, 'output_substep_text_order_notes' ),
			'render_condition_callback' => array( $this, 'should_render_substep_order_notes' ),
			'is_complete_callback' => array( $this, 'is_substep_complete_order_notes' ),
		) );

		// BILLING ADDRESS SUBSTEP
		$billing_substep_position_args = $this->get_billing_address_substep_position_args();
		$billing_substep_step_id = $billing_substep_position_args[ 'step_id' ];
		$billing_substep_priority = $billing_substep_position_args[ 'priority' ];
		$this->register_checkout_substep( $billing_substep_step_id, array(
			'substep_id' => 'billing_address',
			'substep_title' => __( 'Billing address', 'fluid-checkout' ),
			'priority' => $billing_substep_priority,
			'render_fields_callback' => array( $this, 'output_substep_billing_address_fields' ),
			'render_review_text_callback' => array( $this, 'output_substep_text_billing_address' ),
			'is_complete_callback' => array( $this, 'is_substep_complete_billing_address' ),
		) );

		// PAYMENT SUBSTEP
		$this->register_checkout_substep( $step_id_payment, array(
			'substep_id' => 'payment',
			'substep_title' => __( 'Payment method', 'fluid-checkout' ),
			'priority' => 80,
			'render_fields_callback' => array( $this, 'output_substep_payment_fields' ),
			'render_review_text_callback' => array( $this, 'output_substep_text_payment_method' ),
			// Payment step is only complete when the order has been placed and the payment has been accepted,
			// during the checkout process it will always be considered 'incomplete'.
			'is_complete_callback' => '__return_false',
		) );

		/**
		 * Fires when checkout steps are registered so other plugins can add or change steps.
		 *
		 * Trigger action to let plugins add or modify checkout steps.
		 *
		 * @since 1.4.0
		 */
		do_action( 'fc_register_steps' );
	}



	/**
	 * Get the title of the checkout step.
	 * 
	 * @param  string  $step_id   Checkout step id.
	 * @param  string  $context   Context in which the function is running. Defaults to `checkout`.
	 * 
	 * @return  string|bool       The step title, or `false` if the step is not registered.
	 */
	public function get_step_title( $step_id, $context = 'checkout' ) {
		// Initialize variables
		$step_title = false;

		// Get step entry
		$step_entry = $this->get_checkout_step( $step_id, $context );

		// Bail if step was not found
		if ( ! $step_entry || empty( $step_entry ) ) { return $step_title; }

		// Get step index and args
		$step_index = array_keys( $step_entry )[ 0 ];
		$step_args = $step_entry[ $step_index ];

		// Get step title and apply filters
		$step_title = $step_args[ 'step_title' ];
		/**
		 * Filters the title of a checkout step.
		 *
		 * The dynamic portion of the hook name, `$step_id`, refers to the checkout step ID.
		 * Additional hook names are created for steps registered by other plugins.
		 * Possible hook names include:
		 *
		 * - `fc_step_title_contact`
		 * - `fc_step_title_shipping`
		 * - `fc_step_title_billing`
		 * - `fc_step_title_payment`
		 *
		 * @since 1.2.0
		 *
		 * @param string $step_title Checkout step title.
		 * @param string $context    Context in which the hook runs. Default `checkout`.
		 */
		$step_title = apply_filters( "fc_step_title_{$step_id}", $step_title, $context );

		return $step_title;
	}

	/**
	 * Output the contents of each registered checkout step.
	 */
	public function output_checkout_steps() {
		// Intialize variables
		$context = 'checkout';

		// Iterate checkout steps
		foreach ( $this->get_checkout_steps( $context ) as $step_index => $step_args ) {
			// Get step id
			$step_id = $step_args[ 'step_id' ];

			// Get step substeps to be rendered
			$substeps = $this->get_checkout_substeps( $step_id, $context );

			// Maybe skip if there are no substeps to be rendered
			if ( 'payment' !== $step_id && ( ! is_array( $substeps ) || count( $substeps ) < 1 ) ) { continue; }

			// Maybe set payment step substeps as an empty array if it has no substeps registered
			if ( 'payment' === $step_id && ( ! is_array( $substeps ) || count( $substeps ) < 1 ) ) {
				$substeps = array();
			}

			// Output the step start tag
			$this->output_step_start_tag( $step_args, $step_index, $context );

			// Get first and last visible substep ids for this step
			$visible_substep_ids = $this->get_visible_substep_ids_for_output( $step_id, $context );
			$first_visible_substep_id = count( $visible_substep_ids ) > 0 ? $visible_substep_ids[ 0 ] : null;
			$last_visible_substep_id = count( $visible_substep_ids ) > 0 ? $visible_substep_ids[ count( $visible_substep_ids ) - 1 ] : null;

			// Iterate substeps
			foreach ( $substeps as $substep_index => $substep_args ) {
				// Maybe skip if render fields callback is not callable
				$render_fields_callback = array_key_exists( 'render_fields_callback', $substep_args ) ? $substep_args[ 'render_fields_callback' ] : null;
				if ( ! $render_fields_callback || ! is_callable( $render_fields_callback ) ) { continue; }

				// Get review text callback
				$render_review_text_callback = array_key_exists( 'render_review_text_callback', $substep_args ) ? $substep_args[ 'render_review_text_callback' ] : null;

				// Get substep variables
				$substep_id = $substep_args[ 'substep_id' ];
				$additional_attributes = array_key_exists( 'additional_attributes', $substep_args ) ? $substep_args[ 'additional_attributes' ] : array();

				// Maybe add attribute for first visible substep
				if ( $substep_id === $first_visible_substep_id ) {
					$additional_attributes[ 'data-substep-first' ] = true;
				}

				// Maybe add attribute for last visible substep
				if ( $substep_id === $last_visible_substep_id ) {
					$additional_attributes[ 'data-substep-last' ] = true;
				}

				// Output the substep start tag
				$this->output_substep_start_tag( $step_id, $substep_id, $additional_attributes, $context );

				// Output the substep fields
				$this->output_substep_fields_start_tag( $step_id, $substep_id, $context );
				call_user_func( $render_fields_callback, $step_id, $substep_id, $context );
				$this->output_substep_fields_end_tag( $step_id, $substep_id, $context );

				// Only output substep text format for multi-step checkout layout
				if ( $this->is_checkout_layout_multistep() && is_callable( $render_review_text_callback ) ) {
					$this->output_substep_text_start_tag( $step_id, $substep_id, $context );
					call_user_func( $render_review_text_callback, $step_id, $substep_id, $context );
					$this->output_substep_text_end_tag( $step_id, $substep_id, $context );
				}

				// Output the substep end tag
				$this->output_substep_end_tag( $step_id, $substep_id, true, $context );
			}

			// Output the step end tag
			$this->output_step_end_tag( $step_args, $step_index, $context );
		}
	}



	/**
	 * Add phone field replacement to localisation addresses formats.
	 *
	 * @param  array  $formats  Default localisation formats.
	 */
	public function add_phone_localisation_address_formats( $formats ) {
		// Bail if should not display phone in formatted addresses
		/**
		 * Filters whether the phone number is added to formatted address formats.
		 *
		 * @since 1.5.0
		 *
		 * @param string $value Value to filter. Default `yes`.
		 */
		if ( 'yes' !== apply_filters( 'fc_add_phone_localisation_formats', 'yes' ) ) { return $formats; }

		foreach ( $formats as $locale => $format) {
			$formats[ $locale ] = $format . "{phone}";
		}

		return $formats;
	}

	/**
	 * Add phone field replacement to localisation addresses formats.
	 *
	 * @param  array  $formats  Default localisation formats.
	 */
	public function maybe_add_phone_localisation_address_formats( $formats ) {
		// Bail if viewing order confirmation or order pay page
		if ( function_exists( 'is_order_received_page' ) && ( is_order_received_page() || is_view_order_page() || is_checkout_pay_page() ) ) { return $formats; }

		// Add phone field replacement to formatted addresses
		$formats = $this->add_phone_localisation_address_formats( $formats );

		return $formats;
	}

	/**
	 * Add phone field replacement to formatted addresses.
	 *
	 * @param   array  $replacements  Formatted address replacements.
	 * @param   array  $args          The address formatting arguments.
	 */
	public function add_phone_formatted_address_replacements( $replacements, $args ) {
		// Maybe set as empty if should not display phone in formatted addresses
		// then bail
		/**
		 * Filters whether the phone number is added to formatted address formats.
		 *
		 * @since 1.5.0
		 *
		 * @param string $value Value to filter. Default `yes`.
		 */
		if ( 'yes' !== apply_filters( 'fc_add_phone_localisation_formats', 'yes' ) ) {
			$replacements['{phone}'] = '';
			return $replacements;
		}

		// Otherwise, set replacement with the actual phone number
		$replacements['{phone}'] = isset( $args['phone'] ) ? "\n" . $args['phone'] : '';

		return $replacements;
	}

	/**
	 * Maybe skip adding phone to formatted addresses for certain pages.
	 *
	 * @param   bool  $should_add   Whether to add phone to formatted addresses.
	 */
	public function maybe_skip_adding_phone_to_formatted( $should_add ) {
		// Maybe set to skip for admin pages
		// But still add it to emails
		if ( is_admin() && ! did_action( 'woocommerce_email_header' ) ) {
			$should_add = 'no';
		}

		// Maybe set to skip if viewing order confirmation or order pay page
		if ( function_exists( 'is_order_received_page' ) && ( is_order_received_page() || is_view_order_page() || is_checkout_pay_page() ) ) {
			$should_add = 'no';
		}

		return $should_add;
	}




	/**
	 * Checkout Progress Bar
	 */



	/**
	 * Get the progress bar style.
	 *
	 * @return  string  The progress bar style.
	 */
	public function get_progress_bar_style() {
		// Get progress bar style
		/**
		 * Filters the progress bar style slug.
		 *
		 * @since 4.1.0
		 *
		 * @param string $progress_bar_style Progress bar style slug. `bars` or `breadcrumbs`.
		 */
		$progress_bar_style = apply_filters( 'fc_checkout_progress_bar_style', FluidCheckout_Settings::instance()->get_option( 'fc_checkout_progress_bar_style' ) );
		
		// Validate, and revert to default if not valid
		if ( ! in_array( $progress_bar_style, array( 'bars', 'breadcrumbs' ) ) ) {
			$progress_bar_style = FluidCheckout_Settings::instance()->get_option_default( 'fc_checkout_progress_bar_style' );
		}

		return $progress_bar_style;
	}

	/**
	 * Output the checkout progress bar.
	 * 
	 * @param  string  $context   Context in which the function is running. Defaults to `checkout`.
	 */
	public function output_checkout_progress_bar( $context = 'checkout' ) {
		// Bail if progress bar not enabled
		if ( 'yes' !== FluidCheckout_Settings::instance()->get_option( 'fc_enable_checkout_progress_bar' ) ) { return; }

		// Bail if not multi-step checkout layout
		if ( ! $this->is_checkout_layout_multistep() ) { return; }

		// Bail if user must log in before checkout
		if ( ! WC()->checkout()->is_registration_enabled() && WC()->checkout()->is_registration_required() && ! is_user_logged_in() ) { return; }

		// Get checkout steps to be rendered
		$_checkout_steps = $this->get_checkout_steps( $context );

		// Get step count, excluding steps with no visible substeps
		$steps_count = 0;
		foreach ( $_checkout_steps as $step_args ) {
			// Skip steps with no visible substeps
			if ( ! $this->has_visible_substeps( $step_args[ 'step_id' ], $context ) ) { continue; }

			$steps_count++;
		}

		// Get checkout current step
		$current_step = $this->get_current_step( $context );

		// Bail if current step is not defined
		if ( false === $current_step ) { return; }

		// Get current step arguments
		$current_step_index = ( array_keys( $current_step )[0] ); // First and only value in the array, the key is preserved from the registered checkout steps list
		$current_step_id = $current_step[ $current_step_index ][ 'step_id' ];

		// Calculate current step number counting only visible steps
		$current_step_number = 0;
		foreach ( $_checkout_steps as $step_index => $step_args ) {
			// Only count steps with visible substeps
			if ( $this->has_visible_substeps( $step_args[ 'step_id' ], $context ) ) {
				$current_step_number++;
			}

			// Break once the current step index has been reached
			if ( $step_index === $current_step_index ) { break; }
		}

		// Get step count html
		/**
		 * Filters the "Step X of Y" HTML in the checkout progress bar.
		 *
		 * @since 1.2.0
		 *
		 * @param string $html            HTML markup.
		 * @param mixed  $_checkout_steps  checkout steps.
		 * @param mixed  $current_step    Current step.
		 */
		$steps_count_label_html = apply_filters(
			'fc_steps_count_html',
			sprintf(
				/* translators: %1$s is replaced with html for "current checkout step number", %2$s is replaced with html for "total number of checkout steps". */
				esc_html( __( 'Step %1$s of %2$s', 'fluid-checkout' ) ),
				'<span class="fc-progress-bar__current-step" data-step-count-current>' . esc_html( $current_step_number ) . '</span>',
				'<span class="fc-progress-bar__total-steps" data-step-count-total>' . esc_html( $steps_count ) . '</span>'
			),
			$_checkout_steps,
			$current_step
		);

		// Attributes
		$progress_bar_attributes = array(
			'class' => 'fc-progress-bar fc-progress-bar--' . $this->get_progress_bar_style(),
			'data-progress-bar' => true,

		);
		$progress_bar_inner_attributes = array(
			'class' => 'fc-progress-bar__inner',
		);

		// Sticky state attributes
		if ( 'yes' === FluidCheckout_Settings::instance()->get_option( 'fc_enable_checkout_sticky_progress_bar' ) ) {
			$progress_bar_attributes = array_merge( $progress_bar_attributes, array(
				'data-sticky-states' => true,
				'data-sticky-relative-to' => '.fc-checkout-header',
				'data-sticky-container' => 'div.woocommerce',
			) );

			$progress_bar_inner_attributes = array_merge( $progress_bar_inner_attributes, array(
				'data-sticky-states-inner' => true,
			) );
		}

		// Filter attributes
		/**
		 * Filters the HTML attributes of the checkout progress bar.
		 *
		 * @since 1.2.0
		 *
		 * @param array $progress_bar_attributes Progress bar attributes.
		 */
		$progress_bar_attributes = apply_filters( 'fc_checkout_progress_bar_attributes', $progress_bar_attributes );
		/**
		 * Filters the HTML attributes of the inner progress bar element.
		 *
		 * @since 1.2.0
		 *
		 * @param array $progress_bar_inner_attributes Progress bar inner attributes.
		 */
		$progress_bar_inner_attributes = apply_filters( 'fc_checkout_progress_bar_inner_attributes', $progress_bar_inner_attributes );

		// Convert attributes to string
		$progress_bar_attributes_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $progress_bar_attributes ), $progress_bar_attributes ) );
		$progress_bar_attributes_inner_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $progress_bar_inner_attributes ), $progress_bar_inner_attributes ) );
		?>
		<div <?php echo $progress_bar_attributes_str; // WPCS: XSS ok. ?>>
			<div <?php echo $progress_bar_attributes_inner_str; // WPCS: XSS ok. ?>>

				<?php
					/**
					 * Filters whether the progress bar shows the current step number.
					 *
					 * @since 4.1.0
					 *
					 * @param bool $enabled Whether the feature is enabled. Default true.
					 */
					if ( true === apply_filters( 'fc_checkout_progress_bar_display_count', true ) ) :
				?>
					<div class="fc-progress-bar__count" data-step-count-text><?php echo $steps_count_label_html; // WPCS: XSS ok. ?></div>
				<?php endif; ?>

				<div class="fc-progress-bar__steps" data-progress-bar data-step-count="<?php echo esc_attr( $steps_count ); ?>">
					<?php
					foreach ( $_checkout_steps as $step_index => $step_args ) :
						$step_id = $step_args[ 'step_id' ];
						$step_is_visible = $this->has_visible_substeps( $step_id, $context );
						$step_bar_classes = array();

						// Handle hidden state
						if ( ! $step_is_visible ) {
							$step_bar_classes[] = 'is-hidden';
						}
						// Handle complete state
						elseif ( $step_index < $current_step_index ) {
							$step_bar_classes[] = 'is-complete';
						}
						// Handle current state
						elseif ( $step_index == $current_step_index ) {
							$step_bar_classes[] = 'is-current';
						}

						// Convert classes to string for HTML attribute
						$step_bar_class_str = implode( ' ', $step_bar_classes );

						// Get step title
						$step_title = $this->get_step_title( $step_id );
						/**
						 * Filters the progress bar label of a checkout step.
						 *
						 * The dynamic portion of the hook name, `$step_id`, refers to the checkout step ID.
						 * Additional hook names are created for steps registered by other plugins.
						 * Possible hook names include:
						 *
						 * - `fc_progress_bar_step_title_contact`
						 * - `fc_progress_bar_step_title_shipping`
						 * - `fc_progress_bar_step_title_billing`
						 * - `fc_progress_bar_step_title_payment`
						 *
						 * @since 4.1.0
						 *
						 * @param string $step_title Checkout step title.
						 * @param string $step_id    Checkout step ID.
						 * @param array  $step_args  Checkout step arguments.
						 * @param int    $step_index Zero-based position of the step.
						 * @param string $context    Context in which the hook runs. Default `checkout`.
						 */
						$step_title = apply_filters( "fc_progress_bar_step_title_{$step_id}", $step_title, $step_id, $step_args, $step_index, $context );

						// Get step visible attribute
						$step_visible_attr = $step_is_visible ? ' data-step-visible="yes"' : ' data-step-visible="no"';

						// Get step number
						$step_number = $step_index + 1; // Intentionally add 1 to the step index to get the step number, even though some steps might be hidden
						?>
						<span class="fc-progress-bar__step <?php echo esc_attr( $step_bar_class_str ); ?>" data-step-id="<?php echo esc_attr( $step_args[ 'step_id' ] ); ?>" data-step-index="<?php echo esc_attr( $step_index ); ?>" data-step-number="<?php echo esc_attr( $step_number ); ?>"<?php echo $step_visible_attr; // WPCS: XSS ok. ?>><?php echo esc_html( $step_title ); ?></span>
					<?php
					endforeach;
					?>
				</div>

			</div>
		</div>
		<?php
	}

	/**
	 * Maybe add empty progress bar fragment if cart expired.
	 *
	 * @param   array  $fragments  Checkout fragments.
	 */
	public function maybe_remove_progress_bar_if_cart_expired ( $fragments ) {
		// Add empty progress bar fragment if cart expired
		if ( WC()->cart->is_empty() && ! is_customize_preview() && apply_filters( 'woocommerce_checkout_update_order_review_expired', true ) ) {
			$fragments['.fc-progress-bar'] = '';
		}

		return $fragments;
	}



	/**
	 * Output checkout step start tag.
	 *
	 * @param   array   $step_args   Arguments of the checkout step. For more details of what is expected see the documentation of the property `$checkout_steps` of this class.
	 * @param   array   $step_index  Position of the checkout step in the steps order, uses zero-based index,`0` is the first step.
	 * @param   string  $context     Context in which the step is being output for. Defaults to `checkout`.
	 */
	public function output_step_start_tag( $step_args, $step_index, $context = 'checkout' ) {
		// Get step variables
		$step_id = $step_args[ 'step_id' ];
		$step_title = $this->get_step_title( $step_id, $context );
		$step_title_element_id = 'fc-step__title--' . $step_args[ 'step_id' ];

		// Define step attributes
		$step_attributes = array(
			'class' => 'fc-checkout-step',
			'data-step-id' => ! empty( $step_id ) && $step_id != null ? $step_id : '',
			'data-step-label' => $step_title,
			'data-step-proceed-label' => $this->get_proceed_to_next_step_button_label( $step_id, $context ),
			'aria-label' => $step_title,
			'data-step-index' => $step_index,
			'data-step-complete' => $this->is_step_complete( $step_id, $context ),
			'data-step-current' => $this->is_current_step( $step_id, $context ),
			'data-prev-step-complete' => $this->is_prev_step_complete( $step_id, $context ),
			'data-next-step-complete' => $this->is_next_step_complete( $step_id, $context ),
		);

		// Maybe add attribute for first visible step
		$first_visible_step = $this->get_first_visible_step( $context );
		if ( false !== $first_visible_step ) {
			$first_visible_step_index = array_keys( $first_visible_step )[ 0 ];
			$first_visible_step_id = $first_visible_step[ $first_visible_step_index ][ 'step_id' ];
			if ( $step_id === $first_visible_step_id ) {
				$step_attributes[ 'data-step-first' ] = true;
			}
		}

		// Maybe add attribute for last visible step
		$last_visible_step = $this->get_last_visible_step( $context );
		if ( false !== $last_visible_step ) {
			$last_visible_step_index = array_keys( $last_visible_step )[0];
			$last_visible_step_id = $last_visible_step[ $last_visible_step_index ][ 'step_id' ];
			if ( $step_id === $last_visible_step_id ) {
				$step_attributes[ 'data-step-last' ] = true;
			}
		}

		// Set step visibility based on substep visibility
		$step_attributes[ 'data-step-visible' ] = $this->has_visible_substeps( $step_id, $context ) ? 'yes' : 'no';

		// Filter step attributes
		/**
		 * Filters the HTML attributes of a checkout step element.
		 *
		 * @since 4.0.0
		 *
		 * @param array  $step_attributes Step attributes.
		 * @param string $step_id         Checkout step ID.
		 * @param int    $step_index      Zero-based position of the step.
		 * @param string $context         Context in which the hook runs. Default `checkout`.
		 */
		$step_attributes = apply_filters( 'fc_checkout_step_attributes', $step_attributes, $step_id, $step_index, $context );

		// Maybe add class for previous step completed
		if ( array_key_exists( 'data-prev-step-complete', $step_attributes ) && true === $step_attributes['data-prev-step-complete'] ) {
			$step_attributes['class'] .= ' fc-checkout-step--prev-step-complete';
		}

		// Maybe add class for next step completed
		if ( array_key_exists( 'data-next-step-complete', $step_attributes ) && true === $step_attributes['data-next-step-complete'] ) {
			$step_attributes['class'] .= ' fc-checkout-step--next-step-complete';
		}
		else {
			$step_attributes['class'] .= ' fc-checkout-step--next-step-incomplete';
		}

		/**
		 * Fires before a checkout step element.
		 *
		 * @since 4.0.0
		 *
		 * @param string $step_id    Checkout step ID.
		 * @param array  $step_args  Checkout step arguments.
		 * @param int    $step_index Zero-based position of the step.
		 * @param string $context    Context in which the hook runs. Default `checkout`.
		 */
		do_action( 'fc_checkout_before_step', $step_id, $step_args, $step_index, $context );

		// Output step start tag and title
		$step_attributes_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $step_attributes ), $step_attributes ) );
		echo '<section ' . $step_attributes_str . '>'; // WPCS: XSS ok.
		echo '<h2 id="' . esc_attr( $step_title_element_id ) . '" class="fc-step__title screen-reader-text">' . wp_kses( $step_title, array( 'span' => array( 'class' => array() ), 'i' => array( 'class' => array() ) ) ) . '</h2>';

		/**
		 * Fires at the start of a checkout step, inside the step element.
		 *
		 * @since 4.0.0
		 *
		 * @param string $step_id    Checkout step ID.
		 * @param array  $step_args  Checkout step arguments.
		 * @param int    $step_index Zero-based position of the step.
		 * @param string $context    Context in which the hook runs. Default `checkout`.
		 */
		do_action( 'fc_checkout_start_step', $step_id, $step_args, $step_index, $context );
	}

	/**
	 * Output checkout step end tag.
	 *
	 * @param   array   $step_args   Arguments of the checkout step. For more details of what is expected see the documentation of the property `$checkout_steps` of this class.
	 * @param   array   $step_index  Position of the checkout step in the steps order, uses zero-based index,`0` is the first step.
	 * @param   string  $context     Context in which the step is being output for. Defaults to `checkout`.
	 */
	public function output_step_end_tag( $step_args, $step_index, $context = 'checkout' ) {
		// Get step id
		$step_id = $step_args[ 'step_id' ];

		/**
		 * Fires at the end of a checkout step, inside the step element.
		 *
		 * @since 4.0.0
		 *
		 * @param string $step_id    Checkout step ID.
		 * @param array  $step_args  Checkout step arguments.
		 * @param int    $step_index Zero-based position of the step.
		 * @param string $context    Context in which the hook runs. Default `checkout`.
		 */
		do_action( 'fc_checkout_end_step', $step_id, $step_args, $step_index, $context );

		// Maybe output the step actions
		if ( $this->is_checkout_layout_multistep() ) :
			// Get last visible step index
			$last_visible_step = $this->get_last_visible_step( $context );
			$last_visible_step_index = false !== $last_visible_step ? array_keys( $last_visible_step )[0] : -1;

			// Maybe output next step button if not on last visible step
			if ( 'checkout' === $context && $step_index !== $last_visible_step_index ) :
				// Get next visible step for the button label
				$next_visible_step = $this->get_next_visible_step( $step_id, $context );
				$next_visible_step_args = is_array( $next_visible_step ) ? $next_visible_step[ array_keys( $next_visible_step )[0] ] : false;
				$next_visible_step_id = is_array( $next_visible_step_args ) ? $next_visible_step_args[ 'step_id' ] : '';

				// Get next step button label for the next visible step
				$button_label = $this->get_proceed_to_next_step_button_label( $next_visible_step_id, $context );

				// Define button attributes
				$button_attributes = array(
					/**
					 * Filters the CSS classes for the next step button.
					 *
					 * @since 1.4.1
					 *
					 * @param array $classes CSS classes.
					 */
					'class' => implode( ' ', array_merge( array( 'fc-step__next-step' ), apply_filters( 'fc_next_step_button_classes', array( 'button' ) ), $step_args[ 'next_step_button_classes' ] ) ),
					'data-step-next' => true,
				);
				$button_attributes_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $button_attributes ), $button_attributes ) );
				?>
				<div class="fc-step__actions">
					<button type="button" <?php echo $button_attributes_str; // WPCS: XSS ok. ?>><?php echo esc_html( $button_label ); ?></button>
				</div>
				<?php
			endif;
		endif;

		// Output the step end tag
		echo '</section>';

		/**
		 * Fires after a checkout step element.
		 *
		 * @since 4.0.0
		 *
		 * @param string $step_id    Checkout step ID.
		 * @param array  $step_args  Checkout step arguments.
		 * @param int    $step_index Zero-based position of the step.
		 * @param string $context    Context in which the hook runs. Default `checkout`.
		 */
		do_action( 'fc_checkout_after_step', $step_id, $step_args, $step_index, $context );
	}



	/**
	 * Get the checkout substep title text.
	 * 
	 * @param   string  $substep_id     Id of the substep.
	 */
	public function get_substep_title( $substep_id ) {
		// Initialize variables
		$substep_title = false;

		// Get step
		$steps = $this->get_registered_checkout_steps();

		// Iterate steps
		foreach ( $steps as $step_index => $step_args ) {
			// Get substeps
			$step_id = $step_args[ 'step_id' ];
			$substeps = $this->get_registered_checkout_substeps( $step_id );

			// Skip if substeps is not an array
			if ( ! is_array( $substeps ) ) { continue; }

			// Iterate substeps
			foreach ( $substeps as $substep_index => $substep_args ) {
				// Check if substep id matches
				if ( $substep_id === $substep_args[ 'substep_id' ] ) {
					$substep_title = $substep_args[ 'substep_title' ];
					break 2;
				}
			}
		}

		// Apply filters
		/**
		 * Filters the title of a checkout substep.
		 *
		 * The dynamic portion of the hook name, `$substep_id`, refers to the checkout substep ID.
		 * Additional hook names are created for substeps registered by other plugins.
		 * Possible hook names include:
		 *
		 * - `fc_substep_title_contact`
		 * - `fc_substep_title_shipping_address`
		 * - `fc_substep_title_shipping_method`
		 * - `fc_substep_title_order_notes`
		 * - `fc_substep_title_billing_address`
		 * - `fc_substep_title_payment`
		 * - `fc_substep_title_coupon_codes`
		 *
		 * @since 1.2.0
		 *
		 * @param string $substep_title Checkout substep title.
		 */
		$substep_title = apply_filters( "fc_substep_title_{$substep_id}", $substep_title );

		return $substep_title;
	}

	/**
	 * Get the checkout substep title html.
	 *
	 * @param   string  $substep_id                 Id of the substep.
	 * @param   string  $deprecated_substep_title   Deprecated parameter, not used anymore.
	 */
	public function get_substep_title_html( $substep_id, $deprecated_substep_title = null ) {
		$html = '';
		$substep_title = $this->get_substep_title( $substep_id );

		if ( ! empty( $substep_title ) ) {
			$html = '<h3 class="fc-step__substep-title fc-step__substep-title--' . esc_attr( $substep_id ) . '">' . wp_kses( $substep_title, array( 'span' => array( 'class' => array() ), 'i' => array( 'class' => array() ) ) ) . '</h3>';
		}

		return $html;
	}



	/**
	 * Get filtered additional attributes for the substep output.
	 *
	 * @param   array   $additional_attributes   Additional HTML attributes to add to the substep element.
	 * @param   string  $substep_id              Id of the substep.
	 * @param   string  $context                 Context in which the substep is being output for. Defaults to `checkout`.
	 */
	public function get_filtered_substep_additional_attributes_for_output( $additional_attributes, $substep_id, $context = 'checkout' ) {
		// Make sure additional attributes is an array, before applying the filter.
		$additional_attributes = is_array( $additional_attributes ) ? $additional_attributes : array();

		/**
		 * Filters additional attributes for the substep output, allowing other plugins to add or modify attributes.
		 *
		 * The dynamic portion of the hook name, `$substep_id`, refers to the checkout substep ID.
		 * Additional hook names are created for substeps registered by other plugins.
		 * Possible hook names include:
		 *
		 * - `fc_substep_contact_attributes`
		 * - `fc_substep_shipping_address_attributes`
		 * - `fc_substep_shipping_method_attributes`
		 * - `fc_substep_order_notes_attributes`
		 * - `fc_substep_billing_address_attributes`
		 * - `fc_substep_payment_attributes`
		 * - `fc_substep_coupon_codes_attributes`
		 *
		 * @since 1.3.1
		 *
		 * @param array  $additional_attributes Additional HTML attributes to add to the substep element.
		 * @param string $context               Context in which the substep is being output for. Defaults to `checkout`.
		 */
		$additional_attributes = apply_filters( "fc_substep_{$substep_id}_attributes", $additional_attributes, $context );

		// Make sure additional attributes is an array, after applying the filter.
		$additional_attributes = is_array( $additional_attributes ) ? $additional_attributes : array();

		return $additional_attributes;
	}

	/**
	 * Output checkout substep start tag.
	 *
	 * @param   string  $step_id                     Id of the step in which the substep will be rendered.
	 * @param   string  $substep_id                  Id of the substep.
	 * @param   array   $additional_attributes       Additional HTML attributes to add to the substep element.
	 * @param   string  $context                     Context in which the substep is being output for. Defaults to `checkout`.
	 */
	public function output_substep_start_tag( $step_id, $substep_id, $additional_attributes = array(), $context = 'checkout' ) {
		// Get filtered additional attributes for the substep output
		$additional_attributes = $this->get_filtered_substep_additional_attributes_for_output( $additional_attributes, $substep_id, $context );

		// Merge additional attributes with default attributes
		$substep_attributes = array_merge( $additional_attributes, array(
			'class' => array_key_exists( 'class', $additional_attributes ) ? 'fc-step__substep ' . $additional_attributes['class'] : 'fc-step__substep',
			'data-substep-id' => $substep_id,
		) );

		// Get attributes in string format
		$substep_attributes_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $substep_attributes ), $substep_attributes ) );
		?>
		<section <?php echo $substep_attributes_str; // WPCS: XSS ok. ?>>
			<?php
			echo $this->get_substep_title_html( $substep_id ); // WPCS: XSS ok.
			/**
			 * Fires before a checkout substep.
			 *
			 * The dynamic portion of the hook name, `$substep_id`, refers to the checkout substep ID.
			 * Additional hook names are created for substeps registered by other plugins.
			 * Possible hook names include:
			 *
			 * - `fc_before_substep_contact`
			 * - `fc_before_substep_shipping_address`
			 * - `fc_before_substep_shipping_method`
			 * - `fc_before_substep_order_notes`
			 * - `fc_before_substep_billing_address`
			 * - `fc_before_substep_payment`
			 * - `fc_before_substep_coupon_codes`
			 *
			 * @since 1.2.9
			 *
			 * @param string $step_id    Checkout step ID.
			 * @param string $substep_id Checkout substep ID.
			 * @param string $context    Context in which the hook runs. Default `checkout`.
			 */
			do_action( "fc_before_substep_{$substep_id}", $step_id, $substep_id, $context );
	}

	/**
	 * Output checkout substep end tag.
	 *
	 * @param   string  $step_id                     Id of the step in which the substep will be rendered.
	 * @param   string  $substep_id                  Id of the substep.
	 * @param   bool    $output_edit_buttons         Whether to output the edit buttons or not. Defaults to `true`.
	 * @param   string  $context                     Context in which the substep is being output for. Defaults to `checkout`.
	 */
	public function output_substep_end_tag( $step_id, $substep_id, $output_edit_buttons = true, $context = 'checkout' ) {
			// Get the substep title for accessibility label
			$substep_title = $this->get_substep_title( $substep_id );

			/**
			 * Fires after a checkout substep.
			 *
			 * The dynamic portion of the hook name, `$substep_id`, refers to the checkout substep ID.
			 * This hook runs before the optional substep edit and save buttons. Additional hook names
			 * are created for substeps registered by other plugins.
			 * Possible hook names include:
			 *
			 * - `fc_after_substep_contact`
			 * - `fc_after_substep_shipping_address`
			 * - `fc_after_substep_shipping_method`
			 * - `fc_after_substep_order_notes`
			 * - `fc_after_substep_billing_address`
			 * - `fc_after_substep_payment`
			 * - `fc_after_substep_coupon_codes`
			 *
			 * @since 1.2.9
			 *
			 * @param string $step_id             Checkout step ID.
			 * @param string $substep_id          Checkout substep ID.
			 * @param mixed  $output_edit_buttons Whether edit and save buttons are output for the substep.
			 * @param string $context             Context in which the hook runs. Default `checkout`.
			 */
			do_action( "fc_after_substep_{$substep_id}", $step_id, $substep_id, $output_edit_buttons, $context );
			?>

			<?php // Maybe output substep action edit and save buttons ?>
			<?php if ( $output_edit_buttons && $this->is_checkout_layout_multistep() ) : ?>
				<?php // translators: %s: Substep title. ?>
				<a tabindex="0" role="button" class="fc-step__substep-edit" data-step-edit aria-label="<?php echo sprintf( __( 'Change: %s', 'fluid-checkout' ), $substep_title ); ?>"><?php
					/**
					 * Filters the label of the substep change button.
					 *
					 * @since 1.2.0
					 *
					 * @param string $label Label text.
					 */
					echo esc_html( apply_filters( 'fc_substep_change_button_label', _x( 'Change', 'Checkout substep change link label', 'fluid-checkout' ) ) );
				?></a>
				<button class="fc-step__substep-save <?php
					/**
					 * Filters the CSS classes of the substep save button.
					 *
					 * @since 1.2.0
					 *
					 * @param string $classes CSS classes. Default `button`.
					 */
					echo esc_attr( apply_filters( 'fc_substep_save_button_classes', 'button' ) );
				?>" data-step-save><?php echo esc_html( 
					/**
					 * Filters the label of the substep save button.
					 *
					 * @since 1.2.0
					 *
					 * @param string $label Label text.
					 */
					apply_filters( 'fc_substep_save_button_label', _x( 'Save changes', 'Checkout substep save link label', 'fluid-checkout' ) ) ); ?></button>
			<?php endif; ?>

		</section>
		<?php
	}



	/**
	 * Output checkout substep start tag.
	 *
	 * @param   string   $step_id       Id of the step in which the substep will be rendered.
	 * @param   string   $substep_id    Id of the substep.
	 * @param   boolean  $collapsible   Whether to make the section collapsible or not. Defaults to `true`.
	 * @param   string   $context       Context in which the function is running. Defaults to `checkout`.
	 */
	public function output_substep_fields_start_tag( $step_id, $substep_id, $collapsible = true, $context = 'checkout' ) {
		// Define substep attributes	
		$substep_attributes = array(
			'id' => 'fc-substep__fields--' . $substep_id,
			'class' => 'fc-step__substep-fields fc-substep__fields--' . $substep_id,
			'data-substep-id' => $substep_id,
		);

		// Define substep inner attributes
		$substep_inner_attributes = array(
			'class' => 'fc-step__substep-fields-inner',
		);

		// Add collapsible-block attributes for multistep layout
		if ( $collapsible && $this->is_checkout_layout_multistep() ) {
			// Get step complete state
			$is_step_complete = $this->is_step_complete( $step_id, $context );

			// Merge substep attribute with default attributes
			$substep_attributes = array_merge( $substep_attributes, array(
				'data-collapsible' => true,
				'data-collapsible-content' => true,
				'data-autofocus' => true,
				'data-collapsible-initial-state' => $is_step_complete ? 'collapsed' : 'expanded',
			) );

			// Maybe add collapsible block class attribute for the substep inner element
			$substep_inner_attributes = array(
				'class' => $substep_inner_attributes[ 'class' ] . ' collapsible-content__inner',
			);
		}

		// Get attributes in string format
		$substep_attributes_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $substep_attributes ), $substep_attributes ) );
		$substep_inner_attributes_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $substep_inner_attributes ), $substep_inner_attributes ) );
		?>
		<div <?php echo $substep_attributes_str; // WPCS: XSS ok. ?>>
			<div <?php echo $substep_inner_attributes_str; // WPCS: XSS ok. ?>>
			<?php
			/**
			 * Fires before the fields inside a checkout substep.
			 *
			 * The dynamic portion of the hook name, `$substep_id`, refers to the checkout substep ID.
			 * Additional hook names are created for substeps registered by other plugins.
			 * Possible hook names include:
			 *
			 * - `fc_before_substep_fields_contact`
			 * - `fc_before_substep_fields_shipping_address`
			 * - `fc_before_substep_fields_shipping_method`
			 * - `fc_before_substep_fields_order_notes`
			 * - `fc_before_substep_fields_billing_address`
			 * - `fc_before_substep_fields_payment`
			 * - `fc_before_substep_fields_coupon_codes`
			 *
			 * @since 3.1.3
			 *
			 * @param string $step_id     Checkout step ID.
			 * @param string $substep_id  Checkout substep ID.
			 * @param bool   $collapsible Whether the substep fields section is collapsible.
			 * @param string $context     Context in which the hook runs. Default `checkout`.
			 */
			do_action( "fc_before_substep_fields_{$substep_id}", $step_id, $substep_id, $collapsible, $context );
	}

	/**
	 * Output checkout substep end tag.
	 * 
	 * @param   string   $step_id       Id of the step in which the substep will be rendered.
	 * @param   string   $substep_id    Id of the substep.
	 * @param   boolean  $collapsible   Whether to make the section collapsible or not. Defaults to `true`.
	 * @param   string   $context       Context in which the function is running. Defaults to `checkout`.
	 */
	public function output_substep_fields_end_tag( $step_id = null, $substep_id = null, $collapsible = true, $context = 'checkout' ) {
			/**
			 * Fires after the fields inside a checkout substep.
			 *
			 * The dynamic portion of the hook name, `$substep_id`, refers to the checkout substep ID.
			 * Additional hook names are created for substeps registered by other plugins.
			 * Possible hook names include:
			 *
			 * - `fc_after_substep_fields_contact`
			 * - `fc_after_substep_fields_shipping_address`
			 * - `fc_after_substep_fields_shipping_method`
			 * - `fc_after_substep_fields_order_notes`
			 * - `fc_after_substep_fields_billing_address`
			 * - `fc_after_substep_fields_payment`
			 * - `fc_after_substep_fields_coupon_codes`
			 *
			 * @since 3.1.3
			 *
			 * @param string $step_id     Checkout step ID.
			 * @param string $substep_id  Checkout substep ID.
			 * @param bool   $collapsible Whether the substep fields section is collapsible.
			 * @param string $context     Context in which the hook runs. Default `checkout`.
			 */
			do_action( "fc_after_substep_fields_{$substep_id}", $step_id, $substep_id, $collapsible, $context );
			?>
			</div>
		</div>
		<?php
	}



	/**
	 * Output checkout substep start tag.
	 *
	 * @param   string  $step_id      Id of the step in which the substep will be rendered.
	 * @param   string  $substep_id   Id of the substep.
	 * @param   string  $context      Context in which the function is running. Defaults to `checkout`.
	 */
	public function output_substep_text_start_tag( $step_id, $substep_id, $context = 'checkout' ) {
		// Get step complete state
		$is_step_complete = $this->is_step_complete( $step_id, $context );

		// Define substep attributes
		$substep_attributes = array(
			'id' => 'fc-substep__text--' . $substep_id,
			'class' => 'fc-step__substep-text',
			'data-substep-id' => $substep_id,
			'data-collapsible' => true,
			'data-collapsible-content' => true,
			'data-collapsible-initial-state' => $is_step_complete ? 'expanded' : 'collapsed',
		);

		// Define substep inner attributes
		$substep_inner_attributes = array(
			'class' => 'collapsible-content__inner',
		);

		// Get substep attributes in string format
		$substep_attributes_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $substep_attributes ), $substep_attributes ) );
		$substep_inner_attributes_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $substep_inner_attributes ), $substep_inner_attributes ) );
		?>
		<div <?php echo $substep_attributes_str; // WPCS: XSS ok. ?>>
			<div <?php echo $substep_inner_attributes_str; // WPCS: XSS ok. ?>>
			<?php
	}

	/**
	 * Output checkout substep end tag.
	 * 
	 * @param   string  $step_id      Id of the step in which the substep will be rendered.
	 * @param   string  $substep_id   Id of the substep.
	 * @param   string  $context      Context in which the function is running. Defaults to `checkout`.
	 */
	public function output_substep_text_end_tag( $step_id = null, $substep_id = null, $context = 'checkout' ) {
			?>
			</div>
		</div>
		<?php
	}



	/**
	 * Get the substep review text notice for when there is no review text.
	 * 
	 * @param   string  $substep_id  Id of the substep.
	 */
	public function get_no_substep_review_text_notice( $substep_id ) {
		/**
		 * Filters the no substep review text notice.
		 *
		 * @since 1.5.0
		 *
		 * @param string $text       Text to display.
		 * @param string $substep_id Checkout substep ID.
		 */
		return apply_filters( 'fc_no_substep_review_text_notice', _x( 'None.', 'Substep review text', 'fluid-checkout' ), $substep_id );
	}

	/**
	 * Get the substep review text.
	 * 
	 * @param   string  $substep_id  Id of the substep.
	 */
	public function get_substep_review_text( $substep_id ) {
		$html = '<div class="fc-step__substep-text-content fc-step__substep-text-content--' . $substep_id . '">';

		// Get substep review text lines
		/**
		 * Filters the review text lines for a checkout substep.
		 *
		 * The dynamic portion of the hook name, `$substep_id`, refers to the checkout substep ID.
		 * Each line is a string of HTML or plain text. Additional hook names are created for
		 * substeps registered by other plugins.
		 * Possible hook names include:
		 *
		 * - `fc_substep_contact_text_lines`
		 * - `fc_substep_shipping_address_text_lines`
		 * - `fc_substep_shipping_method_text_lines`
		 * - `fc_substep_order_notes_text_lines`
		 * - `fc_substep_billing_address_text_lines`
		 * - `fc_substep_payment_method_text_lines`
		 * - `fc_substep_coupon_codes_text_lines`
		 *
		 * @since 1.5.0
		 *
		 * @param array $value Value to filter. Default empty array.
		 */
		$review_text_lines = apply_filters( "fc_substep_{$substep_id}_text_lines", array() );

		// Drop empty lines so placeholders such as an unset email do not bypass the empty-state notice
		if ( is_array( $review_text_lines ) ) {
			$review_text_lines = array_values( array_filter( $review_text_lines, function( $text_line ) {
				return null !== $text_line && false !== $text_line && '' !== $text_line;
			} ) );
		}

		// Maybe add notice for empty substep text
		if ( ! is_array( $review_text_lines ) || count ( $review_text_lines ) == 0 ) {
			$review_text_lines[] = $this->get_no_substep_review_text_notice( $substep_id );
		}

		// Add each review text line to the output html
		foreach( $review_text_lines as $text_line ) {
			$html .= '<div class="fc-step__substep-text-line">' . wp_kses_post( $text_line ) . '</div>';
		}

		$html .= '</div>';

		/**
		 * Filters the rendered review text HTML for a checkout substep.
		 *
		 * The dynamic portion of the hook name, `$substep_id`, refers to the checkout substep ID.
		 * Additional hook names are created for substeps registered by other plugins.
		 * Possible hook names include:
		 *
		 * - `fc_substep_contact_text`
		 * - `fc_substep_shipping_address_text`
		 * - `fc_substep_shipping_method_text`
		 * - `fc_substep_order_notes_text`
		 * - `fc_substep_billing_address_text`
		 * - `fc_substep_payment_method_text`
		 * - `fc_substep_coupon_codes_text`
		 *
		 * @since 1.5.0
		 *
		 * @param string $html HTML markup.
		 */
		return apply_filters( "fc_substep_{$substep_id}_text", $html );
	}



	/**
	 * Output checkout expansible form section start tag.
	 *
	 * @param   string  $section_id    ID of the expansible section.
	 * @param   string  $toggle_label  Label for the expansible section toggle link. (optional)
	 * @param   string  $args          Arguments for the expansible section.
	 */
	public function output_expansible_form_section_start_tag( $section_id, $toggle_label, $args = array() ) {
		$section_id_esc = esc_attr( $section_id );

		// Initial state
		$initial_state = array_key_exists( 'initial_state', $args ) && $args['initial_state'] === 'expanded' ? 'expanded' : 'collapsed';

		// Section attributes
		$section_attributes = array( 'class' => 'fc-expansible-form-section' );

		// Merge section attributes
		if ( array_key_exists( 'section_attributes', $args ) && is_array( $args['section_attributes'] ) ) {
			$section_class_esc = esc_attr( $section_attributes['class'] );

			$section_attributes = array_merge( $section_attributes, $args['section_attributes'] );

			// Merge class attribute
			$section_attributes['class'] = array_key_exists( 'class', $args['section_attributes'] ) ? $section_class_esc . ' ' . esc_attr( $args['section_attributes']['class'] ) : $section_class_esc;
		}

		// Section toggle attributes
		$section_toggle_attributes = array(
			'id' => 'fc-expansible-form-section__toggle--' . $section_id_esc,
			'class' => 'fc-expansible-form-section__toggle fc-expansible-form-section__toggle--' . $section_id_esc . ' ' . ( $initial_state === 'expanded' ? 'is-collapsed' : 'is-expanded' ), // Toggle is collapsed when the section is set to expanded
			'data-section-key' => $section_id_esc,
			'data-collapsible' => true,
			'data-collapsible-content' => true,
			'data-collapsible-initial-state' => $initial_state === 'expanded' ? 'collapsed' : 'expanded', // Toggle is collapsed when the section is set to expanded
		);

		// Section toggle inner attributes
		$section_toggle_inner_attributes = array(
			'class' => 'collapsible-content__inner',
		);

		// Toggle element attributes
		$toggle_attributes = array(
			'id' => 'fc-expansible-form-section__toggle-plus--' . $section_id_esc,
			'href' => '#fc-expansible-form-section__content--' . $section_id_esc,
			'class' => 'expansible-section__toggle-plus expansible-section__toggle-plus--' . $section_id_esc,
			'data-section-key' => $section_id_esc,
			'data-collapsible-handler' => true,
			'data-collapsible-targets' => implode( ',', array(
				'fc-expansible-form-section__toggle--' . $section_id_esc,
				'fc-expansible-form-section__content--' . $section_id_esc,
			) ),
		);

		// Section content attributes
		$section_content_attributes = array(
			'id' => 'fc-expansible-form-section__content--' . $section_id_esc,
			'class' => 'fc-expansible-form-section__content fc-expansible-form-section__content--' . $section_id_esc . ' ' . ( $initial_state === 'expanded' ? 'is-expanded' : 'is-collapsed' ),
			'data-section-key' => $section_id_esc,
			'data-collapsible' => true,
			'data-collapsible-content' => true,
			'data-collapsible-initial-state' => $initial_state,
		);

		// Section content inner attributes
		$section_content_inner_attributes = array(
			'class' => 'collapsible-content__inner',
		);

		$section_attributes_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $section_attributes ), $section_attributes ) );
		$section_toggle_attributes_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $section_toggle_attributes ), $section_toggle_attributes ) );
		$section_toggle_inner_attributes_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $section_toggle_inner_attributes ), $section_toggle_inner_attributes ) );
		$toggle_attributes_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $toggle_attributes ), $toggle_attributes ) );
		$section_content_attributes_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $section_content_attributes ), $section_content_attributes ) );
		$section_content_inner_attributes_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $section_content_inner_attributes ), $section_content_inner_attributes ) );
		?>
		<div <?php echo $section_attributes_str; // WPCS: XSS ok. ?>>

			<?php if ( ! empty( $toggle_label ) ) : ?>
			<div <?php echo $section_toggle_attributes_str; // WPCS: XSS ok. ?>>
				<div <?php echo $section_content_inner_attributes_str; // WPCS: XSS ok. ?>>
					<a <?php echo $toggle_attributes_str; // WPCS: XSS ok. ?>>
						<?php echo wp_kses( $toggle_label, array( 'span' => array(), 'strong' => array(), 'small' => array() ) ); ?>
					</a>
				</div>
			</div>
			<?php endif; ?>

			<div <?php echo $section_content_attributes_str; // WPCS: XSS ok. ?>>
				<div <?php echo $section_content_inner_attributes_str; // WPCS: XSS ok. ?>>
				<?php
	}

	/**
	 * Output checkout expansible form section end tag.
	 */
	public function output_expansible_form_section_end_tag() {
				?>
				</div>
			</div>
		</div>
		<?php
	}





	/**
	 * Checkout Step: Contact
	 */



	/**
	 * Get the contact step fields.
	 */
	public function get_contact_step_fields() {
		// Initialize variables
		$contact_fields = array();

		// Get all checkout fields
		$field_groups = WC()->checkout()->get_checkout_fields();

		// Iterate contact field ids
		foreach( $this->get_contact_step_display_field_ids() as $field_key ) {
			foreach ( $field_groups as $group_key => $fields ) {
				// Check field exists
				if ( ! array_key_exists( $field_key, $fields ) ) { continue; }

				// Add field to contact fields
				$contact_fields[ $field_key ] = $fields[ $field_key ];
			}
		}

		// Sort fields by priority
		uasort( $contact_fields, 'wc_checkout_fields_uasort_comparison' );

		return $contact_fields;
	}

	/**
	 * Output contact step fields.
	 * 
	 * @param  string  $step_id     Id of the step in which the substep will be rendered.
	 * @param  string  $substep_id  Id of the substep.
	 */
	public function output_substep_contact_fields( $step_id, $substep_id ) {
		do_action( 'woocommerce_checkout_before_customer_details' );

		wc_get_template(
			'checkout/form-contact.php',
			array(
				'checkout'             => WC()->checkout(),
				'contact_fields'       => $this->get_contact_step_fields(),
			)
		);
	}



	/**
	 * Add the contact substep review text lines.
	 * 
	 * @param  array  $review_text_lines  The list of lines to show in the substep review text.
	 */
	public function add_substep_text_lines_contact( $review_text_lines = array() ) {
		// Bail if not an array
		if ( ! is_array( $review_text_lines ) ) { return $review_text_lines; }

		// Get fields
		$contact_field_ids = $this->get_contact_step_display_field_ids();
		$checkout_fields = WC()->checkout()->get_checkout_fields();

		// Define list of address fields to skip as the formatted address has already been added
		/**
		 * Filters the substep text contact field keys skip list.
		 *
		 * @since 4.0.0
		 *
		 * @param array $skip Whether to skip the default behavior. Default empty array.
		 */
		$field_keys_skip_list = apply_filters( "fc_substep_text_contact_field_keys_skip_list", array() );

		// Add a text line for each field
		foreach( $contact_field_ids as $field_key ) {
			// Maybe skip some fields
			if ( in_array( $field_key, $field_keys_skip_list ) ) { continue; }

			// Iterate checkout fields
			foreach ( $checkout_fields as $field_group => $field_group_fields ) {
				if ( array_key_exists( $field_key, $field_group_fields ) ) {
					// Get field value
					$field_value = WC()->checkout()->get_value( $field_key );

					// Add field value and continue to next field
					$review_text_lines[] = $this->get_field_display_value( $field_value, $field_key, $field_group_fields[ $field_key ] );
					continue 2;
				}
			}
		}

		// Maybe add notice for account creation
		if ( ! is_user_logged_in() && $this->is_account_creation_notice_enabled() ) {
			$parsed_posted_data = $this->get_parsed_posted_data();
			if ( $this->is_create_account_checked() ) {
				$review_text_lines[] = '<em>' . $this->get_account_creation_notice_message() . '</em>';
			}
		}

		return $review_text_lines;
	}

	/**
	 * Get contact substep review text.
	 */
	public function get_substep_text_contact() {
		return $this->get_substep_review_text( 'contact' );
	}

	/**
	 * Add contact substep review text as checkout fragment.
	 *
	 * @param   array  $fragments  Checkout fragments.
	 */
	public function add_contact_text_fragment( $fragments ) {
		$html = $this->get_substep_text_contact();
		$fragments['.fc-step__substep-text-content--contact'] = $html;
		return $fragments;
	}

	/**
	 * Output contact substep review text.
	 * 
	 * @param  string  $step_id     Id of the step in which the substep will be rendered.
	 * @param  string  $substep_id  Id of the substep.
	 */
	public function output_substep_text_contact( $step_id, $substep_id ) {
		echo $this->get_substep_text_contact();
	}



	/**
	 * Get account creation notice message.
	 */
	public function get_account_creation_notice_message() {
		/**
		 * Filters the notice shown when an account will be created at checkout.
		 *
		 * @since 4.1.0
		 *
		 * @param string $text Text to display.
		 */
		return apply_filters( 'fc_checkout_account_creation_notice_message', __( 'An account will be created with the information provided at checkout when completing the order.', 'fluid-checkout' ) );
	}

	/**
	 * Output account creation notice.
	 */
	public function output_account_creation_notice() {
		// Bail if account creation notice is not enabled
		if ( ! $this->is_account_creation_notice_enabled() ) { return; }

		?>
		<p class="fc-account-creation-notice">
			<?php echo esc_html( $this->get_account_creation_notice_message() ); ?>
		</p>
		<?php
	}



	/**
	 * Determines if all required data for the contact substep has been provided.
	 *
	 * @return  boolean  `true` if the user has provided all the required data for this substep, `false` otherwise. Defaults to `true`.
	 */
	public function is_substep_complete_contact() {
		// Initialize variables
		$substep_id = 'contact';
		$is_substep_complete = true;

		// Get contact fields
		$contact_field_ids = $this->get_contact_step_display_field_ids();

		// Get all checkout fields
		$field_groups = WC()->checkout()->get_checkout_fields();

		// Iterate contact field ids
		foreach( $contact_field_ids as $field_key ) {
			// Maybe break if email field is not valid
			if ( 'billing_email' === $field_key && ( empty( WC()->checkout()->get_value( $field_key ) ) || ! is_email( WC()->checkout()->get_value( $field_key ) ) ) ) {
				$is_substep_complete = false;
				break;
			}

			// Iterate fields
			foreach ( $field_groups as $group_key => $fields ) {
				// Check field exists
				if ( array_key_exists( $field_key, $fields ) ) {
					// Check required fields
					// Use loose comparison for `required` attribute to allow type casting as some plugins use `1` instead of `true` to set fields as required.
					if ( array_key_exists( 'required', $fields[ $field_key ] ) && true == $fields[ $field_key ][ 'required' ] && ! WC()->checkout()->get_value( $field_key ) ) {
						$is_substep_complete = false;
						break 2;
					}
				}
			}
		}

		// Iterate create account fields when option to create account is checked
		if ( ! is_user_logged_in() && $this->is_create_account_checked() ) {
			$account_fields = WC()->checkout()->get_checkout_fields( 'account' );
			foreach ( $account_fields as $field_key => $field_args ) {
				// Check required fields
				// Use loose comparison for `required` attribute to allow type casting as some plugins use `1` instead of `true` to set fields as required.
				if ( array_key_exists( 'required', $field_args ) && true == $field_args[ 'required' ] && ! WC()->checkout()->get_value( $field_key ) ) {
					$is_substep_complete = false;
					break;
				}
			}
		}

		/**
		 * Filters whether a checkout substep is complete.
		 *
		 * The dynamic portion of the hook name, `$substep_id`, refers to the checkout substep ID.
		 * Additional hook names are created for substeps registered by other plugins.
		 * Possible hook names include:
		 *
		 * - `fc_is_substep_complete_contact`
		 * - `fc_is_substep_complete_shipping_address`
		 * - `fc_is_substep_complete_shipping_method`
		 * - `fc_is_substep_complete_order_notes`
		 * - `fc_is_substep_complete_billing_address`
		 * - `fc_is_substep_complete_payment`
		 * - `fc_is_substep_complete_coupon_codes`
		 *
		 * @since 4.0.0
		 *
		 * @param bool $is_substep_complete Whether the substep is complete.
		 */
		return apply_filters( 'fc_is_substep_complete_' . $substep_id, $is_substep_complete );
	}



	/**
	 * Output account creation form fields.
	 */
	public function output_form_account_creation() {
		wc_get_template(
			'checkout/form-account-creation.php',
			array(
				'checkout'			=> WC()->checkout(),
			)
		);
	}



	/**
	 * Return default list of checkout fields for contact step.
	 */
	public function get_default_contact_step_display_field_ids() {
		return array( 'billing_email' );
	}

	/**
	 * Return list of checkout fields for contact step.
	 */
	public function get_contact_step_display_field_ids() {
		/**
		 * Filters the field keys displayed in the contact step.
		 *
		 * @since 1.2.0
		 *
		 * @param mixed $get_default_contact_step_display_field_ids Get default contact step display field ids.
		 */
		return array_unique( apply_filters( 'fc_checkout_contact_step_field_ids', $this->get_default_contact_step_display_field_ids() ) );
	}



	/**
	 * Output the login form flyout block for the checkout page.
	 */
	public function output_login_form_modal() {
		// Bail if not at checkout page
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() || is_checkout_pay_page() ) { return; }

		// Bail if user already logged in or login at checkout is disabled
		if ( is_user_logged_in() || 'yes' !== FluidCheckout_Settings::instance()->get_option( 'woocommerce_enable_checkout_login_reminder' ) ) { return; };

		wc_get_template( 'checkout/form-contact-login-modal.php' );
	}

	/**
	 * Output contact step fields.
	 */
	public function output_substep_contact_login_link_section() {
		// Do not output if login at checkout is disabled
		if ( 'yes' !== FluidCheckout_Settings::instance()->get_option( 'woocommerce_enable_checkout_login_reminder' ) ) { return; }

		wc_get_template( 'checkout/form-contact-login.php' );
	}



	/**
	 * Change the error message for existing email while creating a new account at the checkout page.
	 *
	 * @param   string  $message_html  Error message for email existent while creating a new account.
	 */
	public function change_message_registration_error_email_exists( $message_html ) {
		// Bail if not on checkout page.
		if ( ! $this->is_checkout_page_or_fragment() ) { return $message_html; }

		$message_html = str_replace( '<a href="#" class="showlogin', '<a href="#" data-flyout-toggle data-flyout-target="[data-flyout-checkout-login]" class="', $message_html );
		return $message_html;
	}





	/**
	 * Checkout Step: Shipping.
	 */



	/**
	 * Run additional order notes hooks, for when the order notes fields are disabled.
	 */
	public function do_order_notes_hooks() {
		do_action( 'woocommerce_before_order_notes', WC()->checkout() );
		do_action( 'woocommerce_after_order_notes', WC()->checkout() );
	}



	/**
	 * Get list of shipping fields ignored at the shipping address substep as they were moved to another substep.
	 *
	 * @return  array  List of shipping fields to ignore at shipping address substep.
	 */
	public function get_shipping_address_ignored_shipping_field_ids() {
		$shipping_ignored_field_ids = $this->get_contact_step_display_field_ids();
		return $shipping_ignored_field_ids;
	}

	/**
	 * Get shipping fields, filtering out the fields that were moved to other sections.
	 */
	public function get_shipping_fields_filtered() {
		// Filter out shipping fields moved to another step
		$shipping_fields = WC()->checkout()->get_checkout_fields( 'shipping' );
		$shipping_fields = array_filter( $shipping_fields, function( $key ) {
			return ! in_array( $key, $this->get_shipping_address_ignored_shipping_field_ids() );
		}, ARRAY_FILTER_USE_KEY );
		
		return $shipping_fields;
	}

	/**
	 * Get shipping fields that have a correponding field in the billing section.
	 */
	public function get_shipping_same_billing_fields() {
		// Get filtered shipping fields
		$shipping_fields = $this->get_shipping_fields_filtered();

		// Get list of shipping fields that might be copied from shipping to billing fields
		$shipping_same_as_billing_fields = array_filter( $shipping_fields, function( $key ) {
			return in_array( $key, $this->get_shipping_same_billing_fields_keys() );
		}, ARRAY_FILTER_USE_KEY );

		return $shipping_same_as_billing_fields;
	}

	/**
	 * Get shipping fields that only present on the shipping section and do not have a correnpondent field in the billing section.
	 */
	public function get_shipping_only_fields() {
		// Get filtered shipping fields
		$shipping_fields = $this->get_shipping_fields_filtered();

		// Get list of shipping only fields
		$shipping_only_fields = array_filter( $shipping_fields, function( $key ) {
			return in_array( $key, $this->get_shipping_only_fields_keys() );
		}, ARRAY_FILTER_USE_KEY );

		return $shipping_only_fields;
	}



	/**
	 * Output shipping address step fields.
	 * 
	 * @param  string  $step_id     Id of the step in which the substep will be rendered.
	 * @param  string  $substep_id  Id of the substep.
	 */
	public function output_substep_shipping_address_fields( $step_id, $substep_id ) {
		/**
		 * Fires before the shipping step fields.
		 *
		 * @since 1.2.0
		 */
		do_action( 'fc_checkout_before_step_shipping_fields' );
		echo $this->get_substep_shipping_address_fields();
		/**
		 * Fires after the shipping step fields.
		 *
		 * @since 1.2.0
		 */
		do_action( 'fc_checkout_after_step_shipping_fields' );
	}

	/**
	 * Get shipping address step fields html.
	 */
	public function get_substep_shipping_address_fields() {
		ob_start();
		WC()->checkout()->checkout_form_shipping();
		return ob_get_clean();
	}

	/**
	 * Add shipping address fields as checkout fragment.
	 *
	 * @param   array  $fragments  Checkout fragments.
	 */
	public function add_shipping_address_fields_fragment( $fragments ) {
		$html = $this->get_substep_shipping_address_fields();
		$fragments['.woocommerce-shipping-fields'] = $html;
		return $fragments;
	}

	/**
	 * Output substep state hidden fields for the shipping address.
	 */
	public function output_substep_state_hidden_fields_shipping_address() {
		// Get computed visibility for the shipping address substep
		$visibility = $this->get_shipping_step_substep_visibility();

		// Output substep visibility state hidden field
		echo '<input class="fc-substep-visible-state" type="hidden" value="' . esc_attr( $visibility[ 'shipping_address' ] ) . '" />';

		// Maybe expand the substep when shipping is needed again, but the address is still incomplete
		if ( $this->is_shipping_address_backup_restored && ! $this->is_substep_complete_shipping_address() ) {
			echo '<input class="fc-substep-expanded-state" type="hidden" value="yes" />';
		}
	}

	/**
	 * Change the shipping address substep attributes from the shipping visibility map.
	 *
	 * @param   array   $substep_attributes  HTML attributes for the substep element.
	 * @param   string  $context             Context in which the substep is being output for.
	 */
	public function change_substep_attributes_shipping_address( $substep_attributes, $context = 'checkout' ) {
		// Bail if not on checkout context
		if ( 'checkout' !== $context ) { return $substep_attributes; }

		// Get computed visibility for the shipping address substep
		$visibility = $this->get_shipping_step_substep_visibility();

		// Get current visibility from other plugins
		$current_visible = array_key_exists( 'data-substep-visible', $substep_attributes ) ? $substep_attributes[ 'data-substep-visible' ] : 'yes';

		// Prefer hidden when either the visibility map or another plugin requires it
		// Matches the JS "any no wins" rule for `.fc-substep-visible-state` fields
		$substep_attributes[ 'data-substep-visible' ] = ( 'no' === $visibility[ 'shipping_address' ] || 'no' === $current_visible ) ? 'no' : 'yes';

		return $substep_attributes;
	}



	/**
	 * Get the display value for the custom checkout fields.
	 *
	 * @param   mixed  $field_display_value  The display value for the custom checkout field.
	 */
	public function get_field_display_value_from_array( $field_display_value ) {
		// Bail if not an array value
		if ( ! is_array( $field_display_value ) ) { return $field_display_value; }

		// Initialize resulting string value
		$new_field_display_value = '';

		// Iterate each array value to add to the new display value
		$first = true;
		foreach ( $field_display_value as $value ) {
			if ( ! $first ) { $new_field_display_value .= ', '; }
			$new_field_display_value .= $value;
			$first = false;
		}

		return $new_field_display_value;
	}

	/**
	 * Get the display value for the custom checkout fields with multiple options object.
	 *
	 * @param   string  $field_value       The field value.
	 * @param   string  $field_key         The field key.
	 * @param   array   $field_options     The field options object.
	 * @param   string  $field_label       The field label.
	 * @param   bool    $show_field_label  Whether to show the field label on the display value.
	 */
	public function get_field_display_value_with_pattern( $field_value, $field_key, $field_options, $field_label, $show_field_label = false ) {
		$field_display_value = $field_value;

		/** translators: Substep review field format */
		$field_display_value_pattern = _x( '%1$s', 'Substep review field format', 'fluid-checkout' );

		// Get field display value pattern
		if ( $show_field_label ) {
			/* translators: %1$s the selected option text, %2$s the field label. */
			$field_display_value_pattern = _x( '%2$s: %1$s', 'Substep review field format: with label', 'fluid-checkout' );
		}

		// Apply field display value pattern
		if ( ! empty( $field_display_value ) ) {
			$field_display_value = sprintf( $field_display_value_pattern, $field_value, $field_label );
		}

		return $field_display_value;
	}

	/**
	 * Get the display value for the custom checkout fields with multiple options object.
	 *
	 * @param   string  $field_value       The field value.
	 * @param   string  $field_key         The field key.
	 * @param   array   $field_args        The custom field arguments.
	 * @param   string  $field_label       The field label.
	 * @param   bool    $show_field_label  Whether to show the field label on the display value.
	 */
	public function get_field_display_value_from_field_options( $field_value, $field_key, $field_args, $field_label, $show_field_label = false ) {
		// Bail if not valid field value or option value non existent
		if ( empty( $field_value ) || ! array_key_exists( 'options', $field_args ) || ! is_array( $field_args[ 'options' ] ) || ! array_key_exists( $field_value, $field_args[ 'options' ] ) ) { return $field_value; }

		// Get selected option display text
		$field_display_value = $field_args[ 'options' ][ $field_value ];

		return $this->get_field_display_value_with_pattern( $field_display_value, $field_key, $field_args, $field_label, $show_field_label );
	}

	/**
	 * Get the display value for the custom checkout fields.
	 *
	 * @param   mixed   $field_value       The field value.
	 * @param   string  $field_key         The field key.
	 * @param   array   $field_args        The custom field arguments.
	 */
	public function get_field_display_value( $field_value, $field_key, $field_args ) {
		$field_display_value = $field_value;
		$field_label = ! empty( $field_args[ 'label' ] ) ? $field_args[ 'label' ] : $field_key;

		// Get field type
		$field_type = array_key_exists( 'type', $field_args ) ? $field_args[ 'type' ] : 'text';

		// Only process if field value is not empty
		if ( ! empty( $field_value ) ) {

			// Get show label flag
			/**
			 * Filters the label for the substep text display value show field.
			 *
			 * @since 1.5.0
			 *
			 * @param bool $label Label text. Default false.
			 */
			$show_field_label = apply_filters( 'fc_substep_text_display_value_show_field_label', false );

			// Get field display values based on type
			switch ( $field_type ) {
				case 'hidden':
					$field_display_value = null;
					break;
				case 'text':
				case 'textarea':
				case 'datetime':
				case 'datetime-local':
				case 'date':
				case 'month':
				case 'time':
				case 'week':
				case 'email':
				case 'url':
				case 'tel':
					/**
					 * Filters whether the substep review text includes the label for a field type.
					 *
					 * The dynamic portion of the hook name, `$field_type`, refers to the checkout field type.
					 * Custom field types also receive this hook.
					 * Possible hook names include:
					 *
					 * - `fc_substep_text_display_value_show_field_label_text`
					 * - `fc_substep_text_display_value_show_field_label_password`
					 * - `fc_substep_text_display_value_show_field_label_datetime`
					 * - `fc_substep_text_display_value_show_field_label_datetime-local`
					 * - `fc_substep_text_display_value_show_field_label_date`
					 * - `fc_substep_text_display_value_show_field_label_month`
					 * - `fc_substep_text_display_value_show_field_label_time`
					 * - `fc_substep_text_display_value_show_field_label_week`
					 * - `fc_substep_text_display_value_show_field_label_email`
					 * - `fc_substep_text_display_value_show_field_label_url`
					 * - `fc_substep_text_display_value_show_field_label_tel`
					 * - `fc_substep_text_display_value_show_field_label_number`
					 * - `fc_substep_text_display_value_show_field_label_checkbox`
					 * - `fc_substep_text_display_value_show_field_label_country`
					 * - `fc_substep_text_display_value_show_field_label_state`
					 * - `fc_substep_text_display_value_show_field_label_radio`
					 * - `fc_substep_text_display_value_show_field_label_select`
					 * - `fc_substep_text_display_value_show_field_label_textarea`
					 *
					 * @since 1.5.1
					 *
					 * @param bool $show_field_label Whether to include the field label in the review text.
					 */
					$field_display_value = $this->get_field_display_value_with_pattern( $field_display_value, $field_key, $field_args, $field_label, apply_filters( "fc_substep_text_display_value_show_field_label_{$field_type}", $show_field_label ) );
					break;
				case 'number':
					/**
					 * Filters whether the substep review text includes the label for a field type.
					 *
					 * The dynamic portion of the hook name, `$field_type`, refers to the checkout field type.
					 * Custom field types also receive this hook.
					 * Possible hook names include:
					 *
					 * - `fc_substep_text_display_value_show_field_label_text`
					 * - `fc_substep_text_display_value_show_field_label_password`
					 * - `fc_substep_text_display_value_show_field_label_datetime`
					 * - `fc_substep_text_display_value_show_field_label_datetime-local`
					 * - `fc_substep_text_display_value_show_field_label_date`
					 * - `fc_substep_text_display_value_show_field_label_month`
					 * - `fc_substep_text_display_value_show_field_label_time`
					 * - `fc_substep_text_display_value_show_field_label_week`
					 * - `fc_substep_text_display_value_show_field_label_email`
					 * - `fc_substep_text_display_value_show_field_label_url`
					 * - `fc_substep_text_display_value_show_field_label_tel`
					 * - `fc_substep_text_display_value_show_field_label_number`
					 * - `fc_substep_text_display_value_show_field_label_checkbox`
					 * - `fc_substep_text_display_value_show_field_label_country`
					 * - `fc_substep_text_display_value_show_field_label_state`
					 * - `fc_substep_text_display_value_show_field_label_radio`
					 * - `fc_substep_text_display_value_show_field_label_select`
					 * - `fc_substep_text_display_value_show_field_label_textarea`
					 *
					 * @since 1.5.1
					 *
					 * @param bool $value Value to filter. Default true.
					 */
					$field_display_value = $this->get_field_display_value_with_pattern( $field_display_value, $field_key, $field_args, $field_label, apply_filters( "fc_substep_text_display_value_show_field_label_{$field_type}", true ) );
					break;
				case 'checkbox':
					// Define values to be displayed as "Yes"
					$yes_values = array( true, 1, '1', 'true', 'yes', 'on' );

					// Maybe set display value to "Yes" for checked checkboxes, otherwise keep the original value.
					$field_display_value = in_array( $field_display_value, $yes_values ) || in_array( strtolower( (string) $field_display_value ), $yes_values ) ? __( 'yes', 'fluid-checkout' ) : $field_display_value; // Intentionally use loose comparisons on array values
					/**
					 * Filters whether the substep review text includes the label for a field type.
					 *
					 * The dynamic portion of the hook name, `$field_type`, refers to the checkout field type.
					 * Custom field types also receive this hook.
					 * Possible hook names include:
					 *
					 * - `fc_substep_text_display_value_show_field_label_text`
					 * - `fc_substep_text_display_value_show_field_label_password`
					 * - `fc_substep_text_display_value_show_field_label_datetime`
					 * - `fc_substep_text_display_value_show_field_label_datetime-local`
					 * - `fc_substep_text_display_value_show_field_label_date`
					 * - `fc_substep_text_display_value_show_field_label_month`
					 * - `fc_substep_text_display_value_show_field_label_time`
					 * - `fc_substep_text_display_value_show_field_label_week`
					 * - `fc_substep_text_display_value_show_field_label_email`
					 * - `fc_substep_text_display_value_show_field_label_url`
					 * - `fc_substep_text_display_value_show_field_label_tel`
					 * - `fc_substep_text_display_value_show_field_label_number`
					 * - `fc_substep_text_display_value_show_field_label_checkbox`
					 * - `fc_substep_text_display_value_show_field_label_country`
					 * - `fc_substep_text_display_value_show_field_label_state`
					 * - `fc_substep_text_display_value_show_field_label_radio`
					 * - `fc_substep_text_display_value_show_field_label_select`
					 * - `fc_substep_text_display_value_show_field_label_textarea`
					 *
					 * @since 1.5.1
					 *
					 * @param bool $value Value to filter. Default true.
					 */
					$field_display_value = $this->get_field_display_value_with_pattern( $field_display_value, $field_key, $field_args, $field_label, apply_filters( "fc_substep_text_display_value_show_field_label_{$field_type}", true ) );
					break;
				case 'password':
					/**
					 * Filters the character used to mask a password field in the substep review text.
					 *
					 * The dynamic portion of the hook name, `$field_type`, refers to the checkout field type.
					 * The built-in call uses `password`.
					 * Possible hook names include:
					 *
					 * - `fc_substep_text_display_value_password_char`
					 *
					 * @since 1.5.1
					 *
					 * @param string $value Value to filter. Default `*`.
					 */
					$field_display_value = str_repeat( apply_filters( 'fc_substep_text_display_value_' . $field_type . '_char', '*' ), strlen( $field_value ) );
					/**
					 * Filters whether the substep review text includes the label for a field type.
					 *
					 * The dynamic portion of the hook name, `$field_type`, refers to the checkout field type.
					 * Custom field types also receive this hook.
					 * Possible hook names include:
					 *
					 * - `fc_substep_text_display_value_show_field_label_text`
					 * - `fc_substep_text_display_value_show_field_label_password`
					 * - `fc_substep_text_display_value_show_field_label_datetime`
					 * - `fc_substep_text_display_value_show_field_label_datetime-local`
					 * - `fc_substep_text_display_value_show_field_label_date`
					 * - `fc_substep_text_display_value_show_field_label_month`
					 * - `fc_substep_text_display_value_show_field_label_time`
					 * - `fc_substep_text_display_value_show_field_label_week`
					 * - `fc_substep_text_display_value_show_field_label_email`
					 * - `fc_substep_text_display_value_show_field_label_url`
					 * - `fc_substep_text_display_value_show_field_label_tel`
					 * - `fc_substep_text_display_value_show_field_label_number`
					 * - `fc_substep_text_display_value_show_field_label_checkbox`
					 * - `fc_substep_text_display_value_show_field_label_country`
					 * - `fc_substep_text_display_value_show_field_label_state`
					 * - `fc_substep_text_display_value_show_field_label_radio`
					 * - `fc_substep_text_display_value_show_field_label_select`
					 * - `fc_substep_text_display_value_show_field_label_textarea`
					 *
					 * @since 1.5.1
					 *
					 * @param bool $show_field_label Whether to include the field label in the review text.
					 */
					$field_display_value = $this->get_field_display_value_with_pattern( $field_display_value, $field_key, $field_args, $field_label, apply_filters( "fc_substep_text_display_value_show_field_label_{$field_type}", $show_field_label ) );
					break;
				case 'country':
				case 'state':
				case 'radio':
				case 'select':
					/**
					 * Filters whether the substep review text includes the label for a field type.
					 *
					 * The dynamic portion of the hook name, `$field_type`, refers to the checkout field type.
					 * Custom field types also receive this hook.
					 * Possible hook names include:
					 *
					 * - `fc_substep_text_display_value_show_field_label_text`
					 * - `fc_substep_text_display_value_show_field_label_password`
					 * - `fc_substep_text_display_value_show_field_label_datetime`
					 * - `fc_substep_text_display_value_show_field_label_datetime-local`
					 * - `fc_substep_text_display_value_show_field_label_date`
					 * - `fc_substep_text_display_value_show_field_label_month`
					 * - `fc_substep_text_display_value_show_field_label_time`
					 * - `fc_substep_text_display_value_show_field_label_week`
					 * - `fc_substep_text_display_value_show_field_label_email`
					 * - `fc_substep_text_display_value_show_field_label_url`
					 * - `fc_substep_text_display_value_show_field_label_tel`
					 * - `fc_substep_text_display_value_show_field_label_number`
					 * - `fc_substep_text_display_value_show_field_label_checkbox`
					 * - `fc_substep_text_display_value_show_field_label_country`
					 * - `fc_substep_text_display_value_show_field_label_state`
					 * - `fc_substep_text_display_value_show_field_label_radio`
					 * - `fc_substep_text_display_value_show_field_label_select`
					 * - `fc_substep_text_display_value_show_field_label_textarea`
					 *
					 * @since 1.5.1
					 *
					 * @param bool $show_field_label Whether to include the field label in the review text.
					 */
					$field_display_value = $this->get_field_display_value_from_field_options( $field_value, $field_key, $field_args, $field_label, apply_filters( "fc_substep_text_display_value_show_field_label_{$field_type}", $show_field_label ) );
					break;
				default:
					$field_display_value = $this->get_field_display_value_from_array( $field_display_value );
					/**
					 * Filters whether the substep review text includes the label for a field type.
					 *
					 * The dynamic portion of the hook name, `$field_type`, refers to the checkout field type.
					 * Custom field types also receive this hook.
					 * Possible hook names include:
					 *
					 * - `fc_substep_text_display_value_show_field_label_text`
					 * - `fc_substep_text_display_value_show_field_label_password`
					 * - `fc_substep_text_display_value_show_field_label_datetime`
					 * - `fc_substep_text_display_value_show_field_label_datetime-local`
					 * - `fc_substep_text_display_value_show_field_label_date`
					 * - `fc_substep_text_display_value_show_field_label_month`
					 * - `fc_substep_text_display_value_show_field_label_time`
					 * - `fc_substep_text_display_value_show_field_label_week`
					 * - `fc_substep_text_display_value_show_field_label_email`
					 * - `fc_substep_text_display_value_show_field_label_url`
					 * - `fc_substep_text_display_value_show_field_label_tel`
					 * - `fc_substep_text_display_value_show_field_label_number`
					 * - `fc_substep_text_display_value_show_field_label_checkbox`
					 * - `fc_substep_text_display_value_show_field_label_country`
					 * - `fc_substep_text_display_value_show_field_label_state`
					 * - `fc_substep_text_display_value_show_field_label_radio`
					 * - `fc_substep_text_display_value_show_field_label_select`
					 * - `fc_substep_text_display_value_show_field_label_textarea`
					 *
					 * @since 1.5.1
					 *
					 * @param bool $show_field_label Whether to include the field label in the review text.
					 */
					$field_display_value = $this->get_field_display_value_with_pattern( $field_display_value, $field_key, $field_args, $field_label, apply_filters( "fc_substep_text_display_value_show_field_label_{$field_type}", $show_field_label ) );
					break;
			}
		}

		/**
		 * Filters the substep review display value for a checkout field type.
		 *
		 * The dynamic portion of the hook name, `$field_type`, refers to the checkout field type.
		 * The field-key hook runs after this one.
		 * Possible hook names include:
		 *
		 * - `fc_substep_text_display_value_text`
		 * - `fc_substep_text_display_value_password`
		 * - `fc_substep_text_display_value_datetime`
		 * - `fc_substep_text_display_value_datetime-local`
		 * - `fc_substep_text_display_value_date`
		 * - `fc_substep_text_display_value_month`
		 * - `fc_substep_text_display_value_time`
		 * - `fc_substep_text_display_value_week`
		 * - `fc_substep_text_display_value_email`
		 * - `fc_substep_text_display_value_url`
		 * - `fc_substep_text_display_value_tel`
		 * - `fc_substep_text_display_value_number`
		 * - `fc_substep_text_display_value_checkbox`
		 * - `fc_substep_text_display_value_country`
		 * - `fc_substep_text_display_value_state`
		 * - `fc_substep_text_display_value_radio`
		 * - `fc_substep_text_display_value_select`
		 * - `fc_substep_text_display_value_textarea`
		 *
		 * @since 1.5.1
		 *
		 * @param string $field_display_value Value prepared for display in the substep review text.
		 * @param mixed  $field_value         Submitted field value.
		 * @param string $field_key           Checkout field key.
		 * @param array  $field_args          Checkout field arguments.
		 */
		$field_display_value = apply_filters( 'fc_substep_text_display_value_' . $field_type, $field_display_value, $field_value, $field_key, $field_args );
		/**
		 * Filters the substep review display value for one checkout field.
		 *
		 * The dynamic portion of the hook name, `$field_key`, refers to the checkout field key,
		 * for example `billing_email` or `shipping_city`. This runs after the field-type hook.
		 *
		 * @since 1.5.0
		 *
		 * @param string $field_display_value Value prepared for display in the substep review text.
		 * @param mixed  $field_value         Submitted field value.
		 * @param string $field_key           Checkout field key.
		 * @param array  $field_args          Checkout field arguments.
		 */
		$field_display_value = apply_filters( 'fc_substep_text_display_value_' . $field_key, $field_display_value, $field_value, $field_key, $field_args );

		return $field_display_value;
	}



	/**
	 * Get list of custom field keys to be added to the formatted address replacements.
	 * Field keys may include the field group prefixes, which will be removed before adding the replacements.
	 */
	public function get_formatted_address_replacements_custom_field_keys() {
		/**
		 * Filters the custom field keys added to formatted address replacements.
		 *
		 * @since 3.1.6
		 *
		 * @param array $value Value to filter. Default empty array.
		 */
		return apply_filters( 'fc_formatted_address_replacements_custom_field_keys', array() );
	}

	/**
	 * Add custom field replacements to formatted addresses.
	 *
	 * @param   array  $replacements  Formatted address replacements.
	 * @param   array  $args          The address formatting arguments.
	 */
	public function add_custom_fields_formatted_address_replacements( $replacements, $args ) {
		// Get custom field keys
		$custom_field_keys = $this->get_formatted_address_replacements_custom_field_keys();

		// Iterate custom field keys
		foreach ( $custom_field_keys as $field_key ) {
			// Get field key removing the field group prefixes
			$key = str_replace( 'shipping_', '', $field_key );
			$key = str_replace( 'billing_', '', $key );

			// Add replacement values
			if ( isset( $args[ $field_key ] ) ) {
				// With data from full field key
				$replacements['{'.$key.'}'] = isset( $args[ $field_key ] ) ? $args[ $field_key ] : '';
			}
			else {
				// With data from short field key
				$replacements['{'.$key.'}'] = isset( $args[ $key ] ) ? $args[ $key ] : '';
			}
		}

		return $replacements;
	}



	/**
	 * Get the address substep review text for the address type.
	 * 
	 * @param   string  $address_type  The address type.
	 */
	public function get_substep_text_formatted_address_text_line( $address_type ) {
		// Get field prefix
		$substep_id = 'shipping' === $address_type ? 'shipping_address' : 'billing_address';
		$field_key_prefix = $address_type . '_';

		// Get field keys from checkout fields
		$address_data = array();
		$fields = WC()->checkout()->get_checkout_fields( $address_type );
		$field_keys = array_keys( $fields );

		// Get contact step fields
		$contact_field_ids = $this->get_contact_step_display_field_ids();

		// Get data from checkout fields
		foreach ( $field_keys as $field_key ) {
			// Skip fields moved to the contact step
			if ( in_array( $field_key, $contact_field_ids ) ) { continue; }

			// Get field key
			$address_field_key = str_replace( $field_key_prefix, '', $field_key );

			// Set field value to the address data
			$field_value = WC()->checkout()->get_value( $field_key );
			$field_display_value = $this->get_field_display_value( $field_value, $field_key, $fields[ $field_key ] );
			$address_data[ $address_field_key ] = null !== $field_display_value ? $field_display_value : '';
		}

		// Filter address data
		/**
		 * Filters the address data used to build a substep review text line.
		 *
		 * The dynamic portion of the hook name, `$address_type`, refers to the address type.
		 * Possible hook names include:
		 *
		 * - `fc_billing_substep_text_address_data`
		 * - `fc_shipping_substep_text_address_data`
		 *
		 * @since 1.5.0
		 *
		 * @param array $address_data Address data used to format the substep review text.
		 */
		$address_data = apply_filters( 'fc_' . $address_type . '_substep_text_address_data', $address_data );

		// Bail if no address data
		if ( empty( $address_data ) ) { return $this->get_no_substep_review_text_notice( $substep_id ); }

		return WC()->countries->get_formatted_address( $address_data );
	}

	/**
	 * Add the address substep review text lines for the address type.
	 * 
	 * @param   string  $address_type  The address type.
	 * @param   array   $review_text_lines  The list of lines to show in the substep review text.
	 */
	public function get_substep_text_lines_address_type( $address_type, $review_text_lines = array() ) {
		// Bail if not an array
		if ( ! is_array( $review_text_lines ) ) { return $review_text_lines; }

		// Add formatted address line
		$review_text_lines[] = $this->get_substep_text_formatted_address_text_line( $address_type );

		return $review_text_lines;
	}

	/**
	 * Get the list of field keys for extra fields to skip in the address substep review text.
	 *
	 * @param   string  $address_type   The address type.
	 */
	public function get_substep_text_extra_fields_skip_list( $address_type ) {
		// Get contact step fields
		$contact_field_ids = $this->get_contact_step_display_field_ids();

		// Get custom fields for address replacements
		$custom_field_keys = $this->get_formatted_address_replacements_custom_field_keys();

		// Maybe add address type to custom fields keys
		foreach( $custom_field_keys as $index => $field_key ) {
			// Skip if already has address type
			if ( 0 === strpos( $field_key, 'shipping_' ) || 0 === strpos( $field_key, 'billing_' ) ) { continue; }

			// Add address type to field key
			$custom_field_keys[ $index ] = $address_type . '_' . $field_key;
		}

		// Return list of field keys to skip
		/**
		 * Filters the field keys skipped in the address substep review text.
		 *
		 * The dynamic portion of the hook name, `$address_type`, refers to the address type.
		 * Possible hook names include:
		 *
		 * - `fc_substep_text_shipping_address_field_keys_skip_list`
		 * - `fc_substep_text_billing_address_field_keys_skip_list`
		 *
		 * @since 1.5.0
		 *
		 * @param array $skip_list Field keys to skip.
		 */
		return apply_filters( "fc_substep_text_{$address_type}_address_field_keys_skip_list", array_merge( $contact_field_ids, $custom_field_keys, array(
			$address_type . '_first_name',
			$address_type . '_last_name',
			$address_type . '_company',
			$address_type . '_country',
			$address_type . '_address_1',
			$address_type . '_address_2',
			$address_type . '_city',
			$address_type . '_state',
			$address_type . '_postcode',
			$address_type . '_phone',
			$address_type . '_email',
		) ) );
	}

	/**
	 * Add the address substep review text lines for extra fields of the address type.
	 * 
	 * @param   string  $address_type  The address type.
	 * @param   array   $review_text_lines  The list of lines to show in the substep review text.
	 */
	public function get_substep_text_lines_extra_fields_address_type( $address_type, $review_text_lines = array() ) {
		// Bail if not an array
		if ( ! is_array( $review_text_lines ) ) { return $review_text_lines; }

		// Initialize variables
		$address_type_alt = 'billing' === $address_type ? 'shipping' : 'billing';
		/**
		 * Filters whether to show the "same as the other address" notice in a substep review text.
		 *
		 * The dynamic portions of the hook name, `$address_type` and `$address_type_alt`, refer to
		 * the current address type and the opposite address type.
		 * Possible hook names include:
		 *
		 * - `fc_billing_same_as_shipping_display_substep_review_text_notice`
		 * - `fc_shipping_same_as_billing_display_substep_review_text_notice`
		 *
		 * @since 3.1.10
		 *
		 * @param bool $value Value to filter. Default true.
		 */
		$is_same_as_address_notice_displayed = $this->{"is_{$address_type}_same_as_{$address_type_alt}"}() && true === apply_filters( "fc_{$address_type}_same_as_{$address_type_alt}_display_substep_review_text_notice", true );

		// Get address fields
		$address_fields = WC()->checkout()->get_checkout_fields( $address_type );

		// Define list of address fields to skip as the formatted address has already been added
		$field_keys_skip_list = $this->get_substep_text_extra_fields_skip_list( $address_type );

		// Get list of field keys that are only present in the current address type
		$address_type_only_field_keys = $this->{"get_{$address_type}_only_fields_keys"}();

		foreach ( $field_keys_skip_list as $field_key_index => $field_key_skipped ) {
			// Skip if the field key for a skipped field is not present in the address type only field keys list
			if ( ! in_array( $field_key_skipped, $address_type_only_field_keys ) ) { continue; }

			// Skip if the address section is not displayed with the "same as" address notice
			if ( ! $is_same_as_address_notice_displayed ) { continue; }

			// Remove from skipped fields list
			unset( $field_keys_skip_list[ $field_key_index ] );
		}

		// Handle name fields as a single line
		$name_field_keys = array(
			$address_type . '_first_name',
			$address_type . '_last_name',
		);
		$has_added_name_fields_as_single_line = false;

		// Add extra fields lines
		foreach ( $address_fields as $field_key => $field_args ) {
			// Skip some fields
			if ( in_array( $field_key, $field_keys_skip_list ) ) { continue; }

			// Maybe skip other name fields if already added as a single line
			if ( in_array( $field_key, $name_field_keys ) && $has_added_name_fields_as_single_line ) { continue; }

			// Maybe add name fields as a single line, then skip to next field
			if ( in_array( $field_key, $name_field_keys ) ) {
				// Get value for all name fields
				$name_field_values = array();
				foreach ( $address_fields as $field_key_2 => $field_args_2 ) {
					// Skip fields not in the name fields list
					if ( ! in_array( $field_key_2, $name_field_keys ) ) { continue; }

					// Get field display value
					$field_value = WC()->checkout()->get_value( $field_key_2 );
					$field_display_value = $this->get_field_display_value( $field_value, $field_key_2, $field_args_2 );

					// Maybe add field
					if ( ! empty( $field_display_value ) ) {
						$name_field_values[] = $field_display_value;
					}
				}

				// Add name fields as a single line
				$review_text_lines[] = implode( ' ', $name_field_values );
				$has_added_name_fields_as_single_line = true;
				continue;
			}

			// Get field display value
			$field_value = WC()->checkout()->get_value( $field_key );
			$field_display_value = $this->get_field_display_value( $field_value, $field_key, $field_args );

			// Maybe add field
			if ( ! empty( $field_display_value ) ) {
				$review_text_lines[] = $field_display_value;
			}
		}

		return $review_text_lines;
	}



	/**
	 * Add the shipping address substep review text lines.
	 * 
	 * @param  array  $review_text_lines  The list of lines to show in the substep review text.
	 */
	public function add_substep_text_lines_shipping_address( $review_text_lines = array() ) {
		// Maybe display shipping same as billing notice
		/**
		 * Filters whether the shipping substep review text shows the same-as-billing notice.
		 *
		 * @since 3.1.0
		 *
		 * @param bool $text Text to display. Default true.
		 */
		if ( true === apply_filters( 'fc_shipping_same_as_billing_display_substep_review_text_notice', true ) && $this->is_shipping_same_as_billing() ) {
			$review_text_lines[] = '<em>' . $this->get_option_label_shipping_same_as_billing() . '</em>';
		}
		// Otherwise, display the address data
		else {
			$review_text_lines = $this->get_substep_text_lines_address_type( 'shipping', $review_text_lines );
		}

		return $review_text_lines;
	}

	/**
	 * Add the shipping address substep review text lines.
	 * 
	 * @param  array  $review_text_lines  The list of lines to show in the substep review text.
	 */
	public function add_substep_text_lines_extra_fields_shipping_address( $review_text_lines = array() ) {
		return $this->get_substep_text_lines_extra_fields_address_type( 'shipping', $review_text_lines );
	}

	/**
	 * Get shipping address substep review text.
	 */
	public function get_substep_text_shipping_address() {
		return $this->get_substep_review_text( 'shipping_address' );
	}

	/**
	 * Add shipping address substep review text as checkout fragment.
	 *
	 * @param   array  $fragments  Checkout fragments.
	 */
	public function add_shipping_address_text_fragment( $fragments ) {
		$html = $this->get_substep_text_shipping_address();
		$fragments['.fc-step__substep-text-content--shipping_address'] = $html;
		return $fragments;
	}

	/**
	 * Output shipping address substep review text.
	 * 
	 * @param  string  $step_id     Id of the step in which the substep will be rendered.
	 * @param  string  $substep_id  Id of the substep.
	 */
	public function output_substep_text_shipping_address( $step_id, $substep_id ) {
		echo $this->get_substep_text_shipping_address();
	}



	/**
	 * Get the shipping methods available for a package after delivery-type filtering.
	 *
	 * @param  array  $rates    Shipping rates keyed by rate id.
	 * @param  array  $package  Shipping package data.
	 */
	public function get_available_shipping_methods( $rates, $package ) {
		if ( ! is_array( $rates ) ) { $rates = array(); }

		/**
		 * Filters the shipping methods available for a package.
		 *
		 * @since 5.0.0
		 *
		 * @param array $rates   Shipping rates keyed by rate id.
		 * @param array $package Shipping package data.
		 */
		$rates = apply_filters( 'fc_available_shipping_methods', $rates, $package );

		if ( ! is_array( $rates ) ) { $rates = array(); }

		return $rates;
	}

	/**
	 * Whether pickup point information should be added to the shipping method review text.
	 */
	public function is_pickup_point_info_review_text_lines_enabled() {
		/**
		 * Filters whether pickup point information is added to the shipping method review text.
		 *
		 * @since 5.0.0
		 *
		 * @param bool $enabled Whether to add the pickup point information. Default true.
		 */
		$enabled = apply_filters( 'fc_add_pickup_point_info_as_review_text_lines', true );

		/**
		 * Filters whether to skip adding pickup point information to the shipping method review text.
		 *
		 * Returning true skips the pickup point lines.
		 *
		 * @since 5.0.0
		 * @deprecated 5.0.0 Use `fc_add_pickup_point_info_as_review_text_lines` instead.
		 *
		 * @param bool $skip Whether to skip adding the pickup point information. Default false.
		 */
		$skip = apply_filters_deprecated( 'fc_skip_add_pickup_point_info_as_review_text_lines', array( false ), '5.0.0', 'fc_add_pickup_point_info_as_review_text_lines' );

		if ( true === $skip ) { return false; }

		return true === $enabled;
	}

	/**
	 * Determine if shipping package names should be displayed.
	 */
	public function is_shipping_package_name_display_enabled() {
		/**
		 * Filters whether the shipping package name is displayed.
		 *
		 * @since 1.4.1
		 *
		 * @param bool $package_name Package name. Default false.
		 */
		return apply_filters( 'fc_shipping_method_display_package_name', false );
	}

	/**
	 * Determine if shipping package contents should be displayed on substep review text.
	 */
	public function is_shipping_package_contents_substep_text_lines_enabled() {
		/**
		 * Filters the shipping method display package content substep text lines.
		 *
		 * @since 3.0.3
		 *
		 * @param bool $text Text to display. Default true.
		 */
		return apply_filters( 'fc_shipping_method_display_package_content_substep_text_lines', true );
	}

	/**
	 * Determine if shipping package destination should be displayed on substep review text.
	 * 
	 * @param  WC_Shipping_Rate|null  $method         The shipping method object.
	 * @param  int                    $package_index  The shipping package index.
	 */
	public function is_shipping_package_contents_destination_text_lines_enabled( $method = null, $package_index = 0 ) {
		/**
		 * Filters whether the package destination is included in the shipping method review text.
		 *
		 * @since 3.0.3
		 *
		 * @param bool                  $text          Text to display. Default true.
		 * @param WC_Shipping_Rate|null $method        The shipping method object.
		 * @param int                   $package_index The shipping package index.
		 */
		return apply_filters( 'fc_shipping_method_display_package_destination_substep_text_lines', true, $method, $package_index );
	}

	/**
	 * Add the shipping methods substep review text lines.
	 * 
	 * @param  array  $review_text_lines  The list of lines to show in the substep review text.
	 */
	public function add_substep_text_lines_shipping_method( $review_text_lines = array() ) {
		// Bail if not an array
		if ( ! is_array( $review_text_lines ) ) { return $review_text_lines; }

		// Get shipping packages
		$packages = WC()->shipping()->get_packages();

		// Determine if has multiple packages
		/**
		 * Filters whether the cart is treated as having multiple shipping packages.
		 *
		 * @since 3.2.5
		 *
		 * @param bool $has_multiple_packages Whether the cart has multiple shipping packages.
		 */
		$has_multiple_packages = apply_filters( 'fc_cart_has_multiple_packages', 1 < count( $packages ) );

		// Determine allowed kses attributes and tags
		$allowed_kses_attributes = array( 'span' => array( 'class' => true ), 'bdi' => array(), 'strong' => array(), 'br' => array() );

		// Iterate shipping packages
		$package_index = 0;
		foreach ( $packages as $package_key => $package ) {
			$package_review_text_lines = array();

			// Get shipping method info
			$available_methods = $this->get_available_shipping_methods( $package['rates'], $package );
			$chosen_method = isset( WC()->session->chosen_shipping_methods[ $package_index ] ) ? WC()->session->chosen_shipping_methods[ $package_index ] : '';
			$method = $available_methods && array_key_exists( $chosen_method, $available_methods ) ? $available_methods[ $chosen_method ] : null;
			$chosen_method_label = $method ? $this->get_substep_shipping_method_label( $method ) : __( 'Not selected yet.', 'fluid-checkout' );
			/**
			 * Filters the label for the shipping method substep text chosen method.
			 *
			 * @since 3.0.2
			 *
			 * @param string           $chosen_method_label Chosen method label.
			 * @param WC_Shipping_Rate $method              Method.
			 */
			$chosen_method_label = apply_filters( 'fc_shipping_method_substep_text_chosen_method_label', $chosen_method_label, $method );

			// Handle package name
			if ( $has_multiple_packages && $this->is_shipping_package_name_display_enabled() ) {
				$package_name = apply_filters( 'woocommerce_shipping_package_name', ( ( $package_index + 1 ) > 1 ) ? sprintf( _x( 'Shipping %d', 'shipping packages', 'fluid-checkout' ), ( $package_index + 1 ) ) : _x( 'Shipping', 'shipping packages', 'fluid-checkout' ), $package_index, $package );
				$package_name = '<strong>' . $package_name . '</strong>';
				$package_review_text_lines[] = wp_kses( $package_name, $allowed_kses_attributes );
			}

			// Add chosen shipping method line
			$package_review_text_lines[] = wp_kses( $chosen_method_label, $allowed_kses_attributes );

			// Handle package destination
			if ( $has_multiple_packages && $this->is_shipping_package_contents_destination_text_lines_enabled( $method, $package_index ) ) {
				// Get package destination
				$destination = array_key_exists( 'destination', $package ) && ! empty( $package[ 'destination' ] ) ? $package[ 'destination' ] : array();
				/**
				 * Filters the shipping method substep text package destination data.
				 *
				 * @since 3.0.3
				 *
				 * @param mixed            $destination   Destination.
				 * @param int              $package_index Zero-based package index.
				 * @param array            $package       Shipping package data.
				 * @param string           $chosen_method Chosen method.
				 * @param WC_Shipping_Rate $method        Method.
				 */
				$destination = apply_filters( 'fc_shipping_method_substep_text_package_destination_data', $destination, $package_index, $package, $chosen_method, $method );

				// Get formatted destination text
				$destination_text = WC()->countries->get_formatted_address( $destination, ', ' );
				/**
				 * Filters the shipping method substep text package destination text.
				 *
				 * @since 3.0.3
				 *
				 * @param string           $destination_text Destination text.
				 * @param int              $package_index    Zero-based package index.
				 * @param array            $package          Shipping package data.
				 * @param string           $chosen_method    Chosen method.
				 * @param WC_Shipping_Rate $method           Method.
				 */
				$destination_text = apply_filters( 'fc_shipping_method_substep_text_package_destination_text', $destination_text, $package_index, $package, $chosen_method, $method );

				// Add package destination line
				if ( ! empty( $destination_text ) ) {
					$package_review_text_lines[] = wp_kses( $destination_text, $allowed_kses_attributes );
				}
			}

			// Filter review text lines for the shipping package before adding the package contents
			/**
			 * Filters the shipping method substep text package review text lines before contents.
			 *
			 * @since 3.0.3
			 *
			 * @param string           $package_review_text_lines Package review text lines.
			 * @param int              $package_index             Zero-based package index.
			 * @param array            $package                   Shipping package data.
			 * @param string           $chosen_method             Chosen method.
			 * @param WC_Shipping_Rate $method                    Method.
			 */
			$package_review_text_lines = apply_filters( 'fc_shipping_method_substep_text_package_review_text_lines_before_contents', $package_review_text_lines, $package_index, $package, $chosen_method, $method );
	
			// Handle package contents
			if ( $has_multiple_packages && $this->is_shipping_package_contents_substep_text_lines_enabled() ) {
				// Get shipping package contents
				$contents = '';
				foreach ( $package[ 'contents' ] as $item_id => $values ) {
					$contents .= $values[ 'quantity' ] . ' × ' . $values[ 'data' ]->get_name() . ', ';
				}
				// Remove extra comma at the end
				$contents = trim( rtrim( $contents, ', ' ) );

				// Wrap contents in a `span` tag for small text
				$contents = '<span class="fc-step__substep-text-line--small-text">' . $contents . '</span>';

				// Add package contents line
				$package_review_text_lines[] = wp_kses( $contents, $allowed_kses_attributes );

			}

			// Filter review text lines for the shipping package
			/**
			 * Filters the shipping method substep text package review text lines.
			 *
			 * @since 3.0.3
			 *
			 * @param string           $package_review_text_lines Package review text lines.
			 * @param int              $package_index             Zero-based package index.
			 * @param array            $package                   Shipping package data.
			 * @param string           $chosen_method             Chosen method.
			 * @param WC_Shipping_Rate $method                    Method.
			 */
			$package_review_text_lines = apply_filters( 'fc_shipping_method_substep_text_package_review_text_lines', $package_review_text_lines, $package_index, $package, $chosen_method, $method );

			// Add package review text lines
			$review_text_lines = array_merge( $review_text_lines, $package_review_text_lines );

			// Increase package index
			$package_index ++;
		}

		return $review_text_lines;
	}

	/**
	 * Get shipping methods substep review text.
	 */
	public function get_substep_text_shipping_method() {
		return $this->get_substep_review_text( 'shipping_method' );
	}

	/**
	 * Add shipping methods substep review text as checkout fragment.
	 *
	 * @param   array  $fragments  Checkout fragments.
	 */
	public function add_shipping_methods_text_fragment( $fragments ) {
		$html = $this->get_substep_text_shipping_method();
		$fragments['.fc-step__substep-text-content--shipping_method'] = $html;
		return $fragments;
	}

	/**
	 * Output shipping method substep review text.
	 * 
	 * @param  string  $step_id     Id of the step in which the substep will be rendered.
	 * @param  string  $substep_id  Id of the substep.
	 */
	public function output_substep_text_shipping_method( $step_id, $substep_id ) {
		echo $this->get_substep_text_shipping_method();
	}

	/**
	 * Get shipping method substep title.
	 */
	public function get_substep_title_shipping_method() {
		return $this->get_substep_title_html( 'shipping_method' );
	}

	/**
	 * Add shipping method substep title as checkout fragment.
	 *
	 * @param array $fragments Checkout fragments.
	 */
	public function add_shipping_method_title_fragment( $fragments ) {
		$html = $this->get_substep_title_shipping_method();
		$fragments[ '.fc-step__substep-title--shipping_method' ] = $html;
		return $fragments;
	}



	/**
	 * Determines if the substep order notes should be rendered.
	 */
	public function should_render_substep_order_notes() {
		// Bail if not on checkout page
		if ( ! $this->is_checkout_page_or_fragment() ) { return false; }

		// Get checkout fields
		$all_fields = WC()->checkout()->get_checkout_fields();

		// Bail if the additional order fields group is not present
		if ( ! in_array( 'order', array_keys( $all_fields ) ) ) { return false; }

		// Get additional order fields
		$additional_order_fields = WC()->checkout()->get_checkout_fields( 'order' );

		// Bail if no additional order fields are present
		if ( ! is_array( $additional_order_fields ) || 0 == count( $additional_order_fields ) || ! apply_filters( 'woocommerce_enable_order_notes_field', 'yes' === FluidCheckout_Settings::instance()->get_option( 'woocommerce_enable_order_comments' ) ) ) { return false; }

		// Otherwise, should render the substep
		return true;
	}

	/**
	 * Add the order notes substep review text lines.
	 * 
	 * @param  array  $review_text_lines  The list of lines to show in the substep review text.
	 */
	public function add_substep_text_lines_order_notes( $review_text_lines = array() ) {
		// Bail if not an array
		if ( ! is_array( $review_text_lines ) ) { return $review_text_lines; }

		// Get order notes
		$order_notes = WC()->checkout()->get_value( 'order_comments' );

		// The order notes value
		if ( ! empty( $order_notes ) ) {
			$review_text_lines[] = $order_notes;
		}

		return $review_text_lines;
	}

	/**
	 * Get order notes substep review text.
	 */
	public function get_substep_text_order_notes() {
		return $this->get_substep_review_text( 'order_notes' );
	}

	/**
	 * Add order notes substep review text as checkout fragment.
	 *
	 * @param   array  $fragments  Checkout fragments.
	 */
	public function add_order_notes_text_fragment( $fragments ) {
		$html = $this->get_substep_text_order_notes();
		$fragments['.fc-step__substep-text-content--order_notes'] = $html;
		return $fragments;
	}

	/**
	 * Output order notes substep review text.
	 */
	public function output_substep_text_order_notes() {
		echo $this->get_substep_text_order_notes();
	}



	/**
	 * Determines if all required data for the order notes substep has been provided.
	 *
	 * @return  boolean  `true` if the user has provided all the required data for this substep, `false` otherwise. Defaults to `true`.
	 */
	public function is_substep_complete_order_notes() {
		// Initialize variables
		$substep_id = 'order_notes';
		$is_substep_complete = true;

		/**
		 * Filters whether a checkout substep is complete.
		 *
		 * The dynamic portion of the hook name, `$substep_id`, refers to the checkout substep ID.
		 * Additional hook names are created for substeps registered by other plugins.
		 * Possible hook names include:
		 *
		 * - `fc_is_substep_complete_contact`
		 * - `fc_is_substep_complete_shipping_address`
		 * - `fc_is_substep_complete_shipping_method`
		 * - `fc_is_substep_complete_order_notes`
		 * - `fc_is_substep_complete_billing_address`
		 * - `fc_is_substep_complete_payment`
		 * - `fc_is_substep_complete_coupon_codes`
		 *
		 * @since 4.0.0
		 *
		 * @param bool $is_substep_complete Whether the substep is complete.
		 */
		return apply_filters( 'fc_is_substep_complete_' . $substep_id, $is_substep_complete );
	}



	/**
	 * Determines if all required data for the shipping address substep has been provided.
	 *
	 * @return  boolean  `true` if the user has provided all the required data for this substep, `false` otherwise. Defaults to `true`.
	 */
	public function is_substep_complete_shipping_address() {
		// Initialize variables
		$substep_id = 'shipping_address';
		$is_substep_complete = true;

		// Check required data for shipping address
		if ( WC()->cart->needs_shipping_address() ) {
			// Get shipping country
			$shipping_country = WC()->customer->get_shipping_country();

			// Try get value from session
			$shipping_country_session = $this->get_checkout_field_value_from_session( 'shipping_country' );
			if ( isset( $shipping_country_session ) && ! empty( $shipping_country_session ) ) {
				$shipping_country = $shipping_country_session;
			}

			// Get address fields for country
			$address_fields = WC()->countries->get_address_fields( $shipping_country, 'shipping_' );

			// Get fields skip list
			/**
			 * Filters whether substep complete shipping address field keys skip list.
			 *
			 * @since 4.0.0
			 *
			 * @param mixed $get_contact_step_display_field_ids Get contact step display field ids.
			 */
			$step_complete_field_keys_skip_list = apply_filters( 'fc_is_substep_complete_shipping_address_field_keys_skip_list', $this->get_contact_step_display_field_ids() );

			// Check each required country field
			foreach ( $address_fields as $field_key => $field ) {
				// Skip checking some fields
				if ( in_array( $field_key, $step_complete_field_keys_skip_list ) ) { continue; }

				// Check required fields
				// Use loose comparison for `required` attribute to allow type casting as some plugins use `1` instead of `true` to set fields as required.
				if ( array_key_exists( 'required', $field ) && true == $field[ 'required' ] && empty( WC()->checkout()->get_value( $field_key ) ) ) {
					$is_substep_complete = false;
					break;
				}
			}
		}

		/**
		 * Filters whether a checkout substep is complete.
		 *
		 * The dynamic portion of the hook name, `$substep_id`, refers to the checkout substep ID.
		 * Additional hook names are created for substeps registered by other plugins.
		 * Possible hook names include:
		 *
		 * - `fc_is_substep_complete_contact`
		 * - `fc_is_substep_complete_shipping_address`
		 * - `fc_is_substep_complete_shipping_method`
		 * - `fc_is_substep_complete_order_notes`
		 * - `fc_is_substep_complete_billing_address`
		 * - `fc_is_substep_complete_payment`
		 * - `fc_is_substep_complete_coupon_codes`
		 *
		 * @since 4.0.0
		 *
		 * @param bool $is_substep_complete Whether the substep is complete.
		 */
		return apply_filters( 'fc_is_substep_complete_' . $substep_id, $is_substep_complete );
	}

	/**
	 * Determines if all required data for the shipping method substep has been provided.
	 *
	 * @return  boolean  `true` if the user has provided all the required data for this substep, `false` otherwise. Defaults to `true`.
	 */
	public function is_substep_complete_shipping_method() {
		// Initialize variables
		$substep_id = 'shipping_method';
		$is_substep_complete = true;

		// Check chosen shipping method
		$packages = WC()->shipping()->get_packages();
		foreach ( $packages as $i => $package ) {
			$available_methods = $package['rates'];
			$chosen_method = isset( WC()->session->chosen_shipping_methods[ $i ] ) ? WC()->session->chosen_shipping_methods[ $i ] : '';
			if ( ! $chosen_method || empty( $chosen_method ) ) {
				$is_substep_complete = false;
				break;
			}
		}

		/**
		 * Filters whether a checkout substep is complete.
		 *
		 * The dynamic portion of the hook name, `$substep_id`, refers to the checkout substep ID.
		 * Additional hook names are created for substeps registered by other plugins.
		 * Possible hook names include:
		 *
		 * - `fc_is_substep_complete_contact`
		 * - `fc_is_substep_complete_shipping_address`
		 * - `fc_is_substep_complete_shipping_method`
		 * - `fc_is_substep_complete_order_notes`
		 * - `fc_is_substep_complete_billing_address`
		 * - `fc_is_substep_complete_payment`
		 * - `fc_is_substep_complete_coupon_codes`
		 *
		 * @since 4.0.0
		 *
		 * @param bool $is_substep_complete Whether the substep is complete.
		 */
		return apply_filters( 'fc_is_substep_complete_' . $substep_id, $is_substep_complete );
	}



	/**
	 * Output "ship to different address" hidden field.
	 */
	public function output_ship_to_different_address_hidden_field() {
		?>
		<div id="ship-to-different-address" class="fc-hidden">
			<input id="ship-to-different-address-checkbox" name="ship_to_different_address" type="checkbox" checked value="1" tabindex="-1" aria-hidden="true" aria-label="<?php echo esc_attr( __( 'Ship to a different address?', 'woocommerce' ) ); ?>" />
		</div>
		<?php
	}

	/**
	 * Set to always ship to shipping address.
	 */
	public function set_ship_to_different_address_true() {
		return 1;
	}



	/**
	 * Check whether automatic selection of the shipping method is prevented.
	 *
	 * Defaults to `false`. Code can prevent selection with `fc_prevent_shipping_method_autoselect`.
	 * `fc_shipping_methods_disable_auto_select` is deprecated: a truthy value does not prevent selection.
	 *
	 * @param  string  $default        Default shipping method.
	 * @param  array   $rates          Shipping rates.
	 * @param  string  $chosen_method  Chosen method id.
	 */
	public function is_prevent_shipping_method_autoselect_enabled( $default = '', $rates = array(), $chosen_method = '' ) {
		// Original polarity: a truthy value does not prevent selection. Default true because prevention is off.
		$do_not_prevent = true;

		/**
		 * Filters whether WooCommerce should keep its automatic shipping method selection.
		 *
		 * A truthy value means do not prevent automatic selection. Return `false` to prevent it.
		 *
		 * @since 4.0.0
		 * @deprecated 5.0.0 Use `fc_prevent_shipping_method_autoselect` instead.
		 *
		 * @param bool   $do_not_prevent Whether to keep the default shipping method. Default `true`.
		 * @param string $default        Default shipping method.
		 * @param array  $rates          Shipping rates.
		 * @param string $chosen_method  Chosen method id.
		 */
		$do_not_prevent = apply_filters_deprecated( 'fc_shipping_methods_disable_auto_select', array( $do_not_prevent, $default, $rates, $chosen_method ), '5.0.0', 'fc_prevent_shipping_method_autoselect' );

		/**
		 * Filters whether automatic selection of the first shipping method is prevented.
		 *
		 * Return `true` to prevent auto-selecting a shipping method. Default `false`.
		 *
		 * @since 5.0.0
		 *
		 * @param bool   $should_prevent Whether to prevent automatic selection. Default `false`.
		 * @param string $default        Default shipping method.
		 * @param array  $rates          Shipping rates.
		 * @param string $chosen_method  Chosen method id.
		 */
		return apply_filters( 'fc_prevent_shipping_method_autoselect', ! $do_not_prevent, $default, $rates, $chosen_method );
	}

	/**
	 * Maybe prevent autoselect shipping method.
	 * 
	 * @param string $default Default shipping method.
	 * @param array  $rates   Shipping rates.
	 * @param string $chosen_method Chosen method id.
	 */
	public function maybe_prevent_autoselect_shipping_method( $default, $rates, $chosen_method ) {
		// Bail when prevention is off, and leave the current choice unchanged for a later callback.
		if ( ! $this->is_prevent_shipping_method_autoselect_enabled( $default, $rates, $chosen_method ) ) { return $default; }

		// Maybe prevent autoselect if chosen method is not in available methods
		if ( empty( $chosen_method ) || ! array_key_exists( $chosen_method, $rates ) ) {
			return false;
		}

		// Otherwise, keep the customer's chosen method
		return $chosen_method;
	}



	/**
	 * Maybe add shipping method option description from WooCommerce.
	 * 
	 * @param  string            $shipping_method_description  Shipping method description.
	 * @param  WC_Shipping_Rate  $method                       Shipping method rate data.
	 */
	public function maybe_add_shipping_method_option_description( $shipping_method_description, $method ) {
		// Bail if class methods are not available
		if ( ! method_exists( $method, 'get_delivery_time' ) || ! method_exists( $method, 'get_description' ) ) { return $shipping_method_description; }

		// Initialize variables
		$new_description = '';

		// Get optional shipping method data
		$delivery_time = $method->get_delivery_time();
		$description = $method->get_description();

		// Maybe add delivery time
		if ( ! empty( $delivery_time ) ) {
			// Get delivery time text
			$delivery_time = '<span class="fc-shipping-method__delivery-time">' . wp_kses_post( trim( $delivery_time ) ) . '</span>';

			// Add delivery time
			$new_description .= $delivery_time;
		}

		// Maybe add description after existing description
		if ( ! empty( $description ) ) {
			// Get description text
			$description = wp_kses_post( trim( $description ) ); // Does not need wrapper

			// Maybe add line break to description if existing description is not empty
			if ( ! empty( $new_description ) ) {
				$new_description .= ' <br>'; // Intentionally add a space before `<br>`
			}

			// Add description after existing description
			$new_description .= $description;
		}

		// Maybe add new description to shipping method description
		if ( ! empty( $shipping_method_description ) ) {
			// Maybe add line break to description if existing description is not empty
			if ( ! empty( $new_description ) ) {
				$new_description .= ' <br>'; // Intentionally add a space before `<br>`
			}

			// Add existing description
			$new_description .= $shipping_method_description;
		}

		return $new_description;
	}



	/**
	 * Get the visibility state for each shipping step substep.
	 *
	 * @return  array  Associative array of `substep_id => 'yes'|'no'` visibility values.
	 */
	public function get_shipping_step_substep_visibility() {
		// Define default visibility, all shipping substeps visible
		$visibility = array(
			'shipping_address'    => 'yes',
			'shipping_method'     => 'yes',
		);

		// Maybe hide shipping substeps when the cart does not need shipping
		if ( WC()->cart && ! WC()->cart->needs_shipping() ) {
			// Hide the shipping method substep
			$visibility[ 'shipping_method' ] = 'no';

			// Hide the shipping address so virtual-only carts show billing alone
			$visibility[ 'shipping_address' ] = 'no';
		}

		/**
		 * Filter the visibility of the shipping step substeps, as `yes` or `no` for each substep ID.
		 */
		return apply_filters( 'fc_shipping_step_substep_visibility', $visibility );
	}



	/**
	 * Change the shipping method substep attributes from the shipping visibility map.
	 *
	 * @param   array   $substep_attributes  HTML attributes for the substep element.
	 * @param   string  $context             Context in which the substep is being output for.
	 */
	public function change_substep_attributes_shipping_method( $substep_attributes, $context = 'checkout' ) {
		// Bail if not on checkout context
		if ( 'checkout' !== $context ) { return $substep_attributes; }

		// Get computed visibility for the shipping method substep
		$visibility = $this->get_shipping_step_substep_visibility();

		// Get current visibility from other plugins
		$current_visible = array_key_exists( 'data-substep-visible', $substep_attributes ) ? $substep_attributes[ 'data-substep-visible' ] : 'yes';

		// Prefer hidden when either the visibility map or another plugin requires it
		// Matches the JS "any no wins" rule for `.fc-substep-visible-state` fields
		$substep_attributes[ 'data-substep-visible' ] = ( 'no' === $visibility[ 'shipping_method' ] || 'no' === $current_visible ) ? 'no' : 'yes';

		return $substep_attributes;
	}

	/**
	 * Output substep state hidden fields for shipping methods.
	 */
	public function output_substep_state_hidden_fields_shipping_methods() {
		// Get computed visibility for the shipping method substep
		$visibility = $this->get_shipping_step_substep_visibility();

		// Output substep visibility state hidden field
		echo '<input class="fc-substep-visible-state" type="hidden" value="' . esc_attr( $visibility[ 'shipping_method' ] ) . '" />';

		// Bail if shipping method substep should be hidden
		if ( 'no' === $visibility[ 'shipping_method' ] ) { return; }

		// Get shipping packages
		$packages = WC()->shipping()->get_packages();

		// Iterate shipping packages
		foreach ( $packages as $i => $package ) {
			// Get shipping method info
			$chosen_method = isset( WC()->session->chosen_shipping_methods[ $i ] ) ? WC()->session->chosen_shipping_methods[ $i ] : '';

			// Maybe output hidden field to set the shipping method substep as expanded
			// if no shipping method has been selected, then break.
			if ( empty( $chosen_method ) ) {
				echo '<input class="fc-substep-expanded-state" type="hidden" value="yes" />';
				break;
			}
		}
	}



	/**
	 * Check whether the billing address is displayed before the shipping address.
	 */
	public function is_billing_address_before_shipping_address() {
		// Define default value
		$is_billing_before_shipping = false;
		/**
		 * Filters whether the billing address is displayed before the shipping address.
		 *
		 * @since 3.1.0
		 *
		 * @param bool $is_billing_before_shipping Is billing before shipping.
		 */
		return apply_filters( 'fc_is_billing_address_before_shipping_address', $is_billing_before_shipping );
	}

	/**
	 * Check whether the billing address is forced to be the same as the shipping address.
	 */
	public function is_billing_forced_same_as_shipping() {
		// Define default value
		$is_billing_forced_same_as_shipping = false;
		/**
		 * Filters whether the billing address is forced to match the shipping address.
		 *
		 * @since 3.1.0
		 *
		 * @param bool $is_billing_forced_same_as_shipping Is billing forced same as shipping.
		 */
		return apply_filters( 'fc_is_billing_address_forced_same_as_shipping_address', $is_billing_forced_same_as_shipping );
	}

	/**
	 * Get hook priority for the billing step.
	 */
	public function get_billing_step_hook_priority() {
		// Define default priority
		$step_priority = 30;
		/**
		 * Filters the priority of the billing checkout step.
		 *
		 * @since 3.1.0
		 *
		 * @param mixed $step_priority Step priority.
		 */
		return apply_filters( 'fc_billing_step_hook_priority', $step_priority );
	}

	/**
	 * Get hook priority for the billing address substep.
	 */
	public function get_billing_address_substep_position_args() {
		// Define substep position and priority for each positioning option
		/**
		 * Filters the step and priority used to place the billing address substep.
		 *
		 * @since 4.0.0
		 *
		 * @param array $value Value to filter.
		 */
		$substep_position_args = apply_filters( 'fc_billing_address_substep_position_args', array(
			'step_after_shipping'        => array( 'step_id' => 'billing', 'priority' => 10 ),
			// PRO: Step position and priority for other positioning options are added from the PRO plugin.
			// This ensures that the Lite plugin will fall back to the default option
			// in case the PRO plugin is not active and a PRO only option as previously selected.
		) );

		// Get selected position for billing address
		$position = FluidCheckout_Settings::instance()->get_option( 'fc_pro_checkout_billing_address_position' );
		if ( ! array_key_exists( $position, $substep_position_args ) ) {
			$position = FluidCheckout_Settings::instance()->get_option_default( 'fc_pro_checkout_billing_address_position' );
		}

		// Get hook priority for the selected position
		$hook_priority = $substep_position_args[ $position ];

		return $hook_priority;
	}



	/**
	 * Get the position of the shipping methods section relative to the shipping address.
	 *
	 * An unsaved option uses the settings default. A saved value that is not
	 * `before_shipping_address` or `after_shipping_address` uses that same default.
	 *
	 * @since 5.0.0
	 *
	 * @return  string  `before_shipping_address` or `after_shipping_address`.
	 */
	public function get_shipping_methods_substep_position() {
		// Define accepted values
		$accepted_values = array(
			'before_shipping_address',
			'after_shipping_address',
		);

		// Get current value. Unsaved options use the settings default.
		$current_value = FluidCheckout_Settings::instance()->get_option( 'fc_shipping_methods_substep_position' );

		// Use the settings default when the saved value is missing or not allowed
		if ( ! in_array( $current_value, $accepted_values, true ) ) {
			$current_value = FluidCheckout_Settings::instance()->get_option_default( 'fc_shipping_methods_substep_position' );
		}

		// Fall back when the settings default itself is not an accepted value
		if ( ! in_array( $current_value, $accepted_values, true ) ) {
			$current_value = 'before_shipping_address';
		}

		return $current_value;
	}

	/**
	 * Get hook priority for the shipping address substep.
	 */
	public function get_shipping_address_hook_priority() {
		$priority = 10;

		// Change priority depending on the settings
		if ( 'before_shipping_address' === $this->get_shipping_methods_substep_position() ) {
			$priority = 20;
		}

		return $priority;
	}

	/**
	 * Get hook priority for the shipping methods substep.
	 */
	public function get_shipping_methods_hook_priority() {
		$priority = 20;

		// Change priority depending on the settings
		if ( 'before_shipping_address' === $this->get_shipping_methods_substep_position() ) {
			$priority = 10;
		}

		return $priority;
	}



	/**
	 * Get shipping methods available markup.
	 *
	 * @access public
	 */
	public function get_shipping_methods_available() {
		// Ensure shipping packages are calculated
		WC()->shipping()->calculate_shipping( WC()->cart->get_shipping_packages() );

		// Calculate shipping before totals. This will ensure any shipping methods that affect things like taxes are chosen prior to final totals being calculated. Ref: #22708.
		WC()->cart->calculate_shipping();
		WC()->cart->calculate_totals();

		// Get shipping packages
		$packages = WC()->shipping->get_packages();
		/**
		 * Filters whether the cart is treated as having multiple shipping packages.
		 *
		 * @since 3.2.5
		 *
		 * @param bool $has_multiple_packages Whether the cart has multiple shipping packages.
		 */
		$has_multiple_packages = apply_filters( 'fc_cart_has_multiple_packages', 1 < count( $packages ) );

		// Start output buffering
		ob_start();

		// Output start tag for shipping methods packages
		echo '<div class="fc-shipping-method__packages">';

		// Do action before packages inside
		/**
		 * Fires inside the shipping methods section, before the packages.
		 *
		 * @since 1.6.0
		 */
		do_action( 'fc_shipping_methods_before_packages_inside' );

		// Initialize first item flag
		$first_item = true;

		// Iterate shipping packages
		foreach ( $packages as $i => $package ) {
			// Get chosen shipping method
			$chosen_method = isset( WC()->session->chosen_shipping_methods[ $i ] ) ? WC()->session->chosen_shipping_methods[ $i ] : '';

			// Initialize product names
			$product_names = array();

			// Maybe add product names to package details, when there are multiple packages
			if ( $has_multiple_packages ) {
				// Iterate package contents
				foreach ( $package['contents'] as $item_id => $values ) {
					// Add product name and quantity to array
					$product_names[ $item_id ] = $values['data']->get_name() . ' &times;' . $values['quantity'];
				}

				// Apply filters to product names
				$product_names = apply_filters( 'woocommerce_shipping_package_details_array', $product_names, $package );
			}

			// Output shipping methods available template
			wc_get_template( 'cart/shipping-methods-available.php', array(
				'package'                   => $package,
				'available_methods'         => $this->get_available_shipping_methods( $package['rates'], $package ),
				'show_package_details'      => $has_multiple_packages,
				'package_details'           => implode( ', ', $product_names ),
				/* translators: %d: shipping package number */
				'package_name'              => apply_filters( 'woocommerce_shipping_package_name', ( ( $i + 1 ) > 1 ) ? sprintf( _x( 'Shipping %d', 'shipping packages', 'fluid-checkout' ), ( $i + 1 ) ) : _x( 'Shipping', 'shipping packages', 'fluid-checkout' ), $i, $package ),
				'package_index'             => $i,
				'chosen_method'             => $chosen_method,
				'formatted_destination'     => WC()->countries->get_formatted_address( $package['destination'], ', ' ),
				'has_calculated_shipping'   => WC()->customer->has_calculated_shipping(),
				'first_item'                => $first_item,
			) );

			// Set first item flag to false
			$first_item = false;
		}

		// Do action after packages inside
		/**
		 * Fires inside the shipping methods section, after the packages.
		 *
		 * @since 1.6.0
		 */
		do_action( 'fc_shipping_methods_after_packages_inside' );

		// Output end tag for shipping methods packages
		echo '</div>';

		// Return output buffer content
		return ob_get_clean();
	}

	/**
	 * Add shipping methods available as checkout fragment.
	 *
	 * @param   array  $fragments  Checkout fragments.
	 */
	public function add_shipping_methods_fields_fragment( $fragments ) {
		$html = $this->get_shipping_methods_available();
		$fragments['.fc-shipping-method__packages'] = $html;
		return $fragments;
	}

	/**
	 * Output shipping methods available.
	 *
	 * @param  string  $step_id     Id of the step in which the substep will be rendered.
	 * @param  string  $substep_id  Id of the substep.
	 */
	public function output_shipping_methods_available( $step_id = 'shipping', $substep_id = 'shipping_methods' ) {
		/**
		 * Fires before the shipping method packages.
		 *
		 * @since 1.2.0
		 */
		do_action( 'fc_shipping_methods_before_packages' );
		echo $this->get_shipping_methods_available();
		/**
		 * Fires after the shipping method packages.
		 *
		 * @since 1.2.0
		 */
		do_action( 'fc_shipping_methods_after_packages' );
	}

	/**
	 * Change shipping methods full label including price with markup necessary for displaying price as a separate element.
	 *
	 * @param object|string $method Either the name of the method's class, or an instance of the method's class.
	 *
	 * @return string $label Shipping rate label.
	 */
	public function get_cart_shipping_methods_label( $method ) {
		// Initialize label variable
		$label = '';

		// Get method label
		/**
		 * Filters the label markup of a shipping method option.
		 *
		 * @since 1.2.0
		 *
		 * @param string           $label  Label text.
		 * @param WC_Shipping_Rate $method Method.
		 */
		$label .= sprintf( apply_filters( 'fc_shipping_method_option_label_markup', '<span class="shipping-method__option-text">%s</span>', $method ), $method->get_label() );

		// Maybe add shipping method logo image to label
		/**
		 * Filters the HTML for the shipping method option image.
		 *
		 * @since 3.1.9
		 *
		 * @param string           $html   HTML markup. Default empty string.
		 * @param WC_Shipping_Rate $method Method.
		 */
		$method_image_html = apply_filters( 'fc_shipping_method_option_image_html', '', $method );
		if ( ! empty( $method_image_html ) ) {
			/**
			 * Filters the HTML for the shipping method option image.
			 *
			 * @since 3.1.9
			 *
			 * @param string           $html              HTML markup.
			 * @param WC_Shipping_Rate $method            Method.
			 * @param string           $method_image_html Method image html.
			 */
			$label .= sprintf( apply_filters( 'fc_shipping_method_option_image_markup', '<span class="shipping-method__option-image">%s</span>', $method, $method_image_html ), $method_image_html );
		}

		// Get shipping method cost HTML
		$method_costs = $this->get_shipping_method_cost_html( $method );

		// Maybe hide zero-cost in the shipping methods list when the setting is "hidden"
		if ( ! $this->has_shipping_method_cost( $method ) && 'hidden' === $this->get_shipping_methods_zero_cost_display_mode() ) {
			$method_costs = '';
		}

		// Maybe add shipping method costs to label
		if ( ! empty( $method_costs ) ) {
			/**
			 * Filters the HTML for the shipping method option price.
			 *
			 * @since 1.2.0
			 *
			 * @param string           $html         HTML markup.
			 * @param WC_Shipping_Rate $method       Method.
			 * @param mixed            $method_costs Method costs.
			 */
			$label .= sprintf( apply_filters( 'fc_shipping_method_option_price_markup', ' <span class="shipping-method__option-price">%s</span>', $method, $method_costs ), $method_costs );
		}

		return $label;
	}



	/**
	 * Returns whether the shipping method has a cost.
	 *
	 * @since 5.1.0
	 *
	 * @param  WC_Shipping_Rate  $method  Shipping method rate data.
	 */
	public function has_shipping_method_cost( $method ) {
		/**
		 * Filters whether the shipping method has a cost.
		 *
		 * The filtered value is the first argument and is not documented as a parameter.
		 *
		 * @since 3.0.2
		 *
		 * @param WC_Shipping_Rate $method Shipping method rate data.
		 */
		return (bool) apply_filters( 'fc_shipping_method_has_cost', 0 < $method->cost, $method );
	}



	/**
	 * Get the display mode for zero-cost shipping costs across Fluid Checkout.
	 *
	 * The default is `hidden`. That keeps today's Lite output: the shipping methods list hides a zero cost, and the order summary still shows a formatted 0.00 amount.
	 *
	 * @since 5.1.0
	 */
	public function get_shipping_methods_zero_cost_display_mode() {
		// Define accepted values
		$accepted_values = array( 'hidden', 'amount', 'free' );

		// Get display mode
		$display_mode = FluidCheckout_Settings::instance()->get_option( 'fc_shipping_methods_zero_cost_display' );

		// Maybe fall back to the default when the saved value is not one of the accepted modes
		if ( ! in_array( $display_mode, $accepted_values, true ) ) {
			$display_mode = FluidCheckout_Settings::instance()->get_option_default( 'fc_shipping_methods_zero_cost_display' );
		}

		// Return display mode
		return $display_mode;
	}



	/**
	 * Get the zero-cost shipping cost HTML based on the display setting.
	 *
	 * For the "hidden" setting, this still returns a formatted "0.00" for order summary and other non-list surfaces.
	 * Callers that render the shipping methods list should hide the cost separately when the setting is "hidden".
	 *
	 * @since 5.1.0
	 *
	 * @param string|null $currency Optional. Order currency code.
	 *
	 * @return string Cost HTML for "0.00" or "Free".
	 */
	public function get_zero_cost_shipping_cost_html( $currency = null ) {
		$display_mode = $this->get_shipping_methods_zero_cost_display_mode();

		// Maybe return free label
		if ( 'free' === $display_mode ) {
			return esc_html__( 'Free', 'fluid-checkout' );
		}

		// Otherwise, return formatted zero amount (for "amount" and "hidden" modes)
		$price_args = null !== $currency ? array( 'currency' => $currency ) : array();
		return wc_price( 0, $price_args );
	}



	/**
	 * Maybe change the shipping row on order totals tables for zero-cost shipping.
	 *
	 * The Lite default, "hidden", leaves WooCommerce's shipping row unchanged.
	 * "0.00" and "Free" replace that row. When the setting is "Free" and the shipping row is missing on a shippable order, the shipping row is added.
	 *
	 * @since 5.1.0
	 *
	 * @param array    $total_rows  Order totals rows.
	 * @param WC_Order $order       Order object.
	 * @param string   $tax_display Tax display mode.
	 *
	 * @return array Order totals rows.
	 */
	public function maybe_change_order_item_totals_shipping_row( $total_rows, $order, $tax_display ) {
		// Bail if not on a supported Fluid Checkout order totals context
		if ( ! $this->is_zero_cost_shipping_order_totals_context() ) { return $total_rows; }

		// Bail when the Lite default leaves the WooCommerce shipping row unchanged
		if ( 'hidden' === $this->get_shipping_methods_zero_cost_display_mode() ) { return $total_rows; }

		// Bail if order has shipping costs
		if ( $this->is_shipping_total_greater_than_zero( $order->get_shipping_total(), $order->get_shipping_tax(), 'incl' === $tax_display ) ) { return $total_rows; }

		// Get zero-cost shipping cost HTML
		$shipping_value = $this->get_zero_cost_shipping_cost_html( $order->get_currency() );

		// Maybe add the shipping totals row when missing and the setting is "Free"
		if ( ! array_key_exists( 'shipping', $total_rows ) ) {
			// Bail if not free mode
			if ( 'free' !== $this->get_shipping_methods_zero_cost_display_mode() ) { return $total_rows; }

			// Bail if order does not need shipping
			if ( ! method_exists( $order, 'needs_shipping' ) || ! $order->needs_shipping() ) { return $total_rows; }

			// Insert shipping row after discount or subtotal when possible
			$shipping_row = array(
				'type'  => 'shipping',
				'label' => __( 'Shipping:', 'woocommerce' ),
				'value' => $shipping_value,
			);
			return $this->insert_order_item_totals_shipping_row( $total_rows, $shipping_row );
		}

		// Replace WooCommerce shipping value with "0.00" or "Free"
		$total_rows[ 'shipping' ][ 'value' ] = $shipping_value;

		return $total_rows;
	}

	/**
	 * Insert a shipping row into order totals in the usual WooCommerce position.
	 *
	 * @since 5.1.0
	 *
	 * @param array $total_rows   Order totals rows.
	 * @param array $shipping_row Shipping row data.
	 *
	 * @return array Order totals rows.
	 */
	public function insert_order_item_totals_shipping_row( $total_rows, $shipping_row ) {
		// Determine key to insert after (discount, otherwise subtotal)
		$insert_after = null;

		// Insert after the discount row when that row exists
		if ( array_key_exists( 'discount', $total_rows ) ) {
			$insert_after = 'discount';
		}
		// Otherwise insert after the subtotal
		elseif ( array_key_exists( 'cart_subtotal', $total_rows ) ) {
			$insert_after = 'cart_subtotal';
		}

		// Maybe rebuild rows with shipping inserted after the chosen key
		if ( null !== $insert_after ) {
			$new_total_rows = array();
			foreach ( $total_rows as $key => $row ) {
				$new_total_rows[ $key ] = $row;
				if ( $key === $insert_after ) {
					$new_total_rows[ 'shipping' ] = $shipping_row;
				}
			}
			return $new_total_rows;
		}

		// Otherwise, append shipping row
		$total_rows[ 'shipping' ] = $shipping_row;
		return $total_rows;
	}



	/**
	 * Get the shipping cost HTML for Fluid Checkout areas that display shipping method costs.
	 *
	 * @since 5.1.0
	 *
	 * @param WC_Shipping_Rate $method Shipping method rate data.
	 *
	 * @return string Cost HTML.
	 */
	public function get_shipping_method_cost_html( $method ) {
		// Get whether shipping method has costs
		$has_cost = $this->has_shipping_method_cost( $method );

		// Initialize cost HTML variable
		$method_costs = '';

		// Maybe get shipping method costs including tax
		if ( $has_cost ) {
			// Prices displayed including tax
			if ( WC()->cart->display_prices_including_tax() ) {
				$method_costs = wc_price( $method->cost + $method->get_shipping_tax() );

				// Maybe append the inclusive tax label
				if ( $method->get_shipping_tax() > 0 && ! wc_prices_include_tax() ) {
					$method_costs .= ' <small class="tax_label">' . WC()->countries->inc_tax_or_vat() . '</small>';
				}
			}
			// Otherwise get shipping method costs excluding tax
			else {
				$method_costs = wc_price( $method->cost );

				// Maybe append the exclusive tax label
				if ( $method->get_shipping_tax() > 0 && wc_prices_include_tax() ) {
					$method_costs .= ' <small class="tax_label">' . WC()->countries->ex_tax_or_vat() . '</small>';
				}
			}
		}
		// Otherwise, handle zero-cost display based on setting
		else {
			$method_costs = $this->get_zero_cost_shipping_cost_html();
		}

		/**
		 * Filters the shipping method option price.
		 *
		 * @since 3.0.2
		 *
		 * @param mixed            $method_costs Method costs.
		 * @param WC_Shipping_Rate $method       Method.
		 */
		$method_costs = apply_filters( 'fc_shipping_method_option_price', $method_costs, $method );

		return $method_costs;
	}



	/**
	 * Get the shipping method label for substep review text.
	 *
	 * Paid methods, and zero-cost methods while the Lite default "hidden" setting is active, keep WooCommerce's label.
	 *
	 * @since 5.1.0
	 *
	 * @param WC_Shipping_Rate $method Shipping method rate data.
	 *
	 * @return string Shipping method label with cost.
	 */
	public function get_substep_shipping_method_label( $method ) {
		// Keep WooCommerce's label for paid methods and for the Lite default that hides a zero cost
		if ( $this->has_shipping_method_cost( $method ) || 'hidden' === $this->get_shipping_methods_zero_cost_display_mode() ) {
			return wc_cart_totals_shipping_method_label( $method );
		}

		// Start from the method name
		$label = $method->get_label();

		// Get the zero-cost text for the "amount" and "free" settings
		$method_costs = $this->get_shipping_method_cost_html( $method );

		// Maybe append the zero-cost text
		if ( ! empty( $method_costs ) ) {
			$label .= ': ' . $method_costs;
		}

		return $label;
	}



	/**
	 * Get the shipping methods .
	 *
	 * @param object|string $method Either the name of the method's class, or an instance of the method's class.
	 *
	 * @return string $label Shipping rate label.
	 */
	public function get_cart_shipping_methods_description( $method ) {
		// Get HTML element to use for the shipping method description
		/**
		 * Filters the shipping method description HTML element.
		 *
		 * @since 1.5.2
		 *
		 * @param string $html HTML markup. Default `small`.
		 */
		$method_description_element = apply_filters( 'fc_shipping_method_description_html_element', 'small' );

		// Get shipping method description
		/**
		 * Filters the description of a shipping method option.
		 *
		 * @since 1.2.0
		 *
		 * @param string           $value  Value to filter. Default empty string.
		 * @param WC_Shipping_Rate $method Method.
		 */
		$method_description = apply_filters( 'fc_shipping_method_option_description', '', $method );

		// Get shipping method description markup
		/**
		 * Filters the HTML for the shipping method option description.
		 *
		 * @since 1.2.0
		 *
		 * @param string           $html   HTML markup.
		 * @param WC_Shipping_Rate $method Method.
		 */
		$method_description_markup = ! empty( $method_description ) ? sprintf( apply_filters( 'fc_shipping_method_option_description_markup', '<%1$s class="shipping-method__option-description">%2$s</%1$s>', $method ), $method_description_element, $method_description ) : '';

		return $method_description_markup;
	}



	/**
	 * Output step: Additional Information fields.
	 */
	public function output_additional_fields() {
		wc_get_template(
			'checkout/form-additional-fields.php',
			array(
				'checkout' => WC()->checkout(),
			)
		);
	}




	/**
	 * Change WooCommerce option `woocommerce_ship_to_destination` to always return ship to `shipping` address.
	 *
	 * @param mixed  $value  Value of the option. If stored serialized, it will be
	 *                       unserialized prior to being returned.
	 * @param string $option Option name.
	 */
	public function change_woocommerce_ship_to_destination( $value, $option ) {
		return 'shipping';
	}





	/**
	 * Checkout step: Billing.
	 */



	/**
	 * Get list of billing fields ignored at the billing address substep as they were moved to another substep.
	 *
	 * @return  array  List of billing fields to ignore at billing address substep.
	 */
	public function get_billing_address_ignored_billing_field_ids() {
		$billing_ignored_field_ids = $this->get_contact_step_display_field_ids();
		return $billing_ignored_field_ids;
	}



	/**
	 * Output billing address fields, except those already added at the contact step.
	 * 
	 * @param  string  $step_id     Id of the step in which the substep will be rendered.
	 * @param  string  $substep_id  Id of the substep.
	 */
	public function output_substep_billing_address_fields( $step_id, $substep_id ) {
		/**
		 * Fires before the billing step fields.
		 *
		 * @since 1.2.0
		 */
		do_action( 'fc_checkout_before_step_billing_fields' );
		echo $this->get_substep_billing_address_fields();
		/**
		 * Fires after the billing step fields.
		 *
		 * @since 1.2.0
		 */
		do_action( 'fc_checkout_after_step_billing_fields' );
	}

	/**
	 * Get billing address fields, except those already added at the contact step.
	 */
	public function get_substep_billing_address_fields() {
		ob_start();

		// Get checkout object and billing fields, with ignored billing fields removed
		$billing_fields = WC()->checkout()->get_checkout_fields( 'billing' );
		$billing_fields = array_filter( $billing_fields, function( $key ) {
			return ! in_array( $key, $this->get_billing_address_ignored_billing_field_ids() );
		}, ARRAY_FILTER_USE_KEY );

		// Get list of billling fields that might be copied from shipping fields
		$billing_same_as_shipping_fields = array_filter( $billing_fields, function( $key ) {
			return in_array( $key, $this->get_billing_same_shipping_fields_keys() );
		}, ARRAY_FILTER_USE_KEY );

		// Get list of billing only fields
		$billing_only_fields = array_filter( $billing_fields, function( $key ) {
			return in_array( $key, $this->get_billing_only_fields_keys() );
		}, ARRAY_FILTER_USE_KEY );

		wc_get_template(
			'checkout/form-billing.php',
			array(
				'checkout'                         => WC()->checkout(),
				'billing_same_as_shipping_fields'  => $billing_same_as_shipping_fields,
				'billing_only_fields'              => $billing_only_fields,
				'is_billing_same_as_shipping'      => $this->is_billing_same_as_shipping(),
			)
		);

		return ob_get_clean();
	}

	/**
	 * Add billing address fields section as a checkout fragment.
	 * 
	 * @param   array  $fragments  Checkout fragments.
	 */
	function add_checkout_billing_address_fields_fragment( $fragments ) {
		$html = $this->get_substep_billing_address_fields();
		$fragments['.woocommerce-billing-fields'] = $html;
		return $fragments;
	}



	/**
	 * Add the billing methods substep review text lines.
	 * 
	 * @param  array  $review_text_lines  The list of lines to show in the substep review text.
	 */
	public function add_substep_text_lines_billing_address( $review_text_lines = array() ) {
		// Maybe display billing same as shipping notice
		/**
		 * Filters whether the billing substep review text shows the same-as-shipping notice.
		 *
		 * @since 1.5.0
		 *
		 * @param bool $text Text to display. Default true.
		 */
		if ( true === apply_filters( 'fc_billing_same_as_shipping_display_substep_review_text_notice', true ) && $this->is_billing_same_as_shipping() ) {
			$review_text_lines[] = '<em>' . $this->get_option_label_billing_same_as_shipping() . '</em>';
		}
		// Otherwise, display the address data
		else {
			$review_text_lines = $this->get_substep_text_lines_address_type( 'billing', $review_text_lines );
		}

		return $review_text_lines;
	}

	/**
	 * Add the billing address substep review text lines.
	 * 
	 * @param  array  $review_text_lines  The list of lines to show in the substep review text.
	 */
	public function add_substep_text_lines_extra_fields_billing_address( $review_text_lines = array() ) {
		return $this->get_substep_text_lines_extra_fields_address_type( 'billing', $review_text_lines );
	}

	/**
	 * Get billing address substep review text.
	 */
	public function get_substep_text_billing_address() {
		return $this->get_substep_review_text( 'billing_address' );
	}

	/**
	 * Add billing address substep review text as checkout fragment.
	 *
	 * @param   array  $fragments  Checkout fragments.
	 */
	public function add_billing_address_text_fragment( $fragments ) {
		$html = $this->get_substep_text_billing_address();
		$fragments['.fc-step__substep-text-content--billing_address'] = $html;
		return $fragments;
	}

	/**
	 * Output billing address substep review text.
	 * 
	 * @param  string  $step_id     Id of the step in which the substep will be rendered.
	 * @param  string  $substep_id  Id of the substep.
	 */
	public function output_substep_text_billing_address( $step_id, $substep_id ) {
		echo $this->get_substep_text_billing_address();
	}



	/**
	 * Determines if all required data for the billing address substep has been provided.
	 *
	 * @return  boolean  `true` if the user has provided all the required data for this substep, `false` otherwise. Defaults to `true`.
	 */
	public function is_substep_complete_billing_address() {
		// Initialize variables
		$substep_id = 'billing_address';
		$is_substep_complete = true;

		// Get billing country
		$billing_country = WC()->customer->get_billing_country();

		// Try get value from session
		$billing_country_session = $this->get_checkout_field_value_from_session( 'billing_country' );
		if ( isset( $billing_country_session ) && ! empty( $billing_country_session ) ) {
			$billing_country = $billing_country_session;
		}

		// Get address fields for country
		$address_fields = WC()->countries->get_address_fields( $billing_country, 'billing_' );

		// Get fields skip list
		/**
		 * Filters whether substep complete billing address field keys skip list.
		 *
		 * @since 4.0.0
		 *
		 * @param mixed $get_contact_step_display_field_ids Get contact step display field ids.
		 */
		$step_complete_field_keys_skip_list = apply_filters( 'fc_is_substep_complete_billing_address_field_keys_skip_list', $this->get_contact_step_display_field_ids() );

		// Check each required country field
		foreach ( $address_fields as $field_key => $field ) {
			// Skip checking some fields
			if ( in_array( $field_key, $step_complete_field_keys_skip_list ) ) { continue; }

			// Check required fields
			// Use loose comparison for `required` attribute to allow type casting as some plugins use `1` instead of `true` to set fields as required.
			if ( array_key_exists( 'required', $field ) && true == $field[ 'required' ] && empty( WC()->checkout()->get_value( $field_key ) ) ) {
				$is_substep_complete = false;
				break;
			}
		}

		/**
		 * Filters whether a checkout substep is complete.
		 *
		 * The dynamic portion of the hook name, `$substep_id`, refers to the checkout substep ID.
		 * Additional hook names are created for substeps registered by other plugins.
		 * Possible hook names include:
		 *
		 * - `fc_is_substep_complete_contact`
		 * - `fc_is_substep_complete_shipping_address`
		 * - `fc_is_substep_complete_shipping_method`
		 * - `fc_is_substep_complete_order_notes`
		 * - `fc_is_substep_complete_billing_address`
		 * - `fc_is_substep_complete_payment`
		 * - `fc_is_substep_complete_coupon_codes`
		 *
		 * @since 4.0.0
		 *
		 * @param bool $is_substep_complete Whether the substep is complete.
		 */
		return apply_filters( 'fc_is_substep_complete_' . $substep_id, $is_substep_complete );
	}



	/**
	 * Get the label for billing same as shipping option.
	 */
	public function get_option_label_billing_same_as_shipping() {
		/**
		 * Filters the label of the "same as shipping address" option.
		 *
		 * @since 1.5.0
		 *
		 * @param string $label Label text.
		 */
		return apply_filters( 'fc_billing_same_as_shipping_option_label', __( 'Same as shipping address', 'fluid-checkout' ) );
	}

	/**
	 * Output field for billing address same as shipping.
	 */
	public function output_billing_same_as_shipping_field() {
		// Bail if billing is displayed before shipping
		if ( $this->is_billing_address_before_shipping_address() ) { return false; }

		// Get current field value
		$is_billing_same_as_shipping = $this->is_billing_same_as_shipping();
		$is_billing_same_as_shipping_checked = $this->is_billing_same_as_shipping_checked() ? 1 : 0;
		$is_billing_same_as_shipping_available = $this->is_shipping_address_available_for_billing() ? 1 : 0;

		// Output a hidden field when shipping country not allowed for billing, or shipping not needed
		/**
		 * Filters the output billing same as shipping as hidden field.
		 *
		 * @since 1.5.0
		 *
		 * @param bool $value Value to filter. Default false.
		 */
		if ( apply_filters( 'fc_output_billing_same_as_shipping_as_hidden_field', false ) || ! $is_billing_same_as_shipping_available ) :
			?>
			<input type="hidden" name="billing_same_as_shipping" id="billing_same_as_shipping" value="<?php echo esc_attr( $is_billing_same_as_shipping_checked ); ?>">
			<?php
		// Output the checkbox when shipping country is allowed for billing
		else :
			?>
			<p class="form-row form-row-wide fc-same-address-checkbox fc-checkbox-field fc-no-validation-icon" id="billing_same_as_shipping_field">
				<span class="woocommerce-input-wrapper">
					<label class="checkbox"><input type="checkbox" class="input-checkbox" name="billing_same_as_shipping" id="billing_same_as_shipping" value="1" <?php checked( $is_billing_same_as_shipping, true ); ?>> <span class="fc-checkbox-label-text"><?php echo esc_html( $this->get_option_label_billing_same_as_shipping() ); ?></span></label>
				</span>
			</p>
			<?php
		endif;

		// Output the current value as a hidden field
		// to be able to detect when the value changes
		?>
		<input type="hidden" name="billing_same_as_shipping_previous" id="billing_same_as_shipping_previous" value="<?php echo esc_attr( $is_billing_same_as_shipping_checked ); ?>">
		<input type="hidden" name="billing_same_as_shipping_available" id="billing_same_as_shipping_available" value="<?php echo esc_attr( $is_billing_same_as_shipping_available ); ?>">
		<?php
	}



	/**
	 * Get the label for shipping same as billing option.
	 */
	public function get_option_label_shipping_same_as_billing() {
		/**
		 * Filters the label of the "same as billing address" option.
		 *
		 * @since 3.1.0
		 *
		 * @param string $label Label text.
		 */
		return apply_filters( 'fc_shipping_same_as_billing_option_label', __( 'Same as billing address', 'fluid-checkout' ) );
	}

	/**
	 * Output field for shipping address same as billing.
	 */
	public function output_shipping_same_as_billing_field() {
		// Bail if shipping is displayed before billing
		if ( ! $this->is_billing_address_before_shipping_address() ) { return; }

		// Get current field value
		$is_shipping_same_as_billing = $this->is_shipping_same_as_billing();
		$is_shipping_same_as_billing_checked = $this->is_shipping_same_as_billing_checked() ? 1 : 0;
		$is_shipping_same_as_billing_available = $this->is_billing_address_available_for_shipping() ? 1 : 0;

		// Output a hidden field when billing country not allowed for shipping
		/**
		 * Filters the output shipping same as billing as hidden field.
		 *
		 * @since 3.1.0
		 *
		 * @param bool $value Value to filter. Default false.
		 */
		if ( apply_filters( 'fc_output_shipping_same_as_billing_as_hidden_field', false ) || ! $this->is_billing_address_available_for_shipping() ) :
			?>
			<input type="hidden" name="shipping_same_as_billing" id="shipping_same_as_billing" value="<?php echo esc_attr( $is_shipping_same_as_billing_checked ); ?>">
			<?php
		// Output the checkbox when billing country is allowed for shipping
		else :
			?>
			<p class="form-row form-row-wide fc-same-address-checkbox fc-checkbox-field fc-no-validation-icon" id="shipping_same_as_billing_field">
				<span class="woocommerce-input-wrapper">
					<label class="checkbox"><input type="checkbox" class="input-checkbox" name="shipping_same_as_billing" id="shipping_same_as_billing" value="1" <?php checked( $is_shipping_same_as_billing, true ); ?>> <span class="fc-checkbox-label-text"><?php echo esc_html( $this->get_option_label_shipping_same_as_billing() ); ?></span></label>
				</span>
			</p>
			<?php
		endif;

		// Output the current value as a hidden field
		// to be able to detect when the value changes
		?>
		<input type="hidden" name="shipping_same_as_billing_previous" id="shipping_same_as_billing_previous" value="<?php echo esc_attr( $is_shipping_same_as_billing_checked ); ?>">
		<input type="hidden" name="shipping_same_as_billing_available" id="shipping_same_as_billing_available" value="<?php echo esc_attr( $is_shipping_same_as_billing_available ); ?>">
		<?php
	}



	/**
	 * Check whether a country is allowed for shipping.
	 *
	 * @param   string  $country_code  Country code to check against site settings.
	 *
	 * @return  bool                   `true` when the country is allowed for shipping addresses, `false` otherwise.
	 */
	public function is_country_allowed_for_shipping( $country_code ) {
		// Bail if countries object not available
		if ( ! function_exists( 'WC' ) || null === WC()->countries ) { return false; }

		$allowed_countries = WC()->countries->get_shipping_countries();
		return in_array( $country_code, array_keys( $allowed_countries ) );
	}

	/**
	 * Check whether a country is allowed for billing.
	 *
	 * @param   string  $country_code  Country code to check against site settings.
	 *
	 * @return  bool                   `true` when the country is allowed for billing addresses, `false` otherwise.
	 */
	public function is_country_allowed_for_billing( $country_code ) {
		// Bail if countries object not available
		if ( ! function_exists( 'WC' ) || null === WC()->countries ) { return false; }

		$allowed_countries = WC()->countries->get_allowed_countries();
		return in_array( $country_code, array_keys( $allowed_countries ) );
	}



	/**
	 * Check whether the selected shipping country is also available for billing country.
	 *
	 * @return  mixed  `true` if the selected shipping country is also available for billing country, `false` if the shipping country is not allowed for billing, and `null` if the shipping country is not set.
	 */
	public function is_shipping_country_allowed_for_billing() {
		// Bail if customer object not available
		if ( ! function_exists( 'WC' ) || null === WC()->customer ) { return null; }

		// Get shipping value from customer data
		$shipping_country = WC()->checkout()->get_value( 'shipping_country' );

		// Shipping country is defined, return bool
		if ( null !== $shipping_country && ! empty( $shipping_country ) ) {
			return $this->is_country_allowed_for_billing( $shipping_country );
		}

		// Return `true` when shipping country is not set
		// This allows the checkbox "same as billing address" to be displayed,
		// and other validation rules will ensure the shipping address is correctly set.
		return true;
	}

	/**
	 * Check whether the shipping address is available to be used for the billing address.
	 */
	public function is_shipping_address_available_for_billing() {
		// Bail if cart is not available
		if ( ! function_exists( 'WC' ) || null === WC()->cart ) { return false; }

		// Bail as not available if billing is displayed before shipping
		if ( $this->is_billing_address_before_shipping_address() ) { return false; }

		// Define whether shipping address is available for billing address.
		$is_available = WC()->cart->needs_shipping_address() && true === $this->is_shipping_country_allowed_for_billing();
		/**
		 * Filters whether the shipping address can be used as the billing address.
		 *
		 * @since 2.3.3
		 *
		 * @param bool $is_available Is available.
		 */
		$is_available = apply_filters( 'fc_is_shipping_address_available_for_billing', $is_available );

		return $is_available;
	}



	/**
	 * Check whether the selected billing country is also available for shipping country.
	 *
	 * @return  mixed  `true` if the selected billing country is also available for shipping country, `false` if the billing country is not allowed for shipping, and `null` if the billing country is not set.
	 */
	public function is_billing_country_allowed_for_shipping() {
		// Bail if customer object not available
		if ( ! function_exists( 'WC' ) || null === WC()->customer ) { return null; }

		// Get billing value from customer data
		$billing_country = WC()->checkout()->get_value( 'billing_country' );

		// Billing country is defined, return bool
		if ( null !== $billing_country && ! empty( $billing_country ) ) {
			return $this->is_country_allowed_for_shipping( $billing_country );
		}

		// Return `true` when billing country is not set
		// This allows the checkbox "same as billing address" to be displayed,
		// and other validation rules will ensure the billing address is correctly set.
		return true;
	}

	/**
	 * Check whether the billing address is available to be used for the shipping address.
	 */
	public function is_billing_address_available_for_shipping() {
		// Bail if cart is not available
		if ( ! function_exists( 'WC' ) || null === WC()->cart ) { return false; }

		// Bail as not available if billing is displayed after shipping
		if ( ! $this->is_billing_address_before_shipping_address() ) { return false; }

		// Define whether billing address is available for shipping address.
		$is_available = true === $this->is_billing_country_allowed_for_shipping();

		// Cart has no billing form: only offer same-as-billing when billing is already complete.
		if ( $is_available && $this->is_cart_page_or_fragment() ) {
			$is_available = $this->is_substep_complete_billing_address();
		}

		/**
		 * Filters whether the billing address can be used as the shipping address.
		 *
		 * @since 3.1.0
		 *
		 * @param bool $is_available Is available.
		 */
		$is_available = apply_filters( 'fc_is_billing_address_available_for_shipping', $is_available );

		return $is_available;
	}



	/**
	 * Determine if billing address field values are the same as shipping address.
	 *
	 * @param  array  $posted_data   Post data for all checkout fields.
	 */
	public function is_billing_address_data_same_as_shipping( $posted_data = array() ) {
		// Allow developers to hijack the returning value
		/**
		 * Filters the early result of comparing billing address data with the shipping address.
		 *
		 * @since 1.5.0
		 *
		 * @param mixed $value Short-circuit value. Return a non-null value to override the default behavior. Default null.
		 */
		$value_from_filter = apply_filters( 'fc_is_billing_address_data_same_as_shipping_before', null );
		if ( null !== $value_from_filter ) {
			return $value_from_filter;
		}

		// Maybe get parsed posted data
		if ( empty( $posted_data ) ) {
			$posted_data = $this->get_parsed_posted_data();
		}

		// Initialize variables
		$is_billing_same_as_shipping = true;

		// Get list of billing fields to copy from shipping fields
		$billing_copy_shipping_field_keys = $this->get_billing_same_shipping_fields_keys();

		// Get shipping fields
		$shipping_fields = WC()->checkout()->get_checkout_fields( 'shipping' );

		// Iterate posted data
		foreach( $billing_copy_shipping_field_keys as $field_key ) {

			// Get shipping field key
			$shipping_field_key = str_replace( 'billing_', 'shipping_', $field_key );

			// Check billing field values against shipping
			if ( array_key_exists( $shipping_field_key, $shipping_fields ) ) {
				$billing_field_value = null;
				$shipping_field_value = null;

				// Maybe get field values from posted data
				if ( isset( $_POST['post_data'] ) ) {
					$billing_field_value = array_key_exists( $field_key, $posted_data ) ? $posted_data[ $field_key ] : null;
					$shipping_field_value = array_key_exists( $shipping_field_key, $posted_data ) ? $posted_data[ $shipping_field_key ] : null;
				}
				// Maybe get field values from checkout fields
				else {
					$billing_field_value = WC()->checkout()->get_value( $field_key );
					$shipping_field_value = WC()->checkout()->get_value( $shipping_field_key );
				}

				if ( $billing_field_value !== $shipping_field_value ) {
					$is_billing_same_as_shipping = false;
					break;
				}
			}

		}

		return $is_billing_same_as_shipping;
	}

	/**
	 * Check whether the checkbox "billing address same as shipping" is checked.
	 * 
	 * This function will return `true` even if the shipping country is not allowed for billing,
	 * use `is_billing_same_as_shipping` to also check if the shipping country is allowed for billing.
	 * 
	 * @param  array  $posted_data   Post data for all checkout fields.
	 *
	 * @return  bool  `true` checkbox "billing address same as shipping" is checked, `false` otherwise.
	 */
	public function is_billing_same_as_shipping_checked( $posted_data = array() ) {
		// Bail if cart is not available
		if ( ! function_exists( 'WC' ) || null === WC()->cart ) { return false; }

		// Get parsed posted data
		if ( empty( $posted_data ) ) {
			$posted_data = $this->get_parsed_posted_data();
		}

		// Initialize variables
		$billing_same_as_shipping = false;

		// Maybe set default value if not doing AJAX requests for the checkout page
		if ( ! array_key_exists( 'wc-ajax', $_GET ) || ( 'checkout' === sanitize_text_field( wp_unslash( $_GET['wc-ajax'] ) ) || 'update_order_review' === sanitize_text_field( wp_unslash( $_GET['wc-ajax'] ) ) ) ) {
			/**
			 * Filters whether the "same address" checkbox starts checked.
			 *
			 * @since 1.2.0
			 *
			 * @param string $value Value to filter.
			 */
			$billing_same_as_shipping = apply_filters( 'fc_default_to_billing_same_as_shipping', 'yes' === FluidCheckout_Settings::instance()->get_option( 'fc_default_to_billing_same_as_shipping' ) );
		}

		// Maybe set as same as shipping for logged users
		if ( is_user_logged_in() ) {
			$billing_same_as_shipping = $this->is_billing_address_data_same_as_shipping( $posted_data );
		}

		// Try get value from the post_data
		if ( isset( $_POST['post_data'] ) ) {
			$billing_same_as_shipping = isset( $posted_data['billing_same_as_shipping'] ) && $posted_data['billing_same_as_shipping'] === '1' ? true : false;
		}
		// Try get value from the form data sent on process checkout
		else if ( isset( $_POST['billing_same_as_shipping'] ) ) {
			$billing_same_as_shipping = isset( $_POST['billing_same_as_shipping'] ) && wc_clean( wp_unslash( $_POST['billing_same_as_shipping'] ?? '' ) ) === '1' ? true : false;
		}
		// Try to get value from the session
		else if ( null !== WC()->session && WC()->session->__isset( 'fc_billing_same_as_shipping' ) ) {
			$billing_same_as_shipping = WC()->session->get( 'fc_billing_same_as_shipping' ) === '1';
		}

		// Set to different billing address when order does not need shipping
		if ( ! WC()->cart->needs_shipping() ) {
			$billing_same_as_shipping = false;
		}

		// Filter to allow for customizations
		/**
		 * Filters whether the billing address is the same as the shipping address.
		 *
		 * @since 1.5.0
		 *
		 * @param mixed $billing_same_as_shipping Billing same as shipping.
		 */
		$billing_same_as_shipping = apply_filters( 'fc_is_billing_same_as_shipping_checked', $billing_same_as_shipping );

		return $billing_same_as_shipping;
	}

	/**
	 * Check whether the billing address is set to be copied from the shipping address.
	 * 
	 * @param  array  $posted_data   Post data for all checkout fields.
	 *
	 * @return  bool  `true` if the billing address is the same as the shipping address, `false` otherwise.
	 */
	public function is_billing_same_as_shipping( $posted_data = array() ) {
		// Bail if cart is not available
		if ( ! function_exists( 'WC' ) || null === WC()->cart ) { return false; }

		// Set to different billing address when shipping address not needed
		if ( ! WC()->cart->needs_shipping_address() ) {
			return false;
		}

		// Bail if shipping address not available for billing
		if ( ! $this->is_shipping_address_available_for_billing() ) {
			return false;
		}

		// Set to different billing address when shipping country not allowed
		if ( true !== $this->is_shipping_country_allowed_for_billing() ) {
			return false;
		}

		return $this->is_billing_same_as_shipping_checked( $posted_data );
	}

	/**
	 * Save value of `billing_same_as_shipping` to the current user session.
	 * 
	 * @param   bool  $billing_same_as_shipping  Whether the billing address is the same as the shipping address.
	 */
	public function set_billing_same_as_shipping_session( $billing_same_as_shipping ) {
		// Set session value
		WC()->session->set( 'fc_billing_same_as_shipping', $billing_same_as_shipping ? '1' : '0');
	}



	/**
	 * Determine if shipping address field values are the same as billing address.
	 *
	 * @param  array  $posted_data   Post data for all checkout fields.
	 */
	public function is_shipping_address_data_same_as_billing( $posted_data = array() ) {
		// Allow developers to hijack the returning value
		/**
		 * Filters the early result of comparing shipping address data with the billing address.
		 *
		 * @since 3.1.0
		 *
		 * @param mixed $value Short-circuit value. Return a non-null value to override the default behavior. Default null.
		 */
		$value_from_filter = apply_filters( 'fc_is_shipping_address_data_same_as_billing_before', null );
		if ( null !== $value_from_filter ) {
			return $value_from_filter;
		}

		// Maybe get parsed posted data
		if ( empty( $posted_data ) ) {
			$posted_data = $this->get_parsed_posted_data();
		}

		// Initialize variables
		$is_shipping_same_as_billing = true;

		// Get list of shipping fields to copy from billing fields
		$shipping_copy_billing_field_keys = $this->get_shipping_same_billing_fields_keys();

		// Get billing fields
		$billing_fields = WC()->checkout()->get_checkout_fields( 'billing' );

		// Iterate posted data
		foreach( $shipping_copy_billing_field_keys as $field_key ) {

			// Get billing field key
			$billing_field_key = str_replace( 'shipping_', 'billing_', $field_key );

			// Check billing field values against billing
			if ( array_key_exists( $billing_field_key, $billing_fields ) ) {
				$shipping_field_value = null;
				$billing_field_value = null;

				// Maybe get field values from posted data
				if ( isset( $_POST['post_data'] ) ) {
					$shipping_field_value = array_key_exists( $field_key, $posted_data ) ? $posted_data[ $field_key ] : null;
					$billing_field_value = array_key_exists( $billing_field_key, $posted_data ) ? $posted_data[ $billing_field_key ] : null;
				}
				// Maybe get field values from checkout fields
				else {
					$shipping_field_value = WC()->checkout()->get_value( $field_key );
					$billing_field_value = WC()->checkout()->get_value( $billing_field_key );
				}

				if ( $shipping_field_value !== $billing_field_value ) {
					$is_shipping_same_as_billing = false;
					break;
				}
			}

		}

		return $is_shipping_same_as_billing;
	}

	/**
	 * Check whether the checkbox "shipping address same as billing" is checked.
	 * 
	 * This function will return `true` even if the billing country is not allowed for shipping,
	 * use `is_shipping_same_as_billing` to also check if the billing country is allowed for shipping.
	 * 
	 * @param  array  $posted_data   Post data for all checkout fields.
	 *
	 * @return  bool  `true` checkbox "shipping address same as billing" is checked, `false` otherwise.
	 */
	public function is_shipping_same_as_billing_checked( $posted_data = array() ) {
		// Get parsed posted data
		if ( empty( $posted_data ) ) {
			$posted_data = $this->get_parsed_posted_data();
		}

		// Initialize variables
		$shipping_same_as_billing = false;

		// Maybe set default value if not doing AJAX requests for the checkout page
		if ( ! array_key_exists( 'wc-ajax', $_GET ) || ( 'checkout' === sanitize_text_field( wp_unslash( $_GET['wc-ajax'] ) ) || 'update_order_review' === sanitize_text_field( wp_unslash( $_GET['wc-ajax'] ) ) ) ) {
			// NOTE: Filter and option names are inverted because the option as initially intended
			// to be used only when copying shipping to billing address. Later when adding option to
			// move the billing address before shipping, the option name was not changed or
			// a new option was not added to avoid duplicate options in the plugin settings.
			/**
			 * Filters whether the "same address" checkbox starts checked.
			 *
			 * @since 1.2.0
			 *
			 * @param string $value Value to filter.
			 */
			$shipping_same_as_billing = apply_filters( 'fc_default_to_billing_same_as_shipping', 'yes' === FluidCheckout_Settings::instance()->get_option( 'fc_default_to_billing_same_as_shipping' ) );
		}

		// Maybe set as same as billing for logged users
		if ( is_user_logged_in() ) {
			$shipping_same_as_billing = $this->is_shipping_address_data_same_as_billing( $posted_data );
		}

		// Try get value from the post_data
		if ( isset( $_POST['post_data'] ) ) {
			$shipping_same_as_billing = isset( $posted_data['shipping_same_as_billing'] ) && $posted_data['shipping_same_as_billing'] === '1' ? true : false;
		}
		// Try get value from the form data sent on process checkout
		else if ( isset( $_POST['shipping_same_as_billing'] ) ) {
			$shipping_same_as_billing = isset( $_POST['shipping_same_as_billing'] ) && wc_clean( wp_unslash( $_POST['shipping_same_as_billing'] ?? '' ) ) === '1' ? true : false;
		}
		// Try to get value from the session
		else if ( WC()->session->__isset( 'fc_shipping_same_as_billing' ) ) {
			$shipping_same_as_billing = WC()->session->get( 'fc_shipping_same_as_billing' ) === '1';
		}

		// Filter to allow for customizations
		/**
		 * Filters whether the shipping address is the same as the billing address.
		 *
		 * @since 3.1.0
		 *
		 * @param mixed $shipping_same_as_billing Shipping same as billing.
		 */
		$shipping_same_as_billing = apply_filters( 'fc_is_shipping_same_as_billing_checked', $shipping_same_as_billing );

		return $shipping_same_as_billing;
	}

	/**
	 * Check whether the shipping address is set to be copied from the billing address.
	 * 
	 * @param  array  $posted_data   Post data for all checkout fields.
	 *
	 * @return  bool  `true` if the shipping address is the same as the billing address, `false` otherwise.
	 */
	public function is_shipping_same_as_billing( $posted_data = array() ) {
		// Bail if shipping is displayed before billing
		if ( ! $this->is_billing_address_before_shipping_address() ) { return false; }

		// Bail if billing address not available for shipping
		if ( ! $this->is_billing_address_available_for_shipping() ) { return false; }

		// Set to different shipping address when billing country not allowed
		if ( true !== $this->is_billing_country_allowed_for_shipping() ) {
			return false;
		}

		return $this->is_shipping_same_as_billing_checked( $posted_data );
	}

	/**
	 * Save value of `shipping_same_as_billing` to the current user session.
	 * 
	 * @param   bool  $shipping_same_as_billing  Whether the shipping address is the same as the billing address.
	 */
	public function set_shipping_same_as_billing_session( $shipping_same_as_billing ) {
		// Set session value
		WC()->session->set( 'fc_shipping_same_as_billing', $shipping_same_as_billing ? '1' : '0');
	}



	/**
	 * Get list of shipping fields to skip copying from billing fields.
	 */
	public function get_shipping_same_as_billing_skip_fields() {
		/**
		 * Filters the shipping same as billing skip fields.
		 *
		 * @since 1.5.0
		 *
		 * @param array $skip Whether to skip the default behavior. Default empty array.
		 */
		return apply_filters( 'fc_shipping_same_as_billing_skip_fields', array() );
	}

	/**
	 * Get list of shipping checkout field keys which values are to be copied from shipping to billing fields.
	 *
	 * @return  array  List of checkout field keys.
	 */
	public function get_shipping_same_billing_fields_keys() {
		// Initialize list of supported field keys
		$shipping_copy_shipping_field_keys = array();

		// Get checkout object and fields
		$billing_fields = WC()->checkout()->get_checkout_fields( 'billing' );
		$shipping_fields = WC()->checkout()->get_checkout_fields( 'shipping' );

		// Get list of billing fields to skip copying from shipping fields
		$skip_field_keys = $this->get_shipping_same_as_billing_skip_fields();

		// Use the `WC_Customer` object for supported properties
		foreach ( $shipping_fields as $field_key => $field_args ) {

			// Get billing field key
			$billing_field_key = str_replace( 'shipping_', 'billing_', $field_key );

			// Maybe add field key to the list of fields to copy
			if ( ! in_array( $field_key, $skip_field_keys ) && array_key_exists( $billing_field_key, $billing_fields ) ) {
				$shipping_copy_shipping_field_keys[] = $field_key;
			}

		}

		// Remove ignored shipping fields
		$shipping_copy_shipping_field_keys = array_diff( $shipping_copy_shipping_field_keys, $this->get_shipping_address_ignored_shipping_field_ids() );

		/**
		 * Filters the shipping same as billing field keys.
		 *
		 * @since 1.5.0
		 *
		 * @param mixed $shipping_copy_shipping_field_keys Shipping copy shipping field keys.
		 */
		return apply_filters( 'fc_shipping_same_as_billing_field_keys', $shipping_copy_shipping_field_keys );
	}

	/**
	 * Get list of billing fields to skip copying from shipping fields.
	 */
	public function get_billing_same_as_shipping_skip_fields() {
		/**
		 * Filters the billing field keys that are not copied from the shipping address.
		 *
		 * @since 1.2.0
		 *
		 * @param array $skip Whether to skip the default behavior. Default empty array.
		 */
		return apply_filters( 'fc_billing_same_as_shipping_skip_fields', array() );
	}

	/**
	 * Get list of billing checkout field keys which values are to be copied from shipping to billing fields.
	 *
	 * @return  array  List of checkout field keys.
	 */
	public function get_billing_same_shipping_fields_keys() {
		// Initialize list of supported field keys
		$billing_copy_shipping_field_keys = array();

		// Get checkout fields
		$billing_fields = WC()->checkout()->get_checkout_fields( 'billing' );
		$shipping_fields = WC()->checkout()->get_checkout_fields( 'shipping' );

		// Get list of billing fields to skip copying from shipping fields
		$skip_field_keys = $this->get_billing_same_as_shipping_skip_fields();

		// Iterate shipping fields
		foreach ( $shipping_fields as $field_key => $field_args ) {
			// Get billing field key
			$billing_field_key = str_replace( 'shipping_', 'billing_', $field_key );

			// Skip some fields
			if ( in_array( $billing_field_key, $skip_field_keys ) ) { continue; }

			$billing_copy_shipping_field_keys[] = $billing_field_key;
		}

		// Filter list leaving only billing fields that actually exist
		$billing_copy_shipping_field_keys = array_intersect( array_keys( $billing_fields ), $billing_copy_shipping_field_keys );

		// Remove ignored billing fields
		$billing_copy_shipping_field_keys = array_diff( $billing_copy_shipping_field_keys, $this->get_billing_address_ignored_billing_field_ids() );

		/**
		 * Filters the billing field keys copied from the shipping address.
		 *
		 * @since 1.2.9
		 *
		 * @param mixed $billing_copy_shipping_field_keys Billing copy shipping field keys.
		 */
		return apply_filters( 'fc_billing_same_as_shipping_field_keys', $billing_copy_shipping_field_keys );
	}

	/**
	 * Get list of shipping only fields, that is, fields that are not present on both shipping and billing fields,
	 * which would be copied when "Billing same as shipping" is cheched. Also remove the fields which are to be
	 * ignored when copying values from the shipping to billing.
	 *
	 * @return  array  List of checkout field keys.
	 */
	public function get_shipping_only_fields_keys() {
		// Get checkout object and fields
		$shipping_fields = WC()->checkout()->get_checkout_fields( 'shipping' );

		// Get list of shipping fields to copy from shipping to billing
		$shipping_copy_shipping_field_keys = $this->get_shipping_same_billing_fields_keys();

		// Get list of shipping only fields
		$shipping_only_field_keys = array_diff( array_keys( $shipping_fields ), $shipping_copy_shipping_field_keys );

		// Remove ignored shipping fields
		$shipping_only_field_keys = array_diff( $shipping_only_field_keys, $this->get_shipping_address_ignored_shipping_field_ids() );

		return $shipping_only_field_keys;
	}

	/**
	 * Get list of billing only fields, that is, fields that are not present on both shipping and billing fields,
	 * which would be copied when "Billing same as shipping" is cheched. Also remove the fields which are to be
	 * ignored when copying values from the shipping to billing.
	 *
	 * @return  array  List of checkout field keys.
	 */
	public function get_billing_only_fields_keys() {
		// Get checkout object and fields
		$billing_fields = WC()->checkout()->get_checkout_fields( 'billing' );

		// Get list of billing fields to copy from shipping fields
		$billing_copy_shipping_field_keys = $this->get_billing_same_shipping_fields_keys();

		// Get list of billing only fields
		$billing_only_field_keys = array_diff( array_keys( $billing_fields ), $billing_copy_shipping_field_keys );

		// Remove ignored billing fields
		$billing_only_field_keys = array_diff( $billing_only_field_keys, $this->get_billing_address_ignored_billing_field_ids() );

		return $billing_only_field_keys;
	}



	/**
	 * Maybe update saved billing address.
	 * 
	 * @param  array  $posted_data   Post data for all checkout fields.
	 */
	public function maybe_update_saved_billing_address( $posted_data ) {
		// Get value for billing same as shipping
		$is_billing_same_as_shipping_previous = isset( $posted_data[ 'billing_same_as_shipping_previous' ] ) ? $posted_data[ 'billing_same_as_shipping_previous' ] : null;
		$is_billing_same_as_shipping_checked = $this->is_billing_same_as_shipping_checked( $posted_data );

		// Bail when toggling "same as shipping" checkbox to avoid wrong data being saved
		if ( '1' === $is_billing_same_as_shipping_previous || true === $is_billing_same_as_shipping_checked ) { return $posted_data; }

		// Bail if forced to skip
		/**
		 * Filters the save new address data billing skip update.
		 *
		 * @since 1.5.3
		 *
		 * @param bool  $skip        Whether to skip the default behavior. Default false.
		 * @param array $posted_data Parsed posted checkout data.
		 */
		if ( apply_filters( 'fc_save_new_address_data_billing_skip_update', false, $posted_data ) ) { return $posted_data; }

		// Get list of billing fields to copy from shipping fields
		$billing_copy_shipping_field_keys = $this->get_billing_same_shipping_fields_keys();
		
		// Iterate posted data
		foreach ( $billing_copy_shipping_field_keys as $field_key ) {
			$save_field_key = str_replace( 'billing_', 'save_billing_', $field_key );
			$posted_data[ $save_field_key ] = isset( $posted_data[ $field_key ] ) ? $posted_data[ $field_key ] : '';
		}

		return $posted_data;
	}



	/**
	 * Maybe set billing address fields values to same as shipping address from the posted data.
	 *
	 * @param  array  $posted_data   Post data for all checkout fields.
	 */
	public function maybe_set_billing_address_same_as_shipping( $posted_data ) {
		// Bail if billing is displayed before shipping
		if ( $this->is_billing_address_before_shipping_address() ) { return $posted_data; }

		// Get value for billing same as shipping
		$is_billing_same_as_shipping_previous = isset( $posted_data[ 'billing_same_as_shipping_previous' ] ) ? $posted_data[ 'billing_same_as_shipping_previous' ] : null;
		$is_billing_same_as_shipping = $this->is_billing_same_as_shipping( $posted_data );
		$is_billing_same_as_shipping_checked = $this->is_billing_same_as_shipping_checked( $posted_data );

		// Save checked state of the billing same as shipping field to the session,
		// for the case the shipping country changes again and the new value is also accepted for billing.
		$this->set_billing_same_as_shipping_session( $is_billing_same_as_shipping_checked );

		// Bail if shipping address not available for billing
		if ( ! $this->is_shipping_address_available_for_billing() ) { return $posted_data; }

		// Get list of billing fields to copy from shipping fields
		$billing_copy_shipping_field_keys = $this->get_billing_same_shipping_fields_keys();

		// Get list of posted data keys
		$posted_data_field_keys = array_keys( $posted_data );

		// Maybe set post data for billing same as shipping
		if ( $is_billing_same_as_shipping ) {

			// Iterate posted data
			foreach( $billing_copy_shipping_field_keys as $field_key ) {

				// Get related field keys
				$shipping_field_key = str_replace( 'billing_', 'shipping_', $field_key );

				// Initialize new field value
				$new_field_value = null;

				// Get field value from shipping fields
				if ( in_array( $shipping_field_key, $posted_data_field_keys ) ) {
					// Copy field value from shipping fields, maybe set field as empty if not found in shipping fields
					$new_field_value = isset( $posted_data[ $shipping_field_key ] ) ? $posted_data[ $shipping_field_key ] : '';
				}

				// Filter field value before updating post data
				/**
				 * Filters a billing field value copied from the matching shipping field.
				 *
				 * @since 3.0.7
				 *
				 * @param mixed  $new_field_value    New field value.
				 * @param string $field_key          Checkout field key.
				 * @param mixed  $shipping_field_key Shipping field key.
				 * @param array  $posted_data        Parsed posted checkout data.
				 */
				$filtered_field_value = apply_filters( 'fc_billing_same_as_shipping_field_value', $new_field_value, $field_key, $shipping_field_key, $posted_data );

				// Maybe update post data with new field value
				if ( null !== $filtered_field_value )  {
					// Update post data
					$posted_data[ $field_key ] = $filtered_field_value;
					$_POST[ $field_key ] = $filtered_field_value;
				}
			}

		}
		// When switching to "billing (NOT) same as shipping", restore new billing address fields.
		else if ( '1' === $is_billing_same_as_shipping_previous ) {

			// Iterate posted data
			foreach( $billing_copy_shipping_field_keys as $field_key ) {
				// Get related field keys
				$save_field_key = str_replace( 'billing_', 'save_billing_', $field_key );

				// Get field value from new address session
				$new_field_value = $this->get_checkout_field_value_from_session( $save_field_key );

				// Maybe set field as empty if not found in session
				$new_field_value = null !== $new_field_value ? $new_field_value : '';

				// Maybe set country and state to the default location
				if ( empty( $new_field_value ) && ( strpos( $field_key, '_country' ) > 0 || strpos( $field_key, '_state' ) > 0 ) ) {
					// Get customer default location
					$customer_default_location = wc_get_customer_default_location();

					// Get field key without the address type
					$default_location_field_key = str_replace( 'billing_', '', str_replace( 'shipping_', '', $field_key ) );

					// Set field value to default location
					if ( is_array( $customer_default_location ) && array_key_exists( $default_location_field_key, $customer_default_location ) ) {
						$new_field_value = $customer_default_location[ $default_location_field_key ];
					}
				}

				// Update post data
				$posted_data[ $field_key ] = $new_field_value;
				$_POST[ $field_key ] = $new_field_value;
			}

		}

		return $posted_data;
	}

	/**
	 * Maybe set billing address session values to same as shipping when processing an order (place order).
	 *
	 * @param array $post_data Post data for all checkout fields.
	 */
	public function maybe_set_billing_address_same_as_shipping_on_process_checkout( $post_data ) {
		// Bail if billing is displayed before shipping
		if ( $this->is_billing_address_before_shipping_address() ) { return $post_data; }

		// Maybe set posted data for billing address to same as shipping
		if ( ! $this->is_billing_same_as_shipping() ) { return $post_data; }

		// Get list of billing fields to copy from shipping fields
		$billing_copy_shipping_field_keys = $this->get_billing_same_shipping_fields_keys();

		// Get list of billing fields to skip copying from shipping fields
		$skip_field_keys = $this->get_billing_same_as_shipping_skip_fields();

		// Iterate posted data
		foreach( $billing_copy_shipping_field_keys as $field_key ) {
			// Skip some fields
			if ( in_array( $field_key, $skip_field_keys ) ) { continue; }

			// Get shipping field key
			$shipping_field_key = str_replace( 'billing_', 'shipping_', $field_key );

			// Copy field value from shipping fields, maybe set field as empty if not found in shipping fields
			$new_field_value = isset( $post_data[ $shipping_field_key ] ) ? $post_data[ $shipping_field_key ] : null;
			/**
			 * Filters a billing field value copied from the matching shipping field.
			 *
			 * @since 3.0.7
			 *
			 * @param mixed  $new_field_value    New field value.
			 * @param string $field_key          Checkout field key.
			 * @param mixed  $shipping_field_key Shipping field key.
			 * @param array  $post_data          Posted checkout data.
			 */
			$new_field_value = apply_filters( 'fc_billing_same_as_shipping_field_value', $new_field_value, $field_key, $shipping_field_key, $post_data );

			// Update billing field values
			$post_data[ $field_key ] = $new_field_value;
		}

		return $post_data;
	}



	/**
	 * Maybe update saved shipping address.
	 * 
	 * @param  array  $posted_data   Post data for all checkout fields.
	 */
	public function maybe_update_saved_shipping_address( $posted_data ) {
		// Get value for shipping same as billing
		$is_shipping_same_as_billing_previous = isset( $posted_data[ 'shipping_same_as_billing_previous' ] ) ? $posted_data[ 'shipping_same_as_billing_previous' ] : null;
		$is_shipping_same_as_billing_checked = $this->is_shipping_same_as_billing_checked( $posted_data );

		// Bail when toggling "same as billing" checkbox to avoid wrong data being saved
		if ( '1' === $is_shipping_same_as_billing_previous || true === $is_shipping_same_as_billing_checked ) { return $posted_data; }

		// Bail if forced to skip
		/**
		 * Filters the save new address data shipping skip update.
		 *
		 * @since 3.1.0
		 *
		 * @param bool  $skip        Whether to skip the default behavior. Default false.
		 * @param array $posted_data Parsed posted checkout data.
		 */
		if ( apply_filters( 'fc_save_new_address_data_shipping_skip_update', false, $posted_data ) ) { return $posted_data; }

		// Get list of shipping fields to copy from billing fields
		$shipping_copy_billing_field_keys = $this->get_shipping_same_billing_fields_keys();

		// Iterate posted data
		foreach ( $shipping_copy_billing_field_keys as $field_key ) {
			$save_field_key = str_replace( 'shipping_', 'save_shipping_', $field_key );
			$posted_data[ $save_field_key ] = isset( $posted_data[ $field_key ] ) ? $posted_data[ $field_key ] : '';
		}

		return $posted_data;
	}



	/**
	 * Save the current customer shipping address to the saved session values.
	 */
	public function save_customer_shipping_address_to_session() {
		// Iterate shipping address fields
		foreach ( $this->get_address_field_keys( 'shipping' ) as $field_key ) {
			// Get related save field key
			$save_field_key = str_replace( 'shipping_', 'save_shipping_', $field_key );

			// Get current field value
			$field_value = WC()->checkout()->get_value( $field_key );

			// Maybe set an empty value when the field has no value set
			if ( null === $field_value ) {
				$field_value = '';
			}

			// Update session value
			$this->set_checkout_field_value_to_session( $save_field_key, $field_value );
		}
	}

	/**
	 * Restore the customer shipping address from the saved session values.
	 *
	 * @return  bool  True when at least one field was restored, false otherwise.
	 */
	public function restore_customer_shipping_address_from_session() {
		// Get customer object
		$customer = WC()->customer;

		// Bail if customer object is not available
		if ( ! $customer ) { return false; }

		// Initialize variables
		$restored = false;

		// Get shipping calculator post field keys
		$calc_field_post_keys = FluidCheckout_CartShippingCalculator::instance()->get_calc_shipping_address_field_post_keys();

		// Reset shipping so packages are recalculated with the restored destination
		WC()->shipping()->reset_shipping();

		// Iterate shipping address fields
		foreach ( $this->get_address_field_keys( 'shipping' ) as $field_key ) {
			// Get related save field key
			$save_field_key = str_replace( 'shipping_', 'save_shipping_', $field_key );

			// Get stashed field value
			$new_field_value = $this->get_checkout_field_value_from_session( $save_field_key );

			// Skip keys that were never stashed
			if ( null === $new_field_value ) { continue; }

			$restored = true;

			// Get the setter method name for the customer property
			$setter = "set_$field_key";

			// Maybe update customer property, unsupported fields are only kept in the session
			if ( is_callable( array( $customer, $setter ) ) ) {
				$customer->{$setter}( $new_field_value );
			}

			// Keep the checkout session in sync
			$this->set_checkout_field_value_to_session( $field_key, $new_field_value );

			// Update calculator post field values so the restored destination is not overwritten
			if ( in_array( 'calc_' . $field_key, $calc_field_post_keys, true ) ) {
				$_POST[ 'calc_' . $field_key ] = $new_field_value; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			}
		}

		// Bail if nothing was restored
		if ( ! $restored ) { return false; }

		// Save changes to the customer object
		$customer->set_calculated_shipping( true );
		$customer->save();

		return true;
	}

	/**
	 * Copy the customer billing address values into the shipping address.
	 *
	 * @return  bool  True when the shipping address was updated, false otherwise.
	 */
	public function set_customer_shipping_address_same_as_billing() {
		// Bail if billing address is not available for shipping
		if ( ! $this->is_billing_address_available_for_shipping() ) { return false; }

		// Get customer object
		$customer = WC()->customer;

		// Bail if customer object is not available
		if ( ! $customer ) { return false; }

		// Reset shipping so packages are recalculated with the new destination
		WC()->shipping()->reset_shipping();

		// Get list of shipping fields to copy from billing fields
		$shipping_copy_billing_field_keys = $this->get_shipping_same_billing_fields_keys();

		// Copy each billing field value into the matching shipping field
		foreach ( $shipping_copy_billing_field_keys as $field_key ) {
			// Get related billing field key and customer accessors
			$billing_field_key = str_replace( 'shipping_', 'billing_', $field_key );
			$setter = "set_$field_key";
			$getter = "get_$billing_field_key";

			// Skip fields not supported by the customer object
			if ( ! is_callable( array( $customer, $setter ) ) || ! is_callable( array( $customer, $getter ) ) ) { continue; }

			// Get billing field value and allow customizations
			/**
			 * Filters a shipping field value copied from the matching billing field.
			 *
			 * @since 3.1.0
			 *
			 * @param mixed  $value             Field value copied from the billing address.
			 * @param string $field_key         Shipping field key being updated.
			 * @param string $billing_field_key Matching billing field key.
			 * @param array  $args              Extra arguments. Default empty array.
			 */
			$new_field_value = apply_filters( 'fc_shipping_same_as_billing_field_value', $customer->{$getter}(), $field_key, $billing_field_key, array() );

			// Skip update when the filter returns null
			if ( null === $new_field_value ) { continue; }

			// Update customer property and keep the checkout session in sync
			$customer->{$setter}( $new_field_value );
			$this->set_checkout_field_value_to_session( $field_key, $new_field_value );
		}

		// Update the same as billing session value
		$this->set_shipping_same_as_billing_session( true );

		// Save/commit changes to the customer object
		$customer->set_calculated_shipping( true );
		$customer->save();

		return true;
	}



	/**
	 * Maybe set shipping address fields values to same as billing address from the posted data.
	 *
	 * @param  array  $posted_data   Post data for all checkout fields.
	 */
	public function maybe_set_shipping_address_same_as_billing( $posted_data ) {
		// Bail if shipping is displayed before billing
		if ( ! $this->is_billing_address_before_shipping_address() ) { return $posted_data; }

		// Get value for shipping same as billing
		$is_shipping_same_as_billing_previous = isset( $posted_data[ 'shipping_same_as_billing_previous' ] ) ? $posted_data[ 'shipping_same_as_billing_previous' ] : null;
		$is_shipping_same_as_billing = $this->is_shipping_same_as_billing( $posted_data );
		$is_shipping_same_as_billing_checked = $this->is_shipping_same_as_billing_checked( $posted_data );

		// Save checked state of the shipping same as billing field to the session,
		// for the case the billing country changes again and the new value is also accepted for shipping.
		$this->set_shipping_same_as_billing_session( $is_shipping_same_as_billing_checked );

		// Bail if billing address not available for shipping
		if ( ! $this->is_billing_address_available_for_shipping() ) { return $posted_data; }

		// Get list of shipping fields to copy from billing fields
		$shipping_copy_billing_field_keys = $this->get_shipping_same_billing_fields_keys();

		// Get list of posted data keys
		$posted_data_field_keys = array_keys( $posted_data );

		// Maybe set post data for shipping same as billing
		if ( $is_shipping_same_as_billing ) {

			// Iterate posted data
			foreach( $shipping_copy_billing_field_keys as $field_key ) {
				// Get related field keys
				$billing_field_key = str_replace( 'shipping_', 'billing_', $field_key );
				$post_field_key = str_replace( 'shipping_', 's_', $field_key );

				// Initialize new field value
				$new_field_value = null;

				// Get field value from billing fields
				if ( in_array( $billing_field_key, $posted_data_field_keys ) ) {
					// Copy field value from billing fields, maybe set field as empty if not found in shipping fields
					$new_field_value = isset( $posted_data[ $billing_field_key ] ) ? $posted_data[ $billing_field_key ] : '';
				}

				// Filter field value before updating post data
				/**
				 * Filters a shipping field value copied from the matching billing field.
				 *
				 * @since 3.1.0
				 *
				 * @param mixed  $new_field_value   New field value.
				 * @param string $field_key         Checkout field key.
				 * @param mixed  $billing_field_key Billing field key.
				 * @param array  $posted_data       Parsed posted checkout data.
				 */
				$filtered_field_value = apply_filters( 'fc_shipping_same_as_billing_field_value', $new_field_value, $field_key, $billing_field_key, $posted_data );

				// Maybe update post data with new field value
				if ( null !== $filtered_field_value )  {
					// Update post data
					$posted_data[ $field_key ] = $filtered_field_value;
					$_POST[ $post_field_key ] = $filtered_field_value;
				}
			}

		}
		// When switching to "Shipping (NOT) same as billing", restore new shipping address fields.
		else if ( '1' === $is_shipping_same_as_billing_previous ) {

			// Iterate posted data
			foreach( $shipping_copy_billing_field_keys as $field_key ) {
				// Get related field keys
				$save_field_key = str_replace( 'shipping_', 'save_shipping_', $field_key );
				$post_field_key = str_replace( 'shipping_', 's_', $field_key );

				// Get field value from new address session
				$new_field_value = $this->get_checkout_field_value_from_session( $save_field_key );

				// Maybe set field as empty if not found in session
				$new_field_value = null !== $new_field_value ? $new_field_value : '';

				// Maybe set country and state to the default location
				if ( empty( $new_field_value ) && ( strpos( $field_key, '_country' ) > 0 || strpos( $field_key, '_state' ) > 0 ) ) {
					// Get customer default location
					$customer_default_location = wc_get_customer_default_location();

					// Get field key without the address type
					$default_location_field_key = str_replace( 'billing_', '', str_replace( 'shipping_', '', $field_key ) );

					// Set field value to default location
					if ( is_array( $customer_default_location ) && array_key_exists( $default_location_field_key, $customer_default_location ) ) {
						$new_field_value = $customer_default_location[ $default_location_field_key ];
					}
				}

				// Update post data
				$posted_data[ $field_key ] = $new_field_value;
				$_POST[ $post_field_key ] = $new_field_value;
			}

		}

		return $posted_data;
	}

	/**
	 * Maybe set shipping address session values to same as billing when processing an order (place order).
	 *
	 * @param array $post_data Post data for all checkout fields.
	 */
	public function maybe_set_shipping_address_same_as_billing_on_process_checkout( $post_data ) {
		// Bail if shipping is displayed before billing
		if ( ! $this->is_billing_address_before_shipping_address() ) { return $post_data; }

		// Maybe set posted data for billing address to same as shipping
		if ( ! $this->is_shipping_same_as_billing() ) { return $post_data; }

		// Get list of shipping fields to copy from billing fields
		$shipping_copy_billing_field_keys = $this->get_shipping_same_billing_fields_keys();

		// Get list of shipping fields to skip copying from billing fields
		$skip_field_keys = $this->get_shipping_same_as_billing_skip_fields();

		// Iterate posted data
		foreach( $shipping_copy_billing_field_keys as $field_key ) {
			// Skip some fields
			if ( in_array( $field_key, $skip_field_keys ) ) { continue; }

			// Get billing field key
			$billing_field_key = str_replace( 'shipping_', 'billing_', $field_key );

			// Copy field value from billing fields, maybe set field as empty if not found in billing fields
			$new_field_value = isset( $post_data[ $billing_field_key ] ) ? $post_data[ $billing_field_key ] : null;
			/**
			 * Filters a shipping field value copied from the matching billing field.
			 *
			 * @since 3.1.0
			 *
			 * @param mixed  $new_field_value   New field value.
			 * @param string $field_key         Checkout field key.
			 * @param mixed  $billing_field_key Billing field key.
			 * @param array  $post_data         Posted checkout data.
			 */
			$new_field_value = apply_filters( 'fc_shipping_same_as_billing_field_value', $new_field_value, $field_key, $billing_field_key, $post_data );

			// Update billing field values
			$post_data[ $field_key ] = $new_field_value;
		}

		return $post_data;
	}



	/**
	 * Get list of shipping fields to copy from billing fields.
	 */
	public function get_shipping_not_needed_shipping_field_keys() {
		// Define initial list
		$shipping_copy_billing_field_keys = array(
			'shipping_first_name',
			'shipping_last_name',
			'shipping_country',
			'shipping_state',
			'shipping_postcode',
			'shipping_city',
			'shipping_address_1',
			'shipping_address_2',
		);

		// Filter field keys
		/**
		 * Filters the shipping not needed shipping field keys.
		 *
		 * @since 3.1.0
		 *
		 * @param mixed $shipping_copy_billing_field_keys Shipping copy billing field keys.
		 */
		$shipping_copy_billing_field_keys = apply_filters( 'fc_shipping_not_needed_shipping_field_keys', $shipping_copy_billing_field_keys );

		return $shipping_copy_billing_field_keys;
	}

	/**
	 * Copy the billing address field values to the shipping address for the posted data.
	 *
	 * @param   array  $posted_data   Parsed posted data for all checkout fields.
	 */
	public function copy_posted_data_billing_address_to_shipping( $posted_data ) {
		// Get list of posted data keys
		$posted_data_field_keys = array_keys( $posted_data );

		// Iterate posted data
		foreach( $this->get_shipping_not_needed_shipping_field_keys() as $field_key ) {
			// Get related billing field keys
			$billing_field_key = str_replace( 'shipping_', 'billing_', $field_key );

			// Update shipping field values
			if ( in_array( $billing_field_key, $posted_data_field_keys ) ) {
				// Copy field value from billing fields, maybe set field as empty if not found in billing fields
				$new_field_value = isset( $posted_data[ $billing_field_key ] ) ? $posted_data[ $billing_field_key ] : '';

				// Update post data
				$posted_data[ $field_key ] = $new_field_value;
				$_POST[ $field_key ] = $new_field_value;
			}

		}

		return $posted_data;
	}

	/**
	 * Maybe set shipping address fields values to same as billing address from the posted data.
	 *
	 * @param  array  $posted_data   Post data for all checkout fields.
	 */
	public function maybe_fix_shipping_address_when_shipping_not_needed( $posted_data ) {
		// Bail if cart needs shipping address
		if ( WC()->cart->needs_shipping_address() ) { return $posted_data; }

		// Bail if forced to not set shipping address
		/**
		 * Filters whether the billing address is copied to shipping when the cart does not need shipping.
		 *
		 * @since 3.2.5
		 *
		 * @param bool $value Value to filter. Default true.
		 */
		if ( true !== apply_filters( 'fc_copy_billing_to_shipping_address_when_shipping_not_needed', true ) ) { return $posted_data; }

		// Copy the billing address field values to the shipping address
		$posted_data = $this->copy_posted_data_billing_address_to_shipping( $posted_data );

		return $posted_data;
	}

	/**
	 * Maybe set shipping address session values to same as billing when processing an order (place order).
	 *
	 * @param array $post_data Post data for all checkout fields.
	 */
	public function maybe_fix_shipping_address_when_shipping_not_needed_on_process_checkout( $post_data ) {
		// Bail if cart needs shipping address
		if ( WC()->cart->needs_shipping_address() ) { return $post_data; }

		// Bail if forced to not set shipping address
		/**
		 * Filters whether the billing address is copied to shipping when the cart does not need shipping.
		 *
		 * @since 3.2.5
		 *
		 * @param bool $value Value to filter. Default true.
		 */
		if ( true !== apply_filters( 'fc_copy_billing_to_shipping_address_when_shipping_not_needed', true ) ) { return $post_data; }

		// Iterate posted data
		foreach( $this->get_shipping_not_needed_shipping_field_keys() as $field_key ) {
			// Get related billing field keys
			$billing_field_key = str_replace( 'shipping_', 'billing_', $field_key );

			// Update shipping field values
			$post_data[ $field_key ] = isset( $post_data[ $billing_field_key ] ) ? $post_data[ $billing_field_key ] : null;
		}

		return $post_data;
	}



	/**
	 * Maybe save a backup of the shipping address when the cart stops needing shipping, to restore it when shipping is needed again.
	 *
	 * @param  array  $posted_data   Post data for all checkout fields.
	 */
	public function maybe_save_shipping_address_backup( $posted_data ) {
		// Bail if cart needs shipping
		if ( WC()->cart->needs_shipping() ) { return $posted_data; }

		// Bail if a backup was already saved, as the shipping fields are only posted before the cart stops needing shipping
		if ( null !== $this->get_checkout_field_value_from_session( 'shipping_address_backup' ) ) { return $posted_data; }

		// Get posted shipping address values, including the "same as billing" checkbox
		$backup_field_keys = array_merge( $this->get_address_field_keys( 'shipping' ), array( 'shipping_same_as_billing' ) );
		$shipping_address = array_intersect_key( $posted_data, array_flip( $backup_field_keys ) );

		// Save the backup, even when empty, to know when shipping is needed again
		$this->set_checkout_field_value_to_session( 'shipping_address_backup', $shipping_address );

		return $posted_data;
	}

	/**
	 * Maybe restore the shipping address backup when the cart needs shipping again.
	 *
	 * @param  array  $posted_data   Post data for all checkout fields.
	 */
	public function maybe_restore_shipping_address_backup( $posted_data ) {
		// Bail if cart does not need shipping
		if ( ! WC()->cart->needs_shipping() ) { return $posted_data; }

		// Get shipping address backup
		$shipping_address = $this->get_checkout_field_value_from_session( 'shipping_address_backup' );

		// Bail if there is no backup
		if ( ! is_array( $shipping_address ) ) { return $posted_data; }

		// Maybe copy the billing address when it is forced to be the same, as the billing fields hold the latest address
		if ( $this->is_billing_forced_same_as_shipping() ) {
			$posted_data = $this->copy_posted_data_billing_address_to_shipping( $posted_data );
		}
		// Otherwise, restore the backup values, as the shipping fields were not on the page to be posted
		else {
			// Iterate shipping address backup fields
			foreach ( $shipping_address as $field_key => $field_value ) {
				$posted_data[ $field_key ] = $field_value;
				$_POST[ $field_key ] = $field_value;
			}
		}

		// Clear the backup
		$this->set_checkout_field_value_to_session( 'shipping_address_backup', null );

		// Set as restored, to expand the substep when the address is still incomplete
		$this->is_shipping_address_backup_restored = true;

		return $posted_data;
	}



	/**
	 * Add the billing phone to the list of fields to display on the contact step.
	 *
	 * @param   array  $display_fields  List of fields to display on the contact step.
	 */
	public function add_billing_phone_field_to_contact_fields( $display_fields ) {
		// Bail if billing phone not set to contact step
		if ( 'contact' !== FluidCheckout_Settings::instance()->get_option( 'fc_billing_phone_field_position' ) ) { return $display_fields; }

		// Add billing phone field
		$display_fields[] = 'billing_phone';

		return $display_fields;
	}

	/**
	 * Maybe change the billing phone field args when displayed on the contact step.
	 *
	 * @param   array  $fields  The billing fields.
	 */
	public function maybe_change_billing_phone_field_args_for_contact( $fields ) {
		// Define variables
		$field_key = 'billing_phone';

		// Bail if field is not present
		if ( ! array_key_exists( $field_key, $fields ) ) { return $fields; }

		// Bail if field is not set to be displayed on the contact step
		if ( ! in_array( $field_key, FluidCheckout_Steps::instance()->get_contact_step_display_field_ids() ) ) { return $fields; }

		// Change field args
		$fields[ $field_key ][ 'priority' ] = 20;

		return $fields;
	}

	/**
	 * Remove phone from address data.
	 * 
	 * @param   array  $address_data  The address data.
	 */
	public function maybe_remove_phone_address_data( $address_data ) {
		// Define variables
		$field_key = 'billing_phone';

		// Bail if field is not set to be displayed on the contact step
		if ( ! in_array( $field_key, FluidCheckout_Steps::instance()->get_contact_step_display_field_ids() ) ) { return $address_data; }

		// Remove phone from address data
		unset( $address_data[ 'phone' ] );

		return $address_data;
	}





	/**
	 * Checkout Step: Payment.
	 */



	/**
	 * Output payment fields.
	 * 
	 * @param  string  $step_id     Id of the step in which the substep will be rendered.
	 * @param  string  $substep_id  Id of the substep.
	 */
	public function output_substep_payment_fields( $step_id, $substep_id ) {
		wc_get_template(
			'checkout/form-payment.php',
			array(
				'checkout'          => WC()->checkout(),
			)
		);
	}



	/**
	 * Add the payment method substep review text lines.
	 * 
	 * @param  array  $review_text_lines  The list of lines to show in the substep review text.
	 */
	public function add_substep_text_lines_payment_method( $review_text_lines = array() ) {
		// Bail if payment is not required
		if ( ! WC()->cart->needs_payment() ) { return $review_text_lines; }

		// Get chosen and available payment gateways
		$available_gateways = WC()->payment_gateways()->get_available_payment_gateways();
		$chosen_payment_method = WC()->session->get( 'chosen_payment_method' );

		// Make sure we have an array of chosen payment methods
		if ( ! is_array( $chosen_payment_method ) ) {
			$chosen_payment_method = is_string( $chosen_payment_method ) && '' !== $chosen_payment_method ? array( $chosen_payment_method ) : array();
		}

		// Add a review text line for each chosen method
		foreach ( $chosen_payment_method as $chosen_method_key ) {
			// Maybe skip if gateway was not found
			if ( ! is_string( $chosen_method_key ) || '' === $chosen_method_key || ! array_key_exists( $chosen_method_key, $available_gateways ) ) { continue; }

			// Get gateway
			$gateway = $available_gateways[ $chosen_method_key ];

			// Get icon html
			// This avoids breaking update checkout AJAX calls when
			// the payment method plugin outputs HTML out of place while trying to get the icon.
			ob_start();
			echo $gateway->get_icon(); // WPCS: XSS ok.
			$icon_html = ob_get_clean();

			// Get review text line
			$payment_method_review_text = '<span class="payment-method-icon">' . $icon_html /* phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped */ . '</span>' . '<span class="payment-method-title">' . $gateway->get_title() /* phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped */ . '</span>';
			/**
			 * Filters the review text for the chosen payment method.
			 *
			 * The dynamic portion of the hook name, `$chosen_method_key`, refers to the payment
			 * gateway ID, for example `bacs`, `cheque`, or `cod`.
			 *
			 * @since 2.0.5
			 *
			 * @param string             $payment_method_review_text Payment method review text.
			 * @param WC_Payment_Gateway $gateway                    Payment gateway object.
			 */
			$payment_method_review_text = apply_filters( 'fc_payment_method_review_text_' . $chosen_method_key, $payment_method_review_text, $gateway );

			// Add review text line
			$review_text_lines[] = $payment_method_review_text;
		}

		return $review_text_lines;
	}

	/**
	 * Get payment method address substep review text.
	 */
	public function get_substep_text_payment_method() {
		return $this->get_substep_review_text( 'payment_method' );
	}

	/**
	 * Add payment method address substep review text as checkout fragment.
	 *
	 * @param   array  $fragments  Checkout fragments.
	 */
	public function add_payment_method_text_fragment( $fragments ) {
		$html = $this->get_substep_text_payment_method();
		$fragments['.fc-step__substep-text-content--payment_method'] = $html;
		return $fragments;
	}

	/**
	 * Output payment method address substep review text.
	 * 
	 * @param  string  $step_id     Id of the step in which the substep will be rendered.
	 * @param  string  $substep_id  Id of the substep.
	 */
	public function output_substep_text_payment_method( $step_id, $substep_id ) {
		echo $this->get_substep_text_payment_method();
	}



	/**
	 * Maybe suppress payment method fragment.
	 * 
	 * @param   array  $fragments  Checkout fragments.
	 */
	public function maybe_suppress_payment_methods_fragment( $fragments ) {
		// Bail if payment is not required
		if ( ! WC()->cart->needs_payment() ) { return $fragments; }

		// Bail if payment method refresh flag is not set
		if ( ! array_key_exists( 'refresh_payment_methods', $_POST ) ) { return $fragments; }

		// Maybe suppress payment method fragment
		if ( 'false' === wc_clean( wp_unslash( $_POST['refresh_payment_methods'] ?? '' ) ) ) {
			unset( $fragments[ '.woocommerce-checkout-payment' ] );
		}

		return $fragments;
	}



	/**
	 * Remove link elements from payment method icons.
	 * 
	 * @param   string  $icon  The icon html.
	 * @param   string  $id    The id of the icon.
	 */
	public function change_payment_gateway_icon_html_remove_links( $icon, $id = null ) {
		// Bail if icon html is empty
		if ( empty( $icon ) ) { return $icon; }

		// Remove links from the icon html
		$pattern = '/(<a [^<]*)([^<]*)(<\/a>)/';
		$icon = preg_replace( $pattern, '$2', $icon );

		return $icon;
	}

	/**
	 * Fix accessibility attributes for payment method icons.
	 * 
	 * @param   string  $icon  The icon html.
	 * @param   string  $id    The id of the icon.
	 */
	public function change_payment_gateway_icon_html_fix_accessibility_attributes( $icon, $id = null ) {
		// Bail if icon html is empty
		if ( empty( $icon ) ) { return $icon; }

		// Fix accessibility attributes
		$pattern = '/( alt="[^<]*")/';
		$icon = preg_replace( $pattern, 'alt="" aria-hidden="true" role="presentation"', $icon );

		return $icon;
	}



	/**
	 * Run the action hook `woocommerce_checkout_after_customer_details`.
	 */
	public function run_action_woocommerce_checkout_after_customer_details() {
		do_action( 'woocommerce_checkout_after_customer_details' );
	}



	/**
	 * END - Checkout Steps.
	 */





	/**
	 * Order Review.
	 */



	/**
	 * Output sidebar section wrapper.
	 */
	public function output_checkout_sidebar_wrapper() {
		// Initialize attributes
		$sidebar_attributes = array(
			'class' => 'fc-sidebar',
		);
		$sidebar_attributes_inner = array(
			'class' => 'fc-sidebar__inner',
		);

		// Sticky state attributes
		if ( 'yes' === FluidCheckout_Settings::instance()->get_option( 'fc_enable_checkout_sticky_order_summary' ) ) {
			$sidebar_attributes = array_merge( $sidebar_attributes, array(
				'data-sticky-states' => true,
				'data-sticky-container' => '.fc-wrapper',
			) );
			$sidebar_attributes_inner = array_merge( $sidebar_attributes_inner, array(
				'data-sticky-states-inner' => true,
			) );
		}

		// Filter attributes
		/**
		 * Filters the HTML attributes of the checkout sidebar.
		 *
		 * @since 1.2.0
		 *
		 * @param array $sidebar_attributes Sidebar attributes.
		 */
		$sidebar_attributes = apply_filters( 'fc_checkout_sidebar_attributes', $sidebar_attributes );
		/**
		 * Filters the HTML attributes of the inner checkout sidebar element.
		 *
		 * @since 1.2.0
		 *
		 * @param array $sidebar_attributes_inner Sidebar attributes inner.
		 */
		$sidebar_attributes_inner = apply_filters( 'fc_checkout_sidebar_attributes_inner', $sidebar_attributes_inner );

		// Convert attributes to string
		$sidebar_attributes_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $sidebar_attributes ), $sidebar_attributes ) );
		$sidebar_attributes_inner_str = implode( ' ', array_map( array( $this, 'map_html_attributes' ), array_keys( $sidebar_attributes_inner ), $sidebar_attributes_inner ) );
		?>
		<div <?php echo $sidebar_attributes_str; // WPCS: XSS ok. ?>>
			<div <?php echo $sidebar_attributes_inner_str; // WPCS: XSS ok. ?>>
				<?php
					/**
					 * Fires where the order review section is rendered.
					 *
					 * @since 1.2.0
					 */
					do_action( 'fc_checkout_order_review_section' );
				?>
			</div>
		</div>
		<?php
	}



	/**
	 * Get the order review section title.
	 *
	 * @return  string  The order review section title.
	 */
	public function get_order_review_title() {
		/**
		 * Filters the order review title.
		 *
		 * @since 1.2.0
		 *
		 * @param string $title Title text.
		 */
		return apply_filters( 'fc_order_review_title', __( 'Order summary', 'fluid-checkout' ) );
	}

	/**
	 * Get attributes for the order review section element.
	 *
	 * @return  array   Array of key/value html attributes.
	 */
	public function get_order_review_html_attributes() {
		// Default attributes
		$attributes = array(
			'id' => 'fc-checkout-order-review',
			'class' => 'fc-checkout-order-review',
		);

		// Maybe add flyout attributes
		if ( 'site_header' === $this->get_extra_order_summary_position() ) {
			$attributes[ 'data-flyout' ] = true;
			$attributes[ 'data-flyout-order-review' ] = true;
			$attributes[ 'data-flyout-open-animation-class' ] = 'fade-in-down';
			$attributes[ 'data-flyout-close-animation-class' ] = 'fade-out-up';
		}

		// Maybe add class for additional content inside the order summary section
		$additional_content_place_order_positions = array( 'below_order_summary', 'both_payment_and_order_summary' );
		$place_order_position = $this->get_place_order_position();
		if ( in_array( $place_order_position, $additional_content_place_order_positions ) || is_active_sidebar( 'fc_order_summary_after' ) ) {
			$attributes[ 'class' ] = $attributes[ 'class' ] . ' has-additional-content';
		}

		return $attributes;
	}

	/**
	 * Get attributes for the order review section inner element.
	 *
	 * @return  array  Array of key/value html attributes.
	 */
	public function get_order_review_html_attributes_inner() {
		// Default attributes
		$attributes = array(
			'class' => 'fc-checkout-order-review__inner',
		);

		// Maybe add flyout content attributes
		if ( 'site_header' === $this->get_extra_order_summary_position() ) {
			$attributes[ 'data-flyout-content' ] = true;
		}

		return $attributes;
	}

	/**
	 * Output Order Review.
	 */
	public function output_order_review() {
		wc_get_template(
			'checkout/review-order-section.php',
			array(
				'checkout'           => WC()->checkout(),
				'order_review_title' => $this->get_order_review_title(),
				'attributes'         => $this->get_order_review_html_attributes(),
				'attributes_inner'   => $this->get_order_review_html_attributes_inner(),
			)
		);
	}



	/**
	 * Output the order review content.
	 */
	public function output_order_review_content() {
		?>
		<div id="order_review" class="woocommerce-checkout-review-order">
			<?php do_action( 'woocommerce_checkout_order_review' ); ?>
		</div>
		<?php
	}



	/**
	 * Output the edit cart link to the order summary header section.
	 */
	public function output_order_review_header_edit_cart_link() {
		// Bail if edit cart link is disabled
		/**
		 * Filters the order summary display desktop edit cart link.
		 *
		 * @since 1.2.0
		 *
		 * @param bool $enabled Whether the feature is enabled. Default true.
		 */
		if ( true !== apply_filters( 'fc_order_summary_display_desktop_edit_cart_link', true ) ) { return; }

		?>
		<a href="<?php echo esc_url( wc_get_cart_url() ); ?>" class="fc-checkout-order-review__header-link fc-checkout-order-review__edit-cart"><?php echo esc_html( __( 'Edit cart', 'fluid-checkout' ) ); ?></a>
		<?php
	}



	/**
	 * Output checkout place order terms.
	 */
	public function output_checkout_place_order_terms() {
		wc_get_template( 'checkout/terms.php' );
	}



	/**
	 * Output checkout place order section.
	 */
	public function get_checkout_place_order_html( $step_id = 'payment', $is_sidebar = false ) {
		ob_start();
		wc_get_template(
			'checkout/place-order.php',
			array(
				'checkout'           => WC()->checkout(),
				'order_button_text'  => apply_filters( 'woocommerce_order_button_text', __( 'Place order', 'woocommerce' ) ),
			)
		);
		$place_order_html = ob_get_clean();

		// Add terms checkbox custom class
		$place_order_html = str_replace( 'input-checkbox" name="terms"', 'input-checkbox fc-terms-checkbox" name="terms"', $place_order_html );

		// Make sure there are no duplicate fields for outputting place order on the sidebar
		if ( $is_sidebar ) {
			$place_order_html = str_replace( 'class="form-row place-order', 'class="form-row place-order place-order--sidebar', $place_order_html );
			$place_order_html = str_replace( 'id="terms"', '', $place_order_html );
			$place_order_html = str_replace( 'id="place_order"', '', $place_order_html );
			$place_order_html = str_replace( 'id="woocommerce-process-checkout-nonce"', '', $place_order_html );
			$place_order_html = str_replace( 'name="terms"', '', $place_order_html );
			$place_order_html = str_replace( 'name="terms-field"', '', $place_order_html );
			$place_order_html = str_replace( 'name="woocommerce-process-checkout-nonce"', '', $place_order_html );
			$place_order_html = str_replace( 'name="_wp_http_referer"', '', $place_order_html );
		}
		else {
			$place_order_html = str_replace( 'class="form-row place-order', 'class="form-row place-order place-order--main', $place_order_html );
		}

		return $place_order_html; // WPCS: XSS ok.
	}

	/**
	 * Output checkout place order section.
	 */
	public function output_checkout_place_order_placeholder() {
		// Output place order section placeholder
		echo '<div class="fc-place-order__section-placeholder"></div>';
	}

	/**
	 * Output checkout placeholder for the place order section.
	 * 
	 * @param   string  $step_id     Id of the step in which the substep will be rendered.
	 * @param   array   $step_args   Arguments of the checkout step. For more details of what is expected see the documentation of the property `$checkout_steps` of this class.
	 * @param   array   $step_index  Position of the checkout step in the steps order, uses zero-based index,`0` is the first step.
	 * @param   string  $context     Context in which the function is running. Defaults to `checkout`.
	 */
	public function maybe_output_checkout_place_order_placeholder_for_substep( $step_id, $step_args, $step_index, $context = 'checkout' ) {
		// Bail if not on the payment step
		if ( 'payment' !== $step_id ) { return; }

		$this->output_checkout_place_order_placeholder();
	}

	/**
	 * Output checkout place order section.
	 */
	public function output_checkout_place_order_section( $step_id = 'payment', $is_sidebar = false ) {
		// Output place order section
		$section_class = true === $is_sidebar ? 'fc-place-order__section--sidebar' : 'fc-place-order__section--main';
		echo '<div class="fc-place-order__section ' . esc_attr( $section_class ) . '">';
		/**
		 * Fires where the place-order section is rendered.
		 *
		 * @since 2.2.0
		 *
		 * @param string $step_id    Checkout step ID.
		 * @param bool   $is_sidebar Is sidebar.
		 */
		do_action( 'fc_place_order', $step_id, $is_sidebar );
		echo '</div>';
	}

	/**
	 * Output checkout place order section for a substep section.
	 * 
	 * @param   string  $step_id     Id of the step in which the substep will be rendered.
	 * @param   array   $step_args   Arguments of the checkout step. For more details of what is expected see the documentation of the property `$checkout_steps` of this class.
	 * @param   array   $step_index  Position of the checkout step in the steps order, uses zero-based index,`0` is the first step.
	 * @param   string  $context     Context in which the function is running. Defaults to `checkout`.
	 */
	public function maybe_output_checkout_place_order_section_for_substep( $step_id, $step_args, $step_index, $context = 'checkout' ) {
		// Bail if not on the payment step
		if ( 'payment' !== $step_id ) { return; }

		// Output place order section
		$this->output_checkout_place_order_section( $step_id, false );
	}

	/**
	 * Output checkout place order section for the sidebar.
	 */
	public function output_checkout_place_order_section_for_sidebar() {
		$this->output_checkout_place_order_section( '__sidebar', true );
	}

	/**
	 * Output checkout place order custom buttons.
	 */
	public function output_checkout_place_order_custom_buttons( $step_id = 'payment', $is_sidebar = false ) {
		echo '<div class="fc-place-order__custom-buttons">';
		/**
		 * Fires where custom place-order buttons are rendered.
		 *
		 * @since 2.2.0
		 *
		 * @param string $step_id    Checkout step ID.
		 * @param bool   $is_sidebar Is sidebar.
		 */
		do_action( 'fc_place_order_custom_buttons', $step_id, $is_sidebar );
		echo '</div>';
	}

	/**
	 * Output checkout place order section.
	 */
	public function output_checkout_place_order( $step_id = 'payment', $is_sidebar = false ) {
		echo $this->get_checkout_place_order_html( $step_id, $is_sidebar );
	}

	/**
	 * Output checkout place order section as an additional section in the sidebar.
	 */
	public function output_checkout_place_order_for_order_summary() {
		$this->output_checkout_place_order( '__sidebar', true );
	}

	/**
	 * Add checkout fragment for the place order section.
	 *
	 * @param   array  $fragments  Checkout fragments.
	 */
	public function add_place_order_fragment( $fragments ) {
		$html = $this->get_checkout_place_order_html();
		$fragments['.place-order--main'] = $html;
		return $fragments;
	}

	/**
	 * Add checkout fragment for the place order section for the sidebar as an additional section.
	 *
	 * @param   array  $fragments  Checkout fragments.
	 */
	public function add_place_order_fragment_for_order_summary( $fragments ) {
		$html_for_sidebar = $this->get_checkout_place_order_html( '__sidebar', true );
		$fragments['.place-order--sidebar'] = $html_for_sidebar;
		return $fragments;
	}



	/**
	 * Add wrapper element and custom class for the checkout place order button.
	 * 
	 * @param   string  $button_html  The HTML of the button.
	 */
	public function add_place_order_button_wrapper_and_attributes( $button_html ) {
		// Get current checkout step
		$current_step = $this->get_current_step();

		// Maybe disable the place order button if not in the last step
		/**
		 * Filters whether the place order button is disabled until the last checkout step.
		 *
		 * @since 1.6.1
		 *
		 * @param string $value Value to filter. Default `yes`.
		 */
		if ( false !== $current_step && 'yes' === apply_filters( 'fc_checkout_maybe_disable_place_order_button', 'yes' ) && $this->is_checkout_layout_multistep() ) {
			$current_step_index = array_keys( $current_step )[0];
			$current_step_id = $current_step[ $current_step_index ][ 'step_id' ];

			$last_step = $this->get_last_step();
			$last_step_index = array_keys( $last_step )[0];
			$last_step_id = $last_step[ $last_step_index ][ 'step_id' ];

			if ( $current_step_id !== $last_step_id ) {
				// Disable button
				$button_html = str_replace( 'class="button', 'disabled class="button', $button_html );
			}
		}

		// Add extra button class and filter
		/**
		 * Filters the CSS classes for the place order button.
		 *
		 * @since 1.2.5
		 *
		 * @param string $classes CSS classes. Default `button alt`.
		 */
		$button_html = str_replace( 'class="button alt', 'class="' . esc_attr( apply_filters( 'fc_place_order_button_classes', 'button alt' ) ) . ' fc-place-order-button', $button_html );

		// Add button wrapper and return
		return '<div class="fc-place-order">' . $button_html . '</div>';
	}



	/**
	 * Maybe output the shipping methods chosen for order review section.
	 */
	public function maybe_output_order_review_shipping_method_chosen() {
		// Bail if not on checkout or cart page
		if ( ! function_exists( 'is_checkout' ) || ( ! is_checkout() && ! is_cart() && ( ! defined( 'DOING_AJAX' ) || ! DOING_AJAX ) ) ) { return; }

		// Get packages
		$packages = WC()->shipping()->get_packages();

		// Initialize variables
		$first    = true;

		// Iterate packages
		$package_index = 0;
		foreach ( $packages as $package_key => $package ) {
			$available_methods = $package[ 'rates' ];
			$chosen_method = isset( WC()->session->chosen_shipping_methods[ $package_index ] ) ? WC()->session->chosen_shipping_methods[ $package_index ] : '';
			$method = $available_methods && array_key_exists( $chosen_method, $available_methods ) ? $available_methods[ $chosen_method ] : null;
			/** translators: %d: Package number */
			$package_name = apply_filters( 'woocommerce_shipping_package_name', ( ( $package_index + 1 ) > 1 ) ? sprintf( _x( 'Shipping %d', 'shipping packages', 'fluid-checkout' ), ( $package_index + 1 ) ) : _x( 'Shipping', 'shipping packages', 'fluid-checkout' ), $package_index, $package );
			$product_names = array();

			if ( count( $packages ) > 1 ) {
				foreach ( $package['contents'] as $item_id => $values ) {
					$product_names[ $item_id ] = $values['data']->get_name() . ' &times;' . $values['quantity'];
				}
				$product_names = apply_filters( 'woocommerce_shipping_package_details_array', $product_names, $package );
			}

			/**
			 * Filters the order summary shipping package name.
			 *
			 * @since 3.0.4
			 *
			 * @param string           $package_name  Package name.
			 * @param WC_Shipping_Rate $method        Method.
			 * @param int              $package_index Zero-based package index.
			 * @param array            $package       Shipping package data.
			 */
			$package_name = apply_filters( 'fc_order_summary_shipping_package_name', $package_name, $method, $package_index, $package );

			// Get formatted shipping price
			$formatted_shipping_price = $method ? $this->get_cart_totals_shipping_method_label( $method, $package_index, $package, $package_name ) : '';

			wc_get_template(
				'checkout/review-order-shipping.php',
				array(
					'package'                  => $package,
					'available_methods'        => $available_methods,
					'show_package_details'     => count( $packages ) > 1,
					'show_shipping_calculator' => is_cart() && apply_filters( 'woocommerce_shipping_show_shipping_calculator', $first, $package_index, $package ),
					'package_details'          => implode( ', ', $product_names ),
					'package_name'             => $package_name,
					'formatted_shipping_price' => $formatted_shipping_price,
					'index'                    => $package_index,
					'chosen_method'            => $chosen_method,
					'method'                   => $method,
					'formatted_destination'    => WC()->countries->get_formatted_address( $package[ 'destination' ], ', ' ),
					'has_calculated_shipping'  => WC()->customer->has_calculated_shipping(),
				)
			);

			$first = false;
			$package_index++;
		}
	}



	/**
	 * Output the order review actions for mobile devices.
	 */
	public function run_action_sidebar_before_actions_for_backwards_compatibility() {
		/**
		 * Fires before the actions in the order review sidebar.
		 *
		 * @since 1.2.0
		 */
		do_action( 'fc_checkout_order_review_sidebar_before_actions' );
	}

	/**
	 * Output the order review actions for mobile devices.
	 */
	public function output_order_review_actions_mobile() {
		// Bail if order summary not set to display on site header
		if ( 'site_header' !== $this->get_extra_order_summary_position() ) { return; }

		// Output the order review actions
		?>
		<div class="fc-checkout-order-review__actions-mobile">
			<a href="<?php echo esc_url( wc_get_cart_url() ); ?>" class="fc-checkout-order-review__edit-cart"><?php echo esc_html( __( 'Edit cart', 'fluid-checkout' ) ); ?></a>
			<button type="button" class="fc-checkout-order-review__close-order-summary <?php
				/**
				 * Filters the CSS classes of the order summary continue button.
				 *
				 * @since 1.2.0
				 *
				 * @param string $classes CSS classes. Default `button`.
				 */
				echo esc_attr( apply_filters( 'fc_order_summary_continue_button_classes', 'button' ) );
			?>" data-flyout-close aria-label="<?php echo esc_html( __( 'Close and continue with checkout', 'fluid-checkout' ) ); ?>"><?php echo esc_html( __( 'Continue', 'fluid-checkout' ) ); ?></button>
		</div>
		<?php
	}



	/**
	 * Get shipping method label with only the cost, removing the label of the shipping method chosen.
	 *
	 * This function is intended to be used on the order summary shipping row only.
	 * Changing the shipping method label with `woocommerce_cart_shipping_method_full_label` could have unintended consequences.
	 *
	 * @param  WC_Shipping_Rate  $method         Shipping method rate data.
	 * @param  int               $package_index  Package index.
	 * @param  array             $package        Package data.
	 * @param  string            $package_name   Shipping package name.
	 *
	 * @return  string                  Shipping method label with only the cost.
	 */
	public function get_cart_totals_shipping_method_label( $method, $package_index = 0, $package = null, $package_name = '' ) {
		// Bail if shipping method data is not available
		if ( ! $method ) { return; }

		// Get the shipping method label from WooCommerce.
		// This ensures that changes to the shipping method label applied by other plugins are also applied here.
		$shipping_total_label = wc_cart_totals_shipping_method_label( $method );

		// Get whether shipping method has costs
		$has_cost = $this->has_shipping_method_cost( $method );

		// Maybe remove the shipping method label, leaving only the cost
		if ( $has_cost ) {
			// Get the shipping method label and total
			$method_label = $method->get_label();
			$shipping_total_label = str_replace( $method_label.': ', '', $shipping_total_label );
		}
		// Otherwise, show only the zero-cost setting text ("0.00" or "Free")
		else {
			$shipping_total_label = $this->get_shipping_method_cost_html( $method );
		}

		// Filter the shipping method label
		/**
		 * Filters the HTML for the order summary shipping package price.
		 *
		 * @since 3.0.4
		 *
		 * @param string           $shipping_total_label Shipping total label.
		 * @param WC_Shipping_Rate $method               Method.
		 * @param int              $package_index        Zero-based package index.
		 * @param array            $package              Shipping package data.
		 * @param string           $package_name         Package name.
		 */
		$shipping_total_label = apply_filters( 'fc_order_summary_shipping_package_price_html', $shipping_total_label, $method, $package_index, $package, $package_name );

		return $shipping_total_label;
	}



	/**
	 * Get the product name of a cart item, including selected "Any" attribute values of variations.
	 *
	 * @since 5.0.0
	 *
	 * @param   array       $cart_item      Cart item object.
	 * @param   WC_Product  $product        The product object.
	 *
	 * @return  string                      The product name.
	 */
	public function get_cart_item_product_name( $cart_item, $product ) {
		// Use the `WC_Cart::get_item_product_name()` method when available (WooCommerce 11.2.0+)
		if ( WC()->cart && method_exists( WC()->cart, 'get_item_product_name' ) ) {
			return WC()->cart->get_item_product_name( $cart_item, $product );
		}

		// Fallback to the product name for older versions of WooCommerce
		return $product instanceof WC_Product ? $product->get_name() : '';
	}

	/**
	 * Output the cart item remove button.
	 *
	 * @param   array       $cart_item      Cart item object.
	 * @param   string      $cart_item_key  Cart item key.
	 * @param   WC_Product  $product        The product object.
	 */
	public function output_order_summary_cart_item_product_name( $cart_item, $cart_item_key, $product ) {
		// CHANGE: Use cart item product name API and wrapper markup for the order summary (WooCommerce 11.2.0 review-order.php)
		$cart_item_name = $this->get_cart_item_product_name( $cart_item, $product );
		$product_name   = apply_filters( 'woocommerce_cart_item_name', $cart_item_name, $cart_item, $cart_item_key );
		echo '<div class="cart-item__element cart-item__name">' . wp_kses_post( $product_name ) . '</div>';
	}

	/**
	 * Output the cart item unit price.
	 *
	 * @param   array       $cart_item      Cart item object.
	 * @param   string      $cart_item_key  Cart item key.
	 * @param   WC_Product  $product        The product object.
	 */
	public function output_order_summary_cart_item_unit_price( $cart_item, $cart_item_key, $product ) {
		// Bail if option is disabled
		/**
		 * Filters whether the order summary shows the cart item unit price.
		 *
		 * @since 2.1.0
		 *
		 * @param bool $enabled Whether the feature is enabled. Default true.
		 */
		if ( true !== apply_filters( 'fc_enable_order_summary_cart_item_unit_price', true ) ) { return; }

		// Item unit price
		echo '<div class="cart-item__element cart-item__price">' . apply_filters( 'woocommerce_cart_item_price', '<span class="screen-reader-text">' . esc_html( __( 'Price', 'woocommerce' ) ) . ': </span>' . WC()->cart->get_product_price( $product ), $cart_item, $cart_item_key ) . '</div>'; // PHPCS: XSS ok.
	}

	/**
	 * Output the cart item meta data.
	 *
	 * @param   array       $cart_item      Cart item object.
	 * @param   string      $cart_item_key  Cart item key.
	 * @param   WC_Product  $product        The product object.
	 */
	public function output_order_summary_cart_item_meta_data( $cart_item, $cart_item_key, $product ) {
		// CHANGE: Pass cart item product name for formatted meta output (WooCommerce 11.2.0 review-order.php)
		$cart_item_name = $this->get_cart_item_product_name( $cart_item, $product );
		$item_meta_data = wc_get_formatted_cart_item_data( $cart_item, false, $cart_item_name );

		// Bail if meta data is empty
		if ( empty( $item_meta_data ) ) { return; }

		$item_meta_html = '<div class="cart-item__element cart-item__meta">' . $item_meta_data . '</div>';
		echo $item_meta_html; // PHPCS: XSS ok.
	}

	/**
	 * Output the cart item quantity field.
	 *
	 * @param   array       $cart_item      Cart item object.
	 * @param   string      $cart_item_key  Cart item key.
	 * @param   WC_Product  $product        The product object.
	 */
	public function output_order_summary_cart_item_quantity( $cart_item, $cart_item_key, $product ) {
		echo apply_filters( 'woocommerce_checkout_cart_item_quantity', ' <strong class="product-quantity">' . sprintf( '&times;&nbsp;%s', esc_html( $cart_item['quantity'] ) ) . '</strong>', $cart_item, $cart_item_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}


	/**
	 * END - Order Review.
	 */





	/**
	 * Persisted Data
	 */



	/**
	 * Get list of checkout field keys that are supported by `WC_Customer` object.
	 *
	 * @return  array  List of checkout field keys.
	 */
	public function get_supported_customer_property_field_keys() {
		// Initialize list of supported field keys
		$customer_supported_field_keys = array();

		// Get customer object
		$customer = WC()->customer;

		// Get checkout fields
		$fields = WC()->checkout()->get_checkout_fields();

		// Use the `WC_Customer` object for supported properties
		foreach ( $fields as $fieldset_key => $fieldset ) {

			// Iterate checkout fieldset groups (ie. billing, shipping, account)
			foreach ( $fieldset as $field_key => $field ) {

				// Get the setter method name for the customer property
				$setter = "set_$field_key";

				// Check if the setter method is supported
				if ( is_callable( array( $customer, $setter ) ) ) {
					// Add field key to the list of already saved values
					$customer_supported_field_keys[] = $field_key;
				}

			}

		}

		return $customer_supported_field_keys;
	}

	/**
	 * Get list of checkout field keys that are not supported by `WC_Customer` object, and therefore needs to be saved to the session.
	 * 
	 * @param   array  $parsed_posted_data  The parsed posted data.
	 *
	 * @return  array                       List of checkout field keys.
	 */
	public function get_customer_session_field_keys( $parsed_posted_data = null ) {
		// Get parsed posted data
		if ( null === $parsed_posted_data ) {
			$parsed_posted_data = $this->get_parsed_posted_data();
		}

		// Get list of field keys posted
		$session_field_keys = array_keys( $parsed_posted_data );

		$skip_field_keys = array(
			'ship_to_different_address',
			'payment_method',
			'terms-field',
			'_wp_http_referer',
		);

		// Add some fields to the skip list
		foreach ( $session_field_keys as $field_key ) {
			if (
				( strpos( $field_key, 'shipping_method[' ) !== false && strpos( $field_key, 'shipping_method[' ) === 0 ) // Target field keys such as `shipping_method[0]` and `shipping_method[1]`
				|| ( strpos( $field_key, '-nonce' ) !== false && strpos( $field_key, '-nonce' ) >= 0 ) // Target field keys such as `woocommerce-process-checkout-nonce`
			) {
				$skip_field_keys[] = $field_key;
			}
		}

		// Filter skip fields to allow developers to add more fields to the skip list
		/**
		 * Filters the checkout field keys that are not restored from the session.
		 *
		 * @since 1.2.0
		 *
		 * @param mixed $skip_field_keys    Skip field keys.
		 * @param array $parsed_posted_data Parsed posted checkout data.
		 */
		$skip_field_keys = apply_filters( 'fc_customer_persisted_data_skip_fields', $skip_field_keys, $parsed_posted_data );

		// Remove fields that should be skipped
		$session_field_keys = array_diff( $session_field_keys, $skip_field_keys );

		// Filter session field keys
		/**
		 * Filters the checkout field keys saved in the customer session.
		 *
		 * @since 4.1.0
		 *
		 * @param mixed $session_field_keys Session field keys.
		 * @param array $parsed_posted_data Parsed posted checkout data.
		 */
		$session_field_keys = apply_filters( 'fc_customer_persisted_data_session_field_keys', $session_field_keys, $parsed_posted_data );

		return $session_field_keys;
	}



	/**
	 * Parse the data from the `post_data` request parameter into an `array`.
	 */
	public function set_parsed_posted_data() {
		// Get sanitized posted data as a string
		$posted_data = isset( $_POST[ 'post_data' ] ) ? wp_unslash( $_POST[ 'post_data' ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		// Define new posted data
		$new_posted_data = array();

		// Set as posted data as empty array if `post_data` was not sent
		if ( '' === $posted_data ) {
			// Updated cached posted data
			$this->posted_data = $new_posted_data;
			return;
		}

		// Parsing posted data into an array
		$vars = explode( '&', $posted_data );
		foreach ( $vars as $key => $value ) {
			// Get decoded data
			$decoded_data = explode( '=', urldecode( $value ) );
			$field_key = $decoded_data[0];

			// Handle multi value fields
			if ( preg_match( '/\[(.*)\]$/', $field_key, $matches ) ) {
				// Get new field key, without the multi value markers
				$new_field_key = str_replace( $matches[ 0 ], '', $field_key );

				// Get value index
				$value_index = array_key_exists( 1, $matches ) ? $matches[ 1 ] : '';

				// Initialize field array on posted data
				if ( ! array_key_exists( $new_field_key, $new_posted_data ) ) {
					$new_posted_data[ $new_field_key ] = array();
				}

				// Maybe set value index if not set yet
				if ( '' === $value_index ) {
					$value_index = count( $new_posted_data[ $new_field_key ] );
				}

				// Add new field value
				$new_posted_data[ $new_field_key ][ $value_index ] = array_key_exists( 1, $decoded_data ) ? wc_clean( wp_unslash( $decoded_data[1] ) ) : null;
			}
			// Handle single value fields
			else {
				$new_posted_data[ $field_key ] = array_key_exists( 1, $decoded_data ) ? wc_clean( wp_unslash( $decoded_data[1] ) ) : null;
			}
		}

		// Maybe apply filter
		if ( ! $this->set_parsed_posted_data_filter_applied ) {
			$this->set_parsed_posted_data_filter_applied = true;

			// Updated cached posted data
			// Needed to make already parsed data available for all functions,
			// especially those used by filters hooked to `fc_set_parsed_posted_data` below.
			$this->posted_data = $new_posted_data;

			// Restore empty country/state before persist runs, so a refresh/race cannot persist `''`
			$new_posted_data = $this->maybe_restore_empty_address_fields( $new_posted_data );
			$this->posted_data = $new_posted_data;

			// Update selected shipping method session value.
			// Will be updated again after the filter is applied.
			if ( array_key_exists( 'shipping_method', $new_posted_data ) ) {
				WC()->session->set( 'chosen_shipping_methods', $new_posted_data[ 'shipping_method' ] );
			}

			// Filter to allow customizations
			/**
			 * Filters the parsed checkout form data before it is stored.
			 *
			 * @since 1.5.0
			 *
			 * @param mixed $new_posted_data New posted data.
			 */
			$new_posted_data = apply_filters( 'fc_set_parsed_posted_data', $new_posted_data );

			// Update selected shipping method session value.
			// Update one more time, to make sure the session value is updated after the filter is applied
			if ( array_key_exists( 'shipping_method', $new_posted_data ) ) {
				WC()->session->set( 'chosen_shipping_methods', $new_posted_data[ 'shipping_method' ] );
			}
		}

		// Updated cached posted data
		$this->posted_data = $new_posted_data;
	}

	/**
	 * Parse the data from the `post_data` request parameter into an `array`.
	 *
	 * @return  array  Post data for all checkout fields parsed into an `array`.
	 */
	public function get_parsed_posted_data() {
		// Maybe initialize posted data
		if ( null === $this->posted_data ) {
			$this->set_parsed_posted_data();
		}

		return $this->posted_data;
	}

	/**
	 * Clear persisted data for remaining checkout fields, usually optional empty `checkbox`, `radio` and `select` fields.
	 *
	 * @param  string  $posted_data  Post data for all checkout fields.
	 */
	public function reset_remaining_customer_persisted_data( $posted_data ) {
		// Bail if not updating via AJAX call
		if ( ! defined( 'DOING_AJAX' ) || ! DOING_AJAX ) { return $posted_data; }

		// Get parsed posted data
		if ( empty( $posted_data ) ) {
			$posted_data = $this->get_parsed_posted_data();
		}

		// Bail if no posted data is available
		if ( empty( $posted_data ) ) { return $posted_data; }

		// Get all checkout fields
		$field_groups = WC()->checkout()->get_checkout_fields();

		// Iterate checkout fields
		foreach ( $field_groups as $group_key => $fields ) {
			// Skip shipping fields if shipping address is not needed
			if ( 'shipping' === $group_key && ! WC()->cart->needs_shipping_address() ) { continue; }

			foreach( $fields as $field_key => $field_args ) {
				// Skip fields in posted data
				if ( in_array( $field_key, array_keys( $posted_data ) ) ) { continue; }

				// Keep the contact email when a refresh payload omits it
				if ( 'billing_email' === $field_key ) { continue; }

				// Set session value as empty
				$this->set_checkout_field_value_to_session( $field_key, '' );
				$posted_data[ $field_key ] = '';
			}
		}

		// Other fields
		/**
		 * Filters the parsed posted data reset field keys.
		 *
		 * @since 3.0.3
		 *
		 * @param array $value       Value to filter.
		 * @param array $posted_data Parsed posted checkout data.
		 */
		$other_fields_keys = apply_filters( 'fc_parsed_posted_data_reset_field_keys', array( 'createaccount' ), $posted_data );
		foreach ( $other_fields_keys as $field_key ) {
			if ( ! in_array( $field_key, array_keys( $posted_data ) ) ) {
				$this->set_checkout_field_value_to_session( $field_key, '' );
				$posted_data[ $field_key ] = '';
			}
		}

		return $posted_data;
	}

	/**
	 * Get a stored country/state value from the customer object, falling back to the checkout session.
	 * Uses the `edit` context so `woocommerce_customer_get_*` does not parse posted data and persist
	 * empty AJAX values before `$_POST` is restored.
	 *
	 * @param  string  $field_key  Checkout field key (ie. shipping_state).
	 */
	public function get_stored_address_field_value( $field_key ) {
		$getter = 'get_' . $field_key;
		if ( is_callable( array( WC()->customer, $getter ) ) ) {
			$value = WC()->customer->{$getter}( 'edit' );
			if ( null !== $value && '' !== $value ) {
				return $value;
			}
		}

		$session_value = $this->get_checkout_field_value_from_session( $field_key );
		if ( null !== $session_value && '' !== $session_value ) {
			return $session_value;
		}

		return '';
	}

	/**
	 * Restore empty country/state onto parsed posted data and `$_POST` from stored customer/session values.
	 * Same-country only for state, so a real country change can still clear it.
	 *
	 * Also set the AJAX `s_*` / `country` / `state` keys on `$_POST`.
	 * `WC_AJAX::update_order_review` applies those with `isset()` after `woocommerce_checkout_update_order_review`.
	 * A missing key leaves the customer unchanged, an empty string clears it.
	 *
	 * @param  array  $posted_data  Parsed checkout posted data.
	 */
	public function maybe_restore_empty_address_fields( $posted_data = array() ) {
		// Shipping country: prefer parsed `post_data`, then the AJAX `s_country` field
		$posted_s_country = array_key_exists( 'shipping_country', $posted_data ) ? $posted_data[ 'shipping_country' ] : ( isset( $_POST[ 's_country' ] ) ? wc_clean( wp_unslash( $_POST[ 's_country' ] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$posted_s_country = is_string( $posted_s_country ) ? $posted_s_country : '';
		$stored_s_country = $this->get_stored_address_field_value( 'shipping_country' );

		// Maybe restore shipping country wiped by a refresh or raced update
		if ( '' === $posted_s_country && '' !== $stored_s_country ) {
			$posted_data[ 'shipping_country' ] = $stored_s_country;
			$_POST[ 's_country' ] = $stored_s_country;
			$posted_s_country = $stored_s_country;
		}

		// Shipping state: prefer parsed `post_data`, then the AJAX `s_state` field
		$posted_s_state = array_key_exists( 'shipping_state', $posted_data ) ? $posted_data[ 'shipping_state' ] : ( isset( $_POST[ 's_state' ] ) ? wc_clean( wp_unslash( $_POST[ 's_state' ] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$posted_s_state = is_string( $posted_s_state ) ? $posted_s_state : '';
		$stored_s_state = $this->get_stored_address_field_value( 'shipping_state' );

		// Maybe restore shipping state when the country did not change.
		// A country change sends an empty state on purpose and must not reuse the previous country's code.
		if ( '' === $posted_s_state && '' !== $stored_s_state && $posted_s_country === $stored_s_country ) {
			$posted_data[ 'shipping_state' ] = $stored_s_state;
			$_POST[ 's_state' ] = $stored_s_state;
		}

		// Billing country: prefer parsed `post_data`, then the AJAX `country` field
		$posted_b_country = array_key_exists( 'billing_country', $posted_data ) ? $posted_data[ 'billing_country' ] : ( isset( $_POST[ 'country' ] ) ? wc_clean( wp_unslash( $_POST[ 'country' ] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$posted_b_country = is_string( $posted_b_country ) ? $posted_b_country : '';
		$stored_b_country = $this->get_stored_address_field_value( 'billing_country' );

		// Maybe restore billing country wiped by a refresh or raced update
		if ( '' === $posted_b_country && '' !== $stored_b_country ) {
			$posted_data[ 'billing_country' ] = $stored_b_country;
			$_POST[ 'country' ] = $stored_b_country;
			$posted_b_country = $stored_b_country;
		}

		// Billing state: prefer parsed `post_data`, then the AJAX `state` field
		$posted_b_state = array_key_exists( 'billing_state', $posted_data ) ? $posted_data[ 'billing_state' ] : ( isset( $_POST[ 'state' ] ) ? wc_clean( wp_unslash( $_POST[ 'state' ] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$posted_b_state = is_string( $posted_b_state ) ? $posted_b_state : '';
		$stored_b_state = $this->get_stored_address_field_value( 'billing_state' );

		// Maybe restore billing state when the country did not change
		if ( '' === $posted_b_state && '' !== $stored_b_state && $posted_b_country === $stored_b_country ) {
			$posted_data[ 'billing_state' ] = $stored_b_state;
			$_POST[ 'state' ] = $stored_b_state;
		}

		return $posted_data;
	}

	/**
	 * Prevent empty country/state from a refresh or same-country update from wiping values already
	 * saved on the customer before WooCommerce applies `$_POST` address fields.
	 *
	 * @param  string  $post_data  Serialized checkout form post data from the AJAX request.
	 */
	public function maybe_preserve_checkout_update_address_data( $post_data ) {
		// Bail if WC customer not available
		if ( ! function_exists( 'WC' ) || ! isset( WC()->customer ) ) { return; }

		$this->maybe_restore_empty_address_fields();
	}

	/**
	 * Check whether the current request is an admin settings preview request.
	 *
	 * @return  bool
	 */
	public function is_admin_preview_request() {
		return class_exists( 'FluidCheckout_Admin_Preview', false ) && FluidCheckout_Admin_Preview::instance()->is_preview_request();
	}

	/**
	 * Update the customer's data to the WC_Customer object.
	 *
	 * @param  string  $posted_data  Post data for all checkout fields.
	 */
	public function update_customer_persisted_data( $posted_data ) {
		// Get parsed posted data
		if ( empty( $posted_data ) ) {
			$posted_data = $this->get_parsed_posted_data();
		}

		// Keep address values restored onto `$_POST` when `post_data` still lags behind the AJAX address fields.
		if ( isset( $_POST[ 's_country' ] ) && ( ! array_key_exists( 'shipping_country', $posted_data ) || '' === $posted_data[ 'shipping_country' ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$posted_data[ 'shipping_country' ] = wc_clean( wp_unslash( $_POST[ 's_country' ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( isset( $_POST[ 's_state' ] ) && ( ! array_key_exists( 'shipping_state', $posted_data ) || '' === $posted_data[ 'shipping_state' ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$posted_data[ 'shipping_state' ] = wc_clean( wp_unslash( $_POST[ 's_state' ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( isset( $_POST[ 'country' ] ) && ( ! array_key_exists( 'billing_country', $posted_data ) || '' === $posted_data[ 'billing_country' ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$posted_data[ 'billing_country' ] = wc_clean( wp_unslash( $_POST[ 'country' ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( isset( $_POST[ 'state' ] ) && ( ! array_key_exists( 'billing_state', $posted_data ) || '' === $posted_data[ 'billing_state' ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$posted_data[ 'billing_state' ] = wc_clean( wp_unslash( $_POST[ 'state' ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		// Get customer object and supported field keys
		$customer_supported_field_keys = $this->get_supported_customer_property_field_keys();

		// Use the `WC_Customer` object for supported properties
		foreach ( $customer_supported_field_keys as $field_key ) {
			// Maybe skip email field if value is invalid
			if ( 'billing_email' === $field_key && ( ! array_key_exists( $field_key, $posted_data ) || empty( $posted_data[ $field_key ] ) || ! is_email( $posted_data[ $field_key ] ) ) ) { continue; }

			// Get the setter method name for the customer property
			$setter = "set_$field_key";

			// Check if the setter method is supported
			if ( is_callable( array( WC()->customer, $setter ) ) ) {
				// Set property value to the customer object
				if ( array_key_exists( $field_key, $posted_data ) ) {
					WC()->customer->{$setter}( $posted_data[ $field_key ] );
				}
			}
		}

		// Bail before session persistence on admin preview requests, preview session is memory-only and seeded separately
		if ( $this->is_admin_preview_request() ) {
			return $posted_data;
		}

		// Save/commit changes to the customer object
		WC()->customer->save();

		// Get list of fields to save to the session
		$session_field_keys = $this->get_customer_session_field_keys( $posted_data );

		// Save customer data to the session
		foreach ( $session_field_keys as $field_key ) {
			// Set property value to the customer object
			if ( array_key_exists( $field_key, $posted_data ) ) {
				// Keep a stored contact email when the posted value is empty or invalid
				if ( 'billing_email' === $field_key && ( '' === $posted_data[ $field_key ] || ! is_email( $posted_data[ $field_key ] ) ) ) { continue; }

				// Set session value
				$this->set_checkout_field_value_to_session( $field_key, $posted_data[ $field_key ] );
			}
			else {
				// Keep the contact email when the field is missing from the payload
				if ( 'billing_email' === $field_key ) { continue; }

				// Set session value as empty
				$this->set_checkout_field_value_to_session( $field_key, null );
			}
		}

		// Clear values for remaining checkout fields
		// Usually optional empty `checkbox`, `radio` and `select` fields
		$posted_data = $this->reset_remaining_customer_persisted_data( $posted_data );

		return $posted_data;
	}



	/**
	 * Get the list of address fields to update on the checkout form.
	 *
	 * @param   string  $address_type  The address type.
	 */
	public function get_address_field_keys( $address_type ) {
		// Initialize variables
		$field_key_prefix = $address_type . '_';

		// Get field keys from checkout fields
		$fields = WC()->checkout()->get_checkout_fields( $address_type );
		$field_keys = array_keys( $fields );

		// Skip some fields
		/**
		 * Filters the address field keys skipped when formatting an address.
		 *
		 * @since 1.5.0
		 *
		 * @param array $skip Whether to skip the default behavior.
		 */
		$skip_field_keys = apply_filters( 'fc_address_field_keys_skip_list', array( $field_key_prefix.'email' ) );
		$field_keys = array_diff( $field_keys, $skip_field_keys );

		// Maybe remove billing only fields
		if ( 'billing' === $address_type ) {
			$field_keys = array_diff( $field_keys, $this->get_billing_only_fields_keys() );
		}

		// Filter to allow customizations
		/**
		 * Filters the field keys that belong to an address type.
		 *
		 * @since 1.5.0
		 *
		 * @param string[] $field_keys   Field keys.
		 * @param string   $address_type Address type. Either `billing` or `shipping`.
		 */
		$field_keys = apply_filters( 'fc_address_field_keys', $field_keys, $address_type );

		return $field_keys;
	}



	/**
	 * Maybe change the customer address field value to get data saved to the checkout session.
	 *
	 * @param   mixed        $value      The field value.
	 * @param   WC_Customer  $customer   The customer object.
	 * 
	 * IMPORTANT: This function cannot use cached values because values for the fields
	 *            might change during the lifecycle of the request process.
	 */
	public function maybe_change_customer_address_field_value_from_checkout_data( $value, $customer ) {
		// Bail if forced to skip
		/**
		 * Filters the skip change customer address field value from checkout data.
		 *
		 * @since 4.1.0
		 *
		 * @param bool        $skip     Whether to skip the default behavior. Default false.
		 * @param mixed       $value    Value to filter.
		 * @param WC_Customer $customer Customer.
		 */
		if ( apply_filters( 'fc_skip_change_customer_address_field_value_from_checkout_data', false, $value, $customer ) ) { return $value; }

		// Get name of the current filter hook running this function
		$hook_name = current_filter();

		// Bail if the hook name is not supported
		if ( strpos( $hook_name, 'woocommerce_customer_get_' ) !== 0 ) { return $value; }

		// Get field key
		$field_key = str_replace( 'woocommerce_customer_get_', '', $hook_name );

		// Get checkout session value
		$session_value = $this->get_checkout_field_value_from_session_or_posted_data( $field_key );

		// Maybe set new value from session value, including empty values set intentionally
		if ( null !== $session_value ) {
			$value = $session_value;
		}

		// Return new value
		return $value;
	}



	/**
	 * Change default checkout field value, getting it from the persisted fields session.
	 *
	 * @param   mixed    $value   Value of the field.
	 * @param   string   $input   Checkout field key (ie. order_comments ).
	 */
	public function change_default_checkout_field_value_from_session_or_posted_data( $value, $input ) {
		// Maybe return field from persistent storage
		$value_from_persistent_storage = $this->get_checkout_field_value_from_session_or_posted_data( $input );
		if ( null !== $value_from_persistent_storage ) {
			return $value_from_persistent_storage;
		}

		return $value;
	}

	/**
	 * Maybe use the WordPress account email when the billing email meta is empty.
	 *
	 * @param   mixed   $value  Current checkout field value.
	 * @param   string  $input  Checkout field key.
	 */
	public function maybe_use_account_email_for_checkout_billing_email( $value, $input ) {
		// Bail if a valid email is already set
		if ( ! empty( $value ) && is_email( $value ) ) { return $value; }

		// Bail if the customer is not logged in
		if ( ! is_user_logged_in() ) { return $value; }

		// Get the account email
		$user = wp_get_current_user();
		if ( ! $user || ! is_email( $user->user_email ) ) { return $value; }

		return $user->user_email;
	}

	/**
	 * Get checkout field value from posted data or from the persisted fields session.
	 *
	 * @param   string   $input   Checkout field key (ie. order_comments ).
	 */
	public function get_checkout_field_value_from_session_or_posted_data( $input ) {
		// Bail if forced to skip
		/**
		 * Filters the skip checkout field value from session or posted data.
		 *
		 * @since 4.0.2
		 *
		 * @param bool  $skip  Whether to skip the default behavior. Default false.
		 * @param mixed $input Input.
		 */
		if ( true === apply_filters( 'fc_skip_checkout_field_value_from_session_or_posted_data', false, $input ) ) { return null; }

		// Maybe return field value from posted data
		$posted_data = $this->get_parsed_posted_data();
		$preserve_non_empty_field_keys = array( 'shipping_country', 'billing_country', 'shipping_state', 'billing_state', 'billing_email' );

		if ( defined( 'DOING_AJAX' ) && DOING_AJAX && array_key_exists( $input, $posted_data ) ) {
			$field_posted_data_value = $posted_data[ $input ];

			// Empty posted country/state/email should not hide the stored value during a refresh/race
			if ( '' !== $field_posted_data_value || ! in_array( $input, $preserve_non_empty_field_keys, true ) ) {
				return $field_posted_data_value;
			}
		}

		// Maybe return field value from session
		$field_session_value = $this->get_checkout_field_value_from_session( $input );
		if ( null !== $field_session_value ) {
			// Empty session values for country/state/email should not hide the customer value after refresh.
			// A raced update can store these as '', which then wins over the selected values still
			// saved on the customer object and makes the country/state appear to change or clear.
			if ( '' === $field_session_value && in_array( $input, $preserve_non_empty_field_keys, true ) ) {
				return null;
			}

			return $field_session_value;
		}

		return null;
	}

	/**
	 * Get values for a checkout field from the session. Session keys are saved with a prefix from this plugin.
	 *
	 * @param   string  $field_key  Checkout field key name (ie. order_comments ).
	 * 
	 * @return  mixed               The value of the field from the saved session.
	 */
	public function get_checkout_field_value_from_session( $field_key ) {
		// Bail if WC or session not available yet
		if ( ! function_exists( 'wC' ) || ! isset( WC()->session ) ) { return; }

		return WC()->session->get( self::SESSION_PREFIX . $field_key );
	}

	/**
	 * Set values for a checkout field to the session. Session keys are saved with a prefix from this plugin.
	 *
	 * @param   string  $field_key  Checkout field key name (ie. order_comments ).
	 * @param   mixed   $value      Value of the field.
	 * 
	 * @return  mixed               The value of the field from the saved session.
	 */
	public function set_checkout_field_value_to_session( $field_key, $value ) {
		// Bail if WC or session not available yet
		if ( ! function_exists( 'wC' ) || ! isset( WC()->session ) ) { return; }

		return WC()->session->set( self::SESSION_PREFIX . $field_key, $value );
	}

	/**
	 * Clear session values for checkout fields when the order is processed.
	 **/
	public function unset_session_customer_persisted_data_order_processed() {
		$clear_field_keys = array(
			'account_username',
			'account_password',
			'order_comments',
			'billing_same_as_shipping',
			'shipping_same_as_billing',
			'shipping_address_backup',
		);

		// Maybe set shipping fields to be cleared
		if ( is_user_logged_in() ) {
			$shipping_country = WC()->checkout()->get_value( 'shipping_country' );
			$address_fields = WC()->countries->get_address_fields( $shipping_country, 'shipping_' );
			foreach ( $address_fields as $field_key => $field_args ) {
				$clear_field_keys[] = $field_key;
			}
		}

		// Maybe set billing fields to be cleared
		if ( is_user_logged_in() || $this->is_billing_same_as_shipping() ) {
			$billing_country = WC()->checkout()->get_value( 'billing_country' );
			$address_fields = WC()->countries->get_address_fields( $billing_country, 'billing_' );

			// Keep the contact email. Other billing fields are cleared for the next checkout.
			$skip_clear_field_keys = array( 'billing_email' );

			foreach ( $address_fields as $field_key => $field_args ) {
				// Skip some fields
				if ( in_array( $field_key, $skip_clear_field_keys, true ) ) { continue; }

				// Add field to be cleared
				$save_field_key = str_replace( 'billing_', 'save_billing_', $field_key );
				$clear_field_keys[] = $field_key;
				$clear_field_keys[] = $save_field_key;
			}
		}

		// Filter clear fields to allow developers to add more fields to be cleared
		/**
		 * Filters the persisted checkout field keys cleared after the order is processed.
		 *
		 * @since 1.4.0
		 *
		 * @param mixed $clear_field_keys Clear field keys.
		 */
		$clear_field_keys = apply_filters( 'fc_customer_persisted_data_clear_fields_order_processed', $clear_field_keys );

		// Clear customer data from the session
		foreach ( $clear_field_keys as $field_key ) {
			WC()->session->__unset( self::SESSION_PREFIX . $field_key );
		}
	}

	/**
	 * Clear customer meta data fields when completing an order.
	 *
	 * @param   WC_Customer  $customer  The customer object.
	 * @param   array        $data      The posted data.
	 */
	public function clear_customer_meta_order_processed( $customer, $data ) {
		// Filter clear customer meta fields to allow developers to add more fields to be cleared
		/**
		 * Filters the customer meta keys cleared after the order is processed.
		 *
		 * @since 2.0.3
		 *
		 * @param array $value Value to filter. Default empty array.
		 */
		$clear_customer_meta_field_keys = apply_filters( 'fc_customer_meta_data_clear_fields_order_processed', array() );

		foreach ( $clear_customer_meta_field_keys as $field_key ) {
			$customer->delete_meta_data( $field_key );
		}
	}

	/**
	 * Clear session values for all checkout fields.
	 * 
	 * @param   object  $__unused_user_object  The user object.
	 **/
	public function unset_all_session_customer_persisted_data( $__unused_user_object ) {
		// Bail if session not available
		if ( ! function_exists( 'WC' ) || ! isset( WC()->session ) ) { return; }

		// Filter clear fields to allow developers to add more fields to skip being cleared
		/**
		 * Filters the persisted field keys that are not cleared.
		 *
		 * @since 1.4.0
		 *
		 * @param array $skip Whether to skip the default behavior.
		 */
		$clear_field_keys_skip_list = apply_filters( 'fc_customer_persisted_data_clear_all_fields_skip_list', array( 'order_comments' ) );

		// Get field keys from the session
		$all_session_data = WC()->session->get_session_data();
		$clear_field_keys = array();
		foreach ( array_keys( $all_session_data ) as $session_field_key ) {
			if ( 0 === strpos( $session_field_key, self::SESSION_PREFIX ) ) {
				$clear_field_keys[] = substr_replace( $session_field_key, '', strpos( $session_field_key, self::SESSION_PREFIX ), strlen( self::SESSION_PREFIX ) );
			}
		}

		// Clear customer data from the session
		foreach ( $clear_field_keys as $field_key ) {
			// Skip clearing some fields
			if ( in_array( $field_key, $clear_field_keys_skip_list ) ) { continue; }

			WC()->session->__unset( self::SESSION_PREFIX . $field_key );
		}
	}



	/**
	 * Maybe update the address data on the checkout session from the edit address pages on account pages.
	 */
	public function maybe_update_checkout_address_from_account() {
		global $wp;

		// Security checks
		$nonce_value = wc_get_var( $_REQUEST['woocommerce-edit-address-nonce'], wc_get_var( $_REQUEST['_wpnonce'], '' ) ); // @codingStandardsIgnoreLine.
		if ( ! wp_verify_nonce( $nonce_value, 'woocommerce-edit_address' ) ) { return; }
		if ( empty( $_POST['action'] ) || 'edit_address' !== $_POST['action'] ) { return; }

		wc_nocache_headers();

		$address_type = isset( $wp->query_vars['edit-address'] ) ? wc_edit_address_i18n( sanitize_title( $wp->query_vars['edit-address'] ), true ) : 'billing';

		if ( ! isset( $_POST[ $address_type . '_country' ] ) ) {
			return;
		}

		$address = WC()->countries->get_address_fields( wc_clean( wp_unslash( $_POST[ $address_type . '_country' ] ?? '' ) ), $address_type . '_' );

		foreach ( $address as $key => $field ) {
			// Maybe skip if the field has not being saved to session yet
			if ( null === $this->get_checkout_field_value_from_session( $key ) ) { continue; }

			// Keep the contact email when the account form does not post it
			if ( 'billing_email' === $key && ! isset( $_POST[ $key ] ) ) { continue; } // phpcs:ignore WordPress.Security.NonceVerification.Missing

			// Set default field type
			if ( ! isset( $field['type'] ) ) {
				$field['type'] = 'text';
			}

			// Get Value.
			if ( 'checkbox' === $field['type'] ) {
				$value = (int) isset( $_POST[ $key ] );
			} else {
				$value = isset( $_POST[ $key ] ) ? wc_clean( wp_unslash( $_POST[ $key ] ?? '' ) ) : '';
			}

			// Keep a stored contact email when the posted value is empty
			if ( 'billing_email' === $key && '' === $value ) { continue; }

			// Hook to allow modification of value.
			$value = apply_filters( 'woocommerce_process_myaccount_field_' . $key, $value );

			// Update checkout field value on session
			$this->set_checkout_field_value_to_session( $key, $value );
		}
	}



	/**
	 * END - Persisted Data
	 */





	/**
	 * DEPRECATED functions.
	 */



	/**
	 * Define wheter using distraction free header and footer templates.
	 *
	 * @return  boolean  `true` when using distraction free header and footer templates on the checkout page, `false` otherwise.
	 * 
	 * @deprecated       Use `FluidCheckout_CheckoutPageTemplate::instance()->is_distraction_free_header_footer_checkout()` instead.
	 */
	public function get_hide_site_header_footer_at_checkout() {
		// Add deprecation notice
		wc_doing_it_wrong( __FUNCTION__, 'Use FluidCheckout_CheckoutPageTemplate::instance()->is_distraction_free_header_footer_checkout() instead.', '3.0.4' );

		return FluidCheckout_CheckoutPageTemplate::instance()->is_distraction_free_header_footer_checkout();
	}



	/**
	 * Get option for hiding the site's original header and footer at the checkout page.
	 *
	 * @return       boolean  True if should hide the site's original header and footer at the checkout page, false otherwise.
	 * @deprecated            Use `FluidCheckout_DesignTemplates::instance()->output_custom_styles()` instead.
	 */
	public function output_custom_styles() {
		// Add deprecation notice
		wc_doing_it_wrong( __FUNCTION__, 'Use FluidCheckout_DesignTemplates::instance()->output_custom_styles() instead.', '3.0.0' );

		return FluidCheckout_DesignTemplates::instance()->output_custom_styles();
	}

	/**
	 * Add the custom styles for the cart page background color.
	 * @deprecated            Use `FluidCheckout_DesignTemplates::instance()->add_checkout_page_custom_styles()` instead.
	 * 
	 * @param   string  $custom_styles  The custom styles.
	 */
	public function add_checkout_page_custom_styles( $custom_styles ) {
		// Add deprecation notice
		wc_doing_it_wrong( __FUNCTION__, 'Use FluidCheckout_DesignTemplates::instance()->add_checkout_page_custom_styles() instead.', '3.0.0' );

		return FluidCheckout_DesignTemplates::instance()->add_checkout_page_custom_styles( $custom_styles );
	}

	/**
	 * Add the custom styles for the cart header background color.
	 * @deprecated            Use CSS variable `--fluidcheckout--header--background-color` instead.
	 * 
	 * @param   string  $custom_styles  The custom styles.
	 */
	public function add_checkout_header_custom_styles( $custom_styles ) {
		// Add deprecation notice
		wc_doing_it_wrong( __FUNCTION__, 'Use CSS variable `--fluidcheckout--header--background-color` instead.', '3.0.0' );

		return $custom_styles;
	}

	/**
	 * Add the custom styles for the cart footer background color.
	 * @deprecated            Use CSS variable `--fluidcheckout--footer--background-color` instead.
	 * 
	 * @param   string  $custom_styles  The custom styles.
	 */
	public function add_checkout_footer_custom_styles( $custom_styles ) {
		// Add deprecation notice
		wc_doing_it_wrong( __FUNCTION__, 'Use CSS variable `--fluidcheckout--footer--background-color` instead.', '3.0.0' );

		return $custom_styles;
	}

	/**
	 * Output contact step fields.
	 */
	public function output_step_contact_fields() {
		// Add deprecation notice
		wc_doing_it_wrong( __FUNCTION__, 'Use FluidCheckout_Steps::instance()->output_substep_contact_fields() instead.', '4.0.0' );

		$this->output_substep_contact_fields( 'contact', 'contact' );
	}

	/**
	 * Get the checkout substep title text with filters applied.
	 * 
	 * @param   string  $substep_id     Id of the substep.
	 * @param   string  $substep_title  Title of the substep.
	 */
	public function get_substep_title_with_filters( $substep_id, $substep_title ) {
		// Add deprecation notice
		wc_doing_it_wrong( __FUNCTION__, 'Use FluidCheckout_Steps::instance()->get_substep_title() instead.', '4.0.0' );

		return $this->get_substep_title( $substep_id );
	}



	/**
	 * END - DEPRECATED functions.
	 */

}

FluidCheckout_Steps::instance();
