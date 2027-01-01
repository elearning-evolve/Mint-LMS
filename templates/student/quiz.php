<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

use MintLMS\Application\Quiz\Dto\QuizDto;
use MintLMS\Infrastructure\PostType\PostTypes;

/** @var QuizDto|null $quiz */
/** @var bool $quizRequired */
/** @var bool $hasPassedQuiz */
/** @var bool $isEnrolled */
/** @var bool $isReviewMode */
/** @var bool $isPreviewLesson */
/** @var bool $quizHeading */
$quiz            = $quiz ?? null;
$quizRequired    = $quizRequired ?? false;
$hasPassedQuiz   = $hasPassedQuiz ?? false;
$isEnrolled      = $isEnrolled ?? false;
$isReviewMode    = ! empty( $isReviewMode );
$isPreviewLesson = ! empty( $isPreviewLesson );
$quizHeading     = ! isset( $quizHeading ) || (bool) $quizHeading;
$quizIsDraft     = ! empty( $quizIsDraft );
$isDraftPreview  = ! empty( $isDraftPreview );
$enrollCtaUrl    = is_string( $enrollCtaUrl ?? null ) ? $enrollCtaUrl : '';
$enrollCtaLabel  = is_string( $enrollCtaLabel ?? null ) ? $enrollCtaLabel : '';
$lastQuizResult  = is_array( $lastQuizResult ?? null ) ? $lastQuizResult : array();

if ( null === $quiz || ( ! $isEnrolled && ! $isReviewMode && ! $isPreviewLesson ) ) {
	return;
}

if ( ! $quizRequired && ! $isReviewMode ) {
	return;
}

$questionCount   = count( $quiz->questions );
$storedSettings  = get_post_meta( (int) $quiz->id, PostTypes::META_QUIZ_SETTINGS, true );
$storedSettings  = is_array( $storedSettings ) ? $storedSettings : array();
$showQuizTitle   = array_key_exists( 'showQuizTitle', $storedSettings ) ? ! empty( $storedSettings['showQuizTitle'] ) : true;
$materialsHtml   = ! empty( $storedSettings['materialsEnabled'] )
	? (string) ( $storedSettings['materialsContent'] ?? '' )
	: '';
$restartDefault  = array_key_exists( 'restartButton', $storedSettings ) ? ! empty( $storedSettings['restartButton'] ) : true;
$viewQsDefault   = array_key_exists( 'viewQuestionsButton', $storedSettings ) ? ! empty( $storedSettings['viewQuestionsButton'] ) : true;
$showOverall     = array_key_exists( 'showOverallScore', $storedSettings ) ? ! empty( $storedSettings['showOverallScore'] ) : true;
$showCorrect     = array_key_exists( 'showCorrectCount', $storedSettings ) ? ! empty( $storedSettings['showCorrectCount'] ) : true;
$showTimeSpent   = array_key_exists( 'showTimeSpent', $storedSettings ) ? ! empty( $storedSettings['showTimeSpent'] ) : true;
$attemptsUsed    = absint( $attemptsUsed ?? 0 );
$timeLimitNotice = '';
$limitHours      = 0;
$limitMinutes    = 0;
$limitSeconds    = 0;
$limitParts      = array();
if ( ! empty( $storedSettings['timeLimitEnabled'] ) ) {
	$limitHours   = max( 0, (int) ( $storedSettings['timeLimitHours'] ?? 0 ) );
	$limitMinutes = max( 0, (int) ( $storedSettings['timeLimitMinutes'] ?? 0 ) );
	$limitSeconds = max( 0, (int) ( $storedSettings['timeLimitSeconds'] ?? 0 ) );
	$limitParts   = array();
	if ( $limitHours > 0 ) {
		$limitParts[] = sprintf(
			/* translators: %d: number of hours in the quiz time limit. */
			_n( '%d hour', '%d hours', $limitHours, 'mint-lms' ),
			$limitHours
		);
	}
	if ( $limitMinutes > 0 ) {
		$limitParts[] = sprintf(
			/* translators: %d: number of minutes in the quiz time limit. */
			_n( '%d minute', '%d minutes', $limitMinutes, 'mint-lms' ),
			$limitMinutes
		);
	}
	if ( $limitSeconds > 0 ) {
		$limitParts[] = sprintf(
			/* translators: %d: number of seconds in the quiz time limit. */
			_n( '%d second', '%d seconds', $limitSeconds, 'mint-lms' ),
			$limitSeconds
		);
	}
	if ( array() !== $limitParts ) {
		$timeLimitNotice = sprintf(
			/* translators: %s: localized quiz time limit, for example "1 minute". */
			__( 'Time limit: %s. The clock starts when you press Start Quiz.', 'mint-lms' ),
			implode( ' ', $limitParts )
		);
	}
}
$optionMediaIds = array();
foreach ( $quiz->questions as $question ) {
	foreach ( $question->optionMedia as $mediaId ) {
		$mediaId = absint( $mediaId );
		if ( $mediaId > 0 ) {
			$optionMediaIds[] = $mediaId;
		}
	}
}
$optionMediaIds = array_values( array_unique( $optionMediaIds ) );
if ( array() !== $optionMediaIds ) {
	_prime_post_caches( $optionMediaIds, false, true );
}
$questionIds = array();
foreach ( $quiz->questions as $question ) {
	$questionIds[] = (int) $question->id;
}
if ( array() !== $questionIds ) {
	_prime_post_caches( $questionIds, false, true );
}
$quizEssayOnly = array() !== $quiz->questions;
foreach ( $quiz->questions as $quizQuestion ) {
	if ( 'essay' !== $quizQuestion->type ) {
		$quizEssayOnly = false;
		break;
	}
}
if ( ! $isEnrolled && ! $isReviewMode && $quizEssayOnly ) {
	?>
	<div class="lv-act-row">
		<p class="lv-hint"><?php echo esc_html__( 'Enroll in this course to take this quiz.', 'mint-lms' ); ?></p>
		<?php if ( '' !== $enrollCtaUrl && '' !== $enrollCtaLabel ) : ?>
			<a class="lv-cta mint-no-underline" href="<?php echo esc_url( $enrollCtaUrl ); ?>"><?php echo esc_html( $enrollCtaLabel ); ?></a>
		<?php endif; ?>
	</div>
	<?php
	return;
}
$quizBoot = wp_json_encode(
	array(
		'quizId'          => (int) $quiz->id,
		'quizTitle'       => (string) $quiz->title,
		'passPercent'     => (int) $quiz->passPercent,
		'hasPassed'       => (bool) $hasPassedQuiz,
		'lessonComplete'  => ! empty( $lessonComplete ),
		'previewMode'     => (bool) $isReviewMode,
		'draftPreview'    => ! empty( $isDraftPreview ),
		'canUploadEssay'  => (bool) $isEnrolled && ( current_user_can( \MintLMS\Infrastructure\Capability\Roles::CAP_UPLOAD_ESSAY ) || current_user_can( 'upload_files' ) ),
		'isEnrolled'      => (bool) $isEnrolled,
		'attemptsUsed'    => $attemptsUsed,
		'focusQuestionId' => (int) ( $focusQuestionId ?? 0 ),
		'lastResult'      => array() !== $lastQuizResult ? $lastQuizResult : null,
		'settings'        => array(
			'timeLimitEnabled'          => ! empty( $storedSettings['timeLimitEnabled'] ),
			'timeLimitHours'            => (string) ( $storedSettings['timeLimitHours'] ?? '00' ),
			'timeLimitMinutes'          => (string) ( $storedSettings['timeLimitMinutes'] ?? '00' ),
			'timeLimitSeconds'          => (string) ( $storedSettings['timeLimitSeconds'] ?? '00' ),
			'questionCompletion'        => array_key_exists( 'questionCompletion', $storedSettings )
				? ! empty( $storedSettings['questionCompletion'] )
				: true,
			'questionDisplay'           => ( $storedSettings['questionDisplay'] ?? 'one' ) === 'all' ? 'all' : 'one',
			'displayBackButton'         => ! empty( $storedSettings['displayBackButton'] ),
			'skipQuestion'              => ! empty( $storedSettings['skipQuestion'] ),
			'resultsMode'               => sanitize_key( (string) ( $storedSettings['resultsMode'] ?? 'end' ) ),
			'restrictRetakes'           => ! empty( $storedSettings['restrictRetakes'] ),
			'retriesAllowed'            => absint( $storedSettings['retriesAllowed'] ?? 0 ),
			'quizSavingEnabled'         => ! empty( $storedSettings['quizSavingEnabled'] ),
			'quizSavingIntervalSeconds' => max( 5, absint( $storedSettings['quizSavingIntervalSeconds'] ?? 20 ) ),
			'restartButton'             => $restartDefault,
			'randomizeOrder'            => ! empty( $storedSettings['randomizeOrder'] ),
			'randomizeAnswers'          => ! empty( $storedSettings['randomizeAnswers'] ),
			'showOverallScore'          => $showOverall,
			'showCorrectCount'          => $showCorrect,
			'showTimeSpent'             => $showTimeSpent,
			'customAnswerFeedback'      => array_key_exists( 'customAnswerFeedback', $storedSettings ) ? ! empty( $storedSettings['customAnswerFeedback'] ) : true,
			'correctIncorrectMessages'  => array_key_exists( 'correctIncorrectMessages', $storedSettings ) ? ! empty( $storedSettings['correctIncorrectMessages'] ) : true,
			'correctIncorrectMarks'     => array_key_exists( 'correctIncorrectMarks', $storedSettings ) ? ! empty( $storedSettings['correctIncorrectMarks'] ) : true,
			'viewQuestionsButton'       => $viewQsDefault,
		),
		'questions'       => array_map(
			static function ( $question ): array {
				$row = $question->toArray();
				unset( $row['correctAnswer'], $row['correctAnswers'] );
				$row['prompt']  = \MintLMS\Infrastructure\Security\OutputKses::studentRichText( (string) ( $row['prompt'] ?? '' ) );
				$row['title']   = PostTypes::questionContentsTitle( (int) $question->id, (string) $question->prompt );
				$row['options'] = array_map( 'strval', is_array( $row['options'] ?? null ) ? $row['options'] : array() );
				$images         = array();
				$media          = is_array( $row['optionMedia'] ?? null ) ? $row['optionMedia'] : array();
				$qSettings      = get_post_meta( (int) $question->id, PostTypes::META_QUESTION_SETTINGS, true );
				$qSettings      = is_array( $qSettings ) ? $qSettings : array();
				$imageOnlyFlags = isset( $qSettings['optionImageOnly'] ) && is_array( $qSettings['optionImageOnly'] )
					? array_values( $qSettings['optionImageOnly'] )
					: array();
				$imageOnly      = array();
				foreach ( $row['options'] as $optionIndex => $optionText ) {
					$mediaId = isset( $media[ $optionIndex ] ) ? absint( $media[ $optionIndex ] ) : 0;
					$alt     = '';
					if ( $mediaId > 0 ) {
						$storedAlt = get_post_meta( $mediaId, '_wp_attachment_image_alt', true );
						$alt       = is_string( $storedAlt ) ? trim( $storedAlt ) : '';
					}
					if ( '' === $alt ) {
						$alt = (string) $optionText;
					}
					$isImageOnly = $mediaId > 0 && ! empty( $imageOnlyFlags[ $optionIndex ] );
					$imageOnly[] = $isImageOnly;
					if ( $isImageOnly ) {
						$alt = (string) $optionText;
					}
					$images[] = $mediaId > 0
						? wp_get_attachment_image(
							$mediaId,
							'medium',
							false,
							array(
								'class'   => 'mint-lv-quiz__option-image',
								'loading' => 'lazy',
								'alt'     => $alt,
							)
						)
						: '';
				}
				$row['optionImages']    = $images;
				$row['optionImageOnly'] = $imageOnly;
				unset( $row['optionMedia'] );
				return $row;
			},
			$quiz->questions
		),
	)
);
if ( ! is_string( $quizBoot ) ) {
	$quizBoot = '{}';
}

$q_tick  = '<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 10.5 3.2 3.2L15 7"/></svg>';
$q_cross = '<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="#9B2C2C" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l8 8M14 6l-8 8"/></svg>';
?>
<div
	class="mint-lv-quiz"
	x-data="mintLessonQuiz(<?php echo esc_attr( $quizBoot ); ?>)"
>
	<?php if ( $quizIsDraft && ( ! $quizHeading || ! $showQuizTitle ) ) : ?>
		<p class="mint-lv-quiz__draft"><span class="mint-s3b-badge mint-s3b-badge--sm"><?php esc_html_e( 'Draft', 'mint-lms' ); ?></span></p>
	<?php endif; ?>

	<?php if ( $quizHeading && $showQuizTitle ) : ?>
		<div class="q-head" style="margin-bottom:12px">
			<span class="q-chip"><?php esc_html_e( 'Quiz', 'mint-lms' ); ?></span>
			<span class="q-name"><?php echo esc_html( $quiz->title ); ?></span>
			<?php if ( $quizIsDraft ) : ?>
				<span class="mint-s3b-badge mint-s3b-badge--sm"><?php esc_html_e( 'Draft', 'mint-lms' ); ?></span>
			<?php endif; ?>
			<?php if ( $questionCount > 0 ) : ?>
				<span class="q-count"><b><?php echo esc_html( (string) $questionCount ); ?></b></span>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( '' !== trim( wp_strip_all_tags( $materialsHtml ) ) || str_contains( $materialsHtml, '<img' ) ) : ?>
		<aside class="mint-lv-quiz__materials">
			<div class="lv-kicker" style="margin:0"><?php esc_html_e( 'Quiz materials', 'mint-lms' ); ?></div>
			<div class="mint-rich-text" style="margin-top:10px"><?php echo \MintLMS\Infrastructure\Security\OutputKses::studentRichText( $materialsHtml ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Allowlisted student rich text. ?></div>
		</aside>
	<?php endif; ?>

	<?php /* Already passed earlier: show continue/restart — never a dead take UI with a silent Submit. */ ?>
	<template x-if="hasPassed && !submitted && !previewMode">
		<div class="lv-result mint-s3-quiz-result--pass">
			<div class="res-txt">
				<b x-text="lessonComplete ? (mintLmsStudent.i18n.quizPassedOnly || 'Quiz passed.') : (mintLmsStudent.i18n.quizPassed || 'Quiz passed.')"></b>
			</div>
			<div class="mint-lv-quiz__result-actions">
				<button type="button" class="lv-cta" x-show="canMoveOn()" @click="continueAfterPass()">
					<span x-text="passContinueLabel()"><?php esc_html_e( 'Continue', 'mint-lms' ); ?></span>
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
				</button>
				<button type="button" class="lv-ghost" x-show="canRestart()" @click="retry()"><?php esc_html_e( 'Restart Quiz', 'mint-lms' ); ?></button>
			</div>
		</div>
	</template>

	<template x-if="hasPassed && !submitted && previewMode">
		<div class="lv-ok">
			<span x-text="mintLmsStudent.i18n.quizPassed"></span>
		</div>
	</template>

	<template x-if="submitted">
		<div class="lv-result" :class="resultToneClass()">
			<div class="res-ring" :style="'--p:' + Math.max(0, Math.min(100, Number(scorePercent || 0))) + '%'">
				<span x-text="(Number(scorePercent || 0)) + '%'"></span>
			</div>
			<div class="res-txt">
				<b x-text="resultTitle()"></b>
				<span x-show="resultHighlight()" x-text="resultHighlight()"></span>
				<div class="lv-ok mint-lv-quiz__result-notice" x-show="timeRanOut" x-cloak>
					<span x-text="mintLmsStudent.i18n.quizTimeRanOut || 'Time ran out'"><?php esc_html_e( 'Time ran out', 'mint-lms' ); ?></span>
				</div>
				<div class="lv-ok mint-lv-quiz__result-notice" x-show="attemptsUsedNotice()" x-cloak>
					<span x-text="attemptsUsedNotice()"></span>
				</div>
			</div>
			<div class="mint-lv-quiz__result-actions" x-show="canRestart() || (canViewQuestions() && review.length) || canMoveOn()">
				<button type="button" class="lv-cta" x-show="canMoveOn()" @click="continueAfterPass()">
					<span x-text="passContinueLabel()"><?php esc_html_e( 'Continue', 'mint-lms' ); ?></span>
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
				</button>
				<button type="button" class="lv-cta" x-show="canRestart() && !canMoveOn()" @click="retry()"><?php esc_html_e( 'Restart Quiz', 'mint-lms' ); ?></button>
				<button type="button" class="lv-ghost" x-show="canRestart() && canMoveOn()" @click="retry()"><?php esc_html_e( 'Restart Quiz', 'mint-lms' ); ?></button>
				<button
					type="button"
					class="lv-ghost"
					x-show="canViewQuestions() && review.length"
					@click="showReview = !showReview"
					x-text="showReview ? (mintLmsStudent.i18n.hideQuestions || 'Hide Questions') : (mintLmsStudent.i18n.viewQuestions || 'View Questions')"
				></button>
			</div>
			<template x-if="showReview && canViewQuestions() && review.length">
				<div class="mint-lv-quiz__review">
					<div
						class="q-seg"
						:style="'--n:' + Math.max(questions.length, 1)"
						role="progressbar"
						:aria-valuemin="0"
						:aria-valuenow="questions.length"
						:aria-valuemax="questions.length"
						:aria-label="progressAriaLabel(true)"
					>
						<template x-for="(q, i) in questions" :key="'rv-seg-' + q.id">
							<i class="done"></i>
						</template>
					</div>
					<template x-for="item in review" :key="'rv-' + item.id">
						<div class="mint-lv-quiz__review-item" :class="reviewItemClass(item)">
							<div class="q-q mint-rich-text" style="font-size:16px;margin:0 0 10px" x-html="questionPrompt(item.id)"></div>
							<div class="mint-lv-quiz__review-meta">
								<span class="q-chip" x-text="answerTypeLabel(item)"></span>
								<span
									class="mint-lv-quiz__verdict"
									:class="reviewItemClass(item)"
									x-show="settings.correctIncorrectMarks !== false && !isEssayReview(item)"
									x-text="reviewBadge(item)"
								></span>
							</div>
							<div class="q-opts q-opts--cards q-opts--statement" x-show="classicTfReviewImage(item)" style="margin-top:12px">
								<div class="q-o q-o--review q-o--media">
									<span class="mint-lv-quiz__option-body">
										<span class="mint-lv-quiz__option-media" x-html="classicTfReviewImage(item)"></span>
										<span
											class="q-txt"
											:class="{ 'mint-sr-only': !!(questionById(item.id)?.optionImageOnly || [])[0] }"
											x-show="classicTfStatementVisible(questionById(item.id)) || !!(questionById(item.id)?.optionImageOnly || [])[0]"
											x-text="(questionById(item.id)?.options || [])[0] || ''"
										></span>
									</span>
								</div>
							</div>
							<div
								class="q-opts"
								:class="{ 'q-opts--cards': reviewUsesImageCards(item) }"
								x-show="!isEssayReview(item) && item.optionRows && item.optionRows.length"
								style="margin-top:12px"
							>
								<template x-for="(opt, oi) in item.optionRows" :key="item.id + '-opt-' + oi">
									<div
										class="q-o q-o--review"
										:class="{ 'is-right': opt.isRight, 'is-wrong': opt.isWrongPick, 'is-missed': opt.isMissed, 'q-o--media': !!opt.imageHtml }"
									>
										<span class="q-l" x-text="opt.key"></span>
										<span class="mint-lv-quiz__option-body">
											<span class="mint-lv-quiz__option-media" x-show="opt.imageHtml" x-html="opt.imageHtml"></span>
											<span class="q-txt" :class="{ 'mint-sr-only': !!opt.imageOnly }" x-show="opt.label" x-text="opt.label"></span>
										</span>
										<span class="q-tick" x-show="opt.isRight" style="opacity:1"><?php echo $q_tick; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></span>
										<span class="q-cross" x-show="opt.isWrongPick" style="opacity:1"><?php echo $q_cross; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></span>
									</div>
								</template>
							</div>
							<div x-show="isEssayReview(item)" style="margin-top:12px">
								<strong x-text="essayStatusTitle(item)"></strong>
								<p style="margin:6px 0 0;color:#5C5C77" x-text="essayStatusHint(item)"></p>
								<div class="mint-lv-quiz__essay-paper" x-text="essayAnswerText(item)"></div>
							</div>
						</div>
					</template>
				</div>
			</template>
			<?php if ( ! $isEnrolled && ! $isReviewMode ) : ?>
				<div class="mint-lv-quiz__result-actions mint-lv-quiz__enroll-save" style="margin-top:8px">
					<p style="margin:0;font-size:13px;color:#5C5C77"><?php echo esc_html__( 'Enroll in this course to save your progress.', 'mint-lms' ); ?></p>
					<?php if ( '' !== $enrollCtaUrl && '' !== $enrollCtaLabel ) : ?>
						<a class="lv-cta mint-no-underline" href="<?php echo esc_url( $enrollCtaUrl ); ?>"><?php echo esc_html( $enrollCtaLabel ); ?></a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</template>

	<template x-if="!submitted && (!hasPassed || previewMode)">
		<div class="mint-lv-quiz__take">
			<div class="q-head">
				<span class="q-chip"><?php esc_html_e( 'Quiz', 'mint-lms' ); ?></span>
				<span class="q-name" x-text="quizTitle || <?php echo wp_json_encode( (string) $quiz->title ); ?>"></span>
				<span class="q-count">
					<b x-text="answeredCount() + '/' + questions.length"></b>
				</span>
				<span class="q-count" x-show="timerVisible" x-cloak style="margin-left:8px">
					<span x-text="mintLmsStudent.i18n.quizTimeLeft || 'Time left'"></span>
					<b aria-hidden="true" x-text="timerLabel"></b>
					<span class="mint-sr-only" aria-live="polite" x-text="timerLiveLabel"></span>
				</span>
			</div>

			<div class="lv-action" x-show="needsStartGate()" x-cloak>
				<?php if ( '' !== $timeLimitNotice ) : ?>
					<p class="lv-ok mint-lv-quiz__time-limit"><?php echo esc_html( $timeLimitNotice ); ?></p>
				<?php endif; ?>
				<button type="button" class="lv-cta" @click="beginAttempt()"><?php esc_html_e( 'Start Quiz', 'mint-lms' ); ?></button>
			</div>

			<div
				class="q-seg"
				x-show="questions.length && !needsStartGate()"
				:style="'--n:' + Math.max(questions.length, 1)"
				role="progressbar"
				:aria-valuemin="0"
				:aria-valuenow="answeredCount()"
				:aria-valuemax="questions.length"
				:aria-label="progressAriaLabel()"
			>
				<template x-for="(q, i) in questions" :key="'seg-' + q.id">
					<i :class="{ done: isAnswered(q), cur: settings.questionDisplay !== 'all' && i === currentIndex }"></i>
				</template>
			</div>

			<template x-for="(question, qIndex) in questions" :key="question.id">
				<div class="mint-lv-quiz__q" x-show="!needsStartGate() && (settings.questionDisplay === 'all' || qIndex === currentIndex)" x-cloak>
					<h3 class="q-q mint-rich-text" x-html="question.prompt"></h3>
					<p class="lv-hint" x-show="question.type === 'mcq_multi'"><?php esc_html_e( 'Select all that apply.', 'mint-lms' ); ?></p>

					<template x-if="question.type === 'mcq'">
						<div class="q-opts" :class="{ 'q-opts--cards': questionHasOptionImages(question) }">
							<template x-for="(option, oIndex) in question.options" :key="'mcq-' + question.id + '-' + oIndex">
								<button
									type="button"
									class="q-o"
									:class="{ sel: isChoiceSelected(question.id, option), 'q-o--media': !!(question.optionImages || [])[oIndex] }"
									:aria-label="option"
									@click="pickMcq(question.id, option)"
								>
									<span class="q-l" x-text="String.fromCharCode(65 + oIndex)"></span>
									<span class="mint-lv-quiz__option-body">
										<span class="mint-lv-quiz__option-media" x-show="(question.optionImages || [])[oIndex]" x-html="(question.optionImages || [])[oIndex]"></span>
										<span class="q-txt" :class="{ 'mint-sr-only': !!(question.optionImageOnly || [])[oIndex] }" x-show="questionHasOptionImages(question) || !(question.optionImageOnly || [])[oIndex]" x-text="option"></span>
									</span>
									<span class="q-tick"><?php echo $q_tick; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></span>
								</button>
							</template>
						</div>
					</template>

					<template x-if="question.type === 'mcq_multi'">
						<div class="q-opts" :class="{ 'q-opts--cards': questionHasOptionImages(question) }">
							<template x-for="(option, oIndex) in question.options" :key="'mm-' + question.id + '-' + oIndex">
								<button
									type="button"
									class="q-o"
									:class="{ sel: isMultiSelected(question.id, option), 'q-o--media': !!(question.optionImages || [])[oIndex] }"
									:aria-label="option"
									@click="toggleMultiAnswer(question.id, option, !isMultiSelected(question.id, option))"
								>
									<span class="q-l" x-text="String.fromCharCode(65 + oIndex)"></span>
									<span class="mint-lv-quiz__option-body">
										<span class="mint-lv-quiz__option-media" x-show="(question.optionImages || [])[oIndex]" x-html="(question.optionImages || [])[oIndex]"></span>
										<span class="q-txt" :class="{ 'mint-sr-only': !!(question.optionImageOnly || [])[oIndex] }" x-show="questionHasOptionImages(question) || !(question.optionImageOnly || [])[oIndex]" x-text="option"></span>
									</span>
									<span class="q-tick"><?php echo $q_tick; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></span>
								</button>
							</template>
						</div>
					</template>

					<template x-if="question.type === 'true_false' && (question.options || []).length === 1">
						<div>
							<div class="q-opts q-opts--cards q-opts--statement" x-show="(question.optionImages || [])[0]">
								<div class="q-o q-o--review q-o--media">
									<span class="mint-lv-quiz__option-body">
										<span class="mint-lv-quiz__option-media" x-html="(question.optionImages || [])[0]"></span>
										<span class="q-txt" :class="{ 'mint-sr-only': !!(question.optionImageOnly || [])[0] }" x-show="classicTfStatementVisible(question) || !!(question.optionImageOnly || [])[0]" x-text="(question.options || [])[0]"></span>
									</span>
								</div>
							</div>
							<p class="q-txt" x-show="!(question.optionImages || [])[0] && classicTfStatementVisible(question)" x-text="(question.options || [])[0]"></p>
							<div class="q-opts">
								<button
									type="button"
									class="q-o"
									:class="{ sel: isTfPicked(question.id, (question.options || [])[0], 'true') }"
									@click="setTfAnswer(question.id, (question.options || [])[0], 'true')"
								>
									<span class="q-l">A</span>
									<span class="q-txt"><?php esc_html_e( 'True', 'mint-lms' ); ?></span>
									<span class="q-tick"><?php echo $q_tick; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></span>
								</button>
								<button
									type="button"
									class="q-o"
									:class="{ sel: isTfPicked(question.id, (question.options || [])[0], 'false') }"
									@click="setTfAnswer(question.id, (question.options || [])[0], 'false')"
								>
									<span class="q-l">B</span>
									<span class="q-txt"><?php esc_html_e( 'False', 'mint-lms' ); ?></span>
									<span class="q-tick"><?php echo $q_tick; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></span>
								</button>
							</div>
						</div>
					</template>

					<template x-if="question.type === 'true_false' && (question.options || []).length !== 1">
						<div class="q-opts mint-lv-quiz__tf" :class="{ 'q-opts--cards': questionHasOptionImages(question) }">
							<template x-for="(option, oIndex) in question.options" :key="'tf-' + question.id + '-' + oIndex">
								<div class="mint-lv-quiz__tf-row" :class="{ 'q-o--media': !!(question.optionImages || [])[oIndex], sel: isTfPicked(question.id, option, 'true') || isTfPicked(question.id, option, 'false') }">
									<div class="mint-lv-quiz__tf-label">
										<span class="q-l" x-text="String.fromCharCode(65 + oIndex)"></span>
										<span class="mint-lv-quiz__option-body">
											<span class="mint-lv-quiz__option-media" x-show="(question.optionImages || [])[oIndex]" x-html="(question.optionImages || [])[oIndex]"></span>
											<span class="q-txt" :class="{ 'mint-sr-only': !!(question.optionImageOnly || [])[oIndex] }" x-show="questionHasOptionImages(question) || !(question.optionImageOnly || [])[oIndex]" x-text="option"></span>
										</span>
									</div>
									<div class="q-opts" style="grid-template-columns:1fr 1fr;margin:0">
										<button type="button" class="q-o" :class="{ sel: isTfPicked(question.id, option, 'true') }" @click="setTfAnswer(question.id, option, 'true')">
											<span class="q-l">T</span>
											<span class="q-txt"><?php esc_html_e( 'True', 'mint-lms' ); ?></span>
											<span class="q-tick"><?php echo $q_tick; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></span>
										</button>
										<button type="button" class="q-o" :class="{ sel: isTfPicked(question.id, option, 'false') }" @click="setTfAnswer(question.id, option, 'false')">
											<span class="q-l">F</span>
											<span class="q-txt"><?php esc_html_e( 'False', 'mint-lms' ); ?></span>
											<span class="q-tick"><?php echo $q_tick; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></span>
										</button>
									</div>
								</div>
							</template>
						</div>
					</template>

					<template x-if="question.type === 'essay' && question.submitMethod !== 'Upload' && isEnrolled">
						<textarea
							class="mint-lv-quiz__essay"
							rows="5"
							x-model="answers[question.id]"
							@input="touchAnswers()"
							placeholder="<?php echo esc_attr__( 'Write your answer…', 'mint-lms' ); ?>"
						></textarea>
					</template>
					<template x-if="question.type === 'essay' && question.submitMethod !== 'Upload' && !isEnrolled">
						<p style="margin:8px 0 0;font-size:13px;color:#5C5C77"><?php echo esc_html__( 'Enroll in this course to answer this question.', 'mint-lms' ); ?></p>
					</template>

					<template x-if="question.type === 'essay' && question.submitMethod === 'Upload'">
						<div>
							<template x-if="canUploadEssay">
								<div>
									<label class="rd-btn" style="cursor:pointer">
										<input
											type="file"
											class="mint-sr-only"
											:disabled="uploadingQuestionId === question.id"
											@change="uploadEssayFile(question, $event)"
										/>
										<span x-text="uploadingQuestionId === question.id ? (mintLmsStudent.i18n.uploading || 'Uploading…') : (mintLmsStudent.i18n.chooseFile || 'Choose file')"></span>
									</label>
									<p style="margin:8px 0 0;font-size:13px;color:#5C5C77" x-show="essayUploadLabel(question.id)" x-text="essayUploadLabel(question.id)" x-cloak></p>
								</div>
							</template>
							<p style="margin:8px 0 0;font-size:13px;color:#5C5C77" x-show="!canUploadEssay" x-cloak><?php echo esc_html__( 'Enroll in this course to upload your essay.', 'mint-lms' ); ?></p>
						</div>
					</template>
				</div>
			</template>

			<div class="q-foot" x-show="!needsStartGate()">
				<button
					type="button"
					class="lv-ghost"
					x-bind:hidden="settings.questionDisplay === 'all'"
					@click="goPrev()"
					:disabled="currentIndex === 0"
				>
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="m11 6-6 6 6 6"/></svg>
					<?php esc_html_e( 'Back', 'mint-lms' ); ?>
				</button>
				<span x-bind:hidden="settings.questionDisplay !== 'all'"></span>

				<button
					type="button"
					class="lv-cta"
					x-bind:hidden="!showNextQuestionBtn()"
					@click="goNext()"
					:disabled="isNextDisabled()"
				>
					<?php esc_html_e( 'Next Question', 'mint-lms' ); ?>
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
				</button>
				<button
					type="button"
					class="lv-cta"
					hidden
					x-bind:hidden="!showSubmitQuizBtn()"
					@click="submitQuiz()"
					:disabled="isSubmitDisabled()"
				>
					<span x-text="submitting ? mintLmsStudent.i18n.submittingQuiz : mintLmsStudent.i18n.submitQuiz"></span>
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
				</button>
			</div>
		</div>
	</template>

	<p class="mint-lv-quiz__error" hidden x-bind:hidden="!error" x-text="error"></p>
</div>
