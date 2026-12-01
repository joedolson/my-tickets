<?php
/**
 * Tests for mt_change_ticket_type() function.
 *
 * @package My Tickets
 */

/**
 * Verify that mt_change_ticket_type() correctly changes ticket types
 * and updates payment records, ticket metadata, and inventory.
 */
class Tests_My_Tickets_Change_Ticket_Type extends WP_UnitTestCase {
	/**
	 * Create an event with two ticket types.
	 *
	 * @return int
	 */
	private function create_event() {
		$event_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_post_meta(
			$event_id,
			'_mt_registration_options',
			array(
				'counting_method' => 'discrete',
				'total'           => 'inherit',
				'prices'          => array(
					'section-a' => array(
						'label'   => 'Section A',
						'price'   => 25,
						'tickets' => 10,
						'sold'    => 1,
						'close'   => '',
					),
					'section-b' => array(
						'label'   => 'Section B',
						'price'   => 50,
						'tickets' => 5,
						'sold'    => 0,
						'close'   => '',
					),
				),
			)
		);
		return $event_id;
	}

	/**
	 * Create a payment with purchase metadata.
	 *
	 * @param int   $event_id Event ID.
	 * @param array $purchase Purchase data.
	 *
	 * @return int Payment ID.
	 */
	private function create_payment( $event_id, $purchase = array() ) {
		$payment_id = self::factory()->post->create(
			array(
				'post_type'   => 'mt-payments',
				'post_status' => 'publish',
			)
		);

		if ( empty( $purchase ) ) {
			$purchase = array(
				$event_id => array(
					'section-a' => array(
						'count'      => 1,
						'price'      => 25,
						'orig_price' => 25,
					),
				),
			);
		}

		add_post_meta( $payment_id, '_purchased', $purchase );
		return $payment_id;
	}

	/**
	 * Add ticket metadata to an event and payment.
	 *
	 * @param int    $event_id Event ID.
	 * @param int    $payment_id Payment ID.
	 * @param string $ticket_id Ticket ID.
	 * @param string $type Ticket type.
	 */
	private function add_ticket( $event_id, $payment_id, $ticket_id, $type ) {
		// Add to event's ticket list.
		add_post_meta( $event_id, '_ticket', $ticket_id );

		// Add individual ticket data to event.
		update_post_meta(
			$event_id,
			'_' . $ticket_id,
			array(
				'purchase_id' => $payment_id,
				'type'        => $type,
			)
		);

		// Add ticket reference to payment.
		update_post_meta(
			$payment_id,
			$ticket_id,
			array(
				'purchase_id' => $payment_id,
				'type'        => $type,
			)
		);
	}

	/**
	 * Test that changing ticket type updates the ticket's metadata.
	 */
	public function test_change_ticket_type_updates_ticket_metadata() {
		$event_id   = $this->create_event();
		$payment_id = $this->create_payment( $event_id );
		$ticket_id  = 'test-ticket-001';

		$this->add_ticket( $event_id, $payment_id, $ticket_id, 'section-a' );

		// Verify initial state.
		$ticket_data = get_post_meta( $event_id, '_' . $ticket_id, true );
		$this->assertSame( 'section-a', $ticket_data['type'] );

		// Change ticket type.
		mt_change_ticket_type( $payment_id, $event_id, $ticket_id, 'section-b' );

		// Verify event's ticket metadata was updated.
		$updated_ticket_data = get_post_meta( $event_id, '_' . $ticket_id, true );
		$this->assertSame( 'section-b', $updated_ticket_data['type'] );
	}

	/**
	 * Test that changing ticket type updates the payment's ticket metadata.
	 */
	public function test_change_ticket_type_updates_payment_metadata() {
		$event_id   = $this->create_event();
		$payment_id = $this->create_payment( $event_id );
		$ticket_id  = 'test-ticket-002';

		$this->add_ticket( $event_id, $payment_id, $ticket_id, 'section-a' );

		// Verify initial state.
		$payment_ticket = get_post_meta( $payment_id, $ticket_id, true );
		$this->assertSame( 'section-a', $payment_ticket['type'] );

		// Change ticket type.
		mt_change_ticket_type( $payment_id, $event_id, $ticket_id, 'section-b' );

		// Verify payment's ticket metadata was updated.
		$updated_payment_ticket = get_post_meta( $payment_id, $ticket_id, true );
		$this->assertSame( 'section-b', $updated_payment_ticket['type'] );
	}

	/**
	 * Test that changing ticket type updates the payment's purchase record.
	 */
	public function test_change_ticket_type_updates_purchase_record() {
		$event_id   = $this->create_event();
		$payment_id = $this->create_payment( $event_id );
		$ticket_id  = 'test-ticket-003';

		$this->add_ticket( $event_id, $payment_id, $ticket_id, 'section-a' );

		// Verify initial purchase state.
		$purchase = get_post_meta( $payment_id, '_purchased', true );
		$this->assertSame( 1, $purchase[ $event_id ]['section-a']['count'] );
		$this->assertFalse( isset( $purchase[ $event_id ]['section-b'] ) );

		// Change ticket type.
		mt_change_ticket_type( $payment_id, $event_id, $ticket_id, 'section-b' );

		// Verify purchase record was updated.
		$updated_purchase = get_post_meta( $payment_id, '_purchased', true );
		$this->assertSame( 0, $updated_purchase[ $event_id ]['section-a']['count'] );
		$this->assertSame( 1, $updated_purchase[ $event_id ]['section-b']['count'] );
	}

	/**
	 * Test that changing ticket type updates the registration options (inventory).
	 */
	public function test_change_ticket_type_updates_inventory() {
		$event_id   = $this->create_event();
		$payment_id = $this->create_payment( $event_id );
		$ticket_id  = 'test-ticket-004';

		$this->add_ticket( $event_id, $payment_id, $ticket_id, 'section-a' );

		// Verify initial inventory state.
		$registration = get_post_meta( $event_id, '_mt_registration_options', true );
		$this->assertSame( 1, $registration['prices']['section-a']['sold'] );
		$this->assertSame( 0, $registration['prices']['section-b']['sold'] );

		// Change ticket type.
		mt_change_ticket_type( $payment_id, $event_id, $ticket_id, 'section-b' );

		// Verify inventory was updated.
		$updated_registration = get_post_meta( $event_id, '_mt_registration_options', true );
		$this->assertSame( 0, $updated_registration['prices']['section-a']['sold'] );
		$this->assertSame( 1, $updated_registration['prices']['section-b']['sold'] );
	}

	/**
	 * Test that changing ticket type returns the expected response array.
	 */
	public function test_change_ticket_type_returns_response_array() {
		$event_id   = $this->create_event();
		$payment_id = $this->create_payment( $event_id );
		$ticket_id  = 'test-ticket-005';

		$this->add_ticket( $event_id, $payment_id, $ticket_id, 'section-a' );

		$response = mt_change_ticket_type( $payment_id, $event_id, $ticket_id, 'section-b' );

		// Verify response structure.
		$this->assertIsArray( $response );
		$this->assertArrayHasKey( 'registration', $response );
		$this->assertArrayHasKey( 'ticket_data', $response );
		$this->assertArrayHasKey( 'event_id', $response );
		$this->assertArrayHasKey( 'ticket', $response );
		$this->assertArrayHasKey( 'result', $response );
		$this->assertArrayHasKey( 'purchase', $response );

		$this->assertSame( $event_id, $response['event_id'] );
		$this->assertSame( $ticket_id, $response['ticket'] );
		$this->assertSame( 'section-b', $response['ticket_data']['type'] );
	}

	/**
	 * Test that changing ticket type does not affect other tickets of the same payment.
	 */
	public function test_change_ticket_type_does_not_affect_other_tickets() {
		$event_id   = $this->create_event();
		$payment_id = $this->create_payment(
			$event_id,
			array(
				$event_id => array(
					'section-a' => array(
						'count'      => 2,
						'price'      => 25,
						'orig_price' => 25,
					),
				),
			)
		);

		$ticket1_id = 'test-ticket-006a';
		$ticket2_id = 'test-ticket-006b';

		$this->add_ticket( $event_id, $payment_id, $ticket1_id, 'section-a' );
		$this->add_ticket( $event_id, $payment_id, $ticket2_id, 'section-a' );

		// Change only the first ticket type.
		mt_change_ticket_type( $payment_id, $event_id, $ticket1_id, 'section-b' );

		// Verify second ticket was not affected.
		$ticket2_data = get_post_meta( $event_id, '_' . $ticket2_id, true );
		$this->assertSame( 'section-a', $ticket2_data['type'] );

		$ticket2_payment_data = get_post_meta( $payment_id, $ticket2_id, true );
		$this->assertSame( 'section-a', $ticket2_payment_data['type'] );
	}

	/**
	 * Test changing ticket type when target type doesn't exist in purchase record yet.
	 */
	public function test_change_ticket_type_creates_new_purchase_record_for_target_type() {
		$event_id   = $this->create_event();
		$payment_id = $this->create_payment( $event_id );
		$ticket_id  = 'test-ticket-007';

		$this->add_ticket( $event_id, $payment_id, $ticket_id, 'section-a' );

		// Verify section-b doesn't exist in purchase yet.
		$purchase = get_post_meta( $payment_id, '_purchased', true );
		$this->assertFalse( isset( $purchase[ $event_id ]['section-b'] ) );

		// Change ticket type to section-b.
		mt_change_ticket_type( $payment_id, $event_id, $ticket_id, 'section-b' );

		// Verify section-b was created with correct pricing.
		$updated_purchase = get_post_meta( $payment_id, '_purchased', true );
		$this->assertArrayHasKey( 'section-b', $updated_purchase[ $event_id ] );
		$this->assertSame( 1, $updated_purchase[ $event_id ]['section-b']['count'] );
		$this->assertSame( 50, $updated_purchase[ $event_id ]['section-b']['price'] );
	}

	/**
	 * Test that changing ticket type works correctly with multiple tickets of different types.
	 */
	public function test_change_ticket_type_with_mixed_ticket_types() {
		$event_id   = $this->create_event();
		$payment_id = $this->create_payment(
			$event_id,
			array(
				$event_id => array(
					'section-a' => array(
						'count'      => 2,
						'price'      => 25,
						'orig_price' => 25,
					),
					'section-b' => array(
						'count'      => 1,
						'price'      => 50,
						'orig_price' => 50,
					),
				),
			)
		);

		$ticket_a1 = 'test-ticket-008a1';
		$ticket_a2 = 'test-ticket-008a2';
		$ticket_b1 = 'test-ticket-008b1';

		$this->add_ticket( $event_id, $payment_id, $ticket_a1, 'section-a' );
		$this->add_ticket( $event_id, $payment_id, $ticket_a2, 'section-a' );
		$this->add_ticket( $event_id, $payment_id, $ticket_b1, 'section-b' );

		// Change one section-a ticket to section-b.
		mt_change_ticket_type( $payment_id, $event_id, $ticket_a1, 'section-b' );

		// Verify purchase counts.
		$updated_purchase = get_post_meta( $payment_id, '_purchased', true );
		$this->assertSame( 1, $updated_purchase[ $event_id ]['section-a']['count'] );
		$this->assertSame( 2, $updated_purchase[ $event_id ]['section-b']['count'] );

		// Verify ticket metadata.
		$ticket_a1_data = get_post_meta( $event_id, '_' . $ticket_a1, true );
		$this->assertSame( 'section-b', $ticket_a1_data['type'] );

		$ticket_a2_data = get_post_meta( $event_id, '_' . $ticket_a2, true );
		$this->assertSame( 'section-a', $ticket_a2_data['type'] );

		$ticket_b1_data = get_post_meta( $event_id, '_' . $ticket_b1, true );
		$this->assertSame( 'section-b', $ticket_b1_data['type'] );
	}

	/**
	 * Test that inventory correctly reflects changes when continuous counting method is used.
	 */
	public function test_change_ticket_type_respects_continuous_counting_method() {
		$event_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_post_meta(
			$event_id,
			'_mt_registration_options',
			array(
				'counting_method' => 'continuous',
				'total'           => 'inherit',
				'prices'          => array(
					'section-a' => array(
						'label'   => 'Section A',
						'price'   => 25,
						'tickets' => 10,
						'sold'    => 1,
						'close'   => '',
					),
					'section-b' => array(
						'label'   => 'Section B',
						'price'   => 50,
						'tickets' => 5,
						'sold'    => 0,
						'close'   => '',
					),
				),
			)
		);

		$payment_id = $this->create_payment( $event_id );
		$ticket_id  = 'test-ticket-009';

		$this->add_ticket( $event_id, $payment_id, $ticket_id, 'section-a' );

		// Store original registration.
		$original_registration = get_post_meta( $event_id, '_mt_registration_options', true );

		// Change ticket type.
		mt_change_ticket_type( $payment_id, $event_id, $ticket_id, 'section-b' );

		// Verify that sold counts did NOT change (continuous method).
		$updated_registration = get_post_meta( $event_id, '_mt_registration_options', true );
		$this->assertSame( $original_registration['prices']['section-a']['sold'], $updated_registration['prices']['section-a']['sold'] );
		$this->assertSame( $original_registration['prices']['section-b']['sold'], $updated_registration['prices']['section-b']['sold'] );
	}

	/**
	 * Test that changing a ticket type back to its original type works correctly.
	 */
	public function test_change_ticket_type_round_trip() {
		$event_id   = $this->create_event();
		$payment_id = $this->create_payment( $event_id );
		$ticket_id  = 'test-ticket-010';

		$this->add_ticket( $event_id, $payment_id, $ticket_id, 'section-a' );

		// Store initial state.
		$initial_purchase     = get_post_meta( $payment_id, '_purchased', true );
		$initial_registration = get_post_meta( $event_id, '_mt_registration_options', true );

		// Change to section-b.
		mt_change_ticket_type( $payment_id, $event_id, $ticket_id, 'section-b' );

		// Change back to section-a.
		mt_change_ticket_type( $payment_id, $event_id, $ticket_id, 'section-a' );

		// Verify we're back to the initial state.
		$final_purchase     = get_post_meta( $payment_id, '_purchased', true );
		$final_registration = get_post_meta( $event_id, '_mt_registration_options', true );

		$this->assertSame( $initial_purchase[ $event_id ]['section-a']['count'], $final_purchase[ $event_id ]['section-a']['count'] );
		$this->assertSame( $initial_registration['prices']['section-a']['sold'], $final_registration['prices']['section-a']['sold'] );
		$this->assertSame( $initial_registration['prices']['section-b']['sold'], $final_registration['prices']['section-b']['sold'] );

		// Verify ticket is back to section-a.
		$final_ticket_data = get_post_meta( $event_id, '_' . $ticket_id, true );
		$this->assertSame( 'section-a', $final_ticket_data['type'] );
	}
}
