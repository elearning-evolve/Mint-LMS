'use strict';

const path = require( 'path' );
const fs = require( 'fs' );
const { test, expect } = require( '@playwright/test' );
const {
	fixtures,
	storagePath,
	lessonUrl,
	withQuizSettings,
	resetQuizAttempts,
} = require( '../lib/helpers' );
const { ARTIFACTS_DIR } = require( '../lib/paths' );

test.describe( 'Quiz results', () => {
	test( 'a mixed quiz with pending essays shows the pending heading', async ( { browser } ) => {
		const data = fixtures();
		await resetQuizAttempts( data.quiz1Id, data.lesson1Id );
		await withQuizSettings( data.quiz1Id, { questionDisplay: 'all', timeLimitEnabled: false }, async () => {
			const context = await browser.newContext( { storageState: storagePath( 'e2e-student-new' ) } );
			const page = await context.newPage();
			await page.goto( lessonUrl( data, data.lesson1Id ) );
			await page.getByRole( 'button', { name: 'Start Quiz' } ).click();
			await page.getByRole( 'button', { name: 'E2E AUTO Alpha' } ).click();
			await page.locator( 'textarea.mint-lv-quiz__essay' ).fill( 'E2E AUTO pending essay' );
			const uploadPath = path.join( ARTIFACTS_DIR, 'e2e-auto-essay.txt' );
			fs.mkdirSync( ARTIFACTS_DIR, { recursive: true } );
			fs.writeFileSync( uploadPath, 'E2E AUTO essay upload' );
			await page.locator( 'input[type="file"]' ).setInputFiles( uploadPath );
			await expect( page.getByText( /e2e-auto-essay.*\.txt/i ) ).toBeVisible( { timeout: 15000 } );
			await page.getByRole( 'button', { name: 'Submit quiz' } ).click();
			await expect( page.getByText( 'Submitted. Essay answers need grading.' ) ).toBeVisible();
			await expect( page.getByText( 'Quiz not passed.' ) ).toHaveCount( 0 );
			await context.close();
		} );
		await resetQuizAttempts( data.quiz1Id, data.lesson1Id );
	} );

	test( 'a passed quiz on a completed lesson does not ask to mark the lesson complete', async ( { browser } ) => {
		const data = fixtures();
		const context = await browser.newContext( { storageState: storagePath( 'e2e-student-done' ) } );
		const page = await context.newPage();
		await page.goto( lessonUrl( data, data.lesson3Id ) + '&mint_quiz=' + data.quiz3Id );
		await expect( page.getByText( /Quiz passed/ ) ).toBeVisible();
		await expect( page.getByText( 'You can now mark this lesson complete' ) ).toHaveCount( 0 );
		await context.close();
	} );
} );
