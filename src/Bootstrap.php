<?php
declare(strict_types=1);

namespace MintLMS;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Certificate\CertificateService;
use MintLMS\Application\Course\CourseService;
use MintLMS\Application\Course\CourseStructureService;
use MintLMS\Application\Enrollment\EnrollmentService;
use MintLMS\Application\Lesson\LessonAccessService;
use MintLMS\Application\Lesson\LessonService;
use MintLMS\Application\Progress\LessonRequirementService;
use MintLMS\Application\Progress\ProgressService;
use MintLMS\Application\Quiz\QuizService;
use MintLMS\Application\Quiz\QuizTimerService;
use MintLMS\Infrastructure\Progress\ContentStatusProgressSync;
use MintLMS\Infrastructure\Progress\WpLessonVideoProgress;
use MintLMS\Application\Section\SectionService;
use MintLMS\Application\Student\StudentExperienceService;
use MintLMS\Frontend\ShortcodeRegistrar;
use MintLMS\Frontend\StudentAssetLoader;
use MintLMS\Frontend\TemplateLoader;
use MintLMS\Application\Ai\AiDraftContentService;
use MintLMS\Application\Ai\AiReadContentService;
use MintLMS\Application\AiEdit\AiEditContentService;
use MintLMS\Application\AiEdit\AiStatusContentService;
use MintLMS\Http\Rest\Controller\AdminSearchController;
use MintLMS\Http\Rest\Controller\CertificateController;
use MintLMS\Http\Rest\Controller\ContentPostListController;
use MintLMS\Http\Rest\Controller\CourseController;
use MintLMS\Http\Rest\Controller\EnrollmentController;
use MintLMS\Http\Rest\Controller\LessonController;
use MintLMS\Http\Rest\Controller\OnboardingController;
use MintLMS\Http\Rest\Controller\ProgressController;
use MintLMS\Http\Rest\Controller\QuizController;
use MintLMS\Http\Rest\Controller\SectionController;
use MintLMS\Http\Rest\Controller\UserController;
use MintLMS\Http\Rest\RouteRegistrar;
use MintLMS\Infrastructure\Ai\WpAiPublishedEditGate;
use MintLMS\Infrastructure\Ai\AiAbilitiesRegistrar;
use MintLMS\Infrastructure\Ai\AiStructureDraftNormalizer;
use MintLMS\Infrastructure\Ai\McpAdapterNotice;
use MintLMS\Infrastructure\Privacy\PrivacyPolicyContent;
use MintLMS\Infrastructure\Admin\AssetLoader;
use MintLMS\Infrastructure\Admin\CourseBuilderPage;
use MintLMS\Infrastructure\Admin\CoursePostEditUi;
use MintLMS\Infrastructure\Admin\FirstRunRedirect;
use MintLMS\Infrastructure\Admin\LessonPostEditUi;
use MintLMS\Infrastructure\Admin\MenuRegistrar;
use MintLMS\Infrastructure\Admin\NativeEditorSaveGuard;
use MintLMS\Infrastructure\Admin\NativeEditorViewLinks;
use MintLMS\Infrastructure\Admin\QuestionPostEditUi;
use MintLMS\Infrastructure\Admin\QuizPostEditUi;
use MintLMS\Infrastructure\Admin\AiAssistantPage;
use MintLMS\Infrastructure\Admin\SettingsPage;
use MintLMS\Infrastructure\Admin\UserProfileEnrollment;
use MintLMS\Infrastructure\Capability\AdminAccessGuard;
use MintLMS\Infrastructure\Capability\AdminContentListScope;
use MintLMS\Infrastructure\Capability\CapabilityRegistrar;
use MintLMS\Infrastructure\Capability\StudentRoleAssigner;
use MintLMS\Infrastructure\Cache\WpObjectCache;
use MintLMS\Infrastructure\Database\PermanentDeleteCleanup;
use MintLMS\Infrastructure\Clock\SystemClock;
use MintLMS\Infrastructure\PostType\LessonTrashHooks;
use MintLMS\Infrastructure\PostType\PostTypes;
use MintLMS\Infrastructure\Certificate\CertificateDownloadHandler;
use MintLMS\Infrastructure\Certificate\WpCertificateTemplateProvider;
use MintLMS\Infrastructure\Certificate\WpCertificateUrlBuilder;
use MintLMS\Infrastructure\Database\Migration\Migration_001_InitialSchema;
use MintLMS\Infrastructure\Database\Migration\Migration_002_Quizzes;
use MintLMS\Infrastructure\Database\Migration\Migration_003_Drip;
use MintLMS\Infrastructure\Database\Migration\Migration_004_CertificateTemplate;
use MintLMS\Infrastructure\Database\Migration\Migration_005_CourseSettings;
use MintLMS\Infrastructure\Database\Migration\Migration_006_CptHybrid;
use MintLMS\Infrastructure\Database\Migration\Migration_007_MultiQuizPerLesson;
use MintLMS\Infrastructure\Database\Migration\Migration_008_CourseAccessSettings;
use MintLMS\Infrastructure\Database\Migration\Migration_009_LdCourseSettingDefaults;
use MintLMS\Infrastructure\Database\Migration\Migration_010_LdEnrollmentDefaultFree;
use MintLMS\Infrastructure\Database\Migration\Migration_011_EssaySubmissions;
use MintLMS\Infrastructure\Database\Migration\Migration_012_RemoveLegacyByokOptions;
use MintLMS\Infrastructure\Database\Migration\Migration_013_QuestionOptionMedia;
use MintLMS\Infrastructure\Database\Migration\Migration_014_QuizAttemptTimeSpent;
use MintLMS\Infrastructure\Database\Migration\Migration_015_CertificateDesigner;
use MintLMS\Infrastructure\Media\WpImageAttachmentAccess;
use MintLMS\Infrastructure\Quiz\WpOptionTextSanitizer;
use MintLMS\Infrastructure\Database\Repository\WpdbEssaySubmissionRepository;
use MintLMS\Infrastructure\Database\Migration\MigrationRunner;
use MintLMS\Infrastructure\Database\Repository\WpdbAdminDashboardRepository;
use MintLMS\Infrastructure\Database\Repository\WpdbEnrollmentRepository;
use MintLMS\Infrastructure\Database\Repository\WpdbProgressRepository;
use MintLMS\Infrastructure\Database\Repository\WpdbSectionRepository;
use MintLMS\Infrastructure\Database\Repository\WpPostCourseRepository;
use MintLMS\Infrastructure\Database\Repository\WpPostLessonRepository;
use MintLMS\Infrastructure\Database\Repository\WpPostQuizRepository;
use MintLMS\Infrastructure\Database\Repository\WpQuizSettingsRepository;
use MintLMS\Infrastructure\Notification\EmailNotificationRegistrar;
use MintLMS\Infrastructure\PostType\PostTypeRegistrar;
use MintLMS\Infrastructure\Setup\Activator;
use MintLMS\Infrastructure\Setup\ContentMigrator;
use MintLMS\Infrastructure\Setup\PageInstaller;
use MintLMS\Infrastructure\Setup\PageSettings;
use MintLMS\Infrastructure\Security\WpHtmlEscaper;
use MintLMS\Infrastructure\User\WpUserLookup;
use MintLMS\Infrastructure\WooCommerce\WooCommerceIntegration;

final class Bootstrap {

	public static function init(): void {
		register_activation_hook( MINTLMS_FILE, array( self::class, 'activate' ) );
		register_deactivation_hook( MINTLMS_FILE, array( self::class, 'deactivate' ) );

		add_action( 'plugins_loaded', array( self::class, 'onPluginsLoaded' ) );
	}

	public static function activate(): void {
		self::runMigrations();
		( new Activator() )->activate();
		// Student pages may have been created/renamed — refresh rewrite map.
		flush_rewrite_rules( false );
		set_transient( FirstRunRedirect::ACTIVATION_REDIRECT_TRANSIENT, true, 30 );
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( ContentStatusProgressSync::CRON_HOOK );
		flush_rewrite_rules();
	}

	public static function onPluginsLoaded(): void {
		$wpdb = mintlms_wpdb();

		self::runMigrations();

		// Role labels use __(); register on init so translations are not loaded too early.
		add_action(
			'init',
			static function (): void {
				( new CapabilityRegistrar() )->register();
			},
			0
		);
		( new StudentRoleAssigner() )->register();
		( new AdminAccessGuard() )->register();
		( new AdminContentListScope() )->register();

		( new PostTypeRegistrar() )->register();
		( new PageInstaller() )->register();

		// Needs registered CPTs + WP_Rewrite (after init). plugins_loaded is too early for wp_insert_post.
		add_action(
			'init',
			static function (): void {
				$db = mintlms_wpdb();

				if ( null !== $db ) {
					( new ContentMigrator( $db ) )->maybeMigrate();
				}
			},
			20
		);

		Plugin::boot();

		add_action( 'mintlms_dashboard_cache_invalidate', array( WpObjectCache::class, 'invalidateDashboard' ) );
		add_action( 'mintlms_course_review_saved', array( WpObjectCache::class, 'invalidateDashboard' ) );
		add_action( 'save_post_' . PostTypes::COURSE, array( WpObjectCache::class, 'invalidateDashboard' ) );
		add_action(
			'before_delete_post',
			static function ( int $postId ): void {
				if ( PostTypes::COURSE === get_post_type( $postId ) ) {
					WpObjectCache::invalidateDashboard();
				}
			}
		);
		( new PermanentDeleteCleanup() )->register();

		( new MenuRegistrar() )->register();
		( new AiAssistantPage() )->register();
		( new McpAdapterNotice() )->register();
		( new SettingsPage() )->register();
		( new CourseBuilderPage() )->register();
		( new CoursePostEditUi() )->register();
		( new LessonPostEditUi() )->register();
		( new QuizPostEditUi() )->register();
		( new QuestionPostEditUi() )->register();
		( new NativeEditorSaveGuard() )->register();
		( new NativeEditorViewLinks() )->register();
		( new FirstRunRedirect() )->register();
		( new UserProfileEnrollment() )->register();
		( new AssetLoader() )->register();
		( new StudentAssetLoader() )->register();
		( new PrivacyPolicyContent() )->register();

		if ( null === $wpdb ) {
			return;
		}

		self::registerFrontend();
		WooCommerceIntegration::register();
		self::registerRestApi();
		self::registerNotifications( $wpdb );
		self::registerCertificateHandler( $wpdb );
	}

	private static function registerNotifications( \wpdb $wpdb ): void {
		$clock   = new SystemClock();
		$service = self::createCertificateService( $wpdb, $clock );

		( new EmailNotificationRegistrar(
			new WpPostCourseRepository(),
			$service,
			new WpdbEnrollmentRepository( $wpdb )
		) )->register();
	}

	private static function registerCertificateHandler( \wpdb $wpdb ): void {
		$clock   = new SystemClock();
		$service = self::createCertificateService( $wpdb, $clock );

		Plugin::registerCertificateService( $service );

		( new CertificateDownloadHandler(
			$service,
			new TemplateLoader(),
			Plugin::authorization(),
			new WpPostCourseRepository()
		) )->register();

		( new \MintLMS\Infrastructure\Certificate\CertificateIssueListener( $service ) )->register();
	}

	private static function createCertificateService( \wpdb $wpdb, SystemClock $clock ): CertificateService {
		$userLookup = new WpUserLookup();

		return new CertificateService(
			new WpPostCourseRepository(),
			new WpdbProgressRepository( $wpdb ),
			$clock,
			new \MintLMS\Infrastructure\Certificate\WpCertificateSettings(),
			new WpCertificateUrlBuilder(),
			$userLookup,
			new \MintLMS\Infrastructure\Database\Repository\WpdbIssuedCertificateRepository( $wpdb ),
			new \MintLMS\Infrastructure\Certificate\CertificateRenderer( MINTLMS_PATH ),
			new \MintLMS\Infrastructure\Certificate\DompdfCertificatePdf( MINTLMS_PATH ),
			new \MintLMS\Infrastructure\Database\Repository\WpdbEnrollmentRepository( $wpdb ),
		);
	}

	private static function registerFrontend(): void {
		$wpdb = mintlms_wpdb();

		if ( null === $wpdb ) {
			return;
		}

		$courseRepo         = new WpPostCourseRepository();
		$lessonRepo         = new WpPostLessonRepository();
		$sectionRepo        = new WpdbSectionRepository( $wpdb, $lessonRepo );
		$enrollmentRepo     = new WpdbEnrollmentRepository( $wpdb );
		$progressRepo       = new WpdbProgressRepository( $wpdb );
		$quizRepo           = new WpPostQuizRepository( $wpdb );
		$clock              = new SystemClock();
		$authorization      = Plugin::authorization();
		$userLookup         = new WpUserLookup();
		$certificateService = self::createCertificateService( $wpdb, $clock );

		$enrollmentService = new EnrollmentService(
			$enrollmentRepo,
			$courseRepo,
			$authorization,
			$clock,
			Plugin::eventPublisher(),
			$progressRepo
		);

		$lessonAccessService = new LessonAccessService(
			$lessonRepo,
			$enrollmentRepo,
			$progressRepo,
			$clock,
			$courseRepo,
			$sectionRepo,
		);
		$essayRepo           = new WpdbEssaySubmissionRepository( $wpdb );
		$quizTimer           = new QuizTimerService( $clock );
		$quizService         = new QuizService( $quizRepo, $lessonRepo, $courseRepo, $authorization, $clock, $progressRepo, $userLookup, $lessonAccessService, $essayRepo, $quizTimer, new WpImageAttachmentAccess(), new WpOptionTextSanitizer() );

		$studentExperience = new StudentExperienceService(
			$courseRepo,
			$sectionRepo,
			$enrollmentRepo,
			$progressRepo,
			$clock,
			$quizService,
			$authorization,
			$lessonRepo,
			$quizRepo,
			$certificateService,
		);

		$shortcodes = new ShortcodeRegistrar(
			$studentExperience,
			$enrollmentService,
			new TemplateLoader(),
			new PageSettings(),
			$certificateService,
		);

		$shortcodes->register();

		add_action( 'template_redirect', array( $shortcodes, 'handleEnrollRequest' ) );
	}

	private static function registerRestApi(): void {
		$wpdb = mintlms_wpdb();

		if ( null === $wpdb ) {
			return;
		}

		$authorization       = Plugin::authorization();
		$clock               = new SystemClock();
		$courseRepo          = new WpPostCourseRepository();
		$lessonRepo          = new WpPostLessonRepository();
		$sectionRepo         = new WpdbSectionRepository( $wpdb, $lessonRepo );
		$enrollmentRepo      = new WpdbEnrollmentRepository( $wpdb );
		$progressRepo        = new WpdbProgressRepository( $wpdb );
		$quizRepo            = new WpPostQuizRepository( $wpdb );
		$dashboardRepo       = new WpdbAdminDashboardRepository( $wpdb );
		$userLookup          = new WpUserLookup();
		$lessonAccessService = new LessonAccessService(
			$lessonRepo,
			$enrollmentRepo,
			$progressRepo,
			$clock,
			$courseRepo,
			$sectionRepo,
		);
		$essayRepo           = new WpdbEssaySubmissionRepository( $wpdb );
		$quizTimer           = new QuizTimerService( $clock );
		$quizService         = new QuizService(
			$quizRepo,
			$lessonRepo,
			$courseRepo,
			$authorization,
			$clock,
			$progressRepo,
			$userLookup,
			$lessonAccessService,
			$essayRepo,
			$quizTimer,
			new WpImageAttachmentAccess(),
			new WpOptionTextSanitizer(),
			new WpQuizSettingsRepository()
		);
		$lessonRequirements  = new LessonRequirementService( new WpLessonVideoProgress(), $quizService );
		$progressService     = new ProgressService( $progressRepo, Plugin::eventPublisher(), $clock, $quizService, $lessonAccessService, $courseRepo, $lessonRequirements, $lessonRepo, $authorization, $enrollmentRepo );
		$enrollmentService   = new EnrollmentService(
			$enrollmentRepo,
			$courseRepo,
			$authorization,
			$clock,
			Plugin::eventPublisher(),
			$progressRepo
		);
		$progressSync        = new \MintLMS\Infrastructure\Progress\ContentStatusProgressSync( $progressService );
		$progressSync->register();
		$publishReadiness = new \MintLMS\Application\Content\ContentPublishReadiness( $authorization, $quizRepo );
		$courseService    = new CourseService( $courseRepo, $authorization, $clock, $dashboardRepo, $userLookup, Plugin::eventPublisher(), $lessonRepo, $quizRepo, $progressSync, $publishReadiness );
		// Quiz lifecycle wired so Lesson Group delete cascades quizzes/questions.
		$sectionService = new SectionService(
			$sectionRepo,
			$lessonRepo,
			$courseRepo,
			$authorization,
			$clock,
			$quizService
		);
		$lessonService  = new LessonService(
			$lessonRepo,
			$sectionRepo,
			$courseRepo,
			$authorization,
			$clock,
			$progressService,
			$quizService
		);
		// Native WP trash of a lesson must cascade quizzes/questions (Mint list trash already does).
		( new LessonTrashHooks( $quizService ) )->register();
		$structureService = new CourseStructureService( $courseRepo, $sectionRepo, $authorization );
		Plugin::registerCourseServices( $courseService, $structureService );
		Plugin::registerEnrollmentService( $enrollmentService );
		Plugin::registerProgressService( $progressService );
		$courseController     = new CourseController( $courseService, $structureService, $authorization );
		$sectionController    = new SectionController( $sectionService, $authorization );
		$lessonController     = new LessonController( $lessonService, $authorization );
		$enrollmentController = new EnrollmentController( $enrollmentService, $authorization );
		$progressController   = new ProgressController( $progressService, $authorization );
		$quizController       = new QuizController( $quizService, $authorization, $progressService );
		$onboardingController = new OnboardingController( $authorization );
		$userController       = new UserController(
			new WpUserLookup(),
			$authorization,
		);
		$routeRegistrar       = new RouteRegistrar(
			$courseController,
			$sectionController,
			$lessonController,
			$enrollmentController,
			$progressController,
			$quizController,
			$onboardingController,
			$userController,
			new ContentPostListController( $publishReadiness, $authorization ),
			new AdminSearchController(),
			new CertificateController(
				self::createCertificateService( $wpdb, $clock ),
				new \MintLMS\Infrastructure\Certificate\WpCertificateSettings()
			),
		);

		$routeRegistrar->register();

		$aiDrafts = new AiDraftContentService(
			$courseService,
			$sectionService,
			$lessonService,
			$quizService
		);
		$aiReads  = new AiReadContentService(
			$courseService,
			$structureService,
			$lessonService,
			$quizService,
			$quizRepo
		);
		$aiEdits  = new AiEditContentService(
			$courseService,
			$sectionService,
			$lessonService,
			$quizService,
			$progressRepo,
			new WpAiPublishedEditGate()
		);
		$aiStatus = new AiStatusContentService( $courseService, $lessonService, $quizService, $sectionService );
		( new AiAbilitiesRegistrar( $aiDrafts, new AiStructureDraftNormalizer(), $aiReads, $aiEdits, $aiStatus ) )->register();
	}

	private static function runMigrations(): void {
		$wpdb = mintlms_wpdb();

		if ( null === $wpdb ) {
			return;
		}

		$runner = new MigrationRunner(
			$wpdb,
			array(
				new Migration_001_InitialSchema(),
				new Migration_002_Quizzes(),
				new Migration_003_Drip(),
				new Migration_004_CertificateTemplate(),
				new Migration_005_CourseSettings(),
				new Migration_006_CptHybrid(),
				new Migration_007_MultiQuizPerLesson(),
				new Migration_008_CourseAccessSettings(),
				new Migration_009_LdCourseSettingDefaults(),
				new Migration_010_LdEnrollmentDefaultFree(),
				new Migration_011_EssaySubmissions(),
				new Migration_012_RemoveLegacyByokOptions(),
				new Migration_013_QuestionOptionMedia(),
				new Migration_014_QuizAttemptTimeSpent(),
				new Migration_015_CertificateDesigner(),
			)
		);

		$runner->run();
	}
}
