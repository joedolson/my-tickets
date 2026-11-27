<?php
/**
 * Ticket return tests.
 *
 * @package My Tickets
 */

/**
 * Verify that returned tickets are released and their metadata is removed.
 */
class Tests_My_Tickets_Ticket_Returns extends WP_UnitTestCase {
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
					'standard' => array(
						'label'   => 'Standard',
						'price'   => 25,
						'tickets' => 10,
						'sold'    => 3,
						'close'   => '',
					),
					'vip'      => array(
						'label'   => 'VIP',
						'price'   => 50,
						'tickets' => 5,
						'sold'    => 2,
						'close'   => '',
					),
				),
			)
		);
		return $event_id;
	}

	/**
	 * Add an issued ticket and its individual data.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $ticket_id Ticket ID.
	 * @param int    $payment_id Payment ID.
	 * @param string $type Ticket type.
	 */
	private function seed_ticket( $event_id, $ticket_id, $payment_id, $type ) {
		add_post_meta( $event_id, '_ticket', $ticket_id );
		update_post_meta(
			$event_id,
			'_' . $ticket_id,
			array(
				'purchase_id' => $payment_id,
				'type'        => $type,
			)
		);
	}

	/**
	 * Returning one ticket must not disturb another ticket or ticket type.
	 */
	public function test_return_single_ticket_releases_inventory_and_removes_only_its_metadata() {
		$event_id   = $this->create_event();
		$payment_id = self::factory()->post->create( array( 'post_type' => 'mt-payments' ) );
		$ticket_id  = 'returned-ticket';
		$other_id   = 'remaining-ticket';
		$this->seed_ticket( $event_id, $ticket_id, $payment_id, 'standard' );
		$this->seed_ticket( $event_id, $other_id, $payment_id, 'vip' );
		$registration = get_post_meta( $event_id, '_mt_registration_options', true );
		$other_data   = get_post_meta( $event_id, '_' . $other_id, true );
		$before       = mt_check_inventory( $event_id, 'standard', false );

		mt_return_ticket( $ticket_id, $event_id, $payment_id, 'standard' );

		$this->assertSame( array( $other_id ), get_post_meta( $event_id, '_ticket', false ) );
		$this->assertFalse( metadata_exists( 'post', $event_id, '_' . $ticket_id ) );
		$this->assertSame( $other_data, get_post_meta( $event_id, '_' . $other_id, true ) );
		--$registration['prices']['standard']['sold'];
		$this->assertSame( $registration, get_post_meta( $event_id, '_mt_registration_options', true ) );
		$after = mt_check_inventory( $event_id, 'standard', false );
		$this->assertSame( $before['available'] + 1, $after['available'] );
	}

	/**
	 * Refunding a purchase returns its tickets.
	 */
	public function test_refunding_payment_releases_all_purchased_tickets() {
		$this->assert_purchase_return( false );
	}

	/**
	 * Trashing a payment invokes the purchase return operation.
	 */
	public function test_trashing_payment_releases_all_purchased_tickets() {
		$this->assert_purchase_return( true );
	}

	/**
	 * Verify purchase-level ticket cleanup and inventory changes.
	 *
	 * @param bool $trash Whether to trash rather than refund the payment.
	 */
	private function assert_purchase_return( $trash ) {
		$event_id   = $this->create_event();
		$payment_id = self::factory()->post->create(
			array(
				'post_type'   => 'mt-payments',
				'post_status' => 'draft',
			)
		);
		$purchase   = array(
			$event_id => array(
				'standard' => array(
					'count' => 2,
					'price' => 25,
				),
				'vip'      => array(
					'count' => 1,
					'price' => 50,
				),
			),
		);
		add_post_meta( $payment_id, '_purchased', $purchase );
		$ticket_ids = array();
		foreach ( $purchase[ $event_id ] as $type => $ticket ) {
			for ( $i = 0; $i < $ticket['count']; $i++ ) {
				$ticket_id    = mt_generate_ticket_id( $payment_id, $event_id, $type, $i, $ticket['price'] );
				$ticket_ids[] = $ticket_id;
				$this->seed_ticket( $event_id, $ticket_id, $payment_id, $type );
			}
		}
		$other_payment = self::factory()->post->create( array( 'post_type' => 'mt-payments' ) );
		$other_id      = 'another-purchase-ticket';
		$this->seed_ticket( $event_id, $other_id, $other_payment, 'standard' );
		$other_data   = get_post_meta( $event_id, '_' . $other_id, true );
		$registration = get_post_meta( $event_id, '_mt_registration_options', true );
		$standard     = mt_check_inventory( $event_id, 'standard', false );
		$vip          = mt_check_inventory( $event_id, 'vip', false );

		if ( $trash ) {
			wp_trash_post( $payment_id );
		} else {
			mt_send_notifications(
				'Refunded',
				array(
					'id'    => $payment_id,
					'name'  => 'Test purchaser',
					'email' => 'purchaser@example.org',
				)
			);
		}

		$registration['prices']['standard']['sold'] -= 2;
		--$registration['prices']['vip']['sold'];
		$this->assertSame( $registration, get_post_meta( $event_id, '_mt_registration_options', true ) );
		$this->assertSame( $standard['available'] + 2, mt_check_inventory( $event_id, 'standard', false )['available'] );
		$this->assertSame( $vip['available'] + 1, mt_check_inventory( $event_id, 'vip', false )['available'] );
		$this->assertSame( array( $other_id ), get_post_meta( $event_id, '_ticket', false ) );
		foreach ( $ticket_ids as $ticket_id ) {
			$this->assertFalse( metadata_exists( 'post', $event_id, '_' . $ticket_id ) );
		}
		$this->assertSame( $other_data, get_post_meta( $event_id, '_' . $other_id, true ) );
		$this->assertSame( 'true', get_post_meta( $payment_id, '_returned', true ) );
		$this->assertSame( array( $purchase ), get_post_meta( $payment_id, '_purchased', false ) );
	}
}
