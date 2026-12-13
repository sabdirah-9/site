# Masjid At-Taqwa on WordPress

The new design runs on the masjid's existing WordPress (Elementor + PRO Elements, Hello
theme) through one plugin, **Masjid At-Taqwa Site**. The static site in `src/` → `new-site/`
stays the single source: `tools/make_wordpress.py` turns it into the plugin package.

## What the plugin does

- **Pages.** Builds the seven pages (Home, Prayer Times, About, Programs, Expansion,
  Contact, Donate) as Elementor pages: one container + HTML widget per section, so they
  stay editable in Elementor. While a page is exactly as built, it is printed straight
  from those sections, which keeps it identical to the static site. Once someone changes
  its layout in Elementor, Elementor renders it.
- **Header and footer.** These come from the plugin (`parts/`), with the announcement bar,
  the next-prayer strip and the phone action bar. The page template never calls the
  theme's header or footer, so the old theme-builder header and footer stay off.
- **Forms.** The Contact form and the footer "Stay connected" sign-up are Elementor Pro
  form widgets, saved as two templates: "Contact form (new site)" and "Stay connected
  sign-up (new site)".
  - Where entries go is copied from the masjid's existing forms.
  - Every entry is saved under **Elementor → Submissions**.
  - Emails go out only while **Settings → Masjid At-Taqwa → Email each entry** is on.
    While the site cannot send email, an email step would make Elementor show visitors
    an error.
- **Prayer times.** Downloaded from Masjidal every 3 hours (the next 60 days; once a day,
  the next 400), saved to `uploads/attaqwa-site/prayer-times.js`. If a download fails, the
  last good copy stays; with none, the bundled timetable is used.
- **Settings → Masjid At-Taqwa.**
  - Campaign figures, the announcement bar and extra Jumu'ah times.
  - Form emails on/off.
  - "Refresh prayer times now".
  - Links to the seven pages.
- **The switch.** Moves the new pages to the real addresses and makes the new Home the
  front page. Old pages move to `old-<address>` and become Private; `/home/` redirects
  to `/`. Every change is recorded, and **rollback** puts it all back. Nothing is deleted.
- **After the switch** "page not found" and search results also use the new design;
  `about.html`-style links redirect to the WordPress addresses.

Pages the plugin did not build are left exactly as they are. Activating the plugin
changes nothing visitors see.

## Build the package

```sh
python3 tools/make_wordpress.py      # → dist/attaqwa-site.zip (about 4 MB)
```

It rebuilds `new-site/`, splits each page into sections (`data/pages.json`), takes the
header and footer from the layout (`parts/`), rewrites links (`about.html` →
`{{home}}/about/`, `assets/…` → `{{assets}}/…`), copies the plugin code from
`wordpress-preview/plugin/attaqwa-site/` plus site.css, site.js, the bundled prayer times
and only the images in use, and stamps a build id (the version of site.css/site.js).
Edit the static site or the plugin source, never `dist/`.

## Admin REST routes

All under `/wp-json/attaqwa/v1/`, for Administrators only (for example with an
Application Password):

| Route | What it does |
|---|---|
| `GET status` | pages, forms, switch state and plan, prayer times, preview link, settings |
| `POST drafts` | create or refresh the seven pages (new ones Private at `new-…` addresses) and the two form templates. Body: `contact_source` / `signup_source` = `{post, element}` of the forms to copy where entries go. Safe to run again. |
| `POST preview-link` | a secret link (default 14 days, `days` 1–30) that shows the Private pages to anyone holding it, not indexed; `DELETE` revokes it |
| `POST switch` | `dry_run` (default true) lists what would change; `{"confirm":"switch","dry_run":false}` does it |
| `POST rollback` | same, with `"confirm":"rollback"` |
| `POST prayer-times/refresh` | download prayer times now (`full`: 400 days) |
| `POST flush` | clear Elementor CSS, WP Fastest Cache and the object cache |

Settings can also be read and changed through `/wp-json/wp/v2/settings` (`attaqwa_settings`).

## Try it locally

With Docker (Compose), from the repository root:

```sh
./wordpress-preview/start.sh
```

Open http://localhost:8787/ and sign in at `/wp-admin/` as `attaqwa-preview`; the password
is in `wordpress-preview/.preview-password`. The script installs WordPress, Elementor, PRO
Elements and Hello, builds and activates the plugin, creates the pages and switches to
them. Run it again after changes: it refreshes the plugin and the pages. Stop with
`docker compose -f wordpress-preview/compose.yaml stop`.

## Files

- `plugin/attaqwa-site/attaqwa-site.php`: plugin header, constants, activation.
- `plugin/attaqwa-site/includes/`:
  - `core.php`: page list, finding pages, parts;
  - `settings.php`: settings page;
  - `prayer.php`: Masjidal download;
  - `builder.php`: pages and forms;
  - `switch.php`: switch, rollback and redirects;
  - `frontend.php`: template, assets, titles, forms in slots, preview link, 404 and search;
  - `rest.php`: admin routes.
- `plugin/attaqwa-site/template.php`: page template.
- `plugin/attaqwa-site/assets/css/wordpress.css`: WordPress-only styles (the Elementor forms).
- `snapshots/` (git-ignored): read-only snapshots of the live site, taken before changes.
