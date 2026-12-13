#!/bin/sh
# Local WordPress preview of the new design (Docker). See README.md.
set -eu

cd "$(dirname "$0")"
port=${WP_PREVIEW_PORT:-8787}
export WP_PREVIEW_PORT="$port"
url="http://localhost:$port"

python3 ../tools/make_wordpress.py

if [ ! -s .preview-password ]; then
    (umask 077; openssl rand -hex 24 > .preview-password)
fi

docker compose up -d
attempt=0
until curl -s --max-time 2 -o /dev/null "$url/wp-login.php"; do
    attempt=$((attempt + 1))
    if [ "$attempt" -ge 60 ]; then
        echo "WordPress did not respond at $url." >&2
        exit 1
    fi
    sleep 1
done

docker compose exec -T wordpress sh -eu -s "$url" <<'SETUP'
url="$1"
cd /var/www/html
if [ ! -f /tmp/wp-cli.phar ]; then
    curl -fsSL https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar -o /tmp/wp-cli.phar
fi
wp() {
    php /tmp/wp-cli.phar --allow-root --url="$url" "$@"
}
if ! wp core is-installed; then
    wp core install --url="$url" --title='Masjid At-Taqwa' \
        --admin_user=attaqwa-preview --admin_email=preview@example.invalid \
        --admin_password="$(cat /preview/.preview-password)" --skip-email
    wp rewrite structure '/%postname%/'
fi

# the same stack as masjidattaqwa.org
wp plugin is-installed elementor || wp plugin install elementor --version=4.4.3
wp plugin is-installed pro-elements || wp plugin install https://github.com/proelements/proelements/releases/download/v4.4.2/pro-elements.zip
wp theme is-installed hello-elementor || wp theme install hello-elementor --version=3.4.7
wp theme activate hello-elementor
wp plugin activate elementor pro-elements

# the plugin, fresh from dist/
rm -rf wp-content/plugins/attaqwa-site
cp -R /dist/attaqwa-site wp-content/plugins/attaqwa-site
wp plugin activate attaqwa-site

wp eval '
$r = attaqwa_build_drafts();
if (is_wp_error($r)) { WP_CLI::error($r->get_error_message()); }
if (!attaqwa_is_switched()) {
    $s = attaqwa_switch(false);
    if (is_wp_error($s)) { WP_CLI::error($s->get_error_message()); }
}
attaqwa_refresh_prayer_times(true);
attaqwa_flush_caches();
WP_CLI::success("pages ready");
'
SETUP

printf '\nPreview: %s/\nEditor:  %s/wp-admin/edit.php?post_type=page\nLogin:   attaqwa-preview (password in wordpress-preview/.preview-password)\n' "$url" "$url"
