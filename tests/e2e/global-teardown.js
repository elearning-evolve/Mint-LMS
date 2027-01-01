'use strict';

const fs = require( 'fs' );
const path = require( 'path' );
const { assertWpCli, wp } = require( './lib/safety' );
const { AUTH_DIR, ROOT } = require( './lib/paths' );

async function teardown() {
	assertWpCli();
	const script = path.join( ROOT, 'tests/e2e/teardown.php' );
	let output = '';
	let failed = false;
	try {
		output = wp( [ 'eval-file', script ] );
	} catch ( error ) {
		failed = true;
		output = error && error.message ? error.message : 'Teardown failed.';
	}
	const text = String( output || '' );
	if ( failed || ! text.includes( 'TEARDOWN_OK' ) ) {
		console.error( text.trim() || 'Teardown did not confirm cleanup.' );
	} else {
		console.log( 'Teardown removed E2E AUTO content and e2e users.' );
	}
	if ( fs.existsSync( AUTH_DIR ) ) {
		for ( const name of fs.readdirSync( AUTH_DIR ) ) {
			fs.unlinkSync( path.join( AUTH_DIR, name ) );
		}
	}
	if ( failed || ! text.includes( 'TEARDOWN_OK' ) ) {
		const error = new Error( 'E2E teardown left content behind.' );
		error.teardownOutput = text;
		throw error;
	}
}

module.exports = { teardown };

if ( require.main === module ) {
	teardown().catch( ( error ) => {
		console.error( error && error.message ? error.message : 'E2E teardown failed.' );
		process.exit( 1 );
	} );
}
