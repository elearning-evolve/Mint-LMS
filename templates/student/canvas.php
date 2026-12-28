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
<?php
$mintlms_canvas = OutputKses::studentCanvas( $content );
$mintlms_note   = OutputKses::studentExternalLinkNote();
$mintlms_close  = '</div>';
if ( '' !== $mintlms_note && str_ends_with( $mintlms_canvas, $mintlms_close ) ) {
	$mintlms_canvas = substr( $mintlms_canvas, 0, - strlen( $mintlms_close ) ) . $mintlms_note . $mintlms_close;
} elseif ( '' !== $mintlms_note ) {
	$mintlms_canvas .= $mintlms_note;
}
echo $mintlms_canvas; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Allowlisted via OutputKses; note text is escaped.
?>
<?php wp_footer(); ?>
</body>
</html>
