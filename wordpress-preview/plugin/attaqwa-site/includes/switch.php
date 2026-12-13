<?php
/**
 * The switch: the new pages take the real addresses and the old ones step aside, kept
 * private for rollback. Rollback puts everything back exactly as it was recorded.
 *
 * Old pages that share an address with a new one (about, programs, contact, donate,
 * expansion) move to old-<address> and become Private. Old page 38 (/home/) becomes
 * Private and /home/ redirects to the new homepage. Nothing is deleted. Everything the
 * switch changes is recorded in the option attaqwa_switch_state, which rollback reads.
 */

defined('ABSPATH') || exit;

/** True once the new pages have taken over the real addresses (and not rolled back). */
function attaqwa_is_switched() {
    $state = get_option('attaqwa_switch_state', array());
    return !empty($state['switched']);
}

/** Addresses of old pages with no new page of the same name: redirect here after the switch. */
function attaqwa_retired_redirects() {
    return array('home' => '/');
}

/** Old pages that stand in the new pages' way (same address), or that retire (/home/). */
function attaqwa_switch_plan() {
    $plan = array('ready' => true, 'problems' => array(), 'new' => array(), 'old' => array(), 'front' => array());
    $specs = attaqwa_specs()['pages'];
    if (!$specs) {
        $plan['ready'] = false;
        $plan['problems'][] = 'data/pages.json is missing.';
        return $plan;
    }
    $new_ids = array();
    foreach ($specs as $spec) {
        $id = attaqwa_find_page($spec['key']);
        if (!$id) {
            $plan['ready'] = false;
            $plan['problems'][] = 'New page "' . $spec['title'] . '" is not built yet (run the drafts step).';
            continue;
        }
        $new_ids[] = $id;
        $plan['new'][] = array(
            'key' => $spec['key'], 'id' => $id, 'title' => $spec['title'],
            'from' => get_post_field('post_name', $id) . ' (' . get_post_status($id) . ')',
            'to'   => $spec['slug'] . ' (publish)',
            'front' => $spec['key'] === 'index',
        );
    }
    $slugs = array();
    foreach ($specs as $spec) {
        if ($spec['slug'] !== '') {
            $slugs[] = $spec['slug'];
        }
    }
    $slugs = array_unique(array_merge($slugs, array_keys(attaqwa_retired_redirects())));
    foreach ($slugs as $slug) {
        $found = get_posts(array(
            'post_type' => 'page', 'name' => $slug, 'post_status' => array('publish', 'private', 'draft', 'pending', 'future'),
            'numberposts' => 5, 'suppress_filters' => true,
        ));
        foreach ($found as $p) {
            if (in_array((int) $p->ID, $new_ids, true) || get_post_meta($p->ID, '_attaqwa_page', true) !== '') {
                continue;
            }
            if ((int) $p->post_parent !== 0) {
                continue; // child pages have a different address
            }
            $plan['old'][] = array(
                'id' => (int) $p->ID, 'title' => $p->post_title,
                'from' => $p->post_name . ' (' . $p->post_status . ')',
                'to'   => attaqwa_old_slug($p->post_name) . ' (private)',
                'redirect' => isset(attaqwa_retired_redirects()[$slug]) ? attaqwa_retired_redirects()[$slug] : '',
            );
        }
    }
    $plan['front'] = array(
        'show_on_front' => get_option('show_on_front'),
        'page_on_front' => (int) get_option('page_on_front'),
        'page_for_posts' => (int) get_option('page_for_posts'),
    );
    $front = (int) get_option('page_on_front');
    if ($front && !in_array($front, $new_ids, true)) {
        $listed = false;
        foreach ($plan['old'] as $o) {
            $listed = $listed || $o['id'] === $front;
        }
        if (!$listed) {
            // today's front page has an address no new page takes: it still steps aside
            $p = get_post($front);
            if ($p && $p->post_type === 'page') {
                $plan['old'][] = array(
                    'id' => $front, 'title' => $p->post_title,
                    'from' => $p->post_name . ' (' . $p->post_status . ')',
                    'to' => attaqwa_old_slug($p->post_name) . ' (private)',
                    'redirect' => '/',
                );
            }
        }
    }
    $state = get_option('attaqwa_switch_state', array());
    if (!empty($state['switched'])) {
        $plan['ready'] = false;
        $plan['problems'][] = 'The site is already switched (at ' . gmdate('Y-m-d H:i', (int) $state['at']) . ' UTC). Roll back first.';
    }
    return $plan;
}

function attaqwa_old_slug($slug) {
    return 'old-' . preg_replace('/^old-/', '', $slug);
}

/** Change a page's address and status without touching anything else (no revision, no date change). */
function attaqwa_move_page($id, $slug, $status) {
    global $wpdb;
    $wpdb->update($wpdb->posts, array('post_name' => $slug, 'post_status' => $status), array('ID' => (int) $id));
    clean_post_cache((int) $id);
}

/**
 * Do the switch. $dry_run = only report what would happen.
 * Returns the plan (with 'done' => true) or a WP_Error; on any failure it rolls back.
 */
function attaqwa_switch($dry_run = false) {
    $plan = attaqwa_switch_plan();
    if (!$plan['ready'] || $dry_run) {
        $plan['done'] = false;
        return $plan;
    }
    $state = array(
        'switched'  => true,
        'at'        => time(),
        'front'     => $plan['front'],
        'pages'     => array(), // id => [post_name, post_status] before the switch
        'redirects' => array(),
    );
    foreach ($plan['old'] as $o) {
        $p = get_post($o['id']);
        $state['pages'][$o['id']] = array($p->post_name, $p->post_status);
    }
    foreach ($plan['new'] as $n) {
        $p = get_post($n['id']);
        $state['pages'][$n['id']] = array($p->post_name, $p->post_status);
    }
    update_option('attaqwa_switch_state', $state, false); // saved first, so a crash can still be rolled back

    foreach ($plan['old'] as $o) {
        attaqwa_move_page($o['id'], attaqwa_old_slug(get_post_field('post_name', $o['id'])), 'private');
        if ($o['redirect'] !== '') {
            $state['redirects'][preg_replace('/^old-/', '', get_post_field('post_name', $o['id']))] = $o['redirect'];
        }
    }
    $front_id = 0;
    foreach ($plan['new'] as $n) {
        $spec = attaqwa_spec($n['key']);
        attaqwa_move_page($n['id'], $spec['slug'] !== '' ? $spec['slug'] : 'home', 'publish');
        if ($n['front']) {
            $front_id = $n['id'];
        }
    }
    foreach ($plan['new'] as $n) {
        $spec = attaqwa_spec($n['key']);
        $want = $spec['slug'] !== '' ? $spec['slug'] : 'home';
        if (get_post_field('post_name', $n['id']) !== $want || get_post_status($n['id']) !== 'publish') {
            attaqwa_rollback();
            return new WP_Error('attaqwa_switch', 'Page "' . $spec['title'] . '" did not take its address; everything was put back.');
        }
    }
    if (!$front_id) {
        attaqwa_rollback();
        return new WP_Error('attaqwa_switch', 'No new homepage found; everything was put back.');
    }
    update_option('show_on_front', 'page');
    update_option('page_on_front', $front_id);
    $state['redirects'] = array_merge(attaqwa_retired_redirects(), $state['redirects']);
    update_option('attaqwa_switch_state', $state, false);
    flush_rewrite_rules(false);
    $plan['flushed'] = attaqwa_flush_caches();
    $plan['done'] = true;
    $plan['state'] = $state;
    return $plan;
}

/** Put every page back to its recorded address and status, and restore the front page. */
function attaqwa_rollback($dry_run = false) {
    $state = get_option('attaqwa_switch_state', array());
    if (empty($state['switched'])) {
        return new WP_Error('attaqwa_rollback', 'Nothing to roll back: the site is not switched.', array('status' => 409));
    }
    $report = array('pages' => array(), 'front' => $state['front'], 'done' => false);
    // new pages first, so the real addresses are free again before old pages take them back
    $ids = array_keys($state['pages']);
    usort($ids, function ($a, $b) {
        return (int) (get_post_meta($b, '_attaqwa_page', true) !== '') - (int) (get_post_meta($a, '_attaqwa_page', true) !== '');
    });
    foreach ($ids as $id) {
        list($name, $status) = $state['pages'][$id];
        $report['pages'][] = array('id' => (int) $id, 'to' => $name . ' (' . $status . ')');
        if (!$dry_run && get_post((int) $id)) {
            attaqwa_move_page($id, $name, $status);
        }
    }
    if ($dry_run) {
        return $report;
    }
    foreach (array('show_on_front', 'page_on_front', 'page_for_posts') as $k) {
        if (isset($state['front'][$k])) {
            update_option($k, $state['front'][$k]);
        }
    }
    $state['switched'] = false;
    $state['rolled_back_at'] = time();
    update_option('attaqwa_switch_state', $state, false);
    flush_rewrite_rules(false);
    $report['flushed'] = attaqwa_flush_caches();
    $report['done'] = true;
    return $report;
}

/** After the switch: /home/ (and other retired addresses) go to their new place. */
add_action('template_redirect', function () {
    if (!is_404()) {
        return;
    }
    $state = get_option('attaqwa_switch_state', array());
    if (empty($state['switched']) || empty($state['redirects'])) {
        return;
    }
    $path = trim((string) wp_parse_url(add_query_arg(array()), PHP_URL_PATH), '/');
    $base = trim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
    if ($base !== '' && strpos($path, $base) === 0) {
        $path = trim(substr($path, strlen($base)), '/');
    }
    if (isset($state['redirects'][$path])) {
        wp_safe_redirect(home_url($state['redirects'][$path]), 301, 'Masjid At-Taqwa site');
        exit;
    }
}, 1);
