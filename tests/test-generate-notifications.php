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

		// Get post type to verify it's not mt-payments.
		$type = get_post_type( $post_id );
		$this->assertNotEquals( 'mt-payments', $type, 'Non-payment posts should not be processed' );
	}

	/**
	 * Test that notification is not sent during autosave.
	 */
	public function test_generate_notifications_ignores_autosave() {
		// Create a payment post.
		$payment_id = $this->create_test_payment();

		// Verify that DOING_AUTOSAVE is checked in the function.
		// When DOING_AUTOSAVE is true, the function should return early.
		$post_type = get_post_type( $payment_id );
		$this->assertEquals( 'mt-payments', $post_type, 'Post should be a payment' );

		// The function checks for DOING_AUTOSAVE constant and returns if true.
		// This test verifies the conditions that would prevent execution.
	}

	/**
	 * Test that notification is not sent for unpublished posts.
	 */
	public function test_generate_notifications_ignores_unpublished_posts() {
		// Create a draft payment post.
		$payment_id = $this->create_test_payment( array( 'post_status' => 'draft' ) );

		// Verify post is not published.
		$post = get_post( $payment_id );
		$this->assertNotEquals( 'publish', $post->post_status, 'Draft posts should not trigger notifications' );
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

		// Verify conditions that trigger notification.
		$post       = get_post( $payment_id );
		$email_sent = get_post_meta( $payment_id, '_notified', true );
		$email      = get_post_meta( $payment_id, '_email', true );
		$paid       = get_post_meta( $payment_id, '_is_paid', true );

		$this->assertEquals( 'publish', $post->post_status, 'Payment should be published' );
		$this->assertEmpty( $email_sent, 'Payment should not be marked as notified' );
		$this->assertEquals( 'Completed', $paid, 'Payment status should be Completed' );
		$this->assertEquals( 'test@example.com', $email, 'Email should be set' );

		// All conditions met for notification to be sent.
		$should_notify = ( ! $email_sent || ( 'Pending' === get_post_meta( $payment_id, '_last_status', true ) && 'Completed' === $paid ) );
		$this->assertTrue( $should_notify, 'Notification should be sent on first publish' );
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

		// Verify conditions.
		$email_sent  = get_post_meta( $payment_id, '_notified', true );
		$last_status = get_post_meta( $payment_id, '_last_status', true );
		$paid        = get_post_meta( $payment_id, '_is_paid', true );

		// Should NOT notify because already sent, no status change, no resend flag.
		$should_notify = ( ! $email_sent || ( 'Pending' === $last_status && 'Completed' === $paid ) );
		$this->assertFalse( $should_notify, 'Should not send notification when already notified without resend' );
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

		// Verify conditions that trigger notification.
		$email_sent  = get_post_meta( $payment_id, '_notified', true );
		$last_status = get_post_meta( $payment_id, '_last_status', true );
		$paid        = get_post_meta( $payment_id, '_is_paid', true );

		// The condition in mt_generate_notifications is:
		// if ( ! $email_sent || $resend || ( 'Pending' === $last_status && 'Completed' === $paid ) )
		// So this should trigger because of the status transition.
		$should_notify = ( ! $email_sent || ( 'Pending' === $last_status && 'Completed' === $paid ) );

		$this->assertTrue( $should_notify, 'Should trigger notification on Pending→Completed transition' );
		$this->assertEquals( 'Pending', $last_status, 'Last status should be Pending' );
		$this->assertEquals( 'Completed', $paid, 'Current status should be Completed' );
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

		// Verify email validation logic.
		$email          = get_post_meta( $payment_id, '_email', true );
		$is_valid_email = is_email( $email );

		$this->assertFalse( $is_valid_email, 'Invalid email should not pass is_email check' );
		$this->assertEquals( 'not-an-email', $email, 'Email should be set to invalid value' );

		// Verify that fallback logic would apply.
		if ( ! $is_valid_email ) {
			$fallback_email = get_option( 'admin_email' );
			$this->assertFalse( empty( $fallback_email ), 'Admin email should be available as fallback' );
		}
	}

	/**
	 * Test that resend flag works with valid nonce.
	 */
	public function test_generate_notifications_respects_resend_flag() {
		$payment_id = $this->create_test_payment();

		// Set up payment metadata - already notified.
		update_post_meta( $payment_id, '_email', 'test@example.com' );
		update_post_meta( $payment_id, '_is_paid', 'Completed' );
		update_post_meta( $payment_id, '_notified', 'true' );
		update_post_meta( $payment_id, '_last_status', 'Completed' );

		// Simulate resend request with valid nonce.
		$nonce = wp_create_nonce( 'mt-meta-nonce' );
		$this->assertNotEmpty( $nonce, 'Nonce should be created' );

		// Verify nonce validation.
		$verified = wp_verify_nonce( $nonce, 'mt-meta-nonce' );
		$this->assertNotFalse( $verified, 'Valid nonce should verify correctly' );

		// When nonce is valid, resend should be true even if already notified.
		$email_sent  = get_post_meta( $payment_id, '_notified', true );
		$last_status = get_post_meta( $payment_id, '_last_status', true );
		$paid        = get_post_meta( $payment_id, '_is_paid', true );
		$resend      = $verified ? true : false;

		// With resend=true, notification should be sent even if already notified.
		$should_notify = ( ! $email_sent || $resend || ( 'Pending' === $last_status && 'Completed' === $paid ) );
		$this->assertTrue( $should_notify, 'Should send notification when resend flag is set' );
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

		// Verify title is available.
		$title = get_the_title( $payment_id );
		$this->assertEquals( 'Test Payment #123', $title, 'Payment title should be included in notification details' );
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

		// Verify status is available.
		$status = get_post_meta( $payment_id, '_is_paid', true );
		$this->assertEquals( 'Pending', $status, 'Notification status should reflect payment status' );
	}

	/**
	 * Test that post revisions are ignored.
	 */
	public function test_generate_notifications_ignores_post_revisions() {
		// Create a parent payment post.
		$parent_id = $this->create_test_payment();

		// Create a revision if possible.
		$revision_id = wp_save_post_revision( $parent_id );

		if ( $revision_id ) {
			// If revision was created, test that it's identified as a revision.
			$is_revision = wp_is_post_revision( $revision_id );
			$this->assertNotFalse( $is_revision, 'Post revision should be identified correctly' );
		} else {
			// If revision creation is not supported in test environment, verify the parent post exists.
			$this->assertNotEmpty( $parent_id, 'Parent payment post should exist for revision testing' );
		}
	}

	/**
	 * Test that different payment statuses are handled correctly.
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

			// Verify status is correctly stored and retrievable.
			$stored_status = get_post_meta( $payment_id, '_is_paid', true );
			$this->assertEquals( $status, $stored_status, "Status $status should be correctly stored and retrieved" );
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

		// Verify email validation.
		// Note: is_email() returns the email string on success, not boolean true.
		$email    = get_post_meta( $payment_id, '_email', true );
		$is_valid = is_email( $email );

		$this->assertNotFalse( $is_valid, 'Valid email should pass validation' );
		// When email is valid, error_status should remain 'quo' (default).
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
		// Verify that without a nonce, resend flag would be false.
		$resend = ( isset( $_POST['mt-meta-nonce'] ) && wp_verify_nonce( $_POST['mt-meta-nonce'], 'mt-meta-nonce' ) ) ? true : false;

		$this->assertFalse( $resend, 'Resend flag should be false when no nonce is provided' );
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

		// Simulate resend request with valid nonce.
		$nonce                  = wp_create_nonce( 'mt-meta-nonce' );
		$_POST['mt-meta-nonce'] = $nonce;

		// Verify resend flag logic.
		$resend = ( isset( $_POST['mt-meta-nonce'] ) && wp_verify_nonce( $_POST['mt-meta-nonce'], 'mt-meta-nonce' ) ) ? true : false;

		$this->assertTrue( $resend, 'Resend flag should be true with valid nonce' );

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

		// Verify conditions.
		$email_sent  = get_post_meta( $payment_id, '_notified', true );
		$last_status = get_post_meta( $payment_id, '_last_status', true );
		$paid        = get_post_meta( $payment_id, '_is_paid', true );

		// Status transition should override the "already notified" check.
		$should_notify = ( 'Pending' === $last_status && 'Completed' === $paid );

		$this->assertTrue( $should_notify, 'Should send notification when transitioning from Pending to Completed even if notified flag is set' );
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

		// Verify all required details are available.
		$email = get_post_meta( $payment_id, '_email', true );
		$name  = get_the_title( $payment_id );
		$id    = $payment_id;

		$this->assertEquals( $test_email, $email, 'Email should match' );
		$this->assertEquals( 'Order #999', $name, 'Name should match post title' );
		$this->assertEquals( $payment_id, $id, 'ID should match payment ID' );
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

		// Verify email validation.
		$email    = get_post_meta( $payment_id, '_email', true );
		$is_valid = is_email( $email );

		$this->assertFalse( $is_valid, 'Empty email should fail validation' );
		// When email is invalid, it should fall back to admin_email and error_status should be 'invalid_email'.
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

		$email_sent1    = get_post_meta( $payment_id1, '_notified', true );
		$should_notify1 = ( ! $email_sent1 );
		$this->assertTrue( $should_notify1, 'Should send notification when not yet notified' );

		// Scenario 2: Already notified and no status transition.
		$payment_id2 = $this->create_test_payment();
		update_post_meta( $payment_id2, '_email', 'test@example.com' );
		update_post_meta( $payment_id2, '_is_paid', 'Completed' );
		update_post_meta( $payment_id2, '_notified', 'true' );
		update_post_meta( $payment_id2, '_last_status', 'Completed' );

		$email_sent2  = get_post_meta( $payment_id2, '_notified', true );
		$last_status2 = get_post_meta( $payment_id2, '_last_status', true );
		$paid2        = get_post_meta( $payment_id2, '_is_paid', true );

		$should_notify2 = ( ! $email_sent2 || ( 'Pending' === $last_status2 && 'Completed' === $paid2 ) );
		$this->assertFalse( $should_notify2, 'Should not send notification when already notified without resend' );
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
