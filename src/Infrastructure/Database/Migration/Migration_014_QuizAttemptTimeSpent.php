<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Database\Migration;

defined( 'ABSPATH' ) || exit;

use MintLMS\Infrastructure\Database\Schema;

/**
 * Persist quiz attempt duration so a restored result can show real time spent.
 */
final class Migration_014_QuizAttemptTimeSpent implements MigrationInterface {

	public function version(): string {
		return '014';
	}

	public function up( \wpdb $wpdb ): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$table   = Schema::validateTable( Schema::quizAttemptsTable( $wpdb->prefix ), $wpdb->prefix );

		dbDelta(
			"CREATE TABLE {$table} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                user_id bigint(20) unsigned NOT NULL,
                quiz_id bigint(20) unsigned NOT NULL,
                score_percent decimal(5,2) NOT NULL DEFAULT 0.00,
                passed tinyint(1) NOT NULL DEFAULT 0,
                answers_json longtext NOT NULL,
                time_spent_seconds int(10) unsigned NOT NULL DEFAULT 0,
                completed_at datetime NOT NULL,
                PRIMARY KEY  (id),
                KEY user_quiz (user_id, quiz_id),
                KEY quiz_id (quiz_id)
            ) {$charset};"
		);
	}
}
