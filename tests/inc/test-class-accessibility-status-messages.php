<?php
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Unit test: status message containers announce coupon and login results.
 */
class FluidCheckout_AccessibilityStatusMessages_Test extends TestCase {

	/**
	 * Capture the markup printed by a callback.
	 *
	 * @param   callable  $callback  Callback that prints markup.
	 *
	 * @return  string
	 */
	private function capture( $callback ) {
		ob_start();
		call_user_func( $callback );

		return ob_get_clean();
	}

	/**
	 * Test: the coupon messages container is a polite live region and is not replaced by scripts.
	 */
	public function test_coupon_messages_container_is_a_live_region() {
		$html = $this->capture( array( FluidCheckout_CouponCodes::instance(), 'output_coupon_codes_messages_container' ) );

		$this->assertStringContainsString( 'class="fc-coupon-code-messages"', $html );
		$this->assertStringContainsString( 'role="status"', $html );
		$this->assertStringContainsString( 'aria-live="polite"', $html );
		$this->assertStringContainsString( 'aria-atomic="true"', $html );
	}

	/**
	 * Test: the login messages container is an alert live region.
	 */
	public function test_login_messages_container_is_an_alert() {
		$html = $this->capture( array( FluidCheckout_Login::instance(), 'output_login_messages_container' ) );

		$this->assertStringContainsString( 'class="fc-login-messages"', $html );
		$this->assertStringContainsString( 'role="alert"', $html );
		$this->assertStringContainsString( 'aria-atomic="true"', $html );
	}
}
