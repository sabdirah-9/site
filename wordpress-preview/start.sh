#!/bin/sh
set -eu

cd "$(dirname "$0")"
port=${WP_PREVIEW_PORT:-8787}
export WP_PREVIEW_PORT="$port"
url="http://localhost:$port"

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
    wp core install --url="$url" --title='Masjid At-Taqwa Local Preview' \
        --admin_user=attaqwa-preview --admin_email=preview@example.invalid \
        --admin_password="$(cat /preview/.preview-password)" --skip-email
fi

plugins=/var/www/html/wp-content/mu-plugins
mkdir -p "$plugins"
cp -R /preview/plugin/. "$plugins/"
cp -R /static-site/assets /static-site/data "$plugins/attaqwa-site/"

if ! wp plugin is-active elementor; then
    wp plugin install elementor --version=4.4.3 --activate
fi
if ! wp theme is-active hello-elementor; then
    wp theme install hello-elementor --version=3.4.7 --activate
fi

if [ "$(wp option get attaqwa_preview_initialized 2>/dev/null || true)" != 1 ]; then
    ATTAQWA_EXISTING_IMAGE="$(wp media import /static-site/assets/img/exterior-1600.webp --title='Masjid At-Taqwa exterior' --alt='Masjid At-Taqwa building in Ypsilanti' --porcelain)"
    export ATTAQWA_EXISTING_IMAGE
    wp eval-file /preview/import-site.php
    wp eval-file /preview/upgrade-heroes.php
    wp option update attaqwa_preview_initialized 1
fi
SETUP

printf '\nPreview: %s/\nEditor:  %s/wp-admin/edit.php?post_type=page\nLogin:   attaqwa-preview (password in wordpress-preview/.preview-password)\n' "$url" "$url"
