<?php
defined( 'ABSPATH' ) || exit;

/**
 * Admin preview of the frontend pages, accessed with a signed preview token.
 */
class FluidCheckout_Admin_Preview extends FluidCheckout {

	/**
	 * Capability required to use the preview, same as the settings page.
	 *
	 * @return  array  Body classes.
	 */
	const CAPABILITY = 'manage_woocommerce';

	/**
	 * Query argument that carries the preview token.
	 */
	const TOKEN_QUERY_ARG = 'fc_preview';

	/**
	 * Request header that carries the preview token when query args were dropped.
	 */
	const TOKEN_HEADER = 'X-FC-Preview';

	/**
	 * Preview token lifetime, in seconds.
	 */
	const TOKEN_LIFETIME = DAY_IN_SECONDS;

	/**
	 * Query argument that carries the preview mode.
	 */
	const MODE_QUERY_ARG = 'fc_preview_mode';

	/**
	 * Preview mode that renders pages for a guest.
	 */
	const MODE_GUEST = 'guest';

	/**
	 * Preview mode that renders pages for the dummy logged-in customer.
	 */
	const MODE_LOGGED_IN = 'logged_in';

	/**
	 * Maximum number of line items in the preview cart on cart, checkout, and related pages.
	 */
	const CART_ITEMS_LIMIT = 3;

	/**
	 * Maximum number of line items in the preview cart on the side cart settings preview.
	 * Kept smaller so the open drawer stays readable.
	 */
	const SIDE_CART_ITEMS_LIMIT = 1;

	/**
	 * Maximum number of cross-sell products to inject when the preview cart has none linked.
	 * Matches the default of `fc_pro_cart_cross_sells_display_items_limit`.
	 */
	const CROSS_SELLS_LIMIT = 2;

	/**
	 * Maximum cross-sell products one preview request will query.
	 * The saved display limit has no upper bound of its own.
	 */
	const CROSS_SELLS_QUERY_LIMIT = 10;

	/**
	 * Query argument that carries the shipping methods chosen in the preview, which the frame script sends with each request.
	 */
	const SHIPPING_METHODS_QUERY_ARG = 'fc_preview_shipping_methods';

	/**
	 * Query argument that carries the values of session fields in the preview page, which the frame script sends with each request.
	 */
	const SESSION_FIELDS_QUERY_ARG = 'fc_preview_session_fields';

	/**
	 * Query argument that marks which settings preview surface the page belongs to.
	 * Needed before the main query runs, such as when building the preview cart on `wp_loaded`.
	 */
	const SURFACE_QUERY_ARG = 'fc_preview_surface';

	/**
	 * Surface value for the side cart settings preview.
	 */
	const SURFACE_SIDE_CART = 'side_cart';

	/**
	 * Admin AJAX action that saves the unsaved settings shown in the preview.
	 */
	const DRAFT_AJAX_ACTION = 'fc_admin_preview_save_draft';

	/**
	 * Prefix of the transients that keep the unsaved settings of each preview token.
	 */
	const DRAFT_TRANSIENT_PREFIX = 'fc_admin_preview_draft_';

	/**
	 * Whether the current request is a preview request, cached after first check.
	 *
	 * @var bool|null
	 */
	private $is_preview_request = null;

	/**
	 * Preview tokens created in the current request, by user ID.
	 *
	 * @var array
	 */
	private $tokens = array();

	/**
	 * Unsaved settings values of the current preview request, cached after first read.
	 *
	 * @var array|null
	 */
	private $draft_values = null;



	/**
	 * Initialize the class and register preview hooks.
	 */
	public function __construct() {
		$this->hooks();
	}



	/**
	 * Initialize hooks.
	 */
	public function hooks() {
		// Late hooks
		add_action( 'init', array( $this, 'late_hooks' ), 100 ); // Late so the hooks removed from other plugins are already registered

		// Expired previews
		add_action( 'init', array( $this, 'maybe_reject_expired_preview_request' ), -100 ); // Before WooCommerce sets up the session and customer at priority `0`

		// Unsaved settings
		add_action( 'wp_ajax_' . self::DRAFT_AJAX_ACTION, array( $this, 'ajax_save_draft' ), 10 );

		// Preview guards
		$this->preview_guard_hooks(); // Registered when the class loads, so the guards also apply before `init` finishes

		// Preview optimizations
		$this->preview_optimization_hooks();

		// Preview session
		$this->preview_session_hooks();

		// Preview cart
		$this->preview_cart_hooks();

		// Preview orders
		$this->preview_order_hooks();

		// Preview settings
		$this->preview_settings_hooks();
	}

	/**
	 * Add or remove late hooks for preview requests.
	 *
	 * Registered at `init` after the preview token is validated.
	 */
	public function late_hooks() {
		// Bail if not a preview request
		if ( ! $this->is_preview_request() ) { return; }

		// Response headers
		add_filter( 'wp_headers', array( $this, 'add_preview_headers' ), 100 ); // Late to override values set by other plugins
		add_action( 'template_redirect', array( $this, 'replace_security_headers' ), PHP_INT_MAX ); // Last before the page is output, as other plugins also send these headers with `header()`
		add_filter( 'wp_robots', 'wp_robots_no_robots', 10 );

		// Admin bar
		add_filter( 'show_admin_bar', '__return_false', 10 );

		// Empty cart
		add_filter( 'woocommerce_checkout_redirect_empty_cart', '__return_false', 10 );
		add_filter( 'woocommerce_checkout_update_order_review_expired', '__return_false', 10 );

		// Coming soon mode
		add_filter( 'woocommerce_coming_soon_exclude', '__return_true', 10 );

		// URLs that stay inside the preview
		add_filter( 'woocommerce_ajax_get_endpoint', array( $this, 'add_preview_args_to_url' ), 10 );
		add_filter( 'woocommerce_get_checkout_url', array( $this, 'add_preview_args_to_url' ), 10 ); // Required as the checkout form posts to this URL without JavaScript
		add_filter( 'woocommerce_get_cart_url', array( $this, 'add_preview_args_to_url' ), 10 );
		add_filter( 'wp_redirect', array( $this, 'maybe_add_preview_args_to_redirect' ), 10 );

		// Body classes
		add_filter( 'body_class', array( $this, 'add_body_class' ), 10 );

		// Link prefetching
		add_filter( 'wp_speculation_rules_configuration', '__return_null', 10 ); // Required as browsers would prefetch links without the preview token, which then run as the visitor

		// Prompt to leave the page
		add_filter( 'fc_checkout_update_before_unload', array( $this, 'disable_update_before_unload' ), 10 );

		// Cart fragments
		add_filter( 'woocommerce_cart_hash_key', array( $this, 'change_cart_fragments_storage_key' ), 10 ); // Required as tabs storing different carts refresh each other endlessly
		add_filter( 'woocommerce_cart_fragment_name', array( $this, 'change_cart_fragments_storage_key' ), 10 );

		// Early request patch, before deferred scripts, so checkout AJAX keeps the preview token
		add_action( 'wp_head', array( $this, 'print_early_preview_request_patch' ), 1 );

		// Register assets
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );

		// Enqueue assets
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 10 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_theme_compat_styles' ), 10 );

		// Orders and payments
		remove_action( 'wp', array( 'WC_Form_Handler', 'pay_action' ), 20 );
		remove_action( 'wp_loaded', array( 'WC_Form_Handler', 'cancel_order' ), 20 );
		remove_action( 'wp', array( 'WC_Form_Handler', 'add_payment_method_action' ), 20 );
		remove_action( 'wp', array( 'WC_Form_Handler', 'delete_payment_method_action' ), 20 );
		remove_action( 'wp', array( 'WC_Form_Handler', 'set_default_payment_method_action' ), 20 );

		// Accounts
		remove_action( 'wp_loaded', array( 'WC_Form_Handler', 'process_lost_password' ), 20 );
		remove_action( 'wp_loaded', array( 'WC_Form_Handler', 'process_reset_password' ), 20 );
		remove_action( 'template_redirect', array( 'WC_Form_Handler', 'redirect_reset_password_link' ), 10 );
		remove_action( 'template_redirect', array( 'WC_Form_Handler', 'resend_set_password' ), 10 );
		remove_action( 'template_redirect', array( 'WC_Form_Handler', 'save_address' ), 10 );
		remove_action( 'template_redirect', array( 'WC_Form_Handler', 'save_account_details' ), 10 );
	}

	/**
	 * Add or remove preview guard hooks.
	 *
	 * Stops preview requests from placing orders, logging in, adding to cart, sending emails, saving data, and contacting other sites.
	 * Registered when the class loads, so the guards also apply before `init` finishes.
	 */
	public function preview_guard_hooks() {
		// Bail if not a preview request
		if ( ! $this->is_preview_request() ) { return; }

		// Orders and payments
		add_action( 'woocommerce_before_checkout_process', array( $this, 'prevent_checkout_processing' ), 10 );
		add_action( 'woocommerce_before_order_object_save', array( $this, 'maybe_prevent_new_order_save' ), 10 ); // Last resort for orders saved outside checkout processing, such as by express payment endpoints
		add_filter( 'rest_pre_dispatch', array( $this, 'maybe_prevent_store_api_checkout' ), 10, 3 );

		// Logins and accounts
		add_filter( 'woocommerce_process_login_errors', array( $this, 'add_login_error' ), 10 ); // Stops login forms before authentication, so attempts do not count as failed logins
		add_filter( 'authenticate', array( $this, 'prevent_login' ), PHP_INT_MAX ); // Last resort for other login forms, last to override users authenticated by other filters
		add_filter( 'woocommerce_registration_errors', array( $this, 'add_registration_error' ), 10 );
		add_filter( 'send_auth_cookies', '__return_false', 10 ); // Required to keep the visitor's own login cookies, as preview pages share the domain

		// Add to cart
		add_filter( 'woocommerce_add_to_cart_validation', '__return_false', PHP_INT_MAX ); // Last, to refuse add-to-cart forms and AJAX, so add-to-cart events do not reach analytics and marketing plugins
		add_filter( 'woocommerce_cart_redirect_after_error', array( $this, 'get_add_to_cart_error_redirect_url' ), 10 ); // Required to keep the frame in the preview, as scripts open this URL when adding to cart fails

		// Emails
		add_filter( 'pre_wp_mail', '__return_false', 10 ); // Required as preview requests must not send emails

		// Database writes
		add_filter( 'query', array( $this, 'maybe_skip_database_write' ), PHP_INT_MAX ); // Last, to check queries after other filters change them

		// Scheduled actions
		add_filter( 'pre_as_enqueue_async_action', '__return_zero', 10 ); // Required as Action Scheduler fails with an error when it cannot save scheduled actions
		add_filter( 'pre_as_schedule_single_action', '__return_zero', 10 );
		add_filter( 'pre_as_schedule_recurring_action', '__return_zero', 10 );
		add_filter( 'pre_as_schedule_cron_action', '__return_zero', 10 );

		// Requests to other sites
		add_filter( 'pre_http_request', array( $this, 'maybe_block_request_to_other_site' ), PHP_INT_MAX, 3 ); // Last, as other filters may answer requests without sending them
	}

	/**
	 * Add or remove preview optimization hooks.
	 *
	 * Leaves the scripts and styles of preview pages unoptimized so the frame script and refreshed custom styles load correctly.
	 */
	public function preview_optimization_hooks() {
		// Bail if not a preview request
		if ( ! $this->is_preview_request() ) { return; }

		// Page optimizations
		add_action( 'after_setup_theme', array( $this, 'define_no_optimization_constants' ), 15 ); // Before optimization plugins read the constants at `init`
		add_filter( 'perfmatters_delay_js', '__return_false', 10 ); // Perfmatters has no constant
		add_filter( 'perfmatters_defer_js', '__return_false', 10 );
		add_filter( 'wpo_minify_run_on_page', '__return_false', 10 ); // WP-Optimize has no constant
	}

	/**
	 * Add or remove preview session hooks.
	 */
	public function preview_session_hooks() {
		// Bail if not a preview request
		if ( ! $this->is_preview_request() ) { return; }

		// Preview customer
		add_action( 'after_setup_theme', array( $this, 'switch_to_preview_customer' ), 15 ); // Before Fluid Checkout add-ons load at priority `20`, as some check whether the visitor is logged in while loading

		// Session
		add_filter( 'woocommerce_session_handler', array( $this, 'get_session_handler_class' ), 100 ); // Late to override session handlers from other plugins
		add_filter( 'woocommerce_persistent_cart_enabled', '__return_false', 10 );

		// Cookies
		add_filter( 'woocommerce_set_cookie_enabled', '__return_false', 10 ); // Required to keep the visitor's own session cookies unchanged when the preview is on the same domain

		// Skip the customer shutdown save during checkout updates; `update_order_review` still calls `save()` which only hits the in-memory preview session
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'maybe_skip_customer_shutdown_save_on_update_order_review' ), 0 );

		// Dummy customer meta
		add_filter( 'get_user_metadata', array( $this, 'maybe_get_dummy_customer_meta' ), 10, 4 );
		add_filter( 'add_user_metadata', array( $this, 'maybe_skip_dummy_customer_meta_write' ), 10, 2 );
		add_filter( 'update_user_metadata', array( $this, 'maybe_skip_dummy_customer_meta_write' ), 10, 2 );
		add_filter( 'delete_user_metadata', array( $this, 'maybe_skip_dummy_customer_meta_write' ), 10, 2 );

		// Dummy customer fields
		add_action( 'wp_loaded', array( $this, 'maybe_set_dummy_guest_customer_fields' ), 5 ); // Before WooCommerce loads the cart and calculates shipping at priority `10`
		add_action( 'wp_loaded', array( $this, 'set_dummy_new_address_session_values' ), 5 );
		add_action( 'wp_loaded', array( $this, 'set_dummy_order_fields_session_values' ), 5 );
		add_filter( 'woocommerce_checkout_get_value', array( $this, 'maybe_get_dummy_checkout_field_value' ), PHP_INT_MAX, 2 ); // Last, to only fill fields that other filters leave empty, such as with session values

		// Session fields
		add_action( 'wp_loaded', array( $this, 'maybe_set_preview_session_field_values' ), 5 ); // Before WooCommerce loads the cart at priority `10`
	}

	/**
	 * Add or remove preview cart hooks.
	 */
	public function preview_cart_hooks() {
		// Bail if not a preview request
		if ( ! $this->is_preview_request() ) { return; }

		// Dummy products
		add_filter( 'woocommerce_product_type_query', array( $this, 'maybe_get_dummy_product_type' ), PHP_INT_MAX, 2 ); // Last, to override types set by other plugins
		add_filter( 'woocommerce_product_class', array( $this, 'maybe_get_dummy_product_class' ), PHP_INT_MAX, 4 ); // Last, to override classes set by other plugins, some of which also use `PHP_INT_MAX`
		add_filter( 'woocommerce_product_is_visible', array( $this, 'maybe_make_dummy_product_visible' ), 10, 2 ); // So dummy products can appear as cross-sells while staying hidden from the real catalog

		// Cart items
		add_action( 'woocommerce_load_cart_from_session', array( $this, 'maybe_set_preview_cart_items' ), 10 );

		// Shipping methods
		add_action( 'woocommerce_load_cart_from_session', array( $this, 'maybe_set_preview_shipping_methods' ), 10 );

		// Coupons
		add_filter( 'woocommerce_get_shop_coupon_data', array( $this, 'maybe_get_dummy_coupon_props' ), 10, 2 );
		add_action( 'woocommerce_load_cart_from_session', array( $this, 'maybe_set_preview_applied_coupons' ), 10 );

		// Cross-sells
		add_filter( 'woocommerce_cart_crosssell_ids', array( $this, 'maybe_get_preview_cross_sell_ids' ), 10, 2 );
		add_filter( 'woocommerce_cross_sells_total', array( $this, 'maybe_limit_side_cart_preview_cross_sells_total' ), 300 );

		// Maybe calculate cart totals, as WooCommerce 10.1.0+ already calculates them after loading the cart
		if ( version_compare( WC_VERSION, '10.1.0', '<' ) ) {
			add_action( 'woocommerce_cart_loaded_from_session', array( $this, 'calculate_preview_cart_totals' ), PHP_INT_MAX ); // Last, so the totals include changes other plugins make to the loaded cart
		}
	}

	/**
	 * Add or remove preview order hooks.
	 */
	public function preview_order_hooks() {
		// Bail if not a preview request
		if ( ! $this->is_preview_request() ) { return; }

		// Dummy orders
		add_action( 'woocommerce_init', array( $this, 'use_preview_order_factory' ), 10 ); // After WooCommerce creates its order factory
		// After WooCommerce HPOS replaces the order datastore at priority 999.
		add_filter( 'woocommerce_order_data_store', array( $this, 'wrap_order_data_store' ), 1000 );

		// Dummy order meta
		add_filter( 'add_post_metadata', array( $this, 'maybe_skip_dummy_order_meta_write' ), 10, 2 );
		add_filter( 'update_post_metadata', array( $this, 'maybe_skip_dummy_order_meta_write' ), 10, 2 );
		add_filter( 'delete_post_metadata', array( $this, 'maybe_skip_dummy_order_meta_write' ), 10, 2 );
	}

	/**
	 * Add or remove preview settings hooks.
	 */
	public function preview_settings_hooks() {
		// Bail if not a preview request
		if ( ! $this->is_preview_request() ) { return; }

		// Unsaved settings
		add_filter( 'fc_settings_effective_values', array( $this, 'add_draft_values' ), 10 );

		// Settings profiles
		add_filter( 'fc_settings_context_profile', '__return_null', 100 ); // Late, to show the settings being edited instead of the settings profiles of experiments
	}



	/**
	 * Add the preview body classes, with the header and footer of admin page previews hidden until the admin page shows them.
	 *
	 * @param   array  $classes  Body classes.
	 *
	 * @return  array  Body classes.
	 */
	public function add_body_class( $classes ) {
		// Add preview class
		$classes[] = 'fc-admin-preview';

		// Maybe hide the header and footer on previews with a preview token, as only the admin page shows them again
		if ( '' !== $this->get_request_token() ) {
			$classes[] = 'fc-admin-preview--hide-header-footer';
		}

		// Side cart settings and Design editor previews keep the drawer open for styling
		if ( $this->is_side_cart_preview_page() ) {
			$classes[] = 'fc-admin-preview--side-cart-canvas';
		}

		return $classes;
	}

	/**
	 * Print an early inline script that keeps the preview token on same-origin XHR and fetch requests.
	 *
	 * Runs in `wp_head` before deferred checkout scripts, mirroring the `wp.apiFetch` middleware registered with the frame assets.
	 */
	public function print_early_preview_request_patch() {
		// Get preview arguments for the current request
		$preview_args = $this->get_preview_args();

		// Bail if the request has no preview token
		if ( empty( $preview_args[ self::TOKEN_QUERY_ARG ] ) ) { return; }

		$token_query_arg = self::TOKEN_QUERY_ARG;
		$token_header = self::TOKEN_HEADER;

		// Build a compact script that only adds the preview token, mode, and header (session fields stay in the deferred frame script)
		// Sets the header only on requests it adds the preview arguments to, keeping it from other origins and from requests the frame script already handles
		$script = sprintf(
			'(function(w,d,a,t,h){function u(r){try{var x=new URL(r,w.location.href),n=new URLSearchParams(),k;if(x.origin!==w.location.origin){return r;}if(!x.searchParams.has(t)){for(k in a){n.set(k,a[k]);}}if(!n.toString()){return r;}x.search=(x.search?x.search+"&":"?")+n.toString();return x.href;}catch(e){return r;}}function s(o){try{o.setRequestHeader(h,a[t]);}catch(e){}}var f=w.fetch;w.fetch=function(r,o){var i=r instanceof Request?r.url:String(r),p=u(i),g;if(p===i){return f.call(w,r,o);}o=o?Object.assign({},o):{};g=new Headers(o.headers||(r instanceof Request?r.headers:undefined));g.set(h,a[t]);o.headers=g;return f.call(w,r instanceof Request?new Request(p,r):p,o);};var o=w.XMLHttpRequest.prototype.open;w.XMLHttpRequest.prototype.open=function(){var g=Array.prototype.slice.call(arguments),i=String(g[1]),p=u(i),r;g[1]=p;r=o.apply(this,g);if(p!==i){s(this);}return r;};})(window,document,%s,%s,%s);',
			wp_json_encode( $preview_args ),
			wp_json_encode( $token_query_arg ),
			wp_json_encode( $token_header )
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-encoded values only; script is built server-side for preview pages.
		echo '<script id="fc-admin-preview-early-request-patch">' . $script . '</script>' . "\n";
	}

	/**
	 * Register the frame script and styles.
	 */
	public function register_assets() {
		// Scripts, initialized right away instead of on `load`, so the frame guards apply before other scripts handle clicks or send requests
		// Settings are passed directly, as the plugin settings object is not output on every page the preview shows
		wp_register_script( 'fc-admin-preview-frame', FluidCheckout_Enqueue::instance()->get_script_url( 'js/admin-preview-frame' ), array( 'fc-utils' ), NULL, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_add_inline_script( 'fc-admin-preview-frame', 'FCAdminPreviewFrame.init(' . wp_json_encode( $this->get_frame_script_settings() ) . ');' );

		// Add the preview arguments to REST requests sent through `wp.apiFetch`, also before the deferred frame script runs, such as Store API requests from blocks
		// Uses a middleware, as filtering the REST URL would break how `wp.apiFetch` appends request paths to it
		wp_add_inline_script( 'wp-api-fetch', 'wp.apiFetch.use(function(options,next){return next(options.path?Object.assign({},options,{path:wp.url.addQueryArgs(options.path,' . wp_json_encode( $this->get_preview_args() ) . ')}):options);});' );

		// Styles
		wp_register_style( 'fc-admin-preview-frame', FluidCheckout_Enqueue::instance()->get_style_url( 'css/admin-preview-frame' ), array(), NULL );
	}

	/**
	 * Enqueue the frame script and styles.
	 */
	public function enqueue_assets() {
		// Scripts
		wp_enqueue_script( 'fc-admin-preview-frame' );

		// Styles
		wp_enqueue_style( 'fc-admin-preview-frame' );
	}

	/**
	 * Enqueue themes compatibility styles for preview pages.
	 */
	public function enqueue_theme_compat_styles() {
		// Get currently active theme and child theme
		$theme_slugs = array( get_template(), get_stylesheet() );

		// Iterate theme slugs
		foreach ( $theme_slugs as $theme_slug ) {
			// Maybe skip compat file
			/**
			 * Filter whether to enqueue the admin preview compatibility styles of a theme, where the dynamic portion of the hook name is the theme directory name.
			 *
			 * @since  5.0.0
			 *
			 * @param  bool  $enabled  Whether to enqueue the compatibility styles.
			 *
			 * @return bool  Whether to enqueue the compatibility styles.
			 */
			if ( true !== apply_filters( 'fc_enable_compat_theme_admin_preview_style_' . $theme_slug, true ) ) { continue; }

			// Get file path
			$compat_file_path = FluidCheckout_Enqueue::instance()->get_style_url( 'css/compat/themes/compat-admin-preview-' . $theme_slug, false );

			// Maybe load compatibility file
			if ( file_exists( self::$directory_path . $compat_file_path ) ) {
				wp_enqueue_style( 'fc-theme-compat-admin-preview-' . $theme_slug, self::$directory_url . $compat_file_path, array( 'fc-admin-preview-frame' ), NULL );
			}
		}
	}

	/**
	 * Get the frame script settings.
	 *
	 * @return  array
	 */
	public function get_frame_script_settings() {
		/**
		 * Filter the settings of the admin preview frame script.
		 *
		 * @since  5.0.0
		 *
		 * @param  array  $settings  Frame script settings.
		 *
		 * @return array  Frame script settings.
		 */
		return apply_filters( 'fc_admin_preview_frame_script_settings', array(
			'adminOrigin'                 => $this->get_admin_origin(),
			'tokenQueryArg'               => self::TOKEN_QUERY_ARG,
			'tokenHeader'                 => self::TOKEN_HEADER,
			'previewArgs'                 => $this->get_preview_args(),
			'shippingMethodsQueryArg'     => self::SHIPPING_METHODS_QUERY_ARG,
			'sessionFieldsQueryArg'       => self::SESSION_FIELDS_QUERY_ARG,
			'sessionFieldKeys'            => $this->get_session_field_keys(),
			'darkModeCssVariables'        => FluidCheckout_DesignTemplates::instance()->get_css_variables_dark_mode(),
		) );
	}



	/**
	 * Get the preview token of the current user, created once per request so all preview URLs and the unsaved settings share it.
	 * Self-contained so it also works when the frontend is on a different domain from the admin.
	 *
	 * @return  string  The preview token, or an empty string when the current user cannot use the preview.
	 */
	public function get_token() {
		// Bail if the current user cannot use the preview
		if ( ! current_user_can( self::CAPABILITY ) ) { return ''; }

		// Get current user
		$user = wp_get_current_user();

		// Maybe create the token of the current user
		if ( ! isset( $this->tokens[ $user->ID ] ) ) {
			$payload = $user->ID . '.' . ( time() + self::TOKEN_LIFETIME );
			$this->tokens[ $user->ID ] = $payload . '.' . $this->get_token_signature( $payload, $user );
		}

		return $this->tokens[ $user->ID ];
	}

	/**
	 * Get the preview URL of a frontend page for the current user, which opens the page as a preview request.
	 *
	 * @param   string  $url  Frontend page URL.
	 *
	 * @return  string  The preview URL, or an empty string when the current user cannot use the preview.
	 */
	public function get_preview_url( $url ) {
		// Get preview token for the current user
		$token = $this->get_token();

		// Bail if the current user cannot use the preview
		if ( '' === $token ) { return ''; }

		return add_query_arg( self::TOKEN_QUERY_ARG, $token, $url );
	}

	/**
	 * Get the signature of a preview token payload.
	 *
	 * @param   string   $payload  Token payload, as `{user_id}.{expiration}`.
	 * @param   WP_User  $user     Token user.
	 *
	 * @return  string  The token signature.
	 */
	public function get_token_signature( $payload, $user ) {
		// Include a password fragment, like WordPress auth cookies, so changing the password invalidates the token
		return hash_hmac( 'sha256', 'fc_preview|' . $payload . '|' . substr( $user->user_pass, -4 ), wp_salt() );
	}

	/**
	 * Get the user ID of a valid preview token.
	 *
	 * @param   string  $token  Preview token.
	 *
	 * @return  int  The token user ID, or `0` when the token is not valid.
	 */
	public function get_token_user_id( $token ) {
		// Bail if token format is not valid
		if ( ! is_string( $token ) || ! preg_match( '/^(?<payload>(?<user_id>\d+)\.(?<expiration>\d+))\.(?<signature>[a-f0-9]{64})$/D', $token, $token_parts ) ) { return 0; }

		// Bail if token has expired
		if ( (int) $token_parts[ 'expiration' ] < time() ) { return 0; }

		// Get token user
		$user = get_userdata( (int) $token_parts[ 'user_id' ] );

		// Bail if user does not exist
		if ( ! $user ) { return 0; }

		// Bail if signature does not match
		if ( ! hash_equals( $this->get_token_signature( $token_parts[ 'payload' ], $user ), $token_parts[ 'signature' ] ) ) { return 0; }

		// Bail if user cannot use the preview anymore
		if ( ! user_can( $user, self::CAPABILITY ) ) { return 0; }

		return $user->ID;
	}



	/**
	 * Get the preview token from the current request.
	 *
	 * Reads the token from the query string, then the `X-FC-Preview` header, then the same-site Referer.
	 *
	 * @return  string  The preview token, or an empty string when the request has none.
	 */
	public function get_request_token() {
		// Maybe use the token from the query string
		if ( isset( $_GET[ self::TOKEN_QUERY_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preview token is validated in `get_token_user_id()`.
			return sanitize_text_field( wp_unslash( $_GET[ self::TOKEN_QUERY_ARG ] ) );
		}

		// Maybe use the token from the request header when AJAX or fetch dropped the query arg
		$header_key = 'HTTP_' . str_replace( '-', '_', strtoupper( self::TOKEN_HEADER ) );
		if ( isset( $_SERVER[ $header_key ] ) && '' !== $_SERVER[ $header_key ] ) {
			return sanitize_text_field( wp_unslash( $_SERVER[ $header_key ] ) );
		}

		// Maybe use the token from the same-site Referer when a subrequest omitted it from the URL
		return FluidCheckout::instance()->get_preview_token_from_referer();
	}

	/**
	 * Check whether the current request is a preview request, with a valid preview token or marked through a filter.
	 *
	 * @return  bool
	 */
	public function is_preview_request() {
		// Maybe check the request, only once per request, ignoring admin page loads but not AJAX requests sent from preview pages
		if ( null === $this->is_preview_request ) {
			/**
			 * Filter whether the current request is a preview request.
			 *
			 * @since  5.0.0
			 *
			 * @param  bool  $is_preview_request  Whether the current request is a preview request.
			 *
			 * @return bool  Whether the current request is a preview request.
			 */
			$this->is_preview_request = ( ! is_admin() || wp_doing_ajax() ) && ( 0 < $this->get_token_user_id( $this->get_request_token() ) || true === apply_filters( 'fc_is_admin_preview_request', false ) );
		}

		return $this->is_preview_request;
	}

	/**
	 * Get the preview mode from the current request.
	 *
	 * @return  string  `logged_in` for the dummy logged-in customer, or `guest` otherwise.
	 */
	public function get_preview_mode() {
		// Maybe use the mode from the query string
		$mode = isset( $_GET[ self::MODE_QUERY_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::MODE_QUERY_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preview mode only selects dummy guest or logged-in data.

		// Maybe use the mode from the same-site Referer when the query string has none
		if ( '' === $mode ) {
			$mode = FluidCheckout::instance()->get_preview_arg_from_referer( self::MODE_QUERY_ARG );
		}

		return self::MODE_LOGGED_IN === $mode ? self::MODE_LOGGED_IN : self::MODE_GUEST;
	}

	/**
	 * Get the settings preview surface from the current request.
	 * Only `side_cart` is kept. Any other value is discarded so it cannot reach preview URLs, scripts, or the session hash.
	 *
	 * @return  string  `side_cart`, or an empty string.
	 */
	public function get_preview_surface() {
		$surface = '';

		// Maybe use the surface from the query string
		if ( isset( $_GET[ self::SURFACE_QUERY_ARG ] ) && is_string( $_GET[ self::SURFACE_QUERY_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The value is allowlisted to `side_cart` below.
			$surface = sanitize_text_field( wp_unslash( $_GET[ self::SURFACE_QUERY_ARG ] ) );
		}

		// Maybe use the surface from the same-site Referer when the query string has none
		if ( '' === $surface ) {
			$surface = FluidCheckout::instance()->get_preview_arg_from_referer( self::SURFACE_QUERY_ARG );
		}

		// Bail if the value is not the side cart surface
		if ( self::SURFACE_SIDE_CART !== $surface ) { return ''; }

		return self::SURFACE_SIDE_CART;
	}

	/**
	 * Get the query arguments that make requests preview requests: the preview token, and the mode when logged in.
	 *
	 * @return  array  Query argument values by argument name.
	 */
	public function get_preview_args() {
		// Define preview token argument
		$preview_args = array( self::TOKEN_QUERY_ARG => $this->get_request_token() );

		// Maybe add the logged-in mode
		if ( self::MODE_LOGGED_IN === $this->get_preview_mode() ) {
			$preview_args[ self::MODE_QUERY_ARG ] = self::MODE_LOGGED_IN;
		}

		// Maybe keep the side cart surface on AJAX and follow-up requests. Any other value is discarded.
		$surface = $this->get_preview_surface();

		if ( self::SURFACE_SIDE_CART === $surface ) {
			$preview_args[ self::SURFACE_QUERY_ARG ] = $surface;
		}

		/**
		 * Filter the query arguments that make requests preview requests, which must stay the same for all requests of a page.
		 *
		 * @since  5.0.0
		 *
		 * @param  array  $preview_args  Query argument values by argument name.
		 *
		 * @return array  Query argument values by argument name.
		 */
		return apply_filters( 'fc_admin_preview_args', $preview_args );
	}



	/**
	 * Get the admin origin, as `{scheme}://{host}` with the port when present.
	 *
	 * @return  string
	 */
	public function get_admin_origin() {
		// Get admin URL parts
		$admin_url_parts = wp_parse_url( admin_url() );

		// Bail if admin URL has no origin
		if ( empty( $admin_url_parts[ 'scheme' ] ) || empty( $admin_url_parts[ 'host' ] ) ) { return ''; }

		// Get admin origin
		$admin_origin = $admin_url_parts[ 'scheme' ] . '://' . $admin_url_parts[ 'host' ];

		// Maybe add the port
		if ( array_key_exists( 'port', $admin_url_parts ) ) {
			$admin_origin .= ':' . $admin_url_parts[ 'port' ];
		}

		return $admin_origin;
	}

	/**
	 * Get the hosts of other sites that preview pages and preview requests may contact.
	 *
	 * @return  string[]  Host names, where a leading `*.` matches any subdomain.
	 */
	public function get_allowed_hosts() {
		/**
		 * Filter the hosts of other sites that preview pages and preview requests may contact, where a leading `*.` matches any subdomain.
		 *
		 * @since  5.0.0
		 *
		 * @param  array  $hosts  Host names.
		 *
		 * @return array  Host names.
		 */
		$hosts = (array) apply_filters( 'fc_admin_preview_allowed_hosts', array() );

		// Keep valid host names only, as they are added to the content security policy of preview pages
		return array_values( array_filter( $hosts, function( $host ) {
			return is_string( $host ) && 1 === preg_match( '/^(\*\.)?[a-z0-9-]+(\.[a-z0-9-]+)+$/i', $host );
		} ) );
	}



	/**
	 * Add the response headers for preview requests.
	 *
	 * @param   array  $headers  Response headers.
	 *
	 * @return  array  Response headers.
	 */
	public function add_preview_headers( $headers ) {
		// Prevent caching, as preview pages must never be served to visitors
		WC_Cache_Helper::set_nocache_constants();
		$headers = array_merge( $headers, wp_get_nocache_headers() );

		// Keep preview pages out of search engines, and the token out of referrers sent to other domains
		$headers[ 'X-Robots-Tag' ] = 'noindex, nofollow, noarchive';
		$headers[ 'Referrer-Policy' ] = 'same-origin';

		return $headers;
	}

	/**
	 * Replace the frame options and content security policies sent for preview pages with one policy, keeping the directives of other policies.
	 */
	public function replace_security_headers() {
		// Bail if the headers are already sent
		if ( headers_sent() ) { return; }

		// Define directives of the content security policies sent so far
		$policy_directives = array();

		// Iterate headers sent so far
		foreach ( headers_list() as $header ) {
			// Get header name and value
			$header_parts = array_map( 'trim', explode( ':', $header, 2 ) );

			// Skip headers other than content security policies
			if ( 2 !== count( $header_parts ) || 0 !== strcasecmp( $header_parts[ 0 ], 'Content-Security-Policy' ) ) { continue; }

			// Iterate directives of the policy
			foreach ( array_map( 'trim', explode( ';', $header_parts[ 1 ] ) ) as $directive ) {
				// Skip empty directives, and the frame ancestors and connect sources which preview pages set
				if ( '' === $directive || 0 === stripos( $directive, 'frame-ancestors' ) || 0 === stripos( $directive, 'connect-src' ) ) { continue; }

				// Keep the directive
				$policy_directives[] = $directive;
			}
		}

		// Only allow scripts to send requests to this site and allowed hosts, so tracking scripts send nothing from preview pages
		$policy_directives[] = trim( "connect-src 'self' " . implode( ' ', $this->get_allowed_hosts() ) );

		// Only allow the frontend and the admin to load preview pages in a frame, replacing frame options sent by the site and other plugins
		$policy_directives[] = "frame-ancestors 'self' " . $this->get_admin_origin();
		header_remove( 'X-Frame-Options' );

		// Send the policy, replacing the policies sent so far
		header( 'Content-Security-Policy: ' . implode( '; ', $policy_directives ) );
	}

	/**
	 * Add the preview arguments to a URL, so requests to it are also preview requests.
	 *
	 * @param   string  $url  URL, such as the WooCommerce AJAX endpoint URL.
	 *
	 * @return  string  URL with preview arguments.
	 */
	public function add_preview_args_to_url( $url ) {
		// Get URL query arguments
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query_args );

		// Get the preview arguments the URL does not have yet
		$missing_args = array_diff_key( $this->get_preview_args(), $query_args );

		// Bail if the URL already has the preview arguments
		if ( empty( $missing_args ) ) { return $url; }

		// Split off the fragment, so the arguments go into the query string
		$url_parts = explode( '#', $url, 2 );

		// Get query string separator
		$separator = false === strpos( $url_parts[ 0 ], '?' ) ? '?' : '&';

		// Append the arguments directly, as `add_query_arg()` would encode the `%%endpoint%%` placeholder replaced by scripts
		$preview_query = $separator . http_build_query( $missing_args, '', '&', PHP_QUERY_RFC3986 );

		return $url_parts[ 0 ] . $preview_query . ( isset( $url_parts[ 1 ] ) ? '#' . $url_parts[ 1 ] : '' );
	}

	/**
	 * Add the preview arguments to redirects within the frontend, so the frame stays in the preview, like the WordPress Customizer does.
	 *
	 * @param   string  $location  Redirect URL.
	 *
	 * @return  string  Redirect URL.
	 */
	public function maybe_add_preview_args_to_redirect( $location ) {
		// Bail if redirecting outside the frontend: to another site, the admin or the login page
		if ( 0 !== strpos( $location, home_url( '/' ) ) || 0 === strpos( $location, admin_url() ) || 0 === strpos( $location, wp_login_url() ) ) { return $location; }

		return $this->add_preview_args_to_url( $location );
	}



	/**
	 * Disable the prompt to confirm leaving the checkout page with changed field values, as the admin page reloads and replaces the page preview.
	 *
	 * @param   string  $update_before_unload  Whether to prompt before leaving the page, `yes` or `no`.
	 *
	 * @return  string  Whether to prompt before leaving the page, `yes` or `no`.
	 */
	public function disable_update_before_unload( $update_before_unload ) {
		return 'no';
	}

	/**
	 * Change the browser storage keys of the cart fragments script on preview pages, so the dummy cart is stored apart from the visitor's cart.
	 *
	 * @param   string  $key  Browser storage key.
	 *
	 * @return  string  Browser storage key.
	 */
	public function change_cart_fragments_storage_key( $key ) {
		return $key . '_fc_preview';
	}



	/**
	 * Reject requests with a preview token that is no longer valid, such as from a preview left open after its token expired.
	 * Without this, the open preview would continue with the visitor's own session and account.
	 */
	public function maybe_reject_expired_preview_request() {
		// Bail if the request has no preview token
		if ( '' === $this->get_request_token() ) { return; }

		// Bail if the preview token is valid
		if ( $this->is_preview_request() ) { return; }

		// Bail if loading an admin page, which ignores preview tokens
		if ( is_admin() && ! wp_doing_ajax() ) { return; }

		// Stop the request with the expired preview message
		wp_die( esc_html__( 'This preview has expired. Reload the admin page to start a new preview.', 'fluid-checkout' ), esc_html__( 'Preview expired', 'fluid-checkout' ), array( 'response' => 403 ) );
	}

	/**
	 * Get the message shown when an order is placed in the preview.
	 *
	 * @return  string
	 */
	public function get_orders_unavailable_message() {
		return __( 'Orders cannot be placed in the preview.', 'fluid-checkout' );
	}

	/**
	 * Get the message shown when logging in from the preview.
	 *
	 * @return  string
	 */
	public function get_login_unavailable_message() {
		return __( 'Logging in is not available in the preview.', 'fluid-checkout' );
	}

	/**
	 * Stop checkout processing, which WooCommerce shows as an error notice.
	 *
	 * @throws  Exception  Always, as orders cannot be placed from the preview.
	 */
	public function prevent_checkout_processing() {
		// Stop checkout processing with the error notice
		throw new Exception( $this->get_orders_unavailable_message() );
	}

	/**
	 * Stop saving new orders, which WooCommerce catches and logs before the order is created.
	 *
	 * @param   WC_Abstract_Order  $order  Order being saved.
	 *
	 * @throws  Exception  When the order is new, as preview requests must not create orders.
	 */
	public function maybe_prevent_new_order_save( $order ) {
		// Bail if the order already exists, as WooCommerce would add an error note to it when stopping the save
		if ( $order instanceof WC_Abstract_Order && $order->get_id() ) { return; }

		// Stop saving the new order
		throw new Exception( $this->get_orders_unavailable_message() );
	}

	/**
	 * Reject Store API checkout requests, which create and place orders.
	 *
	 * @param   mixed            $result   Response to use instead of dispatching the request, `null` to dispatch it.
	 * @param   WP_REST_Server   $server   REST server.
	 * @param   WP_REST_Request  $request  REST request.
	 *
	 * @return  mixed  REST response, or `null` to dispatch the request.
	 */
	public function maybe_prevent_store_api_checkout( $result, $server, $request ) {
		// Bail if not a Store API checkout request, matched without case like WordPress matches routes
		if ( ! preg_match( '#^/wc/store(/v\d+)?/checkout#i', $request->get_route() ) ) { return $result; }

		return new WP_Error( 'fc_admin_preview_checkout', $this->get_orders_unavailable_message(), array( 'status' => 403 ) );
	}

	/**
	 * Add an error to login form submissions, so WooCommerce and Fluid Checkout login forms stop before authentication.
	 *
	 * @param   WP_Error  $errors  Login errors.
	 *
	 * @return  WP_Error  Login errors.
	 */
	public function add_login_error( $errors ) {
		// Add login error
		$errors->add( 'fc_admin_preview_login', $this->get_login_unavailable_message() );

		return $errors;
	}

	/**
	 * Reject logins from other login forms, as logging in from the preview would change the visitor's own session.
	 *
	 * @param   WP_User|WP_Error|null  $user  Authenticated user, error, or `null` when not authenticated yet.
	 *
	 * @return  WP_Error  Login error.
	 */
	public function prevent_login( $user ) {
		return new WP_Error( 'fc_admin_preview_login', $this->get_login_unavailable_message() );
	}

	/**
	 * Add an error to account registrations, so WooCommerce does not create customers from the preview.
	 *
	 * @param   WP_Error  $errors  Registration errors.
	 *
	 * @return  WP_Error  Registration errors.
	 */
	public function add_registration_error( $errors ) {
		// Add registration error
		$errors->add( 'fc_admin_preview_registration', __( 'Accounts cannot be created in the preview.', 'fluid-checkout' ) );

		return $errors;
	}

	/**
	 * Get the URL that scripts open when adding to cart fails: the preview page that sent the request.
	 *
	 * @param   string  $url  URL to open, the product page by default.
	 *
	 * @return  string  URL to open.
	 */
	public function get_add_to_cart_error_redirect_url( $url ) {
		// Get the page that sent the request, which carries the preview token
		$referer = wp_get_referer();

		return false !== $referer ? $referer : wc_get_cart_url();
	}

	/**
	 * Skip queries that write to the database, so plugins save nothing from preview requests.
	 *
	 * @param   string  $query  Database query.
	 *
	 * @return  string  Database query, or an empty string to skip the query.
	 */
	public function maybe_skip_database_write( $query ) {
		// Bail if the query does not write to the database, also when it starts with comments
		if ( 1 !== preg_match( '/^\s*(\/\*.*?\*\/\s*)*(INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|TRUNCATE|RENAME|CREATE(?!\s+TEMPORARY))\s/is', $query ) ) { return $query; }

		// Return an empty query, which WordPress skips
		return '';
	}

	/**
	 * Block server requests to other sites, so plugins send nothing from preview requests.
	 *
	 * @param   false|array|WP_Error  $preempt  Response to return instead of sending the request, or `false` to send it.
	 * @param   array                 $args     Request arguments.
	 * @param   string                $url      Request URL.
	 *
	 * @return  false|array|WP_Error  Response to return instead of sending the request, or `false` to send it.
	 */
	public function maybe_block_request_to_other_site( $preempt, $args, $url ) {
		// Bail if another filter already answers the request
		if ( false !== $preempt ) { return $preempt; }

		// Get request host
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

		// Bail if the request is sent to this site, such as background task requests
		if ( in_array( $host, array( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( site_url(), PHP_URL_HOST ) ), true ) ) { return $preempt; }

		// Iterate hosts the preview may contact
		foreach ( $this->get_allowed_hosts() as $allowed_host ) {
			// Bail if the request is sent to an allowed host, where `*.` matches any subdomain
			if ( 1 === preg_match( '/^' . str_replace( '\*', '.+', preg_quote( $allowed_host, '/' ) ) . '$/i', $host ) ) { return $preempt; }
		}

		return new WP_Error( 'fc_admin_preview_request_blocked', __( 'Requests to other sites are blocked in the preview.', 'fluid-checkout' ) );
	}



	/**
	 * Define the constants that optimization plugins check to leave a page as it is.
	 * Delayed scripts would run the frame script after other scripts, and combined styles would hide the custom styles that the preview refreshes.
	 */
	public function define_no_optimization_constants() {
		// Iterate constants of Autoptimize and others, WP Rocket and LiteSpeed Cache
		foreach ( array( 'DONOTMINIFY', 'DONOTROCKETOPTIMIZE', 'LITESPEED_NO_OPTM' ) as $constant ) {
			// Skip constants already defined
			if ( defined( $constant ) ) { continue; }

			// Define constant
			define( $constant, true );
		}
	}



	/**
	 * Skip WooCommerce's customer `shutdown` save during `update_order_review` on preview requests.
	 *
	 * The AJAX handler still calls `WC()->customer->save()`, which only updates the in-memory preview session.
	 *
	 * @param  string  $post_data  Serialized checkout form post data from the AJAX request.
	 */
	public function maybe_skip_customer_shutdown_save_on_update_order_review( $post_data ) {
		// Bail if the customer object is not available
		if ( ! function_exists( 'WC' ) || ! WC()->customer instanceof WC_Customer ) { return; }

		// Skip the shutdown save registered when WooCommerce initialized the customer
		remove_action( 'shutdown', array( WC()->customer, 'save' ), 10 );
	}



	/**
	 * Switch the current user to the preview customer: the dummy customer in logged-in mode, or a guest.
	 */
	public function switch_to_preview_customer() {
		// Maybe use the dummy customer in logged-in mode
		if ( self::MODE_LOGGED_IN === $this->get_preview_mode() ) {
			// Cache the dummy user in memory only, so WordPress and WooCommerce load it like a real user
			wp_cache_add_non_persistent_groups( array( 'users' ) );
			wp_cache_set( FluidCheckout_Admin_Preview_Dummy_Data::CUSTOMER_ID, FluidCheckout_Admin_Preview_Dummy_Data::instance()->get_customer_user_data(), 'users' );

			// Switch to the dummy customer
			wp_set_current_user( FluidCheckout_Admin_Preview_Dummy_Data::CUSTOMER_ID );
		}
		// Otherwise, use a guest
		else {
			wp_set_current_user( 0 );
		}
	}

	/**
	 * Get the WooCommerce session customer ID for the preview request.
	 *
	 * @return  string  The dummy customer user ID in logged-in mode, or a guest ID.
	 */
	public function get_preview_customer_id() {
		// Return the dummy customer ID in logged-in mode
		if ( self::MODE_LOGGED_IN === $this->get_preview_mode() ) {
			return (string) FluidCheckout_Admin_Preview_Dummy_Data::CUSTOMER_ID;
		}

		// Derive the guest ID from the preview arguments, so it stays the same across requests and nonces keep working
		return 't_' . substr( md5( wp_json_encode( $this->get_preview_args() ) ), 0, 30 );
	}

	/**
	 * Get the WooCommerce session handler class for preview requests.
	 *
	 * @param   string  $class_name  Session handler class name.
	 *
	 * @return  string  Session handler class name.
	 */
	public function get_session_handler_class( $class_name ) {
		return 'FluidCheckout_Admin_Preview_Session_Handler';
	}



	/**
	 * Get the meta values of the dummy logged-in customer without reading the database.
	 *
	 * @param   mixed   $value     Meta value, `null` to read it from the database.
	 * @param   int     $user_id   User ID.
	 * @param   string  $meta_key  Meta key, or an empty string for all meta values.
	 * @param   bool    $single    Whether a single value is requested.
	 *
	 * @return  mixed  Meta value.
	 */
	public function maybe_get_dummy_customer_meta( $value, $user_id, $meta_key, $single ) {
		// Bail if not the dummy customer
		if ( FluidCheckout_Admin_Preview_Dummy_Data::CUSTOMER_ID !== (int) $user_id ) { return $value; }

		// Get dummy customer meta
		$dummy_meta = FluidCheckout_Admin_Preview_Dummy_Data::instance()->get_customer_meta();

		// Maybe return all meta values, each wrapped in an array like the database results
		if ( '' === $meta_key ) {
			return array_map( function( $meta_value ) { return array( $meta_value ); }, $dummy_meta );
		}

		// Maybe return the meta value, wrapped in an array as WordPress unwraps single values
		if ( array_key_exists( $meta_key, $dummy_meta ) ) {
			return array( $dummy_meta[ $meta_key ] );
		}

		// Return an empty value, as the dummy customer has no other meta
		return $single ? '' : array();
	}

	/**
	 * Skip writing meta values of the dummy logged-in customer to the database.
	 *
	 * @param   null|bool  $check    Whether to skip writing, `null` to write the meta value.
	 * @param   int        $user_id  User ID.
	 *
	 * @return  null|bool  Whether to skip writing.
	 */
	public function maybe_skip_dummy_customer_meta_write( $check, $user_id ) {
		// Bail if not the dummy customer
		if ( FluidCheckout_Admin_Preview_Dummy_Data::CUSTOMER_ID !== (int) $user_id ) { return $check; }

		return true;
	}

	/**
	 * Set the dummy customer fields on the guest customer, as guests have no saved address to fill the checkout fields.
	 */
	public function maybe_set_dummy_guest_customer_fields() {
		// Bail if logged in, as the dummy customer fields come from its saved account meta
		if ( is_user_logged_in() ) { return; }

		// Bail if customer is not available
		if ( ! WC()->customer instanceof WC_Customer ) { return; }

		// Set the fields the customer has properties for, skipping invalid values set through filters
		WC()->customer->set_props( FluidCheckout_Admin_Preview_Dummy_Data::instance()->get_customer_fields() );
	}

	/**
	 * Set the dummy addresses as the new addresses Fluid Checkout restores when a "same as" address checkbox is unchecked, so the address fields are not empty.
	 */
	public function set_dummy_new_address_session_values() {
		// Bail if session is not available
		if ( ! WC()->session instanceof WC_Session ) { return; }

		// Iterate dummy customer fields
		foreach ( FluidCheckout_Admin_Preview_Dummy_Data::instance()->get_customer_fields() as $field_key => $value ) {
			FluidCheckout_Steps::instance()->set_checkout_field_value_to_session( 'save_' . $field_key, $value );
		}
	}

	/**
	 * Set the dummy values of order fields, such as order notes, in the session, where Fluid Checkout and its add-ons read them.
	 */
	public function set_dummy_order_fields_session_values() {
		// Bail if session is not available
		if ( ! WC()->session instanceof WC_Session ) { return; }

		// Iterate dummy order fields
		foreach ( FluidCheckout_Admin_Preview_Dummy_Data::instance()->get_order_fields() as $field_key => $value ) {
			FluidCheckout_Steps::instance()->set_checkout_field_value_to_session( $field_key, $value );
		}
	}

	/**
	 * Get the dummy values of checkout fields the customer has no property for, such as fields added by other plugins.
	 *
	 * @param   mixed   $value  Field value, `null` to get it from the customer.
	 * @param   string  $input  Field key.
	 *
	 * @return  mixed  Field value.
	 */
	public function maybe_get_dummy_checkout_field_value( $value, $input ) {
		// Bail if the value is already set
		if ( null !== $value ) { return $value; }

		// Bail if the customer has a property for the field, already filled with the dummy value
		if ( method_exists( 'WC_Customer', 'get_' . $input ) ) { return $value; }

		// Get dummy customer fields
		$dummy_fields = FluidCheckout_Admin_Preview_Dummy_Data::instance()->get_customer_fields();

		// Bail if not a dummy customer field
		if ( ! array_key_exists( $input, $dummy_fields ) ) { return $value; }

		return $dummy_fields[ $input ];
	}



	/**
	 * Get the keys of session fields, which are saved to the session by their own requests, such as fields on the cart page.
	 *
	 * @return  string[]  Field keys.
	 */
	public function get_session_field_keys() {
		/**
		 * Filter the keys of fields saved to the session by their own requests, whose values the preview sends with each request as the preview session does not keep them.
		 *
		 * @since  5.0.0
		 *
		 * @param  array  $field_keys  Session field keys.
		 *
		 * @return array  Session field keys.
		 */
		return array_values( (array) apply_filters( 'fc_admin_preview_session_field_keys', array() ) );
	}

	/**
	 * Set the values of session fields in the preview page, which the frame script sends with each request, as the preview session does not keep them between requests.
	 */
	public function maybe_set_preview_session_field_values() {
		// Bail if the request has no session field values
		if ( ! isset( $_GET[ self::SESSION_FIELDS_QUERY_ARG ] ) || ! is_array( $_GET[ self::SESSION_FIELDS_QUERY_ARG ] ) ) { return; }

		// Get field values
		$field_values = wc_clean( wp_unslash( $_GET[ self::SESSION_FIELDS_QUERY_ARG ] ) );

		// Iterate session field keys, to ignore values of other fields
		foreach ( $this->get_session_field_keys() as $field_key ) {
			// Skip fields not in the preview page
			if ( ! array_key_exists( $field_key, $field_values ) ) { continue; }

			// Set field value to the session
			FluidCheckout_Steps::instance()->set_checkout_field_value_to_session( $field_key, $field_values[ $field_key ] );
		}
	}



	/**
	 * Treat dummy products as visible in the preview so they can appear as cross-sells.
	 * They stay hidden from the real catalog via `catalog_visibility`.
	 *
	 * @param  bool  $visible     Whether the product is visible.
	 * @param  int   $product_id  Product ID.
	 */
	public function maybe_make_dummy_product_visible( $visible, $product_id ) {
		// Bail if not a dummy product
		if ( ! FluidCheckout_Admin_Preview_Dummy_Data::instance()->is_dummy_product_id( $product_id ) ) { return $visible; }

		return true;
	}

	/**
	 * Get the product type of dummy products, which have no database record to read it from.
	 *
	 * @param   string|false  $product_type  Product type, or `false` to read it from the database.
	 * @param   int           $product_id    Product ID.
	 *
	 * @return  string|false  Product type.
	 */
	public function maybe_get_dummy_product_type( $product_type, $product_id ) {
		// Bail if not a dummy product
		if ( ! FluidCheckout_Admin_Preview_Dummy_Data::instance()->is_dummy_product_id( $product_id ) ) { return $product_type; }

		return 'simple';
	}

	/**
	 * Get the product class of dummy products, which loads them from memory instead of the database.
	 *
	 * @param   string  $class_name    Product class name.
	 * @param   string  $product_type  Product type.
	 * @param   string  $post_type     Post type of the product.
	 * @param   int     $product_id    Product ID.
	 *
	 * @return  string  Product class name.
	 */
	public function maybe_get_dummy_product_class( $class_name, $product_type, $post_type, $product_id ) {
		// Bail if not a dummy product
		if ( ! FluidCheckout_Admin_Preview_Dummy_Data::instance()->is_dummy_product_id( $product_id ) ) { return $class_name; }

		return 'FluidCheckout_Admin_Preview_Dummy_Product';
	}

	/**
	 * Get the properties of the dummy coupon, which loads it from memory instead of the database.
	 *
	 * @param   array|bool  $coupon_props  Coupon properties, or `false` to read the coupon from the database.
	 * @param   mixed       $code          Coupon code.
	 *
	 * @return  array|bool  Coupon properties, or `false` to read the coupon from the database.
	 */
	public function maybe_get_dummy_coupon_props( $coupon_props, $code ) {
		// Bail if not the dummy coupon
		if ( ! is_string( $code ) || FluidCheckout_Admin_Preview_Dummy_Data::COUPON_CODE !== wc_format_coupon_code( $code ) ) { return $coupon_props; }

		return FluidCheckout_Admin_Preview_Dummy_Data::instance()->get_coupon_props();
	}



	/**
	 * Whether the current preview request is the side cart settings canvas.
	 */
	public function is_side_cart_preview_page() {
		// Bail if not a preview request
		if ( ! $this->is_preview_request() ) { return false; }

		return self::SURFACE_SIDE_CART === $this->get_preview_surface();
	}

	/**
	 * Get how many line items the preview cart should have on the current page.
	 */
	public function get_preview_cart_items_limit() {
		// Use a smaller cart on the side cart settings preview so the open drawer stays readable
		if ( $this->is_side_cart_preview_page() ) {
			return self::SIDE_CART_ITEMS_LIMIT;
		}

		return self::CART_ITEMS_LIMIT;
	}

	/**
	 * Get the products for the preview cart: recent catalog products, those that need shipping first, topped up with dummy products.
	 *
	 * @param   int|null  $limit  Maximum products to return, or `null` to use the limit for the current preview page.
	 *
	 * @return  WC_Product[]
	 */
	public function get_preview_cart_products( $limit = null ) {
		// Define product lists
		$shippable_products = array();
		$other_products = array();

		// Use the limit for the current preview page when none was passed
		if ( null === $limit ) {
			$limit = $this->get_preview_cart_items_limit();
		}

		// Define query arguments for recent catalog products, more than needed as some may not be purchasable
		$query_args = array( 'status' => 'publish', 'type' => array( 'simple', 'variable' ), 'stock_status' => 'instock', 'limit' => 10, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids' );

		// Get recent catalog product IDs, products that are not virtual first so recent virtual products cannot hide the shipping step
		$catalog_product_ids = array_unique( array_merge( wc_get_products( array_merge( $query_args, array( 'virtual' => false ) ) ), wc_get_products( $query_args ) ) );

		// Iterate catalog product IDs
		foreach ( $catalog_product_ids as $catalog_product_id ) {
			// Stop when enough products that need shipping are found
			if ( count( $shippable_products ) >= $limit ) { break; }

			// Get product
			$product = wc_get_product( $catalog_product_id );

			// Maybe use the first purchasable variation of variable products
			if ( $product && $product->is_type( 'variable' ) ) {
				$product = $this->get_preview_variation( $product );
			}

			// Skip products that cannot be bought
			if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) { continue; }

			// Maybe add product to the list shown first, so the preview includes the shipping step
			if ( $product->needs_shipping() ) {
				$shippable_products[] = $product;
			}
			// Otherwise, add product to the list of other products
			else {
				$other_products[] = $product;
			}
		}

		// Get catalog products up to the cart items limit
		$products = array_slice( array_merge( $shippable_products, $other_products ), 0, $limit );

		// Iterate dummy product IDs, to top up the cart
		foreach ( array_keys( FluidCheckout_Admin_Preview_Dummy_Data::instance()->get_products() ) as $dummy_product_id ) {
			// Stop when the cart items limit is reached
			if ( count( $products ) >= $limit ) { break; }

			// Get dummy product
			$product = wc_get_product( $dummy_product_id );

			// Maybe add the dummy product, which only loads on preview requests
			if ( $product ) {
				$products[] = $product;
			}
		}

		return $products;
	}

	/**
	 * Get the first variation of a variable product that can be bought and has all its attributes set.
	 *
	 * @param   WC_Product_Variable  $product  Variable product.
	 *
	 * @return  WC_Product_Variation|false  The variation, or `false` when none can be bought.
	 */
	public function get_preview_variation( $product ) {
		// Iterate variations
		foreach ( $product->get_children() as $variation_id ) {
			// Get variation
			$variation = wc_get_product( $variation_id );

			// Skip variations that cannot be bought, or with attributes open to any value
			if ( ! $variation || ! $variation->is_purchasable() || ! $variation->is_in_stock() || in_array( '', $variation->get_variation_attributes(), true ) ) { continue; }

			return $variation;
		}

		return false;
	}

	/**
	 * Get the cart item of a product, in the same shape WooCommerce saves to the session.
	 *
	 * @param   WC_Product  $product   Product or variation.
	 * @param   int         $quantity  Quantity of the product. Defaults to `1`.
	 *
	 * @return  array  Cart item.
	 */
	public function get_session_cart_item( $product, $quantity = 1 ) {
		// Maybe use the parent product ID and the attributes of variations
		if ( $product->is_type( 'variation' ) ) {
			$product_id = $product->get_parent_id();
			$variation_id = $product->get_id();
			$variation = $product->get_variation_attributes();
		}
		// Otherwise, use the product ID without variation
		else {
			$product_id = $product->get_id();
			$variation_id = 0;
			$variation = array();
		}

		return array(
			'key'            => WC()->cart->generate_cart_id( $product_id, $variation_id, $variation ),
			'product_id'     => $product_id,
			'variation_id'   => $variation_id,
			'variation'      => $variation,
			'quantity'       => $quantity,
		);
	}

	/**
	 * Set the preview cart items in the session, before WooCommerce loads the cart from it.
	 * Uses the session instead of `add_to_cart()`, so add-to-cart events are not sent to analytics and marketing plugins.
	 * Rebuilds the cart when switching between the side cart preview (1 item) and other preview pages (full cart).
	 * A short catalog is kept as-is. Comparing only with the page limit never matches in that case, so the cart would be rebuilt on every request.
	 */
	public function maybe_set_preview_cart_items() {
		$limit = $this->get_preview_cart_items_limit();
		$session_cart = WC()->session->get( 'cart', null );

		// Bail if the session already has a cart with the right number of items for this preview page
		if ( null !== $session_cart && count( $session_cart ) === $limit ) { return; }

		// Get the products this page can show. The list is never larger than the limit.
		$products = $this->get_preview_cart_products( $limit );

		// Bail if the catalog cannot fill the limit and the session already has that smaller cart
		// `<=` keeps a short cart, while a cart larger than this page (leaving the full preview for the side cart) still rebuilds
		if ( null !== $session_cart && count( $session_cart ) <= $limit && count( $session_cart ) === count( $products ) ) { return; }

		// Define cart items
		$cart_items = array();

		// Iterate preview cart products
		foreach ( $products as $product ) {
			// Add cart item by its key
			$cart_item = $this->get_session_cart_item( $product );
			$cart_items[ $cart_item[ 'key' ] ] = $cart_item;
		}

		// Set cart items to the session
		WC()->session->set( 'cart', $cart_items );
	}

	/**
	 * Set the shipping methods chosen in the preview, which the frame script sends with each request, as the preview session does not keep them between requests.
	 */
	public function maybe_set_preview_shipping_methods() {
		// Bail if the request has no shipping methods chosen in the preview
		if ( ! isset( $_GET[ self::SHIPPING_METHODS_QUERY_ARG ] ) || ! is_array( $_GET[ self::SHIPPING_METHODS_QUERY_ARG ] ) ) { return; }

		// Set the chosen shipping methods, by package index
		WC()->session->set( 'chosen_shipping_methods', wc_clean( wp_unslash( $_GET[ self::SHIPPING_METHODS_QUERY_ARG ] ) ) );
	}

	/**
	 * Set the dummy coupon as applied in the session, before WooCommerce loads the cart from it, so coupon styles can be previewed.
	 */
	public function maybe_set_preview_applied_coupons() {
		// Bail if coupons are disabled
		if ( ! wc_coupons_enabled() ) { return; }

		// Bail if the session already has applied coupons
		if ( null !== WC()->session->get( 'applied_coupons', null ) ) { return; }

		// Set the dummy coupon as applied
		WC()->session->set( 'applied_coupons', array( FluidCheckout_Admin_Preview_Dummy_Data::COUPON_CODE ) );
	}

	/**
	 * Ensure the preview cart has cross-sell products so Cart and Side cart settings can show that section.
	 *
	 * @param  int[]    $cross_sell_ids  Cross-sell product IDs from cart items.
	 * @param  WC_Cart  $cart            Cart object.
	 */
	public function maybe_get_preview_cross_sell_ids( $cross_sell_ids, $cart ) {
		// Bail if the cart already has cross-sell products from linked product data
		if ( ! empty( $cross_sell_ids ) ) { return $cross_sell_ids; }

		return $this->get_preview_cross_sell_product_ids( $cart );
	}

	/**
	 * Get product IDs to show as cross-sells in the preview cart.
	 * Prefers catalog products that are not already in the cart, then tops up with dummy products.
	 *
	 * @param  WC_Cart  $cart  Cart object.
	 *
	 * @return  int[]
	 */
	public function get_preview_cross_sell_product_ids( $cart ) {
		$limit = $this->get_preview_cross_sells_limit();
		$exclude_ids = array();
		$cross_sell_ids = array();

		// Collect product and variation IDs already in the cart, which WooCommerce also excludes from cross-sells
		if ( $cart && ! $cart->is_empty() ) {
			// Iterate cart items
			foreach ( $cart->get_cart() as $cart_item ) {
				$exclude_ids[] = (int) $cart_item[ 'product_id' ];

				// Maybe also exclude the selected variation
				if ( ! empty( $cart_item[ 'variation_id' ] ) ) {
					$exclude_ids[] = (int) $cart_item[ 'variation_id' ];
				}
			}
		}

		$exclude_ids = array_unique( array_filter( $exclude_ids ) );

		// Prefer recent catalog products that are not already in the cart
		$catalog_product_ids = wc_get_products( array(
			'status'       => 'publish',
			'type'         => array( 'simple', 'variable' ),
			'stock_status' => 'instock',
			'limit'        => $limit + count( $exclude_ids ) + 5,
			'orderby'      => 'date',
			'order'        => 'DESC',
			'return'       => 'ids',
			'exclude'      => $exclude_ids,
		) );

		// Iterate catalog products
		foreach ( $catalog_product_ids as $product_id ) {
			// Stop when enough cross-sells are collected
			if ( count( $cross_sell_ids ) >= $limit ) { break; }

			$product = wc_get_product( $product_id );

			// Skip products that cannot be shown as cross-sells
			if ( ! $product || ! $product->is_visible() || ! $product->is_purchasable() || ! $product->is_in_stock() ) { continue; }

			$cross_sell_ids[] = (int) $product_id;
		}

		// Top up with dummy products when the catalog has too few products outside the cart
		foreach ( array_keys( FluidCheckout_Admin_Preview_Dummy_Data::instance()->get_products() ) as $dummy_product_id ) {
			// Stop when enough cross-sells are collected
			if ( count( $cross_sell_ids ) >= $limit ) { break; }

			// Skip dummy products already used as cart line items
			if ( in_array( (int) $dummy_product_id, $exclude_ids, true ) ) { continue; }

			$cross_sell_ids[] = (int) $dummy_product_id;
		}

		return $cross_sell_ids;
	}

	/**
	 * Get how many cross-sell products to inject into the preview cart.
	 */
	public function get_preview_cross_sells_limit() {
		// Keep the side cart settings preview to two cross-sells so the open drawer stays readable
		if ( $this->is_side_cart_preview_page() ) {
			return self::CROSS_SELLS_LIMIT;
		}

		$limit = absint( FluidCheckout_Settings::instance()->get_option( 'fc_pro_cart_cross_sells_display_items_limit' ) );

		// Use the default when the setting is missing or invalid
		if ( $limit < 1 ) {
			$limit = self::CROSS_SELLS_LIMIT;
		}

		// Cap the value before it is used as a catalog query limit
		return min( $limit, self::CROSS_SELLS_QUERY_LIMIT );
	}

	/**
	 * Cap cross-sells on the side cart settings preview so the open drawer stays readable.
	 *
	 * @param  int  $limit  Cross-sells display limit.
	 */
	public function maybe_limit_side_cart_preview_cross_sells_total( $limit ) {
		// Bail if not the side cart settings preview
		if ( ! $this->is_side_cart_preview_page() ) { return $limit; }

		return self::CROSS_SELLS_LIMIT;
	}



	/**
	 * Calculate the preview cart totals after the cart is loaded from the session.
	 * WooCommerce versions before 10.1.0 save the cart session as the cart loads, so they skip the totals of preview cart items set without them.
	 *
	 * @param   WC_Cart  $cart  The cart object.
	 */
	public function calculate_preview_cart_totals( $cart ) {
		// Calculate totals for the preview cart items
		$cart->calculate_totals();
	}



	/**
	 * Use the preview order factory, which also gets the dummy orders shown on the order received and order pay pages.
	 */
	public function use_preview_order_factory() {
		// Replace the WooCommerce order factory
		WC()->order_factory = new FluidCheckout_Admin_Preview_Order_Factory();
	}

	/**
	 * Wrap the order data store so dummy orders are hydrated in memory when plugins load orders by ID.
	 *
	 * @param   object|string  $store  Data store instance or class name.
	 *
	 * @return  FluidCheckout_Admin_Preview_Order_Data_Store
	 */
	public function wrap_order_data_store( $store ) {
		// Bail if already wrapped, as this filter runs once per WC_Data_Store load.
		if ( $store instanceof FluidCheckout_Admin_Preview_Order_Data_Store ) {
			return $store;
		}

		return new FluidCheckout_Admin_Preview_Order_Data_Store( $store );
	}

	/**
	 * Skip writing post meta values of the dummy orders to the database, as plugins write order meta with post meta functions on the order received page, such as to remember tracked purchases.
	 *
	 * @param   null|bool  $check    Whether to skip writing, `null` to write the meta value.
	 * @param   int        $post_id  Post ID.
	 *
	 * @return  null|bool  Whether to skip writing.
	 */
	public function maybe_skip_dummy_order_meta_write( $check, $post_id ) {
		// Bail if not a dummy order
		if ( ! FluidCheckout_Admin_Preview_Dummy_Data::instance()->is_dummy_order_id( $post_id ) ) { return $check; }

		return true;
	}



	/**
	 * Get the name of the transient that keeps the unsaved settings of a preview token.
	 *
	 * @param   string  $token  Preview token.
	 *
	 * @return  string  Transient name.
	 */
	public function get_draft_transient_name( $token ) {
		return self::DRAFT_TRANSIENT_PREFIX . md5( $token );
	}

	/**
	 * Get the unsaved settings values of the current preview request.
	 *
	 * @return  array  Unsaved settings values by option name.
	 */
	public function get_draft_values() {
		// Maybe read the unsaved settings, once per request
		if ( null === $this->draft_values ) {
			$draft_values = get_transient( $this->get_draft_transient_name( $this->get_request_token() ) );
			$this->draft_values = is_array( $draft_values ) ? $draft_values : array();
		}

		return $this->draft_values;
	}

	/**
	 * Add the unsaved settings values to the effective settings values.
	 *
	 * @param   array  $values  Effective settings values by option name.
	 *
	 * @return  array  Effective settings values with the unsaved values.
	 */
	public function add_draft_values( $values ) {
		return array_merge( $values, $this->get_draft_values() );
	}

	/**
	 * Save the unsaved settings posted from an admin page with the preview for a preview token, so its preview requests show them.
	 */
	public function ajax_save_draft() {
		// Bail if the request nonce is not valid
		check_ajax_referer( self::DRAFT_AJAX_ACTION, 'nonce' );

		// Bail if the current user cannot use the preview
		if ( ! current_user_can( self::CAPABILITY ) ) { wp_send_json_error( null, 403 ); }

		// Get preview token
		$token = isset( $_POST[ 'token' ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'token' ] ) ) : '';

		// Bail if the token is not a valid preview token of the current user
		if ( get_current_user_id() !== $this->get_token_user_id( $token ) ) { wp_send_json_error( null, 403 ); }

		// Get settings fields
		$settings_page = FluidCheckout_Admin_Settings_Page::instance();
		$settings = array();

		// Iterate settings tabs, as all tabs are in the settings form
		foreach ( $settings_page->get_tabs() as $tab => $tab_args ) {
			// Skip separators and tabs without settings to save
			if ( 'tab' !== $tab_args[ 'type' ] || ! $tab_args[ 'show_save_button' ] ) { continue; }

			// Add settings fields of the tab
			$settings = array_merge( $settings, $settings_page->get_saveable_settings( $settings_page->get_tab_settings( $tab ) ) );
		}

		// Keep only the settings of the fields in the form that sent the unsaved settings
		$settings = $settings_page->get_settings_in_form( $settings, $settings_page->get_posted_field_names( $_POST ) );

		// Keep the posted values, sanitized like when saving the settings, until the token expires
		set_transient( $this->get_draft_transient_name( $token ), FluidCheckout_Settings::instance()->get_sanitized_settings_values( $settings ), self::TOKEN_LIFETIME );

		// Send success response
		wp_send_json_success();
	}

}

FluidCheckout_Admin_Preview::instance();
