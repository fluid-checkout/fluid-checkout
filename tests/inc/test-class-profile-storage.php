<?php
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Unit test: profile storage, through the settings profiles.
 */
class FluidCheckout_ProfileStorage_Test extends TestCase {
	use TransactionalTestClassTrait;

	/**
	 * Clear cached values before each test, as the transaction rollback leaves them in the object cache.
	 */
	public function setUpInstance() : void {
		wp_cache_flush();
		FluidCheckout_Settings::instance()->clear_request_cache();
	}

	/**
	 * Clear the context profile and cached values after each test.
	 */
	public function tearDownInstance() : void {
		FluidCheckout_Settings::instance()->set_context_profile( null );
		wp_cache_flush();
		FluidCheckout_Settings::instance()->clear_request_cache();
	}



	/**
	 * Test: profile values round-trip unchanged, including characters that post content filters would change.
	 */
	public function test_profile_values_round_trip() {
		$settings = FluidCheckout_Settings::instance();
		$values = array(
			'fc_phpunit_text'     => 'Quote " and <strong>tag</strong> and \\ backslash',
			'fc_phpunit_list'     => array( 'first', 'second' ),
		);

		$this->assertTrue( $settings->save_profile_values( 'phpunit-round-trip', $values ) );

		// Read the values from the database, not from the cache
		$settings->invalidate_cache();
		$this->assertSame( $values, $settings->get_profile_values( 'phpunit-round-trip' ) );
	}

	/**
	 * Test: missing profiles and empty slugs have no values, and empty slugs are not saved.
	 */
	public function test_missing_profile_has_no_values() {
		$settings = FluidCheckout_Settings::instance();

		$this->assertSame( array(), $settings->get_profile_values( 'phpunit-missing' ) );
		$this->assertSame( array(), $settings->get_profile_values( '' ) );
		$this->assertFalse( $settings->save_profile_values( '', array( 'fc_phpunit_text' => 'value' ) ) );
	}

	/**
	 * Test: the default profile becomes active when saving needs a profile and none is active.
	 */
	public function test_default_profile_set_active_when_none() {
		$settings = FluidCheckout_Settings::instance();
		$settings->set_active_profile( '' );

		$this->assertSame( 'default', $settings->get_or_set_active_profile_slug() );
		$this->assertSame( 'default', $settings->get_active_profile_slug() );
	}

	/**
	 * Test: updating the active profile merges the values, without the site-wide settings.
	 */
	public function test_update_active_profile_values_merges_without_site_wide_keys() {
		$settings = FluidCheckout_Settings::instance();
		$settings->set_active_profile( 'phpunit-active' );
		$settings->save_profile_values( 'phpunit-active', array( 'fc_phpunit_first' => 'one' ) );

		$this->assertTrue( $settings->update_active_profile_values( array( 'fc_phpunit_second' => 'two', 'fc_gaa_google_places_api_key' => 'secret' ) ) );
		$this->assertSame( array( 'fc_phpunit_first' => 'one', 'fc_phpunit_second' => 'two' ), $settings->get_profile_values( 'phpunit-active' ) );
	}

	/**
	 * Test: a context profile overlays its values on the active profile, and context profiles that do not exist are ignored.
	 */
	public function test_context_profile_overlays_active_profile() {
		$settings = FluidCheckout_Settings::instance();
		$settings->set_active_profile( 'phpunit-active' );
		$settings->save_profile_values( 'phpunit-active', array( 'fc_phpunit_first' => 'active', 'fc_phpunit_second' => 'active' ) );
		$settings->save_profile_values( 'phpunit-context', array( 'fc_phpunit_second' => 'context' ) );

		// Overlay the context profile
		$settings->set_context_profile( 'phpunit-context' );
		$values = $settings->get_stored_effective_values();
		$this->assertSame( 'active', $values[ 'fc_phpunit_first' ] );
		$this->assertSame( 'context', $values[ 'fc_phpunit_second' ] );

		// Clear the context profile
		$settings->set_context_profile( null );
		$this->assertSame( 'active', $settings->get_stored_effective_values()[ 'fc_phpunit_second' ] );

		// Ignore a context profile that does not exist
		$settings->set_context_profile( 'phpunit-missing' );
		$this->assertSame( '', $settings->get_context_profile_slug() );
		$this->assertSame( 'active', $settings->get_stored_effective_values()[ 'fc_phpunit_second' ] );
	}

	/**
	 * Test: profile payloads are only written to posts of the profile post type.
	 */
	public function test_payload_only_written_to_profile_posts() {
		$post_id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'PHPUnit post', 'post_content' => 'Original' ) );

		$this->assertFalse( FluidCheckout_Settings::instance()->write_profile_post_content( $post_id, 'Changed' ) );
		$this->assertSame( 'Original', get_post_field( 'post_content', $post_id ) );
	}

	/**
	 * Test: changing the active profile mid-request updates the slug and effective values after the first read.
	 */
	public function test_request_cache_clears_when_active_profile_changes() {
		$settings = FluidCheckout_Settings::instance();
		$settings->set_active_profile( 'phpunit-active-a' );
		$settings->save_profile_values( 'phpunit-active-a', array( 'fc_phpunit_flag' => 'a' ) );
		$settings->save_profile_values( 'phpunit-active-b', array( 'fc_phpunit_flag' => 'b' ) );

		// Prime request memos from the first active profile
		$this->assertSame( 'phpunit-active-a', $settings->get_active_profile_slug() );
		$this->assertSame( 'a', $settings->get_stored_effective_values()[ 'fc_phpunit_flag' ] );

		// Switch active profile in the same request
		$settings->set_active_profile( 'phpunit-active-b' );
		$this->assertSame( 'phpunit-active-b', $settings->get_active_profile_slug() );
		$this->assertSame( 'b', $settings->get_stored_effective_values()[ 'fc_phpunit_flag' ] );
		$this->assertSame( 'b', $settings->get_option( 'fc_phpunit_flag' ) );
	}

	/**
	 * Test: changing the context profile mid-request updates effective values after the first read.
	 */
	public function test_request_cache_clears_when_context_profile_changes() {
		$settings = FluidCheckout_Settings::instance();
		$settings->set_active_profile( 'phpunit-active' );
		$settings->save_profile_values( 'phpunit-active', array( 'fc_phpunit_flag' => 'active' ) );
		$settings->save_profile_values( 'phpunit-context-a', array( 'fc_phpunit_flag' => 'context-a' ) );
		$settings->save_profile_values( 'phpunit-context-b', array( 'fc_phpunit_flag' => 'context-b' ) );

		// Prime request memos with the first context overlay
		$settings->set_context_profile( 'phpunit-context-a' );
		$this->assertSame( 'context-a', $settings->get_stored_effective_values()[ 'fc_phpunit_flag' ] );

		// Switch context profile in the same request
		$settings->set_context_profile( 'phpunit-context-b' );
		$this->assertSame( 'phpunit-context-b', $settings->get_context_profile_slug() );
		$this->assertSame( 'context-b', $settings->get_stored_effective_values()[ 'fc_phpunit_flag' ] );
		$this->assertSame( 'context-b', get_option( 'fc_phpunit_flag' ) );
	}

	/**
	 * Test: saving profile values mid-request updates later `get_option()` reads.
	 */
	public function test_request_cache_clears_when_profile_values_saved() {
		$settings = FluidCheckout_Settings::instance();
		$settings->set_active_profile( 'phpunit-active' );
		$settings->save_profile_values( 'phpunit-active', array( 'fc_phpunit_flag' => 'before' ) );

		// Prime request memos
		$this->assertSame( 'before', $settings->get_option( 'fc_phpunit_flag' ) );

		// Save new values in the same request
		$this->assertTrue( $settings->save_profile_values( 'phpunit-active', array( 'fc_phpunit_flag' => 'after' ) ) );
		$this->assertSame( 'after', $settings->get_option( 'fc_phpunit_flag' ) );
		$this->assertSame( 'after', get_option( 'fc_phpunit_flag' ) );
	}

	/**
	 * Test: `fc_settings_effective_values` still overlays managed reads after the stored map is memoized.
	 */
	public function test_effective_values_filter_still_applies_after_request_memo() {
		$settings = FluidCheckout_Settings::instance();
		$option = 'fc_design_template';
		$settings->set_active_profile( 'phpunit-active' );
		$settings->save_profile_values( 'phpunit-active', array( $option => 'classic' ) );

		// Prime the stored effective request memo
		$this->assertTrue( $settings->is_managed_option( $option ) );
		$this->assertSame( 'classic', $settings->get_stored_effective_values()[ $option ] );

		$filter = function( $values ) use ( $option ) {
			$values = is_array( $values ) ? $values : array();
			$values[ $option ] = 'filtered';
			return $values;
		};
		add_filter( 'fc_settings_effective_values', $filter );

		$this->assertSame( 'filtered', $settings->get_option( $option ) );
		$this->assertSame( 'filtered', get_option( $option ) );
		$this->assertSame( 'classic', $settings->get_stored_effective_values()[ $option ] );

		remove_filter( 'fc_settings_effective_values', $filter );
	}

	/**
	 * Test: unmanaged profile extras are served from a warm effective map without bootstrapping on each read.
	 */
	public function test_unmanaged_profile_extra_served_from_warm_effective_cache() {
		$settings = FluidCheckout_Settings::instance();
		$extra_key = 'phpunit_unmanaged_extra_key';

		$settings->set_active_profile( 'phpunit-active' );
		$settings->save_profile_values(
			'phpunit-active',
			array(
				'fc_phpunit_flag' => 'managed',
				$extra_key        => 'extra-value',
			)
		);

		// Check the extra key is not managed
		$this->assertFalse( $settings->is_managed_option( $extra_key ) );

		// Warm the effective map, then clear only the request memo so the next unmanaged read uses object cache
		$settings->get_stored_effective_values();
		$settings->clear_request_cache();

		$this->assertSame( 'extra-value', get_option( $extra_key ) );
		$this->assertSame( 'extra-value', $settings->get_stored_effective_values_if_cached()[ $extra_key ] );
	}

	/**
	 * Test: repeated unmanaged `get_option()` calls do not run the context profile filter when no callback is added.
	 */
	public function test_unmanaged_get_option_skips_context_filter_without_callbacks() {
		$settings = FluidCheckout_Settings::instance();
		$settings->set_active_profile( 'phpunit-active' );
		$settings->save_profile_values( 'phpunit-active', array( 'fc_phpunit_flag' => 'managed' ) );
		$settings->get_stored_effective_values();

		$before = did_filter( 'fc_settings_context_profile' );
		get_option( 'blogname' );
		get_option( 'blogdescription' );
		get_option( 'admin_email' );
		$after = did_filter( 'fc_settings_context_profile' );

		$this->assertSame( 0, $after - $before );
	}

	/**
	 * Test: a context profile callback added after the first option reads still applies.
	 */
	public function test_context_profile_callback_added_after_first_read_applies() {
		$settings = FluidCheckout_Settings::instance();
		$option = 'fc_checkout_layout';
		$settings->set_active_profile( 'phpunit-active' );
		$settings->save_profile_values( 'phpunit-active', array( $option => 'active' ) );
		$settings->save_profile_values( 'phpunit-context', array( $option => 'context' ) );

		// Read options before any callback sets a context profile
		get_option( 'blogname' );
		$this->assertSame( 'active', get_option( $option ) );

		// Add the context profile callback later in the request
		$callback = function() {
			return 'phpunit-context';
		};
		add_filter( 'fc_settings_context_profile', $callback );

		$this->assertSame( 'phpunit-context', $settings->get_context_profile_slug() );
		$this->assertSame( 'context', get_option( $option ) );

		remove_filter( 'fc_settings_context_profile', $callback );
	}

	/**
	 * Test: a context profile created after it was found missing applies in the same request.
	 */
	public function test_context_profile_created_after_first_read_applies() {
		$settings = FluidCheckout_Settings::instance();
		$option = 'fc_checkout_layout';
		$settings->set_active_profile( 'phpunit-active' );
		$settings->save_profile_values( 'phpunit-active', array( $option => 'active' ) );
		$settings->set_context_profile( 'phpunit-context-new' );

		// Read options before the context profile exists
		$this->assertSame( '', $settings->get_context_profile_slug() );
		$this->assertSame( 'active', get_option( $option ) );

		// Create the context profile in the same request
		$settings->save_profile_values( 'phpunit-context-new', array( $option => 'context' ) );

		$this->assertSame( 'phpunit-context-new', $settings->get_context_profile_slug() );
		$this->assertSame( 'context', get_option( $option ) );
	}

	/**
	 * Test: request memos of the previous site are not reused after the current site ID changes.
	 */
	public function test_request_cache_clears_when_site_changes() {
		global $blog_id;

		$settings = FluidCheckout_Settings::instance();
		$settings->set_active_profile( 'phpunit-site-a' );

		// Prime the active profile memo
		$this->assertSame( 'phpunit-site-a', $settings->get_active_profile_slug() );

		// Change the stored active profile without clearing memos, as another site would have its own value
		$settings->update_raw_option( FluidCheckout_Settings::ACTIVE_PROFILE_OPTION, 'phpunit-site-b', true );
		$this->assertSame( 'phpunit-site-a', $settings->get_active_profile_slug() );

		// Switch the current site ID like `switch_to_blog()` does
		$previous_blog_id = $blog_id;
		$blog_id = $previous_blog_id + 1;
		$slug = $settings->get_active_profile_slug();
		$blog_id = $previous_blog_id;

		$this->assertSame( 'phpunit-site-b', $slug );
	}

}
