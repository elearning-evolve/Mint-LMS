<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

use MintLMS\Infrastructure\Admin\ViewRenderer;
use MintLMS\Infrastructure\Capability\Roles;
use MintLMS\Infrastructure\Database\Repository\WpdbAdminDashboardRepository;
use MintLMS\Plugin;

$wpdb = mintlms_wpdb();
if ( null === $wpdb ) {
	wp_die( esc_html__( 'Database unavailable.', 'mint-lms' ) );
}

$renderer = new ViewRenderer();
$userId   = get_current_user_id();
$user     = wp_get_current_user();
$canAll   = Plugin::authorization()->canViewAllContent( $userId );
$authorId = $canAll ? null : $userId;

$repo     = new WpdbAdminDashboardRepository( $wpdb );
$overview = $repo->getOverviewDashboard( $authorId );

$coursesTotal = (int) ( $overview['totals']['courses'] ?? 0 );
$newCourseUrl = \MintLMS\Infrastructure\Admin\CourseBuilderPage::newCourseUrl();

if ( ! $canAll ) {
	$eyebrow = __( 'Instructor dashboard', 'mint-lms' );
} elseif ( in_array( Roles::MANAGER, is_array( $user->roles ) ? $user->roles : array(), true ) && ! user_can( $userId, 'manage_options' ) ) {
	$eyebrow = __( 'Manager dashboard', 'mint-lms' );
} else {
	$eyebrow = __( 'Admin dashboard', 'mint-lms' );
}

// Empty: brand-only header — create CTAs live in the page body.
if ( $coursesTotal <= 0 ) {
	$content = $renderer->render(
		'admin/dashboard/_empty-content',
		array(
			'createUrl' => \MintLMS\Infrastructure\Admin\CourseBuilderPage::titledCourseUrl(),
			'blankUrl'  => $newCourseUrl,
		)
	);

	$renderer->echo(
		'admin/layout',
		array(
			'content'           => $content,
			'showHeaderActions' => false,
			'maxWidthClass'     => 'mint-dash-zero__shell',
		)
	);
	return;
}

$content = $renderer->render(
	'admin/dashboard/_dashboard-content',
	array(
		'overview' => $overview,
		'eyebrow'  => $eyebrow,
		'scopeAll' => $canAll,
	)
);

// Default Mint header: brand + Dashboard + global LMS search (admin-header.php).
$renderer->echo(
	'admin/layout',
	array(
		'pageLabel'     => __( 'Dashboard', 'mint-lms' ),
		'content'       => $content,
		'maxWidthClass' => 'mint-max-w-wide mint-adash-main',
	)
);
