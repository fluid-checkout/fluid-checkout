<?php
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Unit test: dark scheme text colors clear WCAG 2.2 AA on black.
 */
class FluidCheckout_DesignTemplatesDarkMode_Test extends TestCase {

	/**
	 * Relative luminance for an sRGB channel.
	 *
	 * @param   int  $channel  Channel value from 0 to 255.
	 *
	 * @return  float
	 */
	public function channel_luminance( $channel ) {
		$srgb = $channel / 255;

		if ( $srgb <= 0.04045 ) {
			return $srgb / 12.92;
		}

		return pow( ( $srgb + 0.055 ) / 1.055, 2.4 );
	}

	/**
	 * Contrast ratio between two hex colors.
	 *
	 * @param   string  $foreground  Hex color.
	 * @param   string  $background  Hex color.
	 *
	 * @return  float
	 */
	public function contrast_ratio( $foreground, $background ) {
		$colors = array();

		foreach ( array( $foreground, $background ) as $index => $hex ) {
			$hex = ltrim( $hex, '#' );
			$colors[ $index ] = $this->channel_luminance( hexdec( substr( $hex, 0, 2 ) ) ) * 0.2126
				+ $this->channel_luminance( hexdec( substr( $hex, 2, 2 ) ) ) * 0.7152
				+ $this->channel_luminance( hexdec( substr( $hex, 4, 2 ) ) ) * 0.0722;
		}

		$lighter = max( $colors );
		$darker  = min( $colors );

		return ( $lighter + 0.05 ) / ( $darker + 0.05 );
	}

	/**
	 * Test: dark scheme text and link variables reach 4.5:1 on black and on the payment box.
	 */
	public function test_dark_mode_text_colors_meet_contrast() {
		$variables = FluidCheckout_DesignTemplates::instance()->get_css_variables_dark_mode();
		$black     = '#000000';
		$payment   = $variables['--fluidcheckout--color--lighter-grey'];

		$this->assertGreaterThanOrEqual( 4.5, $this->contrast_ratio( $variables['--fluidcheckout--color--text'], $black ) );
		$this->assertGreaterThanOrEqual( 4.5, $this->contrast_ratio( $variables['--fluidcheckout--color--text'], $payment ) );
		$this->assertGreaterThanOrEqual( 4.5, $this->contrast_ratio( $variables['--fluidcheckout--color--text-light'], $black ) );
		$this->assertGreaterThanOrEqual( 4.5, $this->contrast_ratio( $variables['--fluidcheckout--color--text-light'], $payment ) );
		$this->assertGreaterThanOrEqual( 4.5, $this->contrast_ratio( $variables['--fluidcheckout--color--link'], $black ) );
		$this->assertGreaterThanOrEqual( 4.5, $this->contrast_ratio( $variables['--fluidcheckout--color--link'], $payment ) );
		$this->assertGreaterThanOrEqual( 4.5, $this->contrast_ratio( $variables['--fluidcheckout--color--error'], $black ) );
		$this->assertGreaterThanOrEqual( 4.5, $this->contrast_ratio( $variables['--fluidcheckout--color--error'], $payment ) );
		$this->assertArrayNotHasKey( '--fluidcheckout--field--text-color', $variables );
	}

	/**
	 * Test: field text reaches 4.5:1, using black or white when the preferred pair cannot.
	 */
	public function test_field_text_color_meets_contrast() {
		$sut = FluidCheckout_DesignTemplates::instance();

		$this->assertSame( '#1e212b', $sut->get_field_text_color_for_background( '#fafafa' ) );
		$this->assertSame( '#1e212b', $sut->get_field_text_color_for_background( '#bbbbbb' ) );
		$this->assertSame( '#1e212b', $sut->get_field_text_color_for_background( '#999999' ) );
		$this->assertSame( '#000000', $sut->get_field_text_color_for_background( '#777777' ) );
		$this->assertSame( '#000000', $sut->get_field_text_color_for_background( '#808080' ) );
		$this->assertSame( '#f2f2f2', $sut->get_field_text_color_for_background( '#111111' ) );
		$this->assertSame( '', $sut->get_field_text_color_for_background( 'var(--color-content-bg-alt)' ) );

		foreach ( array( '#fafafa', '#bbbbbb', '#999999', '#777777', '#808080', '#111111' ) as $background ) {
			$text = $sut->get_field_text_color_for_background( $background );

			$this->assertGreaterThanOrEqual( 4.5, $this->contrast_ratio( $text, $background ), $background );
		}
	}
}
