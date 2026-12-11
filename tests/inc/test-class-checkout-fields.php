<?php
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Unit test: checkout field args filters.
 */
class FluidCheckout_CheckoutFields_Test extends TestCase {
	use TransactionalTestClassTrait;

	/**
	 * Filter callback that simulates a plugin removing the order field group.
	 *
	 * @param   array  $fields  Checkout field groups.
	 *
	 * @return  array
	 */
	public function filter_remove_order_checkout_field_group( $fields ) {
		unset( $fields['order'] );

		return $fields;
	}

	/**
	 * Get the checkout fields feature instance.
	 *
	 * @return  FluidCheckout_CheckoutFields
	 */
	private function get_sut() {
		return FluidCheckout_CheckoutFields::instance();
	}

	/**
	 * Clear the cached checkout fields so WooCommerce rebuilds them.
	 */
	private function reset_wc_checkout_fields_cache() {
		if ( ! function_exists( 'WC' ) || ! WC()->checkout() ) {
			return;
		}

		$checkout   = WC()->checkout();
		$reflection = new ReflectionClass( $checkout );
		$property   = $reflection->getProperty( 'fields' );
		$property->setAccessible( true );
		$property->setValue( $checkout, null );
	}

	/**
	 * Remove filters registered during tests.
	 */
	public function tearDownInstance() {
		remove_filter( 'woocommerce_checkout_fields', array( $this, 'filter_remove_order_checkout_field_group' ), 50 );

		$this->reset_wc_checkout_fields_cache();
	}

	/**
	 * Test: change_order_field_args leaves field groups unchanged when order is missing.
	 */
	public function test_change_order_field_args_skips_when_order_group_missing() {
		$sut    = $this->get_sut();
		$fields = array(
			'billing'  => array(
				'billing_email' => array(
					'type' => 'email',
				),
			),
			'shipping' => array(),
		);

		$result = $sut->change_order_field_args( $fields );

		$this->assertArrayNotHasKey( 'order', $result );
		$this->assertSame( $fields, $result );
	}

	/**
	 * Test: change_order_field_args does not set the order group to null.
	 */
	public function test_change_order_field_args_does_not_set_order_group_to_null() {
		$sut    = $this->get_sut();
		$fields = array(
			'billing'  => array(),
			'shipping' => array(),
		);

		$result = $sut->change_order_field_args( $fields );

		$this->assertFalse( array_key_exists( 'order', $result ) && null === $result['order'] );
	}

	/**
	 * Test: change_account_field_args leaves field groups unchanged when account is missing.
	 */
	public function test_change_account_field_args_skips_when_account_group_missing() {
		$sut    = $this->get_sut();
		$fields = array(
			'billing'  => array(
				'billing_email' => array(
					'type' => 'email',
				),
			),
			'shipping' => array(),
		);

		$result = $sut->change_account_field_args( $fields );

		$this->assertArrayNotHasKey( 'account', $result );
		$this->assertSame( $fields, $result );
	}

	/**
	 * Test: WooCommerce checkout fields initialize when the order group was removed before field args filters.
	 */
	public function test_get_checkout_fields_initializes_when_order_group_removed_by_earlier_filter() {
		if ( ! function_exists( 'WC' ) || ! WC()->checkout() ) {
			$this->markTestSkipped( 'WooCommerce checkout is not available.' );
		}

		add_filter( 'woocommerce_checkout_fields', array( $this, 'filter_remove_order_checkout_field_group' ), 50 );

		$this->reset_wc_checkout_fields_cache();

		$checkout_fields = WC()->checkout()->get_checkout_fields();

		foreach ( $checkout_fields as $field_group => $group_fields ) {
			$this->assertIsArray( $group_fields, "Checkout field group `{$field_group}` must be an array." );
		}

		$this->assertArrayHasKey( 'billing', $checkout_fields );
		$this->assertArrayHasKey( 'shipping', $checkout_fields );
	}

	/**
	 * Boot the WooCommerce session, customer, and cart when totals tests need them.
	 */
	private function boot_wc_cart_if_needed() {
		if ( ! function_exists( 'WC' ) || ! WC() ) {
			return;
		}

		if ( ! WC()->session ) {
			WC()->session = new WC_Session_Handler();
			WC()->session->init();
		}

		if ( ! WC()->customer ) {
			WC()->customer = new WC_Customer( 0, true );
		}

		if ( ! WC()->cart && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
	}

	/**
	 * Test: Cart shipping totals do not fatal when the order group was removed before field args filters.
	 */
	public function test_cart_calculate_totals_when_order_group_removed_by_earlier_filter() {
		if ( ! function_exists( 'WC' ) || ! function_exists( 'wc_load_cart' ) ) {
			$this->markTestSkipped( 'WooCommerce cart is not available.' );
		}

		$this->boot_wc_cart_if_needed();

		$product_id = $this->get_simple_shippable_product_id();
		$this->assertNotSame( 0, $product_id );

		add_filter( 'woocommerce_checkout_fields', array( $this, 'filter_remove_order_checkout_field_group' ), 50 );

		wc_load_cart();
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product_id, 1 );
		$this->reset_wc_checkout_fields_cache();

		WC()->cart->calculate_totals();

		$this->assertGreaterThan( 0, WC()->cart->get_cart_contents_count() );
	}

	/**
	 * Hidden state input: the label must not use `for` on a non-labelable control.
	 */
	public function test_hidden_state_field_label_is_not_associated_with_hidden_input() {
		$sut  = $this->get_sut();
		$html = '<p class="form-row" id="billing_state_field" data-priority="80"><label for="billing_state" class="">State / County&nbsp;<span class="optional">(optional)</span></label><span class="woocommerce-input-wrapper"><input type="hidden" class="hidden" name="billing_state" id="billing_state" value="" /></span></p>';

		$result = $sut->fix_hidden_field_label_association(
			$html,
			'billing_state',
			array(
				'id'    => 'billing_state',
				'label' => 'State / County',
				'type'  => 'state',
			),
			''
		);

		$this->assertStringNotContainsString( '<label', $result );
		$this->assertDoesNotMatchRegularExpression( '/\sfor="billing_state"/', $result );
		$this->assertStringContainsString( 'class="fc-form-field-label"', $result );
		$this->assertStringContainsString( 'data-fc-label-for="billing_state"', $result );
		$this->assertStringContainsString( 'State / County', $result );
		$this->assertStringContainsString( 'data-fc-field-label="State / County"', $result );
		$this->assertStringContainsString( 'type="hidden"', $result );
		$this->assertStringContainsString( 'id="billing_state"', $result );
	}

	/**
	 * Visible state dropdown: leave the label association alone.
	 */
	public function test_visible_state_select_label_is_unchanged() {
		$sut  = $this->get_sut();
		$html = '<p class="form-row" id="billing_state_field"><label for="billing_state" class="">State / County</label><span class="woocommerce-input-wrapper"><select name="billing_state" id="billing_state" class="state_select"><option value="">Select</option></select></span></p>';

		$result = $sut->fix_hidden_field_label_association(
			$html,
			'billing_state',
			array(
				'id'    => 'billing_state',
				'label' => 'State / County',
				'type'  => 'state',
			),
			''
		);

		$this->assertSame( $html, $result );
	}

	/**
	 * Visible state text input: countries without a state list still need the label.
	 */
	public function test_visible_state_text_label_is_unchanged() {
		$sut  = $this->get_sut();
		$html = '<p class="form-row" id="shipping_state_field"><label for="shipping_state" class="">Province</label><span class="woocommerce-input-wrapper"><input type="text" name="shipping_state" id="shipping_state" value="" /></span></p>';

		$result = $sut->fix_hidden_field_label_association(
			$html,
			'shipping_state',
			array(
				'id'    => 'shipping_state',
				'label' => 'Province',
				'type'  => 'state',
			),
			''
		);

		$this->assertSame( $html, $result );
	}

	/**
	 * Single-country checkout renders the country control as a hidden input.
	 */
	public function test_hidden_country_field_label_is_not_associated_with_hidden_input() {
		$sut  = $this->get_sut();
		$html = '<p class="form-row" id="billing_country_field"><label for="billing_country" class="">Country / Region&nbsp;<abbr class="required" title="required">*</abbr></label><span class="woocommerce-input-wrapper"><strong>Germany</strong><input type="hidden" name="billing_country" id="billing_country" value="DE" /></span></p>';

		$result = $sut->fix_hidden_field_label_association(
			$html,
			'billing_country',
			array(
				'id'    => 'billing_country',
				'label' => 'Country / Region',
				'type'  => 'country',
			),
			'DE'
		);

		$this->assertStringNotContainsString( '<label', $result );
		$this->assertDoesNotMatchRegularExpression( '/\sfor="billing_country"/', $result );
		$this->assertStringContainsString( 'Country / Region', $result );
		$this->assertStringContainsString( 'Germany', $result );
		$this->assertStringContainsString( 'data-fc-field-label="Country / Region"', $result );
	}

	/**
	 * An empty label still must not point at the hidden input.
	 */
	public function test_empty_hidden_state_label_drops_for_attribute() {
		$sut  = $this->get_sut();
		$html = '<p class="form-row" id="billing_state_field"><label for="billing_state" class=""></label><span class="woocommerce-input-wrapper"><input type="hidden" name="billing_state" id="billing_state" value="" /></span></p>';

		$result = $sut->fix_hidden_field_label_association(
			$html,
			'billing_state',
			array(
				'id'    => 'billing_state',
				'label' => '',
				'type'  => 'state',
			),
			''
		);

		$this->assertStringNotContainsString( '<label', $result );
		$this->assertStringNotContainsString( 'fc-form-field-label', $result );
		$this->assertStringNotContainsString( 'data-fc-field-label=', $result );
		$this->assertStringContainsString( 'id="billing_state"', $result );
	}

	/**
	 * Test: contact fields use autocomplete tokens assistive tech and axe accept.
	 */
	public function test_contact_autocomplete_tokens_are_valid() {
		$args = $this->get_sut()->get_checkout_field_args();

		$this->assertSame( 'email', $args['billing_email']['custom_attributes']['data-autocomplete'] );
		$this->assertSame( 'given-name', $args['billing_first_name']['custom_attributes']['data-autocomplete'] );
		$this->assertSame( 'family-name', $args['billing_last_name']['custom_attributes']['data-autocomplete'] );
		$this->assertSame( 'tel', $args['billing_phone']['custom_attributes']['data-autocomplete'] );

		foreach ( $args as $field_key => $field_args ) {
			if ( empty( $field_args['custom_attributes']['data-autocomplete'] ) ) {
				continue;
			}

			$this->assertStringNotContainsString( 'contact ', $field_args['custom_attributes']['data-autocomplete'], $field_key );
		}
	}

	/**
	 * Coupon code field is Fluid Checkout markup and needs a non-empty autocomplete value.
	 */
	public function test_coupon_code_field_has_autocomplete_off() {
		if ( ! function_exists( 'woocommerce_form_field' ) ) {
			$this->markTestSkipped( 'WooCommerce form field helper is not available.' );
		}

		ob_start();
		FluidCheckout_CouponCodes::instance()->output_section_coupon_codes_fields();
		$html = ob_get_clean();

		$this->assertMatchesRegularExpression( '/<input\b(?=[^>]*\bid="coupon_code")(?=[^>]*\bautocomplete="off")[^>]*>/', $html );
		$this->assertStringContainsString( 'aria-label=', $html );
		$this->assertStringNotContainsString( 'autocomplete=""', $html );
	}

	/**
	 * Get a simple product id suitable for shipping calculation tests.
	 *
	 * @return  int  Product id or 0 when none could be created.
	 */
	private function get_simple_shippable_product_id() {
		$products = wc_get_products(
			array(
				'limit'   => 1,
				'status'  => 'publish',
				'type'    => 'simple',
				'return'  => 'ids',
				'orderby' => 'ID',
				'order'   => 'ASC',
			)
		);

		if ( ! empty( $products ) ) {
			$product_id = (int) $products[0];
			$product    = wc_get_product( $product_id );

			if ( $product && $product->needs_shipping() ) {
				return $product_id;
			}
		}

		$product = new WC_Product_Simple();
		$product->set_name( 'FC Checkout Fields Test Product' );
		$product->set_status( 'publish' );
		$product->set_regular_price( '10' );
		$product->set_virtual( 'no' );
		$product_id = $product->save();

		return $product_id ? (int) $product_id : 0;
	}
}