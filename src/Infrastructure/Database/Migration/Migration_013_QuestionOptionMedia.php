<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Database\Migration;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Quiz\QuestionAnswerCodec;
use MintLMS\Domain\Quiz\QuizQuestion;
use MintLMS\Infrastructure\Database\Schema;
use MintLMS\Infrastructure\Quiz\OptionHtmlMediaConverter;

/**
 * Store one image attachment ID per answer option and move old HTML images.
 */
final class Migration_013_QuestionOptionMedia implements MigrationInterface {

	public function version(): string {
		return '013';
	}

	public function up( \wpdb $wpdb ): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$table   = Schema::validateTable( Schema::questionDataTable( $wpdb->prefix ), $wpdb->prefix );

		dbDelta(
			"CREATE TABLE {$table} (
                post_id bigint(20) unsigned NOT NULL,
                question_type varchar(20) NOT NULL DEFAULT 'mcq',
                options_json longtext NULL,
                option_media_json longtext NULL,
                correct_answer text NOT NULL,
                points int(10) unsigned NOT NULL DEFAULT 1,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (post_id)
            ) {$charset};"
		);

		$report = $this->convertExistingOptions( $wpdb, $table );
		update_option( 'mintlms_option_media_migration', $report, false );

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- One-time migration report for options that could not be converted.
		error_log( 'Mint LMS option media migration: ' . wp_json_encode( $report ) );
	}

	/**
	 * @return array{changed: int, skipped: list<array{questionId: int, option: string, reason: string}>}
	 */
	private function convertExistingOptions( \wpdb $wpdb, string $table ): array {
		$converter = new OptionHtmlMediaConverter();
		$changed   = 0;
		$skipped   = array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration over a custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT post_id, question_type, options_json, correct_answer FROM %i',
				$table
			)
		);

		if ( ! is_array( $rows ) ) {
			return array(
				'changed' => 0,
				'skipped' => array(),
			);
		}

		foreach ( $rows as $row ) {
			$questionId = (int) $row->post_id;
			$decoded    = json_decode( (string) ( $row->options_json ?? '[]' ), true );
			$options    = is_array( $decoded ) ? array_values( array_map( 'strval', $decoded ) ) : array();
			$media      = array_fill( 0, count( $options ), null );
			$map        = array();
			$rowChanged = false;

			foreach ( $options as $index => $option ) {
				$result = $converter->convert(
					$option,
					static function ( string $url ): int {
						return (int) attachment_url_to_postid( $url );
					}
				);

				if ( '' !== $result['reason'] ) {
					$skipped[] = array(
						'questionId' => $questionId,
						'option'     => $option,
						'reason'     => $result['reason'],
					);
					continue;
				}

				if ( ! $result['changed'] ) {
					continue;
				}

				$options[ $index ] = $result['text'];
				$media[ $index ]   = $result['mediaId'];
				$map[ $option ]    = $result['text'];
				++$changed;
				$rowChanged = true;
			}

			if ( ! $rowChanged ) {
				continue;
			}

			$correct        = $this->remapCorrectAnswer( (string) $row->question_type, (string) $row->correct_answer, $map );
			$encodedOptions = wp_json_encode( $options );
			$encodedMedia   = wp_json_encode( $media );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration over a custom table.
			$wpdb->update(
				$table,
				array(
					'options_json'      => is_string( $encodedOptions ) ? $encodedOptions : '[]',
					'option_media_json' => is_string( $encodedMedia ) ? $encodedMedia : '[]',
					'correct_answer'    => $correct,
					'updated_at'        => current_time( 'mysql' ),
				),
				array( 'post_id' => $questionId ),
				array( '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
		}

		return array(
			'changed' => $changed,
			'skipped' => $skipped,
		);
	}

	/**
	 * @param array<string, string> $map Old option text to new option text.
	 */
	private function remapCorrectAnswer( string $type, string $correct, array $map ): string {
		if ( QuizQuestion::TYPE_MCQ_MULTI === $type || QuizQuestion::TYPE_TRUE_FALSE === $type ) {
			$answers = QuestionAnswerCodec::decodeMulti( $correct );
			$next    = array();
			foreach ( $answers as $answer ) {
				$next[] = $map[ $answer ] ?? $answer;
			}

			return QuestionAnswerCodec::encodeMulti( $next );
		}

		return $map[ $correct ] ?? $correct;
	}
}
