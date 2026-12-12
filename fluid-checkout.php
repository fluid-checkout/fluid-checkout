<?php
/*
Plugin Name: Fluid Checkout for WooCommerce - Lite
Plugin URI: https://fluidcheckout.com/
Description: The free one-page or multi-step checkout plugin for WooCommerce that helps more shoppers finish their order: easy for new buyers, faster for repeat orders.
Text Domain: fluid-checkout
Domain Path: /languages
Version: 5.0.1-alpha-7
Author: Fluid Checkout
Author URI: https://fluidcheckout.com/
WC requires at least: 6.5
WC tested up to: 11.3
License URI: http://www.gnu.org/licenses/gpl-3.0.html
License: GPLv3

Copyright (C) 2021-2026 Fluid Checkout OÜ

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 3 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program.  If not, see <https://www.gnu.org/licenses/>.
*/

defined( 'ABSPATH' ) || exit;



// Only load if not already loaded
if ( ! class_exists( 'FluidCheckout' ) ) {

	// Plugin activation and deactivation
	require_once plugin_dir_path( __FILE__ ) . 'inc/plugin-activation.php';
	require_once plugin_dir_path( __FILE__ ) . 'inc/plugin-deactivation.php';
	register_activation_hook( __FILE__, array( 'FluidCheckout_Activation', 'on_activation' ) );
	register_deactivation_hook( __FILE__, array( 'FluidCheckout_Deactivation', 'on_deactivation' ) );



	/**
	 * Plugin Main Class.
	 */
	class FluidCheckout {

		// A single instance of this class.
		public static $instances = array();
		public static $directory_path;
		public static $directory_url;
		public static $plugin = 'Fluid Checkout for WooCommerce - Lite';
		public static $plugin_slug = 'fluid-checkout';
		public static $plugin_basename = ''; // Values set at function `set_plugin_vars`
		public static $version = ''; // Values set at function `set_plugin_vars`
		public static $asset_version = ''; // Values set at function `set_plugin_vars`

		/**
		 * Telemetry settings keyed by API URL.
		 *
		 * @var array
		 */
		const TELEMETRY_SETTINGS = array(
			'https://fluidcheckout.com' => array(
				'cron_hook'                       => 'fc_telemetry_weekly',
				'enable_option'                   => 'fc_telemetry_enabled',
				'data_groups_option'              => 'fc_telemetry_data_groups',
				'fingerprint_option'              => 'fc_telemetry_last_fingerprint',
				'last_sent_option'                => 'fc_telemetry_last_sent',
				'send_lock_transient'             => 'fc_telemetry_send_lock',
				'sales_backfill_sent_option'      => 'fc_telemetry_sales_backfill_sent',
				'last_sales_metrics_month_option' => 'fc_telemetry_last_sales_metrics_month',
				'changed_interval'                => WEEK_IN_SECONDS,
				'unchanged_interval'              => 4 * WEEK_IN_SECONDS,
				'disable_constant'                => 'FC_DISABLE_TELEMETRY',
			),
		);

		/**
		 * Hold list of the plugin features to load when initializing.
		 *
		 * @var array
		 */
		private static $features = array();

		/**
		 * User session keys prefix.
		 *
		 * @var string
		 */
		const SESSION_PREFIX = 'fc_';


		/**
		 * Singleton instance function.
		 *
		 * @access public
		 * @static
		 * @return object
		 */
		public static function instance() {
			$calledClass = get_called_class();

			if ( ! array_key_exists( $calledClass, self::$instances ) || self::$instances[ $calledClass ] === null ) {
				self::$instances[ $calledClass ] = new $calledClass();
			}

			return self::$instances[ $calledClass ];
		}



		/**
		 * __construct function.
		 *
		 * @access public
		 * @return void
		 */
		public function __construct() {
			$this->set_plugin_vars();
			$this->load_telemetry_client_class();
			$this->init_telemetry_hooks();
			$this->load_db_migrations();
			$this->load_admin_notices();
			$this->register_features();

			// Declare WooCommerce features compatibility
			add_action( 'before_woocommerce_init', array( $this, 'declare_woocommerce_features_compatibility' ), 10 );

			// Run hooks initialization after all plugins have been loaded
			add_action( 'plugins_loaded', array( $this, 'load_settings' ), 10 );
			add_action( 'plugins_loaded', array( $this, 'hooks' ), 10 );
		}



		/**
		 * Define plugin variables.
		 */
		public function set_plugin_vars() {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';

			self::$directory_path = plugin_dir_path( __FILE__ );
			self::$directory_url  = plugin_dir_url( __FILE__ );
			self::$plugin_basename = plugin_basename( __FILE__ );
			self::$version = get_file_data( __FILE__ , ['Version' => 'Version'], 'plugin')['Version'];
			self::$asset_version = $this->get_assets_version_number();
		}



		/**
		 * Load the telemetry client class file when needed.
		 */
		private function load_telemetry_client_class() {
			self::maybe_register_own_plugins_telemetry();
			self::maybe_register_plugin_settings_telemetry();

			// Bail if class is already loaded
			if ( class_exists( 'FC_Telemetry_Client' ) ) { return; }

			require_once self::$directory_path . 'inc/admin/fc-telemetry-client.php';
		}



		/**
		 * Register this plugin in the telemetry own-plugins map.
		 */
		private static function maybe_register_own_plugins_telemetry() {
			if ( has_filter( 'fc_telemetry_own_plugins', array( __CLASS__, 'set_own_plugins_telemetry_options' ) ) ) {
				return;
			}

			add_filter( 'fc_telemetry_own_plugins', array( __CLASS__, 'set_own_plugins_telemetry_options' ), 10, 2 );
		}



		/**
		 * Register this plugin's active profile settings in the telemetry payload.
		 */
		private static function maybe_register_plugin_settings_telemetry() {
			if ( has_filter( 'fc_telemetry_plugin_settings', array( __CLASS__, 'set_plugin_settings_telemetry' ) ) ) {
				return;
			}

			add_filter( 'fc_telemetry_plugin_settings', array( __CLASS__, 'set_plugin_settings_telemetry' ), 10, 2 );
		}



		/**
		 * Add this plugin to the telemetry own-plugins map.
		 *
		 * @param array       $plugins Own plugins map.
		 * @param string|null $api_url Remote API base URL from the consuming plugin.
		 */
		public static function set_own_plugins_telemetry_options( $plugins, $api_url = null ) {
			// Bail if a specific API URL was requested and it is not this plugin's telemetry API.
			if ( null !== $api_url && ! self::is_own_telemetry_api_url( $api_url ) ) { return $plugins; }

			// Define own plugins options so telemetry can track activation time and optional license hashes when commercial plugins are present.
			$own_plugins = array(
				'fluid-checkout' => array(
					'activation_time_option' => 'fc_plugin_activation_time',
				),
				'fluid-checkout-pro' => array(
					'activation_time_option' => 'fc_pro_plugin_activation_time',
					'license_key_option' => 'fc_pro_license_key',
					'license_key_hash_option' => 'fc_pro_license_key_hash',
					'license_activated_option' => 'fc_pro_license_key_activated',
				),
				'fc-conversion-kit' => array(
					'activation_time_option' => 'fc_kit_plugin_activation_time',
				),
				'fc-paddle-payments' => array(
					'activation_time_option' => 'fc_paddle_plugin_activation_time',
					'license_key_option' => 'fc_paddle_license_key',
					'license_key_hash_option' => 'fc_paddle_license_key_hash',
					'license_activated_option' => 'fc_paddle_license_key_activated',
				),
			);

			return self::merge_own_plugins_telemetry_options( $plugins, $own_plugins );
		}



		/**
		 * Add Lite active-profile settings to the telemetry payload.
		 *
		 * @param array       $plugin_settings Plugin settings keyed by plugin slug.
		 * @param string|null $api_url         Remote API base URL from the consuming plugin.
		 */
		public static function set_plugin_settings_telemetry( $plugin_settings, $api_url = null ) {
			// Bail if a specific API URL was requested and it is not this plugin's telemetry API.
			if ( null !== $api_url && ! self::is_own_telemetry_api_url( $api_url ) ) { return $plugin_settings; }

			// Bail if settings are not available yet
			if ( ! class_exists( 'FluidCheckout_Settings' ) ) { return $plugin_settings; }

			if ( ! is_array( $plugin_settings ) ) {
				$plugin_settings = array();
			}

			$settings = FluidCheckout_Settings::instance();

			$plugin_settings['fluid-checkout'] = array(
				'version'  => self::$version,
				'profile'  => $settings->get_active_profile_slug(),
				'settings' => $settings->get_effective_values(),
			);

			return $plugin_settings;
		}

		/**
		 * Get the primary telemetry API URL for this plugin.
		 *
		 * Returns the remote host used for HTTP requests, including the
		 * `fc_telemetry_api_url` override when `FC_Telemetry_Client` is available.
		 * Config registration still uses the canonical `TELEMETRY_SETTINGS` keys.
		 */
		public static function get_telemetry_api_url() {
			foreach ( array_keys( self::TELEMETRY_SETTINGS ) as $api_url ) {
				$canonical = untrailingslashit( (string) $api_url );

				// Bail early if the telemetry client is unavailable
				if ( ! class_exists( 'FC_Telemetry_Client' ) ) {
					return $canonical;
				}

				return untrailingslashit( (string) FC_Telemetry_Client::get_remote_api_url( $canonical, self::$plugin_slug ) );
			}

			return '';
		}

		/**
		 * Whether an API URL belongs to this plugin's telemetry API (canonical or filtered).
		 *
		 * @param string $api_url Remote API base URL.
		 */
		private static function is_own_telemetry_api_url( $api_url ) {
			$api_url = untrailingslashit( (string) $api_url );

			foreach ( array_keys( self::TELEMETRY_SETTINGS ) as $canonical ) {
				$canonical = untrailingslashit( (string) $canonical );

				if ( $api_url === $canonical ) {
					return true;
				}

				/**
				 * Filters the remote telemetry API base URL.
				 *
				 * @since 5.0.0
				 *
				 * @param string $api_url     Canonical telemetry API base URL.
				 * @param string $plugin_slug Plugin slug. Default `fluid-checkout`.
				 */
				$filtered = untrailingslashit( (string) apply_filters( 'fc_telemetry_api_url', $canonical, self::$plugin_slug ) );

				if ( $api_url === $filtered ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Deep merge own-plugins map entries into an existing map.
		 *
		 * @param array $plugins     Existing own plugins map.
		 * @param array $own_plugins Own plugins entries to merge in.
		 */
		private static function merge_own_plugins_telemetry_options( $plugins, $own_plugins ) {
			foreach ( $own_plugins as $plugin_key => $settings ) {
				if ( isset( $plugins[ $plugin_key ] ) && is_array( $plugins[ $plugin_key ] ) ) {
					$plugins[ $plugin_key ] = array_merge( $plugins[ $plugin_key ], $settings );
				}
				else {
					$plugins[ $plugin_key ] = $settings;
				}
			}

			return $plugins;
		}

		/**
		 * Initialize telemetry hooks.
		 */
		private function init_telemetry_hooks() {
			$this->load_telemetry_client_class();

			if ( ! class_exists( 'FC_Telemetry_Client' ) ) { return; }

			FC_Telemetry_Client::register_telemetry_configs( self::TELEMETRY_SETTINGS );
		}



		/**
		 * Load settings manager.
		 */
		public function load_settings() {
			require_once self::$directory_path . 'inc/abstract-profile-storage.php';
			require_once self::$directory_path . 'inc/settings.php';
		}



		/**
		 * Get the locales to be used for each language variant.
		 */
		public function get_locale_language_variants() {
			/**
			 * Filters the locale used for each language variant when loading translations.
			 *
			 * @since 2.3.2
			 *
			 * @param array $value Value to filter.
			 */
			return apply_filters( 'fc_locale_language_variant', array(
				'de_DE'          => 'de_DE_formal',
				'de_AT'          => 'de_DE_formal',
				'de_CH'          => 'de_DE_formal',
				'de_CH_informal' => 'de_DE_formal',
				'es_AR'          => 'es_ES',
				'es_CL'          => 'es_ES',
				'es_CO'          => 'es_ES',
				'es_CR'          => 'es_ES',
				'es_DO'          => 'es_ES',
				'es_GT'          => 'es_ES',
				'es_MX'          => 'es_ES',
				'es_PE'          => 'es_ES',
				'es_PR'          => 'es_ES',
				'es_UY'          => 'es_ES',
				'es_VE'          => 'es_ES',
				'fa_AF'          => 'fa_IR',
				'fr_CA'          => 'fr_FR',
				'fr_BE'          => 'fr_FR',
				'nl_BE'          => 'nl_NL',
				'nl_NL_formal'   => 'nl_NL',
				'nn_NO'          => 'nb_NO',
				'pt_AO'          => 'pt_PT',
				'pt_PT_ao90'     => 'pt_PT',
				'ta_LK'          => 'ta_IN',
				'zh_HK'          => 'zh_TW',
			) );
		}

		/**
		 * Get main locale for a language variant, or the current locale if no language variant is found.
		 *
		 * @param   string  $locale_variant  The locale variant to get the main locale for.
		 */
		public function get_main_locale_for_language_variant( $locale_variant ) {
			// Initialize locale with the current locale
			$locale = $locale_variant;

			// Define language to load for the language variants.
			$locale_language_variants = $this->get_locale_language_variants();

			// Maybe set locale for the language variant.
			if ( array_key_exists( $locale_variant, $locale_language_variants ) ) {
				$locale = $locale_language_variants[ $locale_variant ];
			}

			return $locale;
		}

		/**
		 * Get the translation file path for the locale, or the main locale for language variants.
		 *
		 * @param  string  $file               Path to the translation file to load.
		 * @param  string  $locale             The locale.
		 * @param  string  $plugin_slug        The plugin slug. Defaults to `null`.
		 * @param  string  $plugin_directory   The plugin directory. Defaults to `null`.
		 */
		public function get_translation_file_path( $file, $locale, $plugin_slug = null, $plugin_directory = null ) {
			// Maybe set plugin slug if not provided
			if ( ! $plugin_slug ) {
				$plugin_slug = self::$plugin_slug;
			}

			// Maybe set plugin directory if not provided
			if ( ! $plugin_directory ) {
				$plugin_directory = self::$directory_path;
			}

			// Initialize variables
			$file_extension = explode( '.', basename( $file ), 2 )[1];
			$main_locale = $this->get_main_locale_for_language_variant( $locale );

			// Define possible translation file paths, in order of priority.
			$translation_file_paths = array(
				// Locale (e.g. de_CH)
				trailingslashit( WP_LANG_DIR ) . $plugin_slug . '/' . $plugin_slug . '-' . $locale . '.' . $file_extension, // safe location
				$plugin_directory . 'languages/' . $plugin_slug . '-' . $locale . '.' . $file_extension, // author location
				trailingslashit( WP_LANG_DIR ) . 'plugins/' . $plugin_slug . '-' . $locale . '.' . $file_extension, // system location

				// Main locale for language variants (e.g. de_DE_formal, when locale is de_CH)
				trailingslashit( WP_LANG_DIR ) . $plugin_slug . '/' . $plugin_slug . '-' . $main_locale . '.' . $file_extension, // safe location
				$plugin_directory . 'languages/' . $plugin_slug . '-' . $main_locale . '.' . $file_extension, // author location
				trailingslashit( WP_LANG_DIR ) . 'plugins/' . $plugin_slug . '-' . $main_locale . '.' . $file_extension, // system location
			);

			// Iterate through the translation file paths
			foreach ( $translation_file_paths as $translation_file_path ) {
				// Skip to next translation file, if file does not exist
				if ( ! file_exists( $translation_file_path ) ) { continue; }

				// Set the translation file path
				$file = $translation_file_path;
				break;
			}

			// Otherwise, return unchanged file path
			return $file;
		}

		/**
		 * Maybe change the translation file path to load the main locale for language variants.
		 *
		 * @param  string  $file    Path to the translation file to load.
		 * @param  string  $domain  The text domain.
		 * @param  string  $locale  The locale. Defaults to `null`.
		 */
		public function maybe_change_translation_file_path( $file, $domain, $locale = null ) {
			// Bail if not loading the plugin text domain.
			if ( self::$plugin_slug !== $domain ) { return $file; }

			// Try get locale from file name, for WordPress versions prior to 6.6.0
			if ( ! $locale ) {
				$domain_locale = explode( '.', basename( $file ), 2 )[0];
				$locale_parts = explode( '-', $domain_locale );
				$locale = end( $locale_parts );
			}

			// Bail if locale is not provided
			if ( ! $locale ) { return $file; }

			// Get whether current file is saved to the system directory
			$is_system_file = false !== strpos( $file, trailingslashit( WP_LANG_DIR ) . 'plugins/' );

			// Bail if custom translation file location, and the custom file exists
			if ( ! $is_system_file && file_exists( $file ) ) { return $file; }

			// Return the correct translation file path
			return $this->get_translation_file_path( $file, $locale, self::$plugin_slug, self::$directory_path );
		}

		/**
		 * Load plugin textdomain.
		 */
		public function load_textdomain() {
			load_plugin_textdomain( self::$plugin_slug, false, self::$plugin_slug . '/languages' );
		}



		/**
		 * Initialize hooks.
		 */
		public function hooks() {
			// Language locale
			add_action( 'load_translation_file', array( $this, 'maybe_change_translation_file_path' ), 100, 3 ); // High priority to override locale files defined from other plugins (ie. Loco Translate at priority `11`)
			add_action( 'after_setup_theme', array( $this, 'load_textdomain' ), 10 );

			// Admin preview
			add_action( 'after_setup_theme', array( $this, 'load_admin_preview' ), 5 ); // Before add-ons load their features at priority `10`, as some read settings while loading

			// REST API base for `fluid-checkout/v1` (before PRO and add-on features at priority `10`+).
			add_action( 'after_setup_theme', array( $this, 'load_rest_api' ), 5 );

			// Load features
			add_action( 'after_setup_theme', array( $this, 'load_features' ), 10 );
			add_action( 'after_setup_theme', array( $this, 'load_plugin_compat_features' ), 10 );
			add_action( 'after_setup_theme', array( $this, 'load_theme_compat_features' ), 10 );

			// Clear cache after upgrading the plugin
			add_action( 'upgrader_process_complete', array( $this, 'clear_cache_on_updates' ), 10, 2 );
		}



		/**
		 * Flush caches when the plugin is successfully updated.
		 * 
		 * @param  object  $upgrader_object  The upgrader object.
		 * @param  array   $options          The options.
		 */
		public static function clear_cache_on_updates( $upgrader_object, $options ) {
			// Bail if necessary options data are not available
			if ( ! is_array( $options ) || ! array_key_exists( 'action', $options ) || ! array_key_exists( 'type', $options ) || ! array_key_exists( 'plugins', $options ) ) { return; }

			// Bail if not updating plugins
			if ( 'update' !== $options[ 'action' ] || 'plugin' !== $options[ 'type' ] || ! is_array( $options[ 'plugins' ] ) ) { return; }

			// Get current plugin path name
			$current_plugin_path_name = plugin_basename( __FILE__ );

			foreach( $options[ 'plugins' ] as $plugin_path_name ) {
				if ( $plugin_path_name === $current_plugin_path_name ) {
					wp_cache_flush();
				}
			}
		}



		/**
		 * Load shared REST API classes for `fluid-checkout/v1`.
		 */
		public function load_rest_api() {
			require_once self::$directory_path . 'inc/rest-api/errors.php';
			require_once self::$directory_path . 'inc/rest-api/v1/abstract-v1-endpoint.php';
		}



		/**
		 * Load the database migrations.
		 */
		public function load_db_migrations() {
			// Bail if migrations class already loaded
			if ( class_exists( 'FluidCheckout_AdminDBMigrations' ) ) { return; }

			// Load class
			require_once self::$directory_path . 'inc/admin/admin-db-migrations.php';
		}

		/**
		 * Load admin notices.
		 */
		private function load_admin_notices() {
			require_once self::$directory_path . 'inc/admin/admin-notices.php';
		}



		/**
		 * Register plugin features.
		 */
		private function register_features() {
			self::$features = array(
				// Utility features
				'FluidCheckout_Utils'                          => array( 'file' => self::$directory_path . 'inc/utils.php' ), // Needs to be loaded before other features that use page helpers.
				'FluidCheckout_RestApiClient'                  => array( 'file' => self::$directory_path . 'inc/rest-api-client.php' ), // Generic HTTP client; loaded for PRO and other features (no singleton).
				'FluidCheckout_Enqueue'                        => array( 'file' => self::$directory_path . 'inc/enqueue.php' ),
				'FluidCheckout_FragmentsRefresh'               => array( 'file' => self::$directory_path . 'inc/fragments-refresh.php' ),
				'FluidCheckout_Validation'                     => array( 'file' => self::$directory_path . 'inc/checkout-validation.php' ),

				// Design templates
				'FluidCheckout_DesignTemplates'                => array( 'file' => self::$directory_path . 'inc/design-templates.php' ),

				// Checkout features
				'FluidCheckout_CheckoutPageTemplate'           => array( 'file' => self::$directory_path . 'inc/checkout-page-template.php' ),
				'FluidCheckout_CheckoutBlock'                  => array( 'file' => self::$directory_path . 'inc/checkout-block.php' ),
				'FluidCheckout_Steps'                          => array( 'file' => self::$directory_path . 'inc/checkout-steps.php' ),
				'FluidCheckout_CouponCodes'                    => array( 'file' => self::$directory_path . 'inc/checkout-coupon-codes.php' ),
				'FluidCheckout_Login'                          => array( 'file' => self::$directory_path . 'inc/checkout-login.php' ),
				'FluidCheckout_CheckoutFields'                 => array( 'file' => self::$directory_path . 'inc/checkout-fields.php' ),
				'FluidCheckout_CheckoutHideOptionalFields'     => array( 'file' => self::$directory_path . 'inc/checkout-hide-optional-fields.php' ),
				'FluidCheckout_CheckoutShippingPhoneField'     => array( 'file' => self::$directory_path . 'inc/checkout-shipping-phone-field.php' ),
				'FluidCheckout_CheckoutWidgetAreas'            => array( 'file' => self::$directory_path . 'inc/checkout-widget-areas.php' ),

				// Cart features
				'FluidCheckout_CartShippingCalculator'         => array( 'file' => self::$directory_path . 'inc/cart-shipping-calculator.php' ),

				// Edit address features
				'FluidCheckout_AccountEditAddress'             => array( 'file' => self::$directory_path . 'inc/account-edit-address.php' ),
			);
		}

		/**
		 * Get the plugin features list.
		 */
		public function get_features_list() {
			return self::$features;
		}



		/**
		 * Get the assets version number.
		 */
		public function get_assets_version_number() {
			$asset_version = '-' . preg_replace( '/\./', '', self::$version );
			// Needs to use `get_option` directly as `FluidCheckout_Settings::get_option()` wrapper function is not available yet
			$min = 'yes' === get_option( 'fc_load_unminified_assets', 'no' )  ? '' : '.min';
			return $asset_version . $min;
		}



		/**
		 * Check whether the admin preview should load for the current request.
		 *
		 * @return  bool
		 */
		public function should_load_admin_preview() {
			// Preview iframe and frontend preview requests, including expired tokens that must be rejected
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preview token is validated after the preview loads.
			if ( isset( $_GET[ 'fc_preview' ] ) ) {
				return true;
			}

			// Preview token sent as a request header when query args were dropped from AJAX or fetch
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Presence check only; token is validated after the preview loads.
			if ( isset( $_SERVER[ 'HTTP_X_FC_PREVIEW' ] ) && '' !== $_SERVER[ 'HTTP_X_FC_PREVIEW' ] ) {
				return true;
			}

			// Preview token on the same-site Referer when a subrequest omitted fc_preview from the URL
			if ( '' !== $this->get_preview_token_from_referer() ) {
				return true;
			}

			// Save unsaved settings for the preview from the settings page
			if ( wp_doing_ajax() ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked when the preview handles the request.
				$action = isset( $_REQUEST[ 'action' ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ 'action' ] ) ) : '';
				if ( 'fc_admin_preview_save_draft' === $action ) {
					return true;
				}
			}

			// Fluid Checkout admin pages, which can output the preview pane
			if ( is_admin() && ! wp_doing_ajax() ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin menu page slug.
				$page = isset( $_GET[ 'page' ] ) ? sanitize_text_field( wp_unslash( $_GET[ 'page' ] ) ) : '';

				// Maybe load it on pages with a Fluid Checkout page slug
				if ( 0 === strpos( $page, 'fluid-checkout' ) ) {
					return true;
				}
			}

			/**
			 * Filter whether to load the admin preview for the current request.
			 *
			 * @since  5.0.0
			 *
			 * @param  bool  $should_load  Whether to load the admin preview.
			 *
			 * @return bool  Whether to load the admin preview.
			 */
			return true === apply_filters( 'fc_should_load_admin_preview', false );
		}

		/**
		 * Get the preview token from the same-site HTTP Referer query string.
		 *
		 * @return  string  The preview token, or an empty string when the referer has none or is not same-site.
		 */
		public function get_preview_token_from_referer() {
			return $this->get_preview_arg_from_referer( 'fc_preview' );
		}

		/**
		 * Get a preview query argument value from the same-site HTTP Referer.
		 *
		 * @param   string  $arg  Query argument name.
		 *
		 * @return  string  The argument value, or an empty string when missing or not same-site.
		 */
		public function get_preview_arg_from_referer( $arg ) {
			// Bail if the request has no referer
			if ( empty( $_SERVER[ 'HTTP_REFERER' ] ) ) { return ''; }

			// Get referer URL
			$referer = esc_url_raw( wp_unslash( $_SERVER[ 'HTTP_REFERER' ] ) );

			// Get hosts to compare
			$referer_host = wp_parse_url( $referer, PHP_URL_HOST );
			$home_host = wp_parse_url( home_url(), PHP_URL_HOST );

			// Bail if the referer is not same-site
			if ( empty( $referer_host ) || empty( $home_host ) || 0 !== strcasecmp( $referer_host, $home_host ) ) { return ''; }

			// Get referer query arguments
			$query = wp_parse_url( $referer, PHP_URL_QUERY );
			if ( ! is_string( $query ) || '' === $query ) { return ''; }

			parse_str( $query, $query_args );

			// Bail if the argument is missing
			if ( empty( $query_args[ $arg ] ) || ! is_string( $query_args[ $arg ] ) ) { return ''; }

			return sanitize_text_field( $query_args[ $arg ] );
		}

		/**
		 * Load the admin preview when {@see should_load_admin_preview()} is true.
		 */
		public function load_admin_preview() {
			// Bail if the admin preview is not needed for this request
			if ( ! $this->should_load_admin_preview() ) { return; }

			// Load admin preview files
			require_once self::$directory_path . 'inc/admin/admin-preview.php';
			require_once self::$directory_path . 'inc/admin/admin-preview-dummy-data.php';
			require_once self::$directory_path . 'inc/admin/admin-preview-dummy-product.php';
			require_once self::$directory_path . 'inc/admin/admin-preview-dummy-order.php';
			require_once self::$directory_path . 'inc/admin/admin-preview-order-data-store.php';
			require_once self::$directory_path . 'inc/admin/admin-preview-order-factory.php';
			require_once self::$directory_path . 'inc/admin/admin-preview-session-handler.php';
		}



		/**
		 * Load the plugin features
		 */
		public function load_features() {
			// Bail if features list is not valid
			if ( ! is_array( self::$features )  ) { return; }

			// Settings page is Lite's own admin screen
			if ( is_admin() ) {
				require_once self::$directory_path . 'inc/admin/admin.php';
			}

			// Checkout features depend on WooCommerce
			if ( ! $this->is_woocommerce_activated() ) { return; }

			// Load each features
			foreach ( self::$features as $feature_key => $feature ) {
				// Load feature file if enabled, file exists, and file is inside our plugin folder
				$file = array_key_exists( 'file', $feature ) ? $feature[ 'file' ] : null;
				if ( file_exists( $file ) && strpos( $file, plugin_dir_path( __FILE__ ) ) === 0 ) {
					require_once $file;
				}
			}
		}



		/**
		 * Load plugins compatibility features.
		 */
		public function load_plugin_compat_features() {
			// Bail if WooCommerce is not available
			if ( ! $this->is_woocommerce_activated() ) { return; }

			// Get active plugins
			$plugins_installed = array_keys( get_plugins() );

			foreach ( $plugins_installed as $plugin_file ) {
				// Skip plugins not activated
				if ( ! is_plugin_active( $plugin_file ) ) { continue; }

				// Get plugin slug
				$plugin_slug = strpos( $plugin_file, '/' ) !== false ? explode( '/', $plugin_file )[0] : explode( '.', $plugin_file )[0];

				// Maybe skip compat file
				/**
				 * Filters whether to load a plugin compatibility class.
				 *
				 * The dynamic portion of the hook name, `$plugin_slug`, refers to the plugin directory
				 * slug (or the plugin file name without `.php` for single-file plugins). Return boolean
				 * `true` to load the compatibility file. Any other value skips it.
				 *
				 * @since 2.0.5
				 *
				 * @param bool $value Value to filter. Default true.
				 */
				if ( true !== apply_filters( 'fc_enable_compat_plugin_' . $plugin_slug, true ) ) { continue; }

				// Get plugin file path
				$plugin_compat_file_path = self::$directory_path . 'inc/compat/plugins/compat-plugin-' . $plugin_slug . '.php';

				// Maybe load plugin's compatibility file, and file is inside our plugin folder
				if ( file_exists( $plugin_compat_file_path ) && strpos( $plugin_compat_file_path, plugin_dir_path( __FILE__ ) ) === 0 ) {
					require_once $plugin_compat_file_path;
				}
			}
		}



		/**
		 * Load themes compatibility features.
		 */
		public function load_theme_compat_features() {
			// Bail if WooCommerce is not available
			if ( ! $this->is_woocommerce_activated() ) { return; }

			// Get currently active theme and child theme
			$theme_slugs = array( get_template(), get_stylesheet() );

			foreach ( $theme_slugs as $theme_slug ) {
				// Maybe skip compat file
				/**
				 * Filters whether to load a theme compatibility class.
				 *
				 * The dynamic portion of the hook name, `$theme_slug`, refers to the active theme
				 * directory name from `get_template()` or `get_stylesheet()`. Return boolean `true` to
				 * load the compatibility file. Any other value skips it.
				 *
				 * @since 2.0.5
				 *
				 * @param bool $value Value to filter. Default true.
				 */
				if ( true !== apply_filters( 'fc_enable_compat_theme_' . $theme_slug, true ) ) { continue; }

				// Get current theme's compatibility file name
				$theme_compat_file_path = self::$directory_path . 'inc/compat/themes/compat-theme-' . $theme_slug . '.php';

				// Maybe load theme's compatibility file, and file is inside our plugin folder
				if ( file_exists( $theme_compat_file_path ) && strpos( $theme_compat_file_path, plugin_dir_path( __FILE__ ) ) === 0 ) {
					require_once $theme_compat_file_path;
				}
			}
		}



		/**
		 * Locate template files from this plugin.
		 * @deprecated Use FluidCheckout_Steps::instance()->locate_template() instead. This will be removed in version 3.0.0
		 * 
		 * @param  string  $template         The template file.
		 * @param  string  $template_name    The template name.
		 * @param  string  $template_path    The template path.
		 */
		public function locate_template( $template, $template_name, $template_path ) {
			// Add deprecation notice
			wc_doing_it_wrong( __FUNCTION__, 'Use FluidCheckout_Steps::instance()->locate_template() instead.', '2.3.0' );

			// Bail if class `FluidCheckout_Steps` is not yet loaded
			if ( ! class_exists( 'FluidCheckout_Steps' ) ) { return $template; }

			return FluidCheckout_Steps::instance()->locate_template( $template, $template_name, $template_path );
		}



		/**
		 * Check if Woocommerce is active on a single install or network wide.
		 */
		public function is_woocommerce_activated() {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			return is_plugin_active( 'woocommerce/woocommerce.php' ) && function_exists( 'WC' );
		}



		/**
		 * Declare compatibility with the WooCommerce features.
		 */
		public function declare_woocommerce_features_compatibility() {
			// Bail if Lite is bundled inside PRO, which declares compatibility from its main plugin file
			if ( class_exists( 'FluidCheckout_PRO_Bundled_Plugins', false ) && FluidCheckout_PRO_Bundled_Plugins::is_lite_loaded_from_bundled() ) { return; }

			// Bail if class not available
			if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) { return; }

			// Declare compatibility with WooCommerce HPOS (High Performance Order Storage)
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}



		/**
		 * Check if a plugin is installed on a single install or network wide.
		 * 
		 * @param  string  $plugin_file   The plugin file name.
		 */
		public function is_plugin_installed( $plugin_file ) {
			$is_installed = file_exists( trailingslashit( WP_PLUGIN_DIR ) . $plugin_file ) || $this->is_plugin_activated( $plugin_file );
			return $is_installed;
		}

		/**
		 * Check if a plugin is active on a single install or network wide.
		 * 
		 * @param  string  $plugin_file   The plugin file name.
		 */
		public function is_plugin_activated( $plugin_file ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			return is_plugin_active( $plugin_file );
		}



		/**
		 * Check if Fluid Checkout PRO is installed on a single install or network wide.
		 */
		public function is_pro_installed() {
			return $this->is_plugin_installed( 'fluid-checkout-pro/fluid-checkout-pro.php' );
		}

		/**
		 * Check if Fluid Checkout PRO is active on a single install or network wide, and loads its features for the current request.
		 */
		public function is_pro_activated() {
			// Bail if PRO is not active
			if ( ! $this->is_plugin_activated( 'fluid-checkout-pro/fluid-checkout-pro.php' ) ) { return false; }

			return $this->should_load_pro_features();
		}

		/**
		 * Check whether the Fluid Checkout PRO features should load for the current request.
		 *
		 * @return  bool
		 */
		public function should_load_pro_features() {
			/**
			 * Filter whether to load the Fluid Checkout PRO features for the current request. Return `false` to run the request with the Lite features only.
			 *
			 * @since  5.1.0
			 *
			 * @param  bool  $should_load  Whether to load the PRO features.
			 *
			 * @return bool  Whether to load the PRO features.
			 */
			return false !== apply_filters( 'fc_should_load_pro_features', true );
		}



		/**
		 * Return the user id passed in or the current user id
		 */
		public function get_user_id( $user_id = null ) {
			// Maybe get current user id
			if ( ! $user_id ) {
				$current_user = wp_get_current_user();
				$user_id = $current_user->ID;
			}

			// Sanitize user id
			$user_id = is_numeric( $user_id ) ? intval( $user_id ) : null;

			return $user_id;
		}



		/**
		 * Get user location on ip geolocation
		 */
		public function get_user_geo_location() {
			// Bail if geolocation class not available
			if ( ! class_exists( 'WC_Geolocation' ) ) { return false; }

			// Get user location information
			$geo      = new WC_Geolocation(); // Get WC_Geolocation instance object
			$user_ip  = $geo->get_ip_address(); // Get user IP
			$user_geo = $geo->geolocate_ip( $user_ip ); // Get geolocated user data.
			$user_geo['country_name'] = array_key_exists( 'country', $user_geo ) && $user_geo['country'] != '' ? WC()->countries->countries[ $user_geo['country'] ] : '';
			$user_geo['ip'] = $user_ip;

			return $user_geo;
		}



		/**
		 * Map an associative array of html attributes to a string of html attributes.
		 *
		 * @param   array  $k  Attributes keys. Will be escaped with `esc_attr`.
		 * @param   array  $v  Attributes values. Will be escaped with `esc_attr`, when passing a URL as the value please provide a escaped string with `esc_url`.
		 *
		 * @return  string     A string that represent the attribute in html format `key="value"` or only `key` when the attribute value is boolean and `true`.
		 */
		public function map_html_attributes( $k, $v ) {
			if ( is_bool( $v ) ) {
				return $v ? esc_attr( $k ) : null;
			}
			return sprintf( '%s="%s"', esc_attr( $k ), esc_attr( $v ) );
		}



		/**
		 * Parse the data from the `post_data` request parameter into an `array`. Alias for the method with the same name from the `FluidCheckout` main class.
		 *
		 * @return  array  Post data for all checkout fields parsed into an `array`.
		 */
		public function get_parsed_posted_data() {
			// Bail if class not available
			if ( ! class_exists( 'FluidCheckout_Steps' ) ) { return; }

			return FluidCheckout_Steps::instance()->get_parsed_posted_data();
		}



		/**
		 * Get object by class name from registered hooks.
		 *
		 * @param   string  $class_name  Class name.
		 *
		 * @return  mixed                The first object for the class found in registered hooks, or `null` if not found.
		 */
		public function get_object_by_class_name_from_hooks( $class_name ) {
			global $wp_filter;

			foreach ( $wp_filter as $tag => $callbacks ) {
				foreach ( $callbacks as $priority => $priority_callbacks) {
					foreach ( $priority_callbacks as $callback ) {
						try {
							// Check target class
							if ( is_array( $callback ) && array_key_exists( 'function', $callback ) && is_array( $callback[ 'function' ] ) && array_key_exists( 0, $callback[ 'function' ] ) && $callback[ 'function' ][0] instanceof $class_name ) {
								return $callback[ 'function' ][0];
							}
						} catch ( Exception $ex ) {
							// Ignore and continue.
						}
					}
				}
			}

			// Return null if not found
			return null;
		}

		/**
		 * Get hook callbacks by class name.
		 *
		 * @param   string  $tag         Hook name.
		 * @param   string  $class_name  Class name.
		 * @param   int     $priority    Hook priority.
		 *
		 * @return  array|bool           Array of hooked functions for the class, or `false` if no functions were found.
		 */
		public function get_hooked_function_for_class( $tag, $class_name, $priority ) {
			global $wp_filter;

			// Bail if hook tag doesn't exist
			if ( ! array_key_exists( $tag, $wp_filter ) ) { return false; }

			$callbacks = $wp_filter[ $tag ]->callbacks;

			// Bail if hook priority doesn't exist
			if ( ! is_array( $callbacks ) || ! array_key_exists( $priority, $callbacks ) ) { return false; }

			$priority_callbacks = $callbacks[ $priority ];

			// Bail if priority callbacks are not on the expected format
			if ( ! is_array( $priority_callbacks ) ) { return false; }

			$class_callbacks = array();

			foreach ( $priority_callbacks as $callback ) {
				// Check target class
				if ( is_array( $callback ) && array_key_exists( 'function', $callback ) && is_array( $callback[ 'function' ] ) && array_key_exists( 0, $callback[ 'function' ] ) && $callback[ 'function' ][0] instanceof $class_name ) {
					$class_callbacks[] = $callback;
				}
			}

			// Return false if no functions hooked
			return $class_callbacks && count( $class_callbacks ) > 0 ? $class_callbacks : false;
		}

		/**
		 * Get hook callbacks by priority.
		 *
		 * @param   string  $tag         Hook name.
		 * @param   int     $priority    Hook priority.
		 *
		 * @return  array|bool           Array of hooked functions for the priority value, or `false` if no functions were found.
		 */
		public function get_hooked_function_for_priority( $tag, $priority ) {
			global $wp_filter;

			// Bail if hook tag doesn't exist
			if ( ! array_key_exists( $tag, $wp_filter ) ) { return false; }

			$callbacks = $wp_filter[ $tag ]->callbacks;

			// Bail if hook priority doesn't exist
			if ( ! is_array( $callbacks ) || ! array_key_exists( $priority, $callbacks ) ) { return false; }

			$priority_callbacks = $callbacks[ $priority ];

			// Return false if no functions hooked
			return $priority_callbacks && count( $priority_callbacks ) > 0 ? $priority_callbacks : false;
		}

		/**
		 * Remove hook callback by class name.
		 *
		 * @param   string  $tag             Hook name.
		 * @param   string  $function_array  Callable array containing the Object and function name.
		 * @param   int     $priority        Hook priority.
		 *
		 * @return  bool                     `true` when the function was found and removed, `false` otherwise.
		 */
		public function remove_filter_for_class( $tag, $function_array, $priority ) {
			// Bail if function_array isn't an array or doens't have 2 string values
			if ( ! is_array( $function_array ) || count( $function_array ) < 2 || ! is_string( $function_array[1] ) ) { return false; }

			$class_name = $function_array[0];
			$function_name = $function_array[1];
			$class_callbacks = $this->get_hooked_function_for_class( $tag, $class_name, $priority );

			// Bail when no hooks found for that class
			if ( ! is_array( $class_callbacks ) ) { return false; }

			foreach ( $class_callbacks as $callback ) {
				if ( $callback['function'][1] == $function_name ) {
					remove_filter( $tag, $callback['function'], $priority );
				}
			}

			return true;
		}

		/**
		 * Remove hook callback by class name (alias for `remove_filter_for_class`).
		 * @see `remove_filter_for_class`
		 *
		 * @param   string  $tag              Hook name.
		 * @param   string  $function_array   Callable array containing the Object and function name.
		 * @param   int     $priority         Hook priority.
		 *
		 * @return  bool                      `true` when the function was found and removed, `false` otherwise.
		 */
		public function remove_action_for_class( $tag, $function_array, $priority ) {
			return $this->remove_filter_for_class( $tag, $function_array, $priority );
		}

		/**
		 * Remove hook callback for anonymous functions (closure).
		 *
		 * @param   string  $tag               Hook name.
		 * @param   int     $priority          Hook priority.
		 * @param   bool    $all_occurencies   Whether to remove all occurencies or only the first one. Defaults to only the first occurency.
		 *
		 * @return  bool                       `true` when the function was found and removed, `false` otherwise.
		 */
		public function remove_filter_for_closure( $tag, $priority, $all_occurencies = false ) {
			// Get callbacks for the priority value
			$priority_callbacks = $this->get_hooked_function_for_priority( $tag, $priority );

			// Bail when no hooks found for that class
			if ( ! is_array( $priority_callbacks ) ) { return false; }

			foreach ( $priority_callbacks as $callback ) {
				if ( $callback['function'] instanceof Closure ) {
					remove_filter( $tag, $callback['function'], $priority );

					// Skip removing other occurencies, when not removing all occurencies
					if ( ! $all_occurencies ) { break; }
				}
			}

			return true;
		}

		/**
		 * Remove hook callback for anonymous functions (closure)(alias for `remove_filter_for_closure`).
		 *
		 * @param   string  $tag               Hook name.
		 * @param   int     $priority          Hook priority.
		 * @param   bool    $all_occurencies   Whether to remove all occurencies or only the first one. Defaults to only the first occurency.
		 *
		 * @return  bool                       `true` when the function was found and removed, `false` otherwise.
		 */
		public function remove_action_for_closure( $tag, $priority, $all_occurencies = false ) {
			return $this->remove_filter_for_closure( $tag, $priority, $all_occurencies );
		}



		/**
		 * Get the plugin version number for this or other plugins.
		 *
		 * @param   string       $main_plugin_file  (optional) The plugin folder and main file name for the plugin to get the version number from. Ie. `woocommerce/woocommerce.php`.
		 *                                          Defaults to main file of this plugin.
		 *
		 * @return  string|bool                     The plugin version number, or `false` of the plugin was not found.
		 */
		public function get_plugin_version( $main_plugin_file = 'fluid-checkout/fluid-checkout.php' ) {
			$plugin_file = trailingslashit( WP_PLUGIN_DIR ) . $main_plugin_file;

			if ( file_exists( $plugin_file ) ) {
				return get_file_data( $plugin_file , ['Version' => 'Version'], 'plugin')['Version'];
			}

			return false;
		}

	}

	FluidCheckout::instance();

}
