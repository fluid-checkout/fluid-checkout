<?php
/**
 * Idempotent seed for the FC e2e stack (WP-CLI: scripts/seed.sh).
 *
 * Base: the Northveld apparel demo store (fluid-checkout-plans: apparel_demo_shop_northline_brand.plan.md):
 *   brand/site title, categories, global attributes Size (XS-XL) and Color (Ink, Mist, Stone, Slate, Forest),
 *   the 30-product variable catalog (+ prices), Europe shipping (5.90, free from 100), EUR.
 * On top (test-only cases Northveld does not have; SKUs FC-E2E-*): simple/sale/virtual products, a variable product with
 *   an "Any Size" variation, a variable product with a custom-attribute "Any Material" variation, customers,
 *   a shop manager, and orders in processing / completed / on-hold / pending / guest plus an admin-created order.
 * Every re-run skips what exists (SKU, email, option flags). No product images (the Northveld asset pack is not needed for tests).
 */
$customer_password = getenv( 'CUSTOMER_PASSWORD' ) ?: wp_generate_password( 20 );

// --- Store settings (Northveld: EUR, kg/cm; Austria/Vienna kept as the shop base) ---
update_option( 'blogname', 'Northveld' );
update_option( 'blogdescription', 'Everyday layers. Built to move.' );
update_option( 'woocommerce_store_address', 'Mariahilfer Strasse 1' );
update_option( 'woocommerce_store_city', 'Vienna' );
update_option( 'woocommerce_store_postcode', '1060' );
update_option( 'woocommerce_default_country', 'AT' );
update_option( 'woocommerce_currency', 'EUR' );
update_option( 'woocommerce_weight_unit', 'kg' );
update_option( 'woocommerce_dimension_unit', 'cm' );
update_option( 'woocommerce_calc_taxes', 'no' );
update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );
update_option( 'woocommerce_enable_guest_checkout', 'yes' );
update_option( 'woocommerce_enable_checkout_login_reminder', 'yes' );
update_option( 'woocommerce_allow_tracking', 'no' );
// Northveld's demo store notice stays off in tests: a fixed bottom bar can cover buttons in browser tests.
update_option( 'woocommerce_demo_store', 'no' );
update_option( 'woocommerce_demo_store_notice', 'This is a Fluid Checkout demo store. Orders placed here will not be fulfilled.' );

// Offline gateways (admin-created orders can use any of them).
foreach ( array( 'bacs', 'cheque', 'cod' ) as $gw ) {
	$opt = get_option( "woocommerce_{$gw}_settings", array() );
	$opt['enabled'] = 'yes';
	update_option( "woocommerce_{$gw}_settings", $opt );
}

// --- Shipping: Europe zone, Standard 5.90, free shipping from 100 (Northveld) ---
$zone_id = (int) get_option( 'fc_e2e_zone_id' );
if ( ! $zone_id || ! WC_Shipping_Zones::get_zone( $zone_id ) ) {
	$zone = new WC_Shipping_Zone();
	$zone->set_zone_name( 'Europe' );
	$zone->add_location( 'EU', 'continent' );
	$zone->save();
	$iid = $zone->add_shipping_method( 'flat_rate' );
	update_option( "woocommerce_flat_rate_{$iid}_settings", array( 'title' => 'Standard', 'cost' => '5.90', 'tax_status' => 'none', 'enabled' => 'yes' ) );
	$iid = $zone->add_shipping_method( 'free_shipping' );
	update_option( "woocommerce_free_shipping_{$iid}_settings", array( 'title' => 'Free shipping', 'requires' => 'min_amount', 'min_amount' => '100', 'enabled' => 'yes' ) );
	update_option( 'fc_e2e_zone_id', $zone->get_id() );
	WP_CLI::log( 'Shipping zone Europe created' );
}

// Cart and checkout stay the WooCommerce block pages. Fluid Checkout replaces those blocks.
// A previous seed may have written the classic shortcodes. Put the block content back.
if ( class_exists( 'WC_Install' ) ) {
	$block_pages = array(
		'cart'     => 'get_cart_block_content',
		'checkout' => 'get_checkout_block_content',
	);
	foreach ( $block_pages as $page => $method_name ) {
		$pid = wc_get_page_id( $page );
		if ( $pid <= 0 ) {
			continue;
		}
		$post = get_post( $pid );
		if ( ! $post || false === strpos( $post->post_content, '[woocommerce_' . $page . ']' ) ) {
			continue;
		}
		$method = new ReflectionMethod( 'WC_Install', $method_name );
		$method->setAccessible( true );
		wp_update_post( array(
			'ID'           => $pid,
			'post_content' => $method->invoke( null ),
		) );
		WP_CLI::log( "Restored the WooCommerce block {$page} page" );
	}
}
if ( ! get_page_by_path( 'home' ) ) {
	$home = wp_insert_post( array(
		'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Home', 'post_name' => 'home',
		'post_content' => "<!-- wp:heading {\"level\":1} -->\n<h1 class=\"wp-block-heading\">Northveld</h1>\n<!-- /wp:heading -->\n<!-- wp:paragraph -->\n<p>Everyday layers. Built to move.</p>\n<!-- /wp:paragraph -->\n<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button -->\n<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\" href=\"/shop/\">Shop now</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->",
	) );
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $home );
}

// --- Categories ---
$cat_ids = array();
foreach ( array( 'tops' => 'Tops', 'bottoms' => 'Bottoms', 'outerwear' => 'Outerwear', 'accessories' => 'Accessories', 'digital' => 'Digital' ) as $slug => $name ) {
	$t = term_exists( $slug, 'product_cat' );
	if ( ! $t ) { $t = wp_insert_term( $name, 'product_cat', array( 'slug' => $slug ) ); }
	$cat_ids[ $slug ] = (int) ( is_array( $t ) ? $t['term_id'] : $t );
}

// --- Global attributes: Size and Color (Northveld) ---
function fc_e2e_get_by_sku( $sku ) { $id = wc_get_product_id_by_sku( $sku ); return $id ? wc_get_product( $id ) : null; }
function fc_e2e_attr( $slug, $label, $terms ) {
	$id = wc_attribute_taxonomy_id_by_name( $slug );
	if ( ! $id ) {
		$id = wc_create_attribute( array( 'name' => $label, 'slug' => $slug, 'type' => 'select' ) );
		register_taxonomy( 'pa_' . $slug, 'product', array( 'hierarchical' => false ) );
	}
	if ( ! taxonomy_exists( 'pa_' . $slug ) ) { register_taxonomy( 'pa_' . $slug, 'product', array( 'hierarchical' => false ) ); }
	foreach ( $terms as $t ) { if ( ! term_exists( $t, 'pa_' . $slug ) ) { wp_insert_term( $t, 'pa_' . $slug ); } }
	return (int) $id;
}
function fc_e2e_term_ids( $tax, $names ) {
	return array_map( function( $n ) use ( $tax ) { return get_term_by( 'name', $n, $tax )->term_id; }, $names );
}
$size_all  = array( 'XS', 'S', 'M', 'L', 'XL' );
$color_all = array( 'Ink', 'Mist', 'Stone', 'Slate', 'Forest' );
$size_id  = fc_e2e_attr( 'size', 'Size', $size_all );
$color_id = fc_e2e_attr( 'color', 'Color', $color_all );

/**
 * Create a variable product with pa_color (and pa_size when $sizes is non-empty); one variation per combination.
 * $explicit: optional list of array( color|null, size|null, price ) created INSTEAD OF the full matrix; null = "Any"
 * (empty attribute value), used by the test-only product.
 */
function fc_e2e_variable( $sku, $name, $cat_id, $colors, $sizes, $price, $desc, $explicit = null ) {
	global $color_id, $size_id;
	if ( fc_e2e_get_by_sku( $sku ) ) { return false; }
	$p = new WC_Product_Variable();
	$p->set_name( $name ); $p->set_sku( $sku ); $p->set_category_ids( array( $cat_id ) );
	$p->set_short_description( $desc ); $p->set_catalog_visibility( 'visible' ); $p->set_status( 'publish' );
	$attrs = array();
	$a = new WC_Product_Attribute(); $a->set_id( $color_id ); $a->set_name( 'pa_color' );
	$a->set_options( fc_e2e_term_ids( 'pa_color', $colors ) ); $a->set_visible( true ); $a->set_variation( true ); $attrs[] = $a;
	if ( $sizes ) {
		$a = new WC_Product_Attribute(); $a->set_id( $size_id ); $a->set_name( 'pa_size' );
		$a->set_options( fc_e2e_term_ids( 'pa_size', $sizes ) ); $a->set_visible( true ); $a->set_variation( true ); $attrs[] = $a;
	}
	$p->set_attributes( $attrs );
	$p->update_meta_data( '_fc_e2e_seed', 1 );
	$p->save();
	$combos = array();
	if ( $explicit ) {
		$combos = $explicit;
	} else {
		foreach ( $colors as $c ) { foreach ( ( $sizes ?: array( null ) ) as $s ) { $combos[] = array( $c, $s, $price ); } }
	}
	foreach ( $combos as list( $c, $s, $vprice ) ) {
		$v = new WC_Product_Variation(); $v->set_parent_id( $p->get_id() );
		$attr = array( 'pa_color' => $c === null ? '' : sanitize_title( $c ) );
		if ( $sizes ) { $attr['pa_size'] = $s === null ? '' : sanitize_title( $s ); }
		$v->set_attributes( $attr );
		$v->set_regular_price( $vprice ); $v->set_manage_stock( true ); $v->set_stock_quantity( 100 );
		$v->set_sku( $sku . '-' . ( $c === null ? 'ANY' : strtoupper( $c ) ) . ( $sizes ? '-' . ( $s === null ? 'ANY' : strtoupper( $s ) ) : '' ) );
		$v->save();
	}
	WC_Product_Variable::sync( $p->get_id() );
	return $p->get_id();
}

// --- Northveld catalog: 30 variable products (name, category, colors, sizes, price) ---
$XL = $size_all; $SXL = array( 'S', 'M', 'L', 'XL' ); $NS = array();
$catalog = array(
	array( 'Everyday Crew', 'tops', array( 'Ink', 'Mist', 'Stone' ), $XL, 48 ),
	array( 'Soft Rib Tank', 'tops', array( 'Ink', 'Mist' ), $XL, 32 ),
	array( 'Relaxed Oxford Shirt', 'tops', array( 'Mist', 'Slate' ), $SXL, 68 ),
	array( 'Merino Longsleeve', 'tops', array( 'Ink', 'Forest' ), $XL, 78 ),
	array( 'Heavyweight Hoodie', 'tops', array( 'Ink', 'Mist' ), $XL, 88 ),
	array( 'Pocket Tee', 'tops', array( 'Ink', 'Stone', 'Mist' ), $XL, 38 ),
	array( 'Boxy Crop Tee', 'tops', array( 'Mist', 'Slate' ), $XL, 36 ),
	array( 'Ribbed Mock Neck', 'tops', array( 'Ink', 'Forest' ), $XL, 54 ),
	array( 'Linen Blend Shirt', 'tops', array( 'Stone', 'Mist' ), $SXL, 72 ),
	array( 'Quarter-Zip Fleece', 'tops', array( 'Slate', 'Ink' ), $SXL, 98 ),
	array( 'Straight Chino', 'bottoms', array( 'Ink', 'Mist', 'Slate' ), $SXL, 89 ),
	array( 'Wide Soft Trouser', 'bottoms', array( 'Stone', 'Ink' ), $XL, 92 ),
	array( 'Daily Short', 'bottoms', array( 'Ink', 'Mist' ), $SXL, 42 ),
	array( 'Daily Jogger', 'bottoms', array( 'Ink', 'Mist' ), $XL, 68 ),
	array( 'Slim Cord Pant', 'bottoms', array( 'Forest', 'Ink' ), $SXL, 94 ),
	array( 'Pleated Culotte', 'bottoms', array( 'Stone', 'Mist' ), $XL, 86 ),
	array( 'Tech Cargo Short', 'bottoms', array( 'Ink', 'Slate' ), $SXL, 48 ),
	array( 'Compact Field Jacket', 'outerwear', array( 'Ink', 'Forest' ), $SXL, 148 ),
	array( 'Softshell Overshirt', 'outerwear', array( 'Slate', 'Mist' ), $SXL, 118 ),
	array( 'Packable Rain Shell', 'outerwear', array( 'Ink', 'Slate' ), $SXL, 128 ),
	array( 'Quilted Liner Vest', 'outerwear', array( 'Ink', 'Mist' ), $SXL, 108 ),
	array( 'Wool Blend Coat', 'outerwear', array( 'Ink', 'Forest' ), $SXL, 198 ),
	array( 'Utility Anorak', 'outerwear', array( 'Slate', 'Mist' ), $SXL, 138 ),
	array( 'Lightweight Blazer', 'outerwear', array( 'Ink', 'Stone' ), $SXL, 158 ),
	array( 'Merino Beanie', 'accessories', array( 'Ink', 'Forest', 'Mist' ), $NS, 28 ),
	array( 'Everyday Tote', 'accessories', array( 'Ink', 'Stone' ), $NS, 36 ),
	array( 'Merino Scarf', 'accessories', array( 'Ink', 'Forest', 'Mist' ), $NS, 42 ),
	array( 'Daily Cap', 'accessories', array( 'Ink', 'Slate' ), $NS, 32 ),
	array( 'Crossbody Sling', 'accessories', array( 'Ink', 'Mist' ), $NS, 48 ),
	array( 'Crew Socks 3-Pack', 'accessories', array( 'Mist', 'Stone' ), $NS, 24 ),
);
$created = 0;
foreach ( $catalog as list( $name, $cat, $colors, $sizes, $price ) ) {
	$sku = 'NV-' . strtoupper( sanitize_title( $name ) );
	if ( fc_e2e_variable( $sku, $name, $cat_ids[ $cat ], $colors, $sizes, (string) $price, 'Northveld. Everyday layers. Built to move.' ) ) { $created++; }
}
if ( $created ) { WP_CLI::log( "Northveld catalog: $created products created" ); }

// --- Test-only products (Northveld has no simple, sale, virtual, "Any" or custom-attribute products) ---
$simple = array(
	array( 'FC-E2E-MUG', 'Northveld Mug', '12.50', '', false, 'accessories' ),
	array( 'FC-E2E-CAP', 'Northveld Cap (on sale)', '19.00', '15.00', false, 'accessories' ),
	array( 'FC-E2E-POSTER', 'Northveld Poster', '25.00', '', false, 'accessories' ),
	array( 'FC-E2E-EBOOK', 'Northveld Style Guide (eBook, virtual)', '9.00', '', true, 'digital' ),
);
foreach ( $simple as list( $sku, $name, $price, $sale, $virtual, $cat ) ) {
	if ( fc_e2e_get_by_sku( $sku ) ) { continue; }
	$p = new WC_Product_Simple();
	$p->set_name( $name ); $p->set_sku( $sku ); $p->set_regular_price( $price ); $p->set_category_ids( array( $cat_ids[ $cat ] ) );
	if ( $sale ) { $p->set_sale_price( $sale ); }
	$p->set_virtual( $virtual ); $p->set_manage_stock( true ); $p->set_stock_quantity( 100 );
	$p->update_meta_data( '_fc_e2e_seed', 1 ); $p->save();
	WP_CLI::log( "Product $sku #{$p->get_id()}" );
}

// Variable product with an "Any Size" variation: Ink / Any Size, Mist / S, Mist / M (global attributes Color + Size).
$id = fc_e2e_variable( 'FC-E2E-TSHIRT', 'Northveld E2E Tee (variable, Any size)', $cat_ids['tops'], array( 'Ink', 'Mist' ), array( 'S', 'M', 'L' ), '0', 'Test-only: variation Ink / Any Size.',
	array( array( 'Ink', null, '20.00' ), array( 'Mist', 'S', '22.00' ), array( 'Mist', 'M', '22.00' ) ) );
if ( $id ) { WP_CLI::log( "Variable product FC-E2E-TSHIRT #$id (variation Ink / Any Size)" ); }

// Variable product with a custom (local) attribute and an "Any Material" variation.
if ( ! fc_e2e_get_by_sku( 'FC-E2E-HOODIE' ) ) {
	$p = new WC_Product_Variable();
	$p->set_name( 'Northveld E2E Hoodie (custom attribute, Any material)' ); $p->set_sku( 'FC-E2E-HOODIE' ); $p->set_category_ids( array( $cat_ids['tops'] ) );
	$a = new WC_Product_Attribute(); $a->set_name( 'Material' ); $a->set_options( array( 'Cotton', 'Fleece' ) ); $a->set_visible( true ); $a->set_variation( true );
	$p->set_attributes( array( $a ) ); $p->update_meta_data( '_fc_e2e_seed', 1 ); $p->save();
	$v = new WC_Product_Variation(); $v->set_parent_id( $p->get_id() ); $v->set_attributes( array( 'material' => '' ) );
	$v->set_regular_price( '45.00' ); $v->set_sku( 'FC-E2E-HOODIE-ANY' ); $v->save();
	WC_Product_Variable::sync( $p->get_id() );
	WP_CLI::log( "Variable product FC-E2E-HOODIE #{$p->get_id()} (variation Any Material)" );
}

// --- Customers + shop manager (for admin-created orders) ---
$customers = array(
	array( 'anna.e2e@example.test', 'Anna', 'Huber', 'AT', 'Vienna', '1010', 'Stephansplatz 1', '+43 1 234567' ),
	array( 'ben.e2e@example.test', 'Ben', 'Schmidt', 'DE', 'Berlin', '10115', 'Invalidenstrasse 10', '+49 30 123456' ),
	array( 'clara.e2e@example.test', 'Clara', 'Mayer', 'AT', 'Graz', '8010', 'Herrengasse 5', '+43 316 12345' ),
);
$customer_ids = array();
foreach ( $customers as list( $email, $first, $last, $country, $city, $pc, $addr, $phone ) ) {
	$u = get_user_by( 'email', $email );
	if ( $u ) { $customer_ids[] = $u->ID; continue; }
	$c = new WC_Customer();
	$c->set_email( $email ); $c->set_username( strtok( $email, '@' ) ); $c->set_password( $customer_password );
	$c->set_first_name( $first ); $c->set_last_name( $last );
	foreach ( array( 'billing', 'shipping' ) as $t ) {
		$c->{"set_{$t}_first_name"}( $first ); $c->{"set_{$t}_last_name"}( $last ); $c->{"set_{$t}_country"}( $country );
		$c->{"set_{$t}_city"}( $city ); $c->{"set_{$t}_postcode"}( $pc ); $c->{"set_{$t}_address_1"}( $addr );
	}
	$c->set_billing_email( $email ); $c->set_billing_phone( $phone );
	$c->save(); $customer_ids[] = $c->get_id();
	WP_CLI::log( "Customer $email #{$c->get_id()}" );
}
if ( ! get_user_by( 'email', 'shop.e2e@example.test' ) ) {
	$uid = wp_insert_user( array( 'user_login' => 'shop.e2e', 'user_email' => 'shop.e2e@example.test', 'user_pass' => $customer_password, 'role' => 'shop_manager', 'first_name' => 'Shop', 'last_name' => 'Manager' ) );
	WP_CLI::log( 'Shop manager shop.e2e@example.test #' . ( is_wp_error( $uid ) ? $uid->get_error_message() : $uid ) );
}

// --- Orders ---
// Each: customer index (null = guest), items [ SKU, qty, variation attribute slugs? ], status, gateway, created_via.
if ( ! get_option( 'fc_e2e_orders_seeded_v2' ) ) {
	$plan = array(
		array( 0, array( array( 'NV-EVERYDAY-CREW-MIST-M', 1 ), array( 'NV-MERINO-BEANIE-INK', 2 ) ), 'processing', 'bacs', 'checkout' ),
		array( 1, array( array( 'FC-E2E-TSHIRT-INK-ANY', 1, array( 'pa_size' => 'm' ) ) ), 'completed', 'cod', 'checkout' ),
		array( 2, array( array( 'FC-E2E-POSTER', 1 ), array( 'FC-E2E-EBOOK', 1 ) ), 'on-hold', 'cheque', 'checkout' ),
		array( 0, array( array( 'NV-STRAIGHT-CHINO-INK-L', 1 ), array( 'FC-E2E-CAP', 1 ) ), 'pending', 'bacs', 'checkout' ),
		array( null, array( array( 'FC-E2E-HOODIE-ANY', 1, array( 'material' => 'Fleece' ) ) ), 'processing', 'cod', 'checkout' ),
		// Created in wp-admin (Orders > Add order) by the admin user, awaiting payment.
		array( 2, array( array( 'NV-COMPACT-FIELD-JACKET-INK-M', 1 ), array( 'FC-E2E-MUG', 2 ) ), 'pending', 'bacs', 'admin' ),
	);
	foreach ( $plan as list( $ci, $items, $status, $gw, $via ) ) {
		$order = wc_create_order( $ci === null ? array() : array( 'customer_id' => $customer_ids[ $ci ] ) );
		foreach ( $items as $it ) {
			$prod = wc_get_product( wc_get_product_id_by_sku( $it[0] ) );
			if ( ! $prod ) { WP_CLI::warning( "Missing SKU {$it[0]}" ); continue; }
			$args = isset( $it[2] ) ? array( 'variation' => array_combine( array_map( function( $k ) { return 'attribute_' . $k; }, array_keys( $it[2] ) ), $it[2] ) ) : array();
			$order->add_product( $prod, $it[1], $args );
		}
		if ( $ci !== null ) {
			$c = new WC_Customer( $customer_ids[ $ci ] );
			$order->set_address( $c->get_billing(), 'billing' ); $order->set_address( $c->get_shipping(), 'shipping' );
		} else {
			$addr = array( 'first_name' => 'Guest', 'last_name' => 'Buyer', 'country' => 'AT', 'city' => 'Linz', 'postcode' => '4020', 'address_1' => 'Hauptplatz 1' );
			$order->set_address( $addr + array( 'email' => 'guest.e2e@example.test' ), 'billing' ); $order->set_address( $addr, 'shipping' );
		}
		$ship = new WC_Order_Item_Shipping(); $ship->set_method_title( 'Standard' ); $ship->set_method_id( 'flat_rate' ); $ship->set_total( 5.90 );
		$order->add_item( $ship );
		$gws = WC()->payment_gateways()->payment_gateways();
		if ( isset( $gws[ $gw ] ) ) { $order->set_payment_method( $gws[ $gw ] ); }
		$order->set_created_via( $via );
		$order->calculate_totals();
		$order->update_meta_data( '_fc_e2e_seed', 1 );
		$order->set_status( $status );
		$order->save();
		if ( $via === 'admin' ) { $order->add_order_note( 'Order created by admin (e2e seed).' ); }
		WP_CLI::log( "Order #{$order->get_id()} {$status} ({$via}) total {$order->get_total()}" );
	}
	update_option( 'fc_e2e_orders_seeded_v2', 1 );
}
WP_CLI::success( 'Seed complete' );
