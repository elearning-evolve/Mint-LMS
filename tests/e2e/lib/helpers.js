'use strict';

const { fixtures, requestUtilsFor, mintRest } = require( './session' );

const { storagePath } = require( './paths' );

function lessonUrl( data, lessonId ) {
	const join = data.playerUrl.includes( '?' ) ? '&' : '?';
	return data.playerUrl + join + 'mint_course=' + data.courseId + '&mint_lesson=' + lessonId;
}

async function adminApi() {
	return requestUtilsFor( 'e2e-admin' );
}

async function getQuiz( admin, quizId ) {
	return mintRest( admin, 'GET', '/quizzes/' + quizId );
}

async function patchQuizSettings( admin, quizId, patch ) {
	const quiz = await getQuiz( admin, quizId );
	const settings = Object.assign( {}, quiz.settings || {}, patch );
	return mintRest( admin, 'PATCH', '/quizzes/' + quizId, { settings } );
}

async function withQuizSettings( quizId, patch, fn ) {
	const admin = await adminApi();
	const before = await getQuiz( admin, quizId );
	await patchQuizSettings( admin, quizId, patch );
	try {
		await fn( admin );
	} finally {
		await mintRest( admin, 'PATCH', '/quizzes/' + quizId, { settings: before.settings || {} } );
	}
}

async function withCoursePatch( patch, fn ) {
	const admin = await adminApi();
	const data = fixtures();
	const before = await mintRest( admin, 'GET', '/courses/' + data.courseId );
	await mintRest( admin, 'PATCH', '/courses/' + data.courseId, patch );
	try {
		await fn( admin, before );
	} finally {
		const restore = {};
		if ( Object.prototype.hasOwnProperty.call( patch, 'access_end_at' ) ) {
			restore.access_end_at = before.accessEndAt || before.access_end_at || '';
		}
		if ( Object.prototype.hasOwnProperty.call( patch, 'certificate' ) ) {
			restore.certificate = !! ( before.certificate || ( before.settings && before.settings.certificate ) );
		}
		await mintRest( admin, 'PATCH', '/courses/' + data.courseId, restore );
	}
}

async function withLessonDrip( lessonId, days, fn ) {
	const admin = await adminApi();
	const before = await mintRest( admin, 'GET', '/lessons/' + lessonId );
	await mintRest( admin, 'PATCH', '/lessons/' + lessonId, { available_after_days: days } );
	try {
		await fn( admin );
	} finally {
		await mintRest( admin, 'PATCH', '/lessons/' + lessonId, {
			available_after_days: before.availableAfterDays || 0,
		} );
	}
}

async function resetQuizAttempts( quizId, lessonId ) {
	const admin = await adminApi();
	await mintRest( admin, 'POST', '/quizzes/' + quizId + '/reset-attempts', {} );
	if ( lessonId ) {
		const student = await requestUtilsFor( 'e2e-student-new' );
		try {
			await mintRest( student, 'DELETE', '/lessons/' + lessonId + '/complete', {} );
		} catch ( error ) {
			// The lesson may already be incomplete.
		}
	}
}

async function studentNonce( page ) {
	return page.evaluate( () => ( window.mintLmsStudent && window.mintLmsStudent.nonce ) || '' );
}

async function studentRest( page, route, body ) {
	const nonce = await studentNonce( page );
	return page.evaluate(
		async ( { route, body, nonce } ) => {
			const root = ( window.mintLmsStudent && window.mintLmsStudent.restUrl ) || '';
			const response = await fetch( root.replace( /\/?$/, '/' ) + route.replace( /^\//, '' ), {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': nonce,
				},
				body: JSON.stringify( body || {} ),
			} );
			const json = await response.json();
			return { ok: response.ok, json };
		},
		{ route, body, nonce }
	);
}

function yesterdayDate() {
	const date = new Date();
	date.setDate( date.getDate() - 2 );
	const month = String( date.getMonth() + 1 ).padStart( 2, '0' );
	const day = String( date.getDate() ).padStart( 2, '0' );
	return date.getFullYear() + '-' + month + '-' + day;
}

module.exports = {
	fixtures,
	storagePath,
	lessonUrl,
	adminApi,
	getQuiz,
	patchQuizSettings,
	withQuizSettings,
	withCoursePatch,
	withLessonDrip,
	resetQuizAttempts,
	studentRest,
	yesterdayDate,
	mintRest,
};
