<?php
/**
 * What visitors get on the new pages: the page template, styles and scripts, titles and
 * link previews, the two forms, and the secret preview link for the private drafts.
 * Pages this plugin did not build are left exactly as they are.
 */

defined('ABSPATH') || exit;

/* ---------- page template ---------- */

/**
 * True when this request is shown in the new design: the new pages, and once the site is
 * switched also "page not found" and search results (which would otherwise show the old
 * theme with a menu of pages that are then private).
 */
function attaqwa_uses_template() {
    if (attaqwa_is_site_page()) {
        return true;
    }
    return attaqwa_is_switched() && (is_404() || is_search());
}

add_filter('template_include', function ($template) {
    return attaqwa_uses_template() ? ATTAQWA_DIR . 'template.php' : $template;
}, 99);

add_filter('body_class', function ($classes) {
    if (attaqwa_uses_template()) {
        $classes[] = 'attaqwa-site';
        $key = attaqwa_page_key();
        $classes[] = 'attaqwa-page-' . sanitize_html_class($key !== '' ? $key : (is_404() ? 'not-found' : 'search'));
    }
    return $classes;
});

/** After the switch, search covers only the new pages (their text is saved with each page). */
add_action('pre_get_posts', function ($q) {
    if (is_admin() || !$q->is_main_query() || !$q->is_search() || !attaqwa_is_switched()) {
        return;
    }
    $q->set('post_type', 'page');
    $q->set('meta_key', '_attaqwa_page');
    $q->set('posts_per_page', 20);
});

function attaqwa_not_found_html() {
    $home = untrailingslashit(home_url());
    return '<section class="page-hero"><div class="wrap">'
        . '<span class="eyebrow">Page not found</span><h1>We couldn’t find that page</h1>'
        . '<p class="lead">It may have moved when the website was updated. These links may help.</p>'
        . '<div class="btn-row" style="margin-top:28px">'
        . '<a class="btn btn--primary" href="' . esc_url($home . '/') . '">Home</a>'
        . '<a class="btn btn--outline" href="' . esc_url($home . '/prayer-times/') . '">Prayer times</a>'
        . '<a class="btn btn--outline" href="' . esc_url($home . '/contact/') . '">Contact</a>'
        . '<a class="btn btn--gold" href="' . esc_url($home . '/donate/#give') . '">Donate</a>'
        . '</div></div></section>';
}

function attaqwa_search_html() {
    $q = get_search_query();
    $html = '<section class="page-hero"><div class="wrap"><span class="eyebrow">Search</span>'
        . '<h1>' . ($q !== '' ? 'Results for “' . esc_html($q) . '”' : 'Search') . '</h1></div></section>'
        . '<section class="section" style="padding-top:0"><div class="wrap"><div class="stack">';
    if (have_posts()) {
        while (have_posts()) {
            the_post();
            // the page's written description reads better than its text, where headings run into paragraphs
            $snippet = (string) get_post_meta(get_the_ID(), '_attaqwa_description', true);
            if ($snippet === '') {
                $snippet = wp_trim_words(get_post_field('post_content', get_the_ID()), 32);
            }
            $html .= '<div class="card"><h3><a href="' . esc_url(get_permalink()) . '">' . esc_html(get_the_title()) . '</a></h3>'
                . '<p class="muted" style="margin:0">' . esc_html($snippet) . '</p></div>';
        }
    } else {
        $html .= '<p class="lead">Nothing matched. Try the menu above, or <a href="' . esc_url(home_url('/contact/')) . '">contact us</a>.</p>';
    }
    return $html . '</div></div></section>';
}

/* ---------- styles and scripts ---------- */

add_action('wp_enqueue_scripts', function () {
    if (!attaqwa_uses_template()) {
        return;
    }
    $v = ATTAQWA_BUILD;
    wp_enqueue_style('attaqwa-fonts', 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Newsreader:ital,opsz,wght@0,6..72,400;0,6..72,500;0,6..72,600;1,6..72,400&display=swap', array(), null);
    wp_enqueue_style('attaqwa-fonts-arabic', 'https://fonts.googleapis.com/css2?family=Amiri&text=%EF%B7%BA%EF%B7%BB&display=swap', array(), null);
    wp_enqueue_style('attaqwa-site', ATTAQWA_URL . 'assets/css/site.css', array(), $v);
    wp_enqueue_style('attaqwa-wordpress', ATTAQWA_URL . 'assets/css/wordpress.css', array('attaqwa-site'), $v);

    list($prayer_url, $prayer_ver) = attaqwa_prayer_script();
    wp_enqueue_script('attaqwa-prayer-times', $prayer_url, array(), $prayer_ver, true);
    wp_enqueue_script('attaqwa-site', ATTAQWA_URL . 'assets/js/site.js', array('attaqwa-prayer-times'), $v, true);
    wp_add_inline_script('attaqwa-site', 'window.ATTAQWA_SETTINGS=' . wp_json_encode(attaqwa_js_settings()) . ';', 'before');
}, 20);

/**
 * Styles and scripts of the old design that the new pages do not use: the Hello theme,
 * Header Footer Elementor, the theme-builder header and footer, Elementor's Google fonts
 * and the Masjidal widget. Removed on the new pages only.
 */
function attaqwa_drop_old_assets() {
    if (!attaqwa_uses_template()) {
        return;
    }
    $keep = array('elementor-post-' . get_queried_object_id());
    foreach (array('contact', 'signup') as $which) {
        $keep[] = 'elementor-post-' . attaqwa_form_template_id($which);
    }
    $kit = (int) get_option('elementor_active_kit');
    if ($kit) {
        $keep[] = 'elementor-post-' . $kit;
    }
    $styles = wp_styles();
    foreach ((array) $styles->queue as $handle) {
        if (in_array($handle, $keep, true)) {
            continue;
        }
        if (preg_match('/^(hello-elementor|hfe-|ehf-|elementor-gf-|elementor-post-|componentscss|widget-nav-menu)/', $handle)) {
            wp_dequeue_style($handle);
        }
    }
    $scripts = wp_scripts();
    foreach ((array) $scripts->queue as $handle) {
        if (preg_match('/^(hello-theme-|hfe-|smartmenus)/', $handle)) {
            wp_dequeue_script($handle);
        }
    }
}
add_action('wp_enqueue_scripts', 'attaqwa_drop_old_assets', 9999);
add_action('wp_footer', 'attaqwa_drop_old_assets', 15); // after Elementor adds its late fonts (10), before they print (20)

add_action('wp_head', function () {
    if (!attaqwa_uses_template()) {
        return;
    }
    // the masjid's Additional CSS (Customizer) targets the old pages; it would leak into the new ones
    remove_action('wp_head', 'wp_custom_css_cb', 101);
}, 0);

add_filter('hello_elementor_description_meta_tag', function ($on) {
    return attaqwa_uses_template() ? false : $on;
});

/* ---------- title, description, link previews ---------- */

add_filter('pre_get_document_title', function ($title) {
    if (attaqwa_is_site_page()) {
        $mine = (string) get_post_meta(get_queried_object_id(), '_attaqwa_doc_title', true);
        if ($mine !== '') {
            return $mine;
        }
    } elseif (attaqwa_uses_template()) {
        return (is_404() ? 'Page not found' : 'Search') . ' — Masjid At-Taqwa';
    }
    return $title;
}, 20);

add_action('wp_head', function () {
    if (!attaqwa_is_site_page()) {
        return;
    }
    $id    = get_queried_object_id();
    $title = wp_get_document_title();
    $desc  = (string) get_post_meta($id, '_attaqwa_description', true);
    $url   = get_post_status($id) === 'publish' ? get_permalink($id) : home_url('/');
    $img   = ATTAQWA_URL . 'assets/img/og-image.jpg';
    if (!current_theme_supports('title-tag')) {
        echo '<title>' . esc_html($title) . "</title>\n";
    }
    echo '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n";
    echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
    echo '<meta name="theme-color" content="#131c30">' . "\n";
    if ($desc !== '') {
        echo '<meta name="description" content="' . esc_attr($desc) . '">' . "\n";
    }
    $og = array(
        'og:type' => 'website', 'og:site_name' => 'Masjid At-Taqwa', 'og:url' => $url, 'og:title' => $title,
        'og:description' => $desc, 'og:image' => $img, 'og:image:width' => '1200', 'og:image:height' => '630',
        'og:image:alt' => 'The Masjid At-Taqwa building on N Hewitt Rd, Ypsilanti',
    );
    foreach ($og as $k => $v) {
        if ($v !== '') {
            echo '<meta property="' . esc_attr($k) . '" content="' . esc_attr($v) . '">' . "\n";
        }
    }
    echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
    echo '<meta name="twitter:image" content="' . esc_url($img) . '">' . "\n";
    if (!has_site_icon()) {
        echo '<link rel="icon" href="' . esc_url(ATTAQWA_URL . 'assets/img/favicon.png') . '">' . "\n";
        echo '<link rel="apple-touch-icon" href="' . esc_url(ATTAQWA_URL . 'assets/img/apple-touch-icon.png') . '">' . "\n";
    }
    $org = array(
        '@context' => 'https://schema.org', '@type' => 'Mosque', 'name' => 'Masjid At-Taqwa', 'url' => home_url('/'),
        'logo' => ATTAQWA_URL . 'assets/img/logo-dark.png', 'telephone' => '+1-734-837-2198', 'email' => 'info@masjidattaqwa.org',
        'address' => array('@type' => 'PostalAddress', 'streetAddress' => '272 N Hewitt Rd', 'addressLocality' => 'Ypsilanti',
            'addressRegion' => 'MI', 'postalCode' => '48197', 'addressCountry' => 'US'),
    );
    echo '<script type="application/ld+json">' . wp_json_encode($org, JSON_UNESCAPED_SLASHES) . "</script>\n";
}, 2);

/* ---------- the two forms ---------- */

/** Rendered Elementor form for a slot, or '' (the slot then shows a plain fallback). */
function attaqwa_form_html($which) {
    $id = attaqwa_form_template_id($which);
    if (!$id || !class_exists('\Elementor\Plugin') || !isset(\Elementor\Plugin::$instance->frontend)) {
        return '';
    }
    return (string) \Elementor\Plugin::$instance->frontend->get_builder_content_for_display($id, true);
}

/** Put the forms into their slots (<div data-attaqwa-slot="contact-form"></div> ...). */
function attaqwa_fill_slots($html) {
    $slots = array(
        'contact-form' => array('contact', 'attaqwa-slot-contact', '<p class="lead">Email us at <a href="mailto:info@masjidattaqwa.org">info@masjidattaqwa.org</a> or call <a href="tel:+17348372198">734-837-2198</a>.</p>'),
        'signup-form'  => array('signup', 'attaqwa-slot-signup', '<p><a class="btn btn--gold" href="mailto:info@masjidattaqwa.org?subject=Please%20add%20me%20to%20the%20masjid%20email%20list">Email us to join</a></p>'),
    );
    foreach ($slots as $slot => $info) {
        $tag = '<div data-attaqwa-slot="' . $slot . '"></div>';
        if (strpos($html, $tag) === false) {
            continue;
        }
        $form = attaqwa_form_html($info[0]);
        $html = str_replace($tag, '<div class="attaqwa-slot" id="' . $info[1] . '">' . ($form !== '' ? $form : $info[2]) . '</div>', $html);
    }
    return $html;
}

/**
 * The page's sections as plain HTML, when the page is still exactly what the builder made
 * (containers holding one HTML widget each, no other settings). Null when someone has
 * changed its layout in Elementor; Elementor then renders the page itself.
 */
function attaqwa_simple_sections($post_id) {
    $data = json_decode((string) get_post_meta($post_id, '_elementor_data', true), true);
    if (!is_array($data) || !$data) {
        return null;
    }
    $only = function ($settings, $allowed) {
        foreach ((array) $settings as $k => $v) {
            if (!in_array($k, $allowed, true) && $v !== '' && $v !== array() && $v !== null) {
                return false;
            }
        }
        return true;
    };
    $out = array();
    foreach ($data as $c) {
        $els = isset($c['elements']) && is_array($c['elements']) ? $c['elements'] : array();
        if (!is_array($c) || (isset($c['elType']) ? $c['elType'] : '') !== 'container' || count($els) !== 1
            || !$only(isset($c['settings']) ? $c['settings'] : array(), array('content_width', 'css_classes', '_title'))) {
            return null;
        }
        $w = $els[0];
        if ((isset($w['elType']) ? $w['elType'] : '') !== 'widget' || (isset($w['widgetType']) ? $w['widgetType'] : '') !== 'html'
            || !empty($w['elements']) || !$only(isset($w['settings']) ? $w['settings'] : array(), array('html', '_title'))) {
            return null;
        }
        $out[] = isset($w['settings']['html']) ? (string) $w['settings']['html'] : '';
    }
    return $out;
}

/**
 * The page's content. Pages as the builder made them are printed straight from their saved
 * sections, exactly like the static site (no Elementor wrappers). In the Elementor editor,
 * in a preview of unsaved changes, and on pages changed in Elementor, Elementor renders.
 */
function attaqwa_page_content() {
    if (is_404()) {
        return attaqwa_not_found_html();
    }
    if (is_search()) {
        return attaqwa_search_html();
    }
    $id        = get_queried_object_id();
    $sections  = attaqwa_simple_sections($id);
    $elementor = did_action('elementor/loaded') && class_exists('\Elementor\Plugin');
    $editing   = is_preview() || isset($_GET['elementor-preview'])
        || ($elementor && isset(\Elementor\Plugin::$instance->preview) && \Elementor\Plugin::$instance->preview->is_preview_mode());
    if ($sections !== null && !$editing) {
        return implode("\n", $sections); // written by this plugin's builder, or by an admin in Elementor
    }
    if ($elementor) {
        ob_start();
        while (have_posts()) {
            the_post();
            the_content();
        }
        return (string) ob_get_clean();
    }
    return $sections !== null ? implode("\n", $sections) : (string) apply_filters('the_content', get_post_field('post_content', $id));
}

/** The header with the current page marked in the menu. */
function attaqwa_header_html() {
    $html = attaqwa_part('header');
    $spec = attaqwa_spec(attaqwa_page_key());
    if ($spec) {
        $url  = $spec['key'] === 'index' ? untrailingslashit(home_url()) . '/' : untrailingslashit(home_url()) . '/' . $spec['slug'] . '/';
        $html = preg_replace_callback('~<nav\b.*?</nav>~s', function ($m) use ($url) {
            return str_replace('<a href="' . $url . '"', '<a href="' . $url . '" aria-current="page"', $m[0]);
        }, $html, 1);
    }
    return $html;
}

/* ---------- secret preview link (private drafts, before the switch) ---------- */

function attaqwa_preview_token_ok($token) {
    $p = get_option('attaqwa_preview', array());
    if (!is_string($token) || strlen($token) < 20 || empty($p['hash']) || empty($p['expires']) || time() > (int) $p['expires']) {
        return false;
    }
    return hash_equals((string) $p['hash'], hash('sha256', $token));
}

/** True when this request came in through a valid preview link. */
function attaqwa_is_preview_request() {
    static $ok = null;
    if ($ok === null) {
        $ok = isset($_GET['attaqwa_preview']) && attaqwa_preview_token_ok(wp_unslash($_GET['attaqwa_preview']));
    }
    return $ok;
}

/** A new preview link, valid for $days days. Returns the token (shown once; only its hash is stored). */
function attaqwa_new_preview_token($days = 14) {
    $token = wp_generate_password(32, false, false);
    update_option('attaqwa_preview', array('hash' => hash('sha256', $token), 'expires' => time() + (int) $days * DAY_IN_SECONDS), false);
    return $token;
}

add_action('pre_get_posts', function ($q) {
    if (is_admin() || !$q->is_main_query() || !attaqwa_is_preview_request()) {
        return;
    }
    add_filter('posts_results', 'attaqwa_preview_show_private', 10, 2);
});

/** Lets a preview link show our own unpublished pages (and nothing else). */
function attaqwa_preview_show_private($posts, $q) {
    remove_filter('posts_results', 'attaqwa_preview_show_private', 10);
    if (count($posts) === 1 && $posts[0]->post_type === 'page' && in_array($posts[0]->post_status, array('private', 'draft', 'pending'), true)
        && get_post_meta($posts[0]->ID, '_attaqwa_page', true) !== '') {
        $posts[0]->post_status = 'publish'; // in this request only; nothing is saved
    }
    return $posts;
}

add_action('template_redirect', function () {
    if (!attaqwa_is_preview_request()) {
        return;
    }
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    nocache_headers();
    header('X-Robots-Tag: noindex, nofollow', true);
}, 0);

add_filter('wp_robots', function ($robots) {
    if (attaqwa_is_preview_request() || (attaqwa_is_site_page() && get_post_status(get_queried_object_id()) !== 'publish')) {
        $robots['noindex']  = true;
        $robots['nofollow'] = true;
    }
    return $robots;
});

/**
 * Before the switch, the new pages link to the real addresses, which still show the old pages.
 * While looking at a draft, point those links at the drafts instead (with the preview token,
 * when there is one), so the whole new site can be clicked through.
 */
function attaqwa_point_links_at_drafts($html) {
    if (!attaqwa_is_site_page() || attaqwa_is_switched()) {
        return $html;
    }
    $token = attaqwa_is_preview_request() ? (string) wp_unslash($_GET['attaqwa_preview']) : '';
    $home  = untrailingslashit(home_url());
    $map   = array();
    foreach (attaqwa_specs()['pages'] as $spec) {
        $id = attaqwa_find_page($spec['key']);
        if (!$id) {
            continue;
        }
        $to = get_permalink($id);
        if ($token !== '') {
            $to = add_query_arg('attaqwa_preview', rawurlencode($token), $to);
        }
        $from = $spec['key'] === 'index' ? $home . '/' : $home . '/' . $spec['slug'] . '/';
        $map[$from] = $to;
    }
    if (!$map) {
        return $html;
    }
    return preg_replace_callback('~href="([^"#?]*)(#[^"]*)?"~', function ($m) use ($map) {
        $frag = isset($m[2]) ? $m[2] : '';
        return isset($map[$m[1]]) ? 'href="' . esc_url($map[$m[1]]) . $frag . '"' : $m[0];
    }, $html);
}

/* ---------- old .html addresses (static preview, printed links) ---------- */

add_action('template_redirect', function () {
    if (!is_404()) {
        return;
    }
    if (!attaqwa_is_switched()) {
        return; // only once the new pages are the real ones
    }
    $path = (string) wp_parse_url(add_query_arg(array()), PHP_URL_PATH);
    if (!preg_match('~/([a-z-]+)\.html$~', $path, $m)) {
        return;
    }
    $spec = attaqwa_spec($m[1]);
    if ($spec) {
        wp_safe_redirect($spec['key'] === 'index' ? home_url('/') : home_url('/' . $spec['slug'] . '/'), 301, 'Masjid At-Taqwa site');
        exit;
    }
}, 2);
