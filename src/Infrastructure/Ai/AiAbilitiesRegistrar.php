<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Ai;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Ai\AiDraftContentService;
use MintLMS\Application\Ai\AiReadContentService;
use MintLMS\Application\Ai\AiScope;
use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Application\Exception\ValidationException;
use MintLMS\Infrastructure\Capability\Roles;
use MintLMS\Infrastructure\Quiz\WpOptionTextSanitizer;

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
				'description' => __( 'Create Mint LMS drafts and read existing courses, lessons, and quizzes.', 'mint-lms' ),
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
			__( 'Returns one Mint LMS lesson including content. Read-only.', 'mint-lms' ),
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
			true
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
		bool $is_readonly = false
	): void {
		wp_register_ability(
			$name,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				'input_schema'        => $input_schema,
				'output_schema'       => array(
					'type' => 'object',
				),
				'execute_callback'    => $execute,
				'permission_callback' => array( $this, 'canManageMintContent' ),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'    => $is_readonly,
						'destructive' => false,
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

		return $this->run(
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

		return $this->run(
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

		return $this->run(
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

		return $this->run(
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

		return $this->run(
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
	 * @param callable(): array<string, mixed> $callback
	 * @return array<string, mixed>|\WP_Error
	 */
	private function run( callable $callback, ?string $failure_message = null ) {
		try {
			return $callback();
		} catch ( ValidationException $e ) {
			return new \WP_Error( 'mintlms_ai_validation', $e->getMessage(), array( 'status' => 400 ) );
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
