<?php
/**
 * Tests for gateway purchase validation.
 *
 * @package My_Tickets
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound

/**
 * Exercise the gateway processors with altered purchase details.
 */
class Tests_My_Tickets_Gateway_Purchase_Validation extends WP_UnitTestCase {
	/** Original POST data.
	 *
	 * @var array
	 */
	private $original_post;
	/** Original request data.
	 *
	 * @var array
	 */
	private $original_request;
	/** Payment fixture.
	 *
	 * @var int
	 */
	private $payment_id;
	/** Captured messages.
	 *
	 * @var array
	 */
	private $mail;
	/** Captured HTTP requests.
	 *
	 * @var array
	 */
	private $http_requests;
	/** Data passed to the payment handler.
	 *
	 * @var array|null
	 */
	private $payment_data;
	/** Mock IPN response body.
	 *
	 * @var string
	 */
	private $ipn_body;
	/** Mock IPN response code.
	 *
	 * @var int
	 */
	private $ipn_code;

	/** Set up payment settings and test hooks. */
	public function set_up(): void {
		parent::set_up();

		$this->original_post    = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$this->original_request = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$this->mail             = array();
		$this->http_requests    = array();
		$this->payment_data     = null;
		$this->ipn_body         = 'VERIFIED';
		$this->ipn_code         = 200;

		$options                                   = mt_get_settings();
		$options['mt_gateway']                     = array( 'offline', 'paypal' );
		$options['mt_gateways']['paypal']['email'] = 'merchant@example.com';
		$options['mt_currency']                    = 'USD';
		$options['mt_use_sandbox']                 = 'true';
		$options['mt_handling']                    = 2;
		$options['mt_ticket_handling']             = 0;
		$options['mt_members_discount']            = 0;
		$options['mt_gateways']['offline']['mt_handling'] = 'false';
		$options['mt_to']                                 = 'admin@example.com';
		update_option( 'mt_settings', $options );

		$this->payment_id = self::factory()->post->create(
			array(
				'post_type'   => 'mt-payments',
				'post_status' => 'draft',
			)
		);
		update_post_meta( $this->payment_id, '_total_paid', '25.00' );
		update_post_meta( $this->payment_id, '_donation', '5.00' );

		add_filter( 'wp_die_handler', array( $this, 'die_handler' ), 100 );
		add_filter( 'wp_die_ajax_handler', array( $this, 'die_handler' ), 100 );
		add_filter( 'pre_wp_mail', array( $this, 'capture_mail' ), 10, 2 );
		add_filter( 'pre_http_request', array( $this, 'mock_paypal_ipn' ), 10, 3 );
	}

	/** Restore request data and test hooks. */
	public function tear_down(): void {
		remove_filter( 'wp_die_handler', array( $this, 'die_handler' ), 100 );
		remove_filter( 'wp_die_ajax_handler', array( $this, 'die_handler' ), 100 );
		remove_filter( 'pre_wp_mail', array( $this, 'capture_mail' ), 10 );
		remove_filter( 'pre_http_request', array( $this, 'mock_paypal_ipn' ), 10 );
		remove_filter( 'mt_filter_payment_data', array( $this, 'capture_payment' ), 10 );
		remove_filter( 'mt_custom_charges', array( $this, 'custom_charge' ), 10 );
		$_POST    = $this->original_post;
		$_REQUEST = $this->original_request;
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/** Return a handler that turns wp_die into an exception. */
	public function die_handler() {
		return array( $this, 'throw_gateway_error' );
	}

	/**
	 * Stop at the gateway's wp_die call.
	 *
	 * @param string $message Error message.
	 * @throws MT_Test_Gateway_Error Always.
	 */
	public function throw_gateway_error( $message ) {
		throw new MT_Test_Gateway_Error( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}

	/**
	 * Capture mail and stop when an error is reported.
	 *
	 * @param mixed $result Existing preempted result.
	 * @param array $mail Message attributes.
	 * @return bool
	 * @throws MT_Test_Gateway_Error When a payment error is reported.
	 */
	public function capture_mail( $result, $mail ) {
		$this->mail[] = $mail;
		if ( 'Payment Conditions Error' === $mail['subject']
			|| 0 === strpos( $mail['subject'], 'INVALID Response from My Tickets Payment:' )
			|| 0 === strpos( $mail['subject'], 'WP HTTP Failed to contact the payment gateway:' )
		) {
			throw new MT_Test_Gateway_Error( $mail['message'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		return true;
	}

	/**
	 * Replace the PayPal verification request with a controlled response.
	 *
	 * @param mixed  $preempt Existing preempted response.
	 * @param array  $args HTTP arguments.
	 * @param string $url Request URL.
	 * @return array
	 */
	public function mock_paypal_ipn( $preempt, $args, $url ) {
		$this->http_requests[] = array(
			'url'  => $url,
			'args' => $args,
		);
		return array(
			'body'     => $this->ipn_body,
			'response' => array( 'code' => $this->ipn_code ),
			'headers'  => array(),
			'cookies'  => array(),
		);
	}

	/**
	 * Stop before the payment handler changes the purchase.
	 *
	 * @param array $data Payment data.
	 * @throws MT_Test_Gateway_Payment Always.
	 */
	public function capture_payment( $data ) {
		$this->payment_data = $data;
		throw new MT_Test_Gateway_Payment();
	}

	/** Return an additional cart charge. */
	public function custom_charge() {
		return 3;
	}

	/** Create a paid cart and offline gateway request. */
	private function prepare_offline_purchase() {
		$user_id  = self::factory()->user->create();
		$event_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		wp_set_current_user( $user_id );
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
						'tickets' => 100,
						'sold'    => 0,
						'close'   => '',
					),
				),
			)
		);
		update_user_meta( $user_id, '_mt_user_cart', array( $event_id => array( 'standard' => 1 ) ) );
		update_user_meta( $user_id, '_mt_user_payment', $this->payment_id );
		add_filter( 'mt_custom_charges', array( $this, 'custom_charge' ) );

		$_POST = array(
			'mt_gateway_offline' => 'true',
			'mt_offline_nonce'   => wp_create_nonce( 'mt_offline_payment' ),
			'mt_item'            => (string) $this->payment_id,
			'mt_amount'          => '30.00',
			'mt_shipping'        => '4.00',
			'mt_currency'        => 'USD',
		);
	}

	/** Prepare a valid PayPal notification. */
	private function prepare_paypal_ipn() {
		$_REQUEST = array( 'mt_paypal_ipn' => 'true' );
		$_POST    = array(
			'payment_status' => 'Completed',
			'item_number'    => (string) $this->payment_id,
			'mc_gross'       => '30.00',
			'mc_currency'    => 'USD',
			'receiver_email' => 'merchant@example.com',
			'payer_email'    => 'buyer@example.com',
			'first_name'     => 'Test',
			'last_name'      => 'Buyer',
			'mc_fee'         => '1.00',
			'txn_id'         => 'test-transaction',
		);
	}

	/**
	 * Reject altered offline payment amounts.
	 *
	 * @param string $amount Submitted amount.
	 * @dataProvider offline_invalid_amounts
	 */
	public function test_offline_rejects_altered_amount( $amount ) {
		$this->prepare_offline_purchase();
		$_POST['mt_amount'] = $amount;
		add_filter( 'mt_filter_payment_data', array( $this, 'capture_payment' ) );

		try {
			mt_offline_processor();
			$this->fail( 'The altered offline amount was accepted.' );
		} catch ( MT_Test_Gateway_Error $error ) {
			$this->assertSame( 'My Tickets: Amount submitted to cart does not match payment.', $error->getMessage() );
		}
		$this->assertSame( '', get_post_meta( $this->payment_id, '_is_paid', true ) );
		$this->assertEquals( $this->payment_id, mt_get_data( 'payment' ) );
	}

	/**
	 * Provide altered offline amounts.
	 *
	 * @return array
	 */
	public function offline_invalid_amounts() {
		return array(
			'underpayment'    => array( '25.00' ),
			'zero amount'     => array( '0.00' ),
			'excess amount'   => array( '31.00' ),
			'negative amount' => array( '-30.00' ),
		);
	}

	/** Capture offline errors even if an earlier test enabled AJAX mode. */
	public function test_offline_rejects_altered_amount_in_ajax_mode() {
		$this->prepare_offline_purchase();
		$_POST['mt_amount'] = '25.00';
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', array( $this, 'get_wp_die_handler' ) );
		add_filter( 'mt_filter_payment_data', array( $this, 'capture_payment' ) );

		try {
			mt_offline_processor();
			$this->fail( 'The altered offline amount was accepted.' );
		} catch ( MT_Test_Gateway_Error $error ) {
			$this->assertSame( 'My Tickets: Amount submitted to cart does not match payment.', $error->getMessage() );
		} finally {
			remove_filter( 'wp_doing_ajax', '__return_true' );
			remove_filter( 'wp_die_ajax_handler', array( $this, 'get_wp_die_handler' ) );
		}

		$this->assertSame( '', get_post_meta( $this->payment_id, '_is_paid', true ) );
	}

	/** Reject attempts to use a disabled gateway for a paid cart. */
	public function test_offline_rejects_disabled_gateway_for_paid_cart() {
		$this->prepare_offline_purchase();
		$options               = mt_get_settings();
		$options['mt_gateway'] = array( 'paypal' );
		update_option( 'mt_settings', $options );
		add_filter( 'mt_filter_payment_data', array( $this, 'capture_payment' ) );

		try {
			mt_offline_processor();
			$this->fail( 'The disabled offline gateway was accepted.' );
		} catch ( MT_Test_Gateway_Error $error ) {
			$this->assertSame( 'My Tickets: Offline gateway is not enabled.', $error->getMessage() );
		}
		$this->assertSame( '', get_post_meta( $this->payment_id, '_is_paid', true ) );
	}

	/** Accept the expected amount including handling and custom charges. */
	public function test_offline_accepts_expected_amount_with_charges() {
		$this->prepare_offline_purchase();
		add_filter( 'mt_filter_payment_data', array( $this, 'capture_payment' ) );
		try {
			mt_offline_processor();
			$this->fail( 'The payment handler was not reached.' );
		} catch ( MT_Test_Gateway_Payment $error ) {
			$this->assertSame( $this->payment_id, (int) $this->payment_data['purchase_id'] );
			$this->assertSame( 'Pending', $this->payment_data['status'] );
		}
	}

	/**
	 * Reject verified IPNs with changed purchase conditions.
	 *
	 * @param string $field Changed field.
	 * @param string $value Changed value.
	 * @param string $expected_error Expected error text.
	 * @dataProvider paypal_invalid_fields
	 */
	public function test_paypal_rejects_altered_payment_conditions( $field, $value, $expected_error ) {
		$this->prepare_paypal_ipn();
		$_POST[ $field ] = $value;
		add_filter( 'mt_filter_payment_data', array( $this, 'capture_payment' ) );

		try {
			mt_paypal_ipn();
			$this->fail( 'The altered PayPal payment was accepted.' );
		} catch ( MT_Test_Gateway_Error $error ) {
			$this->assertStringContainsString( $expected_error, $error->getMessage() );
		}

		$this->assertCount( 1, $this->http_requests );
		$this->assertSame( 'https://ipnpb.sandbox.paypal.com/cgi-bin/webscr', $this->http_requests[0]['url'] );
		$this->assertSame( '_notify-validate', $this->http_requests[0]['args']['body']['cmd'] );
		$this->assertSame( $value, $this->http_requests[0]['args']['body'][ $field ] );
		$this->assertCount( 1, $this->mail );
		$this->assertSame( 'admin@example.com', $this->mail[0]['to'] );
		$this->assertNull( $this->payment_data );
		$this->assertSame( '', get_post_meta( $this->payment_id, '_is_paid', true ) );
	}

	/**
	 * Provide invalid PayPal purchase conditions.
	 *
	 * @return array
	 */
	public function paypal_invalid_fields() {
		return array(
			'underpayment' => array( 'mc_gross', '29.99', 'Price paid did not match the price expected' ),
			'overpayment'  => array( 'mc_gross', '30.01', 'Price paid did not match the price expected' ),
			'currency'     => array( 'mc_currency', 'EUR', 'Currency received did not match the currency expected' ),
			'receiver'     => array( 'receiver_email', 'other@example.com', 'Receiver Email and PayPal Email did not match' ),
		);
	}

	/**
	 * Accept matching payments and refunds with different totals.
	 *
	 * @param string $status PayPal payment status.
	 * @param string $amount PayPal gross amount.
	 * @dataProvider paypal_valid_payments
	 */
	public function test_paypal_accepts_valid_amount_or_refund( $status, $amount ) {
		$this->prepare_paypal_ipn();
		$_POST['payment_status'] = $status;
		$_POST['mc_gross']       = $amount;
		add_filter( 'mt_filter_payment_data', array( $this, 'capture_payment' ) );

		try {
			mt_paypal_ipn();
			$this->fail( 'The payment handler was not reached.' );
		} catch ( MT_Test_Gateway_Payment $error ) {
			$this->assertSame( $status, $this->payment_data['status'] );
			$this->assertSame( (string) $this->payment_id, $this->payment_data['purchase_id'] );
		}
		$this->assertCount( 1, $this->http_requests );
		$this->assertEmpty( $this->mail );
	}

	/**
	 * Provide valid PayPal notifications.
	 *
	 * @return array
	 */
	public function paypal_valid_payments() {
		return array(
			'expected amount including donation' => array( 'Completed', '30.00' ),
			'equivalent decimal amount'          => array( 'Completed', '30.0' ),
			'refund with different amount'       => array( 'Refunded', '-10.00' ),
		);
	}

	/**
	 * Reject invalid responses and HTTP failures from IPN verification.
	 *
	 * @param string $body Response body.
	 * @param int    $code HTTP status.
	 * @param string $subject Expected error subject.
	 * @dataProvider paypal_invalid_responses
	 */
	public function test_paypal_rejects_failed_ipn_verification( $body, $code, $subject ) {
		$this->prepare_paypal_ipn();
		$this->ipn_body = $body;
		$this->ipn_code = $code;

		try {
			mt_paypal_ipn();
			$this->fail( 'The failed PayPal verification was accepted.' );
		} catch ( MT_Test_Gateway_Error $error ) {
			$this->assertCount( 1, $this->mail );
			$this->assertStringContainsString( $subject, $this->mail[0]['subject'] );
		}
		$this->assertCount( 1, $this->http_requests );
		$this->assertSame( '', get_post_meta( $this->payment_id, '_is_paid', true ) );
		$this->assertSame( 'draft', get_post_status( $this->payment_id ) );
	}

	/**
	 * Provide invalid verification responses.
	 *
	 * @return array
	 */
	public function paypal_invalid_responses() {
		return array(
			'invalid IPN' => array( 'INVALID', 200, 'INVALID Response from My Tickets Payment: INVALID' ),
			'HTTP error'  => array( 'VERIFIED', 500, 'WP HTTP Failed to contact the payment gateway: 500' ),
		);
	}
}

/** Indicates a gateway error was reported. */
class MT_Test_Gateway_Error extends Exception {}

/** Stops processing once payment data reaches the handler. */
class MT_Test_Gateway_Payment extends Exception {}
