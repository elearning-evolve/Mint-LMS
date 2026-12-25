<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Rest;

use MintLMS\Http\Rest\Controller\QuizController;
use MintLMS\Infrastructure\PostType\PostTypes;
use PHPUnit\Framework\TestCase;

final class QuizSettingsControllerSaveTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['mintlms_test_post_meta']);
    }

    public function test_builder_save_keeps_the_values_recorded_before_the_shared_sanitizer(): void
    {
        $this->assertSame($this->expectedDefaults(), $this->saveThroughController(array()));
        $this->assertSame($this->expectedDirty(), $this->saveThroughController($this->dirtySettings()));
    }

    /**
     * @param array<string, mixed> $settings Incoming builder settings.
     * @return array<string, mixed>
     */
    private function saveThroughController(array $settings): array
    {
        $GLOBALS['mintlms_test_post_meta'] = array();
        $controller = (new \ReflectionClass(QuizController::class))->newInstanceWithoutConstructor();
        $save = new \ReflectionMethod(QuizController::class, 'saveQuizSettings');
        $save->setAccessible(true);
        $save->invoke($controller, 44, $settings);

        $saved = $GLOBALS['mintlms_test_post_meta'][44][PostTypes::META_QUIZ_SETTINGS] ?? null;
        $this->assertIsArray($saved);

        return $saved;
    }

    /**
     * @return array<string, mixed>
     */
    private function dirtySettings(): array
    {
        return array(
            'restrictRetakes' => '1',
            'retriesAllowed' => '-3',
            'retriesApplicableTo' => 'PASSED',
            'questionCompletion' => 'yes',
            'timeLimitEnabled' => 1,
            'timeLimitHours' => '7a',
            'timeLimitMinutes' => '',
            'timeLimitSeconds' => '123',
            'quizSavingEnabled' => 'on',
            'quizSavingIntervalSeconds' => '2',
            'releaseSchedule' => 'Specific Date',
            'releaseDaysAfterEnrollment' => '4x',
            'releaseMonth' => '13',
            'releaseDay' => '0',
            'releaseYear' => '20ab26',
            'releaseHour' => '  ',
            'releaseMinute' => '9',
            'releaseDate' => ' 2026-01-02 ',
            'externalQuiz' => '0',
            'prerequisiteQuizId' => '-8',
            'allowedRegisteredOnly' => false,
            'certificate' => 'DEFAULT',
            'materialsEnabled' => true,
            'materialsContent' => '<p>Hi</p><script>x</script>',
            'autostart' => '1',
            'questionDisplay' => 'ALL',
            'resultsMode' => 'each',
            'displayBackButton' => 0,
            'questionOverview' => 'false',
            'quizSummary' => true,
            'skipQuestion' => null,
            'customOrdering' => array(),
            'sortByCategory' => '0',
            'randomizeOrder' => 1,
            'randomizeMode' => 'subset',
            'randomizeCount' => '6',
            'customElements' => true,
            'showPointValue' => true,
            'showCategory' => true,
            'showPosition' => true,
            'showNumbering' => true,
            'numberAnswers' => true,
            'randomizeAnswers' => true,
            'showQuizTitle' => false,
            'resultMessagesEnabled' => true,
            'resultMessages' => array(
                array('from' => '-2', 'message' => '<b>Low</b>'),
                'skip',
                array('from' => 80, 'message' => 'High'),
            ),
            'restartButton' => 0,
            'customResults' => false,
            'showAverageScore' => true,
            'showCategoryScore' => true,
            'showOverallScore' => false,
            'showCorrectCount' => false,
            'showTimeSpent' => false,
            'customAnswerFeedback' => false,
            'correctIncorrectMessages' => false,
            'correctIncorrectMarks' => false,
            'viewQuestionsButton' => false,
            'unknownKeep' => 'no',
        );
    }

    /**
     * Values saved by QuizController::saveQuizSettings before the sanitizer move.
     *
     * @return array<string, mixed>
     */
    private function expectedDefaults(): array
    {
        return array(
            'restrictRetakes' => false,
            'retriesAllowed' => 0,
            'retriesApplicableTo' => 'all',
            'questionCompletion' => false,
            'timeLimitEnabled' => false,
            'timeLimitHours' => '00',
            'timeLimitMinutes' => '00',
            'timeLimitSeconds' => '00',
            'quizSavingEnabled' => false,
            'quizSavingIntervalSeconds' => 20,
            'releaseSchedule' => 'immediately',
            'releaseDaysAfterEnrollment' => 0,
            'releaseMonth' => '',
            'releaseDay' => '',
            'releaseYear' => '',
            'releaseHour' => '',
            'releaseMinute' => '',
            'releaseDate' => '',
            'externalQuiz' => false,
            'prerequisiteQuizId' => 0,
            'allowedRegisteredOnly' => false,
            'certificate' => 'none',
            'materialsEnabled' => false,
            'materialsContent' => '',
            'autostart' => false,
            'questionDisplay' => 'one',
            'resultsMode' => 'end',
            'displayBackButton' => false,
            'questionOverview' => false,
            'quizSummary' => false,
            'skipQuestion' => false,
            'customOrdering' => false,
            'sortByCategory' => false,
            'randomizeOrder' => false,
            'randomizeMode' => 'all',
            'randomizeCount' => 0,
            'customElements' => false,
            'showPointValue' => false,
            'showCategory' => false,
            'showPosition' => false,
            'showNumbering' => false,
            'numberAnswers' => false,
            'randomizeAnswers' => false,
            'showQuizTitle' => false,
            'resultMessagesEnabled' => false,
            'resultMessages' => array(),
            'restartButton' => false,
            'customResults' => false,
            'showAverageScore' => false,
            'showCategoryScore' => false,
            'showOverallScore' => false,
            'showCorrectCount' => false,
            'showTimeSpent' => false,
            'customAnswerFeedback' => false,
            'correctIncorrectMessages' => false,
            'correctIncorrectMarks' => false,
            'viewQuestionsButton' => false,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function expectedDirty(): array
    {
        return array(
            'restrictRetakes' => true,
            'retriesAllowed' => 3,
            'retriesApplicableTo' => 'all',
            'questionCompletion' => true,
            'timeLimitEnabled' => true,
            'timeLimitHours' => '07',
            'timeLimitMinutes' => '00',
            'timeLimitSeconds' => '12',
            'quizSavingEnabled' => true,
            'quizSavingIntervalSeconds' => 5,
            'releaseSchedule' => 'immediately',
            'releaseDaysAfterEnrollment' => 4,
            'releaseMonth' => '12',
            'releaseDay' => '01',
            'releaseYear' => '2026',
            'releaseHour' => '',
            'releaseMinute' => '09',
            'releaseDate' => '2026-01-02',
            'externalQuiz' => false,
            'prerequisiteQuizId' => 8,
            'allowedRegisteredOnly' => false,
            'certificate' => 'none',
            'materialsEnabled' => true,
            'materialsContent' => '<p>Hi</p><script>x</script>',
            'autostart' => true,
            'questionDisplay' => 'one',
            'resultsMode' => 'each',
            'displayBackButton' => false,
            'questionOverview' => true,
            'quizSummary' => true,
            'skipQuestion' => false,
            'customOrdering' => false,
            'sortByCategory' => false,
            'randomizeOrder' => true,
            'randomizeMode' => 'subset',
            'randomizeCount' => 6,
            'customElements' => true,
            'showPointValue' => true,
            'showCategory' => true,
            'showPosition' => true,
            'showNumbering' => true,
            'numberAnswers' => true,
            'randomizeAnswers' => true,
            'showQuizTitle' => false,
            'resultMessagesEnabled' => true,
            'resultMessages' => array(
                array('from' => 2, 'message' => '<b>Low</b>'),
                array('from' => 80, 'message' => 'High'),
            ),
            'restartButton' => false,
            'customResults' => false,
            'showAverageScore' => true,
            'showCategoryScore' => true,
            'showOverallScore' => false,
            'showCorrectCount' => false,
            'showTimeSpent' => false,
            'customAnswerFeedback' => false,
            'correctIncorrectMessages' => false,
            'correctIncorrectMarks' => false,
            'viewQuestionsButton' => false,
        );
    }
}
