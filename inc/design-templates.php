<?php
defined( 'ABSPATH' ) || exit;

/**
 * Manage the design templates.
 */
class FluidCheckout_DesignTemplates extends FluidCheckout {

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
		// General
		add_filter( 'body_class', array( $this, 'maybe_add_body_class' ), 10 );

		// Register assets
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );

		// Enqueue assets
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets_checkout' ), 10 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets_add_payment_method' ), 10 );

		// CSS variables
		add_filter( 'fc_css_variables', array( $this, 'maybe_add_css_variables_dark_mode' ), 5, 2 );
		add_filter( 'fc_css_variables', array( $this, 'maybe_add_css_variables_header' ), 100, 2 );
		add_filter( 'fc_css_variables', array( $this, 'maybe_add_css_variables_footer' ), 100, 2 );
		add_filter( 'fc_css_variables', array( $this, 'maybe_add_css_variables_order_summary' ), 100, 2 );
		add_filter( 'fc_css_variables', array( $this, 'maybe_add_css_variables_secondary_column' ), 100, 2 );

		// Custom styles
		add_action( 'wp_head', array( $this, 'maybe_output_custom_styles' ), 10 );
		add_filter( 'fc_output_custom_styles', array( $this, 'maybe_add_checkout_page_custom_styles' ), 10 );
	}



	/**
	 * Undo hooks.
	 */
	public function undo_hooks() {
		// General
		remove_filter( 'body_class', array( $this, 'maybe_add_body_class' ), 10 );

		// Register assets
		remove_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );

		// Enqueue assets
		remove_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets_checkout' ), 10 );
		remove_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets_add_payment_method' ), 10 );

		// CSS variables
		remove_filter( 'fc_css_variables', array( $this, 'maybe_add_css_variables_dark_mode' ), 5 );
		remove_filter( 'fc_css_variables', array( $this, 'maybe_add_css_variables_header' ), 100 );
		remove_filter( 'fc_css_variables', array( $this, 'maybe_add_css_variables_footer' ), 100 );
		remove_filter( 'fc_css_variables', array( $this, 'maybe_add_css_variables_order_summary' ), 100 );
		remove_filter( 'fc_css_variables', array( $this, 'maybe_add_css_variables_secondary_column' ), 100 );

		// Custom styles
		remove_filter( 'wp_head', array( $this, 'maybe_output_custom_styles' ), 10 );
		remove_filter( 'fc_output_custom_styles', array( $this, 'maybe_add_checkout_page_custom_styles' ), 10 );
	}



	/**
	 * Add page body class for feature detection.
	 *
	 * @param array $classes Classes for the body element.
	 */
	public function add_body_class( $classes ) {
		// Add design template class
		$add_classes = array(
			'has-fc-design-template--' . $this->get_selected_design_template(),
		);

		// Add dark mode class
		if ( $this->is_dark_mode_enabled() ) {
			$add_classes[] = 'has-fc-dark-mode';
		}

		// Add custom button color styles class
		if ( $this->is_button_color_styles_enabled() ) {
			$add_classes[] = 'has-fc-button-colors';
		}

		// Add custom button design styles class
		if ( $this->is_button_design_styles_enabled() ) {
			$add_classes[] = 'has-fc-button-styles';
		}

		/**
		 * Filters the body classes for the design of Fluid Checkout pages.
		 *
		 * @since 5.0.0
		 */
		$add_classes = apply_filters( 'fc_design_body_classes', $add_classes );

		return array_merge( $classes, $add_classes );
	}

	/**
	 * Add page body class for feature detection.
	 *
	 * @param array $classes Classes for the body element.
	 */
	public function maybe_add_body_class( $classes ) {
		// Bail if not on a page that uses these design styles
		if ( ! $this->is_design_styles_page() ) { return $classes; }

		return $this->add_body_class( $classes );
	}

	/**
	 * Check whether the current request should get checkout design styles.
	 *
	 * Includes the cart and order received pages so the dark scheme covers those sections.
	 *
	 * @return  bool
	 *
	 * @since   5.0.2
	 */
	public function is_design_styles_page() {
		// Cart
		if ( function_exists( 'is_cart' ) && is_cart() ) { return true; }

		// Order received, add payment method, and edit address
		if ( function_exists( 'is_wc_endpoint_url' ) && ( is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'add-payment-method' ) || is_wc_endpoint_url( 'edit-address' ) ) ) { return true; }

		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) { return true; }

		// Checkout, except the pay page
		if ( function_exists( 'is_checkout' ) && is_checkout() && ( ! function_exists( 'is_checkout_pay_page' ) || ! is_checkout_pay_page() ) && ( ! function_exists( 'is_order_received_page' ) || ! is_order_received_page() ) ) { return true; }

		return false;
	}



	/**
	 * Register assets.
	 */
	public function register_assets() {
		// Styles
		wp_register_style( 'fc-design-template--boxed', FluidCheckout_Enqueue::instance()->get_style_url( 'css/design-templates/design-template-boxed' ), array( 'fc-checkout-layout', 'fc-checkout-steps' ), NULL );
		wp_register_style( 'fc-design-template-boxed-add-payment-method', FluidCheckout_Enqueue::instance()->get_style_url( 'css/design-templates/design-template-boxed-add-payment-method' ), array( 'fc-add-payment-method-page' ), NULL );
	}

	/**
	 * Enqueue assets for the checkout page.
	 */
	public function enqueue_assets_checkout() {
		// Styles
		wp_enqueue_style( 'fc-design-template--boxed' );
	}

	/**
	 * Maybe enqueue assets for the checkout page.
	 */
	public function maybe_enqueue_assets_checkout() {
		// Bail if not at checkout
		if ( ! FluidCheckout_Steps::instance()->is_checkout_page_or_fragment() ) { return; }

		// Bail if the design template is not Boxed
		if ( 'boxed' !== $this->get_selected_design_template() ) { return; }

		$this->enqueue_assets_checkout();
	}

	/**
	 * Enqueue assets for the add payment method page.
	 */
	public function enqueue_assets_add_payment_method() {
		// Styles
		wp_enqueue_style( 'fc-design-template-boxed-add-payment-method' );
	}

	/**
	 * Maybe enqueue assets for the add payment method page.
	 */
	public function maybe_enqueue_assets_add_payment_method() {
		// Bail if not on the add payment method page
		if ( is_admin() || ! function_exists( 'is_account_page' ) || ! is_account_page() || ! is_wc_endpoint_url( 'add-payment-method' ) ) { return; }

		// Bail if the design template is not Boxed
		if ( 'boxed' !== $this->get_selected_design_template() ) { return; }

		$this->enqueue_assets_add_payment_method();
	}



	/**
	 * Return the list of values accepted for design templates.
	 *
	 * @return  array  List of values accepted for design templates.
	 */
	public function get_allowed_design_templates() {
		return array( 'classic', 'boxed', 'minimalist', 'split' );
	}



	/**
	 * Get the selected design template, or the code default when the saved value is not an allowed design template.
	 */
	public function get_selected_design_template() {
		// Get the design template
		$design_template = FluidCheckout_Settings::instance()->get_option( 'fc_design_template' );

		// Fall back to the code default when the design template is not allowed
		if ( ! in_array( $design_template, $this->get_allowed_design_templates(), true ) ) {
			return FluidCheckout_Settings::instance()->get_option_default( 'fc_design_template' );
		}

		return $design_template;
	}



	/**
	 * Check whether dark mode color scheme is enabled for the page.
	 */
	public function is_dark_mode_enabled() {
		/**
		 * Filters whether dark mode styles are applied.
		 *
		 * @since 3.0.3
		 *
		 * @param string $enabled Whether the feature is enabled.
		 */
		return true === apply_filters( 'fc_enable_dark_mode_styles', 'yes' === FluidCheckout_Settings::instance()->get_option( 'fc_enable_dark_mode_styles' ) );
	}



	/**
	 * Check whether custom button color styles are enabled for the page.
	 */
	public function is_button_color_styles_enabled() {
		/**
		 * Filters whether Fluid Checkout button color styles are applied.
		 *
		 * @since 2.5.1
		 *
		 * @param bool $value Value to filter. Default false.
		 */
		return true === apply_filters( 'fc_apply_button_colors_styles', false );
	}

	/**
	 * Check whether custom button design styles are enabled for the page.
	 */
	public function is_button_design_styles_enabled() {
		/**
		 * Filters whether Fluid Checkout button design styles are applied.
		 *
		 * @since 3.0.1
		 *
		 * @param bool $value Value to filter. Default false.
		 */
		return true === apply_filters( 'fc_apply_button_design_styles', false );
	}



	/**
	 * Get CSS variables styles.
	 * 
	 * @param  string  $context  The context for which to get the CSS variables styles.
	 */
	public function get_css_variables_styles( $context = 'frontend' ) {
		// Get CSS variables
		/**
		 * Filters the CSS variables output for Fluid Checkout design templates.
		 *
		 * @since 3.0.0
		 *
		 * @param array  $value   Value to filter.
		 * @param string $context Context in which the hook runs. Default `checkout`.
		 */
		$css_variables = apply_filters( 'fc_css_variables', array( ':root' => array() ), $context );

		return $this->format_css_variables_styles( $css_variables );
	}

	/**
	 * Format CSS variables by scope as styles.
	 *
	 * @param  array  $css_variables  The CSS variables key/value pairs, by scope.
	 */
	public function format_css_variables_styles( $css_variables ) {
		// Bail if no scope for CSS variables
		if ( ! is_array( $css_variables ) || empty( $css_variables ) ) { return ''; }

		// Define return styles
		$css_variables_styles = '';

		// Iterate through CSS variables scopes
		foreach ( $css_variables as $scope => $properties ) {
			// Maybe skip empty scope
			if ( empty( $properties ) ) { continue; }

			// Transform array into string of CSS variables
			$css_variables_str = join( ';', array_map( function( $value, $key ) {
				return esc_attr( $key ) . ':' . esc_attr( $value );
			}, $properties, array_keys( $properties ) ) );

			// Define CSS variables styles
			$css_variables_styles .= $scope . ' {' . $css_variables_str . '}';
		}

		return $css_variables_styles;
	}

	/**
	 * Merge CSS variables within the scopes.
	 * 
	 * @param  array  $css_variables           The CSS variables key/value pairs.
	 * @param  array  $css_variables_to_merge  The CSS variables key/value pairs to merge.
	 */
	public function merge_css_variables( $css_variables, $css_variables_to_merge ) {
		// Start with CSS variables
		$merged_css_variables = $css_variables;

		// Iterate through scopes CSS variables to merge
		foreach ( $css_variables_to_merge as $scope => $properties ) {
			// Maybe skip empty scope
			if ( empty( $properties ) ) { continue; }

			// Maybe create scope if not defined
			if ( ! array_key_exists( $scope, $merged_css_variables ) ) {
				$merged_css_variables[ $scope ] = array();
			}

			// Merge properties of the scope
			$merged_css_variables[ $scope ] = array_merge( $merged_css_variables[ $scope ], $properties );
		}

		return $merged_css_variables;
	}



	/**
	 * Output custom styles to the checkout page.
	 */
	public function output_custom_styles() {
		// Get styles
		/**
		 * Filters the custom CSS output for the checkout design.
		 *
		 * @since 1.4.2
		 *
		 * @param string $value Value to filter. Default empty string.
		 */
		$custom_styles = apply_filters( 'fc_output_custom_styles', '' );

		// Prepend CSS variables
		$custom_styles = $this->get_css_variables_styles() . "\n" . $custom_styles . "\n";

		// Bail if styles are empty
		if ( empty( $custom_styles ) ) { return; }

		echo '<style id="fc-custom-styles">' . $custom_styles . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		/**
		 * Fires after the custom styles of Fluid Checkout pages are output.
		 *
		 * @since 5.0.0
		 */
		do_action( 'fc_custom_styles_after' );
	}

	/**
	 * Maybe output custom styles to the checkout page.
	 */
	public function maybe_output_custom_styles() {
		// Bail if not on a page that uses these design styles
		if ( ! $this->is_design_styles_page() ) { return; }

		$this->output_custom_styles();
	}



	/**
	 * Add the custom styles for the checkout page background color.
	 * 
	 * @param  string  $custom_styles  The custom styles to add.
	 */
	public function add_checkout_page_custom_styles( $custom_styles ) {
		// Get header background color
		$page_background_color = trim( (string) FluidCheckout_Settings::instance()->get_option( 'fc_checkout_page_background_color', '' ) );

		// Bail if color is empty
		if ( empty( $page_background_color ) ) { return $custom_styles; }

		$custom_styles .= 'body.has-fluid-checkout{background-color:'. esc_attr( $page_background_color ) .'}';

		return $custom_styles;
	}

	/**
	 * Maybe add the custom styles for the checkout page background color.
	 * 
	 * @param  string  $custom_styles  The custom styles to add.
	 */
	public function maybe_add_checkout_page_custom_styles( $custom_styles ) {
		// Bail if not on checkout page.
		if( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() || is_checkout_pay_page() ) { return $custom_styles; }

		return $this->add_checkout_page_custom_styles( $custom_styles );
	}



	/**
	 * Get the CSS variables for dark mode.
	 */
	public function get_css_variables_dark_mode() {
		return array(
			'--fluidcheckout--color--black'             => '#fff',
			'--fluidcheckout--color--darker-grey'       => '#f3f3f3',
			'--fluidcheckout--color--dark-grey'         => '#d8d8d8',
			'--fluidcheckout--color--grey'              => '#7b7575',
			'--fluidcheckout--color--light-grey'        => '#323234',
			'--fluidcheckout--color--lighter-grey'      => '#28282a',
			'--fluidcheckout--color--white'             => '#000',
			// 18.8:1, 12.6:1 and 11.5:1 on #000. Link is also 8.1:1 on the dark payment box (#28282a).
			'--fluidcheckout--color--text'              => '#f2f2f2',
			'--fluidcheckout--color--text-light'        => '#c8c8c8',
			'--fluidcheckout--color--link'              => '#9ec1ff',

			'--fluidcheckout--color--success'           => '#00cc66',
			'--fluidcheckout--color--error'             => '#ff6b6b', // 5.3:1 on the dark error background #28282a, 7.6:1 on #000
			'--fluidcheckout--color--alert'             => '#ff781f',
			'--fluidcheckout--color--info'              => '#2184fd',

			'--fluidcheckout--shadow-color--darker'     => 'rgba( 255, 255, 255, .30 )',
			'--fluidcheckout--shadow-color--dark'       => 'rgba( 255, 255, 255, .15 )',
		);
	}

	/**
	 * Get the relative luminance of a hex color.
	 *
	 * @param   string  $color  Hex color, with or without a leading #. 3 or 6 digits.
	 * @return  float|null      Luminance from 0 to 1, or null when the color is not hex.
	 *
	 * @since   5.0.2
	 */
	public function get_relative_luminance( $color ) {
		$channels = $this->get_hex_color_channels( $color );

		// Bail if the color is not a hex value
		if ( empty( $channels ) ) { return null; }

		$luminance = 0;
		$weights = array( 0.2126, 0.7152, 0.0722 );

		// Add each channel's relative luminance
		foreach ( $channels as $index => $channel ) {
			$srgb = $channel / 255;
			$linear = ( $srgb <= 0.04045 ) ? ( $srgb / 12.92 ) : pow( ( $srgb + 0.055 ) / 1.055, 2.4 );
			$luminance += $weights[ $index ] * $linear;
		}

		return $luminance;
	}

	/**
	 * Get the contrast ratio between two hex colors.
	 *
	 * @param   string  $foreground  Foreground hex color.
	 * @param   string  $background  Background hex color.
	 * @return  float                Contrast ratio, or 0 when either color is not hex.
	 *
	 * @since   5.0.2
	 */
	public function get_color_contrast_ratio( $foreground, $background ) {
		$foreground_luminance = $this->get_relative_luminance( $foreground );
		$background_luminance = $this->get_relative_luminance( $background );

		// Bail if either color is not a hex value
		if ( null === $foreground_luminance || null === $background_luminance ) { return 0; }

		$lighter = max( $foreground_luminance, $background_luminance );
		$darker = min( $foreground_luminance, $background_luminance );

		return ( $lighter + 0.05 ) / ( $darker + 0.05 );
	}

	/**
	 * Get a field text color that stays readable on a hex field background.
	 *
	 * Uses `#1e212b` or `#f2f2f2` when one of them reaches 4.5:1. Otherwise uses `#000000` or `#ffffff`.
	 * Non-hex values return an empty string.
	 *
	 * @param   string  $background_color  Field background.
	 * @return  string                     A hex color, or an empty string.
	 *
	 * @since   5.0.2
	 */
	public function get_field_text_color_for_background( $background_color ) {
		// Bail if the background is not a hex color we can measure
		if ( empty( $this->get_hex_color_channels( $background_color ) ) ) { return ''; }

		$preferred = $this->get_higher_contrast_color( array( '#1e212b', '#f2f2f2' ), $background_color );

		// Keep the preferred pair when it already meets AA
		if ( $preferred['ratio'] >= 4.5 ) { return $preferred['color']; }

		$fallback = $this->get_higher_contrast_color( array( '#000000', '#ffffff' ), $background_color );

		return $fallback['color'];
	}

	/**
	 * Pick the color with the higher contrast against a background.
	 *
	 * @param   array   $colors      Hex colors to compare.
	 * @param   string  $background  Background hex color.
	 * @return  array                `color` and `ratio` for the winner. The first color wins a tie.
	 *
	 * @since   5.0.2
	 */
	public function get_higher_contrast_color( $colors, $background ) {
		$chosen = array(
			'color' => $colors[0],
			'ratio' => $this->get_color_contrast_ratio( $colors[0], $background ),
		);

		// Keep the first color when the next ratio is not higher
		foreach ( $colors as $color ) {
			$ratio = $this->get_color_contrast_ratio( $color, $background );

			if ( $ratio > $chosen['ratio'] ) {
				$chosen = array(
					'color' => $color,
					'ratio' => $ratio,
				);
			}
		}

		return $chosen;
	}

	/**
	 * Split a hex color into RGB channels.
	 *
	 * @param   string  $color  Hex color, with or without a leading #. 3 or 6 digits.
	 * @return  array           Three channel values, or an empty array when the color is not hex.
	 *
	 * @since   5.0.2
	 */
	public function get_hex_color_channels( $color ) {
		$color = strtolower( trim( (string) $color ) );

		// Expand a 3 digit hex color
		if ( preg_match( '/^#([0-9a-f]{3})$/', $color, $matches ) ) {
			$color = '#' . $matches[1][0] . $matches[1][0] . $matches[1][1] . $matches[1][1] . $matches[1][2] . $matches[1][2];
		}

		// Bail if the color is not a 6 digit hex value
		if ( ! preg_match( '/^#([0-9a-f]{6})$/', $color, $matches ) ) { return array(); }

		return array(
			hexdec( substr( $matches[1], 0, 2 ) ),
			hexdec( substr( $matches[1], 2, 2 ) ),
			hexdec( substr( $matches[1], 4, 2 ) ),
		);
	}

	/**
	 * Maybe add CSS variables for dark mode.
	 * 
	 * @param  array   $css_variables   The CSS variables key/value pairs.
	 * @param  string  $context         The context for which to get the CSS variables styles. Defaults to `frontend`.
	 */
	public function maybe_add_css_variables_dark_mode( $css_variables, $context = 'frontend' ) {
		// Bail if not on `frontend` context
		if ( 'frontend' !== $context ) { return $css_variables; }

		// Bail if dark mode is not enabled
		if ( ! $this->is_dark_mode_enabled() ) { return $css_variables; }

		return array_merge( $css_variables, array( ':root' => $this->get_css_variables_dark_mode() ) );
	}



	/**
	 * Maybe add CSS variables for header customization.
	 * 
	 * @param  array   $css_variables  The CSS variables key/value pairs.
	 * @param  string  $context         The context for which to get the CSS variables styles. Defaults to `frontend`.
	 */
	public function add_css_variables_header( $css_variables, $context = 'frontend' ) {
		// Get header background color
		$header_background_color_esc = esc_attr( trim( (string) FluidCheckout_Settings::instance()->get_option( 'fc_checkout_header_background_color', '' ) ) );

		// Bail if color is empty
		if ( empty( $header_background_color_esc ) ) { return $css_variables; }

		// Add CSS variables
		$new_css_variables = array(
			':root body.woocommerce-page[class*="theme-"][class*="has-fc-design-template"]' => array(
				'--fluidcheckout--header--background-color' => $header_background_color_esc,
			),
		);

		return $this->merge_css_variables( $css_variables, $new_css_variables );
	}

	/**
	 * Maybe add CSS variables for header customization.
	 * 
	 * @param  array   $css_variables  The CSS variables key/value pairs.
	 * @param  string  $context         The context for which to get the CSS variables styles. Defaults to `frontend`.
	 */
	public function maybe_add_css_variables_header( $css_variables, $context = 'frontend' ) {
		// Bail if not on checkout page.
		if( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() || is_checkout_pay_page() ) { return $css_variables; }

		return $this->add_css_variables_header( $css_variables );
	}



	/**
	 * Maybe add CSS variables for footer customization.
	 * 
	 * @param  array   $css_variables  The CSS variables key/value pairs.
	 * @param  string  $context         The context for which to get the CSS variables styles. Defaults to `frontend`.
	 */
	public function add_css_variables_footer( $css_variables, $context = 'frontend' ) {
		// Get footer background color
		$footer_background_color_esc = esc_attr( trim( (string) FluidCheckout_Settings::instance()->get_option( 'fc_checkout_footer_background_color', '' ) ) );

		// Bail if color is empty
		if ( empty( $footer_background_color_esc ) ) { return $css_variables; }

		// Add CSS variables
		$new_css_variables = array(
			':root body.woocommerce-page[class*="theme-"][class*="has-fc-design-template"]' => array(
				'--fluidcheckout--footer--background-color' => $footer_background_color_esc,
			),
		);

		return $this->merge_css_variables( $css_variables, $new_css_variables );
	}

	/**
	 * Maybe add CSS variables for footer customization.
	 * 
	 * @param  array   $css_variables  The CSS variables key/value pairs.
	 * @param  string  $context         The context for which to get the CSS variables styles. Defaults to `frontend`.
	 */
	public function maybe_add_css_variables_footer( $css_variables, $context = 'frontend' ) {
		// Bail if not on checkout page.
		if( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() || is_checkout_pay_page() ) { return $css_variables; }

		return $this->add_css_variables_footer( $css_variables, $context );
	}



	/**
	 * Maybe add CSS variables for footer customization.
	 * 
	 * @param  array   $css_variables  The CSS variables key/value pairs.
	 * @param  string  $context         The context for which to get the CSS variables styles. Defaults to `frontend`.
	 */
	public function add_css_variables_order_summary( $css_variables, $context = 'frontend' ) {
		// Get footer background color
		$color_esc = esc_attr( trim( (string) FluidCheckout_Settings::instance()->get_option( 'fc_checkout_order_review_highlight_color' ) ) );

		// Bail if color is empty
		if ( empty( $color_esc ) ) { return $css_variables; }

		// Add CSS variables
		$new_css_variables = array(
			':root body.woocommerce-page[class*="theme-"][class*="has-fc-design-template"]' => array(
				'--fluidcheckout--order-summary--background-color' => $color_esc,
			),
		);

		return $this->merge_css_variables( $css_variables, $new_css_variables );
	}

	/**
	 * Maybe add CSS variables for order summary.
	 * 
	 * @param  array   $css_variables  The CSS variables key/value pairs.
	 * @param  string  $context         The context for which to get the CSS variables styles. Defaults to `frontend`.
	 */
	public function maybe_add_css_variables_order_summary( $css_variables, $context = 'frontend' ) {
		// Bail if not on checkout page.
		if( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() || is_checkout_pay_page() ) { return $css_variables; }

		return $this->add_css_variables_order_summary( $css_variables, $context );
	}



	/**
	 * Add CSS variables for the Split design secondary column background color.
	 * Falls back to the order summary background color when the Split-specific color is empty.
	 *
	 * @param  array   $css_variables  The CSS variables key/value pairs.
	 * @param  string  $context        The context for which to get the CSS variables styles. Defaults to `frontend`.
	 */
	public function add_css_variables_secondary_column( $css_variables, $context = 'frontend' ) {
		// Bail if design template is not split
		if ( 'split' !== FluidCheckout_Settings::instance()->get_option( 'fc_design_template' ) ) { return $css_variables; }

		// Get Split secondary column background color, fall back to order summary background color when empty
		$secondary_column_color_esc = esc_attr( trim( (string) FluidCheckout_Settings::instance()->get_option( 'fc_checkout_secondary_column_background_color' ) ) );
		$order_summary_color_esc = esc_attr( trim( (string) FluidCheckout_Settings::instance()->get_option( 'fc_checkout_order_review_highlight_color' ) ) );
		$color_esc = ! empty( $secondary_column_color_esc ) ? $secondary_column_color_esc : $order_summary_color_esc;

		// Bail if color is empty
		if ( empty( $color_esc ) ) { return $css_variables; }

		// Add CSS variables
		$new_css_variables = array(
			':root body.woocommerce-page[class*="theme-"][class*="has-fc-design-template"]' => array(
				'--fluidcheckout--secondary-column-background-color' => $color_esc,
			),
		);

		return $this->merge_css_variables( $css_variables, $new_css_variables );
	}

	/**
	 * Maybe add CSS variables for the Split design secondary column background color.
	 *
	 * @param  array   $css_variables  The CSS variables key/value pairs.
	 * @param  string  $context        The context for which to get the CSS variables styles. Defaults to `frontend`.
	 */
	public function maybe_add_css_variables_secondary_column( $css_variables, $context = 'frontend' ) {
		// Bail if not on checkout or cart page.
		if (
			( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() || is_checkout_pay_page() )
			&& ( ! function_exists( 'is_cart' ) || ! is_cart() )
		) { return $css_variables; }

		return $this->add_css_variables_secondary_column( $css_variables, $context );
	}

}

FluidCheckout_DesignTemplates::instance();
