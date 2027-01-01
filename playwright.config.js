'use strict';

const { defineConfig } = require( '@playwright/test' );
const { baseUrl } = require( './tests/e2e/lib/safety' );

process.env.WP_BASE_URL = baseUrl();

module.exports = defineConfig( {
	testDir: './tests/e2e/specs',
	fullyParallel: false,
	workers: 1,
	timeout: 120000,
	expect: { timeout: 15000 },
	outputDir: './tests/e2e/artifacts',
	reporter: [ [ 'list' ] ],
	use: {
		baseURL: baseUrl(),
		screenshot: 'only-on-failure',
		trace: 'retain-on-failure',
		video: 'off',
	},
} );
