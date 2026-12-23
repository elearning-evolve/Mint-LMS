<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Content\ContentPublishReadiness;
use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Http\Rest\ContentPublishMessages;
use PHPUnit\Framework\TestCase;

final class ContentPublishReadinessTest extends TestCase
{
    private AuthorizationInterface $authorization;

    private QuizRepositoryInterface $quizzes;

    private ContentPublishReadiness $readiness;

    protected function setUp(): void
    {
        $this->authorization = $this->createMock(AuthorizationInterface::class);
        $this->quizzes = $this->createMock(QuizRepositoryInterface::class);
        $this->readiness = new ContentPublishReadiness($this->authorization, $this->quizzes);
    }

    public function test_both_publish_paths_use_the_readiness_service(): void
    {
        $controller = (string) file_get_contents(dirname(__DIR__, 3) . '/src/Http/Rest/Controller/ContentPostListController.php');
        $course = (string) file_get_contents(dirname(__DIR__, 3) . '/src/Application/Course/CourseService.php');

        $this->assertStringContainsString('ContentPublishReadiness', $controller);
        $this->assertStringContainsString('publishReadiness->', $controller);
        $this->assertStringNotContainsString('assertQuizReadyToPublish', $controller);
        $this->assertStringNotContainsString('assertQuestionReadyToPublish', $controller);
        $this->assertStringNotContainsString('New Question', $controller);

        $this->assertStringContainsString('ContentPublishReadiness', $course);
        $this->assertStringNotContainsString('New Question', $course);
        $this->assertStringNotContainsString('Choose an answer type', $course);
        $this->assertStringNotContainsString('canEditCourse($userId, (int) $lesson', $course);
    }

    public function test_question_needs_answer_type_and_text(): void
    {
        $this->assertSame(
            ContentPublishReadiness::REASON_ANSWER_TYPE_MISSING,
            $this->readiness->questionBlockReason(['prompt' => 'Ready', 'answerTypePending' => true])
        );
        $this->assertSame(
            ContentPublishReadiness::REASON_QUESTION_TEXT_MISSING,
            $this->readiness->questionBlockReason(['prompt' => 'New Question', 'answerTypePending' => false])
        );
        $this->assertSame(
            ContentPublishReadiness::REASON_QUESTION_TEXT_MISSING,
            $this->readiness->questionBlockReason(['prompt' => '', 'answerTypePending' => false])
        );
        $this->assertNull($this->readiness->questionBlockReason(['prompt' => 'Ready', 'answerTypePending' => false]));
    }

    public function test_quiz_publish_keeps_unready_draft_questions(): void
    {
        $this->authorization->method('canEditPost')->willReturn(true);
        $this->quizzes->expects($this->once())->method('publishQuestion')->with(31)->willReturn(true);

        $result = $this->readiness->publishReadyDraftQuestions(
            2,
            [
                ['id' => 31, 'title' => 'Ready', 'prompt' => 'Ready', 'state' => 'draft', 'answerTypePending' => false],
                ['id' => 32, 'title' => 'Empty', 'prompt' => 'New Question', 'state' => 'draft', 'answerTypePending' => false],
                ['id' => 33, 'title' => 'Blank', 'prompt' => '', 'state' => 'draft', 'answerTypePending' => false],
            ]
        );

        $this->assertSame([31], $result['published']);
        $this->assertSame('question_text_missing', $result['skipped'][0]['reason']);
        $this->assertSame('question_text_missing', $result['skipped'][1]['reason']);
        $this->assertSame(32, $result['skipped'][0]['id']);
        $this->assertSame(33, $result['skipped'][1]['id']);
    }

    public function test_missing_edit_post_skips_with_cannot_publish(): void
    {
        $this->authorization->method('canEditPost')->willReturnCallback(
            static fn (int $userId, int $postId): bool => 31 !== $postId
        );
        $this->quizzes->expects($this->never())->method('publishQuestion');

        $result = $this->readiness->publishReadyDraftQuestions(
            2,
            [
                ['id' => 31, 'title' => 'Ready', 'prompt' => 'Ready', 'state' => 'draft', 'answerTypePending' => false],
            ]
        );

        $this->assertSame([], $result['published']);
        $this->assertSame('cannot_publish', $result['skipped'][0]['reason']);
        $this->assertFalse($this->readiness->canPublishItem(2, 31));
    }

    public function test_http_layer_translates_reason_codes(): void
    {
        $translated = ContentPublishMessages::translateSkipped([
            ['id' => 12, 'type' => 'lesson', 'title' => 'Lesson', 'reason' => 'cannot_publish'],
            ['id' => 32, 'type' => 'question', 'title' => 'Empty', 'reason' => 'question_text_missing'],
            ['id' => 33, 'type' => 'question', 'title' => 'Pending', 'reason' => 'answer_type_missing'],
            ['id' => 22, 'type' => 'quiz', 'title' => 'Quiz', 'reason' => 'quiz_incomplete', 'count' => 2],
        ]);

        $this->assertSame('You cannot publish this lesson.', $translated[0]['reason']);
        $this->assertSame('Write your question', $translated[1]['reason']);
        $this->assertSame('Choose an answer type first', $translated[2]['reason']);
        $this->assertSame('Choose an answer type for 2 incomplete questions before publishing.', $translated[3]['reason']);
        $this->assertArrayNotHasKey('count', $translated[3]);

        $failed = ContentPublishMessages::translateSkipped([
            ['id' => 11, 'type' => 'lesson', 'title' => 'Lesson', 'reason' => 'publish_failed'],
        ]);
        $this->assertSame('Could not publish this lesson.', $failed[0]['reason']);
    }

    public function test_http_controllers_translate_skip_reasons(): void
    {
        $course = (string) file_get_contents(dirname(__DIR__, 3) . '/src/Http/Rest/Controller/CourseController.php');
        $content = (string) file_get_contents(dirname(__DIR__, 3) . '/src/Http/Rest/Controller/ContentPostListController.php');
        $messages = (string) file_get_contents(dirname(__DIR__, 3) . '/src/Http/Rest/ContentPublishMessages.php');

        $this->assertStringContainsString('ContentPublishMessages::translateSkipped', $course);
        $this->assertStringContainsString('ContentPublishMessages::translateSkipped', $content);
        $this->assertStringContainsString("__( 'Write your question', 'mint-lms' )", $messages);
        $this->assertStringNotContainsString('__(', (string) file_get_contents(dirname(__DIR__, 3) . '/src/Application/Content/ContentPublishReadiness.php'));
        $this->assertStringNotContainsString('Write your question', (string) file_get_contents(dirname(__DIR__, 3) . '/src/Application/Course/CourseService.php'));
    }

    public function test_publish_dialog_width_rule_wins_in_built_css(): void
    {
        foreach (['assets/dist/main.css', 'assets/dist/student.css'] as $relative) {
            $css = (string) file_get_contents(dirname(__DIR__, 3) . '/' . $relative);
            $base = strpos($css, '#mint-lms-root .mint-move-confirm__dialog{');
            $publish = strpos($css, '#mint-lms-root .mint-move-confirm__dialog.mint-move-confirm__dialog--publish{max-width:560px}');

            $this->assertNotFalse($base, $relative);
            $this->assertNotFalse($publish, $relative);
            $this->assertGreaterThan($base, $publish, $relative);
        }
    }
}
