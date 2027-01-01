'use strict';

const fs = require( 'fs' );
const { baseUrl } = require( './safety' );

// This package discovers the REST root from WP_BASE_URL at load time.
process.env.WP_BASE_URL = baseUrl();

const { RequestUtils } = require( '@wordpress/e2e-test-utils-playwright' );
const { storagePath, credentialsPath, fixturesPath } = require( './paths' );

function readJson( file ) {
	return JSON.parse( fs.readFileSync( file, 'utf8' ) );
}

function credentials() {
	return readJson( credentialsPath );
}

function fixtures() {
	return readJson( fixturesPath );
}

async function requestUtilsFor( login ) {
	const creds = credentials();
	const user = creds.users[ login ];
	if ( ! user ) {
		throw new Error( 'Missing E2E credentials for ' + login );
	}
	return RequestUtils.setup( {
		baseURL: baseUrl(),
		user: {
			username: user.username,
			password: user.password,
		},
		storageStatePath: storagePath( login ),
	} );
}

async function mintRest( utils, method, route, data ) {
	const json = await utils.rest( {
		path: '/mintlms/v1' + route,
		method,
		data,
	} );
	if ( ! json || json.success === false ) {
		const message = json && json.error && json.error.message ? json.error.message : 'Mint REST request failed';
		throw new Error( message );
	}
	return json.data;
}

module.exports = {
	credentials,
	fixtures,
	requestUtilsFor,
	mintRest,
};
