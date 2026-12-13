# Masjid At-Taqwa WordPress preview

This local preview contains seven WordPress pages. The home hero and most page
introductions use native Elementor widgets. Layout sections such as the
interactive prayer timetable use HTML widgets with shared CSS and JavaScript.
The shared header and footer live in the preview plugin. Online donations open
the masjid’s live giving page.

## Run it

Install Docker with Docker Compose, and start Docker. The setup script also uses
`curl`, `openssl`, and an internet connection to fetch WordPress and Elementor.

From the repository root, run:

```sh
./wordpress-preview/start.sh
```

Open [the local preview](http://localhost:8787/). For editing, open
[WordPress Pages](http://localhost:8787/wp-admin/edit.php?post_type=page), sign in
as `attaqwa-preview` using the generated password in
`wordpress-preview/.preview-password`, and choose **Edit with Elementor**.

If port 8787 is in use, start with `WP_PREVIEW_PORT=8788 ./wordpress-preview/start.sh`
and open [port 8788](http://localhost:8788/) instead. Use the same port on
subsequent starts. The first run seeds pages. Later runs keep your edits in the
local Docker volumes. To stop the preview, run
`docker compose -f wordpress-preview/compose.yaml stop`.

The preview uses a bundled prayer schedule snapshot. The masjid should confirm
the current prayer schedule and configure its live provider before publishing.
