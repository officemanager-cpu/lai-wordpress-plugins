# Changelog: LAI Events Calendar

## [1.0.1] - 2026-12-22

### Changed
- "Add to calendar" is now a button on each event's page and pop-up. It opens the Apple / Outlook and Google Calendar choices.

## [1.0.0] - 2026-12-22

First LAI version, adapted from Area 53 Events Calendar 1.11.11.

### Changed for LAI
- LAI wording, categories, colours and dark mode. The calendar fills the page's wide column.
- New events are emailed to the office address. Flyer uploads are on.
- Organizers' contact details are removed 90 days after a decision.
- The plugin uses the page already at /events/ and never makes another.

### Added
- A limit of 5 events an hour from one connection.
- The page with the form asks the host not to store a copy, so its security code is always fresh.

### Fixed
- "&" in an event name no longer shows as "&amp;" in email subjects.
- The flyer shows once on an event's page, not twice.

### Left out
- Google Calendar sync, the archive importer, category merging, WP-CLI commands, stand-ins for The Events Calendar, and the "feature on the home page" box on the public form.
