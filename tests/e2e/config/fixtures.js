const { setPostMeta, wpCli } = require( './wp-cli' );

const REGISTRATION_OPTIONS = {
	counting_method: 'discrete',
	total: 'inherit',
	reg_expires: '3',
	sales_type: 'tickets',
	multiple: 'true',
	prices: {
		standard: {
			label: 'Standard',
			price: 25,
			tickets: 50,
			sold: 0,
			close: '',
		},
	},
};

const REGISTRATION_OPTIONS_MULTI_TYPE = {
	counting_method: 'discrete',
	total: 'inherit',
	reg_expires: '3',
	sales_type: 'tickets',
	multiple: 'true',
	prices: {
		standard: {
			label: 'Standard',
			price: 25,
			tickets: 50,
			sold: 0,
			close: '',
		},
		vip: {
			label: 'VIP',
			price: 50,
			tickets: 20,
			sold: 0,
			close: '',
		},
		student: {
			label: 'Student',
			price: 15,
			tickets: 30,
			sold: 0,
			close: '',
		},
	},
};

/**
 * Create a published page with ticket sales enabled and a `[ticket]` shortcode
 * pointed at itself, so the Add to Cart form renders on the front end.
 *
 * Uses wp-cli to avoid REST API timeout issues that can occur during test fixture setup
 * when multiple tests initialize in rapid succession.
 *
 * A page is used because My Tickets' default `mt_post_types` setting is
 * `[ 'mc-events', 'page' ]` with `mt_singular` enabled, so a plain `post` is
 * rejected before the form ever renders.
 *
 * @param {Object} requestUtils The @wordpress/e2e-test-utils-playwright RequestUtils fixture.
 * @param {string} title        Page title.
 * @param {Object} options      Optional registration options. Defaults to REGISTRATION_OPTIONS.
 *
 * @return {{id: number, link: string}} The created page's ID and permalink.
 */
async function createTicketedEvent( requestUtils, title, options = REGISTRATION_OPTIONS ) {
	// Use wp-cli to create the page, avoiding REST API timeout issues.
	const createOutput = wpCli( [ 'post', 'create', '--post_type=page', `--post_title=${ title }`, '--post_status=publish', '--porcelain' ] );
	const pageId = parseInt( createOutput.trim(), 10 );

	// Set the registration options via meta.
	setPostMeta( pageId, '_mt_registration_options', options );

	// Update the page content with the ticket shortcode.
	const shortcodeContent = `[ticket event="${ pageId }"]`;
	wpCli( [ 'post', 'update', String( pageId ), `--post_content=${ shortcodeContent }` ] );

	// Get the page permalink.
	const permaOutput = wpCli( [ 'post', 'get', String( pageId ), '--field=url' ] );
	const link = permaOutput.trim();

	return { id: pageId, link };
}

module.exports = { createTicketedEvent, REGISTRATION_OPTIONS, REGISTRATION_OPTIONS_MULTI_TYPE };
