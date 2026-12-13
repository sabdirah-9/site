<?php
/**
 * Settings → Masjid At-Taqwa: campaign figures, announcement bar, extra Jumu'ah times.
 * Stored in the option attaqwa_settings (also editable through /wp-json/wp/v2/settings).
 */

defined('ABSPATH') || exit;

function attaqwa_defaults() {
    return array(
        'raised'             => 600000,
        'goal'               => 850000,
        'total'              => 1250000,
        'deadline'           => '',
        'announce_text'      => 'Jumu’ah is held every Friday at 12:00, 1:00 and 2:00 PM.',
        'announce_link'      => '/prayer-times/',
        'announce_link_text' => 'See prayer times',
        'announce_until'     => '',
        'jumuah_extra'       => '14:00',
        'launchgood'         => 'https://www.launchgood.com/v4/campaign/a_new_home_for_masjid_attaqwa__build_the_future_today',
        'form_emails'        => 0, // off until the site's email works again
    );
}

function attaqwa_options() {
    $saved = get_option('attaqwa_settings', array());
    return array_merge(attaqwa_defaults(), is_array($saved) ? $saved : array());
}

function attaqwa_sanitize_settings($in) {
    $in  = is_array($in) ? $in : array();
    $out = attaqwa_options();
    foreach (array('raised', 'goal', 'total') as $k) {
        if (isset($in[$k]) && $in[$k] !== '') {
            $out[$k] = max(0, (int) preg_replace('/[^0-9]/', '', (string) $in[$k]));
        }
    }
    foreach (array('deadline', 'announce_until') as $k) {
        if (isset($in[$k])) {
            $v = trim((string) $in[$k]);
            $out[$k] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
        }
    }
    foreach (array('announce_text', 'announce_link_text') as $k) {
        if (isset($in[$k])) {
            $out[$k] = sanitize_text_field($in[$k]);
        }
    }
    foreach (array('announce_link', 'launchgood') as $k) {
        if (isset($in[$k])) {
            $v = trim((string) $in[$k]);
            $out[$k] = ($v !== '' && $v[0] === '/') ? '/' . ltrim(sanitize_text_field($v), '/') : esc_url_raw($v);
        }
    }
    if (isset($in['form_emails'])) {
        $out['form_emails'] = empty($in['form_emails']) ? 0 : 1;
    }
    if (isset($in['jumuah_extra'])) {
        $times = array();
        foreach (preg_split('/[\s,]+/', (string) $in['jumuah_extra']) as $t) {
            if (preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $t)) {
                $times[] = str_pad($t, 5, '0', STR_PAD_LEFT);
            }
        }
        $out['jumuah_extra'] = implode(', ', $times);
    }
    return $out;
}

add_action('init', function () {
    $props = array();
    foreach (attaqwa_defaults() as $k => $v) {
        $props[$k] = array('type' => is_int($v) ? 'integer' : 'string');
    }
    register_setting('attaqwa', 'attaqwa_settings', array(
        'type'              => 'object',
        'description'       => 'Masjid At-Taqwa site settings',
        'sanitize_callback' => 'attaqwa_sanitize_settings',
        'default'           => attaqwa_defaults(),
        'show_in_rest'      => array('schema' => array('type' => 'object', 'properties' => $props)),
    ));
});

/** The settings the page script reads (window.ATTAQWA_SETTINGS). */
function attaqwa_js_settings() {
    $o    = attaqwa_options();
    $link = $o['announce_link'];
    if ($link !== '' && $link[0] === '/') {
        $link = home_url($link);
    }
    return array(
        'campaign'     => array('raised' => (int) $o['raised'], 'goal' => (int) $o['goal'], 'total' => (int) $o['total'], 'deadline' => $o['deadline']),
        'announcement' => array('text' => $o['announce_text'], 'link' => $link, 'linkText' => $o['announce_link_text'], 'until' => $o['announce_until']),
        'jumuahExtra'  => array_values(array_filter(array_map('trim', explode(',', $o['jumuah_extra'])))),
        'launchgood'   => $o['launchgood'],
        'assets'       => ATTAQWA_URL . 'assets/',
    );
}

/* ---------- admin page ---------- */

add_action('admin_menu', function () {
    add_options_page('Masjid At-Taqwa', 'Masjid At-Taqwa', 'manage_options', 'attaqwa-site', 'attaqwa_settings_page');
});

add_action('admin_post_attaqwa_refresh_prayer', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Not allowed.');
    }
    check_admin_referer('attaqwa_refresh_prayer');
    attaqwa_refresh_prayer_times(true);
    wp_safe_redirect(admin_url('options-general.php?page=attaqwa-site&refreshed=1'));
    exit;
});

function attaqwa_settings_page() {
    $o     = attaqwa_options();
    $state = get_option('attaqwa_prayer_state', array());
    $field = function ($key, $label, $help = '', $type = 'text') use ($o) {
        printf(
            '<tr><th scope="row"><label for="attaqwa-%1$s">%2$s</label></th><td><input type="%5$s" class="regular-text" id="attaqwa-%1$s" name="attaqwa_settings[%1$s]" value="%3$s">%4$s</td></tr>',
            esc_attr($key), esc_html($label), esc_attr((string) $o[$key]), $help ? '<p class="description">' . esc_html($help) . '</p>' : '', esc_attr($type)
        );
    };
    echo '<div class="wrap"><h1>Masjid At-Taqwa</h1>';
    if (isset($_GET['refreshed'])) {
        echo '<div class="notice notice-info"><p>Prayer times refresh finished. See the status below.</p></div>';
    }
    echo '<form method="post" action="options.php">';
    settings_fields('attaqwa');
    echo '<h2>Expansion campaign</h2><table class="form-table" role="presentation">';
    $field('raised', 'Raised so far ($)', 'Shown on Home, Expansion and Donate.', 'number');
    $field('goal', 'Next goal ($)', '', 'number');
    $field('total', 'Total property amount ($)', '', 'number');
    $field('deadline', 'Deadline (optional)', 'YYYY-MM-DD. Leave empty for no countdown.');
    echo '</table><h2>Announcement bar</h2><table class="form-table" role="presentation">';
    $field('announce_text', 'Text', 'Leave empty to hide the bar. Visitors can dismiss it; new text shows again.');
    $field('announce_link', 'Link (optional)', 'For example /prayer-times/ or a full address.');
    $field('announce_link_text', 'Link text');
    $field('announce_until', 'Show until (optional)', 'YYYY-MM-DD. The bar hides itself after this day.');
    echo '</table><h2>Prayer times</h2><table class="form-table" role="presentation">';
    $field('jumuah_extra', 'Extra Jumu’ah times', 'Times not yet in Masjidal, 24-hour, comma separated (e.g. 14:00).');
    $field('launchgood', 'LaunchGood campaign address', 'Backup way to give online.');
    echo '</table><h2>Forms</h2><table class="form-table" role="presentation"><tr><th scope="row">Contact form and sign-up</th><td>';
    echo '<input type="hidden" name="attaqwa_settings[form_emails]" value="0">';
    printf('<label><input type="checkbox" name="attaqwa_settings[form_emails]" value="1"%s> Email each entry</label>', checked(!empty($o['form_emails']), true, false));
    echo '<p class="description">Every entry is saved under Elementor → Submissions. Turn this on only once the site can send email again (WP Mail SMTP → Email Test); while email fails, visitors would see an error.</p></td></tr></table>';
    submit_button();
    echo '</form>';

    echo '<h2>Prayer times from Masjidal</h2><p>';
    if (!empty($state['ok_at'])) {
        printf('Last updated %s ago; %d days of times saved.', esc_html(human_time_diff((int) $state['ok_at'])), (int) $state['days']);
    } else {
        echo 'Not downloaded yet; the bundled timetable is used until then.';
    }
    if (!empty($state['error'])) {
        printf(' <strong>Last attempt failed:</strong> %s', esc_html($state['error']));
    }
    echo '</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('attaqwa_refresh_prayer');
    echo '<input type="hidden" name="action" value="attaqwa_refresh_prayer">';
    submit_button('Refresh prayer times now', 'secondary', 'submit', false);
    echo '</form>';

    echo '<h2>Pages</h2><ul>';
    foreach (attaqwa_specs()['pages'] as $spec) {
        $id = attaqwa_find_page($spec['key']);
        if ($id) {
            printf('<li>%s: <a href="%s">view</a> · <a href="%s">edit</a> (%s)</li>', esc_html($spec['title']), esc_url(get_permalink($id)),
                esc_url(admin_url('post.php?post=' . $id . '&action=elementor')), esc_html(get_post_status($id)));
        } else {
            printf('<li>%s: not built yet</li>', esc_html($spec['title']));
        }
    }
    echo '</ul></div>';
}
