# LAI WordPress Plugins

Custom WordPress plugins, and the site's theme, for the Lancaster Area Intergroup (LAI) website, [lancasterareaintergroup.org](https://lancasterareaintergroup.org). LAI is an A.A. service office in Lancaster, Ohio. The office manager and the website committee look after these plugins as part of their service work.

| Plugin | Folder | Version | What it does |
| --- | --- | --- | --- |
| LAI Meeting Update Form | [`plugins/lai-meeting-update`](plugins/lai-meeting-update) | 1.4.9 | Public form where groups add a meeting or update their listing and officers, plus an office-only tool for printing the Group Information Change Form |
| LAI Subscribe Button Close | [`plugins/lai-subscribe-close`](plugins/lai-subscribe-close) | 1.0.0 | Adds a close "×" to Jetpack's floating Subscribe button and remembers it for 30 days |
| LAI Meeting Finder | [`plugins/lai-meeting-finder`](plugins/lai-meeting-finder) | 1.2.0 | `[lai_meetings]`: the meeting finder on /meeting-finder/, with filters, a free map and "Next meeting near me", nearby Area 53 meetings and an optional page for each meeting (adapted from Area 53 Meeting Finder 0.7.1) |
| LAI Meeting List (Text Version) | [`plugins/lai-meeting-list-html`](plugins/lai-meeting-list-html) | 1.0.1 | `[lai_meetings_list]` prints the whole weekly schedule as plain text below the meeting finder, for search engines and screen readers |
| LAI FAQ Schema | [`plugins/lai-faq-schema`](plugins/lai-faq-schema) | 1.0.0 | Adds FAQ structured data to the "FAQs about LAI and AA" page, built from its H3 questions |
| LAI SEO Tweaks | [`plugins/lai-seo-tweaks`](plugins/lai-seo-tweaks) | 1.0.0 | Turns off Rank Math sitemap caching so the sitemap always lists current pages |
| LAI SEO | [`plugins/lai-seo`](plugins/lai-seo) | 1.0.0 | Titles, descriptions, office facts, meeting details, sitemap, `llms.txt`, redirects and a freshness check. Replaces Rank Math; waits while it is on |
| LAI Events Calendar | [`plugins/lai-events-calendar`](plugins/lai-events-calendar) | 1.0.0 | `[cec_calendar]` and `[cec_submit_event]`: a calendar of A.A. events, with a form for groups and office approval (adapted from Area 53 Events Calendar 1.11.11) |
| LAI Site Tools | [`plugins/lai-site-tools`](plugins/lai-site-tools) | 1.1.0 | Keeps account names off the public site (Tradition Twelve), a Home page announcement edited in the block editor, scheduled notice banners above the header, and wide tables that work on phones (adapted from the Area 53 Block theme) |

Each plugin folder has its own README and CHANGELOG.

| Theme | Folder | Version | What it does |
| --- | --- | --- | --- |
| LAI | [`themes/lai`](themes/lai) | 1.1.1 | The site's block theme, built from the LAI design system: header with top bar and blue stripe, footer, homepage and page templates, Donate and Get Involved button styles, dark mode, and an Accessibility panel (larger text, high contrast, underlined links, less motion, light or dark) |

## Repository layout

```
plugins/
  lai-meeting-update/     one WordPress plugin per folder; the folder name is the plugin slug
  lai-subscribe-close/
  lai-meeting-finder/
  lai-meeting-list-html/
  lai-faq-schema/
  lai-seo-tweaks/
  lai-site-tools/
  lai-seo/
  lai-events-calendar/
themes/
  lai/                    the site's block theme; the folder name is the theme slug
```

## Building an install zip

WordPress expects the zip to contain the plugin folder at its top level. From the `plugins/` folder:

```sh
cd plugins
zip -r ../lai-meeting-update.zip lai-meeting-update -x '*/README.md' '*/CHANGELOG.md'
zip -r ../lai-subscribe-close.zip lai-subscribe-close -x '*/README.md' '*/CHANGELOG.md'
zip -r ../lai-meeting-finder.zip lai-meeting-finder -x '*/README.md' '*/CHANGELOG.md'
zip -r ../lai-meeting-list-html.zip lai-meeting-list-html -x '*/README.md' '*/CHANGELOG.md'
zip -r ../lai-faq-schema.zip lai-faq-schema -x '*/README.md' '*/CHANGELOG.md'
zip -r ../lai-seo-tweaks.zip lai-seo-tweaks -x '*/README.md' '*/CHANGELOG.md'
zip -r ../lai-site-tools.zip lai-site-tools -x '*/README.md' '*/CHANGELOG.md'
zip -r ../lai-seo.zip lai-seo -x '*/README.md' '*/CHANGELOG.md'
zip -r ../lai-events-calendar.zip lai-events-calendar -x '*/README.md' '*/CHANGELOG.md'
```

The theme is zipped the same way from the `themes/` folder: `cd themes && zip -r ../lai-theme.zip lai -x '*/README.md' '*/CHANGELOG.md'`.

(Leaving out the README and CHANGELOG is optional. WordPress ignores them either way.)

## Deploying to the live site

The site is on WordPress.com (site ID 237344970). Releases are installed with the WordPress.com connector:

1. Bump the version in **both** the plugin header (`Version:`) and the version constant (for example `LAI_MU_VERSION`). The version constant is also what busts the browser cache for the CSS and JS. Then add a CHANGELOG entry.
2. Build the zip as shown above and take its SHA-256 (`sha256sum lai-meeting-update.zip`).
3. Run `plugin-upload-request` to get an upload URL, upload the zip with `curl`, and then run `plugin-upload` with `overwrite: true` and the SHA-256.
4. Activate the plugin.
5. Purge the edge cache and check the live pages (`/update-your-meeting/` and `/group-change-form/` for the meeting plugin).

Tag each release in git as `<plugin>-v<version>`, for example `lai-meeting-update-v1.4.0`. The theme installs the same way with `theme-upload-request` and `theme-upload`, and is tagged `lai-theme-v<version>`.

## Anonymity and privacy (please read before contributing)

These plugins handle contact details for group officers. In keeping with A.A.'s Traditions on anonymity:

- Use **first names and last initials only** everywhere: code, comments, test data, documentation, issues, and commit messages.
- Never commit real officer names, phone numbers, emails, or addresses, including in sample data or screenshots.
- Never hardcode passwords, API keys, or tokens. Site settings (such as the office notice email) live in WordPress options.
- Any change to what the public can see, or to how officer details are stored, should be reviewed by the office manager and, where it affects groups, brought to the Steering Committee.

The office's own public contact details (phone, mailing address, office email) do appear in the plugins, because they are printed on the Group Information Change Form and shown to the public anyway.

## License

GPL-2.0-or-later, the same as WordPress.
