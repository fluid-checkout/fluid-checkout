<?php
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Unit test: admin preview cart building for checkout and side cart canvases.
 */
class FluidCheckout_Admin_Preview_Cart_Test extends TestCase {
	use TransactionalTestClassTrait;

	/**
	 * Catalog product IDs the preview cart query is limited to.
	 *
	 * @var int[]
	 */
	private $catalog_product_ids = array();

	/**
	 * `posts_per_page` seen by the last catalog query in this test.
	 *
	 * @var int|null
	 */
	private $queried_product_limit = null;

	/**
	 * Load admin preview classes once for this test case.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		$plugin_dir = dirname( dirname( __DIR__ ) );

		require_once $plugin_dir . '/inc/admin/admin-preview-dummy-data.php';
		require_once $plugin_dir . '/inc/admin/admin-preview.php';
	}

	/**
	 * Boot the WooCommerce session and cart, and limit the catalog query to products this test created.
	 */
	public function setUpInstance() {
		if ( ! WC()->session ) {
			WC()->session = new WC_Session_Handler();
			WC()->session->init();
		}

		if ( ! WC()->cart ) {
			WC()->cart = new WC_Cart();
		}

		WC()->session->set( 'cart', null );

		add_filter( 'woocommerce_product_data_store_cpt_get_products_query', array( $this, 'filter_limit_catalog_products' ) );
	}

	/**
	 * Reset preview request state after each test.
	 */
	public function tearDownInstance() {
		unset( $_GET[ FluidCheckout_Admin_Preview::SURFACE_QUERY_ARG ], $_SERVER[ 'HTTP_REFERER' ] );

		remove_filter( 'woocommerce_product_data_store_cpt_get_products_query', array( $this, 'filter_limit_catalog_products' ) );
		remove_filter( 'woocommerce_product_data_store_cpt_get_products_query', array( $this, 'filter_capture_product_query_limit' ) );
		remove_filter( 'fc_admin_preview_dummy_products', array( $this, 'filter_empty_dummy_products' ) );
		remove_filter( 'fc_settings_effective_values', array( $this, 'filter_large_cross_sells_limit' ) );

		$this->catalog_product_ids = array();
		$this->reset_dummy_products_cache();
		$this->reset_preview_request_cache();
	}

	/**
	 * Limit catalog queries to the products created for the current test.
	 *
	 * @param   array  $query  Product query arguments.
	 *
	 * @return  array
	 */
	public function filter_limit_catalog_products( $query ) {
		// Bail if this test has not created products yet
		if ( empty( $this->catalog_product_ids ) ) { return $query; }

		$query[ 'post__in' ] = $this->catalog_product_ids;

		return $query;
	}

	/**
	 * Remove dummy products so a short catalog is not topped up to the page limit.
	 *
	 * @return  array
	 */
	public function filter_empty_dummy_products() {
		return array();
	}

	/**
	 * Record the catalog query page size.
	 *
	 * @param   array  $query  Product query arguments.
	 *
	 * @return  array
	 */
	public function filter_capture_product_query_limit( $query ) {
		if ( isset( $query[ 'posts_per_page' ] ) ) {
			$this->queried_product_limit = (int) $query[ 'posts_per_page' ];
		}

		return $query;
	}

	/**
	 * Overlay a cross-sells display limit larger than the preview query cap.
	 *
	 * @param   array  $values  Effective settings values.
	 *
	 * @return  array
	 */
	public function filter_large_cross_sells_limit( $values ) {
		$values[ 'fc_pro_cart_cross_sells_display_items_limit' ] = 500;

		return $values;
	}

	/**
	 * Create a published, shippable, in-stock product.
	 *
	 * @param   string  $name  Product name.
	 *
	 * @return  int
	 */
	private function create_catalog_product( $name ) {
		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( 'publish' );
		$product->set_catalog_visibility( 'visible' );
		$product->set_regular_price( '10' );
		$product->set_price( '10' );
		$product->set_stock_status( 'instock' );
		$product->set_virtual( false );
		$product->save();

		$product_id = $product->get_id();
		$this->catalog_product_ids[] = $product_id;

		return $product_id;
	}

	/**
	 * Clear the cached preview-request flag on the singleton.
	 */
	private function reset_preview_request_cache() {
		// Bail if the preview class is not loaded
		if ( ! class_exists( 'FluidCheckout_Admin_Preview', false ) ) { return; }

		$this->set_preview_request_cache( null );
	}

	/**
	 * Force the cached preview-request flag.
	 *
	 * @param   bool|null  $is_preview  Whether the request should be treated as a preview request.
	 */
	private function set_preview_request_cache( $is_preview ) {
		$preview = FluidCheckout_Admin_Preview::instance();
		$reflection = new ReflectionClass( $preview );
		$property = $reflection->getProperty( 'is_preview_request' );
		$property->setAccessible( true );
		$property->setValue( $preview, $is_preview );
	}

	/**
	 * Clear the cached dummy product list so a test filter is applied.
	 */
	private function reset_dummy_products_cache() {
		// Bail if the dummy data class is not loaded
		if ( ! class_exists( 'FluidCheckout_Admin_Preview_Dummy_Data', false ) ) { return; }

		$dummy_data = FluidCheckout_Admin_Preview_Dummy_Data::instance();
		$reflection = new ReflectionClass( $dummy_data );
		$property = $reflection->getProperty( 'products' );
		$property->setAccessible( true );
		$property->setValue( $dummy_data, null );
	}

	/**
	 * Mark the current preview request as the side cart settings canvas.
	 */
	private function set_side_cart_preview_request() {
		$_GET[ FluidCheckout_Admin_Preview::SURFACE_QUERY_ARG ] = FluidCheckout_Admin_Preview::SURFACE_SIDE_CART;
		$this->set_preview_request_cache( true );
	}



	/**
	 * Test: checkout layout preview keeps the full cart limit, and the side cart preview uses the smaller one.
	 */
	public function test_checkout_preview_keeps_the_full_cart_limit() {
		$preview = FluidCheckout_Admin_Preview::instance();

		$this->set_preview_request_cache( true );

		$this->assertSame( FluidCheckout_Admin_Preview::CART_ITEMS_LIMIT, $preview->get_preview_cart_items_limit() );

		$this->set_side_cart_preview_request();

		$this->assertSame( FluidCheckout_Admin_Preview::SIDE_CART_ITEMS_LIMIT, $preview->get_preview_cart_items_limit() );

		unset( $_GET[ FluidCheckout_Admin_Preview::SURFACE_QUERY_ARG ] );

		$this->assertSame( FluidCheckout_Admin_Preview::CART_ITEMS_LIMIT, $preview->get_preview_cart_items_limit() );
	}

	/**
	 * Test: a catalog smaller than the limit is not rebuilt on the next request.
	 */
	public function test_short_catalog_does_not_rebuild_preview_cart() {
		$preview = FluidCheckout_Admin_Preview::instance();

		$this->create_catalog_product( 'Preview short catalog product' );
		add_filter( 'fc_admin_preview_dummy_products', array( $this, 'filter_empty_dummy_products' ) );
		$this->reset_dummy_products_cache();
		$this->set_preview_request_cache( true );

		$preview->maybe_set_preview_cart_items();

		$cart = WC()->session->get( 'cart' );

		$this->assertCount( 1, $cart );
		$this->assertLessThan( FluidCheckout_Admin_Preview::CART_ITEMS_LIMIT, count( $cart ) );

		$cart_item_key = array_key_first( $cart );
		$cart[ $cart_item_key ][ 'fc_test_marker' ] = 'keep';
		WC()->session->set( 'cart', $cart );

		$preview->maybe_set_preview_cart_items();

		$cart_after = WC()->session->get( 'cart' );

		$this->assertArrayHasKey( $cart_item_key, $cart_after );
		$this->assertSame( 'keep', $cart_after[ $cart_item_key ][ 'fc_test_marker' ] );
	}

	/**
	 * Test: switching between the side cart preview and the checkout preview resizes the cart, in both directions.
	 */
	public function test_switching_preview_pages_resizes_the_cart() {
		$preview = FluidCheckout_Admin_Preview::instance();

		$this->create_catalog_product( 'Preview cart product 1' );
		$this->create_catalog_product( 'Preview cart product 2' );
		$this->create_catalog_product( 'Preview cart product 3' );

		$this->set_side_cart_preview_request();
		$preview->maybe_set_preview_cart_items();

		$this->assertCount( FluidCheckout_Admin_Preview::SIDE_CART_ITEMS_LIMIT, WC()->session->get( 'cart' ) );

		unset( $_GET[ FluidCheckout_Admin_Preview::SURFACE_QUERY_ARG ] );
		$preview->maybe_set_preview_cart_items();

		$this->assertCount( FluidCheckout_Admin_Preview::CART_ITEMS_LIMIT, WC()->session->get( 'cart' ) );

		$this->set_side_cart_preview_request();
		$preview->maybe_set_preview_cart_items();

		$this->assertCount( FluidCheckout_Admin_Preview::SIDE_CART_ITEMS_LIMIT, WC()->session->get( 'cart' ) );
	}

	/**
	 * Test: only the exact surface `side_cart` is kept, from the query string or the Referer.
	 */
	public function test_get_preview_surface_allowlists_side_cart() {
		$preview = FluidCheckout_Admin_Preview::instance();
		unset( $_SERVER[ 'HTTP_REFERER' ] );

		$_GET[ FluidCheckout_Admin_Preview::SURFACE_QUERY_ARG ] = 'side_cart';

		$this->assertSame( 'side_cart', $preview->get_preview_surface() );
		$this->assertSame( 'side_cart', $preview->get_preview_args()[ FluidCheckout_Admin_Preview::SURFACE_QUERY_ARG ] );

		unset( $_GET[ FluidCheckout_Admin_Preview::SURFACE_QUERY_ARG ] );
		$_SERVER[ 'HTTP_REFERER' ] = home_url( '/shop/?fc_preview_surface=side_cart' );

		$this->assertSame( 'side_cart', $preview->get_preview_surface() );
	}

	/**
	 * Test: values other than `side_cart` are discarded, including from the Referer.
	 */
	public function test_get_preview_surface_rejects_values_that_are_not_side_cart() {
		$preview = FluidCheckout_Admin_Preview::instance();
		$rejected = array( 'Side_Cart', '<script>', 'side_cart"x', '' );

		foreach ( $rejected as $value ) {
			unset( $_SERVER[ 'HTTP_REFERER' ] );
			$_GET[ FluidCheckout_Admin_Preview::SURFACE_QUERY_ARG ] = $value;

			$this->assertSame( '', $preview->get_preview_surface(), $value );
			$this->assertArrayNotHasKey( FluidCheckout_Admin_Preview::SURFACE_QUERY_ARG, $preview->get_preview_args(), $value );

			unset( $_GET[ FluidCheckout_Admin_Preview::SURFACE_QUERY_ARG ] );
			$_SERVER[ 'HTTP_REFERER' ] = home_url( '/shop/?fc_preview_surface=' . rawurlencode( $value ) );

			$this->assertSame( '', $preview->get_preview_surface(), 'referer ' . $value );
		}
	}

	/**
	 * Test: a large saved cross-sells limit is capped before the catalog query.
	 */
	public function test_preview_cross_sells_limit_is_capped_before_the_catalog_query() {
		$preview = FluidCheckout_Admin_Preview::instance();

		add_filter( 'fc_settings_effective_values', array( $this, 'filter_large_cross_sells_limit' ) );
		add_filter( 'woocommerce_product_data_store_cpt_get_products_query', array( $this, 'filter_capture_product_query_limit' ) );

		$this->assertSame( 10, $preview->get_preview_cross_sells_limit() );

		$preview->get_preview_cross_sell_product_ids( null );

		$this->assertSame( 15, $this->queried_product_limit );
	}
}
