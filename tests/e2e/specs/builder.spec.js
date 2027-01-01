'use strict';

const { test, expect } = require( '@playwright/test' );
const { fixtures, storagePath } = require( '../lib/helpers' );

test.describe( 'Builder settings', () => {
	test.use( { storageState: storagePath( 'e2e-admin' ) } );

	test( 'quiz and lesson settings deep links open the right page', async ( { page } ) => {
		const data = fixtures();
		await page.goto(
			'/wp-admin/admin.php?page=mint-lms-builder&course_id=' +
				data.courseId +
				'&lesson_id=' +
				data.lesson3Id +
				'&quiz_id=' +
				data.quiz3Id +
				'&view=settings&settings=quiz'
		);
		await expect( page.getByRole( 'heading', { name: 'Quiz settings' } ) ).toBeVisible();

		await page.goto(
			'/wp-admin/admin.php?page=mint-lms-builder&course_id=' +
				data.courseId +
				'&lesson_id=' +
				data.lesson2Id +
				'&view=settings&settings=lesson'
		);
		await expect( page.getByRole( 'heading', { name: 'Lesson settings' } ) ).toBeVisible();
	} );

	test( 'the certificate dropdown can be picked with the mouse and the keyboard', async ( { page } ) => {
		const data = fixtures();
		await page.goto( '/wp-admin/admin.php?page=mint-lms-builder&course_id=' + data.courseId + '&view=settings' );
		await expect( page.getByRole( 'heading', { name: 'Course settings' } ) ).toBeVisible();

		const select = page.locator( '.mint-cs-select' ).first();
		await select.locator( '.mint-cs-select__btn' ).click();
		await expect( select.getByRole( 'option', { name: 'Course completion certificate' } ) ).toBeVisible();
		await select.getByRole( 'option', { name: 'Course completion certificate' } ).click();
		await expect( select.locator( '.mint-cs-select__btn' ) ).toContainText( 'Course completion certificate' );

		await select.locator( '.mint-cs-select__btn' ).click();
		await select.locator( '.mint-cs-select__btn' ).press( 'ArrowDown' );
		await expect( select.getByRole( 'option', { name: 'No certificate' } ) ).toBeFocused();
		await page.keyboard.press( 'Enter' );
		await expect( select.locator( '.mint-cs-select__btn' ) ).toContainText( 'No certificate' );
	} );
} );
