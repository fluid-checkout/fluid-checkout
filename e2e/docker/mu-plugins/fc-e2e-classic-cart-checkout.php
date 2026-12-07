<?php
/**
 * Plugin Name: FC e2e classic cart and checkout
 * Description: Keep the classic shortcode cart and checkout so Fluid Checkout can enhance them. Block themes otherwise load the Cart and Checkout blocks.
 *
 * @package fluid-checkout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Skip the WooCommerce block templates for cart and checkout.
 *
 * @param   bool    $has_template   Whether WooCommerce has a block template.
 * @param   string  $template_name  Template name.
 */
function fc_e2e_skip_block_cart_checkout_templates( $has_template, $template_name ) {
	if ( 'cart' === $template_name || 'checkout' === $template_name ) {
		return false;
	}

	return $has_template;
}
add_filter( 'woocommerce_has_block_template', 'fc_e2e_skip_block_cart_checkout_templates', 10, 2 );
