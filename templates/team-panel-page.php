<?php
/**
 * DESCRIPTION: Full-screen page template for the Team panel: no theme header or footer,
 * only wp_head/wp_footer (for scripts and styles) around the [nemtly_team_panel] output.
 *
 * @package NemtlyBooking
 */

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<meta name="robots" content="noindex, nofollow">
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'nemtly-team-body' ); ?>>
	<?php
	while ( have_posts() ) :
		the_post();
		// The page's own content: the shortcode or block, plus anything the owner added around it.
		the_content();
	endwhile;
	wp_footer();
	?>
</body>
</html>
