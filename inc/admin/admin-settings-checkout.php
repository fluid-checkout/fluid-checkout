<?php
/**
 * Fluid Checkout Checkout Settings
 */

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'FluidCheckout_Settings_Checkout', false ) ) {
	FluidCheckout_Settings_Checkout::hooks();
	return;
}

/**
 * FluidCheckout_Settings_Checkout.
 */
class FluidCheckout_Settings_Checkout {

	/**
	 * Initialize hooks.
	 */
	public static function hooks() {
		// Sections
		add_filter( 'fc_admin_settings_sections', array( __CLASS__, 'add_sections' ), 10 );

		// Settings
		add_filter( 'fc_admin_settings', array( __CLASS__, 'add_settings' ), 10, 2 );
	}



	/**
	 * Add new sections to the Fluid Checkout admin settings tab.
	 *
	 * @param   array  $sections  Admin settings sections.
	 */
	public static function add_sections( $sections ) {
		$sections = array_merge( $sections, array(
			'checkout' => __( 'Checkout', 'fluid-checkout' ),
		) );

		return $sections;
	}



	/**
	 * Add new settings to the Fluid Checkout admin settings sections.
	 *
	 * @param   array   $settings         Array with all settings for the current section.
	 * @param   string  $current_section  Current section name.
	 */
	public static function add_settings( $settings, $current_section ) {
		if ( 'checkout' === $current_section ) {

			/**
			 * Filters the checkout settings fields.
			 *
			 * @since 1.2.0
			 *
			 * @param array $settings Settings to output.
			 */
			$settings = apply_filters(
				'fc_checkout_general_settings',
				array(
					array(
						'title' => __( 'Checkout layout', 'fluid-checkout' ),
						'type'  => 'title',
						'desc'  => '',
						'id'    => 'fc_checkout_layout_options',
					),

					array(
						'title'                 => __( 'Checkout layout', 'fluid-checkout' ),
						'id'                    => 'fc_checkout_layout',
						'type'                  => 'fc_layout_selector',
						'options'               => array(
							'multi-step'       => array( 'label' => __( 'Multi step', 'fluid-checkout' ) ),
							'single-step'      => array( 'label' => __( 'Single step', 'fluid-checkout' ) ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_checkout_layout' ),
						'autoload'              => false,
						'wrapper_class'         => 'fc-checkout-layout',
						'class'                 => 'fc-checkout-layout__option',
					),

					array(
						'title'                 => __( 'Columns', 'fluid-checkout' ),
						'desc'                  => '',
						'desc_tip'              => '',
						'id'                    => 'fc_checkout_column_layout',
						'requires'              => 'pro',
						'type'                  => 'fc_layout_selector',
						'options'               => array(
							'two_columns'      => array( 'label' => __( '2 columns', 'fluid-checkout' ) ),
							'one_column'       => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( '1 column', 'fluid-checkout' ), 'disabled' => true ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_checkout_column_layout' ),
						'autoload'              => false,
						'wrapper_class'         => 'fc-checkout-layout',
						'class'                 => 'fc-checkout-layout__option',
					),

					array(
						'type' => 'sectionend',
						'id'   => 'fc_checkout_layout_options',
					),



					array(
						'title' => __( 'Design template', 'fluid-checkout' ),
						'type'  => 'title',
						'desc'  => __( 'General styles for the checkout steps, order summary and other sections. Applies to the checkout and add payment method pages. With PRO, also applies to the cart, order pay, thank you (order received) and view order pages.', 'fluid-checkout' ),
						'id'    => 'fc_design_template_options',
						'docs'  => FluidCheckout_Admin::instance()->get_documentation_icon_html( 'https://fluidcheckout.com/docs/feature-design-templates/' ),
					),

					array(
						'title'                 => __( 'Design template', 'fluid-checkout' ),
						'desc'                  => '',
						'desc_tip'              => __( 'When using the <em>"1 column"</em> layout with the <em>"Split"</em> design template, a right column is shown only if the page sidebar widget area is active (Checkout Sidebar, Cart Sidebar, or Order Received Sidebar). Otherwise the page stays as a single column with Split styles.', 'fluid-checkout' ),
						'id'                    => 'fc_design_template',
						'requires'              => 'pro',
						'type'                  => 'fc_template_selector',
						'options'               => array(
							'classic'          => array( 'label' => __( 'Classic', 'fluid-checkout' ) ),
							'boxed'            => array( 'label' => __( 'Boxed', 'fluid-checkout' ) ),
							'minimalist'       => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'Minimalist', 'fluid-checkout' ), 'disabled' => true ),
							'split'            => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'Split', 'fluid-checkout' ), 'disabled' => true ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_design_template' ),
						'autoload'              => false,
						'wrapper_class'         => 'fc-design-template',
						'class'                 => 'fc-design-template__option',
					),

					array(
						'title'                 => __( 'Split column background', 'fluid-checkout' ),
						'desc'                  => '',
						'desc_tip'              => __( 'Choose a background color for the Split design secondary column. Leave empty to use the order summary background color.', 'fluid-checkout' ) . '<br>' . __( 'HTML color value. ie: #f3f3f3', 'fluid-checkout' ),
						'id'                    => 'fc_checkout_secondary_column_background_color',
						'type'                  => 'fc_css_value',
						'swatch'                => true,
						'css_property'          => 'color',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_checkout_secondary_column_background_color' ),
						'autoload'              => false,
						'custom_attributes'     => array(
							'data-conditional-id'    => 'fc_design_template',
							'data-conditional-value' => 'split',
						),
					),

					array(
						'title'                 => __( 'Dark mode', 'fluid-checkout' ),
						'desc'                  => __( 'Enable dark mode', 'fluid-checkout' ),
						'id'                    => 'fc_enable_dark_mode_styles',
						'requires'              => 'pro',
						'locked_only'           => true, // Replaced by the Color scheme setting with PRO
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_enable_dark_mode_styles' ),
						'type'                  => 'checkbox',
						'autoload'              => false,
					),

					array(
						'title'                 => __( 'Color scheme', 'fluid-checkout' ),
						'desc'                  => '',
						'desc_tip'              => __( 'Use the light or dark colors on the checkout pages, or use the dark colors only when the theme is in dark mode.', 'fluid-checkout' ),
						'id'                    => 'fc_pro_color_scheme',
						'requires'              => 'pro',
						'unlocked_only'         => true,
						'type'                  => 'fc_layout_selector',
						'options'               => array(
							'theme'    => array( 'label' => __( 'Theme', 'fluid-checkout' ) ),
							'light'    => array( 'label' => __( 'Light', 'fluid-checkout' ) ),
							'dark'     => array( 'label' => __( 'Dark', 'fluid-checkout' ) ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_pro_color_scheme' ),
						'autoload'              => false,
					),

					array(
						'type' => 'sectionend',
						'id'   => 'fc_design_template_options',
					),



					array(
						'title' => __( 'Page templates', 'fluid-checkout' ),
						'type'  => 'title',
						'desc'  => '',
						'id'    => 'fc_checkout_page_templates_options',
					),

					array(
						'title'                 => __( 'Checkout template', 'fluid-checkout' ),
						'desc'                  => '',
						'desc_tip'              => __( 'Recommended for fewer distractions at checkout. <a href="https://baymard.com/blog/cart-abandonment" target="_blank">Read the research about cart abandonment</a>.', 'fluid-checkout' ),
						'id'                    => 'fc_hide_site_header_footer_at_checkout',
						'type'                  => 'select',
						'options'               => array(
							'yes' => __( 'Distraction free header and footer', 'fluid-checkout' ),
							'no'  => __( 'Theme\'s header and footer', 'fluid-checkout' ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_hide_site_header_footer_at_checkout' ),
						'autoload'              => false,
					),

					array(
						'title'                 => __( 'Logo image', 'fluid-checkout' ),
						'desc_tip'              => __( 'Choose an image to be displayed on the checkout page header. Only applies when using the distraction free header and footer.', 'fluid-checkout' ),
						'id'                    => 'fc_checkout_logo_image',
						'type'                  => 'fc_image_uploader',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_checkout_logo_image' ),
						'custom_attributes'     => array(
							'data-conditional-id'    => 'fc_hide_site_header_footer_at_checkout',
							'data-conditional-value' => 'yes',
						),
						'autoload'              => false,
						'wrapper_class'         => 'fc-checkout-logo-image',
					),

					array(
						'title'                 => __( 'Header background color', 'fluid-checkout' ),
						'desc_tip'              => __( 'HTML color value. ie: #f3f3f3', 'fluid-checkout' ) . ' ' . __( 'Choose a background color for the checkout page header. Only applies when using the distraction free header and footer.', 'fluid-checkout' ),
						'desc'                  => '',
						'id'                    => 'fc_checkout_header_background_color',
						'type'                  => 'color',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_checkout_header_background_color' ),
						'custom_attributes'     => array(
							'data-conditional-id'    => 'fc_hide_site_header_footer_at_checkout',
							'data-conditional-value' => 'yes',
						),
						'autoload'              => false,
					),

					array(
						'title'                 => __( 'Page background color', 'fluid-checkout' ),
						'desc_tip'              => __( 'HTML color value. ie: #f3f3f3', 'fluid-checkout' ) . ' ' . __( 'Choose a background color for the checkout page. Color is applied to the <em>body</em> element.', 'fluid-checkout' ),
						'desc'                  => '',
						'id'                    => 'fc_checkout_page_background_color',
						'type'                  => 'color',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_checkout_page_background_color' ),
						'custom_attributes'     => array(
							'data-conditional-id'    => 'fc_hide_site_header_footer_at_checkout',
							'data-conditional-value' => 'yes',
						),
						'autoload'              => false,
					),

					array(
						'title'                 => __( 'Footer background color', 'fluid-checkout' ),
						'desc_tip'              => __( 'HTML color value. ie: #f3f3f3', 'fluid-checkout' ) . ' ' . __( 'Choose a background color for the checkout page footer. Only applies when using the distraction free header and footer.', 'fluid-checkout' ),
						'desc'                  => '',
						'id'                    => 'fc_checkout_footer_background_color',
						'type'                  => 'color',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_checkout_footer_background_color' ),
						'custom_attributes'     => array(
							'data-conditional-id'    => 'fc_hide_site_header_footer_at_checkout',
							'data-conditional-value' => 'yes',
						),
						'autoload'              => false,
					),

					array(
						'type' => 'sectionend',
						'id'   => 'fc_checkout_page_templates_options',
					),



					array(
						'title' => __( 'Progress bar', 'fluid-checkout' ),
						'type'  => 'title',
						'desc'  => '',
						'id'    => 'fc_checkout_progress_bar_options',
					),

					array(
						'type'              => 'fc_paragraph',
						'desc'              => __( 'Change the checkout layout to multi-step to see these options.', 'fluid-checkout' ),
						'id'                => 'fc_checkout_progress_bar_layout_notice',
						'custom_attributes' => array(
							'data-conditional-id'    => 'fc_checkout_layout',
							'data-conditional-value' => 'single-step',
						),
					),

					array(
						'title'                 => __( 'Progress bar', 'fluid-checkout' ),
						'desc'                  => __( 'Display the checkout progress bar', 'fluid-checkout' ),
						'id'                    => 'fc_enable_checkout_progress_bar',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_enable_checkout_progress_bar' ),
						'type'                  => 'checkbox',
						'custom_attributes'     => array(
							'data-conditional-id'    => 'fc_checkout_layout',
							'data-conditional-value' => 'multi-step',
						),
						'autoload'              => false,
					),
					array(
						'title'                 => __( 'Sticky progress bar', 'fluid-checkout' ),
						'desc'                  => __( 'Make the checkout progress bar stay visible while scrolling', 'fluid-checkout' ),
						'id'                    => 'fc_enable_checkout_sticky_progress_bar',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_enable_checkout_sticky_progress_bar' ),
						'type'                  => 'checkbox',
						'custom_attributes'     => array(
							'data-conditional-id'    => 'fc_checkout_layout,fc_enable_checkout_progress_bar',
							'data-conditional-value' => 'multi-step,yes',
						),
						'autoload'              => false,
					),

					array(
						'title'                 => __( 'Progress bar style', 'fluid-checkout' ),
						'desc'                  => '',
						'desc_tip'              => __( 'Choose the style of the progress bar.', 'fluid-checkout' ),
						'id'                    => 'fc_checkout_progress_bar_style',
						'requires'              => 'pro',
						'type'                  => 'fc_select',
						'options'               => array(
							'bars'        => array( 'label' => __( 'Bars', 'fluid-checkout' ) ),
							'breadcrumbs' => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'Breadcrumbs', 'fluid-checkout' ), 'disabled' => true ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_checkout_progress_bar_style' ),
						'custom_attributes'     => array(
							'data-conditional-id'    => 'fc_checkout_layout,fc_enable_checkout_progress_bar',
							'data-conditional-value' => 'multi-step,yes',
						),
						'autoload'              => false,
					),

					array(
						'type' => 'sectionend',
						'id'   => 'fc_checkout_progress_bar_options',
					),



					array(
						'title' => __( 'Order summary', 'fluid-checkout' ),
						'type'  => 'title',
						'desc'  => '',
						'id'    => 'fc_checkout_order_summary_options',
					),

					array(
						'title'                 => __( 'Order summary', 'fluid-checkout' ),
						'desc'                  => __( 'Make the order summary stay visible while scrolling', 'fluid-checkout' ),
						'id'                    => 'fc_enable_checkout_sticky_order_summary',
						'type'                  => 'checkbox',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_enable_checkout_sticky_order_summary' ),
						'autoload'              => false,
					),
					array(
						'title'                 => __( 'Order totals', 'fluid-checkout' ),
						'desc'                  => __( 'Highlight the order totals row in the order summary table', 'fluid-checkout' ),
						'desc_tip'              => __( 'Most useful when the order summary section does not have a highlighted background color. Might also apply to the Cart, Order Received and View Order pages when using Fluid Checkout PRO.', 'fluid-checkout' ),
						'id'                    => 'fc_show_order_totals_row_highlighted',
						'type'                  => 'checkbox',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_show_order_totals_row_highlighted' ),
						'autoload'              => false,
					),

					array(
						'title'                 => __( 'Background color', 'fluid-checkout' ),
						'desc'                  => '',
						'desc_tip'              => __( 'Choose a background color for the order summary section.', 'fluid-checkout' ) . '<br>' . __( 'HTML color value. ie: #f3f3f3', 'fluid-checkout' ),
						'id'                    => 'fc_checkout_order_review_highlight_color',
						'type'                  => 'color',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_checkout_order_review_highlight_color' ),
						'autoload'              => false,
					),

					array(
						'title'                 => __( 'Action link', 'fluid-checkout' ),
						'desc'                  => '',
						'desc_tip'              => __( 'Action link on the order summary at checkout.', 'fluid-checkout' ),
						'id'                    => 'fc_pro_checkout_edit_cart_replace_edit_cart_link',
						'requires'              => 'pro',
						'type'                  => 'fc_select',
						'options'               => array(
							'edit_cart_link'   => array( 'label' => __( 'Edit cart link', 'fluid-checkout' ) ),
							'cart_items_count' => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'Cart items count', 'fluid-checkout' ), 'disabled' => true ),
							'shop_link'        => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'Link to shop page', 'fluid-checkout' ), 'disabled' => true ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_pro_checkout_edit_cart_replace_edit_cart_link' ),
						'autoload'              => false,
					),

					array(
						'title'                 => __( 'Mobile order summary', 'fluid-checkout' ),
						'desc'                  => '',
						'desc_tip'              => __( 'Position for the extra order summary section on mobile.', 'fluid-checkout' ) .
												'<br>' . __( 'The option <em>"On the site header"</em> only applies when using the distraction-free header.', 'fluid-checkout' ) .
												'<br>' . __( 'When using the <em>"1 column"</em> checkout layout this option is always set to <em>"Before checkout steps"</em> and also applies to desktop view.', 'fluid-checkout' ),
						'id'                    => 'fc_pro_checkout_order_summary_position_mobile',
						'requires'              => 'pro',
						'type'                  => 'fc_select',
						'options'               => array(
							'hidden'                => array( 'label' => __( 'Hidden', 'fluid-checkout' ) ),
							'site_header'           => array( 'label' => __( 'On the site header (requires distraction-free header)', 'fluid-checkout' ) ),
							'before_checkout_steps' => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'Before checkout steps', 'fluid-checkout' ), 'disabled' => true ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_pro_checkout_order_summary_position_mobile' ),
						'autoload'              => false,
					),
					array(
						'title'                 => __( 'Mobile initial state', 'fluid-checkout' ),
						'desc'                  => '',
						'desc_tip'              => __( 'Initial state for the expansible order summary section on mobile.', 'fluid-checkout' ) .
												'<br>' . __( 'We recommend setting it as <em>expanded</em> for the following countries due to regulatory requirements: <strong>Germany</strong>, <strong>Austria</strong>, <strong>Switzerland</strong>, <strong>Netherlands</strong>, <strong>Poland</strong>, <strong>Belgium</strong> and <strong>France</strong>.', 'fluid-checkout' ),
						'id'                    => 'fc_pro_checkout_order_summary_collapsible_initial_state',
						'type'                  => 'fc_select',
						'options'               => array(
							'collapsed' => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'Collapsed', 'fluid-checkout' ) ),
							'expanded'  => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'Expanded', 'fluid-checkout' ) ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_pro_checkout_order_summary_collapsible_initial_state' ),
						'custom_attributes'     => array(
							'data-conditional-id'    => 'fc_pro_checkout_order_summary_position_mobile',
							'data-conditional-value' => 'before_checkout_steps',
						),
						'autoload'              => false,
						'disabled'              => true,
						'requires'              => 'pro',
					),

					array(
						'type' => 'sectionend',
						'id'   => 'fc_checkout_order_summary_options',
					),



					array(
						'title' => __( 'Cart items', 'fluid-checkout' ),
						'type'  => 'title',
						'desc'  => '',
						'id'    => 'fc_checkout_cart_items_options',
						'docs'  => FluidCheckout_Admin::instance()->get_documentation_icon_html( 'https://fluidcheckout.com/docs/feature-checkout-edit-cart/' ),
						'promo' => FluidCheckout_Admin::instance()->get_pro_feature_badge_html( 'edit-cart' ),
					),

					array(
						'title'                 => __( 'Cart items', 'fluid-checkout' ),
						'desc'                  => __( 'Enable editing cart items at checkout', 'fluid-checkout' ),
						'desc_tip'              => __( 'Allow customers to change product quantities or remove items directly at the checkout page.', 'fluid-checkout' ),
						'id'                    => 'fc_pro_enable_checkout_edit_cart',
						'type'                  => 'checkbox',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_pro_enable_checkout_edit_cart' ),
						'autoload'              => false,
						'disabled'              => true,
						'requires'              => 'pro',
					),
					array(
						'title'                 => __( 'Cart item errors', 'fluid-checkout' ),
						'desc'                  => __( 'Hide cart items errors at the checkout page', 'fluid-checkout' ),
						'desc_tip'              => __( 'Do not display the cart items errors message at the top of the checkout page. When submitting the checkout form to complete the purchase, these error messages will always be displayed.', 'fluid-checkout' ),
						'id'                    => 'fc_pro_cart_items_error_messages_hide_at_checkout',
						'type'                  => 'checkbox',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_pro_cart_items_error_messages_hide_at_checkout' ),
						'custom_attributes' => array(
							'data-conditional-id'    => 'fc_pro_enable_checkout_edit_cart',
							'data-conditional-value' => 'yes',
						),
						'autoload'              => false,
						'disabled'              => true,
						'requires'              => 'pro',
					),

					array(
						'type' => 'sectionend',
						'id'   => 'fc_checkout_cart_items_options',
					),



					array(
						'title' => __( 'Coupon codes', 'fluid-checkout' ),
						'type'  => 'title',
						'desc'  => '',
						'id'    => 'fc_checkout_coupon_code_options',
					),

					array(
						'title'                 => __( 'Coupon codes', 'fluid-checkout' ),
						'desc'                  => __( 'Display the coupon codes section title', 'fluid-checkout' ),
						'desc_tip'              => __( 'Only applicable when coupon code is displayed as a separate section on the checkout or cart pages, and if use of coupon codes are enabled in the WooCommerce settings.', 'fluid-checkout' ),
						'id'                    => 'fc_display_coupon_code_section_title',
						'type'                  => 'checkbox',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_display_coupon_code_section_title' ),
						'autoload'              => false,
					),

					array(
						'title'                 => __( 'Coupon codes position', 'fluid-checkout' ),
						'desc'                  => '',
						'desc_tip'              => __( 'Select position where to display the coupon codes section on the checkout page.', 'fluid-checkout' ),
						'id'                    => 'fc_pro_checkout_coupon_codes_position',
						'requires'              => 'pro',
						'type'                  => 'fc_select',
						'options'               => array(
							'none'                       => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'Hidden', 'fluid-checkout' ), 'disabled' => true ),
							'before_checkout_steps'      => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'Before the checkout steps', 'fluid-checkout' ), 'disabled' => true ),
							'substep_before_payment'     => array( 'label' => __( 'As a substep before payment methods', 'fluid-checkout' ) ),
							'substep_after_payment'      => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'As a substep after payment methods', 'fluid-checkout' ), 'disabled' => true ),
							'inside_order_summary'       => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'Inside the order summary', 'fluid-checkout' ), 'disabled' => true ),
							'before_order_totals'        => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'Before the order totals', 'fluid-checkout' ), 'disabled' => true ),
							'after_order_totals'         => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'After the order totals', 'fluid-checkout' ), 'disabled' => true ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_pro_checkout_coupon_codes_position' ),
						'autoload'              => false,
					),

					array(
						'title'                 => __( 'Apply coupon button', 'fluid-checkout' ),
						'desc'                  => '',
						'desc_tip'              => __( 'Select style of the "apply coupon" button.', 'fluid-checkout' ),
						'id'                    => 'fc_pro_checkout_coupon_code_message_button_style',
						'type'                  => 'fc_select',
						'options'               => array(
							'button'          => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'Default button style', 'fluid-checkout' ) ),
							'add_link_button' => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( '"Add" link button', 'fluid-checkout' ) ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_pro_checkout_coupon_code_message_button_style' ),
						'custom_attributes'     => array(
							'data-conditional-id'    => 'fc_pro_checkout_coupon_codes_position',
							'data-conditional-value' => 'before_checkout_steps',
						),
						'autoload'              => false,
						'disabled'              => true,
						'requires'              => 'pro',
					),

					array(
						'type' => 'sectionend',
						'id'   => 'fc_checkout_coupon_code_options',
					),



					array(
						'title' => __( 'Place order', 'fluid-checkout' ),
						'type'  => 'title',
						'desc'  => '',
						'id'    => 'fc_checkout_place_order_options',
					),

					array(
						'title'                 => __( 'Place order', 'fluid-checkout' ),
						'desc'                  => '',
						'desc_tip'              => __( 'Define the position to display "Place order" and terms checkbox section.', 'fluid-checkout' ) . ' ' . __( 'Some options might not be compatible with some plugins and themes.', 'fluid-checkout' ),
						'id'                    => 'fc_checkout_place_order_position',
						'type'                  => 'select',
						'options'               => array(
							'below_payment_section'          => __( 'Below the payment section', 'fluid-checkout' ),
							'below_order_summary'            => __( 'Below the order summary', 'fluid-checkout' ),
							'both_payment_and_order_summary' => __( 'Both below the payment section and the order summary', 'fluid-checkout' ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_checkout_place_order_position' ),
						'autoload'              => false,
					),

					array(
						'type' => 'sectionend',
						'id'   => 'fc_checkout_place_order_options',
					),



					array(
						'title' => __( 'Checkout fields', 'fluid-checkout' ),
						'type'  => 'title',
						'desc'  => '',
						'id'    => 'fc_checkout_fields_options',
					),

					array(
						'title'                 => __( 'Optional fields', 'fluid-checkout' ),
						'desc'                  => __( 'Hide optional fields behind a link button', 'fluid-checkout' ),
						'desc_tip'              => __( 'It is recommended to keep this option checked to reduce the number of open input fields, <a href="https://baymard.com/blog/checkout-flow-average-form-fields#1-address-line-2--company-name-can-safely-be-collapsed-behind-a-link" target="_blank">read the research</a>.', 'fluid-checkout' ),
						'id'                    => 'fc_enable_checkout_hide_optional_fields',
						'type'                  => 'checkbox',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_enable_checkout_hide_optional_fields' ),
						'autoload'              => false,
					),
					array(
						'title'                 => __( 'Address line 2', 'fluid-checkout' ),
						'desc'                  => __( 'Do not hide "Address line 2" fields behind a link button', 'fluid-checkout' ),
						'desc_tip'              => __( 'Recommended only when most customers actually need the "Address line 2" field, or when getting the right shipping address is crucial (ie. if delivering food and other perishable products).', 'fluid-checkout' ),
						'id'                    => 'fc_hide_optional_fields_skip_address_2',
						'type'                  => 'checkbox',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_hide_optional_fields_skip_address_2' ),
						'custom_attributes' => array(
							'data-conditional-id'    => 'fc_enable_checkout_hide_optional_fields',
							'data-conditional-value' => 'yes',
						),
						'autoload'              => false,
					),

					array(
						'title'                 => __( 'Billing address', 'fluid-checkout' ),
						'desc'                  => '',
						'desc_tip'          => __( 'Select position where to display the billing address section on the checkout page.', 'fluid-checkout' ) . ' ' . FluidCheckout_Admin::instance()->get_documentation_link_html( 'https://fluidcheckout.com/docs/feature-billing-address-positions/' ),
						'id'                    => 'fc_pro_checkout_billing_address_position',
						'requires'              => 'pro',
						'type'                  => 'fc_select',
						'options'               => array(
							'step_before_shipping'       => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'As a step before shipping', 'fluid-checkout' ), 'disabled' => true ),
							'substep_before_shipping'    => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'As a sub-step before the shipping address section', 'fluid-checkout' ), 'disabled' => true ),
							'substep_after_shipping'     => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'As a sub-step after the shipping address section', 'fluid-checkout' ), 'disabled' => true ),
							'step_after_shipping'        => array( 'label' => __( 'As a step after shipping', 'fluid-checkout' ) ),
							'substep_before_payment'     => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'As a sub-step before the payment section', 'fluid-checkout' ), 'disabled' => true ),
							'force_single_address'       => array( 'label' => FluidCheckout_Admin::instance()->get_pro_feature_option_html( true ) . __( 'Force billing and shipping addresses to the same (single section)', 'fluid-checkout' ), 'disabled' => true ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_pro_checkout_billing_address_position' ),
						'autoload'              => false,
					),

					array(
						'desc'                  => __( 'Checkbox for "Same as shipping/billing address" checked by default', 'fluid-checkout' ),
						'desc_tip'              => __( 'The checkbox "Same as shiping address" will start as checked by default when the shipping address section is displayed first. <br>The checkbox "Same as billing address" will start as checked by default when the billing address section is displayed first. <br> It is recommended to leave this option checked as to significantly reduce the number of open input fields at checkout, <a href="https://baymard.com/blog/checkout-flow-average-form-fields#3-default-billing--shipping-and-hide-the-fields-entirely" target="_blank">read the research</a>.', 'fluid-checkout' ),
						'id'                    => 'fc_default_to_billing_same_as_shipping',
						'type'                  => 'checkbox',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_default_to_billing_same_as_shipping' ),
						'autoload'              => false,
					),

					array(
						'desc'                  => __( 'Highlight the billing address section in the checkout form', 'fluid-checkout' ),
						'id'                    => 'fc_show_billing_section_highlighted',
						'type'                  => 'checkbox',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_show_billing_section_highlighted' ),
						'autoload'              => false,
					),

					array(
						'title'                 => __( 'Shipping address', 'fluid-checkout' ),
						'desc'                  => __( 'Highlight the shipping address section in the checkout form', 'fluid-checkout' ),
						'id'                    => 'fc_show_shipping_section_highlighted',
						'type'                  => 'checkbox',
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_show_shipping_section_highlighted' ),
						'autoload'              => false,
					),

					array(
						'title'                 => __( 'Shipping methods', 'fluid-checkout' ),
						'desc'                  => __( 'This setting is shared between the Checkout and Local pickup sections. On the Local pickup section, it also decides whether the Ship/Pickup selector shows inside the shipping method section (before the address) or as a separate section (after).', 'fluid-checkout' ),
						'desc_tip'              => __( 'Choose in which position to display the shipping methods section.', 'fluid-checkout' ),
						'id'                    => 'fc_shipping_methods_substep_position',
						'type'                  => 'select',
						'custom_attributes'     => array(
							'data-fc-settings-sync-group' => 'fc_shipping_methods_substep_position',
						),
						'options'               => array(
							'before_shipping_address' => __( 'Before shipping address', 'fluid-checkout' ),
							'after_shipping_address'  => __( 'After shipping address', 'fluid-checkout' ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_shipping_methods_substep_position' ),
						'autoload'              => false,
					),

					array(
						'title'                 => __( 'Company name field for shipping address', 'fluid-checkout' ),
						'desc_tip'              => __( 'Change visibility for the company name field for the shipping address section on the checkout form.', 'fluid-checkout' ),
						'id'                    => 'fc_shipping_company_field_visibility',
						'type'                  => 'select',
						'options'               => array(
							'no'       => __( 'Hidden (remove field)', 'fluid-checkout' ),
							'optional' => __( 'Optional', 'fluid-checkout' ),
							'required' => __( 'Required', 'fluid-checkout' ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'fc_shipping_company_field_visibility' ),
						'autoload'              => false,
					),

					array(
						'title'                 => __( 'Company name field for billing address', 'fluid-checkout' ),
						'desc'                  => '',
						'desc_tip'              => __( 'Change visibility for the company name field for the billing address section on the checkout form.', 'fluid-checkout' ) . ' ' . __( 'If field is set as "optional", which is the default visibility state, no changes will be applied to let other plugins apply any changes they need.', 'fluid-checkout' ),
						'id'                    => 'woocommerce_checkout_company_field',
						'type'                  => 'select',
						'options'               => array(
							'hidden'   => __( 'Hidden (remove field)', 'fluid-checkout' ),
							'optional' => __( 'Optional', 'fluid-checkout' ),
							'required' => __( 'Required', 'fluid-checkout' ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'woocommerce_checkout_company_field' ),
						'autoload'              => false,
					),

					array(
						'title'                 => __( 'Order notes', 'fluid-checkout' ),
						'desc'                  => '',
						'desc_tip'              => __( 'Define the visibility of the additional order notes field.', 'fluid-checkout' ),
						'id'                    => 'woocommerce_enable_order_comments',
						'type'                  => 'select',
						'options'               => array(
							'no'  => __( 'Hidden', 'fluid-checkout' ),
							'yes' => __( 'Optional', 'fluid-checkout' ),
						),
						'default'               => FluidCheckout_Settings::instance()->get_option_default( 'woocommerce_enable_order_comments' ),
						'autoload'              => false,
					),

					array(
						'type' => 'sectionend',
						'id'   => 'fc_checkout_fields_options',
					),

				)
			);

			// Maybe add Split + 1 column sidebar notice
			$settings = self::maybe_add_split_one_column_sidebar_notice_field( $settings );

			// Maybe adjust coupon codes settings when WooCommerce coupons are disabled
			$settings = self::maybe_adjust_coupon_codes_checkout_settings_when_wc_disabled( $settings );
		}

		return $settings;
	}



	/**
	 * Whether to show the admin notice for Split design with 1 column layout and empty sidebars.
	 */
	public static function should_show_split_one_column_sidebar_admin_notice() {
		// Bail if PRO checkout layout is not available
		if ( ! class_exists( 'FluidCheckout_PRO_CheckoutLayout' ) ) { return true; }

		$checkout_layout = FluidCheckout_PRO_CheckoutLayout::instance();

		// Bail if checkout trust badge widget areas are not enabled
		if ( 'yes' !== FluidCheckout_Settings::instance()->get_option( 'fc_enable_checkout_widget_areas' ) ) { return true; }

		// Bail if checkout sidebar has no widgets
		if ( ! $checkout_layout->has_split_one_column_sidebar_widgets() ) { return true; }

		// Maybe check cart sidebar widgets when cart page feature is enabled
		if ( class_exists( 'FluidCheckout_PRO_CartPage' ) && FluidCheckout_PRO_CartPage::instance()->is_feature_enabled() ) {
			// Bail if cart trust badge widget areas are not enabled
			if ( 'yes' !== FluidCheckout_Settings::instance()->get_option( 'fc_pro_enable_cart_widget_areas' ) ) { return true; }

			// Bail if cart sidebar has no widgets
			if ( ! $checkout_layout->has_split_one_column_cart_sidebar_widgets() ) { return true; }
		}

		// Bail if thank you trust badge widget areas are not enabled
		if ( 'yes' !== FluidCheckout_Settings::instance()->get_option( 'fc_pro_enable_order_received_widget_areas' ) ) { return true; }

		// Bail if thank you sidebar has no widgets
		if ( ! $checkout_layout->has_split_one_column_order_received_sidebar_widgets() ) { return true; }

		return false;
	}



	/**
	 * Get the admin notice field for Split design with 1 column layout and empty sidebars.
	 */
	public static function get_split_one_column_sidebar_notice_field() {
		$trust_badges_url = class_exists( 'FluidCheckout_Admin_Settings_Page' ) ? FluidCheckout_Admin_Settings_Page::instance()->get_settings_url( 'trust_symbols' ) : '';

		return array(
			'type'              => 'fc_paragraph',
			'desc'              => sprintf(
				/* translators: 1: URL to the Trust badges settings page. 2: URL to the WordPress Widgets screen. */
				__( 'Split template with 1 column layout shows without the secondary column unless a widget is added to the sidebar. Enable <a href="%1$s" data-fc-settings-nav-link="trust_symbols">trust badges</a> and add widgets from <a href="%2$s">Appearance > Widgets</a>.', 'fluid-checkout' ),
				esc_url( $trust_badges_url ),
				esc_url( admin_url( 'widgets.php' ) )
			),
			'id'                => 'fc_design_template_split_one_column_sidebar_notice',
			'row_class'         => 'fc-design-template-split-one-column-sidebar-notice',
			'custom_attributes' => array(
				'data-conditional-id'    => 'fc_design_template,fc_checkout_column_layout',
				'data-conditional-value' => 'split,one_column',
			),
		);
	}



	/**
	 * Maybe add the Split + 1 column sidebar notice after the design template field.
	 *
	 * @param   array  $settings  Checkout settings fields.
	 */
	public static function maybe_add_split_one_column_sidebar_notice_field( $settings ) {
		// Bail if the notice should not show
		if ( ! self::should_show_split_one_column_sidebar_admin_notice() ) { return $settings; }

		$notice        = self::get_split_one_column_sidebar_notice_field();
		$new_settings  = array();
		$notice_inserted = false;

		// Insert notice after the design template field
		foreach ( $settings as $setting ) {
			$new_settings[] = $setting;

			// Maybe insert the notice after the design template field
			if ( is_array( $setting ) && array_key_exists( 'id', $setting ) && 'fc_design_template' === $setting[ 'id' ] ) {
				$new_settings[] = $notice;
				$notice_inserted = true;
			}
		}

		// Bail if design template field was not found
		if ( ! $notice_inserted ) { return $settings; }

		return $new_settings;
	}



	/**
	 * Get the admin notice shown when WooCommerce coupons are disabled.
	 *
	 * @param   string  $page_context  Page where the notice is displayed. Accepts `checkout` or `cart`.
	 */
	public static function get_wc_coupons_disabled_notice_field( $page_context = 'checkout' ) {
		$settings_url = esc_url( admin_url( 'admin.php?page=wc-settings&tab=general' ) );

		if ( 'cart' === $page_context ) {
			$desc = sprintf(
				/* translators: %s: URL to the WooCommerce general settings page. */
				__( 'Coupon codes are disabled in WooCommerce. The coupon section will not appear on the cart page until coupons are enabled. <a href="%s">Enable coupons in WooCommerce settings</a>.', 'fluid-checkout' ),
				$settings_url
			);
		}
		else {
			$desc = sprintf(
				/* translators: %s: URL to the WooCommerce general settings page. */
				__( 'Coupon codes are disabled in WooCommerce. The coupon section will not appear on the checkout page until coupons are enabled. <a href="%s">Enable coupons in WooCommerce settings</a>.', 'fluid-checkout' ),
				$settings_url
			);
		}

		return array(
			'type' => 'fc_paragraph',
			'desc' => $desc,
			'id'   => 'fc_' . $page_context . '_coupon_codes_wc_disabled_notice',
		);
	}



	/**
	 * Maybe insert a notice and disable coupon codes settings when WooCommerce coupons are disabled.
	 *
	 * @param   array  $settings  Checkout settings fields.
	 */
	public static function maybe_adjust_coupon_codes_checkout_settings_when_wc_disabled( $settings ) {
		// Bail if WooCommerce coupons are enabled
		if ( wc_coupons_enabled() ) { return $settings; }

		$notice = self::get_wc_coupons_disabled_notice_field( 'checkout' );

		// Insert notice after the coupon codes section title
		$new_settings = array();
		foreach ( $settings as $setting ) {
			$new_settings[] = $setting;

			// Skip settings that are not the coupon codes section title
			if ( ! is_array( $setting ) || ! array_key_exists( 'id', $setting ) || ! array_key_exists( 'type', $setting ) ) { continue; }
			if ( 'fc_checkout_coupon_code_options' !== $setting[ 'id' ] || 'title' !== $setting[ 'type' ] ) { continue; }

			// Add notice after the section title
			$new_settings[] = $notice;
		}

		$settings = $new_settings;

		$coupon_codes_option_ids = array(
			'fc_display_coupon_code_section_title',
			'fc_pro_checkout_coupon_codes_position',
			'fc_pro_checkout_coupon_code_message_button_style',
		);

		foreach ( $coupon_codes_option_ids as $option_id ) {
			$settings = FluidCheckout_Settings::instance()->disable_settings_field( $settings, $option_id );
		}

		return $settings;
	}

}

FluidCheckout_Settings_Checkout::hooks();
