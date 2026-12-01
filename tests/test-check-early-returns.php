<?php
/**
 * Tests for mt_check_early_returns() function.
 *
 * @package My Tickets
 */

/**
 * Verify mt_check_early_returns() correctly validates event configuration.
 */
class Tests_My_Tickets_Check_Early_Returns extends WP_UnitTestCase {
	/**
	 * Set up before each test.
	 */
	public function set_up() {
		parent::set_up();
		wp_cache_flush();
		// Force settings cache refresh by calling with bypass_cache.
		mt_get_settings( '', true );
	}

	/**
	 * Clean up after each test.
	 */
	public function tear_down() {
		parent::tear_down();
		wp_cache_flush();
	}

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

		// Disable singular-only setting to avoid page type check failures.
		$options                = mt_get_settings( '', true );
		$options['mt_singular'] = 'false';
		update_option( 'mt_settings', $options );

		return $event_id;
	}

	/**
	 * Test mt_check_early_returns() returns false when no event_id is provided.
	 */
	public function test_check_early_returns_fails_with_no_event_id() {
		$result = mt_check_early_returns( 0, false );

		$this->assertIsArray( $result );
		$this->assertFalse( $result['continue'] );
		$this->assertArrayHasKey( 'reason', $result );
	}

	/**
	 * Test mt_check_early_returns() returns false when on purchase page.
	 */
	public function test_check_early_returns_fails_on_purchase_page() {
		$page_id  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$event_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		// Update settings to set purchase page.
		$options                     = mt_get_settings( '', true );
		$options['mt_purchase_page'] = $page_id;
		update_option( 'mt_settings', $options );

		// Mock being on the purchase page.
		$this->go_to( get_permalink( $page_id ) );

		$result = mt_check_early_returns( $event_id, false );

		$this->assertIsArray( $result );
		$this->assertFalse( $result['continue'] );
	}

	/**
	 * Test mt_check_early_returns() returns false when no pricing information exists.
	 */
	public function test_check_early_returns_fails_with_no_pricing() {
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

		// Disable singular-only setting to avoid page type check failures.
		$options                = mt_get_settings( '', true );
		$options['mt_singular'] = 'false';
		update_option( 'mt_settings', $options );

		$result = mt_check_early_returns( $event_id, false );

		$this->assertIsArray( $result );
		$this->assertFalse( $result['continue'] );
		$this->assertStringContainsString( 'pricing', strtolower( $result['reason'] ) );
	}

	/**
	 * Test mt_check_early_returns() returns false with no total set.
	 */
	public function test_check_early_returns_fails_with_no_total() {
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
				'prices'          => array(
					'standard' => array(
						'label'   => 'Standard',
						'price'   => 25,
						'tickets' => 50,
					),
				),
			)
		);

		// Disable singular-only setting to avoid page type check failures.
		$options                = mt_get_settings( '', true );
		$options['mt_singular'] = 'false';
		update_option( 'mt_settings', $options );

		$result = mt_check_early_returns( $event_id, false );

		$this->assertIsArray( $result );
		$this->assertFalse( $result['continue'] );
	}

	/**
	 * Test mt_check_early_returns() returns false with empty total.
	 */
	public function test_check_early_returns_fails_with_empty_total() {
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
				'total'           => '',
				'prices'          => array(
					'standard' => array(
						'label'   => 'Standard',
						'price'   => 25,
						'tickets' => 50,
					),
				),
			)
		);

		// Disable singular-only setting to avoid page type check failures.
		$options                = mt_get_settings( '', true );
		$options['mt_singular'] = 'false';
		update_option( 'mt_settings', $options );

		$result = mt_check_early_returns( $event_id, false );

		$this->assertIsArray( $result );
		$this->assertFalse( $result['continue'] );
	}

	/**
	 * Test mt_check_early_returns() returns false when form is hidden and not overridden.
	 */
	public function test_check_early_returns_fails_when_form_hidden_without_override() {
		$event_id = $this->create_valid_event();

		update_post_meta( $event_id, '_mt_hide_registration_form', 'true' );

		$result = mt_check_early_returns( $event_id, false );

		$this->assertIsArray( $result );
		$this->assertFalse( $result['continue'] );
		$this->assertStringContainsString( 'hide', strtolower( $result['reason'] ) );
	}

	/**
	 * Test mt_check_early_returns() succeeds when form is hidden but override is true.
	 */
	public function test_check_early_returns_succeeds_when_form_hidden_with_override() {
		$event_id = $this->create_valid_event();

		update_post_meta( $event_id, '_mt_hide_registration_form', 'true' );

		$result = mt_check_early_returns( $event_id, true );

		$this->assertIsArray( $result );
		// If override is true and other conditions pass, it should return registration data, not error array.
		$this->assertArrayHasKey( 'prices', $result );
	}

	/**
	 * Test mt_check_early_returns() returns false when counting_method is inherit but no tickets defined.
	 */
	public function test_check_early_returns_fails_with_inherit_and_no_tickets() {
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

		// Disable singular-only setting to avoid page type check failures.
		$options                = mt_get_settings( '', true );
		$options['mt_singular'] = 'false';
		update_option( 'mt_settings', $options );

		$result = mt_check_early_returns( $event_id, false );

		$this->assertIsArray( $result );
		$this->assertFalse( $result['continue'] );
	}

	/**
	 * Test mt_check_early_returns() succeeds with valid event configuration.
	 */
	public function test_check_early_returns_succeeds_with_valid_event() {
		$event_id = $this->create_valid_event();

		$result = mt_check_early_returns( $event_id, false );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'prices', $result );
		$this->assertArrayHasKey( 'counting_method', $result );
	}

	/**
	 * Test mt_check_early_returns() with general counting method.
	 */
	public function test_check_early_returns_succeeds_with_general_counting() {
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
				'counting_method' => 'general',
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

		// Disable singular-only setting to avoid page type check failures.
		$options                = mt_get_settings( '', true );
		$options['mt_singular'] = 'false';
		update_option( 'mt_settings', $options );

		$result = mt_check_early_returns( $event_id, false );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'prices', $result );
	}
}
