<?php
/**
 * Review order table
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/checkout/review-order.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 11.4.0
 * @fc-version 5.0.2
 */

defined( 'ABSPATH' ) || exit;
?>
<?php // CHANGE: Add filter to add additional classes to the review order table ?>
<table class="shop_table woocommerce-checkout-review-order-table <?php
	/**
	 * Filters extra CSS classes on the checkout order review table.
	 *
	 * @since 2.1.0
	 *
	 * @param string $classes CSS classes. Default empty string.
	 */
	echo esc_attr( apply_filters( 'fc_pro_checkout_review_order_table_classes', '' ) );
?>">
	<thead>
		<?php // CHANGE: Hide the table header visually while still allowing screen readers to see it ?>
		<tr class="screen-reader-text">
			<th class="product-name"><?php esc_html_e( 'Product', 'woocommerce' ); ?></th>
			<th class="product-total"><?php esc_html_e( 'Subtotal', 'woocommerce' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php
		do_action( 'woocommerce_review_order_before_cart_contents' );

		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
			$_product = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key );

			// Change: Get product ID from the cart item
			$product_id = apply_filters( 'woocommerce_cart_item_product_id', $cart_item['product_id'], $cart_item, $cart_item_key );

			/**
			 * Filter whether this cart item is visible in the checkout review order table.
			 *
			 * @since 2.1.0
			 * @param bool   $visible       Whether the cart item is visible. Default true.
			 * @param array  $cart_item     The cart item data.
			 * @param string $cart_item_key The cart item key.
			 */
			$visible = apply_filters( 'woocommerce_checkout_cart_item_visible', true, $cart_item, $cart_item_key );

			if ( $_product instanceof WC_Product && $_product->exists() && $cart_item['quantity'] > 0 && $visible ) {
				// CHANGE: Keep cart item name filters for plugin compatibility; default markup is output via fc_order_summary_cart_item_details hooks
				$cart_item_name = FluidCheckout_Steps::instance()->get_cart_item_product_name( $cart_item, $_product );
				/**
				 * This filter is documented in woocommerce/templates/cart/cart.php.
				 *
				 * @since 2.1.0
				 */
				$product_name = apply_filters( 'woocommerce_cart_item_name', $cart_item_name, $cart_item, $cart_item_key );
				// CHANGE: Remove wp_kses_post product name, checkout_cart_item_quantity, and wc_get_formatted_cart_item_data output
				// CHANGE: END - Keep cart item name filters for plugin compatibility; default markup is output via fc_order_summary_cart_item_details hooks
				?>
				<?php // CHANGE: Replace default review order product row with FC order summary layout ?>
				<tr class="<?php echo esc_attr( apply_filters( 'woocommerce_cart_item_class', 'cart_item cart-item', $cart_item, $cart_item_key ) ); ?>" data-cart_item_key="<?php echo esc_attr( $cart_item_key ); ?>" data-product_id="<?php echo esc_attr( $product_id ); ?>">
					<td colspan="2" role="none">
						<div class="product-name" role="cell">

							<?php echo apply_filters( 'woocommerce_cart_item_thumbnail', $_product->get_image(), $cart_item, $cart_item_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

							<div class="product-details">
								<?php
									/**
									 * Fires inside each order summary cart item, where the product details are rendered.
									 *
									 * @since 2.1.0
									 *
									 * @param array      $cart_item     Cart item data.
									 * @param string     $cart_item_key Cart item key.
									 * @param WC_Product $_product      Product object.
									 */
									do_action( 'fc_order_summary_cart_item_details', $cart_item, $cart_item_key, $_product );
								?>
								<?php
								/**
								 * Fires after the cart item data is rendered in the checkout review order table.
								 *
								 * @since 11.4.0
								 * @param array  $cart_item     The cart item data.
								 * @param string $cart_item_key The cart item key.
								 */
								do_action( 'woocommerce_checkout_after_cart_item_meta', $cart_item, $cart_item_key );
								?>
							<?php // CHANGE: Continue FC order summary product row markup after cart item meta hook ?>
							</div>

						</div>
						<div class="product-total" role="cell">
							<?php // CHANGE: Add hook for before the cart item product totals ?>
							<?php
								/**
								 * Fires before the line total of an order summary cart item.
								 *
								 * @since 3.0.5
								 *
								 * @param array      $cart_item     Cart item data.
								 * @param string     $cart_item_key Cart item key.
								 * @param WC_Product $_product      Product object.
								 */
								do_action( 'fc_order_summary_cart_item_totals_before', $cart_item, $cart_item_key, $_product );
							?>

							<?php echo apply_filters( 'woocommerce_cart_item_subtotal', WC()->cart->get_product_subtotal( $_product, $cart_item['quantity'] ), $cart_item, $cart_item_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

							<?php // CHANGE: Add hook for after the cart item product totals ?>
							<?php
								/**
								 * Fires after the line total of an order summary cart item.
								 *
								 * @since 3.0.5
								 *
								 * @param array      $cart_item     Cart item data.
								 * @param string     $cart_item_key Cart item key.
								 * @param WC_Product $_product      Product object.
								 */
								do_action( 'fc_order_summary_cart_item_totals_after', $cart_item, $cart_item_key, $_product );
							?>
						</div>
					</td>
					<?php // CHANGE: END - Replace default review order product row with FC order summary layout ?>
				</tr>
				<?php
			}
		}

		do_action( 'woocommerce_review_order_after_cart_contents' );
		?>
	</tbody>
	<tfoot>

		<tr class="cart-subtotal">
			<th><?php esc_html_e( 'Subtotal', 'woocommerce' ); ?></th>
			<td><?php wc_cart_totals_subtotal_html(); ?></td>
		</tr>

		<?php foreach ( WC()->cart->get_coupons() as $code => $coupon ) : ?>
			<tr class="cart-discount coupon-<?php echo esc_attr( sanitize_title( $code ) ); ?>">
				<th><?php wc_cart_totals_coupon_label( $coupon ); ?></th>
				<td><?php wc_cart_totals_coupon_html( $coupon ); ?></td>
			</tr>
		<?php endforeach; ?>

		<?php // CHANGE: Add action after the coupon codes row ?>
		<?php
			/**
			 * Fires after the coupon code row in the checkout order review.
			 *
			 * @since 2.0.5
			 */
			do_action( 'fc_pro_checkout_review_order_after_coupon_code' );
		?>

		<?php if ( WC()->cart->needs_shipping() && WC()->cart->show_shipping() ) : ?>

			<?php do_action( 'woocommerce_review_order_before_shipping' ); ?>

			<?php // CHANGE: Replaced cart totals shipping markup with an action hook to allow for customizations ?>
			<?php // CHANGE: Removed wc_cart_totals_shipping_html() call ?>
			<?php
				/**
				 * Fires where the chosen shipping method is rendered in the order review.
				 *
				 * @since 1.2.0
				 */
				do_action( 'fc_review_order_shipping' );
			?>

			<?php do_action( 'woocommerce_review_order_after_shipping' ); ?>

		<?php endif; ?>

		<?php foreach ( WC()->cart->get_fees() as $fee ) : ?>
			<tr class="fee">
				<th><?php echo esc_html( $fee->name ); ?></th>
				<td><?php wc_cart_totals_fee_html( $fee ); ?></td>
			</tr>
		<?php endforeach; ?>

		<?php if ( wc_tax_enabled() && ! WC()->cart->display_prices_including_tax() ) : ?>
			<?php if ( 'itemized' === get_option( 'woocommerce_tax_total_display' ) ) : ?>
				<?php foreach ( WC()->cart->get_tax_totals() as $code => $tax ) : // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited ?>
					<tr class="tax-rate tax-rate-<?php echo esc_attr( sanitize_title( $code ) ); ?>">
						<th><?php echo esc_html( $tax->label ); ?></th>
						<td><?php echo wp_kses_post( $tax->formatted_amount ); ?></td>
					</tr>
				<?php endforeach; ?>
			<?php else : ?>
				<tr class="tax-total">
					<th><?php echo esc_html( WC()->countries->tax_or_vat() ); ?></th>
					<td><?php wc_cart_totals_taxes_total_html(); ?></td>
				</tr>
			<?php endif; ?>
		<?php endif; ?>

		<?php do_action( 'woocommerce_review_order_before_order_total' ); ?>

		<tr class="order-total">
			<th><?php esc_html_e( 'Total', 'woocommerce' ); ?></th>
			<td><?php wc_cart_totals_order_total_html(); ?></td>
		</tr>

		<?php do_action( 'woocommerce_review_order_after_order_total' ); ?>

	</tfoot>
</table>
