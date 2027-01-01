'use strict';

const path = require( 'path' );
const { test, expect } = require( '@playwright/test' );
const {
	fixtures,
	storagePath,
	lessonUrl,
	withQuizSettings,
	resetQuizAttempts,
} = require( '../lib/helpers' );
const { ARTIFACTS_DIR } = require( '../lib/paths' );
const fs = require( 'fs' );

test.describe( 'Quiz retries', () => {
	test.use( { storageState: storagePath( 'e2e-student-new' ) } );

	test( 'exhausted retries hide Restart and show the attempts message', async ( { page } ) => {
		const data = fixtures();
		await resetQuizAttempts( data.quiz1Id, data.lesson1Id );
		await withQuizSettings(
			data.quiz1Id,
			{
				restrictRetakes: true,
				retriesAllowed: 0,
				restartButton: true,
				questionDisplay: 'all',
				timeLimitEnabled: false,
			},
			async () => {
				await page.goto( lessonUrl( data, data.lesson1Id ) );
				await page.getByRole( 'button', { name: 'Start Quiz' } ).click();
				await page.getByRole( 'button', { name: 'E2E AUTO Beta' } ).click();
				await page.locator( 'textarea.mint-lv-quiz__essay' ).fill( 'E2E AUTO retry essay' );
				const uploadPath = path.join( ARTIFACTS_DIR, 'e2e-auto-essay.txt' );
				fs.mkdirSync( ARTIFACTS_DIR, { recursive: true } );
				fs.writeFileSync( uploadPath, 'E2E AUTO essay upload' );
				await page.locator( 'input[type="file"]' ).setInputFiles( uploadPath );
				await expect( page.getByText( /e2e-auto-essay.*\.txt/i ) ).toBeVisible( { timeout: 15000 } );
				await page.getByRole( 'button', { name: 'Submit quiz' } ).click();
				await expect( page.getByText( 'You have used all 1 attempts.' ) ).toBeVisible();
				await expect( page.getByRole( 'button', { name: 'Restart Quiz' } ) ).toHaveCount( 0 );
			}
		);
		await resetQuizAttempts( data.quiz1Id, data.lesson1Id );
	} );
} );
