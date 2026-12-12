<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

use MintLMS\Infrastructure\Security\OutputKses;

$content = isset( $args['content'] ) && is_string( $args['content'] ) ? $args['content'] : '';
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php echo OutputKses::studentCanvas( $content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Allowlisted via OutputKses. ?>
<?php wp_footer(); ?>
</body>
</html>
