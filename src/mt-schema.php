<?php
/**
 * Schema.org data for ticketed posts.
 *
 * @category Core
 * @package  My Tickets
 * @author   Joe Dolson
 * @license  GPLv2 or later
 * @link     https://www.joedolson.com/my-tickets/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly.

/**
 * Generate Schema.org Offer data for a post with ticket sales.
 *
 * @param int    $post_id Post ID.
 * @param string $url URL where tickets can be purchased.
 *
 * @return array Array of Offer schema objects. Empty if the post does not sell tickets.
 */
function mt_get_offers_schema( $post_id, $url ) {
	$registration = get_post_meta( $post_id, '_mt_registration_options', true );
	if ( ! is_array( $registration ) || empty( $registration['prices'] ) || ! is_array( $registration['prices'] ) ) {
		return array();
	}
	if ( 'mc-events' === get_post_type( $post_id ) ) {
		$sell = get_post_meta( $post_id, '_mt_sell_tickets', true );
		if ( ! $sell || 'false' === $sell ) {
			return array();
		}
	}
	$options = mt_get_settings();
	$offers  = array();
	foreach ( $registration['prices'] as $type => $ticket_type ) {
		if ( ! is_array( $ticket_type ) || ! isset( $ticket_type['price'] ) || '' === $ticket_type['price'] ) {
			continue;
		}
		$price     = mt_calculate_discount( $ticket_type['price'], $post_id );
		$inventory = mt_check_inventory( $post_id, $type );
		$close     = mt_get_ticket_type_close( $ticket_type, $registration );
		$available = ( is_array( $inventory ) && $inventory['available'] > 0 );
		if ( mt_ticket_type_expired( $post_id, $type ) || ( $close && $close < time() ) ) {
			$available = false;
		}
		$offer = array(
			'@type'         => 'Offer',
			'name'          => wp_strip_all_tags( $type ),
			'url'           => $url,
			'price'         => $price,
			'priceCurrency' => $options['mt_currency'],
			'availability'  => ( $available ) ? 'https://schema.org/InStock' : 'https://schema.org/SoldOut',
		);
		if ( $close ) {
			$offer['validThrough'] = gmdate( 'c', $close );
		}
		$offers[] = $offer;
	}
	/**
	 * Filter the Schema.org Offer data for a ticketed post.
	 *
	 * @hook mt_offers_schema
	 *
	 * @param array $offers Array of Offer schema objects.
	 * @param int   $post_id Post ID.
	 *
	 * @return array
	 */
	return apply_filters( 'mt_offers_schema', $offers, $post_id );
}

/**
 * Extend My Calendar event schema with ticketing data.
 *
 * @param array  $schema Event schema.
 * @param object $e Event object.
 *
 * @return array
 */
function mt_extend_mc_event_schema( $schema, $e ) {
	if ( ! is_object( $e ) || empty( $e->event_post ) || ! is_array( $schema ) ) {
		return $schema;
	}
	$url    = ( isset( $schema['url'] ) ) ? $schema['url'] : get_permalink( $e->event_post );
	$offers = mt_get_offers_schema( (int) $e->event_post, $url );
	if ( empty( $offers ) ) {
		return $schema;
	}
	if ( ! isset( $schema['eventStatus'] ) ) {
		$schema['eventStatus'] = 'https://schema.org/EventScheduled';
	}
	$schema['offers'] = $offers;

	return $schema;
}
add_filter( 'mc_event_schema', 'mt_extend_mc_event_schema', 10, 2 );

/**
 * Generate Event schema for a non-My Calendar post with ticket sales.
 *
 * @param int $post_id Post ID.
 *
 * @return array
 */
function mt_post_event_schema( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || 'mc-events' === $post->post_type || get_post_meta( $post_id, '_mc_event_data', true ) ) {
		return array();
	}
	$options = mt_get_settings();
	if ( ! in_array( $post->post_type, (array) $options['mt_post_types'], true ) ) {
		return array();
	}
	$url    = get_permalink( $post );
	$offers = mt_get_offers_schema( $post_id, $url );
	if ( empty( $offers ) ) {
		return array();
	}
	$schema = array(
		'@context'    => 'https://schema.org',
		'@type'       => 'Event',
		'name'        => get_the_title( $post ),
		'description' => wp_strip_all_tags( get_the_excerpt( $post ) ),
		'url'         => $url,
		'eventStatus' => 'https://schema.org/EventScheduled',
		'offers'      => $offers,
	);
	$image  = get_the_post_thumbnail_url( $post, 'full' );
	if ( $image ) {
		$schema['image'] = $image;
	}
	$registration = get_post_meta( $post_id, '_mt_registration_options', true );
	if ( isset( $registration['counting_method'] ) && 'event' === $registration['counting_method'] ) {
		// Event counting uses the date of each occurrence as the ticket label.
		$dates = array();
		foreach ( $registration['prices'] as $ticket_type ) {
			if ( ! is_array( $ticket_type ) || empty( $ticket_type['label'] ) ) {
				continue;
			}
			$time = strtotime( $ticket_type['label'] );
			if ( $time ) {
				$dates[] = $time;
			}
		}
		if ( ! empty( $dates ) ) {
			$schema['startDate'] = wp_date( 'c', min( $dates ) );
		}
	}
	/**
	 * Filter Schema.org Event data for a ticketed post that is not a My Calendar event.
	 *
	 * @hook mt_post_event_schema
	 *
	 * @param array $schema Event schema.
	 * @param int   $post_id Post ID.
	 *
	 * @return array
	 */
	return apply_filters( 'mt_post_event_schema', $schema, $post_id );
}

/**
 * Add Event schema to the Yoast SEO schema graph for ticketed posts.
 *
 * @param array             $graph   The schema graph.
 * @param Meta_Tags_Context $context Context value object.
 *
 * @return array
 */
function mt_add_yoast_schema( $graph, $context ) {
	if ( is_singular() ) {
		$schema = mt_post_event_schema( get_the_ID() );
		if ( ! empty( $schema ) ) {
			unset( $schema['@context'] );
			$schema['mainEntityOfPage'] = array( '@id' => $context->canonical );
			$graph[]                    = $schema;
		}
	}

	return $graph;
}
add_filter( 'wpseo_schema_graph', 'mt_add_yoast_schema', 10, 2 );

/**
 * Output Event schema in the head for ticketed posts when Yoast SEO is not active.
 */
function mt_head_schema() {
	if ( defined( 'WPSEO_VERSION' ) || ! is_singular() ) {
		return;
	}
	$schema = mt_post_event_schema( get_the_ID() );
	if ( ! empty( $schema ) ) {
		echo PHP_EOL . '<script type="application/ld+json">' . PHP_EOL . '[' . wp_json_encode( map_deep( $schema, 'esc_html' ), JSON_UNESCAPED_SLASHES ) . ']' . PHP_EOL . '</script>' . PHP_EOL;
	}
}
add_action( 'wp_head', 'mt_head_schema' );
