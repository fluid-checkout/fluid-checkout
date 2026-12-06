<?php
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Unit test: zero-cost shipping display modes.
 */
class FluidCheckout_Zero_Cost_Shipping_Display_Test extends TestCase {
	use TransactionalTestClassTrait;

	/**
	 * Display mode forced for the current test.
	 *
	 * @var string
	 */
	private $display_mode = 'hidden';

	/**
	 * Force a display mode after Lite's effective-values filter.
	 */
	public function setUpInstance() {
		$this->display_mode = 'hidden';
		add_filter( 'fc_settings_effective_values', array( $this, 'filter_effective_values' ), 100 );
	}

	/**
	 * Remove the test display-mode filter.
	 */
	public function tearDownInstance() {
		remove_filter( 'fc_settings_effective_values', array( $this, 'filter_effective_values' ), 100 );
	}

	/**
	 * Overlay the display mode on the effective settings values.
	 *
	 * @param  array  $values  Effective settings values.
	 */
	public function filter_effective_values( $values ) {
		$values = is_array( $values ) ? $values : array();
		$values[ 'fc_shipping_methods_zero_cost_display' ] = $this->display_mode;

		return $values;
	}

	/**
	 * Build a zero-cost shipping rate.
	 *
	 * @return WC_Shipping_Rate
	 */
	private function get_zero_cost_rate() {
		return new WC_Shipping_Rate( 'local_pickup:1', 'Local pickup', 0, array(), 'local_pickup' );
	}

	/**
	 * Run a callback while WooCommerce is building an order email.
	 *
	 * @param  WC_Order   $order     Order object.
	 * @param  callable   $callback  Callback to run inside the email action.
	 */
	private function during_order_email( $order, $callback ) {
		$result = null;

		$listener = function() use ( $callback, &$result ) {
			$result = call_user_func( $callback );
		};

		add_action( 'woocommerce_email_order_details', $listener, 10 );
		ob_start();
		do_action( 'woocommerce_email_order_details', $order, false, false, null );
		ob_end_clean();
		remove_action( 'woocommerce_email_order_details', $listener, 10 );

		return $result;
	}

	/**
	 * Order totals rows with a WooCommerce shipping value.
	 *
	 * @return array
	 */
	private function get_order_total_rows() {
		return array(
			'cart_subtotal' => array(
				'label' => 'Subtotal:',
				'value' => '10.00',
			),
			'shipping'      => array(
				'label' => 'Shipping:',
				'value' => 'via Free shipping',
			),
			'order_total'   => array(
				'label' => 'Total:',
				'value' => '10.00',
			),
		);
	}

	/**
	 * Test: Lite's default display mode is hidden.
	 */
	public function test_default_display_mode_is_hidden() {
		$settings = FluidCheckout_Settings::instance();

		$this->assertSame( 'hidden', $settings->get_option_default( 'fc_shipping_methods_zero_cost_display' ) );
		$this->assertSame( 'hidden', FluidCheckout_Steps::instance()->get_shipping_methods_zero_cost_display_mode() );

		$forced = $settings->force_lite_option_values( array(
			'fc_shipping_methods_zero_cost_display' => 'free',
		) );
		$this->assertSame( 'hidden', $forced[ 'fc_shipping_methods_zero_cost_display' ] );
	}

	/**
	 * Test: an unknown saved value falls back to the default mode.
	 */
	public function test_unknown_display_mode_falls_back_to_default() {
		$this->display_mode = 'nope';

		$this->assertSame( 'hidden', FluidCheckout_Steps::instance()->get_shipping_methods_zero_cost_display_mode() );
	}

	/**
	 * Test: hidden, amount, and free modes return the expected zero-cost HTML.
	 */
	public function test_zero_cost_html_for_hidden_amount_and_free_modes() {
		$steps = FluidCheckout_Steps::instance();

		$this->display_mode = 'hidden';
		$this->assertSame( wc_price( 0 ), $steps->get_zero_cost_shipping_cost_html() );

		$this->display_mode = 'amount';
		$this->assertSame( wc_price( 0 ), $steps->get_zero_cost_shipping_cost_html() );

		$this->display_mode = 'free';
		$this->assertSame( 'Free', $steps->get_zero_cost_shipping_cost_html() );
	}

	/**
	 * Test: the shipping methods list hides a zero cost only in hidden mode.
	 */
	public function test_shipping_methods_list_hides_zero_cost_only_when_hidden() {
		$steps = FluidCheckout_Steps::instance();
		$rate  = $this->get_zero_cost_rate();
		$price = wc_price( 0 );

		$this->display_mode = 'hidden';
		$hidden_label = $steps->get_cart_shipping_methods_label( $rate );
		$this->assertStringNotContainsString( $price, $hidden_label );
		$this->assertStringNotContainsString( 'Free', $hidden_label );

		$this->display_mode = 'amount';
		$amount_label = $steps->get_cart_shipping_methods_label( $rate );
		$this->assertStringContainsString( $price, $amount_label );

		$this->display_mode = 'free';
		$free_label = $steps->get_cart_shipping_methods_label( $rate );
		$this->assertStringContainsString( 'Free', $free_label );
	}

	/**
	 * Test: the order summary shows 0.00 for hidden and amount, and Free for the label mode.
	 */
	public function test_order_summary_zero_cost_for_hidden_amount_and_free_modes() {
		$steps = FluidCheckout_Steps::instance();
		$rate  = $this->get_zero_cost_rate();

		$this->display_mode = 'hidden';
		$this->assertSame( wc_price( 0 ), $steps->get_cart_totals_shipping_method_label( $rate ) );

		$this->display_mode = 'amount';
		$this->assertSame( wc_price( 0 ), $steps->get_cart_totals_shipping_method_label( $rate ) );

		$this->display_mode = 'free';
		$this->assertSame( 'Free', $steps->get_cart_totals_shipping_method_label( $rate ) );
	}

	/**
	 * Test: order totals keep WooCommerce's shipping row on the Lite default, and replace it for amount and free.
	 */
	public function test_order_totals_shipping_row_for_hidden_amount_and_free_modes() {
		$steps = FluidCheckout_Steps::instance();
		$order = wc_create_order();
		$rows  = $this->get_order_total_rows();

		$this->display_mode = 'hidden';
		$hidden_rows = $this->during_order_email( $order, function() use ( $steps, $rows, $order ) {
			return $steps->maybe_change_order_item_totals_shipping_row( $rows, $order, 'excl' );
		} );
		$this->assertSame( 'via Free shipping', $hidden_rows[ 'shipping' ][ 'value' ] );

		$this->display_mode = 'amount';
		$amount_rows = $this->during_order_email( $order, function() use ( $steps, $rows, $order ) {
			return $steps->maybe_change_order_item_totals_shipping_row( $rows, $order, 'excl' );
		} );
		$this->assertSame( wc_price( 0, array( 'currency' => $order->get_currency() ) ), $amount_rows[ 'shipping' ][ 'value' ] );

		$this->display_mode = 'free';
		$free_rows = $this->during_order_email( $order, function() use ( $steps, $rows, $order ) {
			return $steps->maybe_change_order_item_totals_shipping_row( $rows, $order, 'excl' );
		} );
		$this->assertSame( 'Free', $free_rows[ 'shipping' ][ 'value' ] );
	}

	/**
	 * Test: subscription shipping method totals follow hidden, amount, and free modes.
	 */
	public function test_subscription_shipping_method_cost_for_hidden_amount_and_free_modes() {
		if ( ! class_exists( 'FluidCheckout_WooCommerceSubscriptions' ) ) {
			require_once dirname( dirname( __DIR__ ) ) . '/inc/compat/plugins/compat-plugin-woocommerce-subscriptions.php';
		}

		$subscriptions = FluidCheckout_WooCommerceSubscriptions::instance();
		$rate          = $this->get_zero_cost_rate();
		$cart          = new stdClass();

		$this->display_mode = 'hidden';
		$this->assertSame( wc_price( 0 ), $subscriptions->get_recurring_shipping_method_cost_html( $cart, $rate ) );

		$this->display_mode = 'amount';
		$this->assertSame( wc_price( 0 ), $subscriptions->get_recurring_shipping_method_cost_html( $cart, $rate ) );

		$this->display_mode = 'free';
		$this->assertSame( 'Free', $subscriptions->get_recurring_shipping_method_cost_html( $cart, $rate ) );
	}
}
