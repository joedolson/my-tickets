<?php
/**
 * Tests for mt_event_status() function.
 *
 * @package My Tickets
 */

/**
 * Verify mt_event_status() correctly returns event ticket availability status.
 */
class Tests_My_Tickets_Event_Status extends WP_UnitTestCase {
	/**
	 * Create a valid event with ticket configuration.
	 *
	 * @return int Event ID.
	 */
	private function create_valid_event() {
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
				),
			)
		);

		return $event_id;
	}

	/**
	 * Test mt_event_status() returns empty string when no event_id is provided.
	 */
	public function test_event_status_returns_empty_with_no_event_id() {
		$result = mt_event_status( 0 );

		$this->assertSame( '', $result );
	}

	/**
	 * Test mt_event_status() returns empty string when no event_id is provided (default parameter).
	 */
	public function test_event_status_returns_empty_with_default_no_event_id() {
		$result = mt_event_status();

		$this->assertSame( '', $result );
	}

	/**
	 * Test mt_event_status() returns empty string when event has no pricing information.
	 */
	public function test_event_status_returns_empty_with_no_pricing() {
		$event_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		update_post_meta(
			$event_id,
			'_mt_registration_options',
			array(
				'counting_method' => 'discrete',
				'total'           => 100,
				'prices'          => array(),
			)
		);

		$result = mt_event_status( $event_id );

		$this->assertSame( '', $result );
	}

	/**
	 * Test mt_event_status() returns empty string when no total is set.
	 */
	public function test_event_status_returns_empty_with_no_total() {
		$event_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		update_post_meta(
			$event_id,
			'_mt_registration_options',
			array(
				'counting_method' => 'discrete',
				'prices'          => array(
					'standard' => array(
						'label'   => 'Standard',
						'price'   => 25,
						'tickets' => 50,
					),
				),
			)
		);

		$result = mt_event_status( $event_id );

		$this->assertSame( '', $result );
	}

	/**
	 * Test mt_event_status() returns empty string when form is hidden.
	 */
	public function test_event_status_returns_empty_when_form_hidden() {
		$event_id = $this->create_valid_event();

		update_post_meta( $event_id, '_mt_hide_registration_form', 'true' );

		$result = mt_event_status( $event_id );

		$this->assertSame( '', $result );
	}

	/**
	 * Test mt_event_status() returns empty string for general admission events.
	 */
	public function test_event_status_returns_empty_for_general_admission() {
		$event_id = $this->create_valid_event();

		update_post_meta(
			$event_id,
			'_mc_event_data',
			array( 'general_admission' => 'on' )
		);

		$result = mt_event_status( $event_id );

		$this->assertSame( '', $result );
	}

	/**
	 * Test mt_event_status() returns status string with available tickets.
	 */
	public function test_event_status_returns_tickets_remaining() {
		$event_id = $this->create_valid_event();

		$result = mt_event_status( $event_id );

		// Should contain "tickets remaining" or a number.
		$this->assertNotSame( '', $result );
		$this->assertTrue(
			strpos( $result, 'tickets remaining' ) !== false || is_numeric( wp_strip_all_tags( $result ) ),
			'Status should contain "tickets remaining" or a number'
		);
	}

	/**
	 * Test mt_event_status() returns "Sold out" when no tickets available.
	 */
	public function test_event_status_returns_sold_out_when_no_inventory() {
		$event_id = $this->create_valid_event();

		// Set inventory to 0.
		update_post_meta(
			$event_id,
			'_mt_registration_options',
			array(
				'counting_method' => 'discrete',
				'total'           => 50,
				'prices'          => array(
					'standard' => array(
						'label'   => 'Standard',
						'price'   => 25,
						'tickets' => 50,
						'sold'    => 50,
						'close'   => '',
					),
				),
			)
		);

		$result = mt_event_status( $event_id );

		$this->assertStringContainsString( 'Sold out', $result );
	}

	/**
	 * Test mt_event_status() with counting_method inherit and no tickets defined.
	 */
	public function test_event_status_returns_empty_with_inherit_and_no_tickets() {
		$event_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		update_post_meta(
			$event_id,
			'_mt_registration_options',
			array(
				'counting_method' => 'discrete',
				'total'           => 'inherit',
				'prices'          => array(
					'standard' => array(
						'label'   => 'Standard',
						'price'   => 25,
						'tickets' => '',
					),
				),
			)
		);

		$result = mt_event_status( $event_id );

		$this->assertSame( '', $result );
	}

	/**
	 * Test mt_event_status() on purchase page returns empty string.
	 */
	public function test_event_status_returns_empty_on_purchase_page() {
		$page_id  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$event_id = $this->create_valid_event();

		// Update settings to set purchase page.
		$options                     = mt_get_settings();
		$options['mt_purchase_page'] = $page_id;
		update_option( 'mt_settings', $options );

		// Mock being on the purchase page.
		$this->go_to( get_permalink( $page_id ) );

		$result = mt_event_status( $event_id );

		$this->assertSame( '', $result );
	}

	/**
	 * Test mt_event_status() on receipt page returns empty string.
	 */
	public function test_event_status_returns_empty_on_receipt_page() {
		$page_id  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$event_id = $this->create_valid_event();

		// Update settings to set receipt page.
		$options                    = mt_get_settings();
		$options['mt_receipt_page'] = $page_id;
		update_option( 'mt_settings', $options );

		// Mock being on the receipt page.
		$this->go_to( get_permalink( $page_id ) );

		$result = mt_event_status( $event_id );

		$this->assertSame( '', $result );
	}

	/**
	 * Test mt_event_status() on tickets page returns empty string.
	 */
	public function test_event_status_returns_empty_on_tickets_page() {
		$page_id  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$event_id = $this->create_valid_event();

		// Update settings to set tickets page.
		$options                    = mt_get_settings();
		$options['mt_tickets_page'] = $page_id;
		update_option( 'mt_settings', $options );

		// Mock being on the tickets page.
		$this->go_to( get_permalink( $page_id ) );

		$result = mt_event_status( $event_id );

		$this->assertSame( '', $result );
	}

	/**
	 * Test mt_event_status() with mc-events post type when selling is disabled.
	 */
	public function test_event_status_returns_empty_for_mc_events_with_selling_disabled() {
		$event_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_type'   => 'mc-events',
			)
		);

		update_post_meta( $event_id, '_mt_sell_tickets', 'false' );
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
					),
				),
			)
		);

		$result = mt_event_status( $event_id );

		$this->assertSame( '', $result );
	}

	/**
	 * Test mt_event_status() returns multiple ticket types with available inventory.
	 */
	public function test_event_status_with_multiple_ticket_types() {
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
				'total'           => 150,
				'prices'          => array(
					'standard' => array(
						'label'   => 'Standard',
						'price'   => 25,
						'tickets' => 50,
						'sold'    => 10,
						'close'   => '',
					),
					'vip'      => array(
						'label'   => 'VIP',
						'price'   => 50,
						'tickets' => 50,
						'sold'    => 20,
						'close'   => '',
					),
					'early'    => array(
						'label'   => 'Early Bird',
						'price'   => 15,
						'tickets' => 50,
						'sold'    => 50,
						'close'   => '',
					),
				),
			)
		);

		$result = mt_event_status( $event_id );

		$this->assertNotSame( '', $result );
		// Should show total remaining (not sold out).
		$this->assertTrue(
			strpos( $result, 'Sold out' ) === false || strpos( $result, 'tickets remaining' ) !== false,
			'Should indicate available tickets'
		);
	}
}
