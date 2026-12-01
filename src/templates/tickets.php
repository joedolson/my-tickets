<?php
/**
 * Tickets template.
 *
 * @category Core
 * @package  My Tickets
 * @author   Joe Dolson
 * @license  GPLv2
 * @link     https://www.joedolson.com/my-tickets/
 */

?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<title><?php bloginfo( 'blogname' ); ?> &bull; <?php esc_html_e( 'Tickets', 'my-tickets' ); ?> &bull; <?php mt_ticket_id(); ?></title>
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<style>
		<?php
		$css = mt_generate_css();
		echo esc_html( wp_strip_all_tags( $css ) );
		?>
		body {
			font-family: -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Oxygen-Sans,Ubuntu,Cantarell,"Helvetica Neue",sans-serif
		}

		body * {
			box-sizing: border-box;
		}
		.ticket.eticket {
			height: calc( 100vh - 2rem );
		}

		.panel {
			margin: 0 auto;
			border: var(--mt-ticket-border);
			background: var(--mt-ticket-background);
			color: var(--mt-ticket-color);
		}

		.panel * {
			word-wrap: breakword;
			line-height: 1.5;
		}

		a.print {
			display: block;
			width: 100%;
			text-align: center;
		}

		.mt-verification div {
			padding: .5em;
		}

		.pending {
			background: #f5e6ab;
			border-left: 8px solid #755100;
		}

		.completed {
			background: #edfaef;
			border-left: 8px solid #005c12;
			font-weight: 700;
		}

		.completed.used {
			background: #facfd2;
			border-left: 8px solid #8a2424;
			font-weight: 700;
		}

		.mt-verification {
			font-size: 1.6em;
		}

		@media print {
			a.print {
				display: none;
			}
		}

		h1 {
			font-size: 1em;
			font-weight: 400;
			padding: 0;
			margin: 0;
			line-height: 1.2;
		}

		.ticket.eticket .post-thumbnail {
			margin: 0 auto;
			width: 100%;
			text-align: center;
		}

		.bulk-checkin,
		.ticket {
			padding: 1rem;
			width: 800px;
			max-width: 100%;
		}

		.eticket.ticket {
			max-width: 480px;
			width: 100%;
			height: auto;
			padding: 1rem;
		}

		.ticket-data {
			display: grid;
			gap: 1.5rem;
		}

		.ticket .inside {
			position: relative;
			width: 100%;
			height: 100%;
			display: grid;
			align-items: center;
			grid-template-columns: 25% 1fr 25%;
			gap: 1rem;
		}

		.eticket.ticket .inside {
			grid-template-columns: 1fr;
		}

		.ticket .post-thumbnail img {
			width: 100%;
			height: auto;
			margin: 0 auto;
			display: block;
		}
		.ticket.eticket .post-thumbnail img {
			height: auto;
			width: auto;
			max-height: 240px;
			max-width: 100%;
		}

		.ticket_id,
		.ticket-qrcode {
			text-align: right;
		}

		.ticket .post-content {
			font-size: .8em;
			font-style: italic;
		}

		.ticket .post-content,
		.ticket .ticket-price,
		.ticket .event-date {
			color: var(--mt-ticket-secondary-color);
		}

		.eticket.ticket .post-content {
			margin-left: 0;
			font-size: .9em;
		}

		.ticket .ticket_id {
			font-size: .8em;
			text-transform: uppercase;
		}

		.eticket .ticket_id {
			font-size: 1rem;
			clear: both;
			text-align: center;
		}

		.ticket .event-date {
			font-size: 1.2em;
		}

		.ticket .event-title {
			font-size: 1.2em;
			font-weight: 700;
		}

		.ticket .ticket-type {
			font-size: 1.2em;
			font-weight: 700;
		}

		.ticket .ticket-price {
			font-size: 1.2em;
		}

		.ticket .map {
			display: none;
		}

		.ticket-qrcode img {
			max-width: 120px;
		}

		.eticket .ticket-qrcode img {
			width: 100%;
			height: auto;
			max-width: 360px;
			display: block;
			margin: 0 auto;
		}

		.ticket-venue {
			font-size: .9em;
			text-align: right;
		}

		.eticket .ticket-venue, .eticket .ticket-id {
			text-align: left;
			font-size: 1em;
		}

		@media only screen and (max-width: 800px) {
			.printable {
				padding: 1rem;
				width: 100%;
			}

			.ticket .inside {
				display: block;
			}

			.eticket.ticket {
				width: 100%;
				height: auto;
				padding: 0;
				border: none;
			}

			.eticket.ticket .inside {
				padding: 1rem;
				height: auto;
			}

			.ticket .event-title {
				clear: left;
				padding-top: 1em;
			}

			.ticket-venue {
				text-align: left;
				margin-top: 2em;
			}

		}
	</style>
</head>
<body class="my-tickets">
<div class='panel ticket <?php mt_ticket_method(); ?>'>
	<div class='inside'>
		<?php
		// load data from the Tickets Page.
		if ( have_posts() ) {
			while ( have_posts() ) {
				the_post();
				if ( 'eticket' !== mt_get_ticket_method() ) {
					?>
				<div class='post-thumbnail'>
					<?php mt_logo( array(), get_the_ID() ); ?>
				</div>
					<?php
				} else {
					?>
				<div class='ticket-qrcode'>
					<img src="<?php mt_ticket_qrcode(); ?>" alt="<?php __( 'QR Code Verification Link', 'my-tickets' ); ?>"/>
				</div>
					<?php
				}
				?>
				<div class="ticket-data">
					<div class="ticket-title-date">
						<h1 class='event-title'>
							<?php mt_event_title(); ?>
						</h1>

						<div class='event-date'>
							<?php
							if ( mt_get_ticket_validity() ) {
								mt_ticket_validity();
							} else {
								mt_event_date_time();
							}
							?>
						</div>
					</div>
					<div class="ticket-type-price">
						<div class='ticket-type'>
							<?php mt_ticket_type(); ?>
						</div>
						<div class='ticket-price'>
							<?php mt_ticket_price(); ?>
						</div>
					</div>
					<div class='post-content'>
					<?php
					$content = get_the_content();
					if ( '' === trim( wp_strip_all_tags( $content ) ) ) {
						$content = ( current_user_can( 'edit_pages' ) ) ? __( 'Add your custom text into the post content.', 'my-tickets' ) : '';
					}
					echo wp_kses_post( $content );
					?>
					<?php edit_post_link(); ?>
					</div>
					<?php
					if ( 'eticket' === mt_get_ticket_method() ) {
						?>
						<div class='post-thumbnail'>
							<?php
							if ( has_post_thumbnail() ) {
								the_post_thumbnail( 'my-tickets-logo' );
							} else {
								mt_logo();
							}
							?>
						</div>
						<?php
					}
					?>
					<?php
					/**
					 * Filter for adding custom content to the ticket.
					 *
					 * @hook mt_custom_ticket
					 *
					 * @param string $content The default content (empty).
					 * @param int    $ticket_id The ID of the ticket.
					 * @param string $ticket_method The method of the ticket (e.g., 'eticket', 'printable').
					 */
					$custom_ticket_content = apply_filters( 'mt_custom_ticket', '', mt_get_ticket_id(), mt_get_ticket_method() );
					echo wp_kses_post( $custom_ticket_content );
					?>
				</div>
				<div class="ticket-references">
					<div class='ticket-venue'>
						<?php mt_ticket_venue(); ?>
					</div>
					<?php
					if ( mt_get_ticket_method() !== 'eticket' ) {
						?>
						<div class='ticket-qrcode'>
							<img src="<?php mt_ticket_qrcode(); ?>" alt="QR Code Verification Link"/>
						</div>
						<?php
					}
					?>
					<div class='ticket_id'>
						<?php mt_ticket_id(); ?>
					</div>
				</div>
				<?php
			}
		}
		?>

	</div>
</div>
<?php
if ( 'printable' === mt_get_ticket_method() ) {
	?>
	<a href="javascript:window.print()" class="print">Print</a>
	<?php
}
?>
</body>
</html>
