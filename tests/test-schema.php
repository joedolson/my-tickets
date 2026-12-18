<?php
/**
 * Tests for ticketing Schema.org data.
 *
 * @package My Tickets
 */

/**
 * Verify Event schema structure for ticketed posts.
 */
class Tests_My_Tickets_Schema extends WP_UnitTestCase {
	/**
	 * Create a post with ticket configuration.
	 *
	 * @param array  $prices Prices array.
	 * @param string $method Counting method.
	 *
	 * @return int Post ID.
	 */
	private function create_ticketed_post( $prices = array(), $method = 'discrete' ) {
		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_type'   => 'page',
				'post_title'  => 'Ticketed Post',
			)
		);
		if ( empty( $prices ) ) {
			$prices = array(
				'Standard' => array(
					'price'   => '25.00',
					'tickets' => 50,
					'sold'    => 0,
					'close'   => '',
				),
			);
		}
		update_post_meta(
			$post_id,
			'_mt_registration_options',
			array(
				'counting_method' => $method,
				'total'           => 100,
				'reg_expires'     => 0,
				'prices'          => $prices,
			)
		);

		return $post_id;
	}

	/**
	 * Posts without ticket data produce no offers or schema.
	 */
	public function test_no_schema_without_tickets() {
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		$this->assertSame( array(), mt_get_offers_schema( $post_id, 'https://example.org/' ) );
		$this->assertSame( array(), mt_post_event_schema( $post_id ) );
	}

	/**
	 * Offer structure for an available ticket type.
	 */
	public function test_offer_structure_in_stock() {
		$post_id = $this->create_ticketed_post();
		$offers  = mt_get_offers_schema( $post_id, 'https://example.org/event/' );

		$this->assertCount( 1, $offers );
		$this->assertSame( 'Offer', $offers[0]['@type'] );
		$this->assertSame( 'Standard', $offers[0]['name'] );
		$this->assertSame( 'https://example.org/event/', $offers[0]['url'] );
		$this->assertSame( '25.00', $offers[0]['price'] );
		$this->assertSame( mt_get_settings()['mt_currency'], $offers[0]['priceCurrency'] );
		$this->assertSame( 'https://schema.org/InStock', $offers[0]['availability'] );
		$this->assertArrayNotHasKey( 'validThrough', $offers[0] );
	}

	/**
	 * Sold out and closed ticket types are reported as SoldOut.
	 */
	public function test_offer_availability_sold_out_and_closed() {
		$post_id = $this->create_ticketed_post(
			array(
				'Sold'   => array(
					'price'   => '10.00',
					'tickets' => 5,
					'sold'    => 5,
					'close'   => '',
				),
				'Closed' => array(
					'price'   => '10.00',
					'tickets' => 5,
					'sold'    => 0,
					'close'   => time() - DAY_IN_SECONDS,
				),
				'Open'   => array(
					'price'   => '10.00',
					'tickets' => 5,
					'sold'    => 0,
					'close'   => time() + DAY_IN_SECONDS,
				),
			)
		);
		$offers  = mt_get_offers_schema( $post_id, 'https://example.org/' );

		$this->assertCount( 3, $offers );
		$this->assertSame( 'https://schema.org/SoldOut', $offers[0]['availability'] );
		$this->assertSame( 'https://schema.org/SoldOut', $offers[1]['availability'] );
		$this->assertSame( 'https://schema.org/InStock', $offers[2]['availability'] );
		$this->assertArrayHasKey( 'validThrough', $offers[2] );
	}

	/**
	 * Standalone Event schema structure.
	 */
	public function test_post_event_schema_structure() {
		$post_id = $this->create_ticketed_post();
		$schema  = mt_post_event_schema( $post_id );

		$this->assertSame( 'https://schema.org', $schema['@context'] );
		$this->assertSame( 'Event', $schema['@type'] );
		$this->assertSame( 'Ticketed Post', $schema['name'] );
		$this->assertSame( get_permalink( $post_id ), $schema['url'] );
		$this->assertSame( 'https://schema.org/EventScheduled', $schema['eventStatus'] );
		$this->assertCount( 1, $schema['offers'] );
	}

	/**
	 * Event counting uses the earliest ticket label as the start date.
	 */
	public function test_post_event_schema_start_date_from_event_method() {
		$post_id = $this->create_ticketed_post(
			array(
				'2030-06-02 10:00:00' => array(
					'price'   => '5.00',
					'tickets' => 5,
					'sold'    => 0,
				),
				'2030-06-01 10:00:00' => array(
					'price'   => '5.00',
					'tickets' => 5,
					'sold'    => 0,
				),
			),
			'event'
		);
		$schema  = mt_post_event_schema( $post_id );

		$this->assertSame( wp_date( 'c', strtotime( '2030-06-01 10:00:00' ) ), $schema['startDate'] );
	}

	/**
	 * Posts using My Calendar event data are not given standalone schema.
	 */
	public function test_post_event_schema_skips_calendar_events() {
		$post_id = $this->create_ticketed_post();
		update_post_meta( $post_id, '_mc_event_data', array( 'event_id' => 1 ) );

		$this->assertSame( array(), mt_post_event_schema( $post_id ) );
	}

	/**
	 * My Calendar schema is extended with offers, preserving existing status.
	 */
	public function test_extend_mc_event_schema() {
		$post_id = $this->create_ticketed_post();
		$event   = (object) array( 'event_post' => $post_id );
		$schema  = mt_extend_mc_event_schema(
			array(
				'@type' => 'Event',
				'url'   => 'https://example.org/mc/',
			),
			$event
		);

		$this->assertSame( 'https://schema.org/EventScheduled', $schema['eventStatus'] );
		$this->assertSame( 'https://example.org/mc/', $schema['offers'][0]['url'] );

		$schema = mt_extend_mc_event_schema( array( 'eventStatus' => 'https://schema.org/EventCancelled' ), $event );
		$this->assertSame( 'https://schema.org/EventCancelled', $schema['eventStatus'] );

		$no_tickets = (object) array( 'event_post' => self::factory()->post->create() );
		$this->assertArrayNotHasKey( 'offers', mt_extend_mc_event_schema( array( '@type' => 'Event' ), $no_tickets ) );
	}
}
