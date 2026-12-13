<?php
$pages = json_decode(file_get_contents('/preview/page-sections.json'), true, 512, JSON_THROW_ON_ERROR);
$front_id = (int) get_option('page_on_front');
$names = ['index' => 'Home', 'prayer-times' => 'Prayer Times', 'about' => 'About', 'programs' => 'Programs', 'expansion' => 'Expansion', 'contact' => 'Contact', 'donate' => 'Donate'];
foreach ($pages as $slug => $page) {
    $existing = $slug === 'index' ? get_post($front_id) : get_page_by_path($slug, OBJECT, 'page');
    if ($existing && $slug !== 'index' && !get_post_meta($existing->ID, '_attaqwa_preview', true)) {
        throw new RuntimeException("Page already exists: " . $slug);
    }

    $id = wp_insert_post([
        'ID' => $existing ? $existing->ID : 0,
        'post_type' => 'page',
        'post_status' => 'publish',
        'post_title' => $names[$slug],
        'post_name' => $slug === 'index' ? 'at-taqwa-home-preview' : $slug,
    ], true);
    if (is_wp_error($id)) {
        throw new RuntimeException($id->get_error_message());
    }

    $elements = [];
    foreach ($page['sections'] as $index => $section) {
        $elements[] = [
            'id' => substr(md5("$slug-container-$index"), 0, 7),
            'elType' => 'container',
            'settings' => ['content_width' => 'full', 'css_classes' => 'attaqwa-preview-section', '_title' => $section['label']],
            'elements' => [[
                'id' => substr(md5("$slug-section-$index"), 0, 7),
                'elType' => 'widget',
                'widgetType' => 'html',
                'settings' => ['html' => $section['html'], '_title' => $section['label']],
                'elements' => [],
            ]],
        ];
    }

    update_post_meta($id, '_attaqwa_preview', true);
    update_post_meta($id, '_elementor_edit_mode', 'builder');
    update_post_meta($id, '_elementor_template_type', 'wp-page');
    update_post_meta($id, '_elementor_version', ELEMENTOR_VERSION);
    update_post_meta($id, '_wp_page_template', 'default');
    update_post_meta($id, '_elementor_data', wp_slash(wp_json_encode($elements)));
    delete_post_meta($id, '_elementor_css');
    delete_post_meta($id, '_elementor_element_cache');
    if ($slug === 'index') {
        update_option('page_on_front', $id);
        update_option('show_on_front', 'page');
    }
    echo "$slug $id\n";
}
update_option('permalink_structure', '/%postname%/');
flush_rewrite_rules(true);
