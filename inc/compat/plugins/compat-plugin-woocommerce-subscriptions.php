<?php
defined( 'ABSPATH' ) || exit;

/**
 * Compatibility with plugin: WooCommerce Subscriptions (by WooCommerce).
 */
class FluidCheckout_WooCommerceSubscriptions extends FluidCheckout {

	/**
	 * Option key for subscription checkout account creation (WooCommerce Subscriptions).
	 */
	const SUBSCRIPTION_CHECKOUT_ACCOUNT_OPTION = 'woocommerce_enable_signup_from_checkout_for_subscriptions';



	/**
	 * __construct function.
	 */
	public function __construct( ) {
		$this->hooks();
	}



	/**
	 * Initialize hooks.
	 */
	public function hooks() {
		// Customer accounts settings
		add_filter( 'fc_wc_accounts_managed_option_ids', array( $this, 'add_managed_wc_account_option_ids' ), 10 );
		add_filter( 'fc_default_option_values', array( $this, 'add_default_option_values' ), 10 );
		add_filter( 'fc_customer_accounts_settings', array( $this, 'add_customer_accounts_settings' ), 10 );

		// Template file loader
		add_filter( 'woocommerce_locate_template', array( $this, 'locate_template' ), 100, 3 );

		// Shipping methods available for subscription plans
		remove_action( 'woocommerce_subscriptions_recurring_totals_shipping', array( 'WCS_Template_Loader', 'get_recurring_cart_shipping' ), 10 );
		add_action( 'fc_shipping_methods_after_packages_inside', array( $this, 'maybe_output_recurring_cart_shipping_options' ), 10 );
		add_action( 'woocommerce_subscriptions_recurring_totals_subtotals', array( $this, 'maybe_output_get_recurring_shipping_subtotals' ), 20 );

		// Shipping methods
		add_filter( 'fc_cart_has_multiple_packages', array( $this, 'maybe_set_cart_with_multiple_packages' ), 10 );
		add_filter( 'fc_shipping_method_display_package_destination_substep_text_lines', array( $this, 'maybe_enable_show_shipping_method_package_destination' ), 10 );
		add_filter( 'fc_shipping_method_display_package_name', array( $this, 'maybe_enable_show_shipping_method_package_name' ), 10 );
		add_filter( 'fc_subscription_shipping_package_name', array( $this, 'maybe_change_subscription_shipping_package_name' ), 10, 4 );

		// Add substep review text lines
		add_filter( 'fc_substep_shipping_method_text_lines', array( $this, 'add_substep_text_lines_shipping_method' ), 10 );

		// Order totals labels
		add_filter( 'woocommerce_get_order_item_totals', array( $this, 'maybe_change_order_item_totals_shipping_label' ), 25, 3 );
	}



	/**
	 * Register the subscription checkout account option as managed on WooCommerce Accounts settings.
	 *
	 * @param  string[]  $option_ids  Managed WooCommerce account option names.
	 * @return string[]
	 */
	public function add_managed_wc_account_option_ids( $option_ids ) {
		$option_ids   = is_array( $option_ids ) ? $option_ids : array();
		$option_ids[] = self::SUBSCRIPTION_CHECKOUT_ACCOUNT_OPTION;

		return array_values( array_unique( $option_ids ) );
	}



	/**
	 * Add the subscription checkout account option default for settings profiles.
	 *
	 * @param  array  $defaults  Fluid Checkout default option values.
	 * @return array
	 */
	public function add_default_option_values( $defaults ) {
		$defaults = is_array( $defaults ) ? $defaults : array();

		$defaults[ self::SUBSCRIPTION_CHECKOUT_ACCOUNT_OPTION ] = 'yes';

		return $defaults;
	}



	/**
	 * Add subscription checkout account creation to Customer accounts settings.
	 *
	 * @param  array  $settings  Customer accounts settings fields.
	 * @return array
	 */
	public function add_customer_accounts_settings( $settings ) {
		$settings = is_array( $settings ) ? $settings : array();

		$subscription_account_field = array(
			'title'                 => __( 'Subscription account creation', 'fluid-checkout' ),
			'desc'                  => __( 'Allow subscription customers to create an account during checkout', 'fluid-checkout' ),
			'desc_tip'              => __( 'Enable account creation at checkout for subscription purchases when account creation for other orders is disabled.', 'fluid-checkout' ),
			'id'                    => self::SUBSCRIPTION_CHECKOUT_ACCOUNT_OPTION,
			'type'                  => 'checkbox',
			'default'               => FluidCheckout_Settings::instance()->get_option_default( self::SUBSCRIPTION_CHECKOUT_ACCOUNT_OPTION ),
			'custom_attributes'     => array(
				'data-conditional-id'    => 'woocommerce_enable_signup_and_login_from_checkout',
				'data-conditional-value' => 'no',
			),
			'autoload'              => false,
		);

		$settings = $this->insert_settings_after( $settings, 'woocommerce_enable_myaccount_registration', $subscription_account_field );
		$settings = $this->maybe_extend_registration_fields_conditional_triggers( $settings );

		return $settings;
	}



	/**
	 * Extend username and password field conditionals so subscription-only signup enables them.
	 *
	 * @param  array  $settings  Customer accounts settings fields.
	 * @return array
	 */
	public function maybe_extend_registration_fields_conditional_triggers( $settings ) {
		$registration_field_ids = array(
			'woocommerce_registration_generate_username',
			'woocommerce_registration_generate_password',
		);

		$conditional_triggers = 'woocommerce_enable_signup_and_login_from_checkout|woocommerce_enable_myaccount_registration|' . self::SUBSCRIPTION_CHECKOUT_ACCOUNT_OPTION;
		if ( class_exists( 'FluidCheckout_Admin_Settings_Access' ) && FluidCheckout_Admin_Settings_Access::instance()->is_unlocked( 'pro' ) ) {
			$conditional_triggers .= '|woocommerce_enable_delayed_account_creation';
		}

		foreach ( $settings as $index => $setting ) {
			// Skip entries without a field id
			if ( ! isset( $setting['id'] ) || ! in_array( $setting['id'], $registration_field_ids, true ) ) {
				continue;
			}

			if ( ! isset( $setting['custom_attributes'] ) || ! is_array( $setting['custom_attributes'] ) ) {
				$setting['custom_attributes'] = array();
			}

			$setting['custom_attributes']['data-conditional-id'] = $conditional_triggers;
			$settings[ $index ] = $setting;
		}

		return $settings;
	}



	/**
	 * Insert one or more settings rows immediately after a field id.
	 *
	 * @param  array         $settings   Settings field list.
	 * @param  string        $after_id   Field id to insert after.
	 * @param  array|array[] $new_rows   One settings row or a list of rows.
	 * @return array
	 */
	public function insert_settings_after( $settings, $after_id, $new_rows ) {
		$new_rows = isset( $new_rows[0] ) && is_array( $new_rows[0] ) ? $new_rows : array( $new_rows );
		$result   = array();
		$inserted = false;

		foreach ( $settings as $setting ) {
			$result[] = $setting;

			// Insert new rows after the target field id
			if ( ! $inserted && isset( $setting['id'] ) && $after_id === $setting['id'] ) {
				foreach ( $new_rows as $new_row ) {
					$result[] = $new_row;
				}
				$inserted = true;
			}
		}

		return $result;
	}



	/**
	 * Maybe set cart with multiple packages.
	 * 
	 * @param  bool  $has_multiple_packages   Whether the cart has multiple packages.
	 */
	public function maybe_set_cart_with_multiple_packages( $has_multiple_packages ) {
		// Get packages count
		$packages_count = $this->get_all_packages_count();

		// Maybe set cart with multiple packages when there are at least 2 shipping packages
		if ( 1 < $packages_count ) {
			$has_multiple_packages = true;
		}

		return $has_multiple_packages;
	}

	/**
	 * Maybe disable show shipping package destination.
	 * 
	 * @param  bool  $show_package_destination   Whether to display the shipping package destination.
	 */
	public function maybe_enable_show_shipping_method_package_destination( $show_package_destination ) {
		// Get packages count
		$packages_count = $this->get_all_packages_count();

		// Maybe enable show shipping method package name when there are at least 2 shipping packages
		if ( 1 < $packages_count ) {
			$show_package_destination = false;
		}

		return $show_package_destination;
	}

	/**
	 * Maybe enable show shipping package name.
	 * 
	 * @param  bool  $show_package_name   Whether to display the shipping package name.
	 */
	public function maybe_enable_show_shipping_method_package_name( $show_package_name ) {
		// Get packages count
		$packages_count = $this->get_all_packages_count();

		// Maybe enable show shipping package name when there are at least 2 shipping packages
		if ( 1 < $packages_count ) {
			$show_package_name = true;
		}

		return $show_package_name;
	}

	/**
	 * Changes the shipping package name to add more meaningful information about it's content.
	 * COPIED FROM: `woocommerce-subscriptions/vendor/woocommerce/subscriptions-core/includes/class-wc-subscriptions-extend-store-endpoint.php`
	 *
	 * @param array $package All shipping package data.
	 * @param array $cart Recurring cart data.
	 */
	public function get_shipping_package_name( $package, $cart ) {
		$package_name = __( 'Shipping', 'woocommerce-subscriptions' );
		$interval     = wcs_cart_pluck( $cart, 'subscription_period_interval', '' );
		$period       = wcs_cart_pluck( $cart, 'subscription_period', '' );
		switch ( $period ) {
			case 'year':
				// translators: %d subscription interval.
				$package_name = $interval > 1 ? sprintf( _n( 'Shipment every %d year', 'Shipment every %d years', $interval, 'woocommerce-subscriptions' ), $interval ) : __( 'Yearly Shipment', 'woocommerce-subscriptions' );
				break;
			case 'month':
				// translators: %d subscription interval.
				$package_name = $interval > 1 ? sprintf( _n( 'Shipment every %d month', 'Shipment every %d months', $interval, 'woocommerce-subscriptions' ), $interval ) : __( 'Monthly Shipment', 'woocommerce-subscriptions' );
				break;
			case 'week':
				// translators: %d subscription interval.
				$package_name = $interval > 1 ? sprintf( _n( 'Shipment every %d week', 'Shipment every %d weeks', $interval, 'woocommerce-subscriptions' ), $interval ) : __( 'Weekly Shipment', 'woocommerce-subscriptions' );
				break;
			case 'day':
				// translators: %d subscription interval.
				$package_name = $interval > 1 ? sprintf( _n( 'Shipment every %d day', 'Shipment every %d days', $interval, 'woocommerce-subscriptions' ), $interval ) : __( 'Daily Shipment', 'woocommerce-subscriptions' );
				break;
		}
		return $package_name;
	}

	/**
	 * Maybe change the shipping package name.
	 * 
	 * @param  string  $package_name     The shipping package name.
	 * @param  int     $package_index    The shipping package index.
	 * @param  array   $package          The shipping package.
	 * @param  object  $recurring_cart   The recurring cart object.
	 */
	public function maybe_change_subscription_shipping_package_name( $package_name, $package_index, $package, $recurring_cart ) {
		// Bail if not a recurring package
		if ( ! array_key_exists( 'recurring_cart_key', $package ) ) { return $package_name; }

		// Get shipping package name
		$package_name = $this->get_shipping_package_name( $package, $recurring_cart );

		return $package_name;
	}



	/**
	 * Maybe change the shipping totals row label to Initial shipment on parent subscription orders.
	 *
	 * Runs only on supported order-total screens, and only when the zero-cost display is not the Lite default.
	 *
	 * @since 5.1.0
	 *
	 * @param  array     $total_rows   Order totals rows.
	 * @param  WC_Order  $order        Order object.
	 * @param  string    $tax_display  Tax display mode.
	 */
	public function maybe_change_order_item_totals_shipping_label( $total_rows, $order, $tax_display ) {
		// Bail if not on a supported Fluid Checkout order totals context
		if ( ! FluidCheckout_Steps::instance()->is_zero_cost_shipping_order_totals_context() ) { return $total_rows; }

		// Bail when the Lite default leaves the WooCommerce shipping row unchanged
		if ( 'hidden' === FluidCheckout_Steps::instance()->get_shipping_methods_zero_cost_display_mode() ) { return $total_rows; }

		// Bail if shipping row is not present
		if ( ! array_key_exists( 'shipping', $total_rows ) ) { return $total_rows; }

		// Bail if helper function is not available
		if ( ! function_exists( 'wcs_order_contains_subscription' ) ) { return $total_rows; }

		// Bail if the order is a subscription
		if ( function_exists( 'wcs_is_subscription' ) && wcs_is_subscription( $order ) ) { return $total_rows; }

		// Bail if the order is not a parent subscription order
		if ( ! wcs_order_contains_subscription( $order, 'parent' ) ) { return $total_rows; }

		// INTENTIONAL: Reuse WooCommerce Subscriptions string to match the checkout package name.
		$total_rows[ 'shipping' ][ 'label' ] = __( 'Initial Shipment', 'woocommerce-subscriptions' ) . ':';

		return $total_rows;
	}



	/**
	 * Locate template files from this plugin.
	 */
	public function locate_template( $template, $template_name, $template_path ) {
		$_template = null;

		// Set template path to default value when not provided
		if ( ! $template_path ) { $template_path = 'woocommerce/'; };

		// Get plugin path
		$plugin_path = self::$directory_path . 'templates/compat/plugins/woocommerce-subscriptions/';

		// Get the template from this plugin, if it exists
		if ( file_exists( $plugin_path . $template_name ) ) {
			$_template = $plugin_path . $template_name;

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
			$override_with_theme_file = apply_filters( 'fc_override_template_with_theme_file', false, $template, $template_name, $template_path );

			/**
			 * Filters whether a theme template file may replace a Fluid Checkout PRO template.
			 *
			 * Kept so callbacks on the old hook still run. Prefer `fc_override_template_with_theme_file`.
			 *
			 * @since 3.2.5
			 * @deprecated 5.0.0 Use `fc_override_template_with_theme_file` instead.
			 *
			 * @param bool   $value         Value to filter. Default false.
			 * @param string $template      Located template path.
			 * @param string $template_name Template name.
			 * @param string $template_path Template path.
			 */
			$override_with_pro_hook = apply_filters_deprecated( 'fc_pro_override_template_with_theme_file', array( false, $template, $template_name, $template_path ), '5.0.0', 'fc_override_template_with_theme_file' );

			if ( $override_with_theme_file || $override_with_pro_hook ) {
				$_template_override = locate_template( array(
					trailingslashit( $template_path ) . $template_name,
					$template_name,
				) );

				// Check if files exist before changing template
				if ( file_exists( $_template_override ) ) {
					$_template = $_template_override;
				}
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
	 * Get the shipping cost HTML for a recurring shipping method.
	 *
	 * @since 5.1.0
	 *
	 * @param  WC_Cart           $recurring_cart  Recurring cart.
	 * @param  WC_Shipping_Rate  $method          Shipping method rate data.
	 */
	public function get_recurring_shipping_method_cost_html( $recurring_cart, $method ) {
		// Get whether shipping method has costs
		$has_cost = FluidCheckout_Steps::instance()->has_shipping_method_cost( $method );

		// Initialize cost HTML variable
		$method_costs = '';

		// Maybe get shipping method costs including tax
		if ( $has_cost ) {
			// Maybe get shipping method costs including tax
			// Prices displayed including tax
			if ( WC()->cart->display_prices_including_tax() ) {
				$method_costs = wcs_cart_price_string( $method->cost + $method->get_shipping_tax(), $recurring_cart );

				// Maybe append the inclusive tax label
				if ( $method->get_shipping_tax() > 0 && ! wc_prices_include_tax() ) {
					$method_costs .= ' <small class="tax_label">' . WC()->countries->inc_tax_or_vat() . '</small>';
				}
			}
			// Otherwise get shipping method costs excluding tax
			else {
				$method_costs = wcs_cart_price_string( $method->cost, $recurring_cart );

				// Maybe append the exclusive tax label
				if ( $method->get_shipping_tax() > 0 && wc_prices_include_tax() ) {
					$method_costs .= ' <small class="tax_label">' . WC()->countries->ex_tax_or_vat() . '</small>';
				}
			}
		}
		// Otherwise, handle zero-cost display based on setting
		else {
			$method_costs = FluidCheckout_Steps::instance()->get_zero_cost_shipping_cost_html();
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
	 * Get shipping method label for a subscription plan.
	 *
	 * @param  string         $cart   The recurring cart object.
	 * @param  object|string  $method Either the name of the method's class, or an instance of the method's class.
	 */
	public function get_recurring_shipping_methods_label( $recurring_cart, $method ) {
		// Bail if function is not available
		if ( ! function_exists( 'wcs_cart_price_string' ) ) { return; }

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
		$method_costs = $this->get_recurring_shipping_method_cost_html( $recurring_cart, $method );

		// Maybe hide zero-cost in the shipping methods list when the setting is "hidden"
		$has_cost = FluidCheckout_Steps::instance()->has_shipping_method_cost( $method );
		if ( ! $has_cost && 'hidden' === FluidCheckout_Steps::instance()->get_shipping_methods_zero_cost_display_mode() ) {
			$method_costs = '';
		}

		// Maybe add shipping method costs to label
		if ( ! empty( $method_costs ) ) {
			// Add shipping method costs to label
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
	 * Get the number of recurring and initial shipping packages in the cart.
	 */
	public function get_all_packages_count() {
		// Get initial shipping packages
		$packages = WC()->shipping->get_packages();

		// Add packages count
		$packages_count = count( $packages );

		// Iterate through recurring carts
		foreach ( WC()->cart->recurring_carts as $recurring_cart_key => $recurring_cart ) {
			// Allow third parties to filter whether the recurring cart has a shipment.
			$cart_has_next_shipment = apply_filters( 'woocommerce_subscriptions_cart_has_next_shipment', 0 !== $recurring_cart->next_payment_date, $recurring_cart );

			// Increment packages count if the recurring cart contains subscriptions needing shipping.
			if ( $cart_has_next_shipment && WC_Subscriptions_Cart::cart_contains_subscriptions_needing_shipping( $recurring_cart ) ) {
				$packages_count++;
			}
		}

		return $packages_count;
	}



	/**
	 * Get the shipping package details.
	 * 
	 * @param  array  $package  The shipping package.
	 */
	public function get_package_details( $package ) {
		// Bail if package contents are not available
		if ( ! isset( $package['contents'] ) ) { return; }

		// Get product names from the package
		foreach ( $package['contents'] as $item_id => $values ) {
			$product_names[] = $values['data']->get_title() . ' &times;' . $values['quantity'];
		}

		// Combine product names into package details
		$package_details = implode( ', ', $product_names );

		return $package_details;
	}



	/**
	 * Whether package index 0 is a duplicate of the rekeyed recurring package.
	 *
	 * `WC_Cart::get_shipping_packages()` always builds index 0. Subscriptions
	 * rekeys that package while recurring totals are calculated. Skip index 0
	 * only when that rekeyed package is also in the same list. On a normal
	 * subscription cart, index 0 is the only package and must be shown.
	 *
	 * @param  array       $packages            Shipping packages from the recurring cart.
	 * @param  int|string  $package_key         Package key.
	 * @param  string      $recurring_cart_key  Recurring cart key.
	 */
	public function is_duplicate_recurring_shipping_package( $packages, $package_key, $recurring_cart_key ) {
		// Only index 0 is the package WooCommerce always creates.
		if ( 0 !== $package_key && '0' !== $package_key ) { return false; }

		if ( ! class_exists( 'WC_Subscriptions_Cart' ) || ! method_exists( 'WC_Subscriptions_Cart', 'get_recurring_shipping_package_key' ) ) { return false; }

		$rekeyed_package_key = WC_Subscriptions_Cart::get_recurring_shipping_package_key( $recurring_cart_key, 0 );

		return array_key_exists( $rekeyed_package_key, $packages );
	}



	/**
	 * Output the shipping methods available for recurring carts.
	 * COPIED AND ADAPTED FROM: wcs_cart_totals_shipping_html()
	 */
	public function output_cart_shipping_methods_available_for_recurring_carts() {
		$initial_packages        = WC()->shipping->get_packages();
		$show_package_details    = count( WC()->cart->recurring_carts ) > 1;
		$show_package_name       = true;
		$chosen_shipping_methods = WC()->session->get( 'chosen_shipping_methods', array() );
		// CHANGE: Initialize variables that were removed from the original function
		$package_details         = '';
		$shipping_selection_displayed = true;

		// Create new subscriptions for each subscription product in the cart (that is not a renewal)
		foreach ( WC()->cart->recurring_carts as $recurring_cart_key => $recurring_cart ) {
			// This ensures we get the correct package IDs (these are filtered by WC_Subscriptions_Cart).
			WC_Subscriptions_Cart::set_calculation_type( 'recurring_total' );
			WC_Subscriptions_Cart::set_recurring_cart_key( $recurring_cart_key );
			WC_Subscriptions_Cart::set_cached_recurring_cart( $recurring_cart );

			// Allow third parties to filter whether the recurring cart has a shipment.
			$cart_has_next_shipment = apply_filters( 'woocommerce_subscriptions_cart_has_next_shipment', 0 !== $recurring_cart->next_payment_date, $recurring_cart );

			// Create shipping packages for each subscription item
			if ( $cart_has_next_shipment && WC_Subscriptions_Cart::cart_contains_subscriptions_needing_shipping( $recurring_cart ) ) {
				// CHANGE: Initialize variables for package index
				$package_index_initial_shipment = 0;
				$package_index = 0;
				$recurring_shipping_packages = $recurring_cart->get_shipping_packages();

				foreach ( $recurring_shipping_packages as $recurring_cart_package_key => $recurring_cart_package ) {
					// Skip index 0 only when Subscriptions also returned the rekeyed package.
					if ( $this->is_duplicate_recurring_shipping_package( $recurring_shipping_packages, $recurring_cart_package_key, $recurring_cart_key ) ) { continue; }

					// CHANGE: Pass the recurring package key so rates are not cached/chosen under package index `0`
					$package = WC()->shipping->calculate_shipping_for_package( $recurring_cart_package, $recurring_cart_package_key );

					// Bail if the package could not be calculated. Empty rates still render the empty state.
					if ( ! is_array( $package ) ) { continue; }

					if ( ! isset( $package[ 'rates' ] ) || ! is_array( $package[ 'rates' ] ) ) {
						$package[ 'rates' ] = array();
					}

					// CHANGE: Use delivery-type filtered methods so chosen-method resolution matches what is displayed
					$available_methods = FluidCheckout_Steps::instance()->get_available_shipping_methods( $package[ 'rates' ], $package );

					// CHANGE: Always get chosen method for the first package as the initial shipment
					$chosen_initial_method = isset( $chosen_shipping_methods[ $package_index_initial_shipment ] ) ? $chosen_shipping_methods[ $package_index_initial_shipment ] : '';

					// CHANGE: Get the chosen shipping method for the recurring cart package from the extracted method
					$chosen_recurring_method = $this->get_chosen_shipping_method_for_package( $recurring_cart, $recurring_cart_package_key, $package, $available_methods );

					// CHANGE: Remove code related to shipping method selection
					// CHANGE: Remove special treatment for when only one shipping option is available
					// or when trying to force showing only shipping prices with the hook `wcs_cart_totals_shipping_html_price_only`
					// CHANGE: Remove code related to package details and product names

					// CHANGE: Always show the package name
					// translators: %d: package number.
					$package_name = apply_filters( 'woocommerce_shipping_package_name', sprintf( _n( 'Shipping', 'Shipping %d', ( $package_index + 1 ), 'woocommerce-subscriptions' ), ( $package_index + 1 ) ), $package_index, $package ); // phpcs:ignore WordPress.WP.I18n.MissingSingularPlaceholder,WordPress.WP.I18n.MismatchedPlaceholders

					wc_get_template(
						'cart/cart-recurring-shipping.php',
						array(
							'package'              => $package,
							'available_methods'    => $available_methods,
							'show_package_details' => $show_package_details,
							'package_details'      => $package_details,
							'package_name'         => $package_name,
							'index'                => $recurring_cart_package_key,
							'chosen_method'        => $chosen_recurring_method,
							'recurring_cart_key'   => $recurring_cart_key,
							'recurring_cart'       => $recurring_cart,
							// CHANGE: Add variable to check whether shipping has been calculated
							'has_calculated_shipping'    => WC()->customer->has_calculated_shipping(),
						),
						'',
						WC_Subscriptions_Core_Plugin::instance()->get_subscriptions_core_directory( 'templates/' )
					);
					$show_package_name = false;

					do_action( 'woocommerce_subscriptions_after_recurring_shipping_rates', $recurring_cart_package_key, $recurring_cart_package, $recurring_cart, $chosen_recurring_method, $shipping_selection_displayed );

					// CHANGE: Increase the value for the package index
					$package_index ++;
				}
			}

			WC_Subscriptions_Cart::set_calculation_type( 'none' );
			WC_Subscriptions_Cart::set_recurring_cart_key( 'none' );
		}
	}

	/**
	 * Gets the recurring totals shipping rows content.
	 * COPIED AND ADAPTED FROM: WCS_Template_Loader::get_recurring_cart_shipping()
	 */
	public function maybe_output_recurring_cart_shipping_options() {
		if ( WC()->cart->show_shipping() && WC_Subscriptions_Cart::cart_contains_subscriptions_needing_shipping() ) {
			// CHANGE: Use modified method to output the shipping options
			$this->output_cart_shipping_methods_available_for_recurring_carts();
		}
	}



	/**
	 * Maybe output the recurring shipping subtotals.
	 * 
	 * @param  array  $recurring_carts  The recurring carts.
	 */
	public function maybe_output_get_recurring_shipping_subtotals( $recurring_carts ) {
		// Bail if cart does not need shipping
		if ( ! WC()->cart->needs_shipping() ) { return; }

		// Bail if plugin class is not available
		if ( ! class_exists( 'WC_Subscriptions_Cart' ) ) { return; }

		// Bail if functions are not available
		if ( ! function_exists( 'wcs_apply_array_filter' ) || ! function_exists( 'wcs_cart_price_string' ) ) { return; }

		// Get recurring carts
		$recurring_carts = wcs_apply_array_filter( 'woocommerce_subscriptions_display_recurring_subtotals', $recurring_carts, 'next_payment_date' );

		// Calculate total shipping rows (packages) for correct rowspan
		$total_shipping_rows = 0;
		foreach ( $recurring_carts as $recurring_cart_key => $recurring_cart ) {
			WC_Subscriptions_Cart::set_calculation_type( 'recurring_total' );
			WC_Subscriptions_Cart::set_recurring_cart_key( $recurring_cart_key );
			WC_Subscriptions_Cart::set_cached_recurring_cart( $recurring_cart );

			// Count the rows this cart will actually render.
			if ( WC_Subscriptions_Cart::cart_contains_subscriptions_needing_shipping( $recurring_cart ) ) {
				$total_shipping_rows += $this->count_recurring_shipping_subtotal_rows( $recurring_cart, $recurring_cart_key );
			}
		}

		// Iterate recurring carts
		$display_heading = true;
		foreach ( $recurring_carts as $recurring_cart_key => $recurring_cart ) {
			// Ensure we get the correct package IDs (these are filtered by WC_Subscriptions_Cart).
			WC_Subscriptions_Cart::set_calculation_type( 'recurring_total' );
			WC_Subscriptions_Cart::set_recurring_cart_key( $recurring_cart_key );
			WC_Subscriptions_Cart::set_cached_recurring_cart( $recurring_cart );

			// Output shipping options for packages in the recurring cart
			$this->output_shipping_subtotal_html( $recurring_cart, $total_shipping_rows, $display_heading );
		}
	}

	/**
	 * Count recurring shipping subtotal rows using the same skips as the renderer.
	 *
	 * @param  WC_Cart  $recurring_cart      Recurring cart.
	 * @param  string   $recurring_cart_key  Recurring cart key.
	 */
	public function count_recurring_shipping_subtotal_rows( $recurring_cart, $recurring_cart_key ) {
		$recurring_shipping_packages = $recurring_cart->get_shipping_packages();
		if ( ! is_array( $recurring_shipping_packages ) ) { return 0; }

		$row_count = 0;
		foreach ( $recurring_shipping_packages as $package_key => $base_package ) {
			if ( $this->is_duplicate_recurring_shipping_package( $recurring_shipping_packages, $package_key, $recurring_cart_key ) ) { continue; }

			$package = WC()->shipping->calculate_shipping_for_package( $base_package, $package_key );
			if ( ! is_array( $package ) || empty( $package[ 'rates' ] ) || ! is_array( $package[ 'rates' ] ) ) { continue; }

			$row_count++;
		}

		return $row_count;
	}

	/**
	 * Output the shipping subtotal HTML for the given recurring cart.
	 * 
	 * @param  object  $recurring_cart       The recurring cart object.
	 * @param  int     $total_shipping_rows  Total number of shipping rows (for rowspan).
	 * @param  bool    $display_heading      Whether to display the table heading.
	 */
	public function output_shipping_subtotal_html( $recurring_cart, $total_shipping_rows, &$display_heading ) {
		$recurring_cart_key = isset( $recurring_cart->recurring_cart_key ) ? $recurring_cart->recurring_cart_key : '';

		// Iterate over each shipping package in the recurring cart
		$recurring_shipping_packages = $recurring_cart->get_shipping_packages();
		foreach ( $recurring_shipping_packages as $recurring_cart_package_key => $recurring_cart_package ) {
			// Skip index 0 only when Subscriptions also returned the rekeyed package.
			if ( $this->is_duplicate_recurring_shipping_package( $recurring_shipping_packages, $recurring_cart_package_key, $recurring_cart_key ) ) { continue; }

			// Get shipping package
			$package = WC()->shipping->calculate_shipping_for_package( $recurring_cart_package, $recurring_cart_package_key );

			// Continue if shipping package or rates are not available
			if ( ! $package || ! is_array( $package[ 'rates' ] ) || empty( $package[ 'rates' ] ) ) { continue; }

			// Get available shipping method rates
			$available_methods = FluidCheckout_Steps::instance()->get_available_shipping_methods( $package[ 'rates' ], $package );

			// Get the chosen shipping method for the recurring cart package
			$chosen_recurring_method = $this->get_chosen_shipping_method_for_package( $recurring_cart, $recurring_cart_package_key, $package, $available_methods );

			// Initialize variables
			$shipping_subtotal = _x( '--', 'No shipping method chosen label for the order summary', 'fluid-checkout' );

			// Maybe get the shipping costs
			if ( count( $available_methods ) > 0 && ! empty( $chosen_recurring_method ) && array_key_exists( $chosen_recurring_method, $available_methods ) ) {
				// Get shipping subtotals
				$shipping_subtotal = $recurring_cart->get_shipping_total();
				$shipping_tax = $recurring_cart->get_shipping_tax();

				// Maybe add shipping tax to the shipping subtotal
				if ( $recurring_cart->display_prices_including_tax() ) {
					$shipping_subtotal += $shipping_tax;
				}

				// Format a positive shipping subtotal, including the billing period
				if ( 0 < (float) $shipping_subtotal ) {
					$shipping_subtotal = wc_price( $shipping_subtotal );
					$shipping_subtotal = wcs_cart_price_string( $shipping_subtotal, $recurring_cart );
				}
				// Otherwise show the zero-cost setting, and keep "Free" without a billing period
				else {
					$shipping_subtotal = FluidCheckout_Steps::instance()->get_zero_cost_shipping_cost_html();

					// Maybe append the billing period for a formatted zero amount
					if ( 'free' !== FluidCheckout_Steps::instance()->get_shipping_methods_zero_cost_display_mode() ) {
						$shipping_subtotal = wcs_cart_price_string( $shipping_subtotal, $recurring_cart );
					}
				}
			}

			// Output the shipping subtotal row
			wc_get_template( 'checkout/recurring-shipping-subtotals.php', array(
				'display_heading'     => $display_heading,
				'total_shipping_rows' => $total_shipping_rows,
				'shipping_subtotal'   => $shipping_subtotal,
			) );

			// Reset the flag to prevent table heading from being displayed again
			$display_heading = false;
		}
	}

	/**
	 * Get the chosen shipping method for the given shipping package.
	 * 
	 * @param  object  $recurring_cart               The recurring cart object.
	 * @param  int     $recurring_cart_package_key   The recurring cart package key.
	 * @param  array   $package                      The shipping package.
	 * @param  array   $available_methods            All available shipping methods.
	 */
	public function get_chosen_shipping_method_for_package( $recurring_cart, $recurring_cart_package_key, $package, $available_methods ) {
		// Get shipping method info
		$chosen_shipping_methods = WC()->session->get( 'chosen_shipping_methods', array() );

		// Maybe set chosen shipping methods to an array
		if ( ! is_array( $chosen_shipping_methods ) ) {
			$chosen_shipping_methods = array();
		}

		// Maybe set available methods to an array
		if ( ! is_array( $available_methods ) ) {
			$available_methods = array();
		}

		// Maybe return the recurring package method already saved in the session, when it is still available
		if ( array_key_exists( $recurring_cart_package_key, $chosen_shipping_methods ) && ! empty( $chosen_shipping_methods[ $recurring_cart_package_key ] ) && array_key_exists( $chosen_shipping_methods[ $recurring_cart_package_key ], $available_methods ) ) {
			return $chosen_shipping_methods[ $recurring_cart_package_key ];
		}

		// Initialize variables for first-time selection only
		$should_update_session = false;
		$chosen_recurring_method = '';
		$package_index_initial_shipment = 0;
		$chosen_initial_method = isset( $chosen_shipping_methods[ $package_index_initial_shipment ] ) ? $chosen_shipping_methods[ $package_index_initial_shipment ] : '';

		// Maybe set the chosen method to the initial shipment method, when it is available for the recurring package
		if ( ! empty( $chosen_initial_method ) && array_key_exists( $chosen_initial_method, $available_methods ) ) {
			$chosen_recurring_method = $chosen_initial_method;
			$should_update_session = true;
		}
		// Otherwise, set to the first available method
		elseif ( ! empty( $available_methods ) ) {
			$first_method = reset( $available_methods );
			$chosen_recurring_method = $first_method ? $first_method->get_id() : '';
			$should_update_session = true;
		}

		// Maybe update the chosen methods session
		if ( $should_update_session && ! empty( $chosen_recurring_method ) ) {
			$chosen_shipping_methods[ $recurring_cart_package_key ] = $chosen_recurring_method;
			WC()->session->set( 'chosen_shipping_methods', $chosen_shipping_methods );

			// Calculate shipping costs
			$recurring_cart->calculate_shipping();
		}

		return $chosen_recurring_method;
	}



	/**
	 * Add the shipping methods substep review text lines.
	 * 
	 * @param  array  $review_text_lines  The list of lines to show in the substep review text.
	 */
	public function add_substep_text_lines_shipping_method( $review_text_lines = array() ) {
		// Bail if not an array
		if ( ! is_array( $review_text_lines ) ) { return $review_text_lines; }

		// Bail if plugin class is not available
		if ( ! class_exists( 'WC_Subscriptions_Cart' ) ) { return $review_text_lines; }

		// Bail if function is not available
		if ( ! function_exists( 'wcs_cart_price_string' ) ) { return $review_text_lines; }

		// Bail if cart does not need shipping
		if ( ! WC()->cart->needs_shipping() ) { return $review_text_lines; }

		// Iterate recurring carts
		foreach ( WC()->cart->recurring_carts as $recurring_cart_key => $recurring_cart ) {
			// Ensure we get the correct package IDs (these are filtered by WC_Subscriptions_Cart).
			WC_Subscriptions_Cart::set_calculation_type( 'recurring_total' );
			WC_Subscriptions_Cart::set_recurring_cart_key( $recurring_cart_key );
			WC_Subscriptions_Cart::set_cached_recurring_cart( $recurring_cart );

			// Get text lines for all shipping packages
			$package_review_text_lines = $this->get_packages_review_text_lines( $recurring_cart );

			// Add package review text lines
			$review_text_lines = array_merge( $review_text_lines, $package_review_text_lines );
		}

		return $review_text_lines;
	}

	/**
	 * Get the packages review text lines for the given recurring cart.
	 * 
	 * @param  object  $recurring_cart  The recurring cart object.
	 */
	public function get_packages_review_text_lines( $recurring_cart ) {
		// Initialize variables
		$package_review_text_lines = array();

		// Determine allowed kses attributes and tags
		$allowed_kses_attributes = array( 'span' => array( 'class' => true ), 'bdi' => array(), 'strong' => array(), 'br' => array() );

		// Iterate over each shipping package in the recurring cart
		$recurring_cart_key = isset( $recurring_cart->recurring_cart_key ) ? $recurring_cart->recurring_cart_key : '';
		$recurring_shipping_packages = $recurring_cart->get_shipping_packages();
		foreach ( $recurring_shipping_packages as $recurring_cart_package_key => $recurring_cart_package ) {
			// Skip index 0 only when Subscriptions also returned the rekeyed package.
			if ( $this->is_duplicate_recurring_shipping_package( $recurring_shipping_packages, $recurring_cart_package_key, $recurring_cart_key ) ) { continue; }

			// Get the shipping package
			$package = WC()->shipping->calculate_shipping_for_package( $recurring_cart_package, $recurring_cart_package_key );

			// Continue if shipping package or rates are not available
			if ( ! is_array( $package ) || empty( $package[ 'rates' ] ) ) { continue; }

			// Get available shipping method rates
			$available_methods = FluidCheckout_Steps::instance()->get_available_shipping_methods( $package[ 'rates' ], $package );

			// Get the chosen shipping method for the recurring cart package
			$chosen_recurring_method = $this->get_chosen_shipping_method_for_package( $recurring_cart, $recurring_cart_package_key, $package, $available_methods );

			// Get label for the chosen shipping method
			$method = $available_methods && array_key_exists( $chosen_recurring_method, $available_methods ) ? $available_methods[ $chosen_recurring_method ] : null;
			$chosen_method_label = $method ? FluidCheckout_Steps::instance()->get_substep_shipping_method_label( $method ) : __( 'Not selected yet.', 'fluid-checkout' );
			/**
			 * Filters the label for the shipping method substep text chosen method.
			 *
			 * @since 3.0.2
			 *
			 * @param string           $chosen_method_label Chosen method label.
			 * @param WC_Shipping_Rate $method              Method.
			 */
			$chosen_method_label = apply_filters( 'fc_shipping_method_substep_text_chosen_method_label', $chosen_method_label, $method );

			$has_multiple_packages = $this->get_all_packages_count() > 1;
			// Handle package name
			if ( $has_multiple_packages ) {
				$package_name = $this->get_shipping_package_name( $package, $recurring_cart );
				$package_name = '<strong>' . $package_name . '</strong>';
				$package_review_text_lines[] = wp_kses( $package_name, $allowed_kses_attributes );
			}

			// Add chosen shipping method line
			$package_review_text_lines[] = wp_kses( $chosen_method_label, $allowed_kses_attributes );

			// Handle package destination
			if ( $has_multiple_packages && FluidCheckout_Steps::instance()->is_shipping_package_contents_destination_text_lines_enabled() ) {
				// Get package destination
				$destination = array_key_exists( 'destination', $package ) && ! empty( $package[ 'destination' ] ) ? $package[ 'destination' ] : array();
				/**
				 * Filters the shipping method substep text package destination data.
				 *
				 * @since 3.0.3
				 *
				 * @param mixed            $destination                Destination.
				 * @param mixed            $recurring_cart_package_key Recurring cart package key.
				 * @param array            $package                    Shipping package data.
				 * @param mixed            $chosen_recurring_method    Chosen recurring method.
				 * @param WC_Shipping_Rate $method                     Method.
				 */
				$destination = apply_filters( 'fc_shipping_method_substep_text_package_destination_data', $destination, $recurring_cart_package_key, $package, $chosen_recurring_method, $method );

				// Get formatted destination text
				$destination_text = WC()->countries->get_formatted_address( $destination, ', ' );
				/**
				 * Filters the shipping method substep text package destination text.
				 *
				 * @since 3.0.3
				 *
				 * @param string           $destination_text           Destination text.
				 * @param mixed            $recurring_cart_package_key Recurring cart package key.
				 * @param array            $package                    Shipping package data.
				 * @param mixed            $chosen_recurring_method    Chosen recurring method.
				 * @param WC_Shipping_Rate $method                     Method.
				 */
				$destination_text = apply_filters( 'fc_shipping_method_substep_text_package_destination_text', $destination_text, $recurring_cart_package_key, $package, $chosen_recurring_method, $method );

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
			 * @param string           $package_review_text_lines  Package review text lines.
			 * @param mixed            $recurring_cart_package_key Recurring cart package key.
			 * @param array            $package                    Shipping package data.
			 * @param mixed            $chosen_recurring_method    Chosen recurring method.
			 * @param WC_Shipping_Rate $method                     Method.
			 */
			$package_review_text_lines = apply_filters( 'fc_shipping_method_substep_text_package_review_text_lines_before_contents', $package_review_text_lines, $recurring_cart_package_key, $package, $chosen_recurring_method, $method );
	
			// Handle package contents
			if ( $has_multiple_packages && FluidCheckout_Steps::instance()->is_shipping_package_contents_substep_text_lines_enabled() ) {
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
			 * @param string           $package_review_text_lines  Package review text lines.
			 * @param mixed            $recurring_cart_package_key Recurring cart package key.
			 * @param array            $package                    Shipping package data.
			 * @param mixed            $chosen_recurring_method    Chosen recurring method.
			 * @param WC_Shipping_Rate $method                     Method.
			 */
			$package_review_text_lines = apply_filters( 'fc_shipping_method_substep_text_package_review_text_lines', $package_review_text_lines, $recurring_cart_package_key, $package, $chosen_recurring_method, $method );
		}

		return $package_review_text_lines;
	}

}

FluidCheckout_WooCommerceSubscriptions::instance();
