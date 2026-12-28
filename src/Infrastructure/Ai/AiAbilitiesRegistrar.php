<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Ai;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Ai\AiDraftContentService;
use MintLMS\Application\Ai\AiReadContentService;
use MintLMS\Application\Ai\AiScope;
use MintLMS\Application\AiEdit\AiEditContentService;
use MintLMS\Application\AiEdit\AiStatusContentService;
use MintLMS\Application\Exception\AiPublishedLockedException;
use MintLMS\Application\Exception\AiQuizAttemptsException;
use MintLMS\Application\Exception\AiQuizIncompleteException;
use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Application\Exception\ValidationException;
use MintLMS\Application\Quiz\QuizSettings;
use MintLMS\Infrastructure\Capability\Roles;
use MintLMS\Infrastructure\I18n\AiEditMessages;
use MintLMS\Infrastructure\Quiz\WpOptionTextSanitizer;
use MintLMS\Infrastructure\Quiz\WpQuizSettingsSanitizer;

/**
 * Registers Mint LMS Abilities for Claude Desktop / MCP Adapter.
 * Creates draft Mint CPTs and reads existing Mint content — never pages/posts.
 */
final class AiAbilitiesRegistrar {

	public const CATEGORY = 'mint-lms';

	public function __construct(
		private AiDraftContentService $drafts,
		private AiStructureDraftNormalizer $normalizer,
		private AiReadContentService $reads,
		private ?AiEditContentService $edits = null,
		private ?AiStatusContentService $status = null,
	) {
	}

	public function register(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		add_action( 'wp_abilities_api_categories_init', array( $this, 'registerCategory' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'registerAbilities' ) );
	}

	public function registerCategory(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Mint LMS', 'mint-lms' ),
				'description' => __( 'Create and edit Mint LMS drafts, and read existing courses, lessons, and quizzes.', 'mint-lms' ),
			)
		);
	}

	public function registerAbilities(): void {
		$this->registerAbility(
			'mint-lms/create-course-draft',
			__( 'Create Mint LMS course draft', 'mint-lms' ),
			__( 'Creates a draft Mint LMS course (mint-course) only. Never creates WordPress pages or posts. Use when the user asks to create a Mint LMS course.', 'mint-lms' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'title'       => array(
						'type'        => 'string',
						'description' => 'Course title',
					),
					'description' => array(
						'type'        => 'string',
						'description' => 'Course description',
					),
				),
				'required'   => array( 'title' ),
			),
			array( $this, 'executeCreateCourse' )
		);

		$this->registerAbility(
			'mint-lms/create-lesson-draft',
			__( 'Create Mint LMS lesson draft', 'mint-lms' ),
			__( 'Creates a draft Mint LMS lesson (mint-lesson). Optionally attach to a course and lesson group. Standalone when course_id is omitted. Never creates pages/posts.', 'mint-lms' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'title'       => array(
						'type'        => 'string',
						'description' => 'Lesson title',
					),
					'description' => array(
						'type'        => 'string',
						'description' => 'Lesson content/description',
					),
					'course_id'   => array(
						'type'        => 'integer',
						'description' => 'Optional Mint course ID to attach the lesson to',
					),
					'section_id'  => array(
						'type'        => 'integer',
						'description' => 'Optional lesson group (section) ID within the course',
					),
				),
				'required'   => array( 'title' ),
			),
			array( $this, 'executeCreateLesson' )
		);

		$this->registerAbility(
			'mint-lms/create-quiz-draft',
			__( 'Create Mint LMS quiz draft', 'mint-lms' ),
			__( 'Creates a draft Mint LMS quiz (mint-quiz). Pass lesson_id to attach, or omit for a standalone quiz. Optional questions array. Never creates pages/posts.', 'mint-lms' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'title'     => array(
						'type'        => 'string',
						'description' => 'Quiz title',
					),
					'lesson_id' => array(
						'type'        => 'integer',
						'description' => 'Optional Mint lesson ID',
					),
					'questions' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'type'           => array(
									'type'        => 'string',
									'description' => 'mcq is single-answer multiple choice and correct_answer must match one option. mcq_multi is multiple-answer and correct_answer is a list of matching options. true_false uses 1 to 6 statements with text and is_true; one statement is a classic True/False question, and statements may all be true or all be false. Statement text cannot be True or False. With no statements, the prompt is the single statement and correct_answer True or False or is_true sets it. essay has no options and no correct answer and keeps the builder defaults.',
								),
								'prompt'         => array( 'type' => 'string' ),
								'options'        => array(
									'type'  => 'array',
									'items' => array( 'type' => 'string' ),
								),
								'correct_answer' => array(
									'description' => 'For mcq this is the correct option text; for mcq_multi this is a list of correct option texts.',
								),
								'statements'     => array(
									'type'        => 'array',
									'description' => 'True/false statements as objects with text and is_true.',
									'items'       => array(
										'type'       => 'object',
										'properties' => array(
											'text'    => array( 'type' => 'string' ),
											'is_true' => array( 'type' => 'boolean' ),
										),
									),
								),
							),
						),
					),
				),
				'required'   => array( 'title' ),
			),
			array( $this, 'executeCreateQuiz' )
		);

		$this->registerAbility(
			'mint-lms/create-question-draft',
			__( 'Create Mint LMS question draft', 'mint-lms' ),
			__( 'Creates a draft Mint LMS question on an existing quiz. Types: mcq, mcq_multi, true_false, essay. Never creates pages/posts.', 'mint-lms' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'quiz_id'        => array(
						'type'        => 'integer',
						'description' => 'Existing Mint quiz ID',
					),
					'type'           => array(
						'type'        => 'string',
						'description' => 'mcq is single-answer multiple choice and correct_answer must match one option. mcq_multi is multiple-answer and correct_answer is a list of matching options. true_false uses 1 to 6 statements with text and is_true; one statement is a classic True/False question, and statements may all be true or all be false. Statement text cannot be True or False. With no statements, the prompt is the single statement and correct_answer True or False or is_true sets it. essay has no options and no correct answer and keeps the builder defaults.',
					),
					'prompt'         => array(
						'type'        => 'string',
						'description' => 'Question text',
					),
					'options'        => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					'correct_answer' => array(
						'description' => 'For mcq this is the correct option text; for mcq_multi this is a list of correct option texts.',
					),
					'statements'     => array(
						'type'        => 'array',
						'description' => 'True/false statements as objects with text and is_true.',
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'text'    => array( 'type' => 'string' ),
								'is_true' => array( 'type' => 'boolean' ),
							),
						),
					),
				),
				'required'   => array( 'quiz_id', 'prompt' ),
			),
			array( $this, 'executeCreateQuestion' )
		);

		$this->registerAbility(
			'mint-lms/create-structure-drafts',
			__( 'Create Mint LMS structure as drafts', 'mint-lms' ),
			__( 'Creates a full Mint LMS hierarchy as drafts from structured JSON (root: course, lesson, or quiz). Lessons can sit directly in a course. Lesson groups are optional and only for when the user asks for groups. Use when the user prompt describes an entire course tree or standalone lesson/quiz with nested items. Only mint-course, mint-lesson, mint-quiz, mint-question. Never creates WordPress pages, posts, or other plugin content.', 'mint-lms' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'root'   => array(
						'type'        => 'string',
						'description' => 'course, lesson, or quiz',
					),
					'course' => $this->structureCourseSchema(),
					'lesson' => $this->structureLessonSchema(),
					'quiz'   => $this->structureQuizSchema(),
				),
				'required'   => array( 'root' ),
			),
			array( $this, 'executeCreateStructure' )
		);

		$this->registerAbility(
			'mint-lms/list-courses',
			__( 'List Mint LMS courses', 'mint-lms' ),
			__( 'Lists Mint LMS courses the current user can view. Optional status (draft, published, archived), search, and pagination. Read-only.', 'mint-lms' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'page'     => array(
						'type'        => 'integer',
						'description' => 'Page number (min 1)',
					),
					'per_page' => array(
						'type'        => 'integer',
						'description' => 'Items per page (1–50)',
						'minimum'     => 1,
						'maximum'     => 50,
					),
					'status'   => array(
						'type'        => 'string',
						'description' => 'draft, published, or archived. Omit for all.',
						'enum'        => array( 'draft', 'published', 'archived' ),
					),
					'search'   => array(
						'type'        => 'string',
						'description' => 'Optional title/content search',
					),
				),
			),
			array( $this, 'executeListCourses' ),
			true
		);

		$this->registerAbility(
			'mint-lms/get-course',
			__( 'Get Mint LMS course', 'mint-lms' ),
			__( 'Returns one Mint LMS course and its lesson-group structure (lesson bodies omitted). Read-only.', 'mint-lms' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'course_id' => array(
						'type'        => 'integer',
						'description' => 'Mint course ID',
					),
				),
				'required'   => array( 'course_id' ),
			),
			array( $this, 'executeGetCourse' ),
			true
		);

		$this->registerAbility(
			'mint-lms/get-lesson',
			__( 'Get Mint LMS lesson', 'mint-lms' ),
			__( 'Returns one Mint LMS lesson including content and its quizzes. Read-only.', 'mint-lms' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'lesson_id' => array(
						'type'        => 'integer',
						'description' => 'Mint lesson ID',
					),
				),
				'required'   => array( 'lesson_id' ),
			),
			array( $this, 'executeGetLesson' ),
			true,
			false,
			array(
				'type'       => 'object',
				'properties' => array(
					'quizzes' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'id'     => array( 'type' => 'integer' ),
								'title'  => array( 'type' => 'string' ),
								'status' => array( 'type' => 'string' ),
							),
						),
					),
				),
			)
		);

		$this->registerAbility(
			'mint-lms/get-quiz',
			__( 'Get Mint LMS quiz', 'mint-lms' ),
			__( 'Returns one Mint LMS quiz as an editor sees it (including questions). Read-only.', 'mint-lms' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'quiz_id' => array(
						'type'        => 'integer',
						'description' => 'Mint quiz ID',
					),
				),
				'required'   => array( 'quiz_id' ),
			),
			array( $this, 'executeGetQuiz' ),
			true
		);

		$this->registerAbility(
			'mint-lms/search-lessons',
			__( 'Search Mint LMS lessons', 'mint-lms' ),
			__( 'Title-only search for Mint LMS lessons. Optional course_id filter. Read-only.', 'mint-lms' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'query'     => array(
						'type'        => 'string',
						'description' => 'Title search text',
					),
					'course_id' => array(
						'type'        => 'integer',
						'description' => 'Optional Mint course ID to scope results',
					),
					'limit'     => array(
						'type'        => 'integer',
						'description' => 'Max results (1–25, default 10)',
						'minimum'     => 1,
						'maximum'     => 25,
					),
				),
				'required'   => array( 'query' ),
			),
			array( $this, 'executeSearchLessons' ),
			true
		);

		$this->registerEditAbilities();
	}

	private function registerEditAbilities(): void {
		$courseSettings = array();
		foreach ( AiEditContentService::COURSE_SETTING_KEYS as $key ) {
			$courseSettings[ $key ] = array(
				'description' => 'Course setting the builder already lets an editor change.',
			);
		}

		$this->registerAbility(
			'mint-lms/update-course',
			__( 'Update Mint LMS course draft', 'mint-lms' ),
			__( 'Updates a draft Mint LMS course. Only the fields you send change. Published courses stay locked unless a site filter allows it. Never changes enrollment, price, author, or status.', 'mint-lms' ),
			array(
				'type'       => 'object',
				'properties' => array_merge(
					array(
						'course_id'   => array(
							'type'        => 'integer',
							'description' => 'Mint course ID',
						),
						'title'       => array(
							'type'        => 'string',
							'description' => 'Course title',
						),
						'description' => array(
							'type'        => 'string',
							'description' => 'Course description',
						),
					),
					$courseSettings
				),
				'required'   => array( 'course_id' ),
			),
			array( $this, 'executeUpdateCourse' )
		);

		$this->registerAbility(
			'mint-lms/update-lesson',
			__( 'Update Mint LMS lesson draft', 'mint-lms' ),
			__( 'Updates a draft Mint LMS lesson. Only the fields you send change. section_id moves the lesson into an existing lesson group. A standalone lesson joins that group\'s course. order is the position in that group, starting at 1. Does not create a lesson group. course_id is restore only.', 'mint-lms' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'lesson_id'  => array(
						'type'        => 'integer',
						'description' => 'Mint lesson ID',
					),
					'title'      => array(
						'type'        => 'string',
						'description' => 'Lesson title',
					),
					'content'    => array(
						'type'        => 'string',
						'description' => 'Lesson content',
					),
					'section_id' => array(
						'type'        => 'integer',
						'description' => 'Existing lesson group ID. Use 0 for no group. The group is not created.',
					),
					'order'      => array(
						'type'        => 'integer',
						'description' => 'Position in the lesson group, starting at 1.',
					),
					'course_id'  => array(
						'type'        => 'integer',
						'description' => 'Restore only. Use 0 to return a draft lesson the AI attached to the standalone library when it has no student progress. Any other value is refused.',
					),
				),
				'required'   => array( 'lesson_id' ),
			),
			array( $this, 'executeUpdateLesson' )
		);

		$quizSettings = array();
		foreach ( QuizSettings::keys() as $key ) {
			$quizSettings[ $key ] = array(
				'description' => 'Quiz setting the builder already exposes.',
			);
		}

		$this->registerAbility(
			'mint-lms/update-quiz',
			__( 'Update Mint LMS quiz draft', 'mint-lms' ),
			__( 'Updates a draft Mint LMS quiz. Only the fields you send change. If students have already taken the quiz, the pass percent cannot change. Never changes status.', 'mint-lms' ),
			array(
				'type'       => 'object',
				'properties' => array_merge(
					array(
						'quiz_id'      => array(
							'type'        => 'integer',
							'description' => 'Mint quiz ID',
						),
						'title'        => array(
							'type'        => 'string',
							'description' => 'Quiz title',
						),
						'pass_percent' => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'maximum'     => 100,
							'description' => 'Pass percent. Whole number from 0 to 100.',
						),
						'settings'     => array(
							'type'        => 'object',
							'description' => 'Quiz settings the builder exposes. Only sent keys change.',
						),
					),
					$quizSettings
				),
				'required'   => array( 'quiz_id' ),
			),
			array( $this, 'executeUpdateQuiz' )
		);

		$this->registerAbility(
			'mint-lms/update-question',
			__( 'Update Mint LMS question draft', 'mint-lms' ),
			__( 'Updates a draft Mint LMS question. option_media is accepted only to restore previous option images, aligned to the given options. If students have already taken the quiz, only the prompt can change.', 'mint-lms' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'quiz_id'        => array(
						'type'        => 'integer',
						'description' => 'Mint quiz ID',
					),
					'question_id'    => array(
						'type'        => 'integer',
						'description' => 'Mint question ID',
					),
					'prompt'         => array(
						'type'        => 'string',
						'description' => 'Question prompt',
					),
					'type'           => array(
						'type'        => 'string',
						'description' => 'mcq, mcq_multi, true_false, or essay',
					),
					'options'        => array(
						'type'        => 'array',
						'description' => 'Answer options as plain text',
						'items'       => array( 'type' => 'string' ),
					),
					'correct_answer' => array(
						'description' => 'Correct answer text, or a list for multiple answers',
					),
					'statements'     => array(
						'type'        => 'array',
						'description' => 'True/false statements with text and is_true',
					),
					'points'         => array(
						'type'        => 'integer',
						'description' => 'Question points',
					),
					'option_media'   => array(
						'type'        => 'array',
						'description' => 'Restore only. Attachment IDs aligned to the given options. Use the before values from the change hook. Null means that option has no image.',
						'items'       => array( 'type' => array( 'integer', 'null' ) ),
					),
				),
				'required'   => array( 'quiz_id', 'question_id' ),
			),
			array( $this, 'executeUpdateQuestion' )
		);

		$this->registerAbility(
			'mint-lms/add-lesson-group',
			__( 'Add Mint LMS lesson group', 'mint-lms' ),
			__( 'Creates a lesson group only when asked. Does not create a group as a side effect of another change.', 'mint-lms' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'course_id' => array(
						'type'        => 'integer',
						'description' => 'Mint course ID',
					),
					'title'     => array(
						'type'        => 'string',
						'description' => 'Lesson group title',
					),
				),
				'required'   => array( 'course_id', 'title' ),
			),
			array( $this, 'executeAddLessonGroup' ),
			false,
			false,
			$this->lessonGroupOutputSchema()
		);

		$this->registerAbility(
			'mint-lms/update-lesson-group',
			__( 'Update Mint LMS lesson group', 'mint-lms' ),
			__( 'Renames an existing lesson group. Does not create a group.', 'mint-lms' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'section_id' => array(
						'type'        => 'integer',
						'description' => 'Lesson group ID',
					),
					'title'      => array(
						'type'        => 'string',
						'description' => 'Lesson group title',
					),
				),
				'required'   => array( 'section_id' ),
			),
			array( $this, 'executeUpdateLessonGroup' ),
			false,
			false,
			$this->lessonGroupOutputSchema()
		);

		$this->registerStatusAbilities();
	}

	private function registerStatusAbilities(): void {
		$status_input = array(
			'type'       => 'object',
			'properties' => array(
				'object_type' => array(
					'type'        => 'string',
					'description' => 'course, lesson, quiz, or question',
					'enum'        => array( 'course', 'lesson', 'quiz', 'question' ),
				),
				'id'          => array(
					'type'        => 'integer',
					'description' => 'Mint item ID',
				),
			),
			'required'   => array( 'object_type', 'id' ),
		);

		$trash_input                              = $status_input;
		$trash_input['properties']['object_type'] = array(
			'type'        => 'string',
			'description' => 'course, lesson, quiz, question, or lesson_group',
			'enum'        => array( 'course', 'lesson', 'quiz', 'question', 'lesson_group' ),
		);

		$publish_input                                 = $status_input;
		$publish_input['properties']['include_drafts'] = array(
			'type'        => 'boolean',
			'description' => 'For a course only. Also publish ready draft lessons, quizzes, and questions. Default false.',
			'default'     => false,
		);

		$this->registerAbility(
			'mint-lms/publish-content',
			__( 'Publish Mint LMS content', 'mint-lms' ),
			__( 'Publishes a Mint LMS course, lesson, quiz, or question. This runs only after a person approves the change.', 'mint-lms' ),
			$publish_input,
			array( $this, 'executePublishContent' )
		);
		$this->registerAbility(
			'mint-lms/unpublish-content',
			__( 'Unpublish Mint LMS content', 'mint-lms' ),
			__( 'Sets a published Mint LMS course, lesson, quiz, or question back to draft. A course unpublish does not change its lessons, quizzes, or questions. This runs only after a person approves the change.', 'mint-lms' ),
			$status_input,
			array( $this, 'executeUnpublishContent' )
		);
		$this->registerAbility(
			'mint-lms/trash-content',
			__( 'Move Mint LMS content to trash', 'mint-lms' ),
			__( 'Moves a Mint LMS course, lesson, quiz, or question to trash. It does not delete the item forever. An empty lesson group is deleted, because lesson groups cannot sit in trash. A lesson group that still has lessons is refused. This runs only after a person approves the change.', 'mint-lms' ),
			$trash_input,
			array( $this, 'executeTrashContent' ),
			false,
			true
		);
		$this->registerAbility(
			'mint-lms/restore-content',
			__( 'Restore Mint LMS content', 'mint-lms' ),
			__( 'Restores a trashed Mint LMS course, lesson, quiz, or question as a draft. This runs only after a person approves the change.', 'mint-lms' ),
			$status_input,
			array( $this, 'executeRestoreContent' )
		);
	}

	/**
	 * @param array<string, mixed> $input_schema
	 * @param callable             $execute
	 */
	private function registerAbility(
		string $name,
		string $label,
		string $description,
		array $input_schema,
		callable $execute,
		bool $is_readonly = false,
		bool $is_destructive = false,
		array $output_schema = array()
	): void {
		wp_register_ability(
			$name,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				'input_schema'        => $input_schema,
				'output_schema'       => array() === $output_schema ? array( 'type' => 'object' ) : $output_schema,
				'execute_callback'    => $execute,
				'permission_callback' => array( $this, 'canManageMintContent' ),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'    => $is_readonly,
						'destructive' => $is_destructive,
						'idempotent'  => $is_readonly,
					),
				),
			)
		);
	}

	/**
	 * @param mixed $input
	 */
	public function canManageMintContent( $input = null ): bool {
		return current_user_can( Roles::CAP_EDIT ) || current_user_can( 'manage_options' );
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeCreateCourse( $input = null ) {
		$input = is_array( $input ) ? $input : array();

		return $this->runCreate(
			'mint-lms/create-course-draft',
			'course',
			$input,
			function () use ( $input ) {
				$result = $this->drafts->createCourseDraft(
					(string) ( $input['title'] ?? '' ),
					(string) ( $input['description'] ?? '' ),
					get_current_user_id()
				);

				return $this->withEditUrl( $result );
			}
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeCreateLesson( $input = null ) {
		$input = is_array( $input ) ? $input : array();

		return $this->runCreate(
			'mint-lms/create-lesson-draft',
			'lesson',
			$input,
			function () use ( $input ) {
				$courseId  = isset( $input['course_id'] ) ? (int) $input['course_id'] : null;
				$sectionId = isset( $input['section_id'] ) ? (int) $input['section_id'] : null;
				$result    = $this->drafts->createLessonDraft(
					(string) ( $input['title'] ?? '' ),
					(string) ( $input['description'] ?? '' ),
					get_current_user_id(),
					$courseId,
					$sectionId
				);

				return $this->withEditUrl( $result );
			}
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeCreateQuiz( $input = null ) {
		$input = is_array( $input ) ? $input : array();

		return $this->runCreate(
			'mint-lms/create-quiz-draft',
			'quiz',
			$input,
			function () use ( $input ) {
				$lessonId  = isset( $input['lesson_id'] ) ? (int) $input['lesson_id'] : null;
				$questions = isset( $input['questions'] ) && is_array( $input['questions'] ) ? $this->plainCreateQuestions( $input['questions'] ) : null;
				$result    = $this->drafts->createQuizDraft(
					(string) ( $input['title'] ?? '' ),
					get_current_user_id(),
					$lessonId,
					$questions
				);

				return $this->withEditUrl( $result );
			}
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeCreateQuestion( $input = null ) {
		$input = is_array( $input ) ? $input : array();

		return $this->runCreate(
			'mint-lms/create-question-draft',
			'question',
			$input,
			function () use ( $input ) {
				$sanitizer = new WpOptionTextSanitizer();
				$options   = array();
				if ( isset( $input['options'] ) && is_array( $input['options'] ) ) {
					foreach ( $input['options'] as $option ) {
						$options[] = $sanitizer->sanitize( (string) $option );
					}
				}

				$statements = isset( $input['statements'] ) && is_array( $input['statements'] ) ? $input['statements'] : array();
				foreach ( $statements as $statementIndex => $statement ) {
					if ( is_array( $statement ) ) {
						$statements[ $statementIndex ]['text'] = $sanitizer->sanitize( (string) ( $statement['text'] ?? '' ) );
					}
				}
				$correct = $input['correct_answer'] ?? '';
				if ( is_array( $correct ) ) {
					$correct = array_map(
						static fn( mixed $answer ): string => $sanitizer->sanitize( (string) $answer ),
						$correct
					);
				} else {
					$correct = $sanitizer->sanitize( (string) $correct );
				}

				$result = $this->drafts->createQuestionDraft(
					(int) ( $input['quiz_id'] ?? 0 ),
					(string) ( $input['type'] ?? 'mcq' ),
					(string) ( $input['prompt'] ?? '' ),
					$options,
					$correct,
					get_current_user_id(),
					$statements
				);

				if ( $result['id'] > 0 ) {
					$edit               = get_edit_post_link( $result['id'], 'raw' );
					$result['edit_url'] = is_string( $edit ) ? $edit : '';
				}

				return $result;
			}
		);
	}

	/**
	 * Nested schema for a course structure draft.
	 *
	 * @return array<string, mixed>
	 */
	private function structureCourseSchema(): array {
		return array(
			'type'        => 'object',
			'description' => 'A Mint LMS course. Put lessons in lessons when they belong directly to the course. Lesson groups are optional. Include lesson_groups only when the user asks for groups. If both are present, ungrouped lessons come first, then groups, keeping input order.',
			'properties'  => array(
				'title'         => array(
					'type'        => 'string',
					'description' => 'Course title',
				),
				'description'   => array(
					'type'        => 'string',
					'description' => 'Course description',
				),
				'lessons'       => array(
					'type'        => 'array',
					'description' => 'Lessons that sit directly in the course with no lesson group.',
					'items'       => $this->structureLessonSchema(),
				),
				'lesson_groups' => array(
					'type'        => 'array',
					'description' => 'Optional. Include lesson groups only when the user asks for groups.',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'title'   => array(
								'type'        => 'string',
								'description' => 'Lesson group title. Required when a group is included.',
							),
							'lessons' => array(
								'type'        => 'array',
								'description' => 'Lessons inside this group.',
								'items'       => $this->structureLessonSchema(),
							),
						),
					),
				),
			),
		);
	}

	/**
	 * Nested schema for a lesson structure draft.
	 *
	 * @return array<string, mixed>
	 */
	private function structureLessonSchema(): array {
		return array(
			'type'        => 'object',
			'description' => 'A Mint LMS lesson. Quizzes are optional.',
			'properties'  => array(
				'title'       => array(
					'type'        => 'string',
					'description' => 'Lesson title',
				),
				'description' => array(
					'type'        => 'string',
					'description' => 'Lesson description',
				),
				'quizzes'     => array(
					'type'        => 'array',
					'description' => 'Quizzes on this lesson.',
					'items'       => $this->structureQuizSchema(),
				),
			),
		);
	}

	/**
	 * Nested schema for a quiz structure draft, including documented question fields.
	 *
	 * @return array<string, mixed>
	 */
	private function structureQuizSchema(): array {
		return array(
			'type'        => 'object',
			'description' => 'A Mint LMS quiz. mcq is single-answer multiple choice and correct_answer must match one option. mcq_multi is multiple-answer and correct_answer is a list of matching options. true_false uses 1 to 6 statements with text and is_true; one statement is a classic True/False question, and statements may all be true or all be false. Statement text cannot be True or False. With no statements, the prompt is the single statement and correct_answer True or False or is_true sets it. essay has no options and no correct answer and keeps the builder defaults.',
			'properties'  => array(
				'title'       => array(
					'type'        => 'string',
					'description' => 'Quiz title',
				),
				'description' => array(
					'type'        => 'string',
					'description' => 'Quiz description',
				),
				'questions'   => array(
					'type'        => 'array',
					'description' => 'Quiz questions.',
					'items'       => $this->structureQuestionSchema(),
				),
			),
		);
	}

	/**
	 * Nested schema for one quiz question.
	 *
	 * @return array<string, mixed>
	 */
	private function structureQuestionSchema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'type'           => array(
					'type'        => 'string',
					'description' => 'mcq, mcq_multi, true_false, or essay.',
				),
				'prompt'         => array(
					'type'        => 'string',
					'description' => 'Question text',
				),
				'options'        => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'correct_answer' => array(
					'description' => 'For mcq this is the correct option text; for mcq_multi this is a list of correct option texts.',
				),
				'statements'     => array(
					'type'        => 'array',
					'description' => 'True/false statements as objects with text and is_true.',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'text'    => array( 'type' => 'string' ),
							'is_true' => array( 'type' => 'boolean' ),
						),
					),
				),
			),
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeCreateStructure( $input = null ) {
		$input = is_array( $input ) ? $input : array();

		$root = sanitize_key( (string) ( $input['root'] ?? '' ) );

		return $this->runCreate(
			'mint-lms/create-structure-drafts',
			'' !== $root ? $root : 'course',
			$input,
			function () use ( $input ) {
				// Reject any attempt to target non-Mint types in the payload.
				$normalized = $this->normalizer->normalize( $input );
				$created    = $this->drafts->createFromStructure( $normalized, get_current_user_id() );

				return array_merge(
					$created,
					array(
						'persisted' => true,
						'status'    => 'draft',
						'scope'     => 'mintlms_only',
						'note'      => __( 'Draft Mint LMS content created. WordPress pages/posts were not touched.', 'mint-lms' ),
						'warnings'  => $this->normalizer->ignoredWarnings( $input ),
					)
				);
			}
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeListCourses( $input = null ) {
		$input = is_array( $input ) ? $input : array();

		return $this->run(
			function () use ( $input ) {
				return $this->reads->listCourses(
					get_current_user_id(),
					(int) ( $input['page'] ?? 1 ),
					(int) ( $input['per_page'] ?? 20 ),
					(string) ( $input['status'] ?? '' ),
					(string) ( $input['search'] ?? '' )
				);
			},
			__( 'Could not list Mint LMS courses.', 'mint-lms' )
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeGetCourse( $input = null ) {
		$input = is_array( $input ) ? $input : array();

		return $this->run(
			function () use ( $input ) {
				$result       = $this->reads->getCourse( (int) ( $input['course_id'] ?? 0 ), get_current_user_id() );
				$result['id'] = (int) ( $result['course']['id'] ?? 0 );

				return $this->withEditUrl( $result );
			},
			__( 'Could not load Mint LMS course.', 'mint-lms' )
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeGetLesson( $input = null ) {
		$input = is_array( $input ) ? $input : array();

		return $this->run(
			function () use ( $input ) {
				$result = $this->reads->getLesson( (int) ( $input['lesson_id'] ?? 0 ), get_current_user_id() );

				return $this->withEditUrl( $result );
			},
			__( 'Could not load Mint LMS lesson.', 'mint-lms' )
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeGetQuiz( $input = null ) {
		$input = is_array( $input ) ? $input : array();

		return $this->run(
			function () use ( $input ) {
				$result = $this->reads->getQuiz( (int) ( $input['quiz_id'] ?? 0 ), get_current_user_id() );

				return $this->withEditUrl( $result );
			},
			__( 'Could not load Mint LMS quiz.', 'mint-lms' )
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeSearchLessons( $input = null ) {
		$input = is_array( $input ) ? $input : array();

		return $this->run(
			function () use ( $input ) {
				$query = sanitize_text_field( (string) ( $input['query'] ?? '' ) );
				$query = trim( $query );

				$courseId = null;
				if ( isset( $input['course_id'] ) && '' !== $input['course_id'] && null !== $input['course_id'] ) {
					$courseId = (int) $input['course_id'];
				}

				$limit   = isset( $input['limit'] ) ? (int) $input['limit'] : 10;
				$results = $this->reads->searchLessons( get_current_user_id(), $query, $courseId, $limit );

				$items = array();
				foreach ( $results as $item ) {
					$id = (int) ( $item['id'] ?? 0 );
					if ( $id > 0 ) {
						$edit             = get_edit_post_link( $id, 'raw' );
						$item['edit_url'] = is_string( $edit ) ? $edit : '';
					} else {
						$item['edit_url'] = '';
					}
					$items[] = $item;
				}

				return array(
					'items' => $items,
					'scope' => 'mintlms_only',
				);
			},
			__( 'Could not search Mint LMS lessons.', 'mint-lms' )
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeUpdateCourse( $input = null ) {
		return $this->runUpdate( 'mint-lms/update-course', 'course', is_array( $input ) ? $input : array(), 'course_id' );
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeUpdateLesson( $input = null ) {
		return $this->runUpdate( 'mint-lms/update-lesson', 'lesson', is_array( $input ) ? $input : array(), 'lesson_id' );
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeUpdateQuiz( $input = null ) {
		$input     = is_array( $input ) ? $input : array();
		$sanitizer = new WpQuizSettingsSanitizer();
		if ( isset( $input['settings'] ) && is_array( $input['settings'] ) ) {
			$input['settings'] = $sanitizer->sanitizePatch( $input['settings'] );
		}
		$top = array();
		foreach ( QuizSettings::keys() as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$top[ $key ] = $input[ $key ];
			}
		}
		if ( array() !== $top ) {
			$clean = $sanitizer->sanitizePatch( $top );
			foreach ( $clean as $key => $value ) {
				$input[ $key ] = $value;
			}
		}

		return $this->runUpdate( 'mint-lms/update-quiz', 'quiz', $input, 'quiz_id' );
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeUpdateQuestion( $input = null ) {
		$input     = is_array( $input ) ? $input : array();
		$sanitizer = new WpOptionTextSanitizer();
		if ( isset( $input['options'] ) && is_array( $input['options'] ) ) {
			$options = array();
			foreach ( $input['options'] as $option ) {
				$options[] = $sanitizer->sanitize( (string) $option );
			}
			$input['options'] = $options;
		}
		if ( isset( $input['statements'] ) && is_array( $input['statements'] ) ) {
			foreach ( $input['statements'] as $index => $statement ) {
				if ( is_array( $statement ) ) {
					$input['statements'][ $index ]['text'] = $sanitizer->sanitize( (string) ( $statement['text'] ?? '' ) );
				}
			}
		}
		if ( isset( $input['correct_answer'] ) && is_array( $input['correct_answer'] ) ) {
			$answers = array();
			foreach ( $input['correct_answer'] as $answer ) {
				$answers[] = $sanitizer->sanitize( (string) $answer );
			}
			$input['correct_answer'] = $answers;
		} elseif ( isset( $input['correct_answer'] ) ) {
			$input['correct_answer'] = $sanitizer->sanitize( (string) $input['correct_answer'] );
		}
		if ( isset( $input['prompt'] ) ) {
			$input['prompt'] = sanitize_textarea_field( (string) $input['prompt'] );
		}
		if ( array_key_exists( 'option_media', $input ) ) {
			$input['option_media'] = $this->sanitizeOptionMedia( $input['option_media'] );
		}

		return $this->runUpdate( 'mint-lms/update-question', 'question', $input, 'question_id' );
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeAddLessonGroup( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		if ( isset( $input['title'] ) ) {
			$input['title'] = sanitize_text_field( (string) $input['title'] );
		}

		return $this->runCreate(
			'mint-lms/add-lesson-group',
			'lesson-group',
			$input,
			function () use ( $input ) {
				$allow  = $this->publishedEditAllowed( 'course', (int) ( $input['course_id'] ?? 0 ), 'mint-lms/add-lesson-group' );
				$result = $this->requireEdits()->addLessonGroup( $input, get_current_user_id(), $allow );

				return $this->publicLessonGroupResult( $result );
			}
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeUpdateLessonGroup( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		if ( isset( $input['title'] ) ) {
			$input['title'] = sanitize_text_field( (string) $input['title'] );
		}

		return $this->runUpdate( 'mint-lms/update-lesson-group', 'lesson-group', $input, 'section_id' );
	}

	/**
	 * @param array<string, mixed>              $fields
	 * @param callable(): array<string, mixed> $save
	 * @return array<string, mixed>|\WP_Error
	 */
	private function runCreate( string $ability, string $objectType, array $fields, callable $save ) {
		return $this->run(
			function () use ( $ability, $objectType, $fields, $save ) {
				$userId  = get_current_user_id();
				$change  = array(
					'ability'     => $ability,
					'object_type' => $objectType,
					'object_id'   => 0,
					'user_id'     => $userId,
					'fields'      => $fields,
					'context'     => $this->createContext( $objectType, $fields, $userId ),
				);
				$blocked = apply_filters( 'mintlms_ai_pre_change', null, $change );
				if ( $blocked instanceof \WP_Error ) {
					return $blocked;
				}

				$result = $save();
				if ( $result instanceof \WP_Error ) {
					return $result;
				}

				$objectId = (int) ( $result['id'] ?? 0 );
				$context  = array();
				if ( null !== $this->edits && $objectId > 0 ) {
					$context = $this->edits->contextFor( $objectType, $objectId, $userId );
				}
				if ( array() === $context ) {
					$context = $this->createContext( $objectType, array_merge( $fields, $result ), $userId );
				}

				do_action(
					'mintlms_ai_content_changed',
					array(
						'ability'     => $ability,
						'object_type' => $objectType,
						'object_id'   => $objectId,
						'user_id'     => $userId,
						'before'      => array(),
						'after'       => $this->createAfter( $result ),
						'context'     => $context,
					)
				);

				return $result;
			}
		);
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>|\WP_Error
	 */
	private function runUpdate( string $ability, string $objectType, array $input, string $idKey ) {
		return $this->run(
			function () use ( $ability, $objectType, $input, $idKey ) {
				$userId   = get_current_user_id();
				$objectId = (int) ( $input[ $idKey ] ?? 0 );
				$quizId   = (int) ( $input['quiz_id'] ?? 0 );
				$this->requireEdits()->statusFor( $objectType, $objectId, $userId, $quizId );

				$allow   = $this->publishedEditAllowed( $objectType, $objectId, $ability, $userId );
				$context = $this->requireEdits()->contextFor( $objectType, $objectId, $userId, $quizId );
				$change  = array(
					'ability'     => $ability,
					'object_type' => $objectType,
					'object_id'   => $objectId,
					'user_id'     => $userId,
					'fields'      => $input,
					'context'     => $context,
				);
				$blocked = apply_filters( 'mintlms_ai_pre_change', null, $change );
				if ( $blocked instanceof \WP_Error ) {
					return $blocked;
				}

				$result = match ( $ability ) {
					'mint-lms/update-course' => $this->requireEdits()->updateCourse( $input, $userId, $allow ),
					'mint-lms/update-lesson' => $this->requireEdits()->updateLesson( $input, $userId, $allow ),
					'mint-lms/update-quiz' => $this->requireEdits()->updateQuiz( $input, $userId, $allow ),
					'mint-lms/update-question' => $this->requireEdits()->updateQuestion( $input, $userId, $allow ),
					default => $this->requireEdits()->updateLessonGroup( $input, $userId, $allow ),
				};

				do_action(
					'mintlms_ai_content_changed',
					array(
						'ability'     => $ability,
						'object_type' => $objectType,
						'object_id'   => $objectId,
						'user_id'     => $userId,
						'before'      => is_array( $result['hook_before'] ?? null ) ? $result['hook_before'] : $result['before'],
						'after'       => is_array( $result['hook_after'] ?? null ) ? $result['hook_after'] : $result['changed'],
						'context'     => $context,
					)
				);

				if ( 'lesson-group' === $objectType ) {
					return $this->publicLessonGroupResult( $result );
				}

				return $this->publicEditResult( $result );
			},
			__( 'Could not update Mint LMS content.', 'mint-lms' )
		);
	}

	private function publishedEditAllowed( string $objectType, int $objectId, string $ability, ?int $userId = null ): bool {
		$userId = $userId ?? get_current_user_id();

		return (bool) apply_filters( 'mintlms_ai_can_edit_published', false, $ability, $objectType, $objectId, $userId );
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executePublishContent( $input = null ) {
		return $this->runStatus( 'mint-lms/publish-content', 'publish', is_array( $input ) ? $input : array() );
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeUnpublishContent( $input = null ) {
		return $this->runStatus( 'mint-lms/unpublish-content', 'unpublish', is_array( $input ) ? $input : array() );
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeTrashContent( $input = null ) {
		return $this->runStatus( 'mint-lms/trash-content', 'trash', is_array( $input ) ? $input : array() );
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function executeRestoreContent( $input = null ) {
		return $this->runStatus( 'mint-lms/restore-content', 'restore', is_array( $input ) ? $input : array() );
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function runStatus( string $ability, string $action, array $input ) {
		return $this->run(
			function () use ( $ability, $action, $input ) {
				$objectType = sanitize_key( (string) ( $input['object_type'] ?? '' ) );
				$objectId   = absint( $input['id'] ?? 0 );
				$userId     = get_current_user_id();

				if ( ! $this->statusChangeAllowed( $action, $objectType, $objectId, $userId ) ) {
					return new \WP_Error(
						'mintlms_ai_needs_approval',
						AiEditMessages::needsApproval(),
						array(
							'status' => 403,
							'code'   => 'mintlms_ai_needs_approval',
						)
					);
				}

				$before  = $this->requireStatus()->snapshot( $objectType, $objectId, $userId );
				$context = $this->statusContext( $objectType, $before );
				$change  = array(
					'ability'     => $ability,
					'object_type' => $objectType,
					'object_id'   => $objectId,
					'user_id'     => $userId,
					'fields'      => $input,
					'context'     => $context,
				);
				$blocked = apply_filters( 'mintlms_ai_pre_change', null, $change );
				if ( $blocked instanceof \WP_Error ) {
					return $blocked;
				}

				$includeDrafts = 'course' === $objectType && ! empty( $input['include_drafts'] );
				$result        = match ( $action ) {
					'publish' => $this->requireStatus()->publish( $objectType, $objectId, $userId, $includeDrafts ),
					'unpublish' => $this->requireStatus()->unpublish( $objectType, $objectId, $userId ),
					'trash' => $this->requireStatus()->trash( $objectType, $objectId, $userId ),
					default => $this->requireStatus()->restore( $objectType, $objectId, $userId ),
				};

				$after = 'trash' === $action && 'lesson_group' === $objectType
					? array()
					: $this->requireStatus()->snapshot( $objectType, $objectId, $userId );
				if ( 'publish' === $action && $includeDrafts ) {
					$after['children'] = $this->childStatusChanges( is_array( $result['changed'] ?? null ) ? $result['changed'] : array() );
				}
				if ( 'publish' === $action && 'quiz' === $objectType ) {
					$after['children'] = $this->publishedQuestionChanges( is_array( $result['changed'] ?? null ) ? $result['changed'] : array() );
				}
				if ( 'trash' === $action && isset( $result['children'] ) && is_array( $result['children'] ) ) {
					$after['children'] = $result['children'];
				}
				if ( isset( $result['skipped'] ) && is_array( $result['skipped'] ) ) {
					$result['skipped'] = AiEditMessages::skipped( $result['skipped'] );
				}
				unset( $result['changed'] );

				do_action(
					'mintlms_ai_content_changed',
					array(
						'ability'     => $ability,
						'object_type' => $objectType,
						'object_id'   => $objectId,
						'user_id'     => $userId,
						'before'      => $before,
						'after'       => $after,
						'context'     => $context,
					)
				);

				$result['scope'] = 'mintlms_only';

				return $result;
			},
			__( 'Could not change Mint LMS content.', 'mint-lms' )
		);
	}

	private function statusChangeAllowed( string $action, string $objectType, int $objectId, int $userId ): bool {
		return (bool) apply_filters( 'mintlms_ai_can_change_status', false, $action, $objectType, $objectId, $userId );
	}

	/**
	 * @param list<array{type?: string, id?: int, before_status?: string, after_status?: string}> $changed Status changes.
	 * @return list<array{type: string, id: int, before_status: string, after_status: string}>
	 */
	private function childStatusChanges( array $changed ): array {
		$children = array();
		foreach ( $changed as $row ) {
			if ( 'course' === ( $row['type'] ?? '' ) ) {
				continue;
			}
			$children[] = array(
				'type'          => (string) ( $row['type'] ?? '' ),
				'id'            => (int) ( $row['id'] ?? 0 ),
				'before_status' => (string) ( $row['before_status'] ?? '' ),
				'after_status'  => (string) ( $row['after_status'] ?? '' ),
			);
		}

		return $children;
	}

	/**
	 * Questions published with a quiz.
	 *
	 * @param list<array{type?: string, id?: int, before_status?: string, after_status?: string}> $changed Status changes.
	 * @return list<array{type: string, id: int, before_status: string, after_status: string}>
	 */
	private function publishedQuestionChanges( array $changed ): array {
		$children = array();
		foreach ( $this->childStatusChanges( $changed ) as $row ) {
			if ( 'question' === $row['type'] ) {
				$children[] = $row;
			}
		}

		return $children;
	}

	private function requireStatus(): AiStatusContentService {
		if ( null === $this->status ) {
			throw new ValidationException( 'ai_status_unavailable', array( 'ai' => 'unavailable' ) );
		}

		return $this->status;
	}

	private function requireEdits(): AiEditContentService {
		if ( null === $this->edits ) {
			throw new ValidationException( 'ai_edits_unavailable', array( 'ai' => 'unavailable' ) );
		}

		return $this->edits;
	}

	/**
	 * @param array<string, mixed> $fields Create input or result.
	 * @return array<string, int>
	 */
	private function createContext( string $objectType, array $fields, int $userId ): array {
		if ( null !== $this->edits ) {
			return $this->edits->contextFromFields( $objectType, $fields, $userId );
		}
		if ( 'lesson' === $objectType || 'lesson-group' === $objectType ) {
			$courseId = (int) ( $fields['course_id'] ?? 0 );

			return $courseId > 0 ? array( 'course_id' => $courseId ) : array();
		}
		if ( 'quiz' === $objectType ) {
			$context  = array();
			$lessonId = (int) ( $fields['lesson_id'] ?? 0 );
			$courseId = (int) ( $fields['course_id'] ?? 0 );
			if ( $lessonId > 0 ) {
				$context['lesson_id'] = $lessonId;
			}
			if ( $courseId > 0 ) {
				$context['course_id'] = $courseId;
			}

			return $context;
		}
		if ( 'question' === $objectType ) {
			$quizId = (int) ( $fields['quiz_id'] ?? 0 );

			return $quizId > 0 ? array( 'quiz_id' => $quizId ) : array();
		}

		return array();
	}

	/**
	 * @param array<string, mixed> $snapshot Status snapshot.
	 * @return array<string, int>
	 */
	private function statusContext( string $objectType, array $snapshot ): array {
		if ( 'lesson' === $objectType ) {
			return array( 'course_id' => (int) ( $snapshot['course_id'] ?? 0 ) );
		}
		if ( 'quiz' === $objectType ) {
			return array(
				'lesson_id' => (int) ( $snapshot['lesson_id'] ?? 0 ),
				'course_id' => (int) ( $snapshot['course_id'] ?? 0 ),
			);
		}
		if ( 'question' === $objectType ) {
			return array( 'quiz_id' => (int) ( $snapshot['quiz_id'] ?? 0 ) );
		}
		if ( 'lesson_group' === $objectType ) {
			return array( 'course_id' => (int) ( $snapshot['course_id'] ?? 0 ) );
		}

		return array();
	}

	/**
	 * @param mixed $media Raw option media IDs.
	 * @return list<int|null>
	 */
	private function sanitizeOptionMedia( mixed $media ): array {
		if ( ! is_array( $media ) ) {
			return array();
		}

		$clean = array();
		foreach ( $media as $id ) {
			$value   = absint( $id );
			$clean[] = $value > 0 ? $value : null;
		}

		return $clean;
	}

	/**
	 * @param array<string, mixed> $result Edit result.
	 * @return array<string, mixed>
	 */
	private function publicEditResult( array $result ): array {
		return array(
			'id'       => (int) ( $result['id'] ?? 0 ),
			'status'   => (string) ( $result['status'] ?? '' ),
			'changed'  => is_array( $result['changed'] ?? null ) ? $result['changed'] : array(),
			'warnings' => is_array( $result['warnings'] ?? null ) ? $result['warnings'] : array(),
			'scope'    => 'mintlms_only',
		);
	}

	/**
	 * Lesson groups have no publication status.
	 *
	 * @param array<string, mixed> $result Edit result.
	 * @return array<string, mixed>
	 */
	private function publicLessonGroupResult( array $result ): array {
		return array(
			'id'       => (int) ( $result['id'] ?? 0 ),
			'changed'  => is_array( $result['changed'] ?? null ) ? $result['changed'] : array(),
			'warnings' => is_array( $result['warnings'] ?? null ) ? $result['warnings'] : array(),
			'scope'    => 'mintlms_only',
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function lessonGroupOutputSchema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'id'       => array( 'type' => 'integer' ),
				'changed'  => array( 'type' => 'object' ),
				'warnings' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'scope'    => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * @param array<string, mixed> $result Create result.
	 * @return array<string, mixed>
	 */
	private function createAfter( array $result ): array {
		$after = $result;
		unset( $after['edit_url'], $after['scope'] );

		return $after;
	}

	/**
	 * @param callable(): (array<string, mixed>|\WP_Error) $callback
	 * @return array<string, mixed>|\WP_Error
	 */
	private function run( callable $callback, ?string $failure_message = null ) {
		try {
			return $callback();
		} catch ( AiPublishedLockedException $e ) {
			return new \WP_Error(
				'mintlms_ai_published_locked',
				AiEditMessages::publishedLocked( $e->objectType, $e->state ),
				array(
					'status' => 403,
					'code'   => 'mintlms_ai_published_locked',
				)
			);
		} catch ( AiQuizAttemptsException $e ) {
			unset( $e );
			return new \WP_Error(
				'mintlms_ai_quiz_has_attempts',
				AiEditMessages::quizHasAttempts(),
				array(
					'status' => 409,
					'code'   => 'mintlms_ai_quiz_has_attempts',
				)
			);
		} catch ( AiQuizIncompleteException $e ) {
			return new \WP_Error(
				'mintlms_ai_validation',
				AiEditMessages::quizIncomplete( $e->incomplete ),
				array(
					'status' => 400,
					'code'   => 'mintlms_ai_validation',
				)
			);
		} catch ( ValidationException $e ) {
			return new \WP_Error(
				'mintlms_ai_validation',
				AiEditMessages::validation( $e ),
				array(
					'status' => 400,
					'code'   => 'mintlms_ai_validation',
					'errors' => $e->errors(),
				)
			);
		} catch ( ForbiddenException $e ) {
			$forbidden_msg = $e->getMessage();
			if ( '' === $forbidden_msg ) {
				$forbidden_msg = __( 'Forbidden.', 'mint-lms' );
			}
			return new \WP_Error( 'mintlms_ai_forbidden', $forbidden_msg, array( 'status' => 403 ) );
		} catch ( NotFoundException $e ) {
			return new \WP_Error( 'mintlms_ai_not_found', $e->getMessage(), array( 'status' => 404 ) );
		} catch ( \Throwable $e ) {
			$message = ( null !== $failure_message && '' !== $failure_message )
				? $failure_message
				: __( 'Could not create Mint LMS draft content.', 'mint-lms' );

			return new \WP_Error( 'mintlms_ai_error', $message, array( 'status' => 500 ) );
		}
	}

	/**
	 * Create abilities keep option text and ignore option images.
	 *
	 * @param array<int, mixed> $questions Raw questions.
	 * @return list<array<string, mixed>>
	 */
	private function plainCreateQuestions( array $questions ): array {
		$clean = array();
		foreach ( $questions as $question ) {
			if ( ! is_array( $question ) ) {
				continue;
			}
			unset( $question['option_media'], $question['optionMedia'] );
			$sanitizer = new WpOptionTextSanitizer();
			if ( isset( $question['options'] ) && is_array( $question['options'] ) ) {
				$options = array();
				foreach ( $question['options'] as $option ) {
					$options[] = $sanitizer->sanitize( (string) $option );
				}
				$question['options'] = $options;
			}
			if ( isset( $question['statements'] ) && is_array( $question['statements'] ) ) {
				foreach ( $question['statements'] as $index => $statement ) {
					if ( is_array( $statement ) ) {
						$question['statements'][ $index ]['text'] = $sanitizer->sanitize( (string) ( $statement['text'] ?? '' ) );
					}
				}
			}
			if ( isset( $question['correct_answer'] ) && is_array( $question['correct_answer'] ) ) {
				$answers = array();
				foreach ( $question['correct_answer'] as $answer ) {
					$answers[] = $sanitizer->sanitize( (string) $answer );
				}
				$question['correct_answer'] = $answers;
			} elseif ( isset( $question['correct_answer'] ) ) {
				$question['correct_answer'] = $sanitizer->sanitize( (string) $question['correct_answer'] );
			}
			$clean[] = $question;
		}

		return $clean;
	}

	/**
	 * @param array<string, mixed> $result
	 * @return array<string, mixed>
	 */
	private function withEditUrl( array $result ): array {
		$id = (int) ( $result['id'] ?? 0 );
		if ( $id > 0 ) {
			$edit               = get_edit_post_link( $id, 'raw' );
			$result['edit_url'] = is_string( $edit ) ? $edit : '';
		}
		$result['scope'] = 'mintlms_only';

		// Hard guard: never claim a forbidden post type.
		$type = (string) ( $result['type'] ?? '' );
		if ( '' !== $type && AiScope::isForbiddenPostType( $type ) ) {
			throw new ValidationException(
				'AI result is outside Mint LMS content.',
				array( 'ai' => 'out_of_scope' )
			);
		}

		return $result;
	}
}
