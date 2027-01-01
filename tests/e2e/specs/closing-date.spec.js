'use strict';

const { test, expect } = require( '@playwright/test' );
const { fixtures, storagePath, lessonUrl, withCoursePatch, yesterdayDate } = require( '../lib/helpers' );

test.describe( 'Course closing date', () => {
	test( 'a past closing date hides access and a completed student can still finish', async ( { browser } ) => {
		const data = fixtures();
		await withCoursePatch( { access_end_at: yesterdayDate(), certificate: true }, async () => {
			const fresh = await browser.newContext( { storageState: storagePath( 'e2e-student-new' ) } );
			const page = await fresh.newPage();

			await page.goto( data.courseUrl );
			await expect( page.getByRole( 'link', { name: 'Start course' } ) ).toHaveCount( 0 );
			await expect( page.getByRole( 'link', { name: 'Continue lesson' } ) ).toHaveCount( 0 );
			await expect.soft( page.getByText( 'This course has closed', { exact: true } ) ).toHaveCount( 1 );

			await page.goto( data.dashboardUrl );
			const card = page.locator( 'article.mint-sd__course', { hasText: 'E2E AUTO Course' } );
			await expect( card.getByRole( 'link', { name: 'Continue' } ) ).toHaveCount( 0 );
			await expect( card.getByRole( 'link', { name: 'Start' } ) ).toHaveCount( 0 );
			await expect.soft( card.getByText( 'This course has closed', { exact: true } ) ).toHaveCount( 1 );
			await expect( page.getByText( 'All your courses are complete' ) ).toHaveCount( 0 );
			await expect( page.getByText( 'Nice work, your courses are complete' ) ).toHaveCount( 0 );

			await page.goto( lessonUrl( data, data.lesson1Id ) );
			await expect( page.getByRole( 'heading', { name: 'This course has closed' } ) ).toBeVisible();
			await fresh.close();

			const done = await browser.newContext( { storageState: storagePath( 'e2e-student-done' ) } );
			const donePage = await done.newPage();
			const completeJoin = data.playerUrl.includes( '?' ) ? '&' : '?';
			await donePage.goto( data.playerUrl + completeJoin + 'mint_course=' + data.courseId + '&mint_complete=1' );
			await expect( donePage.getByRole( 'link', { name: 'Download certificate (PDF)' } ) ).toBeVisible();
			const download = donePage.getByRole( 'link', { name: 'Download certificate (PDF)' } );
			const href = await download.getAttribute( 'href' );
			const response = await donePage.request.get( href );
			expect( response.ok() ).toBeTruthy();
			await done.close();

			const guest = await browser.newContext();
			const guestPage = await guest.newPage();
			await guestPage.goto( data.courseUrl );
			await expect( guestPage.getByRole( 'link', { name: 'Enroll for free' } ) ).toHaveCount( 0 );
			await expect( guestPage.getByRole( 'link', { name: 'Log in to enroll' } ) ).toHaveCount( 0 );
			await guest.close();
		} );

		const restored = await browser.newContext( { storageState: storagePath( 'e2e-student-new' ) } );
		const restoredPage = await restored.newPage();
		await restoredPage.goto( data.courseUrl );
		await expect( restoredPage.getByRole( 'link', { name: 'Start course' } ) ).toBeVisible();
		await restored.close();
	} );
} );
