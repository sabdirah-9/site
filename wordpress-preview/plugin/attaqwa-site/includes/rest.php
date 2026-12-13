<?php
/**
 * Admin-only REST routes under /wp-json/attaqwa/v1/ (Administrators only, e.g. with an
 * Application Password). Nothing here is reachable by visitors.
 *
 *   GET  status                 pages, forms, switch, prayer times, preview link
 *   POST drafts                 build or refresh the new pages (Private) and the two forms
 *   POST preview-link           new secret link for the drafts (DELETE revokes it)
 *   POST switch                 {confirm: "switch", dry_run}   new pages take the real addresses
 *   POST rollback               {confirm: "rollback", dry_run} put everything back
 *   POST prayer-times/refresh   download prayer times from Masjidal now
 *   POST flush                  clear Elementor CSS and page caches
 */

defined('ABSPATH') || exit;

add_action('rest_api_init', function () {
    $admin = function () {
        return current_user_can('manage_options');
    };
    $ns = 'attaqwa/v1';

    register_rest_route($ns, '/status', array(
        'methods' => 'GET', 'permission_callback' => $admin, 'callback' => 'attaqwa_rest_status',
    ));

    $source = array(
        'type' => 'object',
        'properties' => array('post' => array('type' => 'integer'), 'element' => array('type' => 'string', 'pattern' => '^[a-z0-9]{6,10}$')),
    );
    register_rest_route($ns, '/drafts', array(
        'methods' => 'POST', 'permission_callback' => $admin,
        'args' => array(
            'contact_source' => $source,
            'signup_source'  => $source,
            'status'         => array('type' => 'string', 'enum' => array('private', 'draft', 'publish'), 'default' => 'private'),
        ),
        'callback' => function ($req) {
            $sources = array();
            foreach (array('contact', 'signup') as $which) {
                $src = $req->get_param($which . '_source');
                if (is_array($src) && !empty($src['post']) && !empty($src['element'])) {
                    $sources[$which] = array('post' => (int) $src['post'], 'element' => (string) $src['element']);
                }
            }
            $report = attaqwa_build_drafts(array('status' => $req->get_param('status'), 'sources' => $sources));
            if (is_wp_error($report)) {
                return $report;
            }
            $report['flushed'] = attaqwa_flush_caches();
            return $report;
        },
    ));

    register_rest_route($ns, '/preview-link', array(
        array(
            'methods' => 'POST', 'permission_callback' => $admin,
            'args' => array('days' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 30, 'default' => 14)),
            'callback' => function ($req) {
                $token = attaqwa_new_preview_token((int) $req->get_param('days'));
                $links = array();
                foreach (attaqwa_specs()['pages'] as $spec) {
                    $id = attaqwa_find_page($spec['key']);
                    if ($id) {
                        $links[$spec['key']] = add_query_arg('attaqwa_preview', $token, get_permalink($id));
                    }
                }
                $p = get_option('attaqwa_preview', array());
                return array('expires' => gmdate('c', (int) $p['expires']), 'links' => $links);
            },
        ),
        array(
            'methods' => 'DELETE', 'permission_callback' => $admin,
            'callback' => function () {
                delete_option('attaqwa_preview');
                return array('revoked' => true);
            },
        ),
    ));

    register_rest_route($ns, '/switch', array(
        'methods' => 'POST', 'permission_callback' => $admin,
        'args' => array(
            'confirm' => array('type' => 'string', 'default' => ''),
            'dry_run' => array('type' => 'boolean', 'default' => true),
        ),
        'callback' => function ($req) {
            $dry = (bool) $req->get_param('dry_run');
            if (!$dry && $req->get_param('confirm') !== 'switch') {
                return new WP_Error('attaqwa_confirm', 'Send confirm: "switch" together with dry_run: false.', array('status' => 400));
            }
            return attaqwa_switch($dry);
        },
    ));

    register_rest_route($ns, '/rollback', array(
        'methods' => 'POST', 'permission_callback' => $admin,
        'args' => array(
            'confirm' => array('type' => 'string', 'default' => ''),
            'dry_run' => array('type' => 'boolean', 'default' => true),
        ),
        'callback' => function ($req) {
            $dry = (bool) $req->get_param('dry_run');
            if (!$dry && $req->get_param('confirm') !== 'rollback') {
                return new WP_Error('attaqwa_confirm', 'Send confirm: "rollback" together with dry_run: false.', array('status' => 400));
            }
            return attaqwa_rollback($dry);
        },
    ));

    register_rest_route($ns, '/prayer-times/refresh', array(
        'methods' => 'POST', 'permission_callback' => $admin,
        'args' => array('full' => array('type' => 'boolean', 'default' => true)),
        'callback' => function ($req) {
            $ok = attaqwa_refresh_prayer_times((bool) $req->get_param('full'));
            list($url) = attaqwa_prayer_script();
            return array('ok' => $ok, 'state' => get_option('attaqwa_prayer_state', array()), 'script' => $url);
        },
    ));

    register_rest_route($ns, '/flush', array(
        'methods' => 'POST', 'permission_callback' => $admin,
        'callback' => function () {
            return array('flushed' => attaqwa_flush_caches());
        },
    ));
});

function attaqwa_rest_status() {
    $pages = array();
    foreach (attaqwa_specs()['pages'] as $spec) {
        $id = attaqwa_find_page($spec['key']);
        $pages[] = array(
            'key' => $spec['key'], 'id' => $id, 'title' => $spec['title'],
            'slug' => $id ? get_post_field('post_name', $id) : null,
            'status' => $id ? get_post_status($id) : null,
            'link' => $id ? get_permalink($id) : null,
        );
    }
    $forms = array();
    foreach (array('contact', 'signup') as $which) {
        $id = attaqwa_form_template_id($which);
        $actions = null;
        if ($id) {
            $data = json_decode((string) get_post_meta($id, '_elementor_data', true), true);
            $actions = isset($data[0]['elements'][0]['settings']['submit_actions']) ? $data[0]['elements'][0]['settings']['submit_actions'] : null;
        }
        $forms[$which] = array('id' => $id, 'actions' => $actions);
    }
    $preview = get_option('attaqwa_preview', array());
    $switch  = get_option('attaqwa_switch_state', array());
    return array(
        'plugin'   => array('version' => ATTAQWA_VERSION, 'build' => ATTAQWA_BUILD, 'pages_version' => attaqwa_specs()['version']),
        'elementor' => defined('ELEMENTOR_VERSION') ? ELEMENTOR_VERSION : null,
        'elementor_pro' => defined('ELEMENTOR_PRO_VERSION') ? ELEMENTOR_PRO_VERSION : null,
        'pages'    => $pages,
        'forms'    => $forms,
        'front'    => array('show_on_front' => get_option('show_on_front'), 'page_on_front' => (int) get_option('page_on_front')),
        'switch'   => array(
            'switched' => !empty($switch['switched']),
            'at' => !empty($switch['at']) ? gmdate('c', (int) $switch['at']) : null,
            'rolled_back_at' => !empty($switch['rolled_back_at']) ? gmdate('c', (int) $switch['rolled_back_at']) : null,
            'redirects' => isset($switch['redirects']) ? $switch['redirects'] : array(),
        ),
        'plan'     => attaqwa_is_switched() ? null : attaqwa_switch_plan(),
        'prayer'   => get_option('attaqwa_prayer_state', array()),
        'prayer_next_refresh' => wp_next_scheduled('attaqwa_prayer_refresh') ? gmdate('c', wp_next_scheduled('attaqwa_prayer_refresh')) : null,
        'preview'  => array('active' => !empty($preview['expires']) && time() < (int) $preview['expires'], 'expires' => !empty($preview['expires']) ? gmdate('c', (int) $preview['expires']) : null),
        'settings' => attaqwa_options(),
    );
}
