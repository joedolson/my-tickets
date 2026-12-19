<?php
/**
 * Class Tests_My_Tickets_General
 *
 * @package My Tickets
 */

/**
 * Sample test case.
 */
class Tests_My_Tickets_General extends WP_UnitTestCase {
	/**
	 * Verify not in debug mode.
	 */
	public function test_mt_not_in_debug_mode() {
		// Verify that the constant MT_DEBUG is false.
		$this->assertFalse( MT_DEBUG );
	}

	/**
	 * Post HTML rules remain intact alongside the form-specific additions.
	 */
	public function test_mt_kses_elements_extends_post_rules() {
		$post_rules = wp_kses_allowed_html( 'post' );
		$mt_rules   = mt_kses_elements();

		foreach ( $post_rules as $element => $attributes ) {
			$this->assertArrayHasKey( $element, $mt_rules );
			foreach ( $attributes as $attribute => $rule ) {
				$this->assertArrayHasKey( $attribute, $mt_rules[ $element ] );
				$this->assertSame( $rule, $mt_rules[ $element ][ $attribute ] );
			}
		}

		$html = '<h2 title="Heading">Title</h2><a href="https://example.com" target="_blank">Link</a>'
			. '<form action="https://example.com" method="post"><input name="ticket" required="required" />'
			. '<textarea name="notes" required="required"></textarea>'
			. '<button type="submit" data-ticket="42" aria-pressed="false" rel="next">Buy</button></form>'
			. '<span itemprop="name" data-limit="2">Event</span><img src="https://example.com/image.jpg" tabindex="0" />'
			. '<duet-date-picker identifier="date" first-day-of-week="1"></duet-date-picker>';
		if ( method_exists( $this, 'assertEqualHTML' ) ) {
			$this->assertEqualHTML(
				$html,
				wp_kses( $html, $mt_rules )
			);
		} else {
			$this->assertSame( $html, wp_kses( $html, $mt_rules ) );
		}
		$unsafe = '<script>alert(1)</script><a href="javascript:alert(1)" onclick="alert(1)">Bad link</a>';
		$this->assertSame( wp_kses_post( $unsafe ), wp_kses( $unsafe, $mt_rules ) );
	}
}
