<?php
/**
 * Page template for the pages this plugin builds: the new header, the page's Elementor
 * sections, the new footer. It does not call the theme's header and footer, so the old
 * theme-builder header and footer stay off these pages.
 */

defined('ABSPATH') || exit;
?><!DOCTYPE html>
<html <?php language_attributes(); ?> data-theme="dark">
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php
ob_start();
echo '<a class="skip" href="#main">Skip to content</a>' . "\n";
echo attaqwa_header_html();
echo "\n<main id=\"main\">\n" . attaqwa_page_content() . "\n</main>\n";
echo attaqwa_part('footer');
// forms go into their slots before wp_footer(), so their scripts are printed with the rest
echo attaqwa_point_links_at_drafts(attaqwa_fill_slots(ob_get_clean())); // phpcs:ignore -- markup built by this plugin
?>
<?php wp_footer(); ?>
</body>
</html>
