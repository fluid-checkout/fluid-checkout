<?php
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Unit test: schema 4 plugin settings profiles in the telemetry payload.
 */
class FluidCheckout_Telemetry_Plugin_Settings_Test extends TestCase {
	use TransactionalTestClassTrait;

	/**
	 * Remove telemetry filters added by this class.
	 */
	public function tearDownInstance() : void {
		remove_filter( 'fc_telemetry_plugin_settings', array( $this, 'add_schema_4_and_legacy_plugin_settings' ), 20 );
		remove_filter( 'fc_telemetry_plugin_settings_profile_types', array( $this, 'filter_profile_types_settings_only' ) );
		remove_filter( 'fc_telemetry_plugin_settings_profile_types', array( $this, 'filter_profile_types_non_array' ) );
		remove_filter( 'fc_settings_effective_values', array( $this, 'filter_effective_values_with_pro_keys' ) );
	}



	/**
	 * Test: a schema 4 profiles list keeps allowed types and sanitizes each row.
	 */
	public function test_schema_4_profile_list_keeps_allowed_profiles() {
		$profiles = FC_Telemetry_Client::sanitize_plugin_settings_profiles_for_telemetry(
			array(
				'version'  => '5.2.0',
				'profiles' => array(
					array(
						'type'    => 'settings',
						'profile' => 'default',
						'values'  => array(
							'fc_checkout_layout' => 'multi-step',
							'fc_license_key'     => 'secret-value',
						),
					),
					array(
						'type'     => 'Design',
						'profile'  => 'Brand Name',
						'settings' => array(
							'primary_color' => '#123456',
						),
					),
					'not-an-array',
				),
			)
		);

		$this->assertCount( 2, $profiles );
		$this->assertSame( 'settings', $profiles[0][ 'type' ] );
		$this->assertSame( 'default', $profiles[0][ 'profile' ] );
		$this->assertSame( 'multi-step', $profiles[0][ 'values' ][ 'fc_checkout_layout' ] );
		$this->assertArrayNotHasKey( 'fc_license_key', $profiles[0][ 'values' ] );
		$this->assertSame( 'design', $profiles[1][ 'type' ] );
		$this->assertSame( 'brand-name', $profiles[1][ 'profile' ] );
		$this->assertSame( '#123456', $profiles[1][ 'values' ][ 'primary_color' ] );
	}

	/**
	 * Test: a legacy schema 3 flat entry becomes one settings profile.
	 */
	public function test_legacy_flat_shape_becomes_settings_profile() {
		$profiles = FC_Telemetry_Client::sanitize_plugin_settings_profiles_for_telemetry(
			array(
				'version'  => '3.0.0',
				'profile'  => 'Store Default',
				'settings' => array(
					'fc_debug_mode' => 'yes',
					'api_key'       => 'secret-key',
				),
			)
		);

		$this->assertCount( 1, $profiles );
		$this->assertSame( 'settings', $profiles[0][ 'type' ] );
		$this->assertSame( 'store-default', $profiles[0][ 'profile' ] );
		$this->assertSame( 'yes', $profiles[0][ 'values' ][ 'fc_debug_mode' ] );
		$this->assertArrayNotHasKey( 'api_key', $profiles[0][ 'values' ] );
	}

	/**
	 * Test: schema 4 profiles are used when a legacy settings map is also present.
	 */
	public function test_schema_4_profiles_win_over_legacy_settings_keys() {
		$profiles = FC_Telemetry_Client::sanitize_plugin_settings_profiles_for_telemetry(
			array(
				'profile'  => 'legacy',
				'settings' => array(
					'fc_debug_mode' => 'yes',
				),
				'profiles' => array(
					array(
						'type'    => 'settings',
						'profile' => 'default',
						'values'  => array(
							'fc_checkout_layout' => 'multi-step',
						),
					),
				),
			)
		);

		$this->assertCount( 1, $profiles );
		$this->assertSame( 'default', $profiles[0][ 'profile' ] );
		$this->assertSame( 'multi-step', $profiles[0][ 'values' ][ 'fc_checkout_layout' ] );
		$this->assertArrayNotHasKey( 'fc_debug_mode', $profiles[0][ 'values' ] );
	}

	/**
	 * Test: unknown profile types are dropped and allowed types are kept.
	 */
	public function test_unknown_profile_type_is_dropped() {
		$profiles = FC_Telemetry_Client::sanitize_plugin_settings_profiles_for_telemetry(
			array(
				'profiles' => array(
					array(
						'type'    => 'settings',
						'profile' => 'default',
						'values'  => array(
							'fc_checkout_layout' => 'multi-step',
						),
					),
					array(
						'type'    => 'unknown',
						'profile' => 'other',
						'values'  => array(
							'foo' => 'bar',
						),
					),
					array(
						'type'    => '',
						'profile' => 'empty',
						'values'  => array(
							'foo' => 'bar',
						),
					),
				),
			)
		);

		$this->assertCount( 1, $profiles );
		$this->assertSame( 'settings', $profiles[0][ 'type' ] );
		$this->assertSame( 'multi-step', $profiles[0][ 'values' ][ 'fc_checkout_layout' ] );
	}



	/**
	 * Test: fc_telemetry_plugin_settings_profile_types can drop a built-in type.
	 */
	public function test_profile_type_filter_can_drop_design() {
		add_filter( 'fc_telemetry_plugin_settings_profile_types', array( $this, 'filter_profile_types_settings_only' ) );

		$profiles = FC_Telemetry_Client::sanitize_plugin_settings_profiles_for_telemetry(
			array(
				'profiles' => array(
					array(
						'type'    => 'settings',
						'profile' => 'default',
						'values'  => array(
							'fc_checkout_layout' => 'multi-step',
						),
					),
					array(
						'type'    => 'design',
						'profile' => 'brand',
						'values'  => array(
							'primary_color' => '#123456',
						),
					),
				),
			)
		);

		$this->assertCount( 1, $profiles );
		$this->assertSame( 'settings', $profiles[0][ 'type' ] );
	}

	/**
	 * Test: a non-array profile type filter falls back to the default types.
	 */
	public function test_invalid_profile_type_filter_keeps_default_types() {
		add_filter( 'fc_telemetry_plugin_settings_profile_types', array( $this, 'filter_profile_types_non_array' ) );

		$profiles = FC_Telemetry_Client::sanitize_plugin_settings_profiles_for_telemetry(
			array(
				'profiles' => array(
					array(
						'type'    => 'design',
						'profile' => 'brand',
						'values'  => array(
							'primary_color' => '#123456',
						),
					),
					array(
						'type'    => 'unknown',
						'profile' => 'other',
						'values'  => array(
							'foo' => 'bar',
						),
					),
				),
			)
		);

		$this->assertCount( 1, $profiles );
		$this->assertSame( 'design', $profiles[0][ 'type' ] );
	}



	/**
	 * Test: the payload builder sends schema 4 profiles and the legacy shape as profiles.
	 */
	public function test_build_plugin_settings_payload_uses_schema_4_profiles() {
		add_filter( 'fc_telemetry_plugin_settings', array( $this, 'add_schema_4_and_legacy_plugin_settings' ), 20, 2 );

		$plugin_settings = FC_Telemetry_Client::build_plugin_settings_payload();

		$this->assertArrayHasKey( 'example-plugin', $plugin_settings );
		$this->assertSame( '1.2.3', $plugin_settings[ 'example-plugin' ][ 'version' ] );
		$this->assertArrayNotHasKey( 'settings', $plugin_settings[ 'example-plugin' ] );
		$this->assertCount( 2, $plugin_settings[ 'example-plugin' ][ 'profiles' ] );
		$this->assertSame( 'settings', $plugin_settings[ 'example-plugin' ][ 'profiles' ][0][ 'type' ] );
		$this->assertSame( 'multi-step', $plugin_settings[ 'example-plugin' ][ 'profiles' ][0][ 'values' ][ 'fc_checkout_layout' ] );
		$this->assertArrayNotHasKey( 'fc_license_key', $plugin_settings[ 'example-plugin' ][ 'profiles' ][0][ 'values' ] );
		$this->assertSame( 'design', $plugin_settings[ 'example-plugin' ][ 'profiles' ][1][ 'type' ] );
		$this->assertNotContains( 'unknown', array_column( $plugin_settings[ 'example-plugin' ][ 'profiles' ], 'type' ) );

		$this->assertArrayHasKey( 'legacy-plugin', $plugin_settings );
		$this->assertSame( '3.0.0', $plugin_settings[ 'legacy-plugin' ][ 'version' ] );
		$this->assertCount( 1, $plugin_settings[ 'legacy-plugin' ][ 'profiles' ] );
		$this->assertSame( 'settings', $plugin_settings[ 'legacy-plugin' ][ 'profiles' ][0][ 'type' ] );
		$this->assertSame( 'store-default', $plugin_settings[ 'legacy-plugin' ][ 'profiles' ][0][ 'profile' ] );
		$this->assertSame( 'yes', $plugin_settings[ 'legacy-plugin' ][ 'profiles' ][0][ 'values' ][ 'fc_debug_mode' ] );
		$this->assertArrayNotHasKey( 'api_key', $plugin_settings[ 'legacy-plugin' ][ 'profiles' ][0][ 'values' ] );
	}



	/**
	 * Test: the fingerprint hashes profile values and changes when those values change.
	 */
	public function test_fingerprint_changes_when_profile_values_change() {
		$values  = array(
			'fc_checkout_layout' => 'multi-step',
		);
		$payload = array(
			'site_domain'     => 'shop.example.com',
			'report_groups'   => array( 'plugin_settings' ),
			'plugin_settings' => array(
				'fluid-checkout' => array(
					'version'  => '5.2.0',
					'profiles' => array(
						array(
							'type'    => 'settings',
							'profile' => 'default',
							'values'  => $values,
						),
					),
				),
			),
		);

		$expected = array(
			'site_domain'     => 'shop.example.com',
			'report_groups'   => array( 'plugin_settings' ),
			'plugin_settings' => array(
				'fluid-checkout' => array(
					'version'  => '5.2.0',
					'profiles' => array(
						array(
							'type'        => 'settings',
							'profile'     => 'default',
							'values_hash' => hash( 'sha256', wp_json_encode( $values ) ),
						),
					),
				),
			),
		);

		$fingerprint = FC_Telemetry_Client::get_telemetry_fingerprint( $payload );

		$this->assertSame( hash( 'sha256', wp_json_encode( $expected ) ), $fingerprint );
		$this->assertSame( $fingerprint, FC_Telemetry_Client::get_telemetry_fingerprint( $payload ) );

		$changed_values = $payload;
		$changed_values[ 'plugin_settings' ][ 'fluid-checkout' ][ 'profiles' ][0][ 'values' ][ 'fc_checkout_layout' ] = 'single-step';
		$this->assertNotSame( $fingerprint, FC_Telemetry_Client::get_telemetry_fingerprint( $changed_values ) );

		$changed_profile = $payload;
		$changed_profile[ 'plugin_settings' ][ 'fluid-checkout' ][ 'profiles' ][0][ 'profile' ] = 'other';
		$this->assertNotSame( $fingerprint, FC_Telemetry_Client::get_telemetry_fingerprint( $changed_profile ) );

		$empty_values = $payload;
		$empty_values[ 'plugin_settings' ][ 'fluid-checkout' ][ 'profiles' ][0][ 'values' ] = array();
		$missing_values = $payload;
		unset( $missing_values[ 'plugin_settings' ][ 'fluid-checkout' ][ 'profiles' ][0][ 'values' ] );
		$this->assertSame(
			FC_Telemetry_Client::get_telemetry_fingerprint( $empty_values ),
			FC_Telemetry_Client::get_telemetry_fingerprint( $missing_values )
		);
		$this->assertNotSame( $fingerprint, FC_Telemetry_Client::get_telemetry_fingerprint( $empty_values ) );
	}



	/**
	 * Test: the Lite entry is a settings profile and omits fc_pro_ keys.
	 */
	public function test_lite_entry_omits_pro_option_keys() {
		$settings = FluidCheckout_Settings::instance();
		$settings->update_raw_option( FluidCheckout_Settings::ACTIVE_PROFILE_OPTION, 'store-default', false );
		add_filter( 'fc_settings_effective_values', array( $this, 'filter_effective_values_with_pro_keys' ) );

		$contributed = FluidCheckout::set_plugin_settings_telemetry( array() );

		$this->assertArrayHasKey( 'fluid-checkout', $contributed );
		$this->assertSame( FluidCheckout::$version, $contributed[ 'fluid-checkout' ][ 'version' ] );
		$this->assertSame( 'settings', $contributed[ 'fluid-checkout' ][ 'profiles' ][0][ 'type' ] );
		$this->assertSame( 'store-default', $contributed[ 'fluid-checkout' ][ 'profiles' ][0][ 'profile' ] );
		$this->assertSame( 'boxed', $contributed[ 'fluid-checkout' ][ 'profiles' ][0][ 'values' ][ 'fc_design_template' ] );
		$this->assertArrayNotHasKey( 'fc_pro_enable_cart_page', $contributed[ 'fluid-checkout' ][ 'profiles' ][0][ 'values' ] );
		$this->assert_no_pro_option_keys( $contributed[ 'fluid-checkout' ][ 'profiles' ][0][ 'values' ] );

		$plugin_settings = FC_Telemetry_Client::build_plugin_settings_payload();

		$this->assertArrayHasKey( 'fluid-checkout', $plugin_settings );
		$this->assertArrayHasKey( 'profiles', $plugin_settings[ 'fluid-checkout' ] );
		$this->assertArrayNotHasKey( 'settings', $plugin_settings[ 'fluid-checkout' ] );
		$this->assertSame( 'settings', $plugin_settings[ 'fluid-checkout' ][ 'profiles' ][0][ 'type' ] );
		$this->assertSame( 'boxed', $plugin_settings[ 'fluid-checkout' ][ 'profiles' ][0][ 'values' ][ 'fc_design_template' ] );
		$this->assert_no_pro_option_keys( $plugin_settings[ 'fluid-checkout' ][ 'profiles' ][0][ 'values' ] );

		$payload = FC_Telemetry_Client::build_telemetry_payload( array( 'plugin_settings' ) );

		$this->assertArrayHasKey( 'schema_version', $payload );
		$this->assertSame( 4, $payload[ 'schema_version' ] );
		$this->assertArrayHasKey( 'fluid-checkout', $payload[ 'plugin_settings' ] );
		$this->assertSame( 'settings', $payload[ 'plugin_settings' ][ 'fluid-checkout' ][ 'profiles' ][0][ 'type' ] );
	}



	/**
	 * Contribute one schema 4 entry and one legacy schema 3 entry.
	 *
	 * @param array       $plugin_settings Plugin settings keyed by plugin slug.
	 * @param string|null $api_url         Remote API base URL from the consuming plugin.
	 */
	public function add_schema_4_and_legacy_plugin_settings( $plugin_settings, $api_url = null ) {
		// Replace a non-array filter value before adding fixtures
		if ( ! is_array( $plugin_settings ) ) {
			$plugin_settings = array();
		}

		$plugin_settings[ 'example-plugin' ] = array(
			'version'  => '1.2.3',
			'profiles' => array(
				array(
					'type'    => 'settings',
					'profile' => 'default',
					'values'  => array(
						'fc_checkout_layout' => 'multi-step',
						'fc_license_key'     => 'secret-value',
					),
				),
				array(
					'type'    => 'design',
					'profile' => 'brand',
					'values'  => array(
						'primary_color' => '#123456',
					),
				),
				array(
					'type'    => 'unknown',
					'profile' => 'other',
					'values'  => array(
						'foo' => 'bar',
					),
				),
			),
		);

		$plugin_settings[ 'legacy-plugin' ] = array(
			'version'  => '3.0.0',
			'profile'  => 'Store Default',
			'settings' => array(
				'fc_debug_mode' => 'yes',
				'api_key'       => 'secret-key',
			),
		);

		return $plugin_settings;
	}



	/**
	 * Limit telemetry profile types to settings.
	 */
	public function filter_profile_types_settings_only() {
		return array( 'settings' );
	}

	/**
	 * Return a non-array so the sanitizer restores the default profile types.
	 */
	public function filter_profile_types_non_array() {
		return 'settings';
	}



	/**
	 * Overlay effective settings with one Lite key and one PRO key.
	 *
	 * @param array $values Effective settings values.
	 */
	public function filter_effective_values_with_pro_keys( $values ) {
		// Replace a non-array filter value before overlaying the fixture keys
		if ( ! is_array( $values ) ) {
			$values = array();
		}

		$values[ 'fc_design_template' ] = 'boxed';
		$values[ 'fc_pro_enable_cart_page' ] = 'yes';

		return $values;
	}



	/**
	 * Assert that no option key uses the PRO prefix.
	 *
	 * @param array $values Settings values from the Lite telemetry entry.
	 */
	private function assert_no_pro_option_keys( $values ) {
		// Iterate option keys contributed by Lite
		foreach ( array_keys( $values ) as $option_key ) {
			$this->assertStringStartsNotWith( 'fc_pro_', (string) $option_key );
		}
	}

}
