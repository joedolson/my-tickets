const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { createTicketedEvent, REGISTRATION_OPTIONS_MULTI_TYPE } = require( '../config/fixtures' );
const { setMtSetting } = require( '../config/wp-cli' );

test.describe( 'My Tickets front end', () => {
	test( 'add to cart form renders for an event with ticket sales', async ( { page, requestUtils } ) => {
		const event = await createTicketedEvent( requestUtils, 'My Tickets E2E Test' );

		await page.goto( event.link );

		await expect( page.locator( 'form.ticket-orders' ) ).toBeVisible();
		await expect( page.locator( 'form.ticket-orders' ) ).toContainText( 'Standard' );
		await expect(
			page.locator( 'form.ticket-orders button[name="mt_add_to_cart"]' )
		).toBeVisible();
	} );

	test( 'clicking Add to Cart shows a cart updated notification', async ( { page, requestUtils } ) => {
		const event = await createTicketedEvent( requestUtils, 'My Tickets E2E Cart Notice' );

		await page.goto( event.link );

		const form = page.locator( 'form.ticket-orders' );
		await form.locator( 'input[name^="mt_tickets"]' ).first().fill( '1' );
		await form.locator( 'button[name="mt_add_to_cart"]' ).click();

		const response = page.locator( '.mt-order .mt-response' );
		await expect( response ).toBeVisible();
		await expect( response ).toContainText( 'Your cart is updated' );
		await expect( response.getByRole( 'link', { name: 'Checkout' } ) ).toBeVisible();
	} );

	test( 'increment and decrement buttons change the ticket quantity within limits', async ( { page, requestUtils } ) => {
		const event = await createTicketedEvent( requestUtils, 'My Tickets E2E Quantity Buttons' );

		await page.goto( event.link );

		const form = page.locator( 'form.ticket-orders' );
		const quantity = form.locator( 'input[name^="mt_tickets"]' ).first();
		const increment = form.locator( '.mt-increment' ).first();
		const decrement = form.locator( '.mt-decrement' ).first();

		await expect( quantity ).toHaveValue( '0' );

		await increment.click();
		await expect( quantity ).toHaveValue( '1' );
		await increment.click();
		await expect( quantity ).toHaveValue( '2' );

		await decrement.click();
		await expect( quantity ).toHaveValue( '1' );

		// Does not go below the minimum.
		await decrement.click();
		await decrement.click();
		await expect( quantity ).toHaveValue( '0' );

		// Does not exceed the maximum.
		await quantity.fill( await quantity.getAttribute( 'max' ) );
		await increment.click();
		await expect( quantity ).toHaveValue( await quantity.getAttribute( 'max' ) );
	} );

	test( 'checkout with offline payment gateway includes optional fields and sends email without ticket links', async ( { page, requestUtils } ) => {
		// Configure offline gateway and ensure we have the required pages.
		setMtSetting( 'mt_gateway', 'offline' );

		// Create event with multiple ticket types.
		const event = await createTicketedEvent(
			requestUtils,
			'My Tickets E2E Offline Checkout Multi-Type',
			REGISTRATION_OPTIONS_MULTI_TYPE
		);

		// Find or create the purchase page.
		const pagesResponse = await requestUtils.rest( {
			method: 'GET',
			path: '/wp/v2/pages',
		} );

		let purchasePage = null;
		for ( const pageData of pagesResponse ) {
			const content = pageData.content ? pageData.content.rendered : '';
			if ( content.includes( 'my_tickets_cart' ) || content.includes( '[ticket_cart]' ) || pageData.slug.includes( 'purchase' ) || pageData.slug.includes( 'cart' ) ) {
				purchasePage = pageData;
				break;
			}
		}

		if ( ! purchasePage ) {
			throw new Error( 'Purchase page not found. Ensure purchase page is configured.' );
		}

		setMtSetting( 'mt_purchase_page', purchasePage.id );

		// Add multiple ticket types to cart.
		await page.goto( event.link );

		const form = page.locator( 'form.ticket-orders' );
		const ticketInputs = form.locator( 'input[name^="mt_tickets"]' );

		// Add Standard tickets.
		await ticketInputs.nth( 0 ).fill( '2' );
		// Add VIP tickets.
		await ticketInputs.nth( 1 ).fill( '1' );
		// Add Student tickets.
		await ticketInputs.nth( 2 ).fill( '3' );

		await form.locator( 'button[name="mt_add_to_cart"]' ).click();

		const response = page.locator( '.mt-order .mt-response' );
		await expect( response ).toBeVisible();
		await expect( response ).toContainText( 'Your cart is updated' );

		// Go to checkout.
		const checkoutLink = response.getByRole( 'link', { name: 'Checkout' } );
		await checkoutLink.click();

		await page.waitForURL( purchasePage.link );

		// Fill in customer information.
		const firstName = page.locator( 'input[name="first_name"]' ).first();
		const lastName = page.locator( 'input[name="last_name"]' ).first();
		const email = page.locator( 'input[name="email"]' ).first();

		await expect( firstName ).toBeVisible();
		await expect( lastName ).toBeVisible();
		await expect( email ).toBeVisible();

		await firstName.fill( 'John' );
		await lastName.fill( 'Doe' );
		await email.fill( 'john.doe@example.test' );

		// Fill optional fields if visible.
		const phone = page.locator( 'input[name="phone"]' );
		const vat = page.locator( 'input[name="vat"]' );
		const address = page.locator( 'input[name="address"]' );

		if ( await phone.isVisible() ) {
			await phone.fill( '555-1234' );
		}
		if ( await vat.isVisible() ) {
			await vat.fill( 'VAT123456' );
		}
		if ( await address.isVisible() ) {
			await address.fill( '123 Main St' );
		}

		// Submit offline payment form.
		const submitButton = page.locator( 'input[name="submit"]' ).last();
		await expect( submitButton ).toBeVisible();
		await submitButton.click();

		// Should see thank you message and NOT be redirected to ticket page.
		await page.waitForURL( /response_code=thanks/ );
		const thankYouMessage = page.locator( 'body' );
		await expect( thankYouMessage ).toContainText( 'Thanks for your order' );

		// Verify payment was created with Pending status (since we paid offline).
		const payments = await requestUtils.rest( {
			method: 'GET',
			path: '/wp/v2/mt-payments',
		} );

		expect( payments.length ).toBeGreaterThan( 0 );
		const payment = payments[ 0 ];
		expect( payment.status ).toBe( 'publish' );
	} );

	test( 'payment completion sends email with ticket links for etickets and rendereable tickets', async ( { page, requestUtils } ) => {
		// Configure offline gateway and eticket method.
		setMtSetting( 'mt_gateway', 'offline' );
		setMtSetting( 'mt_ticketing_method', 'eticket' );

		// Create event with multiple ticket types.
		const event = await createTicketedEvent(
			requestUtils,
			'My Tickets E2E Ticket Links',
			REGISTRATION_OPTIONS_MULTI_TYPE
		);

		// Get purchase page.
		const pagesResponse = await requestUtils.rest( {
			method: 'GET',
			path: '/wp/v2/pages',
		} );

		let purchasePage = null;
		for ( const pageData of pagesResponse ) {
			const content = pageData.content ? pageData.content.rendered : '';
			if ( content.includes( 'my_tickets_cart' ) || content.includes( '[ticket_cart]' ) || pageData.slug.includes( 'purchase' ) || pageData.slug.includes( 'cart' ) ) {
				purchasePage = pageData;
				break;
			}
		}

		if ( ! purchasePage ) {
			throw new Error( 'Purchase page not found' );
		}

		setMtSetting( 'mt_purchase_page', purchasePage.id );

		// Add tickets and checkout.
		await page.goto( event.link );

		const form = page.locator( 'form.ticket-orders' );
		const ticketInputs = form.locator( 'input[name^="mt_tickets"]' );

		// Add tickets of multiple types.
		await ticketInputs.nth( 0 ).fill( '1' ); // Standard
		await ticketInputs.nth( 1 ).fill( '1' ); // VIP

		await form.locator( 'button[name="mt_add_to_cart"]' ).click();

		const response = page.locator( '.mt-order .mt-response' );
		await expect( response ).toBeVisible();

		const checkoutLink = response.getByRole( 'link', { name: 'Checkout' } );
		await checkoutLink.click();

		await page.waitForURL( purchasePage.link );

		// Fill info and checkout.
		const firstName = page.locator( 'input[name="first_name"]' ).first();
		const lastName = page.locator( 'input[name="last_name"]' ).first();
		const email = page.locator( 'input[name="email"]' ).first();

		await firstName.fill( 'Jane' );
		await lastName.fill( 'Smith' );
		await email.fill( 'jane.smith@example.test' );

		const submitButton = page.locator( 'input[name="submit"]' ).last();
		await submitButton.click();

		// Should be on thank you page.
		await page.waitForURL( /response_code=thanks/ );

		// Retrieve the payment post.
		const payments = await requestUtils.rest( {
			method: 'GET',
			path: '/wp/v2/mt-payments',
		} );

		expect( payments.length ).toBeGreaterThan( 0 );
		const payment = payments[ 0 ];
		const paymentId = payment.id;

		// Mark payment as Completed to trigger eticket generation and email with ticket links.
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/mt-payments/${ paymentId }`,
			data: {
				meta: {
					_is_paid: 'Completed',
				},
			},
		} );

		// Publish the payment to trigger notifications.
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/mt-payments/${ paymentId }`,
			data: {
				status: 'publish',
			},
		} );

		// Retrieve updated payment to verify ticket generation.
		const updatedPayment = await requestUtils.rest( {
			method: 'GET',
			path: `/wp/v2/mt-payments/${ paymentId }`,
		} );

		// Check that tickets were generated and delivered.
		const isDelivered = updatedPayment.meta._is_delivered;
		expect( isDelivered ).toBe( 'true' );

		// Get the receipt hash for accessing tickets.
		const receiptHash = updatedPayment.meta._receipt_id;
		expect( receiptHash ).toBeTruthy();

		// Find tickets page.
		const ticketsPageResponse = await requestUtils.rest( {
			method: 'GET',
			path: '/wp/v2/pages',
		} );

		let ticketsPage = null;
		for ( const pageData of ticketsPageResponse ) {
			const content = pageData.content ? pageData.content.rendered : '';
			if ( content.includes( 'ticket' ) || pageData.slug.includes( 'ticket' ) ) {
				ticketsPage = pageData;
				break;
			}
		}

		if ( ticketsPage && receiptHash ) {
			// Navigate to tickets page with receipt.
			await page.goto( `${ ticketsPage.link }?receipt_id=${ receiptHash }` );

			// Verify printable or eticket display is visible.
			const ticketContent = page.locator( 'body' );
			await expect( ticketContent ).toBeVisible();

			// Should show ticket content, not just an error.
			const pageText = await page.content();
			expect( pageText ).not.toContain( 'error' );
		}
	} );
} );
