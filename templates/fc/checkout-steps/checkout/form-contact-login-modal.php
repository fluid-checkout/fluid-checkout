<?php
/**
 * Checkout contact login substep
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/checkout/form-contact-login-modal.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see     https://docs.woocommerce.com/document/template-structure/
 * @package fluid-checkout
 * @version 5.0.2
 */

defined( 'ABSPATH' ) || exit;
?>

<?php // CHANGE: Add section with class `woocommerce` as many themes require the login form to be inside the WooCommerce section element to properly style the form ?>
<section class="fc-login-form__wrapper woocommerce <?php
	/**
	 * Filters the CSS class for the login form wrapper.
	 *
	 * @since 4.1.0
	 *
	 * @param string $classes CSS classes. Default empty string.
	 */
	echo esc_attr( apply_filters( 'fc_login_form_wrapper_class', '' ) );
?>">
	<div class="fc-login-form <?php
		/**
		 * Filters the CSS class for the login form.
		 *
		 * @since 4.1.0
		 *
		 * @param string $classes CSS classes. Default empty string.
		 */
		echo esc_attr( apply_filters( 'fc_login_form_class', '' ) );
	?>" data-flyout data-flyout-modal data-autofocus data-flyout-checkout-login>
		<div class="fc-login-form__inner <?php
			/**
			 * Filters the CSS class for the login form inner.
			 *
			 * @since 4.1.0
			 *
			 * @param string $classes CSS classes. Default empty string.
			 */
			echo esc_attr( apply_filters( 'fc_login_form_inner_class', '' ) );
		?>" data-flyout-content>

			<div class="fc-login-form__close-wrapper">
				<a href="#close" class="button--flyout-close" data-flyout-close aria-label="<?php echo esc_html( _x( 'Close', 'Close button aria-label', 'fluid-checkout' ) ); ?>"></a>
			</div>

			<h2 class="fc-login-form__title" id="fc-login-form__title"><?php
				/**
				 * Filters the title of the checkout login modal.
				 *
				 * @since 2.0.5
				 *
				 * @param string $title Title text.
				 */
				echo esc_html( apply_filters( 'fc_checkout_login_modal_title', __( 'Log in to your account', 'fluid-checkout' ) ) );
			?></h2>

			<?php woocommerce_login_form( array( 'redirect' => wc_get_checkout_url() ) ); ?>

		</div>
	</div>
</section>
