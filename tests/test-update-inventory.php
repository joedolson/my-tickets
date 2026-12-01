<?php
/**
 * Tests for mt_update_inventory() function.
 *
 * @package My Tickets
 */

/**
 * Verify mt_update_inventory() correctly manages virtual inventory
 * in both enabled and disabled states, and handles setting changes.
 */
class Tests_My_Tickets_Update_Inventory extends WP_UnitTestCase {
	/**
	 * Set up test fixtures.
	 */
	public function set_up() {
		parent::set_up();
		// Clear any cached settings.
		wp_cache_flush();
		// Force settings cache refresh.
		mt_get_settings( '', true );
	}

	/**
	 * Clean up after tests.
	 */
	public function tear_down() {
		parent::tear_down();
		// Clear cached settings and virtual inventory.
		wp_cache_flush();
		delete_post_meta_by_key( '_mt_virtual_inventory' );
	}

	/**
	 * Create an event with ticket configuration.
	 *
	 * @return int Event ID.
	 */
	private function create_event() {
		$event_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_type'   => 'post',
			)
		);

		update_post_meta(
			$event_id,
			'_mt_registration_options',
			array(
				'counting_method' => 'discrete',
				'total'           => 100,
				'prices'          => array(
					'standard' => array(
						'label'   => 'Standard',
						'price'   => 25,
						'tickets' => 50,
						'sold'    => 0,
						'close'   => '',
					),
					'vip'      => array(
						'label'   => 'VIP',
						'price'   => 50,
						'tickets' => 50,
						'sold'    => 0,
						'close'   => '',
					),
				),
			)
		);

		return $event_id;
	}

	/**
	 * Test mt_update_inventory() initializes virtual inventory when empty.
	 */
	public function test_update_inventory_initializes_virtual_inventory() {
		$event_id = $this->create_event();

		// Virtual inventory should not exist yet.
		$initial = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		$this->assertEmpty( $initial );

		// Add tickets to virtual inventory.
		mt_update_inventory( $event_id, 'standard', 5 );

		$inventory = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		$this->assertIsArray( $inventory );
		$this->assertSame( 5, $inventory['standard'] );
	}

	/**
	 * Test mt_update_inventory() increments existing virtual inventory.
	 */
	public function test_update_inventory_increments_existing() {
		$event_id = $this->create_event();

		// Add initial tickets.
		mt_update_inventory( $event_id, 'standard', 5 );

		// Add more tickets.
		mt_update_inventory( $event_id, 'standard', 3 );

		$inventory = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		$this->assertSame( 8, $inventory['standard'] );
	}

	/**
	 * Test mt_update_inventory() decrements virtual inventory.
	 */
	public function test_update_inventory_decrements() {
		$event_id = $this->create_event();

		// Add tickets.
		mt_update_inventory( $event_id, 'standard', 10 );

		// Remove some tickets (negative count).
		mt_update_inventory( $event_id, 'standard', -3 );

		$inventory = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		$this->assertSame( 7, $inventory['standard'] );
	}

	/**
	 * Test mt_update_inventory() does not go below zero.
	 */
	public function test_update_inventory_does_not_go_below_zero() {
		$event_id = $this->create_event();

		// Add tickets.
		mt_update_inventory( $event_id, 'standard', 5 );

		// Try to remove more than available.
		mt_update_inventory( $event_id, 'standard', -10 );

		$inventory = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		$this->assertSame( 0, $inventory['standard'] );
	}

	/**
	 * Test mt_update_inventory() does not initialize with negative values.
	 */
	public function test_update_inventory_cannot_initialize_with_negative() {
		$event_id = $this->create_event();

		// Try to initialize with negative count.
		mt_update_inventory( $event_id, 'standard', -5 );

		$inventory = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		// Should not create the entry for standard.
		$this->assertFalse( isset( $inventory['standard'] ) );
	}

	/**
	 * Test mt_update_inventory() handles multiple ticket types independently.
	 */
	public function test_update_inventory_handles_multiple_types() {
		$event_id = $this->create_event();

		// Add tickets for different types.
		mt_update_inventory( $event_id, 'standard', 5 );
		mt_update_inventory( $event_id, 'vip', 3 );

		$inventory = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		$this->assertSame( 5, $inventory['standard'] );
		$this->assertSame( 3, $inventory['vip'] );
	}

	/**
	 * Test mt_update_inventory() updates one type without affecting another.
	 */
	public function test_update_inventory_does_not_affect_other_types() {
		$event_id = $this->create_event();

		// Add tickets for both types.
		mt_update_inventory( $event_id, 'standard', 10 );
		mt_update_inventory( $event_id, 'vip', 5 );

		// Update only standard.
		mt_update_inventory( $event_id, 'standard', 2 );

		$inventory = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		$this->assertSame( 12, $inventory['standard'] );
		$this->assertSame( 5, $inventory['vip'] );
	}

	/**
	 * Test mt_update_inventory() with zero count creates the entry.
	 */
	public function test_update_inventory_zero_count_on_init() {
		$event_id = $this->create_event();

		// Initialize with zero (not negative, so should work per positive check).
		mt_update_inventory( $event_id, 'standard', 0 );

		$inventory = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		// Count of 0 should not initialize because the condition is 'count > 0'.
		$this->assertFalse( isset( $inventory['standard'] ) );
	}

	/**
	 * Test mt_update_inventory() with large positive numbers.
	 */
	public function test_update_inventory_handles_large_numbers() {
		$event_id = $this->create_event();

		// Add a large number of tickets.
		mt_update_inventory( $event_id, 'standard', 999999 );

		$inventory = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		$this->assertSame( 999999, $inventory['standard'] );

		// Add more.
		mt_update_inventory( $event_id, 'standard', 1 );

		$inventory = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		$this->assertSame( 1000000, $inventory['standard'] );
	}

	/**
	 * Test mt_update_inventory() with reserved inventory (held in carts).
	 */
	public function test_update_inventory_simulates_cart_hold() {
		$event_id = $this->create_event();

		// Simulate multiple customers adding tickets to their carts.
		mt_update_inventory( $event_id, 'standard', 5 ); // Customer 1 adds 5.
		mt_update_inventory( $event_id, 'standard', 3 ); // Customer 2 adds 3.
		mt_update_inventory( $event_id, 'standard', 2 ); // Customer 3 adds 2.

		$inventory = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		$this->assertSame( 10, $inventory['standard'] );

		// Now simulate customer 2 completing checkout and removing from virtual inventory.
		mt_update_inventory( $event_id, 'standard', -3 );

		$inventory = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		$this->assertSame( 7, $inventory['standard'] );
	}

	/**
	 * Test mt_update_inventory() when setting is disabled (virtual_inventory off).
	 */
	public function test_update_inventory_still_records_when_setting_disabled() {
		$event_id = $this->create_event();

		// Disable virtual inventory setting.
		$options                 = mt_get_settings();
		$options['mt_inventory'] = 'actual';
		update_option( 'mt_settings', $options );

		// Virtual inventory should still be updateable at the database level.
		mt_update_inventory( $event_id, 'standard', 5 );

		$inventory = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		$this->assertSame( 5, $inventory['standard'] );

		// But mt_check_inventory should ignore it when checking 'auto'.
		$check = mt_check_inventory( $event_id, 'standard', 'auto' );
		// When virtual setting is 'actual', should not subtract virtual inventory.
		// So available should be full 50 - 0 (actual sold).
		$this->assertSame( 50, $check['available'] );
	}

	/**
	 * Test mt_update_inventory() when setting is enabled (virtual_inventory on).
	 */
	public function test_update_inventory_affects_check_when_enabled() {
		$event_id = $this->create_event();

		// Enable virtual inventory setting.
		$options                 = mt_get_settings( '', true );
		$options['mt_inventory'] = 'virtual';
		update_option( 'mt_settings', $options );

		// Add to virtual inventory.
		mt_update_inventory( $event_id, 'standard', 10 );

		// Now check inventory with 'auto' - should subtract virtual.
		$check = mt_check_inventory( $event_id, 'standard', 'auto' );
		// Available should be 50 - 10 (held in virtual inventory).
		$this->assertSame( 40, $check['available'] );
	}

	/**
	 * Test changing setting from actual to virtual with active carts.
	 */
	public function test_update_inventory_setting_change_actual_to_virtual() {
		$event_id = $this->create_event();

		// Start with actual inventory.
		$options                 = mt_get_settings( '', true );
		$options['mt_inventory'] = 'actual';
		update_option( 'mt_settings', $options );

		// Add to virtual inventory (simulating carts added during 'actual' mode).
		mt_update_inventory( $event_id, 'standard', 15 );

		// Check inventory - should show full availability since virtual is ignored.
		$check1 = mt_check_inventory( $event_id, 'standard', 'auto' );
		$this->assertSame( 50, $check1['available'] );

		// Now change setting to virtual.
		$options                 = mt_get_settings( '', true );
		$options['mt_inventory'] = 'virtual';
		update_option( 'mt_settings', $options );

		// Check inventory again - now should account for virtual inventory.
		$check2 = mt_check_inventory( $event_id, 'standard', 'auto' );
		$this->assertSame( 35, $check2['available'] );
	}

	/**
	 * Test changing setting from virtual to actual with active carts.
	 */
	public function test_update_inventory_setting_change_virtual_to_actual() {
		$event_id = $this->create_event();

		// Start with virtual inventory enabled.
		$options                 = mt_get_settings( '', true );
		$options['mt_inventory'] = 'virtual';
		update_option( 'mt_settings', $options );

		// Add to virtual inventory (customers have tickets in carts).
		mt_update_inventory( $event_id, 'standard', 20 );

		// Check inventory - should account for virtual hold.
		$check1 = mt_check_inventory( $event_id, 'standard', 'auto' );
		$this->assertSame( 30, $check1['available'] );

		// Now disable virtual inventory (switch to actual).
		$options                 = mt_get_settings( '', true );
		$options['mt_inventory'] = 'actual';
		update_option( 'mt_settings', $options );

		// Check inventory again - should ignore virtual inventory.
		$check2 = mt_check_inventory( $event_id, 'standard', 'auto' );
		$this->assertSame( 50, $check2['available'] );

		// But the virtual inventory data is still there.
		$inventory = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		$this->assertSame( 20, $inventory['standard'] );
	}

	/**
	 * Test multiple events with virtual inventory independently managed.
	 */
	public function test_update_inventory_multiple_events_independent() {
		$event1 = $this->create_event();
		$event2 = $this->create_event();

		// Add inventory to event 1.
		mt_update_inventory( $event1, 'standard', 5 );

		// Add inventory to event 2.
		mt_update_inventory( $event2, 'standard', 10 );

		// Verify they're independent.
		$inventory1 = get_post_meta( $event1, '_mt_virtual_inventory', true );
		$inventory2 = get_post_meta( $event2, '_mt_virtual_inventory', true );

		$this->assertSame( 5, $inventory1['standard'] );
		$this->assertSame( 10, $inventory2['standard'] );
	}

	/**
	 * Test mt_update_inventory() persists across multiple updates.
	 */
	public function test_update_inventory_persists_data() {
		$event_id = $this->create_event();

		// First update.
		mt_update_inventory( $event_id, 'standard', 3 );
		mt_update_inventory( $event_id, 'vip', 2 );

		// Get data and verify persistence.
		$inventory1 = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		$this->assertSame( 3, $inventory1['standard'] );
		$this->assertSame( 2, $inventory1['vip'] );

		// Second update (new call, same event).
		mt_update_inventory( $event_id, 'standard', 2 );

		// Verify previous data is retained and updated.
		$inventory2 = get_post_meta( $event_id, '_mt_virtual_inventory', true );
		$this->assertSame( 5, $inventory2['standard'] );
		$this->assertSame( 2, $inventory2['vip'] );
	}

	/**
	 * Test mt_update_inventory() with checkout scenario (add then remove).
	 */
	public function test_update_inventory_checkout_flow() {
		$event_id                = $this->create_event();
		$options                 = mt_get_settings( '', true );
		$options['mt_inventory'] = 'virtual';
		update_option( 'mt_settings', $options );

		// Initial state: 50 standard tickets available.
		$initial = mt_check_inventory( $event_id, 'standard', false );
		$this->assertSame( 50, $initial['available'] );

		// Customer 1 adds 2 tickets to cart.
		mt_update_inventory( $event_id, 'standard', 2 );
		$after_add = mt_check_inventory( $event_id, 'standard', 'auto' );
		$this->assertSame( 48, $after_add['available'] );

		// Customer 1 completes checkout.
		mt_update_inventory( $event_id, 'standard', -2 );
		$after_checkout = mt_check_inventory( $event_id, 'standard', 'auto' );
		$this->assertSame( 50, $after_checkout['available'] );
	}

	/**
	 * Test mt_update_inventory() with concurrent carts scenario.
	 */
	public function test_update_inventory_concurrent_carts() {
		$event_id                = $this->create_event();
		$options                 = mt_get_settings( '', true );
		$options['mt_inventory'] = 'virtual';
		update_option( 'mt_settings', $options );

		// Customer 1: Add 5 standard tickets.
		mt_update_inventory( $event_id, 'standard', 5 );
		$check1 = mt_check_inventory( $event_id, 'standard', 'auto' );
		$this->assertSame( 45, $check1['available'] );

		// Customer 2: Add 10 standard tickets.
		mt_update_inventory( $event_id, 'standard', 10 );
		$check2 = mt_check_inventory( $event_id, 'standard', 'auto' );
		$this->assertSame( 35, $check2['available'] );

		// Customer 1 abandons cart (remove 5).
		mt_update_inventory( $event_id, 'standard', -5 );
		$check3 = mt_check_inventory( $event_id, 'standard', 'auto' );
		$this->assertSame( 40, $check3['available'] );

		// Customer 2 completes checkout (remove 10).
		mt_update_inventory( $event_id, 'standard', -10 );
		$check4 = mt_check_inventory( $event_id, 'standard', 'auto' );
		$this->assertSame( 50, $check4['available'] );
	}

	/**
	 * Test mt_update_inventory() with actual sold tickets (inventory method: event).
	 */
	public function test_update_inventory_with_event_counting_method() {
		$event_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_type'   => 'post',
			)
		);

		update_post_meta(
			$event_id,
			'_mt_registration_options',
			array(
				'counting_method' => 'event',
				'total'           => 100,
				'prices'          => array(
					'standard' => array(
						'label'   => 'Standard',
						'price'   => 25,
						'tickets' => 50,
						'sold'    => 0,
						'close'   => '',
					),
				),
			)
		);

		$options                 = mt_get_settings( '', true );
		$options['mt_inventory'] = 'virtual';
		update_option( 'mt_settings', $options );

		// Add to virtual inventory.
		mt_update_inventory( $event_id, 'standard', 15 );

		// Check inventory respects counting method.
		$check = mt_check_inventory( $event_id, 'standard', 'auto' );
		$this->assertSame( 35, $check['available'] );
	}

	/**
	 * Test mt_update_inventory() does not affect real 'sold' counter.
	 */
	public function test_update_inventory_does_not_modify_sold_count() {
		$event_id = $this->create_event();

		// Update virtual inventory.
		mt_update_inventory( $event_id, 'standard', 10 );

		// Verify 'sold' in registration options is unchanged.
		$registration = get_post_meta( $event_id, '_mt_registration_options', true );
		$this->assertSame( 0, $registration['prices']['standard']['sold'] );
	}

	/**
	 * Test mt_update_inventory() handles type as separate key in virtual inventory.
	 */
	public function test_update_inventory_type_as_key() {
		$event_id = $this->create_event();

		// Add inventory for specific type.
		mt_update_inventory( $event_id, 'section-a', 5 );
		mt_update_inventory( $event_id, 'section-b', 3 );

		$inventory = get_post_meta( $event_id, '_mt_virtual_inventory', true );

		// Verify keys match the type strings exactly.
		$this->assertArrayHasKey( 'section-a', $inventory );
		$this->assertArrayHasKey( 'section-b', $inventory );
		$this->assertSame( 5, $inventory['section-a'] );
		$this->assertSame( 3, $inventory['section-b'] );
	}
}
