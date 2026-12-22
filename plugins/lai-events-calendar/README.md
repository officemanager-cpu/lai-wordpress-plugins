# LAI Events Calendar

**Version 1.0.0** · GPL-2.0-or-later

A calendar of A.A. events for the LAI site. Groups share an event, with a flyer, on a simple form. It waits for the office to approve it before anyone else sees it. Adapted, with thanks, from the Area 53 web team's **Area 53 Events Calendar 1.11.11**.

## How it works

1. Someone fills in the form, checks a preview and sends it.
2. The office gets an email. The event waits under **LAI Events → Pending Review**.
3. **Approve & publish**, **Edit first**, or **Decline** with an optional note. The organizer is emailed either way.
4. Approved events show on the calendar, on their own page (`/event/name/`) and in the calendar feed.

The calendar is for A.A. events: LAI, our groups, nearby districts and Area 53 (Tradition Six). The review screen reminds the reviewer to check flyers for last names, personal contact details, outside logos and sponsors.

## Shortcodes

| Shortcode | What it shows |
| --- | --- |
| `[cec_calendar]` | The calendar: Month, Week, Day, List and Photo views, search and categories. Phones open on List. |
| `[cec_submit_event]` | The form |
| `[cec_submit_button]` | A "Submit an event" button |
| `[cec_events_list limit="5"]` | A short list of what's coming up. Optional `category="group-event"`. |
| `[cec_flyer_carousel]` | A slideshow of flyers for upcoming events |
| `[cec_featured_events count="3"]` | Events the office has marked as featured |

## First install

Activating the plugin makes a **draft** "Submit an Event" page and the starting categories, and remembers the page at `/events/`. It doesn't change any existing page. To go live, publish the draft, then put `[cec_calendar]` on the Events page.

## Privacy (Tradition Twelve)

- Organizers' names and emails are only shown to signed-in office staff. They are never on the site, in the feed or in WordPress's public data.
- They are removed 90 days after an event is approved or declined (Settings). A scrambled version of the sender's internet address, kept for spam checks, goes at the same time.
- Flyers wait in a folder nothing links to, under long random names, until approved. Declining deletes them. Photos are re-saved, which strips hidden details such as location.

## Spam

A hidden trap box, a limit of 5 events an hour from one connection, and office approval of every event.

## For developers

The `cec_` prefix is kept from the Area's plugin so its later fixes are easy to bring over. Left out of the LAI version: Google Calendar sync, the archive importer, category merging, WP-CLI commands, and everything that stood in for The Events Calendar.
