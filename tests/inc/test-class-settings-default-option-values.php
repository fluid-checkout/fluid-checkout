<?php
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Unit test: default option values stay finite when gettext calls get_option().
 */
class FluidCheckout_Settings_Default_Option_Values_Test extends TestCase {
	use TransactionalTestClassTrait;

	/**
	 * Test: flushing the defaults cache does not recurse when a gettext filter calls get_option().
	 */
	public function test_gettext_get_option_does_not_recurse_after_defaults_cache_flush() {
		$settings = FluidCheckout_Settings::instance();
		$settings->maybe_register_pre_option_filters();

		$depth     = 0;
		$max_depth = 0;
		$calls     = 0;

		// A gettext filter that reads a saved option, as other plugins do when translating labels.
		$filter = function ( $translation, $text, $domain ) use ( &$depth, &$max_depth, &$calls ) {
			// Only the defaults builder translates this domain while the cache is empty.
			if ( 'woocommerce-points-and-rewards' !== $domain ) {
				return $translation;
			}

			$calls++;
			$depth++;

			if ( $depth > $max_depth ) {
				$max_depth = $depth;
			}

			// Stop re-entering before the process runs out of memory. Without the fix this depth climbs.
			if ( $depth > 5 ) {
				$depth--;
				return $translation;
			}

			get_option( 'some_option' );

			$depth--;

			return $translation;
		};

		add_filter( 'gettext', $filter, 10, 3 );

		// An object cache flush drops the cached defaults map (SQLite Object Cache "Flush Object Cache").
		wp_cache_flush();
		wp_cache_delete( 'default_option_values', FluidCheckout_Settings::CACHE_GROUP );

		try {
			$value = get_option( 'fc_enable_checkout_validation' );
		}
		finally {
			remove_filter( 'gettext', $filter, 10 );
		}

		// Two labels are translated, one after the other. A nested call means get_option() re-entered the builder.
		$this->assertSame( 2, $calls );
		$this->assertSame( 1, $max_depth );
		$this->assertSame( 'yes', $value );

		$defaults = $settings->get_default_option_values();

		$this->assertIsArray( $defaults );
		$this->assertSame( 'yes', $defaults[ 'fc_enable_checkout_validation' ] );
		$this->assertSame( 'boxed', $defaults[ 'fc_design_template' ] );
		$this->assertSame( 'Point:Points', $defaults[ 'wc_points_rewards_points_label' ] );
	}

	/**
	 * Test: a nested settings read during the defaults build does not cache an empty effective map.
	 */
	public function test_nested_settings_get_option_does_not_cache_empty_effective_map() {
		$settings = FluidCheckout_Settings::instance();
		$settings->maybe_register_pre_option_filters();

		$entered         = false;
		$saw_empty_guard = false;

		// A nested Fluid Checkout read, which reaches the re-entrancy guard while defaults are still being built.
		$filter = function ( $translation, $text, $domain ) use ( &$entered, &$saw_empty_guard, $settings ) {
			if ( 'woocommerce-points-and-rewards' !== $domain || $entered ) {
				return $translation;
			}

			$entered = true;

			// The guard returns an empty map. Caching that map would drop unsaved defaults.
			$during_build    = $settings->get_default_option_values();
			$saw_empty_guard = ( array() === $during_build );

			$settings->get_option( 'wc_points_rewards_points_label' );

			return $translation;
		};

		add_filter( 'gettext', $filter, 10, 3 );

		// Drop the defaults cache and any memoized effective map from earlier in this request.
		wp_cache_flush();
		$settings->clear_request_cache();
		wp_cache_delete( 'default_option_values', FluidCheckout_Settings::CACHE_GROUP );

		try {
			$settings->get_default_option_values();
		}
		finally {
			remove_filter( 'gettext', $filter, 10 );
		}

		$this->assertTrue( $entered );
		$this->assertTrue( $saw_empty_guard );

		// Read the stored map, not a request memo left by the nested call.
		$settings->clear_request_cache();
		$effective = $settings->get_stored_effective_values();
		$defaults  = $settings->get_default_option_values();

		$this->assertIsArray( $effective );
		$this->assertArrayHasKey( 'wc_points_rewards_points_label', $effective );
		$this->assertSame( 'Point:Points', $effective[ 'wc_points_rewards_points_label' ] );

		// Iterate code defaults. Each key must still be present after the nested read.
		foreach ( $defaults as $key => $default_value ) {
			$this->assertArrayHasKey( $key, $effective );
		}
	}
}
