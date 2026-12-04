<?php
defined( 'ABSPATH' ) || exit;

/**
 * Compatibility with plugin: GLS for WooCommerce (by GLS).
 */
class FluidCheckout_GLSForWooCommerce extends FluidCheckout {

	/**
	 * Class name for the plugin which this compatibility class is related to.
	 */
	public const CLASS_NAME = 'GLSShipping';

	/**
	 * Shipping rate IDs set to show the carrier logo, `null` until collected from the plugin.
	 */
	private $carrier_logo_rate_ids = null;

	/**
	 * Pickup point data from the plugin, keyed by shipping method ID.
	 */
	private $shipping_method_pickup_data = array();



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

		// Register assets
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );

		// Enqueue assets
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ), 10 );

		// JS settings object
		add_filter( 'fc_js_settings', array( $this, 'add_js_settings' ), 10 );

		// Checkout validation settings
		add_filter( 'fc_checkout_validation_script_settings', array( $this, 'change_js_settings_checkout_validation' ), 10 );

		// Shipping methods
		add_filter( 'fc_shipping_method_option_label_markup', array( $this, 'maybe_add_pickup_attributes_to_shipping_method_label' ), 10, 2 );
		add_filter( 'fc_shipping_method_option_image_html', array( $this, 'maybe_change_shipping_method_option_image_html' ), 10, 2 );

		// Output hidden fields
		add_action( 'fc_shipping_methods_after_packages_inside', array( $this, 'output_custom_hidden_fields' ), 10 );

		// Maybe set substep as incomplete
		add_filter( 'fc_is_substep_complete_shipping_method', array( $this, 'maybe_set_substep_incomplete_shipping_method' ), 10 );

		// Add substep review text lines
		add_filter( 'fc_substep_shipping_method_text_lines', array( $this, 'add_substep_text_lines_shipping_method' ), 10 );

		// Persisted data
		add_filter( 'fc_customer_persisted_data_skip_fields', array( $this, 'add_persisted_data_skip_fields' ), 10, 2 );

		// Pickup point selection
		add_action( 'wp_ajax_GLS_set_pickup_point', array( $this, 'maybe_prepare_pickup_point_selection_for_save' ), 5 ); // Before the plugin saves the pickup point selection
		add_action( 'wp_ajax_nopriv_GLS_set_pickup_point', array( $this, 'maybe_prepare_pickup_point_selection_for_save' ), 5 ); // Before the plugin saves the pickup point selection
		add_action( 'woocommerce_after_calculate_totals', array( $this, 'maybe_restore_selected_pickup_point_from_kept_selection' ), 10 );

		// Process checkout
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'maybe_clear_selected_pickup_point_for_shipping_method_without_pickup' ), 5 ); // Before the plugin validates the pickup point
	}

	/**
	 * Add or remove late hooks.
	 */
	public function late_hooks() {
		// Bail if plugin class or its method is not available
		if ( ! class_exists( self::CLASS_NAME ) || ! method_exists( self::CLASS_NAME, 'get_instance' ) ) { return; }

		// Get class object
		$class_object = GLSShipping::get_instance();

		// Remove the pickup button container from the payment step, so the plugin script adds it after the shipping methods
		remove_action( 'woocommerce_review_order_before_payment', array( $class_object, 'GLS_shipping_options' ), 200 );

		// Selected pickup point cleared on the checkout page load
		remove_action( 'wp', array( $class_object, 'checkout_init' ), 10 );
		add_action( 'wp', array( $this, 'maybe_clear_selected_pickup_point_on_page_load' ), 10 );
	}



	/**
	 * Register assets.
	 */
	public function register_assets() {
		// Scripts
		wp_register_script( 'fc-checkout-gls-for-woocommerce', FluidCheckout_Enqueue::instance()->get_script_url( 'js/compat/plugins/gls-for-woocommerce/checkout-gls-for-woocommerce' ), array( 'jquery', 'fc-utils' ), NULL, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_add_inline_script( 'fc-checkout-gls-for-woocommerce', 'window.addEventListener("load",function(){CheckoutGLSForWooCommerce.init(fcSettings.checkoutGLSForWooCommerce);});' );

		// Validation scripts
		wp_register_script( 'fc-checkout-validation-gls-for-woocommerce', FluidCheckout_Enqueue::instance()->get_script_url( 'js/compat/plugins/gls-for-woocommerce/checkout-validation-gls-for-woocommerce' ), array( 'fc-utils', 'fc-checkout-validation' ), NULL, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_add_inline_script( 'fc-checkout-validation-gls-for-woocommerce', 'window.addEventListener("load",function(){CheckoutValidationGLSForWooCommerce.init(fcSettings.checkoutValidationGLSForWooCommerce);});' );
	}

	/**
	 * Maybe enqueue assets.
	 */
	public function maybe_enqueue_assets() {
		// Bail if not at checkout
		if ( ! FluidCheckout_Steps::instance()->is_checkout_page_or_fragment() ) { return; }

		$this->enqueue_assets();
	}

	/**
	 * Enqueue assets.
	 */
	public function enqueue_assets() {
		// Scripts
		wp_enqueue_script( 'fc-checkout-gls-for-woocommerce' );
		wp_enqueue_script( 'fc-checkout-validation-gls-for-woocommerce' );
	}



	/**
	 * Add settings to the plugin settings JS object.
	 *
	 * @param  array  $settings  JS settings object of the plugin.
	 */
	public function add_js_settings( $settings ) {
		// Add validation settings
		$settings[ 'checkoutValidationGLSForWooCommerce' ] = array(
			'validationMessages'  => array(
				'pickup_point_not_selected' => __( 'Selecting a pickup point is required before proceeding.', 'fluid-checkout' ),
			),
		);

		return $settings;
	}

	/**
	 * Add settings to the plugin settings JS object for the checkout validation.
	 *
	 * @param  array  $settings  JS settings object of the plugin.
	 */
	public function change_js_settings_checkout_validation( $settings ) {
		// Get current values
		$current_validate_field_selector = array_key_exists( 'validateFieldsSelector', $settings ) ? $settings[ 'validateFieldsSelector' ] : '';
		$current_reference_node_selector = array_key_exists( 'referenceNodeSelector', $settings ) ? $settings[ 'referenceNodeSelector' ] : '';
		$current_always_validate_selector = array_key_exists( 'alwaysValidateFieldsSelector', $settings ) ? $settings[ 'alwaysValidateFieldsSelector' ] : '';

		// Prepend new values to existing settings
		$settings[ 'validateFieldsSelector' ] = 'input[name="gls_for_woocommerce-pickup_point"]' . ( ! empty( $current_validate_field_selector ) ? ', ' : '' ) . $current_validate_field_selector;
		$settings[ 'referenceNodeSelector' ] = 'input[name="gls_for_woocommerce-pickup_point"]' . ( ! empty( $current_reference_node_selector ) ? ', ' : '' ) . $current_reference_node_selector;
		$settings[ 'alwaysValidateFieldsSelector' ] = 'input[name="gls_for_woocommerce-pickup_point"]' . ( ! empty( $current_always_validate_selector ) ? ', ' : '' ) . $current_always_validate_selector;

		return $settings;
	}



	/**
	 * Maybe add the pickup point attributes from the plugin to the shipping method label.
	 *
	 * @param  string            $markup  The shipping method label markup.
	 * @param  WC_Shipping_Rate  $method  The shipping method rate.
	 */
	public function maybe_add_pickup_attributes_to_shipping_method_label( $markup, $method ) {
		// Bail if plugin class or its methods are not available
		if ( ! class_exists( self::CLASS_NAME ) || ! method_exists( self::CLASS_NAME, 'get_instance' ) || ! method_exists( self::CLASS_NAME, 'output_pickup_meta_as_html' ) ) { return $markup; }

		// Bail if not a shipping method from the plugin
		if ( ! is_object( $method ) || ! $this->is_plugin_shipping_method( $method->get_id() ) ) { return $markup; }

		// Bail if the label markup does not start with an HTML tag
		if ( ! preg_match( '/^\s*<[a-zA-Z0-9]+/', $markup, $tag_matches ) ) { return $markup; }

		// Define the attribute for shipping methods without pickup point selection,
		// as the plugin script shows the pickup button for any shipping method when none on the page has the attribute
		$attributes = ' data-has-pickup="0"';

		// Get the plugin label markup for an empty label, which only has the pickup attributes
		$plugin_markup = GLSShipping::get_instance()->output_pickup_meta_as_html( '', $method );

		// Maybe use the pickup attributes from the plugin
		if ( is_string( $plugin_markup ) && preg_match( '/^<span(\s[^>]*)>/', $plugin_markup, $attribute_matches ) ) {
			$attributes = $attribute_matches[ 1 ];
		}

		// Escape `%` characters in the attributes, as the label markup is used as a `sprintf` format
		$attributes = str_replace( '%', '%%', $attributes );

		// Add the pickup attributes to the label element, where the plugin scripts look for them
		$markup = substr_replace( $markup, $tag_matches[ 0 ] . $attributes, 0, strlen( $tag_matches[ 0 ] ) );

		return $markup;
	}



	/**
	 * Get the shipping rate IDs set to show the carrier logo in the plugin settings.
	 */
	public function get_carrier_logo_rate_ids() {
		// Bail if plugin logo class or its method is not available
		if ( ! class_exists( 'GLSMethodLogo' ) || ! method_exists( 'GLSMethodLogo', 'collect_rate_ids' ) ) { return array(); }

		// Maybe collect the rate IDs from the plugin, only once per request as it loads all shipping zones
		if ( null === $this->carrier_logo_rate_ids ) {
			$logo_object = new GLSMethodLogo();
			$rate_ids = $logo_object->collect_rate_ids();
			$this->carrier_logo_rate_ids = is_array( $rate_ids ) ? $rate_ids : array();
		}

		return $this->carrier_logo_rate_ids;
	}

	/**
	 * Maybe change the shipping method option image HTML to the carrier logo from the plugin.
	 * The plugin adds the logo through the label `:before` element, which the shipping method radio icon uses.
	 *
	 * @param  string            $html    The shipping method image HTML.
	 * @param  WC_Shipping_Rate  $method  The shipping method rate.
	 */
	public function maybe_change_shipping_method_option_image_html( $html, $method ) {
		// Bail if the plugin logo URL is not available
		if ( ! defined( 'GLS_CHECKOUT_LOGO' ) ) { return $html; }

		// Bail if not a shipping method from the plugin
		if ( ! is_object( $method ) || ! $this->is_plugin_shipping_method( $method->get_id() ) ) { return $html; }

		// Iterate rate IDs set to show the carrier logo
		foreach ( $this->get_carrier_logo_rate_ids() as $rate_id ) {
			// Skip other rates, also matching rate IDs with a suffix added by other plugins, like the plugin styles do
			if ( $rate_id !== $method->get_id() && 0 !== strpos( $method->get_id(), $rate_id . ':' ) ) { continue; }

			// Use the carrier logo from the plugin
			return '<img src="' . esc_url( GLS_CHECKOUT_LOGO ) . '" alt="GLS"/>';
		}

		return $html;
	}



	/**
	 * Check whether the shipping method is from the plugin.
	 *
	 * @param  string  $shipping_method_id  The shipping method ID.
	 */
	public function is_plugin_shipping_method( $shipping_method_id ) {
		return 0 === stripos( (string) $shipping_method_id, 'shipping_GLS_' );
	}

	/**
	 * Get the selected shipping method ID of the first package, the only one with pickup point selection in the plugin.
	 */
	public function get_selected_shipping_method_id() {
		// Bail if session is not available
		if ( ! WC()->session ) { return ''; }

		// Get the chosen shipping methods
		$chosen_methods = WC()->session->get( 'chosen_shipping_methods' );

		// Bail if no shipping method is chosen for the first package
		if ( ! is_array( $chosen_methods ) || ! isset( $chosen_methods[ 0 ] ) ) { return ''; }

		return (string) $chosen_methods[ 0 ];
	}

	/**
	 * Get the pickup point data for the shipping method from the plugin, the same it adds to its shipping rates.
	 *
	 * @param  string  $shipping_method_id  The shipping method ID.
	 */
	public function get_shipping_method_pickup_data( $shipping_method_id ) {
		// Bail if plugin class or its methods are not available
		if ( ! class_exists( 'WooGLS' ) || ! method_exists( 'WooGLS', 'instance' ) || ! method_exists( 'WooGLS', 'check_if_has_pickup_safe' ) ) { return array(); }

		// Bail if not a shipping method from the plugin
		if ( ! $this->is_plugin_shipping_method( $shipping_method_id ) ) { return array(); }

		// Maybe get the pickup point data from the plugin, only once per request for each shipping method
		if ( ! array_key_exists( $shipping_method_id, $this->shipping_method_pickup_data ) ) {
			$pickup_data = WooGLS::instance()->check_if_has_pickup_safe( new WC_Shipping_Rate( $shipping_method_id ) );
			$this->shipping_method_pickup_data[ $shipping_method_id ] = is_array( $pickup_data ) ? $pickup_data : array();
		}

		return $this->shipping_method_pickup_data[ $shipping_method_id ];
	}

	/**
	 * Get whether the shipping method has pickup point selection from the plugin.
	 *
	 * @param  string  $shipping_method_id  The shipping method ID.
	 * @param  object  $method              The shipping method object.
	 * @param  object  $order               The order object.
	 */
	public function is_shipping_method_local_pickup( $shipping_method_id, $method = null, $order = null ) {
		// Bail if not a shipping method from the plugin
		if ( ! $this->is_plugin_shipping_method( $shipping_method_id ) ) { return false; }

		// Use the pickup point saved to the order when the plugin marked the order shipping item as allowing pickup points, as order shipping items do not have the instance ID in the shipping method ID
		if ( $order instanceof WC_Order ) {
			return $method instanceof WC_Order_Item_Shipping && ! empty( $method->get_meta( 'has_pickup', true ) ) && ! empty( $order->get_meta( 'GLSpickup', true ) );
		}

		// Get the pickup point data for the shipping method
		$pickup_data = $this->get_shipping_method_pickup_data( $shipping_method_id );

		return ! empty( $pickup_data[ 'status' ] );
	}

	/**
	 * Get whether the plugin requires a pickup point for the shipping method.
	 *
	 * @param  string  $shipping_method_id  The shipping method ID.
	 */
	public function is_pickup_point_required_by_plugin( $shipping_method_id ) {
		// Get the pickup point data for the shipping method
		$pickup_data = $this->get_shipping_method_pickup_data( $shipping_method_id );

		return ! empty( $pickup_data[ 'pickupMandatory' ] );
	}

	/**
	 * Get whether a pickup point is required for the shipping method.
	 *
	 * @param  string  $shipping_method_id  The shipping method ID.
	 */
	public function is_pickup_point_required( $shipping_method_id ) {
		/**
		 * Filters whether a pickup point from the plugin GLS for WooCommerce is required for the shipping method.
		 *
		 * @since 5.0.2
		 *
		 * @param string $shipping_method_id The shipping method ID.
		 */
		return apply_filters( 'fc_compat_gls_for_woocommerce_is_pickup_point_required', $this->is_pickup_point_required_by_plugin( $shipping_method_id ), $shipping_method_id );
	}

	/**
	 * Get the label of the pickup point selected for the shipping method.
	 *
	 * @param  string  $shipping_method_id  The shipping method ID.
	 */
	public function get_selected_pickup_point_label( $shipping_method_id ) {
		// Bail if session is not available
		if ( ! WC()->session ) { return ''; }

		// Bail if not a shipping method from the plugin
		if ( ! preg_match( '/^shipping_GLS_(\d+)/', (string) $shipping_method_id, $method_matches ) ) { return ''; }

		// Bail if the selected pickup point is for another carrier
		if ( (string) WC()->session->get( 'shipping_carrier_id' ) !== $method_matches[ 1 ] ) { return ''; }

		// Bail if the plugin requires a pickup point and rejects the selected one when placing the order
		if ( $this->is_pickup_point_required_by_plugin( $shipping_method_id ) && ! $this->is_pickup_point_selection_valid_for_order( $shipping_method_id ) ) { return ''; }

		// Get the selected pickup point label
		$pickup_label = WC()->session->get( 'shipping_pickup_label' );

		// Bail if no pickup point is selected
		if ( empty( $pickup_label ) || ! is_string( $pickup_label ) ) { return ''; }

		return $pickup_label;
	}

	/**
	 * Check whether the pickup point selection the plugin keeps is for the shipping method and customer address, as the plugin checks when placing the order.
	 *
	 * @param  string  $shipping_method_id  The shipping method ID.
	 */
	public function is_pickup_point_selection_valid_for_order( $shipping_method_id ) {
		// Bail if customer is not available
		if ( ! WC()->customer ) { return false; }

		// Get the pickup point selection kept by the plugin
		$pickup_selection = $this->get_pickup_point_selection_from_session();

		// Bail if no pickup point selection is kept, as the plugin then accepts the selected pickup point
		if ( null === $pickup_selection ) { return true; }

		// Get the plugin class that checks pickup point selections
		$selection_guard = $this->get_pickup_selection_guard();

		// Bail if the plugin class is not available, as the plugin then cannot check the kept pickup point selection
		if ( null === $selection_guard ) { return true; }

		// Get the carrier ID from the shipping method ID, as `shipping_GLS_{carrier ID}...`
		$carrier_id = preg_match( '/^shipping_GLS_(\d+)/', (string) $shipping_method_id, $method_matches ) ? absint( $method_matches[ 1 ] ) : 0;

		// Check the kept pickup point selection as the plugin does when placing the order, with the customer shipping postcode and country, which Fluid Checkout always sends as the order shipping address
		// Uses the saved values, as the pickup zone filter changes the values returned otherwise
		$error_message = $selection_guard->validateForOrder( $pickup_selection, array(
			'mandatory'                => true,
			'carrier_id'               => $carrier_id,
			'method_code'              => (string) $shipping_method_id,
			'postcode'                 => WC()->customer->get_shipping_postcode( 'edit' ),
			'country'                  => WC()->customer->get_shipping_country( 'edit' ),
			'required_field_ids'       => array(),
		) );

		return null === $error_message;
	}

	/**
	 * Get the pickup point selection the plugin keeps in the session.
	 *
	 * @return  array|null  The pickup point selection, or `null` when none is kept or the plugin version does not keep pickup point selections.
	 */
	public function get_pickup_point_selection_from_session() {
		// Bail if session is not available
		if ( ! WC()->session ) { return null; }

		// Bail if the plugin version does not keep pickup point selections
		if ( ! defined( 'GLSShipping::PICKUP_SELECTION_SESSION_KEY' ) ) { return null; }

		// Get the pickup point selection kept by the plugin
		$pickup_selection = WC()->session->get( GLSShipping::PICKUP_SELECTION_SESSION_KEY );

		// Bail if no pickup point selection is kept
		if ( ! is_array( $pickup_selection ) ) { return null; }

		return $pickup_selection;
	}

	/**
	 * Get the plugin class that checks pickup point selections when placing the order, which the plugin only loads when needed.
	 *
	 * @return  GLSPickupSelectionGuard|null  The plugin class object, or `null` when not available.
	 */
	public function get_pickup_selection_guard() {
		// Maybe load the plugin class
		if ( ! class_exists( 'GLSPickupSelectionGuard' ) && defined( 'GLS_PLUGIN_PATH' ) && file_exists( GLS_PLUGIN_PATH . 'includes/core/class-GLS-pickup-selection-guard.php' ) ) {
			require_once GLS_PLUGIN_PATH . 'includes/core/class-GLS-pickup-selection-guard.php';
		}

		// Bail if plugin class or its method is not available
		if ( ! class_exists( 'GLSPickupSelectionGuard' ) || ! method_exists( 'GLSPickupSelectionGuard', 'validateForOrder' ) ) { return null; }

		return new GLSPickupSelectionGuard();
	}

	/**
	 * Get the pickup point selection the plugin keeps, when it is for the selected pickup point.
	 */
	public function get_kept_pickup_point_selection() {
		// Get the pickup point selection kept by the plugin
		$pickup_selection = $this->get_pickup_point_selection_from_session();

		// Bail if the kept pickup point selection is not for the selected pickup point
		if ( null === $pickup_selection || empty( $pickup_selection[ 'point_id' ] ) || (string) $pickup_selection[ 'point_id' ] !== (string) WC()->session->get( 'shipping_pickup_id' ) ) { return array(); }

		return $pickup_selection;
	}

	/**
	 * Get the address of the pickup point selected for the shipping method.
	 *
	 * @param  string  $shipping_method_id  The shipping method ID.
	 */
	public function get_selected_pickup_point_address_data( $shipping_method_id ) {
		// Get the selected pickup point label
		$pickup_label = $this->get_selected_pickup_point_label( $shipping_method_id );

		// Bail if no pickup point is selected
		if ( empty( $pickup_label ) ) { return array(); }

		// Get the pickup point selection the plugin keeps
		$pickup_selection = $this->get_kept_pickup_point_selection();

		// Get the pickup point details, sanitized as the plugin keeps them as sent by its pickup point map
		$pickup_point = isset( $pickup_selection[ 'point_snapshot' ] ) ? json_decode( (string) $pickup_selection[ 'point_snapshot' ], true ) : null;
		$pickup_point_info = is_array( $pickup_point ) && isset( $pickup_point[ 'information' ] ) && is_array( $pickup_point[ 'information' ] ) ? array_map( 'sanitize_text_field', array_filter( $pickup_point[ 'information' ], 'is_scalar' ) ) : array();

		// Use the label as the address when the plugin does not keep the pickup point details, as with its legacy pickup point map
		if ( empty( $pickup_point_info[ 'name' ] ) || empty( $pickup_point_info[ 'address' ] ) ) {
			return array(
				'company'    => $pickup_label,
				'country'    => $this->get_selected_pickup_point_country(),
			);
		}

		return array(
			'company'        => $pickup_point_info[ 'name' ],
			'address_1'      => $pickup_point_info[ 'address' ],
			'postcode'       => $pickup_point_info[ 'zipCode' ] ?? '',
			'city'           => $pickup_point_info[ 'city' ] ?? '',
			'country'        => $this->get_selected_pickup_point_country(),
		);
	}

	/**
	 * Get the country of the selected pickup point from the country code in its ID, as `GLS_NL-...`, as the pickup point details from the plugin do not include it.
	 */
	public function get_selected_pickup_point_country() {
		// Get the selected pickup point ID
		$pickup_point_id = WC()->session ? (string) WC()->session->get( 'shipping_pickup_id' ) : '';

		// Get the country code from the pickup point ID
		$country = preg_match( '/^GLS_([A-Z]{2})-/', $pickup_point_id, $id_matches ) ? $id_matches[ 1 ] : '';

		// Maybe use the customer shipping country when the pickup point ID has no valid country code
		// Uses the saved value, as the pickup zone filter changes the value returned otherwise
		if ( ! WC()->countries->country_exists( $country ) && WC()->customer ) {
			$country = WC()->customer->get_shipping_country( 'edit' );
		}

		return $country;
	}



	/**
	 * Output the custom hidden fields.
	 */
	public function output_custom_hidden_fields() {
		// Bail if not at checkout page or fragment
		if ( ! FluidCheckout_Steps::instance()->is_checkout_page_or_fragment() ) { return; }

		// Get the selected shipping method ID
		$method_id = $this->get_selected_shipping_method_id();

		// Bail if a pickup point is not required for the selected shipping method
		if ( ! $this->is_pickup_point_required( $method_id ) ) { return; }

		// Output the pickup point field, used to validate whether a pickup point is selected before proceeding
		echo '<div id="gls_for_woocommerce-custom_checkout_fields" class="form-row fc-no-validation-icon">';
		echo '<div class="woocommerce-input-wrapper">';
		echo '<input type="hidden" id="gls_for_woocommerce-pickup_point" name="gls_for_woocommerce-pickup_point" value="' . esc_attr( $this->get_selected_pickup_point_label( $method_id ) ) . '" class="validate-gls-for-woocommerce">';
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Maybe set the shipping method substep as incomplete when a pickup point is required and none is selected.
	 *
	 * @param  bool  $is_substep_complete  Whether the substep is complete or not.
	 */
	public function maybe_set_substep_incomplete_shipping_method( $is_substep_complete ) {
		// Bail if substep is already incomplete
		if ( ! $is_substep_complete ) { return $is_substep_complete; }

		// Get the selected shipping method ID
		$method_id = $this->get_selected_shipping_method_id();

		// Bail if a pickup point is not required for the selected shipping method
		if ( ! $this->is_pickup_point_required( $method_id ) ) { return $is_substep_complete; }

		// Maybe set the substep as incomplete when no pickup point is selected
		if ( empty( $this->get_selected_pickup_point_label( $method_id ) ) ) {
			$is_substep_complete = false;
		}

		return $is_substep_complete;
	}

	/**
	 * Add the selected pickup point to the shipping method substep review text.
	 *
	 * @param  array  $review_text_lines  The list of lines to show in the substep review text.
	 */
	public function add_substep_text_lines_shipping_method( $review_text_lines = array() ) {
		// Bail if pickup point info should not be added to the review text
		if ( ! FluidCheckout_Steps::instance()->is_pickup_point_info_review_text_lines_enabled() ) { return $review_text_lines; }

		// Bail if not an array
		if ( ! is_array( $review_text_lines ) ) { return $review_text_lines; }

		// Get the selected shipping method ID
		$method_id = $this->get_selected_shipping_method_id();

		// Bail if the selected shipping method does not have pickup point selection
		if ( ! $this->is_shipping_method_local_pickup( $method_id ) ) { return $review_text_lines; }

		// Get the selected pickup point address
		$address_data = $this->get_selected_pickup_point_address_data( $method_id );

		// Bail if no pickup point is selected
		if ( empty( $address_data ) ) { return $review_text_lines; }

		// Add the formatted pickup point address
		$review_text_lines[] = WC()->countries->get_formatted_address( $address_data );

		return $review_text_lines;
	}



	/**
	 * Add the pickup point field from the plugin to the persisted data skip list, as the plugin script sets its value for the selected pickup point.
	 *
	 * @param  array  $skip_field_keys     Checkout field keys to skip from saving to the session.
	 * @param  array  $parsed_posted_data  All parsed post data.
	 */
	public function add_persisted_data_skip_fields( $skip_field_keys, $parsed_posted_data ) {
		// Add the pickup point field
		$skip_field_keys[] = 'GLSpickup';

		return $skip_field_keys;
	}



	/**
	 * Maybe prepare the pickup point selection the plugin keeps, so the plugin saves a new selection instead of rejecting it as outdated or repeated.
	 * The plugin pickup point map numbers its changes from 1 on each page load, and from version 0 when the kept selection is for another context.
	 */
	public function maybe_prepare_pickup_point_selection_for_save() {
		// Bail if the request is not valid, as the plugin checks before saving
		if ( ! check_ajax_referer( 'GLS_nonce', 'GLS_nonce', false ) ) { return; }

		// Get the selection change sent by the plugin pickup point map
		$selection_change = json_decode( (string) file_get_contents( 'php://input' ), true );

		// Bail if not a selection change from the plugin pickup point map
		if ( ! is_array( $selection_change ) || empty( $selection_change[ 'mutationId' ] ) || ! is_string( $selection_change[ 'mutationId' ] ) ) { return; }

		// Get the pickup point selection kept by the plugin
		$pickup_selection = $this->get_pickup_point_selection_from_session();

		// Bail if no pickup point selection is kept
		if ( null === $pickup_selection ) { return; }

		// Bail if the selection change is not a new selection the plugin may reject
		if ( ! $this->is_new_pickup_point_selection_rejected_by_plugin( $selection_change, $pickup_selection ) ) { return; }

		// Set the kept selection to the version the pickup point map expects and clear its last change ID, so the plugin saves the change
		$pickup_selection[ 'selection_version' ] = isset( $selection_change[ 'expectedVersion' ] ) ? absint( $selection_change[ 'expectedVersion' ] ) : 0;
		$pickup_selection[ 'last_mutation_id' ] = '';
		WC()->session->set( GLSShipping::PICKUP_SELECTION_SESSION_KEY, $pickup_selection );
	}

	/**
	 * Check whether the selection change is a new selection the plugin may reject as outdated or repeated.
	 *
	 * @param  array  $selection_change  The selection change sent by the plugin pickup point map.
	 * @param  array  $pickup_selection  The pickup point selection kept by the plugin.
	 */
	public function is_new_pickup_point_selection_rejected_by_plugin( $selection_change, $pickup_selection ) {
		// Get the change ID, context key and pickup point ID, sanitized as the plugin saves them
		$change_id = substr( sanitize_text_field( (string) $selection_change[ 'mutationId' ] ), 0, 64 );
		$context_key = isset( $selection_change[ 'contextKey' ] ) && is_scalar( $selection_change[ 'contextKey' ] ) ? substr( sanitize_text_field( (string) $selection_change[ 'contextKey' ] ), 0, 500 ) : '';
		$pickup_point_id = isset( $selection_change[ 'PointId' ] ) && is_scalar( $selection_change[ 'PointId' ] ) ? substr( sanitize_text_field( (string) $selection_change[ 'PointId' ] ), 0, 100 ) : '';

		// Bail if the kept selection is for another address, shipping method or cart, which the plugin rejects as outdated
		if ( '' !== $context_key && ! empty( $pickup_selection[ 'context_key' ] ) && $context_key !== (string) $pickup_selection[ 'context_key' ] ) { return true; }

		// Bail if the change ID matches the last saved change for another pickup point, which the plugin rejects as repeated
		if ( isset( $pickup_selection[ 'last_mutation_id' ] ) && $change_id === (string) $pickup_selection[ 'last_mutation_id' ] && $pickup_point_id !== (string) ( $pickup_selection[ 'point_id' ] ?? '' ) ) { return true; }

		return false;
	}



	/**
	 * Maybe clear the selected pickup point on the checkout page load as the plugin does, unless the pickup point selection the plugin keeps still matches it.
	 * Otherwise the pickup point is missing until the plugin restores it with an AJAX request, which can run after the checkout is updated.
	 */
	public function maybe_clear_selected_pickup_point_on_page_load() {
		// Bail if plugin class or its methods are not available
		if ( ! class_exists( self::CLASS_NAME ) || ! method_exists( self::CLASS_NAME, 'get_instance' ) || ! method_exists( self::CLASS_NAME, 'checkout_init' ) ) { return; }

		// Bail if the pickup point selection kept by the plugin still matches the selected pickup point
		if ( $this->is_selected_pickup_point_kept_by_plugin() ) { return; }

		// Clear the selected pickup point
		GLSShipping::get_instance()->checkout_init();
	}

	/**
	 * Check whether the pickup point selection the plugin keeps matches the selected pickup point, cart, shipping method and customer address.
	 */
	public function is_selected_pickup_point_kept_by_plugin() {
		// Get the pickup point selection the plugin keeps
		$pickup_selection = $this->get_kept_pickup_point_selection();

		// Bail if the plugin does not keep a selection for the selected pickup point
		if ( empty( $pickup_selection ) ) { return false; }

		// Bail if the kept pickup point is for another cart
		if ( ! $this->is_kept_pickup_point_selection_for_cart( $pickup_selection ) ) { return false; }

		// Check whether the kept pickup point is for the selected shipping method and customer address
		return $this->is_pickup_point_selection_valid_for_order( $this->get_selected_shipping_method_id() );
	}

	/**
	 * Check whether the pickup point selection the plugin keeps is for the current cart, as the plugin pickup point map does not restore it otherwise.
	 *
	 * @param  array   $pickup_selection  The pickup point selection kept by the plugin.
	 * @param  string  $cart_hash         The cart hash to compare. Defaults to the cart hash from the browser cookie.
	 */
	public function is_kept_pickup_point_selection_for_cart( $pickup_selection, $cart_hash = null ) {
		// Bail if the kept selection has no context key to compare
		if ( empty( $pickup_selection[ 'context_key' ] ) ) { return true; }

		// Maybe get the cart hash from the browser cookie
		if ( null === $cart_hash ) {
			$cart_hash = isset( $_COOKIE[ 'woocommerce_cart_hash' ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ 'woocommerce_cart_hash' ] ) ) : '';
		}

		// Get the cart hash the plugin pickup point map adds to the context key, as `woo:{cart hash}|...`
		$context_parts = explode( '|', (string) $pickup_selection[ 'context_key' ] );

		return 'woo:' . $cart_hash === $context_parts[ 0 ];
	}

	/**
	 * Maybe restore the selected pickup point from the pickup point selection the plugin keeps, as the plugin pickup point map still shows it as selected.
	 * The plugin clears the selected pickup point when its shipping method is not available, such as with a country without its shipping methods, but keeps that selection.
	 */
	public function maybe_restore_selected_pickup_point_from_kept_selection() {
		// Bail if session is not available
		if ( ! WC()->session ) { return; }

		// Bail if not at checkout page or fragment, as requests from the plugin can run while it saves another pickup point
		if ( ! FluidCheckout_Steps::instance()->is_checkout_page_or_fragment() ) { return; }

		// Bail if a pickup point is already selected
		if ( ! empty( WC()->session->get( 'shipping_pickup_id' ) ) ) { return; }

		// Get the pickup point selection kept by the plugin
		$pickup_selection = $this->get_pickup_point_selection_from_session();

		// Bail if no pickup point selection is kept
		if ( null === $pickup_selection || empty( $pickup_selection[ 'point_id' ] ) || empty( $pickup_selection[ 'method_code' ] ) ) { return; }

		// Bail if the kept pickup point is for another cart
		// Uses the cart hash from the updated totals, as the browser cookie still has the cart hash from the previous update, which changes with the shipping costs
		if ( ! $this->is_kept_pickup_point_selection_for_cart( $pickup_selection, WC()->cart->get_cart_hash() ) ) { return; }

		// Get the selected shipping method ID
		$method_id = $this->get_selected_shipping_method_id();

		// Bail if the kept pickup point is for another shipping method or customer address
		if ( ! $this->is_pickup_point_selection_valid_for_order( $method_id ) ) { return; }

		// Restore the selected pickup point with the same session keys the plugin sets when saving it
		WC()->session->set( 'shipping_pickup_id', sanitize_text_field( (string) $pickup_selection[ 'point_id' ] ) );
		WC()->session->set( 'shipping_carrier_id', absint( $pickup_selection[ 'carrier_id' ] ?? 0 ) );
		WC()->session->set( 'shipping_method', WC()->session->get( 'chosen_shipping_methods' ) );
		WC()->session->set( 'shipping_pickup_label', sanitize_text_field( (string) ( $pickup_selection[ 'display_label' ] ?? '' ) ) );
		WC()->session->set( 'GLS_pickup_extended', sanitize_text_field( (string) ( $pickup_selection[ 'extended_info' ] ?? '' ) ) );
	}



	/**
	 * Maybe clear the pickup point left selected from another shipping method when placing an order with a shipping method that does not allow pickup points.
	 * The plugin keeps the pickup point when changing to such a shipping method from the same carrier, then rejects the order once and clears it.
	 *
	 * @param  array  $data  The posted checkout data.
	 */
	public function maybe_clear_selected_pickup_point_for_shipping_method_without_pickup( $data ) {
		// Bail if session is not available
		if ( ! WC()->session ) { return; }

		// Bail if plugin classes or their methods are not available
		if ( ! class_exists( self::CLASS_NAME ) || ! method_exists( self::CLASS_NAME, 'get_instance' ) || ! method_exists( self::CLASS_NAME, 'get_settings_from_shipping_method_id' ) || ! class_exists( 'WooGLSOrder' ) || ! isset( WooGLSOrder::$PICKUP_BEHAVIOUR_IMPOSSIBLE ) ) { return; }

		// Bail if no shipping method is posted for the first package, the only one the plugin validates
		if ( ! isset( $data[ 'shipping_method' ][ 0 ] ) ) { return; }

		// Bail if not a shipping method from the plugin
		if ( ! $this->is_plugin_shipping_method( $data[ 'shipping_method' ][ 0 ] ) ) { return; }

		// Get the shipping method settings from the plugin
		$settings = GLSShipping::get_instance()->get_settings_from_shipping_method_id( (string) $data[ 'shipping_method' ][ 0 ] );

		// Bail if the shipping method allows pickup points
		if ( ! is_array( $settings ) || ! isset( $settings[ 'pickupbehaviour' ] ) || WooGLSOrder::$PICKUP_BEHAVIOUR_IMPOSSIBLE !== intval( $settings[ 'pickupbehaviour' ] ) ) { return; }

		// Clear the selected pickup point, with the same keys the plugin clears when rejecting it
		WC()->session->__unset( 'shipping_pickup_id' );
		WC()->session->__unset( 'shipping_pickup_label' );
		WC()->session->__unset( 'GLS_pickup_extended' );
	}

}

FluidCheckout_GLSForWooCommerce::instance();
