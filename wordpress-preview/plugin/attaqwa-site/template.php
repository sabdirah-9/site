<!doctype html>
<html <?php language_attributes(); ?> data-theme="dark">
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php
$header = file_get_contents(__DIR__ . '/header.html');
$path = is_front_page() ? '/' : '/' . get_post_field('post_name', get_queried_object_id()) . '/';
echo preg_replace('~(<nav\b[^>]*>.*?<a href="' . preg_quote($path, '~') . '")~s', '$1 aria-current="page"', $header, 1);
?>
<main id="main">
<?php while (have_posts()) { the_post(); the_content(); } ?>
</main>
<?php readfile(__DIR__ . '/footer.html'); ?>
<?php wp_footer(); ?>
</body>
</html>
