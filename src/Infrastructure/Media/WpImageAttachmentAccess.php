<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Media;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\ImageAttachmentAccessInterface;

final class WpImageAttachmentAccess implements ImageAttachmentAccessInterface {

	/**
	 * {@inheritdoc}
	 */
	public function usableImageIds( array $attachmentIds, int $userId ): array {
		$ids = array();

		foreach ( $attachmentIds as $attachmentId ) {
			$id = absint( $attachmentId );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		$ids = array_values( array_unique( $ids ) );
		if ( array() === $ids ) {
			return array();
		}

		_prime_post_caches( $ids, false, true );

		$usable = array();
		foreach ( $ids as $id ) {
			if ( 'attachment' !== get_post_type( $id ) || ! wp_attachment_is_image( $id ) ) {
				continue;
			}

			$canUse = user_can( $userId, 'read_post', $id ) || user_can( $userId, 'edit_post', $id );
			if ( ! $canUse ) {
				continue;
			}

			$usable[ $id ] = true;
		}

		return $usable;
	}

	/**
	 * {@inheritdoc}
	 */
	public function imageLabels( array $attachmentIds ): array {
		$ids = array();

		foreach ( $attachmentIds as $attachmentId ) {
			$id = absint( $attachmentId );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		$ids = array_values( array_unique( $ids ) );
		if ( array() === $ids ) {
			return array();
		}

		_prime_post_caches( $ids, false, true );

		$labels = array();
		foreach ( $ids as $id ) {
			$alt   = get_post_meta( $id, '_wp_attachment_image_alt', true );
			$post  = get_post( $id );
			$title = $post instanceof \WP_Post ? (string) $post->post_title : '';

			$labels[ $id ] = array(
				'alt'   => is_string( $alt ) ? trim( $alt ) : '',
				'title' => trim( $title ),
			);
		}

		return $labels;
	}
}
