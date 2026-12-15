<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var KenedoPlatformWordpress $this
 * @var string $output
 */

// A classic theme brings its header.php and footer.php.
if (!function_exists('wp_is_block_theme') || !wp_is_block_theme()) {
	get_header();
	echo $this->renderSystemMessages();
	echo $output;
	get_footer();
	return;
}

// A block theme has no header.php - get_header() would fall back to WordPress's deprecated
// theme-compat header (the site title alone, no navigation, no sign-in/out). Render the theme's own
// header and footer template parts around the view instead, as WordPress's template canvas does:
// the blocks first, so their styles are enqueued by the time wp_head() prints them.
// As template-part blocks, not block_template_part(): that prints the part's inner blocks only, so
// the <header>/<footer> wrapper is missing and render_block_core/template-part never fires - which is
// how plugins (CBX Languages' language picker, for one) add to the header on every other page.
$cbHeader = do_blocks('<!-- wp:template-part {"slug":"header","tagName":"header"} /-->');
$cbFooter = do_blocks('<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->');
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo('charset'); ?>" />
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="wp-site-blocks">
<?php echo $cbHeader; ?>
<main class="wp-block-group cb-host-main" style="margin-top:var(--wp--preset--spacing--40,2rem);margin-bottom:var(--wp--preset--spacing--40,2rem);margin-left:auto;margin-right:auto;box-sizing:border-box;width:100%;max-width:calc(var(--wp--style--global--wide-size,1260px) + 4rem);padding-left:var(--wp--style--root--padding-left,1rem);padding-right:var(--wp--style--root--padding-right,1rem)">
<?php echo $this->renderSystemMessages(); ?>
<?php echo $output; ?>
</main>
<?php echo $cbFooter; ?>
</div>
<?php wp_footer(); ?>
</body>
</html>
