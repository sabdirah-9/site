<?php
/**
 * Prayer times from Masjidal (same request as tools/update_prayer_times.py).
 *
 * Every 3 hours: the next 60 days. Once a day: 400 days from the 1st of this month (so the
 * monthly timetable and the printed sheet are complete). The result is saved as
 * uploads/attaqwa-site/prayer-times.js (window.PRAYER_DATA = ...). If a download fails, the
 * last good file stays; if there is none, the timetable bundled with the plugin is used.
 */

defined('ABSPATH') || exit;

const ATTAQWA_MASJID_ID = 'xdy0XnAX'; // Masjid At-Taqwa on Masjidal / AthanPlus
const ATTAQWA_TZ = 'America/Detroit';

add_filter('cron_schedules', function ($s) {
    $s['attaqwa_3h'] = array('interval' => 3 * HOUR_IN_SECONDS, 'display' => 'Every 3 hours (Masjid At-Taqwa prayer times)');
    return $s;
});

function attaqwa_schedule_prayer_refresh() {
    if (!wp_next_scheduled('attaqwa_prayer_refresh')) {
        wp_schedule_event(time() + 5 * MINUTE_IN_SECONDS, 'attaqwa_3h', 'attaqwa_prayer_refresh');
    }
}
add_action('init', 'attaqwa_schedule_prayer_refresh');
add_action('attaqwa_prayer_refresh', function () { attaqwa_refresh_prayer_times(false); });
add_action('attaqwa_prayer_refresh_once', function () { attaqwa_refresh_prayer_times(true); });

function attaqwa_prayer_file() {
    $up = wp_upload_dir(null, false);
    return array(
        'path' => trailingslashit($up['basedir']) . 'attaqwa-site/prayer-times.js',
        'url'  => trailingslashit($up['baseurl']) . 'attaqwa-site/prayer-times.js',
    );
}

/** Script address and version for the prayer data: the downloaded copy, else the bundled one. */
function attaqwa_prayer_script() {
    $f = attaqwa_prayer_file();
    if (is_readable($f['path']) && filesize($f['path']) > 1000) {
        return array($f['url'], (string) filemtime($f['path']));
    }
    $bundled = ATTAQWA_DIR . 'data/prayer-times.js';
    return array(ATTAQWA_URL . 'data/prayer-times.js', is_readable($bundled) ? (string) filemtime($bundled) : ATTAQWA_VERSION);
}

/** '6:24AM' / '12:00 PM' -> '06:24' / '12:00' (24-hour), or null. */
function attaqwa_norm_time($t) {
    $t = strtoupper(str_replace(' ', '', trim((string) $t)));
    if ($t === '') {
        return null;
    }
    $d = DateTime::createFromFormat('!g:iA', $t);
    return $d ? $d->format('H:i') : null;
}

/** The days already saved, keyed by YYYY-MM-DD (empty array if none). */
function attaqwa_saved_prayer_days() {
    $f = attaqwa_prayer_file();
    if (!is_readable($f['path'])) {
        return array();
    }
    $raw = (string) file_get_contents($f['path']);
    $json = json_decode(preg_replace('/^window\.PRAYER_DATA=|;\s*$/', '', $raw), true);
    return (is_array($json) && isset($json['days']) && is_array($json['days'])) ? $json['days'] : array();
}

/**
 * Download and save prayer times. $full = the next 400 days (else the next 60, merged into
 * what is saved). Returns true on success; failures are recorded in attaqwa_prayer_state.
 */
function attaqwa_refresh_prayer_times($full = false) {
    $state = get_option('attaqwa_prayer_state', array());
    $state = is_array($state) ? $state : array();
    if (!$full && (empty($state['full_at']) || time() - (int) $state['full_at'] > DAY_IN_SECONDS)) {
        $full = true;
    }
    $tz    = new DateTimeZone(ATTAQWA_TZ);
    $today = new DateTimeImmutable('today', $tz);
    $first = $today->modify('first day of this month');
    $start = $full ? $first : $today;
    $span  = $full ? 400 : 60;
    $days  = $full ? array() : attaqwa_saved_prayer_days();

    for ($off = 0; $off < $span; $off += 60) {
        $a   = $start->modify("+$off days");
        $b   = $start->modify('+' . min($span - 1, $off + 59) . ' days');
        $url = add_query_arg(array(
            'masjid_id' => ATTAQWA_MASJID_ID,
            'from_date' => $a->format('Y-m-d'),
            'to_date'   => $b->format('Y-m-d'),
        ), 'https://masjidal.com/api/v1/time/range');
        $res = wp_remote_get($url, array('timeout' => 25, 'user-agent' => 'MasjidAtTaqwaSite/' . ATTAQWA_VERSION . '; ' . home_url('/')));
        if (is_wp_error($res) || (int) wp_remote_retrieve_response_code($res) !== 200) {
            return attaqwa_prayer_failed($state, is_wp_error($res) ? $res->get_error_message() : 'Masjidal answered HTTP ' . wp_remote_retrieve_response_code($res));
        }
        $json = json_decode(wp_remote_retrieve_body($res), true);
        $data = isset($json['data']) && is_array($json['data']) ? $json['data'] : null;
        if (!$data || empty($data['salah']) || empty($data['iqamah']) || !is_array($data['salah'])) {
            return attaqwa_prayer_failed($state, 'Masjidal sent no prayer times for ' . $a->format('Y-m-d'));
        }
        foreach ($data['salah'] as $i => $s) {
            $q = isset($data['iqamah'][$i]) ? $data['iqamah'][$i] : array();
            $d = DateTime::createFromFormat('!l, M d, Y', isset($s['date']) ? $s['date'] : '');
            if (!$d) {
                continue;
            }
            $hijri = array_map('trim', explode(',', isset($s['hijri_date']) ? $s['hijri_date'] : ''));
            $adhan = array();
            foreach (array('fajr', 'sunrise', 'zuhr', 'asr', 'maghrib', 'isha') as $k) {
                $adhan[$k] = attaqwa_norm_time(isset($s[$k]) ? $s[$k] : '');
            }
            $iqamah = array();
            foreach (array('fajr', 'zuhr', 'asr', 'maghrib', 'isha') as $k) {
                $iqamah[$k] = attaqwa_norm_time(isset($q[$k]) ? $q[$k] : '');
            }
            $jumuah = array();
            foreach (array('jummah1', 'jummah2', 'jummah3') as $k) {
                if (!empty($q[$k]) && ($t = attaqwa_norm_time($q[$k]))) {
                    $jumuah[] = $t;
                }
            }
            $days[$d->format('Y-m-d')] = array(
                'hijri'  => array('day' => (int) $hijri[0], 'month' => isset($s['hijri_month']) ? (string) $s['hijri_month'] : '', 'year' => isset($hijri[1]) ? (int) $hijri[1] : 0),
                'adhan'  => $adhan,
                'iqamah' => $iqamah,
                'jumuah' => $jumuah,
            );
        }
    }

    // keep this whole month (timetable, printed sheet) and yesterday (late-night visitors on the 1st)
    $yesterday = $today->modify('-1 day');
    $from = ($first < $yesterday ? $first : $yesterday)->format('Y-m-d');
    foreach (array_keys($days) as $k) {
        if ($k < $from) {
            unset($days[$k]);
        }
    }
    ksort($days);
    if (count($days) < 7) {
        return attaqwa_prayer_failed($state, 'Too few days in the Masjidal answer (' . count($days) . ')');
    }

    $f   = attaqwa_prayer_file();
    $dir = dirname($f['path']);
    if (!wp_mkdir_p($dir)) {
        return attaqwa_prayer_failed($state, 'Cannot create ' . $dir);
    }
    $payload = 'window.PRAYER_DATA=' . wp_json_encode(array('updated' => $today->setTimestamp(time())->format('Y-m-d\TH:i'), 'days' => $days)) . ";\n";
    $tmp = $f['path'] . '.tmp';
    if (file_put_contents($tmp, $payload) === false || !rename($tmp, $f['path'])) {
        @unlink($tmp);
        return attaqwa_prayer_failed($state, 'Cannot write ' . $f['path']);
    }
    update_option('attaqwa_prayer_state', array(
        'ok_at'   => time(),
        'full_at' => $full ? time() : (isset($state['full_at']) ? (int) $state['full_at'] : 0),
        'days'    => count($days),
        'error'   => '',
    ), false);
    return true;
}

function attaqwa_prayer_failed($state, $message) {
    $state['error']    = $message;
    $state['error_at'] = time();
    update_option('attaqwa_prayer_state', $state, false);
    return false;
}
