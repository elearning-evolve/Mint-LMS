<?php
declare(strict_types=1);

namespace MintLMS\Application\Quiz;

defined( 'ABSPATH' ) || exit;

/**
 * Quiz builder settings defaults and partial merge.
 * Cleaning happens in the shared quiz settings sanitizer before this merge.
 */
final class QuizSettings {

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'restrictRetakes'            => false,
			'retriesAllowed'             => 0,
			'retriesApplicableTo'        => 'all',
			'questionCompletion'         => false,
			'timeLimitEnabled'           => false,
			'timeLimitHours'             => '00',
			'timeLimitMinutes'           => '00',
			'timeLimitSeconds'           => '00',
			'quizSavingEnabled'          => false,
			'quizSavingIntervalSeconds'  => 20,
			'releaseSchedule'            => 'immediately',
			'releaseDaysAfterEnrollment' => 0,
			'releaseMonth'               => '',
			'releaseDay'                 => '',
			'releaseYear'                => '',
			'releaseHour'                => '',
			'releaseMinute'              => '',
			'releaseDate'                => '',
			'externalQuiz'               => false,
			'prerequisiteQuizId'         => 0,
			'allowedRegisteredOnly'      => false,
			'certificate'                => 'none',
			'materialsEnabled'           => false,
			'materialsContent'           => '',
			'autostart'                  => false,
			'questionDisplay'            => 'one',
			'resultsMode'                => 'end',
			'displayBackButton'          => false,
			'questionOverview'           => false,
			'quizSummary'                => false,
			'skipQuestion'               => false,
			'customOrdering'             => false,
			'sortByCategory'             => false,
			'randomizeOrder'             => false,
			'randomizeMode'              => 'all',
			'randomizeCount'             => 0,
			'customElements'             => false,
			'showPointValue'             => false,
			'showCategory'               => false,
			'showPosition'               => false,
			'showNumbering'              => false,
			'numberAnswers'              => false,
			'randomizeAnswers'           => false,
			'showQuizTitle'              => true,
			'resultMessagesEnabled'      => false,
			'resultMessages'             => array(),
			'restartButton'              => true,
			'customResults'              => true,
			'showAverageScore'           => false,
			'showCategoryScore'          => false,
			'showOverallScore'           => true,
			'showCorrectCount'           => true,
			'showTimeSpent'              => true,
			'customAnswerFeedback'       => true,
			'correctIncorrectMessages'   => true,
			'correctIncorrectMarks'      => true,
			'viewQuestionsButton'        => true,
		);
	}

	/**
	 * @return list<string>
	 */
	public static function keys(): array {
		return array_keys( self::defaults() );
	}

	/**
	 * @param array<string, mixed> $current Stored settings.
	 * @param array<string, mixed> $patch   Only keys present in the patch change.
	 * @return array<string, mixed>
	 */
	public static function merge( array $current, array $patch ): array {
		$base = array_merge( self::defaults(), $current );

		foreach ( self::keys() as $key ) {
			if ( ! array_key_exists( $key, $patch ) ) {
				continue;
			}
			$base[ $key ] = $patch[ $key ];
		}

		return $base;
	}
}
