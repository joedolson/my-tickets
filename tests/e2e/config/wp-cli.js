const { execSync } = require( 'child_process' );
const path = require( 'path' );

const ROOT_DIR = path.resolve( __dirname, '..', '..', '..' );

/**
 * Run a wp-cli command inside the wp-env container.
 *
 * @param {string[]} args wp-cli arguments, e.g. [ 'post', 'meta', 'update', '1', 'key', 'value' ].
 */
function wpCli( args ) {
	const cmdArgs = [ 'wp-env', 'run', 'cli', 'wp', ...args ]
		.map( arg => `"${ String( arg ).replace( /"/g, '\\"' ) }"` )
		.join( ' ' );
	return execSync( `npx ${ cmdArgs }`, {
		cwd: ROOT_DIR,
		encoding: 'utf-8',
	} );
}

/**
 * Set post meta via wp-cli, JSON-encoding the value so arrays/objects survive intact.
 *
 * Used for meta such as `_mt_registration_options` that isn't registered for the REST API.
 *
 * @param {number} postId Post ID.
 * @param {string} key    Meta key.
 * @param {*}      value  Meta value (will be JSON-encoded).
 */
function setPostMeta( postId, key, value ) {
	wpCli( [ 'post', 'meta', 'update', String( postId ), key, JSON.stringify( value ), '--format=json' ] );
}

/**
 * Delete post meta via wp-cli. Silently ignores if meta doesn't exist.
 *
 * @param {number} postId Post ID.
 * @param {string} key    Meta key to delete.
 */
function deletePostMeta( postId, key ) {
	try {
		wpCli( [ 'post', 'meta', 'delete', String( postId ), key ] );
	} catch ( error ) {
		// Silently ignore error if meta key doesn't exist
	}
}

/**
 * Get post meta via wp-cli. Returns empty string if meta doesn't exist.
 *
 * @param {number} postId Post ID.
 * @param {string} key    Meta key to retrieve.
 * @return {string} The meta value, or empty string if not found.
 */
function getPostMeta( postId, key ) {
	try {
		return wpCli( [ 'post', 'meta', 'get', String( postId ), key ] );
	} catch ( error ) {
		// Return empty string if meta key doesn't exist
		return '';
	}
}

/**
 * Trigger payment notifications for a given payment ID via wp-cli.
 *
 * @param {number} paymentId Payment ID.
 */
function triggerPaymentNotifications( paymentId ) {
	wpCli( [ 'eval', `do_action( 'save_post', ${ paymentId } );` ] );
}

/**
 * Wait for payment delivery meta to be set by polling.
 *
 * @param {number} paymentId Payment ID.
 * @param {number} maxWaitMs Maximum wait time in milliseconds (default: 5000).
 * @return {Promise<boolean>} Promise that resolves to true if delivery was set, false if timeout.
 */
async function waitForPaymentDelivery( paymentId, maxWaitMs = 5000 ) {
	const startTime = Date.now();
	const pollInterval = 500;

	while ( Date.now() - startTime < maxWaitMs ) {
		const isDelivered = getPostMeta( paymentId, '_is_delivered' ).trim();
		if ( isDelivered === 'true' ) {
			return true;
		}
		// settimeout to repoll data.
		await new Promise( resolve => setTimeout( resolve, pollInterval ) );
	}
	return false;
}

/**
 * Set a single My Tickets setting within the `mt_settings` option via wp-cli.
 *
 * @param {string} key   Setting key, e.g. `mt_phone`.
 * @param {*}      value Setting value (will be JSON-encoded).
 */
function setMtSetting( key, value ) {
	const args = [ 'mt_settings', key, JSON.stringify( value ), '--format=json' ];
	// `patch update` fails for keys that don't exist yet; `patch insert` fails for keys that do.
	try {
		wpCli( [ 'option', 'patch', 'update', ...args ] );
	} catch ( error ) {
		wpCli( [ 'option', 'patch', 'insert', ...args ] );
	}
}

/**
 * Mock email sending for tests to avoid sendmail errors.
 * Prevents actual email from being sent via wp_mail() during tests.
 */
function mockEmailSending() {
	const code = `
add_filter( 'pre_wp_mail', function() {
	return true; // Prevent actual email sending
} );
`;
	wpCli( [ 'eval', code ] );
}

module.exports = { wpCli, setPostMeta, deletePostMeta, getPostMeta, triggerPaymentNotifications, waitForPaymentDelivery, setMtSetting, mockEmailSending };
