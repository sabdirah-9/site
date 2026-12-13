<?php
$home_id = (int) get_option('page_on_front');
$ids = [$home_id];
foreach (['prayer-times', 'about', 'programs', 'expansion', 'contact'] as $slug) {
    $ids[] = get_page_by_path($slug, OBJECT, 'page')->ID;
}
function attaqwa_element($id, $type, $settings, $children = []) {
    return ['id' => substr(md5($id), 0, 7), 'elType' => $type, 'settings' => $settings, 'elements' => $children];
}
function attaqwa_widget($id, $type, $settings) {
    return attaqwa_element($id, 'widget', $settings) + ['widgetType' => $type];
}
foreach ($ids as $id) {
    $elements = json_decode(get_post_meta($id, '_elementor_data', true), true, 512, JSON_THROW_ON_ERROR);
    $hero = $elements[0]['elements'][0]['settings']['html'];
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">' . $hero, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom);
    $widgets = [];
    $eyebrow = $xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," eyebrow ")]')->item(0);
    if ($eyebrow) {
        $widgets[] = attaqwa_widget("$id-eyebrow", 'heading', ['title' => $eyebrow->textContent, 'header_size' => 'p', '_css_classes' => 'attaqwa-native-eyebrow']);
    }
    $widgets[] = attaqwa_widget("$id-title", 'heading', ['title' => $dom->getElementsByTagName('h1')->item(0)->textContent, 'header_size' => 'h1']);
    $lead = $xpath->query('//p[contains(concat(" ",normalize-space(@class)," ")," lead ")]')->item(0);
    $widgets[] = attaqwa_widget("$id-lead", 'text-editor', ['editor' => $dom->saveHTML($lead)]);
    if ($id === $home_id) {
        $buttons = [];
        foreach ($dom->getElementsByTagName('a') as $index => $anchor) {
            $buttons[] = attaqwa_widget("$id-button-$index", 'button', [
                'text' => $anchor->textContent,
                'link' => ['url' => $anchor->getAttribute('href')],
                '_css_classes' => $index === 0 ? 'attaqwa-native-gold' : 'attaqwa-native-outline',
            ]);
        }
        $widgets[] = attaqwa_element("$id-actions", 'container', ['content_width' => 'full', 'css_classes' => 'attaqwa-native-actions'], $buttons);
        $photo_id = (int) getenv('ATTAQWA_EXISTING_IMAGE');
        $widgets = [
            attaqwa_element("$id-copy", 'container', ['content_width' => 'full', 'css_classes' => 'attaqwa-native-copy'], $widgets),
            attaqwa_widget("$id-image", 'image', ['image' => ['id' => $photo_id, 'url' => wp_get_attachment_url($photo_id)], 'image_size' => 'full', '_css_classes' => 'attaqwa-native-photo']),
        ];
    }
    $classes = $id === $home_id ? 'attaqwa-native-hero attaqwa-native-home' : 'attaqwa-native-hero attaqwa-native-inner';
    $elements[0] = attaqwa_element("$id-hero", 'container', ['content_width' => 'full', 'css_classes' => $classes], $widgets);
    update_post_meta($id, '_elementor_data', wp_slash(wp_json_encode($elements)));
    delete_post_meta($id, '_elementor_css');
    delete_post_meta($id, '_elementor_element_cache');
}
