'use strict';

const { spawnSync } = require( 'child_process' );
const { URL } = require( 'url' );

const WP_PATH = process.env.MINTLMS_E2E_WP_PATH || '/var/www/html/newsite';
const DEFAULT_BASE_URL = 'http://newsite.local';

function baseUrl() {
	const raw = ( process.env.MINTLMS_E2E_BASE_URL || process.env.WP_BASE_URL || DEFAULT_BASE_URL ).trim();
	let parsed;
	try {
		parsed = new URL( raw );
	} catch ( error ) {
		throw new Error( 'E2E base URL is not a valid URL.' );
	}
	if ( parsed.protocol !== 'http:' && parsed.protocol !== 'https:' ) {
		throw new Error( 'E2E base URL must be http or https.' );
	}
	const host = parsed.hostname.toLowerCase();
	const allowed =
		host === 'newsite.local' ||
		host === 'localhost' ||
		host === '127.0.0.1' ||
		host.endsWith( '.local' ) ||
		host.endsWith( '.test' );
	if ( ! allowed ) {
		throw new Error(
			'Refusing to run E2E tests: host "' + host + '" is not newsite.local, localhost, 127.0.0.1, or a .local/.test host.'
		);
	}
	return parsed.origin;
}

function wp( args, options ) {
	const result = spawnSync( 'wp', [ '--path=' + WP_PATH ].concat( args ), {
		encoding: 'utf8',
		env: process.env,
		maxBuffer: 10 * 1024 * 1024,
	} );
	const stdout = String( result.stdout || '' );
	const stderr = String( result.stderr || '' );
	if ( result.status !== 0 ) {
		const detail = ( options && options.quiet ) ? 'WP-CLI command failed.' : ( stderr || stdout || 'WP-CLI command failed.' );
		const error = new Error( detail.trim() );
		error.status = result.status;
		throw error;
	}
	return stdout;
}

function lastUsefulLine( text ) {
	const lines = String( text || '' )
		.split( /\r?\n/ )
		.map( ( line ) => line.trim() )
		.filter( Boolean )
		.filter( ( line ) => ! line.startsWith( 'Warning:' ) )
		.filter( ( line ) => ! line.includes( 'ABSPATH is already defined' ) )
		.filter( ( line ) => ! line.includes( '--path parameter cannot be used' ) );
	return lines.length ? lines[ lines.length - 1 ] : '';
}

function assertWpCli() {
	let siteurl;
	try {
		siteurl = lastUsefulLine( wp( [ 'option', 'get', 'siteurl' ] ) );
	} catch ( error ) {
		throw new Error( 'WP-CLI could not read the local site URL. ' + error.message );
	}
	if ( ! siteurl ) {
		throw new Error( 'WP-CLI did not return a site URL.' );
	}
	let siteHost;
	try {
		siteHost = new URL( siteurl ).hostname.toLowerCase();
	} catch ( error ) {
		throw new Error( 'WP-CLI siteurl is not a valid URL.' );
	}
	const expectedHost = new URL( baseUrl() ).hostname.toLowerCase();
	if ( siteHost !== expectedHost ) {
		throw new Error( 'WP-CLI siteurl host does not match the E2E base URL host.' );
	}
	return siteurl;
}

function assertSafeTarget() {
	const url = baseUrl();
	assertWpCli();
	return url;
}

module.exports = {
	WP_PATH,
	baseUrl,
	wp,
	lastUsefulLine,
	assertWpCli,
	assertSafeTarget,
};
