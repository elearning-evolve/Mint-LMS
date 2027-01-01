'use strict';

const { test, expect } = require( '@playwright/test' );
const { fixtures, storagePath, lessonUrl, withLessonDrip } = require( '../lib/helpers' );

test.describe( 'Lesson drip', () => {
	test( 'a completed lesson stays open after a delay is added', async ( { browser } ) => {
		const data = fixtures();
		await withLessonDrip( data.lesson1Id, 7, async () => {
			const context = await browser.newContext( { storageState: storagePath( 'e2e-student-done' ) } );
			const page = await context.newPage();
			await page.goto( lessonUrl( data, data.lesson1Id ) );
			await expect( page.getByText( 'E2E AUTO lesson 1 body' ) ).toBeVisible();
			await expect( page.getByText( 'This lesson is locked' ) ).toHaveCount( 0 );
			await context.close();
		} );
	} );

	test( 'a locked lesson shows the open date on the locked page and in the outline', async ( { browser } ) => {
		const data = fixtures();
		await withLessonDrip( data.lesson1Id, 7, async () => {
			const context = await browser.newContext( { storageState: storagePath( 'e2e-student-new' ) } );
			const page = await context.newPage();
			await page.goto( lessonUrl( data, data.lesson1Id ) );
			await expect( page.getByRole( 'heading', { name: 'This lesson is locked' } ) ).toBeVisible();
			const lockedText = await page.locator( '#mint-lms-root' ).innerText();
			const match = lockedText.match( /Opens on .+ at .+/ );
			expect( match ).toBeTruthy();
			await page.goto( data.courseUrl );
			await expect( page.getByText( match[ 0 ] ) ).toBeVisible();
			await context.close();
		} );
	} );
} );
