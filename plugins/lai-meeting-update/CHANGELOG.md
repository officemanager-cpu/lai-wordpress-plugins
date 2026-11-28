# Changelog: LAI Meeting Update Form

All notable changes to this plugin. Versions follow [semantic versioning](https://semver.org/).

> **Note:** This history was reconstructed from the 1.4.0 code when the plugin was first put in git (2026-11-24). Version 1.4.0 is exact. The contents of 1.0.0–1.3.0 are a best reading of the code, and their dates aren't known. Please correct any entry that's wrong.

## [1.4.9] – 2026-11-28

### Added
- **Update now** button on the Meeting Updates list, for **administrators only**. It starts the Claude scheduled task that copies submissions into the sheets and refreshes the officer lists, without waiting for the nightly run. It uses the scheduled task's API trigger (`POST https://api.anthropic.com/v1/claude_code/routines/trig_…/fire`, experimental).
  - A plain message says whether the update **started** or **didn't start**, and why: no connection, key not accepted, task paused, too many starts this hour, and so on. The panel shows when the last update was requested and by whom (first name only), with a link to see the run in Claude.
  - **One click per 5 minutes.** The button is disabled until then and says when it can be used again. A lock row (`lai_mu_fire_lock`, written with `add_option`) stops two clicks that arrive together.
  - The request sends only the text "Started from the website button." No member names, phone numbers, emails or addresses are sent.
  - Protected by a WordPress nonce and a `manage_options` check. Editors who aren't administrators don't see it.
- **Settings › Update now button**: **Scheduled task Fire URL** (only `https://api.anthropic.com/v1/claude_code/routines/trig_…/fire` is accepted) and **Scheduled task key** (`lai_mu_fire_url`, `lai_mu_fire_token`; neither is offered over the REST API). The key box is always empty. Once saved, the key shows only as "Saved, ending in ••••abcd". A blank box keeps it, and a "Remove the saved key" box clears it. The key is never sent to a browser.
- The Settings page now shows WordPress's "Settings saved" and error messages.

## [1.4.8] – 2026-11-25

### Changed
- "Who's sending this?" now offers office roles too: **LAI Office Manager**, **LAI Assistant Manager**, and **LAI Membership Committee**, after the group roles. The field label is now **Your role**, because office staff aren't sending as a member of the group.

## [1.4.7] – 2026-11-25

Restores the Google Sheets links, first released on 2026-11-24 as a separate 1.4.5 that was installed on the site but never merged into the main code. Versions 1.4.4 (2026-11-25) to 1.4.6 were built without it, so the buttons disappeared. The saved links stayed in Settings and show again.

### Added
- Links to the office's Google Sheets. **Meeting Updates → Settings** has two new fields, **Meetings sheet** and **Officers sheet** (options `lai_mu_sheet_meetings` and `lai_mu_sheet_officers`; only `https://docs.google.com/spreadsheets/` links are kept). Once set, they show as buttons above the Meeting Updates list and in each submission's Status box, and open in a new tab. The links live in Settings, not in the code, because this code is public.

## [1.4.6] – 2026-11-25

### Added
- **Bulk actions** on the Meeting Updates list: tick submissions, choose **Mark as Done**, **Mark as New**, or **Mark as Spam** under Bulk actions, and press Apply. A notice confirms how many were changed. WordPress's Bulk Edit is removed from that menu, because it offers "Published", which can never apply. Move to Trash stays.
- **New / Done / Spam filter links**, with counts, above the list. For example, click **New**, tick the box at the top to select them all, and mark them Done in one step. The unhelpful "Private" link (every submission is private) is removed.

## [1.4.5] – 2026-11-25

Combines the two changes both numbered 1.4.4 (the Save button, made in another session, and this release's fixes). A 1.4.4 without the Save button was briefly installed on 2026-11-25; 1.4.5 restores the Save button.

### Fixed
- A sender who went over the hourly limit saw "We couldn't reach the website", which wasn't the real problem. WordPress.com replaces a 429 ("too many requests") reply with its own HTML page, which the form couldn't read. The submit endpoint now answers every problem with HTTP 200 and `{ok:false, message}`, so the real reason is shown.
- If the website ever answers with something other than the form's usual reply (an error page), the form now says "Something went wrong on the website (error N)…" or, for 429, "Too many updates… please wait an hour". "We couldn't reach the website" now appears only when there really is no connection.

### Changed
- The hourly limit is raised from 6 to **60 submissions per clock hour from one connection** (constant `LAI_MU_HOURLY_LIMIT`), because several people may update meetings from one office network. The count now starts fresh each clock hour. Before, every submission pushed the hour back, so a busy afternoon could stay blocked.
- Signed-in office staff (editors) are no longer held to the hourly limit, so the office can test the form. The form sends a REST nonce only on pages viewed while signed in, which are never edge-cached. If that page has been open more than a day, the form asks for a reload.

## [1.4.4] – 2026-11-24

### Changed
- On a **Meeting Updates** item, WordPress's Publish box is gone, because a submission can never be published (pressing Publish only set it back to Private, which was confusing). The **Status** box now has the **Save** button and a **Move to Trash** link, and says the record is only ever seen in the dashboard.
- The Meeting Updates list no longer labels every row "— Private", and has no **Quick Edit** link (its status menu offered "Published").

## [1.4.3] – 2026-11-24

### Added
- A count bubble on the **Meeting Updates** dashboard menu, like the one on Comments, showing how many submissions are still marked New. It disappears once every submission is marked Done or Spam. Screen readers hear "N new meeting updates".
- The Group Change Form now fills **group phone**, **number of members**, and **district** (when the meeting list has no district) from new U/D groups columns. With "Copy current officer… to the 'new' side" ticked, it also fills the Secretary's and Treasurer's **mailing address**.
- The `lai_mu_officers` item accepts five more fields: `district`, `grp_phone`, `members`, `sec_addr`, `tre_addr`.

## [1.4.2] – 2026-11-24

### Fixed
- The Group Change Form page now really tells search engines `noindex, nofollow`. Rank Math prints its own robots tag in place of WordPress's, so the plugin now sets it through Rank Math's `rank_math/frontend/robots` filter as well. (Before this, the page said "index, follow", although its contents were always behind the page password.)

## [1.4.1] – 2026-11-24

### Security / privacy
- The officer-initials (`lai_mu_roster`) and officer-details (`lai_mu_officers`) items can no longer be published. Like submissions, any attempt to publish or schedule one is forced back to Private. Before this, their privacy depended on the scheduled task saving them as Private.
- Second lock on the REST API: the meta of submissions, officer initials, and officer details is removed from REST responses for anyone without `edit_posts`, whatever the item's status. (A meta field's `auth_callback` only controls who can change it, not who can read it.)

### Changed
- The Group Change Form's "no officer details loaded yet" message now says the details are copied every hour, 8 AM to 10 PM, instead of "each evening", to match the scheduled task's new schedule.

## [1.4.0]

### Added
- **Group Information Change Form** office tool, shortcode `[lai_group_change_form]`. It fills in the paper form for any row of the office's U/D groups sheet and prints it on a letter-size page (`assets/gcf.js`, `assets/gcf.css`).
  - `?row=N` preselects a sheet row. Picking a meeting updates the URL to `?row=N`.
  - Options to fill IGR and GSR from what's on file, and to copy the current officer phone and email to the "new" side.
- Private custom post type `lai_mu_officers` (REST base `lai-mu-officers`) holding the officer details the tool uses. It is refreshed nightly.
- The tool works only for editors, or on a password-protected page after the password is entered. Pages using it are `noindex, nofollow` and sent with no-cache headers.

## [1.3.0]

### Added
- Private custom post type `lai_mu_roster` (REST base `lai-mu-roster`) with officer **first name + last initial** per meeting, refreshed nightly.
- The Officers step shows who is on file for Secretary and Treasurer ("On file: Pat S." or "No one on file").
- Server-side `lai_mu_short_name()` is applied to roster names, so only "First L." ever reaches the public page.

### Changed
- Form layouts use responsive auto-fit grids, so fields wrap cleanly on phones.

## [1.2.0]

### Added
- **"Other"** type/format option with a text box. Formats on file that don't match a checkbox are prefilled into "Other".
- **Group anniversary** (start date) field, for both updates and new meetings, shown in the office email and the dashboard.
- Akismet check on submissions, when Akismet is active. Spam is saved with status `spam` and no email is sent.

## [1.1.0]

### Added
- For updates, the form is **prefilled with the current listing values**, and edited fields show a **"Changed"** tag.
- **Only the fields that changed are sent.** The office email lists which details are changing.
- When meeting names are duplicated, search results and matching tell meetings apart by **day and time**.

### Changed
- The meeting list cache moved to transient `lai_mu_meetings_v2`, adding 24-hour start and end times (`start24`, `end24`) for prefilling and matching.

## [1.0.0]

### Added
- First release. Multi-step public form, shortcode `[lai_meeting_update]`, for groups to update a meeting or add a new one, including Secretary, Treasurer, IGR, and GSR.
- Type-ahead meeting search over the 12 Step Meeting List (read-only), cached in a transient and cleared when TSML data changes.
- Private custom post type `lai_mtg_update` ("Meeting Updates") with `lai_mu_data` (JSON) and `lai_mu_status` (new/done/spam) meta. These posts can never be published. The dashboard has list columns, a readable "What was sent" view, and a Status box.
- Email notice to the office, with officers shown as first name + last initial and a link to the dashboard for the full details.
- **Meeting Updates › Settings** page for the notice address (`lai_mu_office_email`, falling back to the admin email).
- Spam protection: honeypot field (`website`), HMAC-signed token from `GET /lai-mu/v1/token` (the form must be open 4 seconds to 2 days), and a rate limit of 6 submissions per hour per IP.
