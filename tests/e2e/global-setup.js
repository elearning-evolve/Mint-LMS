'use strict';

const crypto = require( 'crypto' );
const fs = require( 'fs' );
const path = require( 'path' );
const { assertSafeTarget, wp, lastUsefulLine, baseUrl } = require( './lib/safety' );

process.env.WP_BASE_URL = baseUrl();
const { AUTH_DIR, credentialsPath, fixturesPath, storagePath, ROOT } = require( './lib/paths' );
const { requestUtilsFor, mintRest } = require( './lib/session' );
const { teardown } = require( './global-teardown' );

const USERS = [
	{ login: 'e2e-admin', role: 'administrator', email: 'e2e-admin@example.test' },
	{ login: 'e2e-student-new', role: 'mintlms_student', email: 'e2e-student-new@example.test' },
	{ login: 'e2e-student-done', role: 'mintlms_student', email: 'e2e-student-done@example.test' },
];

function randomPassword() {
	return crypto.randomBytes( 24 ).toString( 'base64url' );
}

async function writePlaywrightStorage( login ) {
	const file = storagePath( login );
	const state = JSON.parse( fs.readFileSync( file, 'utf8' ) );
	writePrivateJson( file, {
		cookies: state.cookies || [],
		origins: state.origins || [],
		nonce: state.nonce || '',
		rootURL: state.rootURL || '',
	} );
}

function writePrivateJson( file, value ) {
	fs.mkdirSync( path.dirname( file ), { recursive: true, mode: 0o700 } );
	fs.writeFileSync( file, JSON.stringify( value, null, 2 ), { mode: 0o600 } );
	fs.chmodSync( file, 0o600 );
}

function createUsers() {
	const users = {};
	for ( const spec of USERS ) {
		const password = randomPassword();
		const id = lastUsefulLine(
			wp(
				[
					'user',
					'create',
					spec.login,
					spec.email,
					'--role=' + spec.role,
					'--user_pass=' + password,
					'--porcelain',
				],
				{ quiet: true }
			)
		);
		if ( ! /^\d+$/.test( id ) ) {
			throw new Error( 'Could not create E2E user ' + spec.login );
		}
		users[ spec.login ] = {
			id: Number( id ),
			username: spec.login,
			password,
		};
	}
	writePrivateJson( credentialsPath, { users } );
	return users;
}

async function addQuestion( admin, quizId, payload ) {
	const quiz = await mintRest( admin, 'POST', '/quizzes/' + quizId + '/questions', payload );
	const questions = Array.isArray( quiz.questions ) ? quiz.questions : [];
	const created = questions[ questions.length - 1 ];
	if ( ! created || ! created.id ) {
		throw new Error( 'Question was not created.' );
	}
	return created;
}

async function publishContent( admin, type, id ) {
	await mintRest( admin, 'POST', '/content/' + type + '/' + id + '/publish', {} );
}

async function uploadEssay( studentUtils, quizId, questionId ) {
	if ( typeof studentUtils.setupRest === 'function' ) {
		await studentUtils.setupRest();
	}
	const state = JSON.parse( fs.readFileSync( storagePath( 'e2e-student-done' ), 'utf8' ) );
	const cookie = ( state.cookies || [] )
		.map( ( item ) => item.name + '=' + item.value )
		.join( '; ' );
	const form = new FormData();
	form.append( 'file', new Blob( [ 'E2E AUTO essay upload' ], { type: 'text/plain' } ), 'e2e-auto-essay.txt' );
	const root = String( state.rootURL || '' ).replace( /\/?$/, '/' );
	const response = await fetch(
		root + 'mintlms/v1/quizzes/' + quizId + '/questions/' + questionId + '/essay-upload',
		{
			method: 'POST',
			headers: {
				Cookie: cookie,
				'X-WP-Nonce': state.nonce,
			},
			body: form,
		}
	);
	const json = await response.json();
	if ( ! response.ok || ! json || json.success === false || ! json.data || ! json.data.answer ) {
		throw new Error( 'Could not upload the E2E essay file.' );
	}
	return json.data.answer;
}

async function completeDoneStudent( admin, student, fixture ) {
	const uploadAnswer = await uploadEssay( student, fixture.quiz1Id, fixture.uploadQuestionId );
	await mintRest( student, 'POST', '/quizzes/' + fixture.quiz1Id + '/attempt', {
		answers: {
			[ fixture.mcqQuestionId ]: fixture.mcqCorrect,
			[ fixture.typedQuestionId ]: 'E2E AUTO typed essay',
			[ fixture.uploadQuestionId ]: uploadAnswer,
		},
	} );
	const essays = await mintRest( admin, 'GET', '/essays?status=pending&quiz_id=' + fixture.quiz1Id );
	const rows = Array.isArray( essays ) ? essays : [];
	for ( const row of rows ) {
		if ( Number( row.userId ) !== fixture.doneUserId ) {
			continue;
		}
		await mintRest( admin, 'POST', '/essays/' + row.id + '/grade', {
			points: Number( row.pointsPossible || 1 ),
		} );
	}
	await mintRest( student, 'POST', '/lessons/' + fixture.lesson1Id + '/complete', {} );
	await mintRest( student, 'POST', '/lessons/' + fixture.lesson2Id + '/complete', {} );
	await mintRest( student, 'POST', '/quizzes/' + fixture.quiz3Id + '/attempt', {
		answers: {
			[ fixture.tfQuestionId ]: [ fixture.tfStatement ],
			[ fixture.multiQuestionId ]: fixture.multiCorrect,
		},
	} );
	await mintRest( student, 'POST', '/lessons/' + fixture.lesson3Id + '/complete', {} );
}

async function setup() {
	assertSafeTarget();
	await teardown();
	fs.mkdirSync( AUTH_DIR, { recursive: true, mode: 0o700 } );

	const users = createUsers();
	const admin = await requestUtilsFor( 'e2e-admin' );
	const studentNew = await requestUtilsFor( 'e2e-student-new' );
	const studentDone = await requestUtilsFor( 'e2e-student-done' );
	await admin.setupRest();
	await studentNew.setupRest();
	await studentDone.setupRest();
	await writePlaywrightStorage( 'e2e-admin' );
	await writePlaywrightStorage( 'e2e-student-new' );
	await writePlaywrightStorage( 'e2e-student-done' );

	const course = await mintRest( admin, 'POST', '/courses', {
		title: 'E2E AUTO Course',
		description: 'E2E AUTO course for Playwright.',
		enrollment_type: 'free',
	} );
	await mintRest( admin, 'PATCH', '/courses/' + course.id, {
		email_on_publish: false,
		certificate: false,
	} );

	const lesson1 = await mintRest( admin, 'POST', '/courses/' + course.id + '/lessons', {
		title: 'E2E AUTO Lesson 1',
		content: 'E2E AUTO lesson 1 body',
		is_preview: true,
	} );
	const lesson2 = await mintRest( admin, 'POST', '/courses/' + course.id + '/lessons', {
		title: 'E2E AUTO Lesson 2',
		content: 'E2E AUTO lesson 2 body',
		is_preview: false,
	} );
	const lesson3 = await mintRest( admin, 'POST', '/courses/' + course.id + '/lessons', {
		title: 'E2E AUTO Lesson 3',
		content: 'E2E AUTO lesson 3 body',
		is_preview: false,
	} );

	const quiz1 = await mintRest( admin, 'POST', '/lessons/' + lesson1.id + '/quiz', {
		title: 'E2E AUTO Quiz 1',
		pass_percent: 80,
	} );
	const mcq = await addQuestion( admin, quiz1.id, {
		type: 'mcq',
		prompt: 'E2E AUTO MCQ',
		options: [ 'E2E AUTO Alpha', 'E2E AUTO Beta' ],
		correct_answer: 'E2E AUTO Alpha',
	} );
	const typed = await addQuestion( admin, quiz1.id, {
		type: 'essay',
		prompt: 'E2E AUTO typed essay',
		options: [],
		correct_answer: '',
	} );
	const upload = await addQuestion( admin, quiz1.id, {
		type: 'essay',
		prompt: 'E2E AUTO upload essay',
		options: [],
		correct_answer: '',
	} );
	await mintRest( admin, 'PATCH', '/quizzes/' + quiz1.id + '/questions/' + typed.id, {
		settings: {
			submitMethod: 'Text Box',
			gradingMode: 'Not Graded, No Points Awarded',
			points: 1,
		},
	} );
	await mintRest( admin, 'PATCH', '/quizzes/' + quiz1.id + '/questions/' + upload.id, {
		settings: {
			submitMethod: 'Upload',
			gradingMode: 'Not Graded, No Points Awarded',
			points: 1,
		},
	} );
	const quiz1Check = await mintRest( admin, 'GET', '/quizzes/' + quiz1.id );
	const essaySettings = ( quiz1Check.questions || [] ).filter( ( question ) => question.type === 'essay' );
	for ( const question of essaySettings ) {
		const mode = question.settings && question.settings.gradingMode;
		const method = question.settings && question.settings.submitMethod;
		if ( mode !== 'Not Graded, No Points Awarded' ) {
			throw new Error( 'Essay question settings were not saved.' );
		}
		if ( question.prompt === 'E2E AUTO upload essay' && method !== 'Upload' ) {
			throw new Error( 'Upload essay submit method was not saved.' );
		}
	}

	const quiz3 = await mintRest( admin, 'POST', '/lessons/' + lesson3.id + '/quiz', {
		title: 'E2E AUTO Quiz 3',
		pass_percent: 80,
	} );
	const tfStatement = 'E2E AUTO water boils at 100 C';
	const tf = await addQuestion( admin, quiz3.id, {
		type: 'true_false',
		prompt: 'E2E AUTO true false',
		options: [ tfStatement ],
		correct_answer: [ tfStatement ],
	} );
	const multi = await addQuestion( admin, quiz3.id, {
		type: 'mcq_multi',
		prompt: 'E2E AUTO multi answer',
		options: [ 'E2E AUTO Red', 'E2E AUTO Blue', 'E2E AUTO Green' ],
		correct_answer: [ 'E2E AUTO Red', 'E2E AUTO Blue' ],
	} );

	for ( const id of [ mcq.id, typed.id, upload.id, tf.id, multi.id ] ) {
		await publishContent( admin, 'questions', id );
	}
	await publishContent( admin, 'quizzes', quiz1.id );
	await publishContent( admin, 'quizzes', quiz3.id );
	await publishContent( admin, 'lessons', lesson1.id );
	await publishContent( admin, 'lessons', lesson2.id );
	await publishContent( admin, 'lessons', lesson3.id );
	await mintRest( admin, 'POST', '/courses/' + course.id + '/publish', {} );

	await mintRest( admin, 'POST', '/courses/' + course.id + '/enroll', { user_id: users[ 'e2e-student-new' ].id } );
	await mintRest( admin, 'POST', '/courses/' + course.id + '/enroll', { user_id: users[ 'e2e-student-done' ].id } );

	const origin = baseUrl();
	const catalog = lastUsefulLine( wp( [ 'eval', 'echo ( new \\MintLMS\\Infrastructure\\Setup\\PageSettings() )->getCatalogUrl();' ] ) );
	const dashboard = lastUsefulLine( wp( [ 'eval', 'echo ( new \\MintLMS\\Infrastructure\\Setup\\PageSettings() )->getDashboardUrl();' ] ) );
	const player = lastUsefulLine( wp( [ 'eval', 'echo ( new \\MintLMS\\Infrastructure\\Setup\\PageSettings() )->getPlayerUrl();' ] ) );

	const fixture = {
		baseUrl: origin,
		catalogUrl: catalog,
		dashboardUrl: dashboard,
		playerUrl: player,
		courseUrl: catalog + ( catalog.includes( '?' ) ? '&' : '?' ) + 'mintlms_course=' + course.id,
		courseId: course.id,
		lesson1Id: lesson1.id,
		lesson2Id: lesson2.id,
		lesson3Id: lesson3.id,
		quiz1Id: quiz1.id,
		quiz3Id: quiz3.id,
		mcqQuestionId: mcq.id,
		typedQuestionId: typed.id,
		uploadQuestionId: upload.id,
		tfQuestionId: tf.id,
		multiQuestionId: multi.id,
		mcqCorrect: 'E2E AUTO Alpha',
		tfStatement,
		multiCorrect: [ 'E2E AUTO Red', 'E2E AUTO Blue' ],
		newUserId: users[ 'e2e-student-new' ].id,
		doneUserId: users[ 'e2e-student-done' ].id,
		adminUserId: users[ 'e2e-admin' ].id,
	};

	await completeDoneStudent( admin, studentDone, fixture );
	writePrivateJson( fixturesPath, fixture );

	// Touch student-new storage so specs can reuse the login.
	void studentNew;
	void ROOT;
}

module.exports = setup;

if ( require.main === module ) {
	setup().catch( ( error ) => {
		console.error( error && error.message ? error.message : 'E2E setup failed.' );
		process.exit( 1 );
	} );
}
