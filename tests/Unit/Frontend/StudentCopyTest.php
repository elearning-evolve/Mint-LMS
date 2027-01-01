<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Frontend;

use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Frontend\StudentCopy;
use PHPUnit\Framework\TestCase;

final class StudentCopyTest extends TestCase
{
    public function test_lock_message_localizes_progression(): void
    {
        $this->assertSame(
            'Finish the previous lesson first.',
            StudentCopy::lockMessage(ForbiddenException::REASON_PROGRESSION, 'Finish the previous lesson first.')
        );
    }

    public function test_lock_message_localizes_drip_open_time(): void
    {
        $timestamp = ( new \DateTimeImmutable( '2026-01-08 17:24:00', new \DateTimeZone( 'UTC' ) ) )->getTimestamp();

        $this->assertSame(
            'Opens on January 8, 2026 at 5:24 PM',
            StudentCopy::lockMessage( ForbiddenException::REASON_DRIP, 'opens_at:' . $timestamp )
        );
    }

    public function test_lock_message_localizes_closed_course(): void
    {
        $this->assertSame(
            'You can no longer open lessons in this course.',
            StudentCopy::lockMessage( ForbiddenException::REASON_CLOSED, 'This course has closed.' )
        );
    }

    public function test_localize_content_outline_rebuilds_meta_labels(): void
    {
        $outline = array(
            array(
                'id' => 1,
                'title' => 'Section',
                'meta' => 'IGNORE ME',
                'lessons' => array(
                    array(
                        'id' => 10,
                        'title' => 'Lesson A',
                        'meta' => 'IGNORE',
                        'accessible' => true,
                        'quizzes' => array(
                            array(
                                'id' => 20,
                                'title' => 'Quiz',
                                'meta' => 'IGNORE',
                                'questions' => array(
                                    array('id' => 30, 'text' => 'Untitled question'),
                                ),
                            ),
                        ),
                    ),
                ),
            ),
        );

        $localized = StudentCopy::localizeContentOutline($outline);

        $this->assertSame('1 lesson', $localized[0]['meta']);
        $this->assertSame('1 quiz', $localized[0]['lessons'][0]['meta']);
        $this->assertSame('Quiz', $localized[0]['lessons'][0]['quizzes'][0]['title']);
        $this->assertSame('1 question', $localized[0]['lessons'][0]['quizzes'][0]['meta']);
        $this->assertSame('Untitled question', $localized[0]['lessons'][0]['quizzes'][0]['questions'][0]['text']);
    }

    public function test_localize_content_outline_keeps_draft_flags(): void
    {
        $outline = array(
            array(
                'id' => 0,
                'title' => '',
                'lessons' => array(
                    array(
                        'id' => 10,
                        'title' => 'Draft lesson',
                        'accessible' => true,
                        'isDraft' => true,
                        'quizzes' => array(
                            array(
                                'id' => 20,
                                'title' => 'Draft quiz',
                                'isDraft' => true,
                                'questions' => array(),
                            ),
                        ),
                    ),
                ),
            ),
        );

        $localized = StudentCopy::localizeContentOutline($outline);

        $this->assertTrue($localized[0]['lessons'][0]['isDraft']);
        $this->assertTrue($localized[0]['lessons'][0]['quizzes'][0]['isDraft']);
    }

    public function test_localize_content_outline_keeps_preview_flag(): void
    {
        $outline = array(
            array(
                'id' => 1,
                'title' => 'Section',
                'lessons' => array(
                    array(
                        'id' => 10,
                        'title' => 'Preview lesson',
                        'accessible' => true,
                        'isPreview' => true,
                        'quizzes' => array(),
                    ),
                ),
            ),
        );

        $localized = StudentCopy::localizeContentOutline($outline);

        $this->assertTrue($localized[0]['lessons'][0]['isPreview']);
    }

    public function test_localize_content_outline_uses_question_count_without_bodies(): void
    {
        $outline = array(
            array(
                'id' => 1,
                'title' => 'Section',
                'lessons' => array(
                    array(
                        'id' => 10,
                        'title' => 'Lesson A',
                        'accessible' => true,
                        'quizzes' => array(
                            array(
                                'id' => 20,
                                'title' => '',
                                'questionCount' => 3,
                                'questions' => array(),
                            ),
                        ),
                    ),
                ),
            ),
        );

        $localized = StudentCopy::localizeContentOutline($outline);

        $this->assertSame('Quiz', $localized[0]['lessons'][0]['quizzes'][0]['title']);
        $this->assertSame(3, $localized[0]['lessons'][0]['quizzes'][0]['questionCount']);
        $this->assertSame('3 questions', $localized[0]['lessons'][0]['quizzes'][0]['meta']);
    }

    public function test_localize_content_outline_keeps_draft_question_count_for_editors(): void
    {
        $outline = array(
            array(
                'id' => 1,
                'title' => 'Section',
                'lessons' => array(
                    array(
                        'id' => 10,
                        'title' => 'Lesson A',
                        'accessible' => true,
                        'quizzes' => array(
                            array(
                                'id' => 20,
                                'title' => 'Quiz',
                                'isDraft' => false,
                                'questionCount' => 3,
                                'draftQuestionCount' => 2,
                                'questions' => array(),
                            ),
                        ),
                    ),
                ),
            ),
        );

        $localized = StudentCopy::localizeContentOutline($outline);

        $this->assertFalse($localized[0]['lessons'][0]['quizzes'][0]['isDraft']);
        $this->assertSame(2, $localized[0]['lessons'][0]['quizzes'][0]['draftQuestionCount']);
    }

    public function test_course_content_expand_all_defaults_to_false(): void
    {
        $this->assertFalse(StudentCopy::courseContentExpandAll());
    }

    public function test_editor_draft_notice_covers_each_combination(): void
    {
        $plural = ' Students will see them after you publish them.';
        $single = ' Students will see it after you publish it.';

        $this->assertSame('1 draft lesson.' . $single, StudentCopy::editorDraftNotice(1, 0, 0));
        $this->assertSame('2 draft lessons.' . $plural, StudentCopy::editorDraftNotice(2, 0, 0));
        $this->assertSame('1 draft quiz.' . $single, StudentCopy::editorDraftNotice(0, 1, 0));
        $this->assertSame('2 draft quizzes.' . $plural, StudentCopy::editorDraftNotice(0, 2, 0));
        $this->assertSame('1 draft question.' . $single, StudentCopy::editorDraftNotice(0, 0, 1));
        $this->assertSame('2 draft questions.' . $plural, StudentCopy::editorDraftNotice(0, 0, 2));
        $this->assertSame('1 draft lesson and 1 draft quiz.' . $plural, StudentCopy::editorDraftNotice(1, 1, 0));
        $this->assertSame('2 draft lessons and 3 draft quizzes.' . $plural, StudentCopy::editorDraftNotice(2, 3, 0));
        $this->assertSame('1 draft lesson and 2 draft questions.' . $plural, StudentCopy::editorDraftNotice(1, 0, 2));
        $this->assertSame('1 draft quiz and 1 draft question.' . $plural, StudentCopy::editorDraftNotice(0, 1, 1));
        $this->assertSame(
            '1 draft lesson, 1 draft quiz and 2 draft questions.' . $plural,
            StudentCopy::editorDraftNotice(1, 1, 2)
        );
        $this->assertSame('', StudentCopy::editorDraftNotice(0, 0, 0));
        $this->assertStringNotContainsString('Students will see them after you publish them.', StudentCopy::editorDraftNotice(0, 0, 0));
        $this->assertStringNotContainsString('Students will see it after you publish it.', StudentCopy::editorDraftNotice(0, 0, 0));
    }
}
