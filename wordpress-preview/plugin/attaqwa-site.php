<?php
/**
 * Plugin Name: Masjid At-Taqwa Preview
 * Description: Shared page chrome and assets for the local redesign preview.
 */

function attaqwa_is_preview_page() {
    return is_singular('page') && get_post_meta(get_queried_object_id(), '_attaqwa_preview', true);
}

add_filter('template_include', function ($template) {
    if (attaqwa_is_preview_page()) {
        return __DIR__ . '/attaqwa-site/template.php';
    }
    return $template;
}, 100);

add_action('wp_enqueue_scripts', function () {
    if (!attaqwa_is_preview_page()) {
        return;
    }
    $assets = plugin_dir_url(__FILE__) . 'attaqwa-site/';
    wp_enqueue_style('attaqwa-fonts', 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Newsreader:ital,opsz,wght@0,6..72,400;0,6..72,500;0,6..72,600;1,6..72,400&display=swap', [], null);
    $stylesheet = 'assets/css/site.css';
    wp_enqueue_style('attaqwa-preview', $assets . $stylesheet, [], (string) filemtime(__DIR__ . '/attaqwa-site/' . $stylesheet));
    wp_enqueue_style('attaqwa-wordpress-layout', $assets . 'wordpress.css', ['attaqwa-preview']);
    wp_enqueue_script('attaqwa-prayer-data', $assets . 'data/prayer-times.js', [], '1', true);
    wp_enqueue_script('attaqwa-preview', $assets . 'assets/js/site.js', ['attaqwa-prayer-data'], '1', true);
}, 30);
