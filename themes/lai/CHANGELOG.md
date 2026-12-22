# Changelog: LAI theme

## [Unreleased]

### Added
- "Bylaws and Standing Rules" link in the footer, under the address. It opens the Steering Committee page, so it stays right when new versions of the documents are posted. Matches the change made on the live site on 2026-12-22.
- Help Line section on the homepage: the "New: the LAI Help Line" paragraph and the "Answer the LAI Help Line" button, which links to /help-line/. Matches the live site.

### Changed
- The homepage line about the counties we serve now reads "Lancaster Area Intergroup (LAI) is the local service office for A.A. groups in Lancaster and Fairfield, Perry, Hocking, Athens and Vinton Counties, Ohio." It ties the short name "LAI" to the full name for people searching. Matches the live site as of 2026-12-22.

## [1.1.1] - 2026-12-19

### Fixed
- The Accessibility button showed as a large unstyled box in the Site Editor, because it was a Custom HTML block in the header. It is now added to the top bar by the theme on the public site only (`inc/accessibility-panel.php`), so the header in the Site Editor stays clean and editing the header can't break it. The `lai/accessibility-tools` pattern is removed.

## [1.1.0] - 2026-12-19

### Added
- Accessibility panel: an "Accessibility" button at the end of the purple top bar opens a panel with Larger text, High contrast, Underline all links, Less motion, and Colors (Match my device, Light, Dark). Choices are kept in the visitor's own browser (localStorage); no cookies, nothing sent anywhere. Keyboard friendly: Escape closes it and returns focus to the button. Adapted from the Area 53 Block theme's header tools.
- High contrast mode: black on white (or white on black in dark mode), darker link purple and Donate red, outlines around white panels.

### Changed
- The green header button now reads "Want to answer the Helpline?" and links to /help-line/, matching the change made on the live site in the Site Editor.
- `assets/css/dark-mode.css` is now `assets/css/color-modes.css`. Dark mode is switched by the class `lai-is-dark` on `<html>`, set before the page draws by a small script in the page head; with scripts off, it still follows the device.

## [1.0.3] - 2026-12-18

### Changed
- The homepage welcome section has the class `lai-home-welcome`, so the LAI Site Tools plugin can show the Home page announcement right under it. Nothing changes on screen without the plugin.

## [1.0.2] - 2026-12-18

### Changed
- Get Involved button moved into the header's white bar, after the main menu, above the blue stripe. Shown on every page.
- Homepage service section now ends with a plain "see all the ways to get involved in service" link instead of its own button.
- The white bar is a little wider (1320px) so the button fits on one line with the menu on most computer screens.

## [1.0.1] - 2026-12-18

### Changed
- Donate button moved into the purple top bar, after "NEED A MEETING TODAY?" and "CALL NOW!". Same height as the buttons beside it; label kept large and bold so white on red is readable.
- Removed the "Supporting LAI" section from the bottom of the homepage, so there is one Donate button per page.

## [1.0.0] - 2026-12-18

### Added
- First release. A block theme built from the LAI design system: soft lavender pages, deep purple text and buttons, the 8px logo-blue stripe under the header, and the self-hosted Wittgenstein font.
- Header: purple top bar ("NEED A MEETING TODAY?", "CALL NOW!", address, phone, Available 24/7) and a white bar with the site title and main menu. Stays at the top on computers; scrolls away on phones.
- Footer: color logo, address, office hours, phone, office email, Facebook and newsletter sign-up links.
- Templates: homepage, page, wide page, page without title, single post, archive, search and 404.
- Button styles: Donate (red) and Get Involved (green). Any button linking to the Square donations page turns red automatically.
- Dark mode that follows the visitor's device. The Meeting Finder and Meeting Update Form sit on a light panel in dark mode.
- Keeps the old Portia color names (theme-1 to theme-6, soft-lavender) working, because the LAI Meeting Finder and older pages use them.
- Phone fixes carried over from the Portia custom CSS: buttons size to their text and wrap, long emails and links wrap.
