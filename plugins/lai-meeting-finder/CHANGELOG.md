# Changelog: LAI Meeting Finder

## [1.2.0] - 2026-12-22

Brings over the useful parts of Area 53 Meeting Finder 0.5.2 to 0.7.1, with thanks to the Area 53 web team.

### Added
- **New meeting page** (off until ticked in Settings → LAI Meeting Finder): a page for one meeting, with its next date, what to expect, a small map, directions, Add to calendar, Copy link, Print, the group's other days, other meetings there and nearby. It works with JavaScript off. Admins can preview it with `?laipreview=1` on a meeting's address.
- While the finder loads, or if JavaScript is off or fails, visitors see LAI's phone number and a link to the plain meeting schedule.
- "Is this your group? Update this listing" on LAI's own meetings, linking to `/update-your-meeting/`.

### Changed
- "Meeting page" becomes a "More about this meeting" button once the new meeting page is on.
- The /meetings page loads its styles in the page head. The "next meeting" cards can no longer push a phone screen sideways.

### Left out from the Area's version
- Area 53 districts, the COGF change form and thank-you line, "Meeting list last checked" (LAI's list isn't imported), and the "Next meeting near me" home page box.

## [1.1.0] - live before 2026-12-22

Saved here on 2026-12-22 from the live site; every file matches by SHA-256.

### Added
- "Show meetings near" town picker, with Lancaster first.
- Area 53's in-person meetings within 25 miles, labelled "Area 53 listing". They are kept out of LAI's own list, printable list and Meeting Guide feed.

### Changed
- Colours come from the LAI theme, with a dark map in dark mode.

## [1.0.0] - 2026-11-21

### Added
- First LAI release, adapted from Area 53 Meeting Finder 0.5.1. Adds the `[lai_meetings]` shortcode, with search and filters, "Next meeting near me", and a map using OpenFreeMap and bundled MapLibre GL JS 5.24.1.
- Optional takeover of TSML's /meetings page and each meeting's page from Settings → LAI Meeting Finder, with an admin-only preview.

### Changed from Area 53 Meeting Finder 0.5.1
- Renamed to the `lai_meetings` shortcode and the `laim_` prefix.
- Filters by town instead of Area 53 districts.
- LAI colours, no dark mode, and the map centred on Lancaster, Ohio.
- The /meetings takeover works with block themes (`template_include`).
