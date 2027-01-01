'use strict';

const { test, expect } = require( '@playwright/test' );
const {
	fixtures,
	storagePath,
	lessonUrl,
	withQuizSettings,
	resetQuizAttempts,
	studentRest,
} = require( '../lib/helpers' );

async function startTimedQuiz( page ) {
	const timer = page.locator( '.q-count b[aria-hidden="true"]' );
	const gate = page.locator( '.mint-lv-quiz__take' ).getByRole( 'button', { name: 'Start Quiz' } );
	await page.getByRole( 'button', { name: 'Start Quiz' } ).first().click();
	await expect
		.poll( async () => {
			if ( await timer.isVisible().catch( () => false ) ) {
				return 'timer';
			}
			if ( await gate.isVisible().catch( () => false ) ) {
				return 'gate';
			}
			return '';
		} )
		.not.toBe( '' );
	if ( ! ( await timer.isVisible().catch( () => false ) ) && ( await gate.isVisible().catch( () => false ) ) ) {
		await gate.click();
	}
	await expect( timer ).toBeVisible();
	return timer;
}

test.describe( 'Quiz timer', () => {
	test.use( { storageState: storagePath( 'e2e-student-new' ) } );

	test( 'timer starts on click, ticks, expires, and keeps one deadline', async ( { page } ) => {
		test.setTimeout( 180000 );
		const data = fixtures();
		await resetQuizAttempts( data.quiz1Id, data.lesson1Id );
		await withQuizSettings(
			data.quiz1Id,
			{
				timeLimitEnabled: true,
				timeLimitHours: '00',
				timeLimitMinutes: '00',
				timeLimitSeconds: '05',
				questionDisplay: 'all',
			},
			async () => {
				const startCalls = [];
				page.on( 'request', ( request ) => {
					if ( request.method() === 'POST' && request.url().includes( '/quizzes/' + data.quiz1Id + '/start' ) ) {
						startCalls.push( request.url() );
					}
				} );

				await page.goto( lessonUrl( data, data.lesson1Id ) );
				await expect( page.getByText( 'E2E AUTO lesson 1 body' ) ).toBeVisible();
				expect( startCalls ).toHaveLength( 0 );
				await expect( page.locator( '.q-count b[aria-hidden="true"]' ) ).toBeHidden();

				const timer = await startTimedQuiz( page );
				const first = ( await timer.innerText() ).trim();
				expect( first ).toMatch( /\d/ );
				await expect
					.poll( async () => ( await timer.innerText() ).trim(), { timeout: 4000 } )
					.not.toBe( first );

				const second = await studentRest( page, 'quizzes/' + data.quiz1Id + '/start', {} );
				const third = await studentRest( page, 'quizzes/' + data.quiz1Id + '/start', {} );
				expect( second.json.data.deadlineAt ).toBe( third.json.data.deadlineAt );

				await expect( page.getByText( 'Time ran out' ) ).toBeVisible( { timeout: 15000 } );
			}
		);

		await resetQuizAttempts( data.quiz1Id, data.lesson1Id );
		await withQuizSettings(
			data.quiz1Id,
			{
				timeLimitEnabled: true,
				timeLimitHours: '00',
				timeLimitMinutes: '00',
				timeLimitSeconds: '05',
			},
			async () => {
				const attemptRoute = '**/mintlms/v1/quizzes/' + data.quiz1Id + '/attempt';
				await page.route( attemptRoute, ( route ) => route.abort() );
				await page.goto( lessonUrl( data, data.lesson1Id ) );
				await startTimedQuiz( page );
				await page.waitForTimeout( 22000 );
				await page.unroute( attemptRoute );
				const late = await studentRest( page, 'quizzes/' + data.quiz1Id + '/attempt', {
					answers: {
						[ data.mcqQuestionId ]: data.mcqCorrect,
						[ data.typedQuestionId ]: 'E2E AUTO late essay',
						[ data.uploadQuestionId ]: 'E2E AUTO late upload',
					},
				} );
				expect( late.json.success ).toBeTruthy();
				expect( Number( late.json.data.scorePercent ) ).toBe( 0 );
				expect( late.json.data.passed ).toBeFalsy();
				await page.reload();
				await expect( page.getByText( 'Quiz passed' ) ).toHaveCount( 0 );
			}
		);
		await resetQuizAttempts( data.quiz1Id, data.lesson1Id );
	} );
} );
