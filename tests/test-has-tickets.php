<?php
/**
 * Tests for mt_has_tickets() function.
 *
 * @package My Tickets
 */

/**
 * Verify mt_has_tickets() correctly detects available tickets.
 */
class Tests_My_Tickets_Has_Tickets extends WP_UnitTestCase {
	/**
	 * Test mt_has_tickets() returns true when tickets are available.
	 */
	public function test_has_tickets_returns_true_with_available_tickets() {
		$pricing = array(
			'standard' => array(
				'label'   => 'Standard',
				'price'   => 25,
				'tickets' => 10,
			),
		);

		$this->assertTrue( mt_has_tickets( $pricing ) );
	}

	/**
	 * Test mt_has_tickets() returns false when no tickets are available.
	 */
	public function test_has_tickets_returns_false_with_zero_tickets() {
		$pricing = array(
			'standard' => array(
				'label'   => 'Standard',
				'price'   => 25,
				'tickets' => 0,
			),
		);

		$this->assertFalse( mt_has_tickets( $pricing ) );
	}

	/**
	 * Test mt_has_tickets() returns true when at least one ticket type has availability.
	 */
	public function test_has_tickets_returns_true_with_mixed_availability() {
		$pricing = array(
			'standard' => array(
				'label'   => 'Standard',
				'price'   => 25,
				'tickets' => 0,
			),
			'vip'      => array(
				'label'   => 'VIP',
				'price'   => 50,
				'tickets' => 5,
			),
		);

		$this->assertTrue( mt_has_tickets( $pricing ) );
	}

	/**
	 * Test mt_has_tickets() returns false when all ticket types have zero tickets.
	 */
	public function test_has_tickets_returns_false_with_all_zero() {
		$pricing = array(
			'standard' => array(
				'label'   => 'Standard',
				'price'   => 25,
				'tickets' => 0,
			),
			'vip'      => array(
				'label'   => 'VIP',
				'price'   => 50,
				'tickets' => 0,
			),
		);

		$this->assertFalse( mt_has_tickets( $pricing ) );
	}

	/**
	 * Test mt_has_tickets() returns false when passed non-array input.
	 */
	public function test_has_tickets_returns_false_with_non_array() {
		$this->assertFalse( mt_has_tickets( 'not an array' ) );
		$this->assertFalse( mt_has_tickets( 123 ) );
		$this->assertFalse( mt_has_tickets( null ) );
	}

	/**
	 * Test mt_has_tickets() with empty array.
	 */
	public function test_has_tickets_returns_false_with_empty_array() {
		$this->assertFalse( mt_has_tickets( array() ) );
	}

	/**
	 * Test mt_has_tickets() with multiple ticket types with high counts.
	 */
	public function test_has_tickets_returns_true_with_multiple_high_counts() {
		$pricing = array(
			'standard' => array(
				'label'   => 'Standard',
				'price'   => 25,
				'tickets' => 100,
			),
			'vip'      => array(
				'label'   => 'VIP',
				'price'   => 50,
				'tickets' => 50,
			),
			'early'    => array(
				'label'   => 'Early Bird',
				'price'   => 15,
				'tickets' => 25,
			),
		);

		$this->assertTrue( mt_has_tickets( $pricing ) );
	}
}
