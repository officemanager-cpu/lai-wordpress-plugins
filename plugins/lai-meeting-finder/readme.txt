=== LAI Meeting Finder ===
Version: 1.2.0
Requires: 12 Step Meeting List plugin (active)
Adapted from: Area 53 Meeting Finder 0.7.1 (Area 53 web team), GPL-2.0-or-later

A friendly meeting finder in the LAI site's colours. Meetings are still managed in
12 Step Meeting List; this plugin only displays them and never changes them.

== Use ==
Settings > LAI Meeting Finder:
- "Show this finder at /meetings" puts it in place of the 12 Step Meeting List page.
  Untick (or deactivate this plugin) to put the old page straight back.
- "Each meeting's own page": /meetings/meeting-name/ opens the finder on that meeting.
- Page heading, and Options (same as the shortcode).
- "Try it first": /meetings/?laipreview=1 shows the new finder to logged-in admins only.

Or put this shortcode on any page: [lai_meetings]
  day="today|any|0-6"   day selected when the page opens (default today)
  region="Lancaster"    start on one town
  view="list|map"       which view opens first (default list)
  map="yes|no"          show the Map button (default yes)
  map_style="positron|liberty|bright|fiord"  map look (default positron)

Old links made for 12 Step Meeting List (?weekday=, ?type=, ?region=, ?search=, ?view=map,
?meeting=, tsml-day, tsml-query, tsml-region) still work. Meetings, locations, imports, the
Meeting Guide feed and every other page stay as they are.

== Show meetings near ==
The list opens with Lancaster's meetings first ("Start near" in Settings). Visitors can pick
another town (for example Logan) or tap "Next meeting near me": each day then lists the
nearest town's meetings first, in time order, then the next town. The visitor's location is
asked for by their own browser and never leaves it; nothing is sent to the site or anyone else.
Links can open on a town: /meetings/?lainear=Logan

== Area 53 meetings ==
Settings > LAI Meeting Finder > "Area 53 meetings" (on by default): in-person meetings from
Area 53's public meeting list (https://area53aa.org/wp-json/tsml/meetings) within 25 miles
of Lancaster are shown too, labelled "Area 53 listing", with a link to their page on
area53aa.org. Read on the server twice a day and when the settings are saved, never by the
visitor's browser. Contact names, emails and phones are dropped. Meetings LAI already lists
(same day and time at the same place, or the same name) are skipped. They are never added to
12 Step Meeting List, so they don't reach LAI's printable list, text list or Meeting Guide feed.
If Area 53's list can't be read, the last good copy stays and the settings page says why.

== Features ==
- Search, day buttons, time of day, in person/online, town and meeting type filters
- "Next meeting near me": uses the visitor's location (asked by the browser, never sent to
  the site) to show distances, sort nearest or soonest, and show the next meeting with directions
- Map view: OpenFreeMap tiles (free, no API key, no billing) with MapLibre GL JS 5.24.1
  bundled in assets/vendor/maplibre (BSD-3 licence). The map library only downloads when
  someone opens the Map view.
- Directions open Google Maps as a plain link (no Google API key or charges)
- Contact names, emails and phones from 12 Step Meeting List are never sent to the page

== Look ==
Colours come from the LAI theme palette (page, surface, ink, ink-muted, accent, deep-purple,
hairline), so the finder follows the theme and its light/dark mode. The map switches to a
dark style when the page is dark.

== Changes ==
1.2.0 - Each meeting can have its own page (Settings > New meeting page, off until ticked; preview
        with ?laipreview=1). Phone number and plain list shown if the finder can't load. "Update
        this listing" link on LAI's meetings. From Area 53 Meeting Finder 0.7.1.
1.1.0 - "Show meetings near" town picker, Lancaster first; near me lists your own town first;
        Area 53 meetings near Lancaster; colours from the new LAI theme; dark map in dark mode.
1.0.0 - First LAI version, adapted from Area 53 Meeting Finder 0.5.1.

== Changes from Area 53 Meeting Finder 0.5.1 ==
- Renamed (lai_meetings shortcode, laim_ prefix) so it can never clash with the Area 53 plugin
- Area 53 Group Map district engine removed; filters by town (12 Step Meeting List region)
- LAI colours from the LAI theme, map centred on Lancaster, Ohio
- /meetings takeover uses template_include so it works with block themes
