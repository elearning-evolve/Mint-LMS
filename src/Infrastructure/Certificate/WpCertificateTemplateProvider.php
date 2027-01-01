<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Certificate;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\CertificateTemplateProviderInterface;

final class WpCertificateTemplateProvider implements CertificateTemplateProviderInterface {

	public function getTemplate(): string {
		return (string) get_option( 'mintlms_certificate_template', $this->getDefaultTemplate() );
	}

	public function getDefaultTemplate(): string {
		return \MintLMS\Application\Certificate\CertificateDefaults::providerDefaultTemplate();
	}

	public function getDateFormat(): string {
		$format = get_option( 'date_format' );

		return is_string( $format ) && '' !== $format ? $format : 'F j, Y';
	}
}
