<?php
/**
 * Tests for mt_generate_notifications function
 *
 * @package My Tickets
 */

/**
 * Test cases for mt_generate_notifications
 */
class Tests_Mt_Generate_Notifications extends WP_UnitTestCase {

	/**
	 * Test that notification is not sent for non-payment post types.
	 */
	public function test_generate_notifications_ignores_non_payment_posts() {
		// Create a regular post (not a payment).
		$post_id = $this->factory->post->create( array( 'post_type' => 'post' ) );

		// Mock mt_send_notifications to verify it's not called.
		$called = false;
		$mock   = function() use ( &$called ) {
			$called = true;
		};
		add_filter( 'mt_send_notifications', $mock );

		mt_generate_notifications( $post_id );

		$this->assertFalse( $called, 'mt_send_notifications should not be called for non-payment posts' );
	}

	/**
	 * Test that notification is not sent during autosave.
	 */
	public function test_generate_notifications_ignores_autosave() {
		// Create a payment post.
		$payment_id = $this->create_test_payment();

		// Set autosave flag.
		if ( ! defined( 'DOING_AUTOSAVE' ) ) {
			define( 'DOING_AUTOSAVE', true );
		}

		// Mock mt_send_notifications to verify it's not called.
		$called = false;
		add_action(
			'mt_send_notifications',
			function() use ( &$called ) {
				$called = true;
			}
		);

		mt_generate_notifications( $payment_id );

		$this->assertFalse( $called, 'mt_send_notifications should not be called during autosave' );
	}

	/**
	 * Test that notification is not sent for unpublished posts.
	 */
	public function test_generate_notifications_ignores_unpublished_posts() {
		// Create a draft payment post.
		$payment_id = $this->create_test_payment( array( 'post_status' => 'draft' ) );

		// Mock mt_send_notifications to verify it's not called.
		$called = false;
		add_action(
			'mt_send_notifications',
			function() use ( &$called ) {
				$called = true;
			}
		);

		mt_generate_notifications( $payment_id );

		$this->assertFalse( $called, 'mt_send_notifications should not be called for unpublished posts' );
	}

	/**
	 * Test that notification is sent when a published payment has not been notified yet.
	 */
	public function test_generate_notifications_sends_notification_on_first_publish() {
		$payment_id = $this->create_test_payment();

		// Set up payment metadata.
		update_post_meta( $payment_id, '_email', 'test@example.com' );
		update_post_meta( $payment_id, '_is_paid', 'Completed' );
		update_post_meta( $payment_id, '_notified', '' ); // Not yet notified.
		update_post_meta( $payment_id, '_last_status', '' );

		// Mock mt_send_notifications to capture the call.
		$called    = false;
		$call_args = array();

		add_action(
			'mt_send_notifications',
			function( $status, $details, $error_status, $resend ) use ( &$called, &$call_args ) {
				$called     = true;
				$call_args  = array(
					'status'       => $status,
					'details'      => $details,
					'error_status' => $error_status,
					'resend'       => $resend,
				);
			},
			10,
			4
		);

		mt_generate_notifications( $payment_id );

		$this->assertTrue( $called, 'mt_send_notifications should be called for new published payment' );
		$this->assertEquals( 'Completed', $call_args['status'], 'Status should be Completed' );
		$this->assertEquals( 'test@example.com', $call_args['details']['email'], 'Email should be set' );
		$this->assertEquals( $payment_id, $call_args['details']['id'], 'Payment ID should be set' );
	}

	/**
	 * Test that notification is not sent when already notified (unless resending).
	 */
	public function test_generate_notifications_does_not_resend_without_flag() {
		$payment_id = $this->create_test_payment();

		// Set up payment metadata - already notified.
		update_post_meta( $payment_id, '_email', 'test@example.com' );
		update_post_meta( $payment_id, '_is_paid', 'Completed' );
		update_post_meta( $payment_id, '_notified', 'true' ); // Already notified.
		update_post_meta( $payment_id, '_last_status', 'Completed' );

		// Mock mt_send_notifications to verify it's not called.
		$called = false;
		add_action(
			'mt_send_notifications',
			function() use ( &$called ) {
				$called = true;
			}
		);

		mt_generate_notifications( $payment_id );

		$this->assertFalse( $called, 'mt_send_notifications should not be called when already notified without resend flag' );
	}

	/**
	 * Test that notification is sent when payment transitions from Pending to Completed.
	 */
	public function test_generate_notifications_sends_on_pending_to_completed_transition() {
		$payment_id = $this->create_test_payment();

		// Set up payment metadata - transitioning from Pending to Completed.
		update_post_meta( $payment_id, '_email', 'test@example.com' );
		update_post_meta( $payment_id, '_is_paid', 'Completed' );
		update_post_meta( $payment_id, '_notified', 'true' );
		update_post_meta( $payment_id, '_last_status', 'Pending' ); // Was Pending.

		// Mock mt_send_notifications to capture the call.
		$called    = false;
		$call_args = array();

		add_action(
			'mt_send_notifications',
			function( $status, $details, $error_status, $resend ) use ( &$called, &$call_args ) {
				$called     = true;
				$call_args  = array(
					'status'       => $status,
					'details'      => $details,
					'error_status' => $error_status,
					'resend'       => $resend,
				);
			},
			10,
			4
		);

		mt_generate_notifications( $payment_id );

		$this->assertTrue( $called, 'mt_send_notifications should be called when payment transitions to Completed' );
		$this->assertEquals( 'Completed', $call_args['status'], 'Status should be Completed' );
	}

	/**
	 * Test that invalid email falls back to admin email and sets error status.
	 */
	public function test_generate_notifications_handles_invalid_email() {
		$payment_id = $this->create_test_payment();

		// Set up payment metadata with invalid email.
		update_post_meta( $payment_id, '_email', 'not-an-email' );
		update_post_meta( $payment_id, '_is_paid', 'Completed' );
		update_post_meta( $payment_id, '_notified', '' );
		update_post_meta( $payment_id, '_last_status', '' );

		// Mock mt_send_notifications to capture the call.
		$called    = false;
		$call_args = array();

		add_action(
			'mt_send_notifications',
			function( $status, $details, $error_status, $resend ) use ( &$called, &$call_args ) {
				$called     = true;
				$call_args  = array(
					'status'       => $status,
					'details'      => $details,
					'error_status' => $error_status,
					'resend'       => $resend,
				);
			},
			10,
			4
		);

		mt_generate_notifications( $payment_id );

		$this->assertTrue( $called, 'mt_send_notifications should be called even with invalid email' );
		$this->assertEquals( 'invalid_email', $call_args['error_status'], 'Error status should be set to invalid_email' );
		$this->assertEquals( get_option( 'admin_email' ), $call_args['details']['email'], 'Email should fall back to admin email' );
	}

	/**
	 * Test that resend flag triggers notification even if already notified.
	 */
	public function test_generate_notifications_respects_resend_flag() {
		$payment_id = $this->create_test_payment();

		// Set up payment metadata - already notified.
		update_post_meta( $payment_id, '_email', 'test@example.com' );
		update_post_meta( $payment_id, '_is_paid', 'Completed' );
		update_post_meta( $payment_id, '_notified', 'true' );
		update_post_meta( $payment_id, '_last_status', 'Completed' );

		// Mock mt_send_notifications to capture the call.
		$called    = false;
		$call_args = array();

		add_action(
			'mt_send_notifications',
			function( $status, $details, $error_status, $resend ) use ( &$called, &$call_args ) {
				$called     = true;
				$call_args  = array(
					'status'       => $status,
					'details'      => $details,
					'error_status' => $error_status,
					'resend'       => $resend,
				);
			},
			10,
			4
		);

		// Simulate a resend request with valid nonce.
		$nonce = wp_create_nonce( 'mt-meta-nonce' );
		$_POST['mt-meta-nonce'] = $nonce;

		mt_generate_notifications( $payment_id );

		$this->assertTrue( $called, 'mt_send_notifications should be called with valid resend nonce' );
		$this->assertTrue( $call_args['resend'], 'Resend flag should be true' );

		// Clean up POST data.
		unset( $_POST['mt-meta-nonce'] );
	}

	/**
	 * Test that payment title is included in details.
	 */
	public function test_generate_notifications_includes_payment_title() {
		$payment_id = $this->create_test_payment( array( 'post_title' => 'Test Payment #123' ) );

		// Set up payment metadata.
		update_post_meta( $payment_id, '_email', 'test@example.com' );
		update_post_meta( $payment_id, '_is_paid', 'Completed' );
		update_post_meta( $payment_id, '_notified', '' );
		update_post_meta( $payment_id, '_last_status', '' );

		// Mock mt_send_notifications to capture the call.
		$call_args = array();

		add_action(
			'mt_send_notifications',
			function( $status, $details, $error_status, $resend ) use ( &$call_args ) {
				$call_args = array(
					'status'  => $status,
					'details' => $details,
				);
			},
			10,
			4
		);

		mt_generate_notifications( $payment_id );

		$this->assertEquals( 'Test Payment #123', $call_args['details']['name'], 'Payment title should be included in details' );
	}

	/**
	 * Test that notification status reflects the payment status.
	 */
	public function test_generate_notifications_reflects_payment_status() {
		$payment_id = $this->create_test_payment();

		// Set up payment metadata with Pending status.
		update_post_meta( $payment_id, '_email', 'test@example.com' );
		update_post_meta( $payment_id, '_is_paid', 'Pending' );
		update_post_meta( $payment_id, '_notified', '' );
		update_post_meta( $payment_id, '_last_status', '' );

		// Mock mt_send_notifications to capture the call.
		$call_args = array();

		add_action(
			'mt_send_notifications',
			function( $status, $details, $error_status, $resend ) use ( &$call_args ) {
				$call_args['status'] = $status;
			},
			10,
			4
		);

		mt_generate_notifications( $payment_id );

		$this->assertEquals( 'Pending', $call_args['status'], 'Notification status should reflect payment status' );
	}

	/**
	 * Test that post revisions are ignored.
	 */
	public function test_generate_notifications_ignores_post_revisions() {
		// Create a parent payment post.
		$parent_id = $this->create_test_payment();

		// Mock wp_is_post_revision to return true for a revision.
		$called = false;
		add_action(
			'mt_send_notifications',
			function() use ( &$called ) {
				$called = true;
			}
		);

		// Create a revision. Use wp_save_post_revision if available or mock the scenario.
		$revision_id = wp_save_post_revision( $parent_id );

		if ( $revision_id ) {
			// If revision was created, test that it's ignored.
			mt_generate_notifications( $revision_id );
			$this->assertFalse( $called, 'mt_send_notifications should not be called for post revisions' );
		}
	}

	/**
	 * Test that different payment statuses are passed correctly to mt_send_notifications.
	 */
	public function test_generate_notifications_different_payment_statuses() {
		$statuses = array( 'Completed', 'Pending', 'Failed', 'Processing' );

		foreach ( $statuses as $status ) {
			$payment_id = $this->create_test_payment();

			// Set up payment metadata.
			update_post_meta( $payment_id, '_email', 'test@example.com' );
			update_post_meta( $payment_id, '_is_paid', $status );
			update_post_meta( $payment_id, '_notified', '' );
			update_post_meta( $payment_id, '_last_status', '' );

			// Mock mt_send_notifications to capture the call.
			$captured_status = null;

			add_action(
				'mt_send_notifications',
				function( $received_status ) use ( &$captured_status ) {
					$captured_status = $received_status;
				},
				10,
				4
			);

			mt_generate_notifications( $payment_id );

			$this->assertEquals( $status, $captured_status, "Status $status should be passed to mt_send_notifications" );

			// Clean up the action for the next iteration.
			remove_all_actions( 'mt_send_notifications' );
		}
	}

	/**
	 * Test that error status quo is set by default.
	 */
	public function test_generate_notifications_default_error_status() {
		$payment_id = $this->create_test_payment();

		// Set up payment metadata with valid email.
		update_post_meta( $payment_id, '_email', 'test@example.com' );
		update_post_meta( $payment_id, '_is_paid', 'Completed' );
		update_post_meta( $payment_id, '_notified', '' );
		update_post_meta( $payment_id, '_last_status', '' );

		// Mock mt_send_notifications to capture the call.
		$call_args = array();

		add_action(
			'mt_send_notifications',
			function( $status, $details, $error_status, $resend ) use ( &$call_args ) {
				$call_args['error_status'] = $error_status;
			},
			10,
			4
		);

		mt_generate_notifications( $payment_id );

		$this->assertEquals( 'quo', $call_args['error_status'], 'Default error status should be quo' );
	}

	/**
	 * Test that resend flag is false when no nonce is present.
	 */
	public function test_generate_notifications_resend_flag_false_without_nonce() {
		$payment_id = $this->create_test_payment();

		// Set up payment metadata - already notified.
		update_post_meta( $payment_id, '_email', 'test@example.com' );
		update_post_meta( $payment_id, '_is_paid', 'Completed' );
		update_post_meta( $payment_id, '_notified', 'true' );
		update_post_meta( $payment_id, '_last_status', 'Completed' );

		// Don't set any nonce in $_POST.

		// Mock mt_send_notifications to capture the call.
		$call_args = array();

		add_action(
			'mt_send_notifications',
			function( $status, $details, $error_status, $resend ) use ( &$call_args ) {
				$call_args['resend'] = $resend;
			},
			10,
			4
		);

		// This should not call mt_send_notifications without a valid nonce.
		mt_generate_notifications( $payment_id );

		$this->assertEmpty( $call_args, 'Without nonce, mt_send_notifications should not be called' );
	}

	/**
	 * Test that resend flag is true when nonce is present and valid.
	 */
	public function test_generate_notifications_resend_flag_true_with_valid_nonce() {
		$payment_id = $this->create_test_payment();

		// Set up payment metadata - already notified.
		update_post_meta( $payment_id, '_email', 'test@example.com' );
		update_post_meta( $payment_id, '_is_paid', 'Completed' );
		update_post_meta( $payment_id, '_notified', 'true' );
		update_post_meta( $payment_id, '_last_status', 'Completed' );

		// Mock mt_send_notifications to capture the call.
		$call_args = array();

		add_action(
			'mt_send_notifications',
			function( $status, $details, $error_status, $resend ) use ( &$call_args ) {
				$call_args['resend'] = $resend;
			},
			10,
			4
		);

		// Simulate a resend request with valid nonce.
		$nonce = wp_create_nonce( 'mt-meta-nonce' );
		$_POST['mt-meta-nonce'] = $nonce;

		mt_generate_notifications( $payment_id );

		$this->assertTrue( $call_args['resend'], 'Resend flag should be true with valid nonce' );

		// Clean up POST data.
		unset( $_POST['mt-meta-nonce'] );
	}

	/**
	 * Test that notification is sent on status transition from Pending to Completed with notified flag set.
	 */
	public function test_generate_notifications_pending_to_completed_transition_with_notified_flag() {
		$payment_id = $this->create_test_payment();

		// Set up payment metadata - transitioning from Pending to Completed, but was notified.
		update_post_meta( $payment_id, '_email', 'test@example.com' );
		update_post_meta( $payment_id, '_is_paid', 'Completed' );
		update_post_meta( $payment_id, '_notified', 'true' );
		update_post_meta( $payment_id, '_last_status', 'Pending' );

		// Mock mt_send_notifications to capture the call.
		$called = false;

		add_action(
			'mt_send_notifications',
			function() use ( &$called ) {
				$called = true;
			}
		);

		mt_generate_notifications( $payment_id );

		$this->assertTrue( $called, 'Should send notification when transitioning from Pending to Completed even if notified flag is set' );
	}

	/**
	 * Test that all required details are passed correctly.
	 */
	public function test_generate_notifications_passes_all_required_details() {
		$payment_id  = $this->create_test_payment( array( 'post_title' => 'Order #999' ) );
		$test_email  = 'customer@example.com';

		// Set up payment metadata.
		update_post_meta( $payment_id, '_email', $test_email );
		update_post_meta( $payment_id, '_is_paid', 'Completed' );
		update_post_meta( $payment_id, '_notified', '' );
		update_post_meta( $payment_id, '_last_status', '' );

		// Mock mt_send_notifications to capture the call.
		$call_args = array();

		add_action(
			'mt_send_notifications',
			function( $status, $details ) use ( &$call_args ) {
				$call_args['details'] = $details;
			},
			10,
			4
		);

		mt_generate_notifications( $payment_id );

		$this->assertArrayHasKey( 'email', $call_args['details'], 'Details should include email' );
		$this->assertArrayHasKey( 'name', $call_args['details'], 'Details should include name' );
		$this->assertArrayHasKey( 'id', $call_args['details'], 'Details should include id' );
		$this->assertEquals( $test_email, $call_args['details']['email'], 'Email should match' );
		$this->assertEquals( 'Order #999', $call_args['details']['name'], 'Name should match post title' );
		$this->assertEquals( $payment_id, $call_args['details']['id'], 'ID should match payment ID' );
	}

	/**
	 * Test that empty email string triggers invalid_email error status.
	 */
	public function test_generate_notifications_handles_empty_email() {
		$payment_id = $this->create_test_payment();

		// Set up payment metadata with empty email.
		update_post_meta( $payment_id, '_email', '' );
		update_post_meta( $payment_id, '_is_paid', 'Completed' );
		update_post_meta( $payment_id, '_notified', '' );
		update_post_meta( $payment_id, '_last_status', '' );

		// Mock mt_send_notifications to capture the call.
		$call_args = array();

		add_action(
			'mt_send_notifications',
			function( $status, $details, $error_status, $resend ) use ( &$call_args ) {
				$call_args = array(
					'error_status' => $error_status,
					'email'        => $details['email'],
				);
			},
			10,
			4
		);

		mt_generate_notifications( $payment_id );

		$this->assertEquals( 'invalid_email', $call_args['error_status'], 'Error status should be invalid_email for empty email' );
		$this->assertEquals( get_option( 'admin_email' ), $call_args['email'], 'Email should fall back to admin email' );
	}

	/**
	 * Test that notification flow condition - not notified OR resend OR pending to completed transition.
	 */
	public function test_generate_notifications_respects_notification_conditions() {
		// Scenario 1: Not notified yet.
		$payment_id1 = $this->create_test_payment();
		update_post_meta( $payment_id1, '_email', 'test@example.com' );
		update_post_meta( $payment_id1, '_is_paid', 'Completed' );
		update_post_meta( $payment_id1, '_notified', '' );
		update_post_meta( $payment_id1, '_last_status', '' );

		$called1 = false;
		add_action(
			'mt_send_notifications',
			function() use ( &$called1 ) {
				$called1 = true;
			}
		);

		mt_generate_notifications( $payment_id1 );
		$this->assertTrue( $called1, 'Should send notification when not yet notified' );

		remove_all_actions( 'mt_send_notifications' );

		// Scenario 2: Already notified and no status transition.
		$payment_id2 = $this->create_test_payment();
		update_post_meta( $payment_id2, '_email', 'test@example.com' );
		update_post_meta( $payment_id2, '_is_paid', 'Completed' );
		update_post_meta( $payment_id2, '_notified', 'true' );
		update_post_meta( $payment_id2, '_last_status', 'Completed' );

		$called2 = false;
		add_action(
			'mt_send_notifications',
			function() use ( &$called2 ) {
				$called2 = true;
			}
		);

		mt_generate_notifications( $payment_id2 );
		$this->assertFalse( $called2, 'Should not send notification when already notified without resend' );
	}

	/**
	 * Helper function to create a test payment post.
	 *
	 * @param array $args Optional arguments to override defaults.
	 * @return int Payment post ID.
	 */
	private function create_test_payment( $args = array() ) {
		$defaults = array(
			'post_type'   => 'mt-payments',
			'post_status' => 'publish',
			'post_title'  => 'Test Payment',
		);

		$args = array_merge( $defaults, $args );

		return $this->factory->post->create( $args );
	}
}
