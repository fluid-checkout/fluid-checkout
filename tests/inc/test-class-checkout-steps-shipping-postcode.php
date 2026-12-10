<?php
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Unit test: keep shipping/billing postcode across empty checkout update races.
 */
class FluidCheckout_Checkout_Steps_Shipping_Postcode_Test extends TestCase {
	use TransactionalTestClassTrait;

	/**
	 * Get the checkout steps feature instance.
	 *
	 * @return  FluidCheckout_Steps
	 */
	private function get_sut() {
		return FluidCheckout_Steps::instance();
	}

	/**
	 * Boot the WooCommerce session when unit tests have not started one yet.
	 */
	private function boot_wc_session_if_needed() {
		if ( ! function_exists( 'WC' ) || ! WC() ) { return; }

		if ( ! WC()->session ) {
			WC()->session = new WC_Session_Handler();
			WC()->session->init();
		}
	}

	/**
	 * Boot the WooCommerce cart and customer when persisted-data helpers need them.
	 */
	private function boot_wc_cart_and_customer_if_needed() {
		if ( ! function_exists( 'WC' ) || ! WC() ) { return; }

		$this->boot_wc_session_if_needed();

		if ( ! WC()->customer ) {
			WC()->customer = new WC_Customer( 0, true );
		}

		if ( ! WC()->cart && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
	}

	/**
	 * Clear the checkout session key for a field.
	 *
	 * @param   string  $field_key  Checkout field key.
	 */
	private function clear_session_field( $field_key ) {
		$this->boot_wc_session_if_needed();
		WC()->session->__unset( FluidCheckout_Steps::SESSION_PREFIX . $field_key );
	}

	/**
	 * Set the parsed posted data cache used by persisted-data helpers.
	 *
	 * @param   array  $posted_data  Parsed posted data.
	 */
	private function set_parsed_posted_data_cache( $posted_data ) {
		$sut = $this->get_sut();
		$reflection = new ReflectionClass( $sut );
		$property = $reflection->getProperty( 'posted_data' );
		$property->setAccessible( true );
		$property->setValue( $sut, $posted_data );
	}

	/**
	 * Reset session and customer state after each test.
	 */
	public function tearDownInstance() {
		$this->clear_session_field( 'shipping_postcode' );
		$this->clear_session_field( 'billing_postcode' );
		$this->clear_session_field( 'shipping_country' );
		$this->clear_session_field( 'billing_country' );
		$this->set_parsed_posted_data_cache( array() );

		if ( function_exists( 'WC' ) && WC() && WC()->customer ) {
			WC()->customer->set_shipping_postcode( '' );
			WC()->customer->set_billing_postcode( '' );
			WC()->customer->set_shipping_country( '' );
			WC()->customer->set_billing_country( '' );
			WC()->customer->save();
		}

		unset( $_POST[ 's_postcode' ], $_POST[ 'postcode' ], $_POST[ 's_country' ], $_POST[ 'country' ] );
	}

	/**
	 * Test: Empty session shipping_postcode does not hide the customer value.
	 */
	public function test_empty_session_shipping_postcode_returns_null() {
		$sut = $this->get_sut();
		$this->boot_wc_session_if_needed();

		$sut->set_checkout_field_value_to_session( 'shipping_postcode', '' );
		$this->set_parsed_posted_data_cache( array() );

		$this->assertNull( $sut->get_checkout_field_value_from_session_or_posted_data( 'shipping_postcode' ) );
	}

	/**
	 * Test: Empty posted shipping_postcode during AJAX keeps the stored session ZIP.
	 */
	public function test_empty_posted_shipping_postcode_during_ajax_keeps_session_postcode() {
		$sut = $this->get_sut();
		$this->boot_wc_session_if_needed();

		if ( ! defined( 'DOING_AJAX' ) ) {
			define( 'DOING_AJAX', true );
		}

		$sut->set_checkout_field_value_to_session( 'shipping_postcode', '28214' );
		$this->set_parsed_posted_data_cache( array( 'shipping_postcode' => '' ) );

		$this->assertSame( '28214', $sut->get_checkout_field_value_from_session_or_posted_data( 'shipping_postcode' ) );
	}

	/**
	 * Test: Empty same-country shipping postcode is restored from the customer.
	 */
	public function test_maybe_restore_empty_shipping_postcode_same_country() {
		$sut = $this->get_sut();
		$this->boot_wc_cart_and_customer_if_needed();

		WC()->customer->set_shipping_country( 'US' );
		WC()->customer->set_shipping_postcode( '52310' );
		WC()->customer->save();

		$_POST[ 's_country' ] = 'US';
		$_POST[ 's_postcode' ] = '';

		$posted_data = $sut->maybe_restore_empty_address_fields( array(
			'shipping_country'  => 'US',
			'shipping_postcode' => '',
		) );

		$this->assertSame( '52310', $posted_data[ 'shipping_postcode' ] );
		$this->assertSame( '52310', $_POST[ 's_postcode' ] );
	}

	/**
	 * Test: Empty shipping postcode after a country change is not restored from the previous country.
	 */
	public function test_maybe_restore_empty_shipping_postcode_skips_on_country_change() {
		$sut = $this->get_sut();
		$this->boot_wc_cart_and_customer_if_needed();

		WC()->customer->set_shipping_country( 'US' );
		WC()->customer->set_shipping_postcode( '52310' );
		WC()->customer->save();

		$_POST[ 's_country' ] = 'CA';
		$_POST[ 's_postcode' ] = '';

		$posted_data = $sut->maybe_restore_empty_address_fields( array(
			'shipping_country'  => 'CA',
			'shipping_postcode' => '',
		) );

		$this->assertSame( '', $posted_data[ 'shipping_postcode' ] );
		$this->assertSame( '', $_POST[ 's_postcode' ] );
	}

	/**
	 * Test: Empty posted shipping_postcode is not written over a stored customer ZIP.
	 */
	public function test_update_customer_persisted_data_skips_empty_shipping_postcode() {
		$sut = $this->get_sut();
		$this->boot_wc_cart_and_customer_if_needed();

		if ( ! defined( 'DOING_AJAX' ) ) {
			define( 'DOING_AJAX', true );
		}

		WC()->customer->set_shipping_country( 'US' );
		WC()->customer->set_shipping_postcode( '28214' );
		WC()->customer->save();
		$sut->set_checkout_field_value_to_session( 'shipping_postcode', '28214' );
		$sut->set_checkout_field_value_to_session( 'shipping_country', 'US' );

		$_POST[ 's_country' ] = 'US';
		$_POST[ 's_postcode' ] = '';

		$sut->update_customer_persisted_data( array(
			'shipping_country'  => 'US',
			'shipping_postcode' => '',
		) );

		$this->assertSame( '28214', WC()->customer->get_shipping_postcode( 'edit' ) );
		$this->assertSame( '28214', $sut->get_checkout_field_value_from_session( 'shipping_postcode' ) );
	}

	/**
	 * Test: Missing shipping address keys are not added when the payload omits them.
	 */
	public function test_maybe_restore_skips_fields_missing_from_payload() {
		$sut = $this->get_sut();
		$this->boot_wc_cart_and_customer_if_needed();

		WC()->customer->set_shipping_country( 'US' );
		WC()->customer->set_shipping_state( 'IA' );
		WC()->customer->set_shipping_postcode( '52310' );
		WC()->customer->save();

		$posted_data = $sut->maybe_restore_empty_address_fields( array(
			'billing_first_name' => 'John',
		) );

		$this->assertSame( array( 'billing_first_name' => 'John' ), $posted_data );
	}

	/**
	 * Test: Empty shipping postcode after a country change clears state and ZIP on the customer.
	 */
	public function test_update_customer_persisted_data_clears_state_and_postcode_on_country_change() {
		$sut = $this->get_sut();
		$this->boot_wc_cart_and_customer_if_needed();

		if ( ! defined( 'DOING_AJAX' ) ) {
			define( 'DOING_AJAX', true );
		}

		WC()->customer->set_shipping_country( 'US' );
		WC()->customer->set_shipping_state( 'IA' );
		WC()->customer->set_shipping_postcode( '52310' );
		WC()->customer->save();

		$_POST[ 's_country' ] = 'CA';
		$_POST[ 's_state' ] = '';
		$_POST[ 's_postcode' ] = '';

		$sut->update_customer_persisted_data( array(
			'shipping_country'  => 'CA',
			'shipping_state'    => '',
			'shipping_postcode' => '',
		) );

		$this->assertSame( 'CA', WC()->customer->get_shipping_country( 'edit' ) );
		$this->assertSame( '', WC()->customer->get_shipping_state( 'edit' ) );
		$this->assertSame( '', WC()->customer->get_shipping_postcode( 'edit' ) );
	}

	/**
	 * Test: Optional same-country shipping postcode can be cleared without restoring the stored value.
	 */
	public function test_maybe_restore_skips_optional_shipping_postcode_clear() {
		$sut = $this->get_sut();
		$this->boot_wc_cart_and_customer_if_needed();

		WC()->customer->set_shipping_country( 'HK' );
		WC()->customer->set_shipping_postcode( '999077' );
		WC()->customer->save();

		$_POST[ 's_country' ] = 'HK';
		$_POST[ 's_postcode' ] = '';

		$posted_data = $sut->maybe_restore_empty_address_fields( array(
			'shipping_country'  => 'HK',
			'shipping_postcode' => '',
		) );

		$this->assertSame( '', $posted_data[ 'shipping_postcode' ] );
		$this->assertSame( '', $_POST[ 's_postcode' ] );
	}
}
