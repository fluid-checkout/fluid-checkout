<?php
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Unit test: postcode rules stay aligned with WooCommerce.
 */
class FluidCheckout_CheckoutValidation_Postcode_Test extends TestCase {
	use TransactionalTestClassTrait;

	/**
	 * Get the validation feature instance.
	 *
	 * @return  FluidCheckout_Validation
	 */
	private function get_sut() {
		return FluidCheckout_Validation::instance();
	}

	/**
	 * Postcode samples that cover format, case, and spacing differences between countries.
	 *
	 * @return  array
	 */
	private function get_postcode_samples() {
		return array(
			array( 'NL', '1234 AB' ),
			array( 'NL', '1234 ab' ),
			array( 'NL', '1234AB' ),
			array( 'NL', '1234 SA' ),
			array( 'NL', '1234 sa' ),
			array( 'NL', '0123 AB' ),
			array( 'CA', 'K1A 0B1' ),
			array( 'CA', 'k1a 0b1' ),
			array( 'CA', 'K1A0B1' ),
			array( 'CA', 'W1A 0B1' ),
			array( 'GB', 'SW1A 1AA' ),
			array( 'GB', 'sw1a1aa' ),
			array( 'GB', 'GIR 0AA' ),
			array( 'GB', 'BFPO 123' ),
			array( 'GB', 'BFPO c/o 12' ),
			array( 'GB', 'INVALID' ),
			array( 'IE', 'A65 F4E2' ),
			array( 'IE', 'a65f4e2' ),
			array( 'IE', 'D02 X285' ),
			array( 'IE', 'not-a-code' ),
			array( 'DK', '2100' ),
			array( 'DK', 'DK-2100' ),
			array( 'DK', 'dk-2100' ),
			array( 'DK', 'DK 2100' ),
			array( 'DK', '3900' ),
			array( 'CZ', '110 00' ),
			array( 'CZ', 'CZ-110 00' ),
			array( 'CZ', 'cz-110 00' ),
			array( 'SE', '123 45' ),
			array( 'SE', 'SE-123 45' ),
			array( 'SK', '811 01' ),
			array( 'SK', 'sk-811 01' ),
			array( 'US', '12345' ),
			array( 'US', '12345-6789' ),
			array( 'US', '1234' ),
			array( 'US', ' 12345' ),
			array( 'PR', '00901' ),
			array( 'PT', '1000-001' ),
			array( 'PT', '1000001' ),
			array( 'PL', '00-001' ),
			array( 'PL', '00001' ),
			array( 'JP', '100-0001' ),
			array( 'JP', '1000001' ),
			array( 'BR', '01001-000' ),
			array( 'BR', '01001000' ),
			array( 'DE', '10115' ),
			array( 'DE', '00123' ),
			array( 'AT', '1010' ),
			array( 'AT', '101' ),
			array( 'AT', ' 1010' ),
			array( 'BE', '1000' ),
			array( 'CH', '8000' ),
			array( 'HU', '1011' ),
			array( 'NO', '0150' ),
			array( 'BA', '71000' ),
			array( 'BA', '61000' ),
			array( 'ES', '28001' ),
			array( 'FI', '00100' ),
			array( 'EE', '10111' ),
			array( 'FR', '75001' ),
			array( 'IT', '00118' ),
			array( 'IN', '110001' ),
			array( 'IN', '110 001' ),
			array( 'SI', '1000' ),
			array( 'SI', '0123' ),
			array( 'LI', '9490' ),
			array( 'LI', '9470' ),
			array( 'LV', 'LV-1010' ),
			array( 'LV', 'lv-1010' ),
			array( 'LV', '1010' ),
			array( 'KH', '120000' ),
			array( 'KH', '1200' ),
			array( 'MN', '14200' ),
			array( 'MN', '14200-0001' ),
			array( 'NI', '11001' ),
			array( 'NI', '01001' ),
			array( 'AU', '2000' ),
			array( 'AU', 'AB12' ),
			array( 'AU', 'AB12@' ),
			array( 'NL', '' ),
			array( 'AU', '' ),
			array( 'US', '12345@' ),
		);
	}

	/**
	 * Test: each sample matches WC_Validation::is_postcode() after wc_format_postcode().
	 */
	public function test_is_postcode_matches_woocommerce_for_supported_countries() {
		global $wp_filter;

		$hook_name = 'woocommerce_validate_postcode';
		$backup = isset( $wp_filter[ $hook_name ] ) ? $wp_filter[ $hook_name ] : null;
		unset( $wp_filter[ $hook_name ] );

		$mismatches = array();
		$validation = $this->get_sut();

		try {
			// Iterate postcode samples
			foreach ( $this->get_postcode_samples() as $sample ) {
				$country = $sample[0];
				$postcode = $sample[1];
				$formatted = wc_format_postcode( $postcode, $country );
				$expected = WC_Validation::is_postcode( $formatted, $country );
				$actual = $validation->is_postcode( $postcode, $country );

				// Skip samples that already agree
				if ( $expected === $actual ) { continue; }

				$mismatches[] = $country . ' "' . $postcode . '" expected ' . var_export( $expected, true ) . ' got ' . var_export( $actual, true );
			}
		}
		finally {
			// Restore the WooCommerce postcode filter
			if ( null !== $backup ) {
				$wp_filter[ $hook_name ] = $backup;
			}
		}

		$this->assertSame( array(), $mismatches );
	}

	/**
	 * Test: NL and CA rules stay case-insensitive, matching WooCommerce.
	 */
	public function test_nl_and_ca_rules_are_case_insensitive() {
		$rules = $this->get_sut()->get_postcode_country_rules();

		$this->assertArrayHasKey( 'NL', $rules );
		$this->assertArrayHasKey( 'CA', $rules );
		$this->assertSame( 'i', $rules['NL']['flags'] );
		$this->assertSame( 'i', $rules['CA']['flags'] );
	}

	/**
	 * Test: the script receives WooCommerce's shared patterns when that class exists.
	 */
	public function test_script_rules_reuse_woocommerce_patterns_when_available() {
		$class_name = 'Automattic\WooCommerce\Internal\Utilities\PostcodeValidation';

		// This WooCommerce version keeps patterns inside WC_Validation instead
		if ( ! class_exists( $class_name ) || ! is_callable( array( $class_name, 'get_rules' ) ) ) {
			$this->markTestSkipped( 'This WooCommerce version does not publish shared postcode rules.' );
		}

		$shared_rules = call_user_func( array( $class_name, 'get_rules' ) );
		$rules = $this->get_sut()->get_postcode_country_rules();

		// Iterate shared WooCommerce rules
		foreach ( $shared_rules as $country => $rule ) {
			$this->assertArrayHasKey( $country, $rules );
			$this->assertSame( $rule['pattern'], $rules[ $country ]['pattern'], $country );
		}
	}
}
