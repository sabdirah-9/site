<?php
/**
 * Builds the new pages and the two forms inside WordPress.
 *
 * Pages: one Elementor container + HTML widget per section of the static site, so each
 * page renders exactly like new-site/ and stays editable in Elementor. New pages are
 * Private with temporary addresses (new-home, new-about, ...). Existing pages, menus,
 * the front page and the link format are never touched here.
 *
 * Forms: the Contact form and the footer sign-up are Elementor Pro form widgets saved as
 * templates, shown in the page by the template's slots. Where entries go (emails,
 * "actions after submit") is copied from today's forms. Entries are always saved
 * (Elementor → Submissions); the email step runs only while Settings → Masjid At-Taqwa
 * → "Email each entry" is on, because a failed email shows visitors an error.
 */

defined('ABSPATH') || exit;

/** Elementor elements for one page spec. */
function attaqwa_page_elements($spec) {
    $elements = array();
    foreach ($spec['sections'] as $i => $section) {
        $elements[] = array(
            'id'       => attaqwa_el_id($spec['key'] . '-section-' . $i),
            'elType'   => 'container',
            'isInner'  => false,
            'settings' => array('content_width' => 'full', 'css_classes' => 'attaqwa-section', '_title' => $section['label']),
            'elements' => array(array(
                'id'         => attaqwa_el_id($spec['key'] . '-html-' . $i),
                'elType'     => 'widget',
                'widgetType' => 'html',
                'isInner'    => false,
                'settings'   => array('html' => attaqwa_fill_placeholders($section['html']), '_title' => $section['label']),
                'elements'   => array(),
            )),
        );
    }
    return $elements;
}

/** Plain text of a page, stored as post_content for site search and excerpts. */
function attaqwa_page_text($spec) {
    $text = '';
    foreach ($spec['sections'] as $section) {
        $html  = preg_replace('~<(script|style|iframe)\b.*?</\1>~is', '', $section['html']);
        $text .= trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($html))) . "\n\n";
    }
    return trim($text);
}

function attaqwa_save_elementor_meta($id, $elements, $type) {
    update_post_meta($id, '_elementor_edit_mode', 'builder');
    update_post_meta($id, '_elementor_template_type', $type);
    update_post_meta($id, '_elementor_version', defined('ELEMENTOR_VERSION') ? ELEMENTOR_VERSION : '');
    update_post_meta($id, '_elementor_data', wp_slash(wp_json_encode($elements)));
    // Elementor rebuilds these from _elementor_data on the next view
    delete_post_meta($id, '_elementor_css');
    delete_post_meta($id, '_elementor_element_cache');
    delete_post_meta($id, '_elementor_page_assets');
}

/**
 * Create or refresh the seven pages and the two form templates. Safe to run again: it finds
 * its own pages by their _attaqwa_page key and keeps their address and status.
 *
 * $args: status        'private' (default) for new pages; 'publish' only for a local preview
 *        sources       ['contact' => ['post' => ID, 'element' => 'abc1234'], 'signup' => [...]]
 *                      today's forms, to copy where entries go
 */
function attaqwa_build_drafts($args = array()) {
    $args = wp_parse_args($args, array('status' => 'private', 'sources' => array()));
    if (!in_array($args['status'], array('private', 'draft', 'publish'), true)) {
        return new WP_Error('attaqwa_status', 'status must be private, draft or publish');
    }
    if (!attaqwa_specs()['pages']) {
        return new WP_Error('attaqwa_specs', 'data/pages.json is missing: rebuild the plugin with tools/make_wordpress.py');
    }
    $report = array('pages' => array(), 'forms' => array(), 'version' => attaqwa_specs()['version']);

    foreach (array('contact', 'signup') as $which) {
        $src  = isset($args['sources'][$which]) ? (array) $args['sources'][$which] : array();
        $form = attaqwa_save_form_template($which, $src);
        if (is_wp_error($form)) {
            return $form;
        }
        $report['forms'][$which] = $form;
    }

    foreach (attaqwa_specs()['pages'] as $spec) {
        $existing = attaqwa_find_page($spec['key']);
        $postarr  = array(
            'post_type'      => 'page',
            'post_title'     => $spec['title'],
            'post_content'   => attaqwa_page_text($spec),
            'menu_order'     => (int) $spec['order'],
            'comment_status' => 'closed',
            'ping_status'    => 'closed',
        );
        if ($existing) {
            // wp_update_post keeps everything not given here: address, status, date, author
            $postarr['ID'] = $existing;
            $id = wp_update_post(wp_slash($postarr), true);
        } else {
            $postarr['post_status'] = $args['status'];
            $postarr['post_name']   = $spec['draft_slug'];
            $id = wp_insert_post(wp_slash($postarr), true);
        }
        if (is_wp_error($id)) {
            return $id;
        }
        update_post_meta($id, '_attaqwa_page', $spec['key']);
        update_post_meta($id, '_attaqwa_doc_title', $spec['doc_title']);
        update_post_meta($id, '_attaqwa_description', $spec['description']);
        update_post_meta($id, '_wp_page_template', 'default');
        attaqwa_save_elementor_meta($id, attaqwa_page_elements($spec), 'wp-page');
        $report['pages'][] = array(
            'key'    => $spec['key'],
            'id'     => $id,
            'slug'   => get_post_field('post_name', $id),
            'status' => get_post_status($id),
            'action' => $existing ? 'updated' : 'created',
        );
    }
    update_option('attaqwa_built', array('at' => time(), 'version' => $report['version']), false);
    return $report;
}

/** Settings of a form widget inside an Elementor document, or null. */
function attaqwa_find_form_settings($post_id, $element_id) {
    $data = json_decode((string) get_post_meta((int) $post_id, '_elementor_data', true), true);
    $stack = is_array($data) ? $data : array();
    while ($stack) {
        $el = array_shift($stack);
        if (!is_array($el)) {
            continue;
        }
        if (isset($el['id'], $el['widgetType']) && $el['id'] === $element_id && $el['widgetType'] === 'form') {
            return isset($el['settings']) && is_array($el['settings']) ? $el['settings'] : array();
        }
        if (!empty($el['elements']) && is_array($el['elements'])) {
            $stack = array_merge($stack, $el['elements']);
        }
    }
    return null;
}

/** The form widget for the Contact page or the footer sign-up. */
function attaqwa_form_widget($which, $source) {
    if ($which === 'contact') {
        $fields = array(
            array('_id' => 'f_name', 'custom_id' => 'name', 'field_type' => 'text', 'field_label' => 'Name', 'required' => 'true', 'width' => '100'),
            array('_id' => 'f_email', 'custom_id' => 'email', 'field_type' => 'email', 'field_label' => 'Email', 'required' => 'true', 'width' => '100'),
            array('_id' => 'f_subject', 'custom_id' => 'subject', 'field_type' => 'text', 'field_label' => 'Subject', 'required' => '', 'width' => '100'),
            array('_id' => 'f_message', 'custom_id' => 'message', 'field_type' => 'textarea', 'field_label' => 'Message', 'required' => 'true', 'rows' => 5, 'width' => '100'),
        );
        // today's Contact form uses Elementor's reCAPTCHA v3; keep it when the site has its keys
        if (get_option('elementor_pro_recaptcha_v3_site_key') && get_option('elementor_pro_recaptcha_v3_secret_key')) {
            // badge inline under the form, so it never sits on top of the phone action bar
            $fields[] = array('_id' => 'f_captcha', 'custom_id' => 'recaptcha', 'field_type' => 'recaptcha_v3', 'recaptcha_badge' => 'inline', 'width' => '100');
        }
        $settings = array(
            'form_name'       => 'Contact (new site)',
            'form_fields'     => $fields,
            'button_text'     => 'Send message',
            'button_size'     => 'md',
            'success_message' => 'Thank you. We have received your message.',
            'email_to'        => get_option('admin_email'),
            'email_subject'   => 'New message from the website',
            'email_reply_to'  => 'email', // "Reply" in the email answers the visitor
        );
    } else {
        $settings = array(
            'form_name'       => 'Stay connected (new site)',
            'form_fields'     => array(
                // its own id: the Contact page shows both forms, and HTML ids must not repeat
                array('_id' => 'f_email', 'custom_id' => 'signup_email', 'field_type' => 'email', 'field_label' => 'Email address', 'placeholder' => 'Your email', 'required' => 'true', 'width' => '100'),
            ),
            'show_labels'     => '',
            'button_text'     => 'Join',
            'button_size'     => 'md',
            'success_message' => 'Thank you for joining.',
            'email_to'        => get_option('admin_email'),
            'email_subject'   => 'New sign-up from the website',
            'email_reply_to'  => 'signup_email',
        );
    }
    // a hidden field that only spam robots fill in (Elementor then rejects the entry);
    // a different name in each form, as both can be on one page and HTML ids must not repeat
    $settings['form_fields'][] = array('_id' => 'f_trap', 'custom_id' => $which === 'contact' ? 'website' : 'homepage', 'field_type' => 'honeypot', 'width' => '100');
    $settings += array(
        'custom_messages'        => 'yes',
        'error_message'          => 'Sorry, that did not go through. Please try again, or email info@masjidattaqwa.org.',
        'server_message'         => 'Sorry, that did not go through. Please try again, or email info@masjidattaqwa.org.',
        'invalid_message'        => 'Please check the form and try again.',
        'required_field_message' => 'Please fill in this field.',
    );
    // Where entries go: copied from today's form (emails, extra actions), never its styling.
    $copied = array();
    if (!empty($source['post']) && !empty($source['element'])) {
        $old = attaqwa_find_form_settings($source['post'], (string) $source['element']);
        if ($old === null) {
            return new WP_Error('attaqwa_source', sprintf('No form %s in post %d', $source['element'], $source['post']));
        }
        foreach ($old as $k => $v) {
            if ($k === 'submit_actions' || strpos($k, 'email_') === 0) {
                $settings[$k] = $v;
                $copied[] = $k;
            }
        }
    }
    // today's Contact form has no list, so it runs Elementor's defaults: email + save
    $actions = isset($settings['submit_actions']) && is_array($settings['submit_actions']) ? $settings['submit_actions'] : array('email', 'save-to-database');
    if (!in_array('save-to-database', $actions, true)) {
        $actions[] = 'save-to-database';
    }
    $settings['submit_actions'] = array_values($actions);
    return array(
        'widget' => array(
            'id'         => attaqwa_el_id($which . '-form'),
            'elType'     => 'widget',
            'widgetType' => 'form',
            'isInner'    => false,
            'settings'   => $settings,
            'elements'   => array(),
        ),
        'copied' => $copied,
    );
}

/** Create or refresh the Elementor template holding one form. */
function attaqwa_save_form_template($which, $source) {
    $built = attaqwa_form_widget($which, $source);
    if (is_wp_error($built)) {
        return $built;
    }
    $existing = get_posts(array(
        'post_type' => 'elementor_library', 'post_status' => 'any', 'meta_key' => '_attaqwa_part',
        'meta_value' => $which, 'numberposts' => 1, 'fields' => 'ids', 'suppress_filters' => true,
    ));
    $postarr = array(
        'post_type'   => 'elementor_library',
        'post_status' => 'publish',
        'post_title'  => $which === 'contact' ? 'Contact form (new site)' : 'Stay connected sign-up (new site)',
    );
    if ($existing) {
        $postarr['ID'] = (int) $existing[0];
        $id = wp_update_post(wp_slash($postarr), true);
    } else {
        $id = wp_insert_post(wp_slash($postarr), true);
    }
    if (is_wp_error($id)) {
        return $id;
    }
    $elements = array(array(
        'id'       => attaqwa_el_id($which . '-form-box'),
        'elType'   => 'container',
        'isInner'  => false,
        'settings' => array('content_width' => 'full', 'css_classes' => 'attaqwa-form-box'),
        'elements' => array($built['widget']),
    ));
    update_post_meta($id, '_attaqwa_part', $which);
    attaqwa_save_elementor_meta($id, $elements, 'section');
    if (taxonomy_exists('elementor_library_type')) {
        wp_set_object_terms($id, 'section', 'elementor_library_type');
    }
    return array(
        'id'      => $id,
        'element' => $built['widget']['id'],
        'actions' => $built['widget']['settings']['submit_actions'],
        'copied'  => $built['copied'],
    );
}

/** Template ID of a form ('contact' or 'signup'), 0 if not built. */
function attaqwa_form_template_id($which) {
    $ids = get_posts(array(
        'post_type' => 'elementor_library', 'post_status' => 'publish', 'meta_key' => '_attaqwa_part',
        'meta_value' => $which, 'numberposts' => 1, 'fields' => 'ids', 'suppress_filters' => true,
    ));
    return $ids ? (int) $ids[0] : 0;
}

/**
 * When one of our two forms is sent: always save the entry; send the email only while
 * "Email each entry" is on. (If the site cannot send email, Elementor would otherwise show
 * the visitor an error even though the entry was saved.)
 */
add_filter('elementor_pro/forms/submit_actions', function ($actions, $record) {
    if (!is_array($actions) || !is_object($record) || !method_exists($record, 'get_form_settings')) {
        return $actions;
    }
    $post = (int) $record->get_form_settings('form_post_id');
    if (!$post || get_post_meta($post, '_attaqwa_part', true) === '') {
        return $actions; // not one of ours
    }
    if (!in_array('save-to-database', $actions, true)) {
        $actions[] = 'save-to-database';
    }
    if (empty(attaqwa_options()['form_emails'])) {
        $actions = array_values(array_diff($actions, array('email', 'email2')));
    }
    return $actions;
}, 10, 2);
