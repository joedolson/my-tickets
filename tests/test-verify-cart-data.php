<?php
/**
 * Tests for mt_verify_cart_data() function.
 *
 * @package My Tickets
 */

/**
 * Verify mt_verify_cart_data() correctly validates and sanitizes cart data.
 */
class Tests_My_Tickets_Verify_Cart_Data extends WP_UnitTestCase {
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
	 * Test mt_verify_cart_data() with empty cart.
	 */
	public function test_verify_cart_data_with_empty_cart() {
		$post = array(
			'mt_cart_order' => array(),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertEmpty( $result['mt_cart_order'] );
	}

	/**
	 * Test mt_verify_cart_data() with no cart data.
	 */
	public function test_verify_cart_data_with_no_cart_data() {
		$post = array(
			'mt_fname' => 'John',
			'mt_lname' => 'Doe',
		);

		$result = mt_verify_cart_data( $post );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertEmpty( $result['mt_cart_order'] );
	}

	/**
	 * Test mt_verify_cart_data() with valid whole number count.
	 */
	public function test_verify_cart_data_with_valid_count() {
		$event_id = $this->create_valid_event();

		$post = array(
			'mt_cart_order' => array(
				$event_id => array(
					'standard' => array(
						'count' => '5',
						'price' => '25',
					),
				),
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertArrayHasKey( $event_id, $result['mt_cart_order'] );
		$this->assertArrayHasKey( 'standard', $result['mt_cart_order'][ $event_id ] );
		$this->assertEquals( 5, $result['mt_cart_order'][ $event_id ]['standard']['count'] );
	}

	/**
	 * Test mt_verify_cart_data() removes decimal count values.
	 */
	public function test_verify_cart_data_removes_decimal_count() {
		$event_id = $this->create_valid_event();

		$post = array(
			'mt_cart_order' => array(
				$event_id => array(
					'standard' => array(
						'count' => '5.5',
						'price' => '25',
					),
				),
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertArrayHasKey( $event_id, $result['mt_cart_order'] );
		// Decimal count should be removed entirely.
		$this->assertArrayNotHasKey( 'standard', $result['mt_cart_order'][ $event_id ] );
	}

	/**
	 * Test mt_verify_cart_data() removes invalid ticket types.
	 */
	public function test_verify_cart_data_removes_invalid_ticket_type() {
		$event_id = $this->create_valid_event();

		$post = array(
			'mt_cart_order' => array(
				$event_id => array(
					'invalid_type' => array(
						'count' => '5',
						'price' => '25',
					),
				),
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertArrayHasKey( $event_id, $result['mt_cart_order'] );
		// Invalid ticket type should be removed.
		$this->assertArrayNotHasKey( 'invalid_type', $result['mt_cart_order'][ $event_id ] );
	}

	/**
	 * Test mt_verify_cart_data() with multiple valid ticket types.
	 */
	public function test_verify_cart_data_with_multiple_valid_types() {
		$event_id = $this->create_valid_event();

		$post = array(
			'mt_cart_order' => array(
				$event_id => array(
					'standard' => array(
						'count' => '3',
						'price' => '25',
					),
					'vip'      => array(
						'count' => '2',
						'price' => '50',
					),
				),
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertArrayHasKey( $event_id, $result['mt_cart_order'] );
		$this->assertArrayHasKey( 'standard', $result['mt_cart_order'][ $event_id ] );
		$this->assertArrayHasKey( 'vip', $result['mt_cart_order'][ $event_id ] );
		$this->assertEquals( 3, $result['mt_cart_order'][ $event_id ]['standard']['count'] );
		$this->assertEquals( 2, $result['mt_cart_order'][ $event_id ]['vip']['count'] );
	}

	/**
	 * Test mt_verify_cart_data() removes mixed valid and invalid types.
	 */
	public function test_verify_cart_data_removes_mixed_valid_invalid_types() {
		$event_id = $this->create_valid_event();

		$post = array(
			'mt_cart_order' => array(
				$event_id => array(
					'standard'     => array(
						'count' => '3',
						'price' => '25',
					),
					'invalid_type' => array(
						'count' => '2',
						'price' => '50',
					),
					'vip'          => array(
						'count' => '1',
						'price' => '50',
					),
				),
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertArrayHasKey( $event_id, $result['mt_cart_order'] );
		$this->assertArrayHasKey( 'standard', $result['mt_cart_order'][ $event_id ] );
		$this->assertArrayHasKey( 'vip', $result['mt_cart_order'][ $event_id ] );
		$this->assertArrayNotHasKey( 'invalid_type', $result['mt_cart_order'][ $event_id ] );
	}

	/**
	 * Test mt_verify_cart_data() converts zero count to zero integer.
	 */
	public function test_verify_cart_data_converts_zero_count() {
		$event_id = $this->create_valid_event();

		$post = array(
			'mt_cart_order' => array(
				$event_id => array(
					'standard' => array(
						'count' => '0',
						'price' => '25',
					),
				),
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertArrayHasKey( $event_id, $result['mt_cart_order'] );
		$this->assertArrayHasKey( 'standard', $result['mt_cart_order'][ $event_id ] );
		$this->assertEquals( 0, $result['mt_cart_order'][ $event_id ]['standard']['count'] );
	}

	/**
	 * Test mt_verify_cart_data() with large decimal numbers.
	 */
	public function test_verify_cart_data_removes_large_decimal_counts() {
		$event_id = $this->create_valid_event();

		$post = array(
			'mt_cart_order' => array(
				$event_id => array(
					'standard' => array(
						'count' => '99.99',
						'price' => '25',
					),
				),
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertArrayHasKey( $event_id, $result['mt_cart_order'] );
		$this->assertArrayNotHasKey( 'standard', $result['mt_cart_order'][ $event_id ] );
	}

	/**
	 * Test mt_verify_cart_data() with multiple events.
	 */
	public function test_verify_cart_data_with_multiple_events() {
		$event_id_1 = $this->create_valid_event();
		$event_id_2 = $this->create_valid_event();

		$post = array(
			'mt_cart_order' => array(
				$event_id_1 => array(
					'standard' => array(
						'count' => '2',
						'price' => '25',
					),
				),
				$event_id_2 => array(
					'vip' => array(
						'count' => '1',
						'price' => '50',
					),
				),
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertArrayHasKey( $event_id_1, $result['mt_cart_order'] );
		$this->assertArrayHasKey( $event_id_2, $result['mt_cart_order'] );
		$this->assertEquals( 2, $result['mt_cart_order'][ $event_id_1 ]['standard']['count'] );
		$this->assertEquals( 1, $result['mt_cart_order'][ $event_id_2 ]['vip']['count'] );
	}

	/**
	 * Test mt_verify_cart_data() removes event with all invalid types.
	 */
	public function test_verify_cart_data_removes_event_with_all_invalid_types() {
		$event_id_1 = $this->create_valid_event();
		$event_id_2 = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_type'   => 'post',
			)
		);

		update_post_meta(
			$event_id_2,
			'_mt_registration_options',
			array(
				'counting_method' => 'discrete',
				'total'           => 50,
				'prices'          => array(
					'other_type' => array(
						'label'   => 'Other',
						'price'   => 15,
						'tickets' => 50,
					),
				),
			)
		);

		$post = array(
			'mt_cart_order' => array(
				$event_id_1 => array(
					'standard' => array(
						'count' => '2',
						'price' => '25',
					),
				),
				$event_id_2 => array(
					'invalid' => array(
						'count' => '1',
						'price' => '15',
					),
				),
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertArrayHasKey( $event_id_1, $result['mt_cart_order'] );
		// Event 2 should be empty after removing invalid type.
		$this->assertEmpty( $result['mt_cart_order'][ $event_id_2 ] );
	}

	/**
	 * Test mt_verify_cart_data() with non-array ticket data.
	 */
	public function test_verify_cart_data_with_non_array_ticket_data() {
		$event_id = $this->create_valid_event();

		$post = array(
			'mt_cart_order' => array(
				$event_id => 'not_an_array',
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_cart_order', $result );
		// Non-array should be skipped.
		$this->assertArrayNotHasKey( $event_id, $result['mt_cart_order'] );
	}

	/**
	 * Test mt_verify_cart_data() converts numeric string count to integer.
	 */
	public function test_verify_cart_data_converts_numeric_string_count() {
		$event_id = $this->create_valid_event();

		$post = array(
			'mt_cart_order' => array(
				$event_id => array(
					'standard' => array(
						'count' => '10',
						'price' => '25',
					),
				),
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertIsInt( $result['mt_cart_order'][ $event_id ]['standard']['count'] );
		$this->assertEquals( 10, $result['mt_cart_order'][ $event_id ]['standard']['count'] );
	}

	/**
	 * Test mt_verify_cart_data() removes negative decimal counts.
	 */
	public function test_verify_cart_data_removes_negative_decimal_counts() {
		$event_id = $this->create_valid_event();

		$post = array(
			'mt_cart_order' => array(
				$event_id => array(
					'standard' => array(
						'count' => '-5.5',
						'price' => '25',
					),
				),
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertArrayHasKey( $event_id, $result['mt_cart_order'] );
		// Negative decimal should be removed.
		$this->assertArrayNotHasKey( 'standard', $result['mt_cart_order'][ $event_id ] );
	}

	/**
	 * Test mt_verify_cart_data() with event that has no pricing.
	 */
	public function test_verify_cart_data_with_event_no_pricing() {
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
				'prices'          => array(),
			)
		);

		$post = array(
			'mt_cart_order' => array(
				$event_id => array(
					'standard' => array(
						'count' => '5',
						'price' => '25',
					),
				),
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertArrayHasKey( $event_id, $result['mt_cart_order'] );
		// All types should be removed since no valid types exist.
		$this->assertEmpty( $result['mt_cart_order'][ $event_id ] );
	}

	/**
	 * Test mt_verify_cart_data() preserves price and other data when count is valid.
	 */
	public function test_verify_cart_data_preserves_price_data() {
		$event_id = $this->create_valid_event();

		$post = array(
			'mt_cart_order' => array(
				$event_id => array(
					'standard' => array(
						'count'      => '3',
						'price'      => '25.00',
						'orig_price' => '30.00',
					),
				),
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertArrayHasKey( $event_id, $result['mt_cart_order'] );
		$this->assertArrayHasKey( 'standard', $result['mt_cart_order'][ $event_id ] );
		// Price and orig_price should be preserved.
		$this->assertEquals( '25.00', $result['mt_cart_order'][ $event_id ]['standard']['price'] );
		$this->assertEquals( '30.00', $result['mt_cart_order'][ $event_id ]['standard']['orig_price'] );
		$this->assertEquals( 3, $result['mt_cart_order'][ $event_id ]['standard']['count'] );
	}

	/**
	 * Test mt_verify_cart_data() with count value missing.
	 */
	public function test_verify_cart_data_with_missing_count() {
		$event_id = $this->create_valid_event();

		$post = array(
			'mt_cart_order' => array(
				$event_id => array(
					'standard' => array(
						'price' => '25',
					),
				),
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertArrayHasKey( $event_id, $result['mt_cart_order'] );
		$this->assertArrayHasKey( 'standard', $result['mt_cart_order'][ $event_id ] );
		// Entry should be preserved even without count, since no count value was provided.
	}

	/**
	 * Test mt_verify_cart_data() removes entries with float cast to string.
	 */
	public function test_verify_cart_data_removes_float_casted_strings() {
		$event_id = $this->create_valid_event();

		$post = array(
			'mt_cart_order' => array(
				$event_id => array(
					'standard' => array(
						'count' => '5.0',
						'price' => '25',
					),
				),
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_cart_order', $result );
		// '5.0' should be recognized as a decimal and removed.
		$this->assertArrayNotHasKey( 'standard', $result['mt_cart_order'][ $event_id ] );
	}

	/**
	 * Test mt_verify_cart_data() returns POST data with cart_order key.
	 */
	public function test_verify_cart_data_returns_post_data_with_cart_order_key() {
		$event_id = $this->create_valid_event();

		$post = array(
			'mt_fname'      => 'John',
			'mt_lname'      => 'Doe',
			'mt_email'      => 'john@example.com',
			'mt_cart_order' => array(
				$event_id => array(
					'standard' => array(
						'count' => '2',
						'price' => '25',
					),
				),
			),
		);

		$result = mt_verify_cart_data( $post );

		$this->assertArrayHasKey( 'mt_fname', $result );
		$this->assertArrayHasKey( 'mt_lname', $result );
		$this->assertArrayHasKey( 'mt_email', $result );
		$this->assertArrayHasKey( 'mt_cart_order', $result );
		$this->assertEquals( 'John', $result['mt_fname'] );
		$this->assertEquals( 'Doe', $result['mt_lname'] );
	}
}
