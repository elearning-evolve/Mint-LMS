<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Quiz;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Quiz\QuizSettings;

/**
 * Cleans quiz settings the same way the builder save does.
 */
final class WpQuizSettingsSanitizer {

	/**
	 * Full builder save: every known key is cleaned and merged onto the defaults.
	 *
	 * @param array<string, mixed> $settings Incoming settings.
	 * @return array<string, mixed>
	 */
	public function sanitize( array $settings ): array {
		$defaults = QuizSettings::defaults();
		$schedule = sanitize_key( (string) ( $settings['releaseSchedule'] ?? 'immediately' ) );
		if ( ! in_array( $schedule, array( 'immediately', 'enrollment', 'specific_date' ), true ) ) {
			$schedule = 'immediately';
		}

		$month = preg_replace( '/\D+/', '', (string) ( $settings['releaseMonth'] ?? '' ) );
		$month = is_string( $month ) ? substr( $month, 0, 2 ) : '';
		if ( '' !== $month ) {
			$monthNum = max( 1, min( 12, (int) $month ) );
			$month    = str_pad( (string) $monthNum, 2, '0', STR_PAD_LEFT );
		}

		$day = preg_replace( '/\D+/', '', (string) ( $settings['releaseDay'] ?? '' ) );
		$day = is_string( $day ) ? substr( $day, 0, 2 ) : '';
		if ( '' !== $day ) {
			$dayNum = max( 1, min( 31, (int) $day ) );
			$day    = str_pad( (string) $dayNum, 2, '0', STR_PAD_LEFT );
		}

		$year = preg_replace( '/\D+/', '', (string) ( $settings['releaseYear'] ?? '' ) );
		$year = is_string( $year ) ? substr( $year, 0, 4 ) : '';

		$clean = array(
			'restrictRetakes'            => ! empty( $settings['restrictRetakes'] ),
			'retriesAllowed'             => absint( $settings['retriesAllowed'] ?? 0 ),
			'retriesApplicableTo'        => sanitize_key( (string) ( $settings['retriesApplicableTo'] ?? 'all' ) ),
			'questionCompletion'         => ! empty( $settings['questionCompletion'] ),
			'timeLimitEnabled'           => ! empty( $settings['timeLimitEnabled'] ),
			'timeLimitHours'             => $this->sanitizeTimePart( $settings['timeLimitHours'] ?? '00' ),
			'timeLimitMinutes'           => $this->sanitizeTimePart( $settings['timeLimitMinutes'] ?? '00' ),
			'timeLimitSeconds'           => $this->sanitizeTimePart( $settings['timeLimitSeconds'] ?? '00' ),
			'quizSavingEnabled'          => ! empty( $settings['quizSavingEnabled'] ),
			'quizSavingIntervalSeconds'  => max( 5, absint( $settings['quizSavingIntervalSeconds'] ?? 20 ) ),
			'releaseSchedule'            => $schedule,
			'releaseDaysAfterEnrollment' => absint( $settings['releaseDaysAfterEnrollment'] ?? 0 ),
			'releaseMonth'               => $month,
			'releaseDay'                 => $day,
			'releaseYear'                => $year,
			'releaseHour'                => '' === trim( (string) ( $settings['releaseHour'] ?? '' ) )
				? ''
				: $this->sanitizeTimePart( $settings['releaseHour'] ),
			'releaseMinute'              => '' === trim( (string) ( $settings['releaseMinute'] ?? '' ) )
				? ''
				: $this->sanitizeTimePart( $settings['releaseMinute'] ),
			'releaseDate'                => sanitize_text_field( (string) ( $settings['releaseDate'] ?? '' ) ),
			'externalQuiz'               => ! empty( $settings['externalQuiz'] ),
			'prerequisiteQuizId'         => absint( $settings['prerequisiteQuizId'] ?? 0 ),
			'allowedRegisteredOnly'      => ! empty( $settings['allowedRegisteredOnly'] ),
			'certificate'                => sanitize_key( (string) ( $settings['certificate'] ?? 'none' ) ),
			'materialsEnabled'           => ! empty( $settings['materialsEnabled'] ),
			'materialsContent'           => wp_kses_post( (string) ( $settings['materialsContent'] ?? '' ) ),
			'autostart'                  => ! empty( $settings['autostart'] ),
			'questionDisplay'            => sanitize_key( (string) ( $settings['questionDisplay'] ?? 'one' ) ),
			'resultsMode'                => sanitize_key( (string) ( $settings['resultsMode'] ?? 'end' ) ),
			'displayBackButton'          => ! empty( $settings['displayBackButton'] ),
			'questionOverview'           => ! empty( $settings['questionOverview'] ),
			'quizSummary'                => ! empty( $settings['quizSummary'] ),
			'skipQuestion'               => ! empty( $settings['skipQuestion'] ),
			'customOrdering'             => ! empty( $settings['customOrdering'] ),
			'sortByCategory'             => ! empty( $settings['sortByCategory'] ),
			'randomizeOrder'             => ! empty( $settings['randomizeOrder'] ),
			'randomizeMode'              => sanitize_key( (string) ( $settings['randomizeMode'] ?? 'all' ) ),
			'randomizeCount'             => absint( $settings['randomizeCount'] ?? 0 ),
			'customElements'             => ! empty( $settings['customElements'] ),
			'showPointValue'             => ! empty( $settings['showPointValue'] ),
			'showCategory'               => ! empty( $settings['showCategory'] ),
			'showPosition'               => ! empty( $settings['showPosition'] ),
			'showNumbering'              => ! empty( $settings['showNumbering'] ),
			'numberAnswers'              => ! empty( $settings['numberAnswers'] ),
			'randomizeAnswers'           => ! empty( $settings['randomizeAnswers'] ),
			'showQuizTitle'              => ! empty( $settings['showQuizTitle'] ),
			'resultMessagesEnabled'      => ! empty( $settings['resultMessagesEnabled'] ),
			'resultMessages'             => $this->sanitizeQuizResultMessages( $settings['resultMessages'] ?? array() ),
			'restartButton'              => ! empty( $settings['restartButton'] ),
			'customResults'              => ! empty( $settings['customResults'] ),
			'showAverageScore'           => ! empty( $settings['showAverageScore'] ),
			'showCategoryScore'          => ! empty( $settings['showCategoryScore'] ),
			'showOverallScore'           => ! empty( $settings['showOverallScore'] ),
			'showCorrectCount'           => ! empty( $settings['showCorrectCount'] ),
			'showTimeSpent'              => ! empty( $settings['showTimeSpent'] ),
			'customAnswerFeedback'       => ! empty( $settings['customAnswerFeedback'] ),
			'correctIncorrectMessages'   => ! empty( $settings['correctIncorrectMessages'] ),
			'correctIncorrectMarks'      => ! empty( $settings['correctIncorrectMarks'] ),
			'viewQuestionsButton'        => ! empty( $settings['viewQuestionsButton'] ),
		);

		if ( ! in_array( $clean['retriesApplicableTo'], array( 'all' ), true ) ) {
			$clean['retriesApplicableTo'] = 'all';
		}
		if ( ! in_array( $clean['certificate'], array( 'none', 'default' ), true ) ) {
			$clean['certificate'] = 'none';
		}
		if ( ! in_array( $clean['questionDisplay'], array( 'one', 'all' ), true ) ) {
			$clean['questionDisplay'] = 'one';
		}
		if ( ! in_array( $clean['resultsMode'], array( 'end', 'each' ), true ) ) {
			$clean['resultsMode'] = 'end';
		}
		if ( ! in_array( $clean['randomizeMode'], array( 'all', 'subset' ), true ) ) {
			$clean['randomizeMode'] = 'all';
		}

		return array_merge( $defaults, $clean );
	}

	/**
	 * Clean only the keys present in a partial update. Unknown keys stay for warnings.
	 *
	 * @param array<string, mixed> $settings Partial settings.
	 * @return array<string, mixed>
	 */
	public function sanitizePatch( array $settings ): array {
		$clean = $this->sanitize( array_merge( QuizSettings::defaults(), $settings ) );
		$out   = $settings;
		foreach ( QuizSettings::keys() as $key ) {
			if ( array_key_exists( $key, $settings ) ) {
				$out[ $key ] = $clean[ $key ];
			}
		}

		return $out;
	}

	/**
	 * Persist score thresholds and message HTML only.
	 *
	 * @param mixed $messages Raw messages.
	 * @return list<array{from:int,message:string}>
	 */
	private function sanitizeQuizResultMessages( mixed $messages ): array {
		if ( ! is_array( $messages ) ) {
			return array();
		}
		$out = array();
		foreach ( $messages as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$out[] = array(
				'from'    => absint( $row['from'] ?? 0 ),
				'message' => wp_kses_post( (string) ( $row['message'] ?? '' ) ),
			);
		}

		return $out;
	}

	private function sanitizeTimePart( mixed $value ): string {
		$digits = preg_replace( '/\D+/', '', (string) $value );
		if ( ! is_string( $digits ) || '' === $digits ) {
			return '00';
		}

		return str_pad( substr( $digits, 0, 2 ), 2, '0', STR_PAD_LEFT );
	}
}
