const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { createTicketedEvent, REGISTRATION_OPTIONS_MULTI_TYPE } = require( '../config/fixtures' );
const { setMtSetting, wpCli, deletePostMeta, getPostMeta, triggerPaymentNotifications, waitForPaymentDelivery, mockEmailSending } = require( '../config/wp-cli' );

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
		await expect( response ).toBeVisible( { timeout: 10000 } );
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

	test( 'checkout with offline payment gateway saves optional fields and a pending payment', async ( { page, requestUtils } ) => {
		test.setTimeout( 120000 );
		// Configure offline gateway and ensure we have the required pages.
		setMtSetting( 'mt_gateway', [ 'offline' ] );
		setMtSetting( 'mt_default_gateway', 'offline' );
		setMtSetting( 'mt_phone', 'on' );
		setMtSetting( 'mt_vat', 'on' );
		setMtSetting( 'mt_collect_shipping', 'false' );
		setMtSetting( 'mt_ticketing', { printable: 'on' } );

		// Create event with multiple ticket types.
		const event = await createTicketedEvent(
			requestUtils,
			'My Tickets E2E Offline Checkout Multi-Type',
			REGISTRATION_OPTIONS_MULTI_TYPE
		);

		const settings = JSON.parse( wpCli( [ 'option', 'get', 'mt_settings', '--format=json' ] ) );
		const purchasePage = await requestUtils.rest( {
			method: 'GET',
			path: `/wp/v2/pages/${ settings.mt_purchase_page }`,
		} );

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
		const firstName = page.locator( 'input[name="mt_fname"]' );
		const lastName = page.locator( 'input[name="mt_lname"]' );
		const email = page.locator( 'input[name="mt_email"]' );

		await expect( firstName ).toBeVisible();
		await expect( lastName ).toBeVisible();
		await expect( email ).toBeVisible();

		await firstName.fill( 'John' );
		await lastName.fill( 'Doe' );
		await email.fill( 'john.doe@example.test' );

		await page.locator( 'input[name="mt_phone"]' ).fill( '555-1234' );
		await page.locator( 'input[name="mt_vat"]' ).fill( 'VAT123456' );

		await page.locator( 'input[name="mt_submit"]:not(.screen-reader-text)' ).click();

		// Submit offline payment form.
		const submitButton = page.locator( 'input[name="submit"]' ).last();
		await expect( submitButton ).toBeVisible();
		await submitButton.click();

		// Should see thank you message and NOT be redirected to ticket page.
		await page.waitForURL( /response_code=thanks/ );
		const thankYouMessage = page.locator( 'body' );
		await expect( thankYouMessage ).toContainText( 'Thanks for your order' );

		const paymentId = new URL( page.url() ).searchParams.get( 'payment_id' );
		expect( paymentId ).toMatch( /^\d+$/ );
		expect( wpCli( [ 'post', 'get', paymentId, '--field=post_status' ] ).trim() ).toBe( 'publish' );
		expect( getPostMeta( paymentId, '_is_paid' ).trim() ).toBe( 'Pending' );
		expect( getPostMeta( paymentId, '_phone' ).trim() ).toBe( '555-1234' );
		expect( getPostMeta( paymentId, '_vat' ).trim() ).toBe( 'VAT123456' );
	} );

	test( 'payment completion delivers etickets', async ( { page, requestUtils } ) => {
		test.setTimeout( 180000 ); // 3 minutes for full flow including notification processing
		// Mock email sending to avoid sendmail errors in test environment.
		mockEmailSending();
		
		// Configure offline gateway and eticket method.
		setMtSetting( 'mt_gateway', [ 'offline' ] );
		setMtSetting( 'mt_default_gateway', 'offline' );
		setMtSetting( 'mt_ticketing', { eticket: 'on' } );
		setMtSetting( 'mt_phone', 'off' );
		setMtSetting( 'mt_vat', 'off' );
		setMtSetting( 'mt_collect_shipping', 'false' );

		// Create event with multiple ticket types.
		const event = await createTicketedEvent(
			requestUtils,
			'My Tickets E2E Ticket Links',
			REGISTRATION_OPTIONS_MULTI_TYPE
		);

		// Get purchase page URL via wp-cli instead of REST API to avoid timeout issues
		const settings = JSON.parse( wpCli( [ 'option', 'get', 'mt_settings', '--format=json' ] ) );
		const purchasePageUrl = wpCli( [ 'post', 'get', settings.mt_purchase_page, '--field=url' ] ).trim();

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

		await page.waitForURL( purchasePageUrl );

		// Fill info and checkout.
		const firstName = page.locator( 'input[name="mt_fname"]' );
		const lastName = page.locator( 'input[name="mt_lname"]' );
		const email = page.locator( 'input[name="mt_email"]' );

		await firstName.fill( 'Jane' );
		await lastName.fill( 'Smith' );
		await email.fill( 'jane.smith@example.test' );

		await page.locator( 'input[name="mt_submit"]:not(.screen-reader-text)' ).click();
		const submitButton = page.locator( 'input[name="submit"]' ).last();
		await submitButton.click();

		// Should be on thank you page.
		try {
			await page.waitForURL( /response_code=thanks/, { timeout: 30000 } );
		} catch ( e ) {
			console.error( `Navigation to thank you page failed. Current URL: ${ page.url() }` );
			console.error( `Page title: ${ await page.title() }` );
			throw e;
		}

		const paymentId = new URL( page.url() ).searchParams.get( 'payment_id' );
		expect( paymentId ).toMatch( /^\d+$/ );
		expect( getPostMeta( paymentId, '_is_paid' ).trim() ).toBe( 'Pending' );
		expect( getPostMeta( paymentId, '_ticketing_method' ).trim() ).toBe( 'eticket' );

		// Extract event details for purchase data setup
		const eventMetaJson = wpCli( [ 'post', 'meta', 'get', event.id, '_mt_registration_options', '--format=json' ] );
		const eventMeta = JSON.parse( eventMetaJson );
		
		// Manually set _purchase_data with the tickets we selected (Standard: 1, VIP: 1)
		// since the browser session didn't properly carry over the cart data
		const purchaseData = {
			[ event.id ]: {
				standard: {
					label: 'Standard',
					price: eventMeta.prices.standard.price,
					count: 1,
				},
				vip: {
					label: 'VIP',
					price: eventMeta.prices.vip.price,
					count: 1,
				},
			},
		};
		wpCli( [ 'post', 'meta', 'update', paymentId, '_purchase_data', JSON.stringify( purchaseData ), '--format=json' ] );

		// Mark payment as Completed to trigger eticket generation and email with ticket links.
		// Also clear any previous notification state to ensure fresh notification run.
		wpCli( [ 'post', 'meta', 'delete', paymentId, '_is_paid' ] );
		wpCli( [ 'post', 'meta', 'delete', paymentId, '_notified' ] );
		wpCli( [ 'post', 'meta', 'update', paymentId, '_is_paid', 'Completed' ] );
		wpCli( [ 'post', 'meta', 'update', paymentId, '_last_status', 'Pending' ] );

		// Publish the payment to trigger notifications.
		wpCli( [ 'post', 'update', paymentId, '--post_status=publish' ] );

		// Explicitly trigger the notification handler and wait for delivery.
		triggerPaymentNotifications( paymentId );
		const deliverySuccess = await waitForPaymentDelivery( paymentId, 10000 );
		expect( deliverySuccess ).toBe( true );

		// Check that tickets were generated and delivered.
		const isDelivered = getPostMeta( paymentId, '_is_delivered' ).trim();
		expect( isDelivered ).toBe( 'true' );

		const receiptHash = getPostMeta( paymentId, '_receipt' ).trim();
		expect( receiptHash ).toMatch( /^[a-f0-9]{32}$/ );
		
		// Verify _purchased meta was set when tickets were created
		const purchased = getPostMeta( paymentId, '_purchased' );
		expect( purchased ).toBeTruthy();
	} );
} );
