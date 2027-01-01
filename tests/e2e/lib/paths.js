'use strict';

const path = require( 'path' );

const ROOT = path.resolve( __dirname, '../../..' );
const AUTH_DIR = path.join( ROOT, 'tests/e2e/.auth' );
const ARTIFACTS_DIR = path.join( ROOT, 'tests/e2e/artifacts' );

module.exports = {
	ROOT,
	AUTH_DIR,
	ARTIFACTS_DIR,
	credentialsPath: path.join( AUTH_DIR, 'credentials.json' ),
	fixturesPath: path.join( AUTH_DIR, 'fixtures.json' ),
	storagePath( name ) {
		return path.join( AUTH_DIR, name + '.json' );
	},
};
