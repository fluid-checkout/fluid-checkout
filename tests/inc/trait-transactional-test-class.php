<?php
defined( 'ABSPATH' ) || exit;

trait TransactionalTestClassTrait {

	/**
	 * Start a database transaction.
	 */
	public static function start_database_transaction() : void {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
	}

	/**
	 * Roll back a database transaction.
	 */
	public static function rollback_database_transaction() : void {
		global $wpdb;
		$wpdb->query( 'ROLLBACK' );
	}

	/**
	 * Prepare WooCommerce roles for this test instance.
	 *
	 * Reloads roles from the database (after a previous test may have rolled
	 * them back) and merges WooCommerce capabilities onto the administrator role.
	 */
	public static function prepare_woocommerce_roles() : void {
		global $wp_roles;

		if ( isset( $wp_roles ) && is_object( $wp_roles ) && method_exists( $wp_roles, 'for_site' ) ) {
			$wp_roles->for_site();
		}

		if ( class_exists( 'WC_Install' ) ) {
			WC_Install::create_roles();
		}
	}

	/**
	 * Shared setup logic for transaction start and WooCommerce roles.
	 */
	public function setUp() : void {
		parent::setUp();
		self::start_database_transaction();
		self::prepare_woocommerce_roles();

		if ( method_exists( $this, 'setUpInstance' ) ) {
			$this->setUpInstance();
		}
	}

	/**
	 * Shared teardown logic for transaction rollback.
	 */
	public function tearDown() : void {
		if ( method_exists( $this, 'tearDownInstance' ) ) {
			$this->tearDownInstance();
		}

		self::rollback_database_transaction();
		parent::tearDown();
	}
}
