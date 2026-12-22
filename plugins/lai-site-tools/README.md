# LAI Site Tools

**Version 1.1.0** · GPL-2.0-or-later

Four small helpers for [lancasterareaintergroup.org](https://lancasterareaintergroup.org). They work with any theme. Parts are adapted from the Area 53 Block theme (GPL-2.0-or-later), by the Area 53 Communication Services Committee.

## 1. Account names stay off the public site (Tradition Twelve)

Visitors can't see which accounts exist or the names on them:

- No users list in WordPress's site map, and Rank Math leaves author pages out of its site map.
- Author pages (`/author/<name>/` and `?author=N`) answer "Page not found" and never redirect to an account name.
- The REST API's user list (`/wp-json/wp/v2/users`) is for signed-in accounts only, so the block editor and the WordPress.com connector still work.
- Link previews (oEmbed) leave out the author's name.
- Feeds show "LAI" as the author.

Nothing changes on screen.

## 2. Home page announcement

Right under the homepage welcome (the logo, heading and "Find a Meeting" button), the plugin shows the synced pattern **Home page announcement**.

- **Find it:** Appearance > Editor > Patterns > Home page announcement.
- **Change it:** edit its words or link in the block editor. No update needed.
- **Show it:** publish the pattern.
- **Take it down:** set it back to Draft (or move it to the Trash). Nothing shows until it is published again.

The pattern is created once, **as a Draft**, the first time someone opens wp-admin after the plugin is turned on, with a sample "Holiday hours" notice. After that it belongs to the site: plugin updates never change or re-create it.

The LAI theme (1.0.3 or later) marks its welcome section with the class `lai-home-welcome`; the announcement appears right after it, on the homepage only. With another theme, give the section you want it under that class.

## 3. Wide tables on phones

On pages and posts that contain a table:

- every table sits in a box that scrolls sideways, so nothing is cut off at the right;
- tables with five or more columns turn into one card per row on phones (600px and narrower), each cell labelled with its column heading. The first row must be headings (`th`).

The LAI Meeting Finder, the text meeting list and the Meeting Update Form are left alone. The script and styles load only on pages with a table.

## 4. Site banners

A thin notice bar above the header. Replaces the Open Banners plugin.

- **Find it:** Site Banners in the dashboard (Editors and Administrators).
- **Each banner has:** a message, an optional link, a color (lavender, yellow or red), every page or homepage only, optional start and end times, and an optional close button.
- **Show it:** Publish. **Take it down:** set it to Draft or move it to the Trash, or give it an end time.
- Pages are cached, so a script in the visitor's browser shows and hides banners on time. A banner's wording is in the page code up to a day before it starts.
- A visitor who closes a banner won't see it again on that browser unless its wording or link changes.
- There is no custom CSS or JavaScript box, on purpose.
- Use first names and last initials only.

## Privacy

The plugin stores one setting (`lai_st_announcement_pattern`, so the pattern is only made once) the pattern itself, and the banners. A closed banner is remembered only in the visitor's own browser. It sends nothing anywhere.
