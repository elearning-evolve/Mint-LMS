'use strict';

const { spawnSync } = require( 'child_process' );
const path = require( 'path' );
const { assertSafeTarget, baseUrl } = require( './lib/safety' );

process.env.WP_BASE_URL = baseUrl();
const { ROOT } = require( './lib/paths' );
const setup = require( './global-setup' );
const { teardown } = require( './global-teardown' );

async function main() {
	assertSafeTarget();
	const headed = process.argv.includes( '--headed' );
	let testStatus = 1;
	let teardownError = null;
	try {
		await setup();
		const args = [ 'playwright', 'test', '--config', path.join( ROOT, 'playwright.config.js' ) ];
		if ( headed ) {
			args.push( '--headed' );
		}
		const result = spawnSync( 'npx', args, {
			cwd: ROOT,
			stdio: 'inherit',
			env: process.env,
		} );
		testStatus = result.status === null ? 1 : result.status;
	} finally {
		try {
			await teardown();
		} catch ( error ) {
			teardownError = error;
		}
	}
	if ( teardownError ) {
		console.error( teardownError.message );
		process.exit( 1 );
	}
	process.exit( testStatus );
}

main().catch( ( error ) => {
	console.error( error && error.message ? error.message : 'E2E run failed.' );
	teardown()
		.catch( ( teardownError ) => {
			console.error( teardownError && teardownError.message ? teardownError.message : 'Teardown failed.' );
		} )
		.finally( () => process.exit( 1 ) );
} );
