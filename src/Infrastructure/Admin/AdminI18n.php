<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Strings for Alpine/JS admin UI (wp_localize_script → mintLmsAdmin.i18n).
 */
final class AdminI18n {

	/**
	 * @return array<string, string>
	 */
	public static function strings(): array {
		return array(
			// Common.
			'untitledCourse'                => __( 'Untitled course', 'mint-lms' ),
			'untitledCourseAlt'             => __( 'Untitled Course', 'mint-lms' ),
			'untitledLesson'                => __( 'Untitled lesson', 'mint-lms' ),
			'untitledLessonGroup'           => __( 'Untitled lesson group', 'mint-lms' ),
			'ungroupedLessons'              => __( 'Ungrouped lessons', 'mint-lms' ),
			'viewLessons'                   => __( 'View lessons', 'mint-lms' ),
			'clearUngroupedFilter'          => __( 'Clear ungrouped lessons filter', 'mint-lms' ),
			'lessonsOverviewCopy'           => __( 'Every lesson in this course, with or without a lesson group.', 'mint-lms' ),
			'thisLessonOnly'                => __( 'Showing only the lesson you opened.', 'mint-lms' ),
			'lessonsStatCourseDesc'         => __( 'All lessons in this course, in a group or not', 'mint-lms' ),
			'lessonsStatLessonDesc'         => __( 'The lesson you opened', 'mint-lms' ),
			'courseShellBuilder'            => __( 'Course builder', 'mint-lms' ),
			'courseShellSettings'           => __( 'Course settings', 'mint-lms' ),
			'courseShellHierarchy'          => __( 'Course hierarchy', 'mint-lms' ),
			// translators: %s: course title.
			'courseShellBuildSubtitle'      => __( 'Build lessons, quizzes and questions for %s.', 'mint-lms' ),
			// translators: %s: course title.
			'courseShellSettingsSubtitle'   => __( 'Set how students join, what they see and how they move through %s.', 'mint-lms' ),
			// translators: %s: course title.
			'courseShellHierarchySubtitle'  => __( 'Browse and reorder every lesson group, lesson, quiz and question in %s.', 'mint-lms' ),
			'thisCourse'                    => __( 'this course', 'mint-lms' ),
			'lessonShellBuilder'            => __( 'Lesson builder', 'mint-lms' ),
			'lessonShellSettings'           => __( 'Lesson settings', 'mint-lms' ),
			// translators: %s: lesson title.
			'lessonShellBuildSubtitle'      => __( 'Build the lesson, quiz and questions for %s.', 'mint-lms' ),
			// translators: %s: lesson title.
			'lessonShellSettingsSubtitle'   => __( 'Control what students see and when they can open %s.', 'mint-lms' ),
			'thisLesson'                    => __( 'this lesson', 'mint-lms' ),
			'quizShellBuilder'              => __( 'Quiz builder', 'mint-lms' ),
			'quizShellSettings'             => __( 'Quiz settings', 'mint-lms' ),
			// translators: %s: quiz title.
			'quizShellBuildSubtitle'        => __( 'Build the quiz and questions for %s.', 'mint-lms' ),
			// translators: %s: quiz title.
			'quizShellSettingsSubtitle'     => __( 'Set access, progression and results for %s.', 'mint-lms' ),
			'thisQuiz'                      => __( 'this quiz', 'mint-lms' ),
			'ungroupedLessonsCopy'          => __( 'Lessons that are not in a lesson group.', 'mint-lms' ),
			'viewTheseLessons'              => __( 'View these lessons', 'mint-lms' ),
			'untitledQuiz'                  => __( 'Untitled quiz', 'mint-lms' ),
			'untitledQuestion'              => __( 'Untitled question', 'mint-lms' ),
			'untitled'                      => __( 'Untitled', 'mint-lms' ),
			'backToCourse'                  => __( 'Back to course', 'mint-lms' ),
			'backToCourses'                 => __( 'Back to courses', 'mint-lms' ),
			'backToQuestions'               => __( 'Back to questions', 'mint-lms' ),
			'backToQuizzes'                 => __( 'Back to quizzes', 'mint-lms' ),
			'backToLessons'                 => __( 'Back to lessons', 'mint-lms' ),
			'contents'                      => __( 'Contents', 'mint-lms' ),
			'course'                        => __( 'Course', 'mint-lms' ),
			'lesson'                        => __( 'Lesson', 'mint-lms' ),
			'quiz'                          => __( 'Quiz', 'mint-lms' ),
			'question'                      => __( 'Question', 'mint-lms' ),
			'newQuiz'                       => __( 'New Quiz', 'mint-lms' ),
			'newQuestion'                   => __( 'New Question', 'mint-lms' ),
			'newLesson'                     => __( 'New Lesson', 'mint-lms' ),
			'loadingLesson'                 => __( 'Loading lesson…', 'mint-lms' ),
			'loadingQuiz'                   => __( 'Loading quiz…', 'mint-lms' ),
			'loadingQuestion'               => __( 'Loading question…', 'mint-lms' ),
			'loadingCourse'                 => __( 'Loading course…', 'mint-lms' ),
			'newLessonGroup'                => __( 'New Lesson Group', 'mint-lms' ),
			'save'                          => __( 'Save', 'mint-lms' ),
			'saving'                        => __( 'Saving…', 'mint-lms' ),
			'adding'                        => __( 'Adding…', 'mint-lms' ),
			'addToQuiz'                     => __( 'Add to quiz', 'mint-lms' ),
			'addToLesson'                   => __( 'Add to lesson', 'mint-lms' ),
			'addToCourse'                   => __( 'Add to course', 'mint-lms' ),
			'addToLessonGroup'              => __( 'Add to lesson group', 'mint-lms' ),
			'noContentYet'                  => __( 'No content yet', 'mint-lms' ),
			'noLessonGroup'                 => __( 'No lesson group', 'mint-lms' ),
			'notInCourse'                   => __( 'Not in a course', 'mint-lms' ),
			'lessonsTipCourse'              => __( 'Lessons hold the teaching content. Put a lesson in a lesson group, or leave it ungrouped.', 'mint-lms' ),
			'lessonsTipStandalone'          => __( 'Lessons hold the teaching content. Add this lesson to a course when it is ready.', 'mint-lms' ),
			'removeHintLesson'              => __( 'It stays in your Lessons library. You can add it to a course later.', 'mint-lms' ),
			'removeHintQuiz'                => __( 'It stays in your Quizzes library. You can add it to a lesson later.', 'mint-lms' ),
			'removeHintQuestion'            => __( 'It stays in your Questions library. You can add it to a quiz later.', 'mint-lms' ),
			'removeHintCourse'              => __( 'The lesson stays in your Lessons library.', 'mint-lms' ),
			'removeHintSection'             => __( 'It stays in the course. You can attach it to another group later.', 'mint-lms' ),
			'removeHintLater'               => __( 'You can attach it again later.', 'mint-lms' ),
			'notAttachedToLesson'           => __( 'Not attached to a lesson', 'mint-lms' ),
			'notAttachedToQuiz'             => __( 'Not attached to a quiz', 'mint-lms' ),
			'none'                          => __( 'None', 'mint-lms' ),
			'noAttachment'                  => __( 'No attachment', 'mint-lms' ),
			'enterATitle'                   => __( 'Enter a title', 'mint-lms' ),
			'questionTitle'                 => __( 'Question title', 'mint-lms' ),
			'quizTitle'                     => __( 'Quiz title', 'mint-lms' ),
			'option'                        => __( 'Option', 'mint-lms' ),
			'writeYourQuestion'             => __( 'Write your question…', 'mint-lms' ),
			'questionPrompt'                => __( 'Question prompt…', 'mint-lms' ),
			'saveQuestion'                  => __( 'Save question', 'mint-lms' ),
			'searchLessonGroups'            => __( 'Search lesson groups…', 'mint-lms' ),
			'searchLessons'                 => __( 'Search lessons…', 'mint-lms' ),
			'searchQuizzes'                 => __( 'Search quizzes…', 'mint-lms' ),
			'searchQuestions'               => __( 'Search questions…', 'mint-lms' ),
			'everyQuizInLibrary'            => __( 'Every quiz in your library.', 'mint-lms' ),
			'everyQuizInCourse'             => __( 'Every quiz in this course, across all lessons.', 'mint-lms' ),
			'quizzesOnThisLesson'           => __( 'Quizzes on this lesson.', 'mint-lms' ),
			'thisQuizOnly'                  => __( 'Showing only the quiz you opened.', 'mint-lms' ),
			'thisQuizQuestionsOnly'         => __( 'Questions in this quiz only.', 'mint-lms' ),
			'everyQuestionInLibrary'        => __( 'Every question in your library.', 'mint-lms' ),
			'everyQuestionInCourse'         => __( 'Every question in this course, across all quizzes.', 'mint-lms' ),
			'questionsInLessonQuizzes'      => __( 'Questions in this lesson\'s quizzes.', 'mint-lms' ),
			'selectAQuiz'                   => __( 'Select a quiz…', 'mint-lms' ),
			'selectALesson'                 => __( 'Select a lesson…', 'mint-lms' ),
			'selectALessonGroup'            => __( 'Select a lesson group…', 'mint-lms' ),
			'selectACourse'                 => __( 'Select a course…', 'mint-lms' ),
			'outOf'                         => __( 'out of', 'mint-lms' ),
			'questions'                     => __( 'questions', 'mint-lms' ),

			// Course settings.
			'updateProduct'                 => __( 'Update product', 'mint-lms' ),
			'createProduct'                 => __( 'Create product', 'mint-lms' ),
			'paginationOn'                  => __( 'Lesson lists are split into pages', 'mint-lms' ),
			'paginationOff'                 => __( 'Show everything on one page', 'mint-lms' ),
			'accessEndsAfterDays'           => __( 'Access ends after a set number of days', 'mint-lms' ),
			'accessNoTimeLimit'             => __( 'Students keep access with no time limit', 'mint-lms' ),
			'materialsPlaceholder'          => __( 'Write notes, links or downloads students should see…', 'mint-lms' ),
			'completionRedirectPh'          => __( 'Leave empty to stay on the course', 'mint-lms' ),
			'bold'                          => __( 'Bold', 'mint-lms' ),
			'italic'                        => __( 'Italic', 'mint-lms' ),
			'bulletList'                    => __( 'Bullet list', 'mint-lms' ),
			'numberedList'                  => __( 'Numbered list', 'mint-lms' ),
			'link'                          => __( 'Link', 'mint-lms' ),
			'noCertificate'                 => __( 'No certificate', 'mint-lms' ),
			'completionCertificate'         => __( 'Course completion certificate', 'mint-lms' ),

			// Course publish drafts.
			'publishCourseTitle'            => __( 'Publish course', 'mint-lms' ),
			'publishCourseOnly'             => __( 'Publish course only', 'mint-lms' ),
			'publishCourseAndDrafts'        => __( 'Publish course and all drafts', 'mint-lms' ),
			'publishDraftIntro'             => __( 'Some content is still in draft:', 'mint-lms' ),
			'publishOptions'                => __( 'Publish options', 'mint-lms' ),
			'publishOnlyChoice'             => __( 'Publish the course only', 'mint-lms' ),
			'publishOnlyHelp'               => __( 'Drafts stay hidden from students.', 'mint-lms' ),
			'publishDraftsChoice'           => __( 'Publish the course and its drafts', 'mint-lms' ),
			'publishDraftsHelp'             => __( 'Ready drafts go live too. Unfinished questions stay draft.', 'mint-lms' ),
			'publishCourseAction'           => __( 'Publish course', 'mint-lms' ),
			'publishDraftsAction'           => __( 'Publish course and drafts', 'mint-lms' ),
			'cancel'                        => __( 'Cancel', 'mint-lms' ),
			'draftLessonOne'                => sprintf(
				// translators: %d: number of draft lessons.
				_n( '%d lesson', '%d lessons', 1, 'mint-lms' ),
				1
			),
			// translators: %d: number of draft lessons.
			'draftLessonMany'               => _n( '%d lesson', '%d lessons', 2, 'mint-lms' ),
			'draftQuizOne'                  => sprintf(
				// translators: %d: number of draft quizzes.
				_n( '%d quiz', '%d quizzes', 1, 'mint-lms' ),
				1
			),
			// translators: %d: number of draft quizzes.
			'draftQuizMany'                 => _n( '%d quiz', '%d quizzes', 2, 'mint-lms' ),
			'draftQuestionOne'              => sprintf(
				// translators: %d: number of draft questions.
				_n( '%d question', '%d questions', 1, 'mint-lms' ),
				1
			),
			// translators: %d: number of draft questions.
			'draftQuestionMany'             => _n( '%d question', '%d questions', 2, 'mint-lms' ),
			'draftsStillOne'                => __( 'is still a draft. Students will not see it until it is published.', 'mint-lms' ),
			'draftsStillMany'               => __( 'are still drafts. Students will not see them until they are published.', 'mint-lms' ),
			'listAnd'                       => __( 'and', 'mint-lms' ),
			// translators: 1: published lesson count, 2: published quiz count, 3: published question count.
			'publishedDraftsSummary'        => __( 'Published %1$d lessons, %2$d quizzes and %3$d questions.', 'mint-lms' ),
			'skippedPublishItems'           => __( 'Some drafts were not published:', 'mint-lms' ),

			// Confirm dialogs.
			'resetQuizAttemptsTitle'        => __( 'Reset all attempts?', 'mint-lms' ),
			'resetQuizAttemptsBody'         => __(
				'This clears every student\'s attempt history for this quiz. Essay answers and grades for this quiz are removed too. This cannot be undone. Lessons already marked complete stay complete, and course progress from those lessons does not change. Students who have not finished the lesson must pass the quiz again.',
				'mint-lms'
			),
			'resetQuizAttemptsAction'       => __( 'Reset all attempts', 'mint-lms' ),
			'resetQuizAttemptsDone'         => __( 'All attempts reset.', 'mint-lms' ),
			'resetQuizAttemptsFailed'       => __( 'Could not reset attempts.', 'mint-lms' ),
			'deleteCourseTitle'             => __( 'Delete course permanently?', 'mint-lms' ),
			// translators: %s: course title.
			'deleteCourseBody'              => __( '%s and its lessons, quizzes, questions, student enrollments and progress will be deleted. This cannot be undone.', 'mint-lms' ),
			'deleteCourseAction'            => __( 'Delete permanently', 'mint-lms' ),
			'close'                         => __( 'Close', 'mint-lms' ),
			'enterUrlTitle'                 => __( 'Add a link', 'mint-lms' ),
			'editLinkTitle'                 => __( 'Edit link', 'mint-lms' ),
			'enterUrlLabel'                 => __( 'URL', 'mint-lms' ),
			'insertLink'                    => __( 'Insert link', 'mint-lms' ),
			'saveLink'                      => __( 'Save link', 'mint-lms' ),
			'linkActions'                   => __( 'Link actions', 'mint-lms' ),
			'openLink'                      => __( 'Open link', 'mint-lms' ),
			'copyLink'                      => __( 'Copy link', 'mint-lms' ),
			'editLink'                      => __( 'Edit link', 'mint-lms' ),
			'removeLink'                    => __( 'Remove link', 'mint-lms' ),
			'copyLinkFailed'                => __( 'Could not copy the link', 'mint-lms' ),
			'imageOnly'                     => __( 'Image only', 'mint-lms' ),
			// translators: %d: answer option number.
			'imageLabelN'                   => __( 'Image %d', 'mint-lms' ),
			'optionNeedsTextOrImage'        => __( 'Each answer option needs text or an image.', 'mint-lms' ),
			// translators: %d: answer option number.
			'optionNeedsTextOrImageN'       => __( 'Option %d needs answer text or an image.', 'mint-lms' ),
			'passPercentInvalid'            => __( 'Passing score must be a whole number from 0 to 100.', 'mint-lms' ),
			'questionTypeMultipleChoice'    => __( 'Multiple choice', 'mint-lms' ),
			'questionTypeMultipleAnswers'   => __( 'Multiple answers', 'mint-lms' ),
			'questionTypeTrueFalse'         => __( 'True/False', 'mint-lms' ),
			'questionTypeEssay'             => __( 'Essay', 'mint-lms' ),

			// Students desk and course enrollment.
			'studentsNotStarted'            => __( 'Not started', 'mint-lms' ),
			'studentsFinished'              => __( 'Finished', 'mint-lms' ),
			'studentsInProgress'            => __( 'In progress', 'mint-lms' ),
			// translators: 1: current lesson number, 2: total lessons.
			'studentsLessonOf'              => __( 'Lesson %1$d of %2$d', 'mint-lms' ),
			'studentsInvalidUser'           => __( 'Enter a valid email address or user ID.', 'mint-lms' ),
			'studentsAdded'                 => __( 'Student added to course.', 'mint-lms' ),
			'studentsAddFailed'             => __( 'Enrollment failed.', 'mint-lms' ),
			'studentsRemoved'               => __( 'Student removed.', 'mint-lms' ),
			'studentsRemoveFailed'          => __( 'Could not remove student.', 'mint-lms' ),
			'studentsRemoveTitle'           => __( 'Remove student?', 'mint-lms' ),
			// translators: 1: student name, 2: course title.
			'studentsRemoveBody'            => __( '%1$s will be removed from %2$s. Their progress in this course is removed.', 'mint-lms' ),
			'studentsRemoveAction'          => __( 'Remove student', 'mint-lms' ),
			'studentsUntitled'              => __( 'Untitled student', 'mint-lms' ),
			'studentsNoMatch'               => __( 'No users match', 'mint-lms' ),
			'studentsNoExport'              => __( 'No students to export.', 'mint-lms' ),
			'studentsCsvHeader'             => __( 'Name,Email,Progress,Joined', 'mint-lms' ),
			// translators: %d: user ID.
			'userNumber'                    => __( 'User #%d', 'mint-lms' ),
			// translators: %d: course ID.
			'courseNumber'                  => __( 'Course #%d', 'mint-lms' ),
			'studentsLoadingPeople'         => __( 'Loading people…', 'mint-lms' ),
			'studentsSearchMinChars'        => __( 'Type at least 2 characters to search.', 'mint-lms' ),
			'studentsNoMatchingPeople'      => __( 'No matching people. Try another name or email.', 'mint-lms' ),
			'studentsNoMatchingExactEmail'  => __( 'No matching students. Try another name, or type their full email address.', 'mint-lms' ),
			'studentsEnrollEmpty'           => __( 'No learners to show yet. Search by name or email to find anyone on the site.', 'mint-lms' ),
			'studentsEnrollEmptyExactEmail' => __( 'Search for a student by name, or type their full email address.', 'mint-lms' ),
			'studentsAssignFailed'          => __( 'Could not assign user.', 'mint-lms' ),
			'studentsUnassignFailed'        => __( 'Could not remove user.', 'mint-lms' ),
			'studentsEnrollCourseFailed'    => __( 'Could not enroll in course.', 'mint-lms' ),
			'studentsRemoveCourseFailed'    => __( 'Could not remove from course.', 'mint-lms' ),
			// translators: %d: quiz attempt ID.
			'essayAttempt'                  => __( 'Attempt %d', 'mint-lms' ),
			'essayAttemptFallback'          => __( 'Attempt', 'mint-lms' ),
			// translators: %s: maximum points for this question.
			'essayPointsRange'              => __( 'Enter a score from 0 to %s.', 'mint-lms' ),
			'essayGraded'                   => __( 'Essay graded', 'mint-lms' ),
			'essayGradeFailed'              => __( 'Could not grade essay.', 'mint-lms' ),
			'essayLoadFailed'               => __( 'Could not load essays.', 'mint-lms' ),
		);
	}
}
