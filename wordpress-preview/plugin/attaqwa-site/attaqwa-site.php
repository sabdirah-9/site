<?php
/**
 * Plugin Name:       Masjid At-Taqwa Site
 * Description:       The new masjidattaqwa.org design: page template, header and footer, live prayer times from Masjidal, and campaign and announcement settings. Also builds the new pages as private drafts and switches the site over to them, reversibly.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Masjid At-Taqwa
 * License:           GPL-2.0-or-later
 * Text Domain:       attaqwa-site
 *
 * Built by tools/make_wordpress.py from the static site in new-site/. Do not edit the copy
 * inside dist/: edit wordpress-preview/plugin/attaqwa-site/ and the static site, then rebuild.
 */

defined('ABSPATH') || exit;

define('ATTAQWA_VERSION', '1.0.0');
define('ATTAQWA_BUILD', 'dev'); // replaced with a content hash by tools/make_wordpress.py
define('ATTAQWA_FILE', __FILE__);
define('ATTAQWA_DIR', plugin_dir_path(__FILE__));
define('ATTAQWA_URL', plugin_dir_url(__FILE__));

require ATTAQWA_DIR . 'includes/core.php';
require ATTAQWA_DIR . 'includes/settings.php';
require ATTAQWA_DIR . 'includes/prayer.php';
require ATTAQWA_DIR . 'includes/builder.php';
require ATTAQWA_DIR . 'includes/switch.php';
require ATTAQWA_DIR . 'includes/frontend.php';
require ATTAQWA_DIR . 'includes/rest.php';

register_activation_hook(__FILE__, 'attaqwa_activate');
register_deactivation_hook(__FILE__, 'attaqwa_deactivate');

/** Activation changes nothing visitors see: it only schedules the prayer-times refresh. */
function attaqwa_activate() {
    attaqwa_schedule_prayer_refresh();
    // first refresh a minute from now, so activation never waits on the network
    if (!wp_next_scheduled('attaqwa_prayer_refresh_once')) {
        wp_schedule_single_event(time() + MINUTE_IN_SECONDS, 'attaqwa_prayer_refresh_once');
    }
}

function attaqwa_deactivate() {
    wp_clear_scheduled_hook('attaqwa_prayer_refresh');
    wp_clear_scheduled_hook('attaqwa_prayer_refresh_once');
}
